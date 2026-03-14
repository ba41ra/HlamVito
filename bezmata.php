<?php
session_start();
date_default_timezone_set('Europe/Moscow');
require_once 'db_connect.php'; 

// --- 1. КАТЕГОРИИ ---
$categories = ['рубашки', 'кастрюли', 'кроссовки', 'телефоны', 'шуруповерты', 'ноутбуки'];

// --- 2. МАТ-ФИЛЬТР ---
function has_mat($text) {
    $text = mb_strtolower($text);
    if (strpos($text, 'употреблять') !== false) return false;
    $bad = ['бля', 'хуй', 'пизд', 'ебал', 'ебл', 'сук', 'шлюх', 'мудак', 'пидор', 'гандон', 'хуя'];
    $text = strtr($text, ['@'=>'а', '3'=>'з', '0'=>'о', '4'=>'а']);
    $clean = preg_replace('/[^а-яёa-z]/u', '', $text);
    foreach ($bad as $root) { if (mb_stripos($clean, $root) !== false) return true; }
    return false;
}

// Бан по IP
$ip = $_SERVER['REMOTE_ADDR'];
$bans = file_exists('bans.json') ? json_decode(file_get_contents('bans.json'), true) : [];
if (isset($bans[$ip]) && $bans[$ip] > time()) {
    die("<h1 style='color:red;text-align:center;'>БАН ЗА МАТ ДО ".date("H:i:s", $bans[$ip])."</h1>");
}

// --- 3. УДАЛЕНИЕ ---
if (isset($_GET['del_msg']) && isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("DELETE FROM messages WHERE id = ? AND from_id = ?");
    $stmt->execute([$_GET['del_msg'], $_SESSION['user_id']]);
    if (isset($_GET['ajax'])) exit; 
    header("Location: bezmata.php"); exit;
}

if (isset($_GET['del_ad']) && isset($_SESSION['user_id'])) {
    $is_admin = ($_SESSION['username'] === 'admin');
    $sql = $is_admin ? "DELETE FROM ads WHERE id = ?" : "DELETE FROM ads WHERE id = ? AND owner_id = ?";
    $params = $is_admin ? [$_GET['del_ad']] : [$_GET['del_ad'], $_SESSION['user_id']];
    $pdo->prepare($sql)->execute($params);
    header("Location: bezmata.php"); exit;
}

// --- 4. ВХОД / РЕГ ---

// РЕГИСТРАЦИЯ
if (isset($_POST['register'])) {
    $user = trim($_POST['user']);
    $pass = $_POST['pass'];

    if (has_mat($user)) {
        $bans[$ip] = time() + 600;
        file_put_contents('bans.json', json_encode($bans));
        header("Location: " . $_SERVER['PHP_SELF']); exit;
    }

    // Проверяем, не занят ли логин
    $check = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $check->execute([$user]);
    if ($check->fetch()) {
        // Вместо die лучше просто сохранить ошибку в переменную для вывода в HTML
        $auth_error = "Ошибка: Логин '$user' уже занят!";
    } else {
        $hash = password_hash($pass, PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO users (username, password) VALUES (?, ?)")->execute([$user, $hash]);
        
        // Сразу логиним после успешной регистрации
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$user]);
        $u = $stmt->fetch();
        $_SESSION['user_id'] = $u['id'];
        $_SESSION['username'] = $u['username'];
        header("Location: " . $_SERVER['PHP_SELF']); exit;
    }
} 

// ВХОД
else if (isset($_POST['login'])) {
    $user = trim($_POST['user']);
    $pass = $_POST['pass'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$user]);
    $u = $stmt->fetch();

    if ($u && password_verify($pass, $u['password'])) {
        $_SESSION['user_id'] = $u['id'];
        $_SESSION['username'] = $u['username'];
        header("Location: " . $_SERVER['PHP_SELF']); exit;
    } else {
        $auth_error = "Неверный логин или пароль!";
    }
}    
// ВЫХОД
if (isset($_GET['logout'])) { 
    $_SESSION = []; // Полностью очищаем данные сессии в памяти
    session_destroy(); // Уничтожаем файл сессии на сервере
    
    // Перенаправляем на этот же файл, как бы он ни назывался
    header("Location: " . $_SERVER['PHP_SELF']); 
    exit; 
}
// --- 5. ОБЪЯВЛЕНИЕ ---
if (isset($_POST['add_ad']) && isset($_SESSION['user_id'])) {
    if (has_mat($_POST['title']) || has_mat($_POST['desc'])) {
        $bans[$ip] = time() + 300;
        file_put_contents('bans.json', json_encode($bans));
        header("Location: bezmata.php"); exit;
    }
    $stmt = $pdo->prepare("INSERT INTO ads (owner_id, title, description, price, category, image_url) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$_SESSION['user_id'], $_POST['title'], $_POST['desc'], (float)$_POST['price'], $_POST['category'], $_POST['img']]);
    header("Location: bezmata.php"); exit;
}

// --- 6. ФИЛЬТРЫ И СОРТИРОВКА (ИСПРАВЛЕНО) ---
$selected_cats = $_GET['f_cat'] ?? [];
$sort = $_GET['sort'] ?? 'newest';

$sort_sql = " ORDER BY ads.created_at DESC";
if ($sort == 'p_asc') $sort_sql = " ORDER BY ads.price ASC";
if ($sort == 'p_desc') $sort_sql = " ORDER BY ads.price DESC";

if (!empty($selected_cats)) {
    $count = count($selected_cats);
    $placeholders = implode(',', array_fill(0, $count, '?'));
    $sql = "SELECT ads.*, users.username FROM ads JOIN users ON ads.owner_id = users.id 
            WHERE ads.owner_id IN (SELECT owner_id FROM ads WHERE category IN ($placeholders) GROUP BY owner_id HAVING COUNT(DISTINCT category) = ?) 
            AND ads.category IN ($placeholders) $sort_sql";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($selected_cats, [$count], $selected_cats));
} else {
    $stmt = $pdo->query("SELECT ads.*, users.username FROM ads JOIN users ON ads.owner_id = users.id $sort_sql");
}
$ads = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Market v3</title>
    <style>
        body { font-family: sans-serif; display: flex; gap: 20px; padding: 20px; background: #f0f2f5; }
        .sidebar { width: 300px; background: white; padding: 20px; border-radius: 12px; height: fit-content; position: sticky; top: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .feed { flex: 1; }
        .ad-card { background: white; padding: 20px; margin-bottom: 20px; border-radius: 12px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .price { font-size: 24px; color: #2ecc71; font-weight: bold; }
        .date { font-size: 12px; color: #999; margin-bottom: 10px; }
        .chat-tabs { display: flex; gap: 5px; margin-bottom: 10px; border-bottom: 1px solid #eee; padding-bottom: 10px; overflow-x: auto; }
        .tab { font-size: 11px; padding: 5px 10px; background: #eee; border-radius: 15px; text-decoration: none; color: #333; }
        .tab.active { background: #3498db; color: white; }
        .msg-list { max-height: 150px; overflow-y: auto; background: #f9f9f9; padding: 10px; border-radius: 8px; margin-bottom: 10px; font-size: 13px; }
        input, select, textarea { width: 100%; padding: 10px; margin: 5px 0 10px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: #3498db; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
        /* Общие стили для полей ввода (кроме чекбоксов) */
input:not([type="checkbox"]), select, textarea {
    width: 100%;
    padding: 10px;
    margin: 5px 0 10px;
    border: 1px solid #ddd;
    border-radius: 6px;
    box-sizing: border-box;
}

/* Стили конкретно для чекбоксов в категориях */
input[type="checkbox"] {
    width: auto;
    cursor: pointer;
    margin: 0;
}
    </style>
</head>
<body>

<div class="sidebar">
    <?php if(!isset($_SESSION['user_id'])): ?>
        <form method="POST"><input name="user" placeholder="Логин" required><input type="password" name="pass" placeholder="Пароль" required><button name="login">Войти</button><button name="register" style="background:none; color:#3498db;">Регистрация</button></form>
    <?php else: ?>
        <p>Вы: <b><?=htmlspecialchars($_SESSION['username'])?></b> [<a href="?logout">Выход</a>]</p>
        <hr>
        <h4>Продать</h4>
        <form method="POST">
            <input name="title" placeholder="Заголовок" required><input type="number" name="price" placeholder="Цена" required>
            <textarea name="desc" placeholder="Описание"></textarea><input name="img" placeholder="URL фото">
            <select name="category"><?php foreach($categories as $c) echo "<option value='$c'>$c</option>"; ?></select>
            <button name="add_ad" style="background:#2ecc71">Опубликовать</button>
        </form>
    <?php endif; ?>

    <hr>
    <h4>Сортировка</h4>
    <select id="sortSelect">
        <option value="newest" <?=$sort=='newest'?'selected':''?>>Сначала новые</option>
        <option value="p_asc" <?=$sort=='p_asc'?'selected':''?>>Дешевле</option>
        <option value="p_desc" <?=$sort=='p_desc'?'selected':''?>>Дороже</option>
    </select>

    <h4>Категории</h4>
    <form id="catForm" method="GET">
        <input type="hidden" name="sort" value="<?=$sort?>">
        <?php foreach($categories as $c): ?>
            <label style="display:flex; align-items:center; gap:8px; margin-bottom:5px; cursor:pointer;">
                <input type="checkbox" name="f_cat[]" value="<?=$c?>" <?=in_array($c, $selected_cats)?'checked':''?> onchange="this.form.submit()">
                <span><?=ucfirst($c)?></span>
            </label>
        <?php endforeach; ?>
    </form>
</div>

<div class="feed">
    <?php foreach ($ads as $ad): ?>
        <div class="ad-card">
            <div style="display:flex; justify-content:space-between">
                <div><h2><?=htmlspecialchars($ad['title'])?></h2><div class="date">📅 <?=date("d.m.Y H:i", strtotime($ad['created_at']))?></div></div>
                <div class="price"><?=$ad['price']?> ₽</div>
            </div>
            <p><?=nl2br(htmlspecialchars($ad['description']))?></p>
            <?php if($ad['image_url']): ?><img src="<?=$ad['image_url']?>" style="max-width:100%; border-radius:8px; margin-bottom:10px;"><?php endif; ?>
            
            <div style="font-size:12px; color:#666">
                Продавец: <b><?=$ad['username']?></b> | Категория: <?=$ad['category']?>
                <?php if(($ad['owner_id'] == (@$_SESSION['user_id'])) || (@$_SESSION['username'] === 'admin')): ?>
                    | <a href="?del_ad=<?=$ad['id']?>" style="color:red" onclick="return confirm('Удалить?')">Удалить</a>
                <?php endif; ?>
            </div>

            <?php if(isset($_SESSION['user_id'])): 
                $target = ($_SESSION['user_id'] == $ad['owner_id']) ? ($_GET['chat'] ?? 0) : $ad['owner_id']; ?>
                <div style="margin-top:15px; border-top:1px solid #eee; padding-top:10px;">
                    <?php if($_SESSION['user_id'] == $ad['owner_id']): ?>
                        <div class="chat-tabs">
                            <?php
                            $st = $pdo->prepare("SELECT DISTINCT u.id, u.username FROM messages m JOIN users u ON m.from_id = u.id WHERE m.ad_id = ?");
                            $st->execute([$ad['id']]);
                            foreach($st->fetchAll() as $b) {
                                $act = (@$_GET['chat'] == $b['id'] && @$_GET['ad_id'] == $ad['id']) ? 'active' : '';
                                echo "<a href='?ad_id={$ad['id']}&chat={$b['id']}&sort=$sort' class='tab $act'>{$b['username']}</a>";
                            } ?>
                        </div>
                    <?php endif; ?>

                    <?php if($target || $_SESSION['user_id'] != $ad['owner_id']): ?>
                        <div class="msg-list" id="box-<?=$ad['id']?>">
                            <?php
                            $ms = $pdo->prepare("SELECT m.*, u.username FROM messages m JOIN users u ON m.from_id = u.id WHERE ad_id=? AND ((from_id=? AND to_id=?) OR (from_id=? AND to_id=?)) ORDER BY id ASC");
                            $ms->execute([$ad['id'], $_SESSION['user_id'], $target, $target, $_SESSION['user_id']]);
                            foreach($ms->fetchAll() as $m): ?>
                                <div id="m-<?=$m['id']?>" style="display:flex; justify-content:space-between; margin-bottom:4px;">
                                    <span><b><?=$m['username']?>:</b> <?=htmlspecialchars($m['message'])?></span>
                                    <?php if($m['from_id'] == $_SESSION['user_id']): ?>
                                        <a href="javascript:void(0)" onclick="delMsg(<?=$m['id']?>)" style="color:red; font-size:10px;">[x]</a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div style="display:flex; gap:5px">
                            <input id="in-<?=$ad['id']?>" placeholder="Сообщение..." style="margin:0">
                            <button onclick="send(<?=$ad['id']?>, <?=$target?>)" style="width:auto; margin:0">➡</button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<script>
// Исправленная логика переключения сортировки
document.getElementById('sortSelect').onchange = function() {
    let url = new URL(window.location);
    url.searchParams.set('sort', this.value);
    window.location.href = url.href;
};

function send(adId, toId) {
    let inp = document.getElementById('in-' + adId);
    if(!inp.value) return;
    let f = new FormData();
    f.append('ad_id', adId); f.append('to_id', toId); f.append('txt', inp.value);
    fetch('send_msg.php', {method:'POST', body:f}).then(() => location.reload());
}
function delMsg(id) {
    if(confirm('Удалить?')) fetch('bezmata.php?ajax=1&del_msg='+id).then(() => document.getElementById('m-'+id).remove());
}
</script>
</body>
</html>
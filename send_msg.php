<?php
session_start();
require_once 'db_connect.php';

// Функция проверки мата (такая же как в mat.php)
function has_mat($text) {
    $text = mb_strtolower($text);
    $bad = ['бля', 'хуй', 'пизд', 'ебал', 'ебл', 'сук', 'шлюх', 'мудак', 'пидор', 'гандон', 'хуя'];
    $clean = preg_replace('/[^а-яёa-z]/u', '', $text);
    foreach ($bad as $root) {
        if (mb_stripos($clean, $root) !== false) return true;
    }
    return false;
}

if (isset($_POST['ad_id']) && isset($_SESSION['user_id'])) {
    $ad_id = (int)$_POST['ad_id'];
    $to_id = (int)$_POST['to_id'];
    $msg = trim($_POST['txt']);

    // Если в сообщении мат — не сохраняем
    if (has_mat($msg)) {
        exit('Мат запрещен');
    }

    if (!empty($msg)) {
        $stmt = $pdo->prepare("INSERT INTO messages (ad_id, from_id, to_id, message) VALUES (?, ?, ?, ?)");
        $stmt->execute([$ad_id, $_SESSION['user_id'], $to_id, $msg]);
    }
}
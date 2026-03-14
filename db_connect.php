<?php
$host = 'localhost';
$db   = 'egomelfs_2'; // Твоё имя базы
$user = 'egomelfs_2';     // Твой логин
$pass = '1029384756Yeg';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Ошибка подключения: " . $e->getMessage());
}
?>
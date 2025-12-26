<?php
// includes/config.php

$DB_HOST = "localhost";
$DB_NAME = "event_photo_db";
$DB_USER = "root";
$DB_PASS = ""; // XAMPP default (boş)

// PDO ile persistent DB bağlantısı
try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_PERSISTENT => true
        ]
    );
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

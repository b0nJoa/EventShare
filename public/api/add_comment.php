<?php
require_once __DIR__ . "/../../includes/config.php";
require_once __DIR__ . "/../../includes/auth.php";
require_login();

header("Content-Type: application/json; charset=utf-8");

$user = current_user();
$photo_id = (int)($_POST["photo_id"] ?? 0);
$text = trim($_POST["comment_text"] ?? "");

if (!$photo_id || $text === "") {
    echo json_encode(["ok" => false, "error" => "photo_id and comment_text required"]);
    exit;
}

if (mb_strlen($text) > 500) {
    echo json_encode(["ok" => false, "error" => "Comment too long (max 500)."]);
    exit;
}

$stmt = $pdo->prepare("INSERT INTO comments (photo_id, user_id, comment_text) VALUES (?,?,?)");
$stmt->execute([$photo_id, $user["id"], $text]);

echo json_encode(["ok" => true]);
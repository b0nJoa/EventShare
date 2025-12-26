<?php
require_once __DIR__ . "/../../includes/config.php";
require_once __DIR__ . "/../../includes/auth.php";
require_login();

header("Content-Type: application/json; charset=utf-8");

$photo_id = (int)($_GET["photo_id"] ?? 0);
if (!$photo_id) {
    echo json_encode(["ok" => false, "error" => "photo_id required"]);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT c.id, c.comment_text, c.created_at, u.full_name
     FROM comments c
     JOIN users u ON u.id = c.user_id
     WHERE c.photo_id = ?
     ORDER BY c.id DESC
     LIMIT 20"
);
$stmt->execute([$photo_id]);
$rows = $stmt->fetchAll();

echo json_encode(["ok" => true, "comments" => $rows]);
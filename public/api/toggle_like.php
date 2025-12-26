<?php
require_once __DIR__ . "/../../includes/config.php";
require_once __DIR__ . "/../../includes/auth.php";
require_login();

header("Content-Type: application/json; charset=utf-8");

$user = current_user();
$photo_id = (int)($_POST["photo_id"] ?? 0);
if (!$photo_id) {
    echo json_encode(["ok" => false, "error" => "photo_id required"]);
    exit;
}

try {
    $pdo->beginTransaction();

    // like var mı?
    $stmt = $pdo->prepare("SELECT id FROM likes WHERE photo_id = ? AND user_id = ? FOR UPDATE");
    $stmt->execute([$photo_id, $user["id"]]);
    $like = $stmt->fetch();

    if ($like) {
        // unlike
        $stmt = $pdo->prepare("DELETE FROM likes WHERE id = ?");
        $stmt->execute([$like["id"]]);
        $liked = false;
    } else {
        // like
        $stmt = $pdo->prepare("INSERT INTO likes (photo_id, user_id) VALUES (?,?)");
        $stmt->execute([$photo_id, $user["id"]]);
        $liked = true;
    }

    // yeni like count
    $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM likes WHERE photo_id = ?");
    $stmt->execute([$photo_id]);
    $count = (int)$stmt->fetch()["c"];

    $pdo->commit();

    echo json_encode(["ok" => true, "liked" => $liked, "count" => $count]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(["ok" => false, "error" => $e->getMessage()]);
}
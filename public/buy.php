<?php
require_once __DIR__ . "/../includes/config.php";
require_once __DIR__ . "/../includes/auth.php";
require_login();

$user = current_user();
$photo_id = (int)($_GET["photo_id"] ?? 0);
if (!$photo_id) die("Photo not found.");

try {
    $pdo->beginTransaction();

    // satır kilitle (race condition önleme)
    $stmt = $pdo->prepare("SELECT id, album_id, available_licenses, price FROM photos WHERE id = ? FOR UPDATE");
    $stmt->execute([$photo_id]);
    $photo = $stmt->fetch();
    if (!$photo) {
        $pdo->rollBack();
        die("Photo not found.");
    }

    if ((int)$photo["available_licenses"] <= 0) {
        $pdo->rollBack();
        die("Sold out.");
    }

    // purchase kaydı
    $stmt = $pdo->prepare("INSERT INTO purchases (photo_id, user_id, purchase_type) VALUES (?,?, 'hires_license')");
    $stmt->execute([$photo_id, $user["id"]]);

    // license azalt
    $stmt = $pdo->prepare("UPDATE photos SET available_licenses = available_licenses - 1 WHERE id = ?");
    $stmt->execute([$photo_id]);

    $pdo->commit();

    header("Location: /eventphoto/public/album_view.php?id=" . (int)$photo["album_id"]);
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("Purchase failed: " . $e->getMessage());
}
<?php

require_once __DIR__ . "/../includes/config.php";
require_once __DIR__ . "/../includes/auth.php";
require_login();

$user = current_user();
$role = $user["role"] ?? "";

$page_title = "Dashboard";
require_once __DIR__ . "/../includes/layout_top.php";

$albums = [];

try {
  if ($role === "admin") {

    $stmt = $pdo->query("
      SELECT a.id, a.title, a.privacy, a.created_at,
             COALESCE(a.status,'active') AS status,
             COALESCE(cp.filename,
               (SELECT p.filename
                  FROM photos p
                 WHERE p.album_id = a.id
                 ORDER BY p.id DESC
                 LIMIT 1)
             ) AS cover_filename,
             (SELECT COUNT(*) FROM photos p2 WHERE p2.album_id = a.id) AS photo_count
        FROM albums a
        LEFT JOIN photos cp ON cp.id = a.cover_photo_id
       WHERE COALESCE(a.status,'active') <> 'deleted'
       ORDER BY a.id DESC
    ");
    $albums = $stmt->fetchAll(PDO::FETCH_ASSOC);

  } elseif ($role === "photographer") {

    $stmt = $pdo->prepare("
      SELECT a.id, a.title, a.privacy, a.created_at,
             COALESCE(a.status,'active') AS status,
             COALESCE(cp.filename,
               (SELECT p.filename
                  FROM photos p
                 WHERE p.album_id = a.id
                 ORDER BY p.id DESC
                 LIMIT 1)
             ) AS cover_filename,
             (SELECT COUNT(*) FROM photos p2 WHERE p2.album_id = a.id) AS photo_count
        FROM albums a
        LEFT JOIN photos cp ON cp.id = a.cover_photo_id
       WHERE a.owner_user_id = ?
         AND COALESCE(a.status,'active') <> 'deleted'
       ORDER BY a.id DESC
    ");
    $stmt->execute([(int)$user["id"]]);
    $albums = $stmt->fetchAll(PDO::FETCH_ASSOC);

  } else {

    // USER: access verilen albümler + public albümler
    // ✅ user sadece ACTIVE albümleri görsün (disabled/deleted görünmesin)
    $stmt = $pdo->prepare("
      SELECT DISTINCT
             a.id, a.title, a.privacy, a.created_at,
             COALESCE(a.status,'active') AS status,
             COALESCE(cp.filename,
               (SELECT p.filename
                  FROM photos p
                 WHERE p.album_id = a.id
                 ORDER BY p.id DESC
                 LIMIT 1)
             ) AS cover_filename,
             (SELECT COUNT(*)
                FROM photos p2
               WHERE p2.album_id = a.id) AS photo_count
        FROM albums a
        LEFT JOIN photos cp ON cp.id = a.cover_photo_id
        LEFT JOIN album_access aa
               ON aa.album_id = a.id
              AND aa.user_id = ?
       WHERE (a.privacy = 'public' OR aa.user_id IS NOT NULL)
         AND COALESCE(a.status,'active') = 'active'
       ORDER BY a.id DESC
    ");
    $stmt->execute([(int)$user["id"]]);
    $albums = $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
} catch (Throwable $e) {
  $albums = [];
}
?>

<div class="wix-section" style="min-height:240px; padding-top: 8px;">
  <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-end;">
    <div>
      <div class="wix-h2">Your Albums</div>
      <div class="wix-hint">Click an album to view photos</div>
    </div>
  </div>

  <?php if (empty($albums)): ?>

    <?php if ($role !== "admin" && $role !== "photographer"): ?>
      <div class="wix-card" style="margin-top:16px; max-width:520px;">
        <div class="no-albums-title">No albums yet 🔒</div>
        <div class="no-albums-desc" style="margin-top:6px;">
          You don’t have access to any albums yet.
        </div>
        <div class="wix-hint" style="margin-top:10px;">
          Ask the photographer for an <b>access code</b> to view your event photos.
        </div>
        <div style="margin-top:14px;">
          <a class="wix-btn" href="/eventphoto/public/access.php">Enter Access Code →</a>
        </div>
      </div>
    <?php else: ?>
      <div class="wix-card" style="margin-top:16px; max-width:520px;">
        <div class="no-albums-title">No albums yet 📸</div>
        <div class="no-albums-desc" style="margin-top:6px;">
          You haven’t created any albums yet.
        </div>
        <div style="margin-top:14px;">
          <a class="wix-btn" href="/eventphoto/public/album_create.php">Create Album →</a>
        </div>
      </div>
    <?php endif; ?>

  <?php else: ?>

    <div class="wix-grid" style="margin-top:12px;">
      <?php foreach ($albums as $al): ?>
        <?php
          $cover = $al["cover_filename"] ?? "";
          $coverUrl = $cover ? ("/eventphoto/uploads/" . rawurlencode($cover)) : "";
          $photoCount = (int)($al["photo_count"] ?? 0);
          $status = $al["status"] ?? "active";
        ?>
        <div class="wix-album">
          <div class="album-cover"
               style="<?php echo $coverUrl ? "background-image:url('".htmlspecialchars($coverUrl, ENT_QUOTES)."')" : ""; ?>">
            <?php if (!$coverUrl): ?>
              <div class="album-cover-empty">No cover yet</div>
            <?php endif; ?>
          </div>

          <div class="album-meta-row">
            <span class="album-count"><?php echo $photoCount; ?> photos</span>

            <?php if ($role === "admin" || $role === "photographer"): ?>
              <?php if ($status === "disabled"): ?>
                <span class="wix-pill">disabled</span>
              <?php endif; ?>
            <?php endif; ?>
          </div>

          <div style="display:flex;justify-content:space-between;gap:10px;">
            <div>
              <div class="album-title"><?php echo htmlspecialchars($al["title"] ?? "Untitled"); ?></div>
              <div class="wix-hint"><?php echo !empty($al["created_at"]) ? htmlspecialchars($al["created_at"]) : "Ready to share ✨"; ?></div>
            </div>
            <span class="wix-pill"><?php echo htmlspecialchars($al["privacy"] ?? "private"); ?></span>
          </div>

          <div style="margin-top:12px;">
            <a class="wix-btn" href="/eventphoto/public/album_view.php?id=<?php echo (int)$al["id"]; ?>">
              Open Album →
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

  <?php endif; ?>
</div>

<?php require_once __DIR__ . "/../includes/layout_bottom.php"; ?>
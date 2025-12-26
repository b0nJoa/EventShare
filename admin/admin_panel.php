<?php
require_once __DIR__ . "/../includes/config.php";
require_once __DIR__ . "/../includes/auth.php";
require_login();

$user = current_user();
if (($user["role"] ?? "") !== "admin") {
    http_response_code(403);
    die("Access denied");
}

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION["csrf"])) $_SESSION["csrf"] = bin2hex(random_bytes(16));

function csrf_ok(): bool {
  return isset($_POST["csrf"]) && hash_equals($_SESSION["csrf"], (string)$_POST["csrf"]);
}

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES); }

/** ✅ her ortamda doğru çalışan self url */
$self = strtok($_SERVER["REQUEST_URI"], "?"); // /eventphoto/public/admin_panel.php

$errorMsg = "";

/**
 * ✅ ADMIN ACTIONS (POST)
 */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  if (!csrf_ok()) {
    $errorMsg = "Security error (CSRF). Refresh and try again.";
  } else {
    $action = $_POST["action"] ?? "";

    try {

      // USER: BAN / UNBAN
      if ($action === "user_ban") {
        $uid = (int)($_POST["user_id"] ?? 0);
        $ban = (int)($_POST["ban"] ?? 0); // 1 ban, 0 unban

        // admin'ler banlanmasın
        $stmt = $pdo->prepare("UPDATE users SET banned=? WHERE id=? AND role<>'admin'");
        $stmt->execute([$ban, $uid]);
      }

      // USER: ROLE CHANGE
      if ($action === "user_role") {
        $uid = (int)($_POST["user_id"] ?? 0);
        $newRole = $_POST["role"] ?? "user";
        if (!in_array($newRole, ["user","photographer","admin"], true)) $newRole = "user";

        // admin kendini yanlışlıkla değiştirmesin
        $currentAdminId = (int)($user["id"] ?? 0);
        if ($uid !== $currentAdminId) {
          $stmt = $pdo->prepare("UPDATE users SET role=? WHERE id=?");
          $stmt->execute([$newRole, $uid]);
        }
      }

      // USER: PLAN CHANGE (premium upgrade/downgrade)
      if ($action === "user_plan") {
        $uid = (int)($_POST["user_id"] ?? 0);
        $plan = $_POST["plan"] ?? "free";
        if (!in_array($plan, ["free","premium"], true)) $plan = "free";

        // quota politikası
        $quota = ($plan === "premium") ? 2000 : 200; // MB

        $stmt = $pdo->prepare("UPDATE users SET plan=?, quota_mb=? WHERE id=?");
        $stmt->execute([$plan, $quota, $uid]);
      }

      // ALBUM: ENABLE / DISABLE
      if ($action === "album_toggle") {
        $aid = (int)($_POST["album_id"] ?? 0);
        $status = $_POST["status"] ?? "disabled";
        if (!in_array($status, ["active","disabled"], true)) $status = "disabled";

        $stmt = $pdo->prepare("UPDATE albums SET status=? WHERE id=?");
        $stmt->execute([$status, $aid]);
      }

      // ✅ ALBUM: SOFT DELETE + CLEAN RELATED RECORDS
      if ($action === "album_delete") {
        $aid = (int)($_POST["album_id"] ?? 0);

        $pdo->beginTransaction();

        // 1) album soft delete
        $stmt = $pdo->prepare("UPDATE albums SET status='deleted' WHERE id=?");
        $stmt->execute([$aid]);

        // 2) photo ids (for cleaning likes/comments/purchases)
        $photoIds = $pdo->prepare("SELECT id, filename FROM photos WHERE album_id=?");
        $photoIds->execute([$aid]);
        $photosRows = $photoIds->fetchAll(PDO::FETCH_ASSOC);

        $ids = [];
        foreach ($photosRows as $r) $ids[] = (int)$r["id"];

        // 3) album_access temizle
        $stmt = $pdo->prepare("DELETE FROM album_access WHERE album_id=?");
        $stmt->execute([$aid]);

        // 4) access_attempts temizle
        $stmt = $pdo->prepare("DELETE FROM access_attempts WHERE album_id=?");
        $stmt->execute([$aid]);

        // 5) likes/comments/purchases/photos temizle (foto id varsa)
        if (!empty($ids)) {
          $in = implode(",", array_fill(0, count($ids), "?"));

          // likes
          $stmt = $pdo->prepare("DELETE FROM likes WHERE photo_id IN ($in)");
          $stmt->execute($ids);

          // comments (senin tablonda photo_id ile bağlı olduğunu varsayıyorum)
          $stmt = $pdo->prepare("DELETE FROM comments WHERE photo_id IN ($in)");
          $stmt->execute($ids);

          // purchases
          $stmt = $pdo->prepare("DELETE FROM purchases WHERE photo_id IN ($in)");
          $stmt->execute($ids);

          // photos
          $stmt = $pdo->prepare("DELETE FROM photos WHERE id IN ($in)");
          $stmt->execute($ids);

          // (opsiyonel) uploads dosyalarını da sil
          // Dosya silmek istemiyorsan bu bloğu komple kaldırabilirsin.
          $uploadDir = __DIR__ . "/../uploads/";
          foreach ($photosRows as $r) {
            $fn = $r["filename"] ?? "";
            if ($fn) {
              $path = $uploadDir . $fn;
              if (is_file($path)) @unlink($path);
            }
          }
        }

        $pdo->commit();
      }

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $errorMsg = "Action failed: " . $e->getMessage();
    }
  }

  // ✅ her zaman aynı sayfaya geri dön
  header("Location: " . $self);
  exit;
}

$page_title = "Admin Panel";
require_once __DIR__ . "/../includes/layout_top.php";

/**
 * USERS
 */
$users = $pdo->query("
  SELECT id, full_name, email, role, plan, quota_mb, used_mb, created_at,
         COALESCE(banned,0) AS banned
  FROM users
  ORDER BY id DESC
")->fetchAll(PDO::FETCH_ASSOC);

/**
 * ALBUMS
 */
$albums = $pdo->query("
  SELECT a.id, a.title, a.privacy, a.created_at,
         COALESCE(a.status,'active') AS status,
         u.full_name AS owner_name, u.email AS owner_email,
         (SELECT COUNT(*) FROM photos p WHERE p.album_id = a.id) AS photo_count
  FROM albums a
  LEFT JOIN users u ON u.id = a.owner_user_id
  ORDER BY a.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

/**
 * ACCESS ATTEMPTS (Last 50)
 */
$attempts = $pdo->query("
  SELECT id, guest_email, album_id, question_text, answer_given, is_correct, created_at
  FROM access_attempts
  ORDER BY id DESC
  LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);

/**
 * PURCHASES (Last 50)
 */
$purchases = $pdo->query("
  SELECT pr.id, pr.photo_id, pr.user_id, pr.purchase_type, pr.created_at,
         u.full_name AS buyer_name, u.email AS buyer_email,
         ph.filename AS photo_filename, ph.album_id
  FROM purchases pr
  LEFT JOIN users u ON u.id = pr.user_id
  LEFT JOIN photos ph ON ph.id = pr.photo_id
  ORDER BY pr.id DESC
  LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="wix-section">

  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
    <div>
      <div class="wix-h2">Admin Panel</div>
      <div class="wix-hint">Manage users, albums, access attempts and purchases</div>
    </div>
    <a class="wix-btn" href="/eventphoto/public/dashboard.php">← Back to Dashboard</a>
  </div>

  <?php if (!empty($errorMsg)): ?>
    <div class="wix-card" style="margin-top:14px;">
      <div class="hero-alert"><?php echo h($errorMsg); ?></div>
    </div>
  <?php endif; ?>

  <!-- USERS -->
  <div class="wix-card" style="margin-top:14px;">
    <div class="wix-h2" style="margin-bottom:10px;">Users</div>

    <div style="overflow:auto;">
      <table class="wix-table" style="width:100%;border-collapse:collapse;min-width:1100px;">
        <thead>
          <tr>
            <th style="text-align:left;padding:10px;">ID</th>
            <th style="text-align:left;padding:10px;">Name</th>
            <th style="text-align:left;padding:10px;">Email</th>
            <th style="text-align:left;padding:10px;">Role</th>
            <th style="text-align:left;padding:10px;">Plan</th>
            <th style="text-align:left;padding:10px;">Quota</th>
            <th style="text-align:left;padding:10px;">Used</th>
            <th style="text-align:left;padding:10px;">Banned</th>
            <th style="text-align:left;padding:10px;">Actions</th>
            <th style="text-align:left;padding:10px;">Created</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <?php
              $isBanned = ((int)$u["banned"] === 1);
              $isAdminRow  = (($u["role"] ?? "") === "admin");
              $currentAdminId = (int)($user["id"] ?? 0);
              $isSelf = ((int)$u["id"] === $currentAdminId);
            ?>
            <tr>
              <td style="padding:10px;"><?php echo (int)$u["id"]; ?></td>
              <td style="padding:10px;"><?php echo h($u["full_name"] ?? ""); ?></td>
              <td style="padding:10px;"><?php echo h($u["email"] ?? ""); ?></td>

              <td style="padding:10px;">
                <span class="wix-pill"><?php echo h($u["role"] ?? ""); ?></span>
              </td>

              <td style="padding:10px;">
                <span class="wix-pill"><?php echo h($u["plan"] ?? "free"); ?></span>
              </td>

              <td style="padding:10px;"><?php echo (int)($u["quota_mb"] ?? 0); ?> MB</td>
              <td style="padding:10px;"><?php echo (int)($u["used_mb"] ?? 0); ?> MB</td>

              <td style="padding:10px;">
                <span class="wix-pill"><?php echo $isBanned ? "Yes" : "No"; ?></span>
              </td>

              <td style="padding:10px; white-space:nowrap;">
                <!-- Ban/Unban -->
                <form method="post" action="<?php echo h($self); ?>" style="display:inline;">
                  <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                  <input type="hidden" name="action" value="user_ban">
                  <input type="hidden" name="user_id" value="<?php echo (int)$u["id"]; ?>">
                  <input type="hidden" name="ban" value="<?php echo $isBanned ? 0 : 1; ?>">
                  <button class="wix-btn small" type="submit"
                    <?php echo $isAdminRow ? "disabled" : ""; ?>
                    onclick="return confirm('Are you sure?')">
                    <?php echo $isBanned ? "Unban" : "Ban"; ?>
                  </button>
                </form>

                <!-- Plan -->
                <form method="post" action="<?php echo h($self); ?>" style="display:inline;margin-left:6px;">
                  <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                  <input type="hidden" name="action" value="user_plan">
                  <input type="hidden" name="user_id" value="<?php echo (int)$u["id"]; ?>">
                  <select name="plan" class="hero-input" style="width:115px;display:inline-block;">
                    <option value="free" <?php echo (($u["plan"] ?? "free")==="free")?"selected":""; ?>>free</option>
                    <option value="premium" <?php echo (($u["plan"] ?? "")==="premium")?"selected":""; ?>>premium</option>
                  </select>
                  <button class="wix-btn small" type="submit">Save</button>
                </form>

                <!-- Role -->
                <form method="post" action="<?php echo h($self); ?>" style="display:inline;margin-left:6px;">
                  <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                  <input type="hidden" name="action" value="user_role">
                  <input type="hidden" name="user_id" value="<?php echo (int)$u["id"]; ?>">
                  <select name="role" class="hero-input" style="width:150px;display:inline-block;"
                    <?php echo $isSelf ? "disabled" : ""; ?>>
                    <option value="user" <?php echo (($u["role"] ?? "user")==="user")?"selected":""; ?>>user</option>
                    <option value="photographer" <?php echo (($u["role"] ?? "")==="photographer")?"selected":""; ?>>photographer</option>
                    <option value="admin" <?php echo (($u["role"] ?? "")==="admin")?"selected":""; ?>>admin</option>
                  </select>
                  <button class="wix-btn small" type="submit" <?php echo $isSelf ? "disabled" : ""; ?>>
                    Save
                  </button>
                </form>
              </td>

              <td style="padding:10px;"><?php echo h($u["created_at"] ?? ""); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ALBUMS -->
  <div class="wix-card" style="margin-top:14px;">
    <div class="wix-h2" style="margin-bottom:10px;">Albums</div>

    <div style="overflow:auto;">
      <table class="wix-table" style="width:100%;border-collapse:collapse;min-width:1050px;">
        <thead>
          <tr>
            <th style="text-align:left;padding:10px;">ID</th>
            <th style="text-align:left;padding:10px;">Title</th>
            <th style="text-align:left;padding:10px;">Owner</th>
            <th style="text-align:left;padding:10px;">Privacy</th>
            <th style="text-align:left;padding:10px;">Status</th>
            <th style="text-align:left;padding:10px;">Photos</th>
            <th style="text-align:left;padding:10px;">Created</th>
            <th style="text-align:left;padding:10px;">Actions</th>
            <th style="text-align:left;padding:10px;">Open</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($albums as $a): ?>
            <?php
              $owner = trim(($a["owner_name"] ?? "") . " " . (($a["owner_email"] ?? "") ? "(" . $a["owner_email"] . ")" : ""));
              $status = $a["status"] ?? "active";
            ?>
            <tr>
              <td style="padding:10px;"><?php echo (int)$a["id"]; ?></td>
              <td style="padding:10px;"><?php echo h($a["title"] ?? "Untitled"); ?></td>
              <td style="padding:10px;"><?php echo h($owner ?: "—"); ?></td>
              <td style="padding:10px;"><span class="wix-pill"><?php echo h($a["privacy"] ?? "private"); ?></span></td>
              <td style="padding:10px;"><span class="wix-pill"><?php echo h($status); ?></span></td>
              <td style="padding:10px;"><?php echo (int)($a["photo_count"] ?? 0); ?></td>
              <td style="padding:10px;"><?php echo h($a["created_at"] ?? ""); ?></td>

              <td style="padding:10px; white-space:nowrap;">
                <?php if ($status !== "deleted"): ?>
                  <form method="post" action="<?php echo h($self); ?>" style="display:inline;">
                    <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                    <input type="hidden" name="action" value="album_toggle">
                    <input type="hidden" name="album_id" value="<?php echo (int)$a["id"]; ?>">
                    <input type="hidden" name="status" value="<?php echo ($status==="active") ? "disabled" : "active"; ?>">
                    <button class="wix-btn small" type="submit">
                      <?php echo ($status==="active") ? "Disable" : "Enable"; ?>
                    </button>
                  </form>

                  <form method="post" action="<?php echo h($self); ?>" style="display:inline;margin-left:6px;">
                    <input type="hidden" name="csrf" value="<?php echo h($_SESSION["csrf"]); ?>">
                    <input type="hidden" name="action" value="album_delete">
                    <input type="hidden" name="album_id" value="<?php echo (int)$a["id"]; ?>">
                    <button class="wix-btn small" type="submit"
                      onclick="return confirm('Delete album (soft)?')">
                      Delete
                    </button>
                  </form>
                <?php else: ?>
                  <span class="wix-hint">Deleted</span>
                <?php endif; ?>
              </td>

              <td style="padding:10px;">
                <a class="wix-btn" href="/eventphoto/public/album_view.php?id=<?php echo (int)$a["id"]; ?>">Open →</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ACCESS ATTEMPTS -->
  <div class="wix-card" style="margin-top:14px;">
    <div class="wix-h2" style="margin-bottom:10px;">Access Attempts (Last 50)</div>

    <div style="overflow:auto;">
      <table class="wix-table" style="width:100%;border-collapse:collapse;min-width:900px;">
        <thead>
          <tr>
            <th style="text-align:left;padding:10px;">Date</th>
            <th style="text-align:left;padding:10px;">Album ID</th>
            <th style="text-align:left;padding:10px;">Guest Email</th>
            <th style="text-align:left;padding:10px;">Question</th>
            <th style="text-align:left;padding:10px;">Answer</th>
            <th style="text-align:left;padding:10px;">Correct?</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($attempts as $t): ?>
            <tr>
              <td style="padding:10px;"><?php echo h($t["created_at"] ?? ""); ?></td>
              <td style="padding:10px;"><?php echo (int)($t["album_id"] ?? 0); ?></td>
              <td style="padding:10px;"><?php echo h($t["guest_email"] ?? ""); ?></td>
              <td style="padding:10px;"><?php echo h($t["question_text"] ?? ""); ?></td>
              <td style="padding:10px;"><?php echo h($t["answer_given"] ?? ""); ?></td>
              <td style="padding:10px;">
                <span class="wix-pill"><?php echo ((int)($t["is_correct"] ?? 0) === 1) ? "Yes" : "No"; ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- PURCHASES -->
  <div class="wix-card" style="margin-top:14px;">
    <div class="wix-h2" style="margin-bottom:10px;">Purchases (Last 50)</div>

    <div style="overflow:auto;">
      <table class="wix-table" style="width:100%;border-collapse:collapse;min-width:900px;">
        <thead>
          <tr>
            <th style="text-align:left;padding:10px;">Date</th>
            <th style="text-align:left;padding:10px;">Buyer</th>
            <th style="text-align:left;padding:10px;">Type</th>
            <th style="text-align:left;padding:10px;">Photo</th>
            <th style="text-align:left;padding:10px;">Album ID</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($purchases as $p): ?>
            <tr>
              <td style="padding:10px;"><?php echo h($p["created_at"] ?? ""); ?></td>
              <td style="padding:10px;">
                <?php
                  $buyer = trim(($p["buyer_name"] ?? "") . " " . (($p["buyer_email"] ?? "") ? "(" . $p["buyer_email"] . ")" : ""));
                  echo h($buyer ?: "—");
                ?>
              </td>
              <td style="padding:10px;"><span class="wix-pill"><?php echo h($p["purchase_type"] ?? ""); ?></span></td>
              <td style="padding:10px;"><?php echo h($p["photo_filename"] ?? ""); ?></td>
              <td style="padding:10px;"><?php echo (int)($p["album_id"] ?? 0); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php require_once __DIR__ . "/../includes/layout_bottom.php"; ?>
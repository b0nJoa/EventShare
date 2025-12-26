<?php
require_once __DIR__ . "/../includes/config.php";
require_once __DIR__ . "/../includes/auth.php";
require_login();

$user = current_user();
if (($user["role"] ?? "") !== "photographer") {
  http_response_code(403);
  die("Access denied");
}

$error = "";
$generated_code = "";

/* photographer'ın albümleri */
$stmt = $pdo->prepare("SELECT id, title FROM albums WHERE owner_user_id = ? ORDER BY id DESC");
$stmt->execute([(int)$user["id"]]);
$albums = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* album_id querystring ile gelirse preselect */
$selectedAlbumId = (int)($_GET["album_id"] ?? 0);
if (!$selectedAlbumId && !empty($albums)) $selectedAlbumId = (int)$albums[0]["id"];

/* album_access tablosunda 'status' kolonu var mı? */
$hasStatus = false;
try {
  $col = $pdo->query("SHOW COLUMNS FROM album_access LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
  $hasStatus = $col ? true : false;
} catch (Throwable $e) {
  $hasStatus = false;
}

/* POST: kod üret */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $selectedAlbumId = (int)($_POST["album_id"] ?? 0);
  $guest_email = strtolower(trim($_POST["guest_email"] ?? ""));

  if (!$selectedAlbumId) {
    $error = "Please select an album.";
  } elseif (!$guest_email || !filter_var($guest_email, FILTER_VALIDATE_EMAIL)) {
    $error = "Please enter a valid guest email.";
  } else {
    /* album gerçekten bu photographer'a mı ait? */
    $chk = $pdo->prepare("SELECT id FROM albums WHERE id = ? AND owner_user_id = ?");
    $chk->execute([$selectedAlbumId, (int)$user["id"]]);
    if (!$chk->fetchColumn()) {
      $error = "Invalid album selection.";
    } else {
      $code = strtoupper(bin2hex(random_bytes(4))); // 8 chars
      $generated_code = $code;
      $code_hash = password_hash($code, PASSWORD_DEFAULT);

      /* aynı album+email varsa update, yoksa insert */
      $exists = $pdo->prepare("
        SELECT id
          FROM album_access
         WHERE album_id = ?
           AND LOWER(guest_email) = ?
         ORDER BY id DESC
         LIMIT 1
      ");
      $exists->execute([$selectedAlbumId, $guest_email]);
      $rowId = (int)($exists->fetchColumn() ?: 0);

      if ($rowId > 0) {
        if ($hasStatus) {
          $upd = $pdo->prepare("UPDATE album_access SET access_code_hash = ?, status = 'active' WHERE id = ?");
          $upd->execute([$code_hash, $rowId]);
        } else {
          $upd = $pdo->prepare("UPDATE album_access SET access_code_hash = ? WHERE id = ?");
          $upd->execute([$code_hash, $rowId]);
        }
      } else {
        if ($hasStatus) {
          $ins = $pdo->prepare("
            INSERT INTO album_access (album_id, guest_email, access_code_hash, status)
            VALUES (?,?,?, 'active')
          ");
          $ins->execute([$selectedAlbumId, $guest_email, $code_hash]);
        } else {
          $ins = $pdo->prepare("
            INSERT INTO album_access (album_id, guest_email, access_code_hash)
            VALUES (?,?,?)
          ");
          $ins->execute([$selectedAlbumId, $guest_email, $code_hash]);
        }
      }
    }
  }
}

/* Seçili albüm için erişim listesi (ID GÖSTERME!) */
$accessList = [];
if ($selectedAlbumId) {
  $list = $pdo->prepare("
    SELECT guest_email
      FROM album_access
     WHERE album_id = ?
     ORDER BY id DESC
     LIMIT 50
  ");
  $list->execute([$selectedAlbumId]);
  $accessList = $list->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Create Access Code";
require_once __DIR__ . "/../includes/layout_top.php";
?>

<div class="wix-section">
  <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:10px;">
    <div>
      <div class="wix-h2">Create Access Code</div>
      <div class="wix-hint">Generate an access code for a guest (email-based)</div>
    </div>
    <div style="display:flex;gap:10px;">
      <a class="wix-btn" href="/eventphoto/public/dashboard.php">← Back</a>
      <?php if ($selectedAlbumId): ?>
        <a class="wix-btn" href="/eventphoto/public/album_view.php?id=<?php echo (int)$selectedAlbumId; ?>">Open Album</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($error): ?>
    <div class="wix-card" style="margin-top:12px;max-width:720px;">
      <div class="hero-alert"><?php echo htmlspecialchars($error); ?></div>
    </div>
  <?php endif; ?>

  <?php if ($generated_code): ?>
    <div class="wix-card" style="margin-top:12px;max-width:720px;">
      <div class="no-albums-title">✅ Access code created</div>
      <div class="wix-hint" style="margin-top:6px;">Send this code to the guest:</div>

      <div style="display:flex;gap:10px;align-items:center;margin-top:10px;">
        <input class="hero-input" id="genCode" value="<?php echo htmlspecialchars($generated_code); ?>" readonly>
        <button class="wix-btn" type="button"
          onclick="navigator.clipboard.writeText(document.getElementById('genCode').value)">
          Copy
        </button>
      </div>

      <div class="wix-hint" style="margin-top:8px;">
        Note: Code is stored as a hash, so you can’t view it later — generate again if needed.
      </div>
    </div>
  <?php endif; ?>

  <div class="wix-card" style="margin-top:12px;max-width:720px;">
    <?php if (empty($albums)): ?>
      <div class="no-albums-title">No albums yet</div>
      <div class="no-albums-desc">Create an album first.</div>
      <div style="margin-top:12px;">
        <a class="wix-btn" href="/eventphoto/public/album_create.php">Create Album →</a>
      </div>
    <?php else: ?>
      <form method="post" style="display:grid;gap:12px;">
        <div>
          <div class="label">Select Album</div>
          <select class="hero-input" name="album_id" required>
            <?php foreach ($albums as $a): ?>
              <option value="<?php echo (int)$a["id"]; ?>"
                <?php echo ((int)$a["id"] === (int)$selectedAlbumId) ? "selected" : ""; ?>>
                <?php echo htmlspecialchars($a["title"]); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <div class="label">Guest Email</div>
          <input class="hero-input" name="guest_email" type="email" placeholder="guest@example.com" required>
          <div class="wix-hint">This email must match the user’s account email.</div>
        </div>

        <div>
          <button class="wix-btn" type="submit">Generate Code</button>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <?php if (!empty($albums)): ?>
    <div class="wix-card" style="margin-top:12px;max-width:720px;">
      <div class="no-albums-title">Guests with access (this album)</div>

      <?php if (empty($accessList)): ?>
        <div class="wix-hint" style="margin-top:8px;">No guest added yet.</div>
      <?php else: ?>
        <div style="margin-top:10px;display:grid;gap:8px;">
          <?php foreach ($accessList as $row): ?>
            <div class="wix-card" style="background:rgba(255,255,255,.35);">
              <b><?php echo htmlspecialchars($row["guest_email"]); ?></b>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

</div>

<?php require_once __DIR__ . "/../includes/layout_bottom.php"; ?>
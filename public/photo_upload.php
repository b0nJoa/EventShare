<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . "/../includes/config.php";
require_once __DIR__ . "/../includes/auth.php";
require_login();

$user = current_user();
if (($user["role"] ?? "") !== "photographer") {
    http_response_code(403);
    die("Access denied");
}

$error = "";

/** Photographer'ın kendi albümleri */
$albumsStmt = $pdo->prepare("SELECT id, title FROM albums WHERE owner_user_id = ? ORDER BY id DESC");
$albumsStmt->execute([(int)$user["id"]]);
$myAlbums = $albumsStmt->fetchAll(PDO::FETCH_ASSOC);

/** seçili albüm */
$selectedAlbumId = (int)($_GET["album_id"] ?? 0);
if (!$selectedAlbumId && !empty($myAlbums)) {
    $selectedAlbumId = (int)$myAlbums[0]["id"];
}

/** POST: upload */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $selectedAlbumId = (int)($_POST["album_id"] ?? 0);
    $tags = trim($_POST["tags"] ?? "");

    // albüm gerçekten bu photographer'a mı ait?
    $chk = $pdo->prepare("SELECT id FROM albums WHERE id = ? AND owner_user_id = ?");
    $chk->execute([$selectedAlbumId, (int)$user["id"]]);

    if (!$chk->fetch()) {
        $error = "Invalid album selection.";
    } elseif (!isset($_FILES["photo"]) || $_FILES["photo"]["error"] !== UPLOAD_ERR_OK) {
        $error = "Please choose a photo file.";
    } else {
        $tmp = $_FILES["photo"]["tmp_name"];
        $origName = $_FILES["photo"]["name"] ?? "photo";
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        $allowed = ["jpg","jpeg","png","webp"];
        if (!in_array($ext, $allowed, true)) {
            $error = "Only JPG / PNG / WEBP allowed.";
        } else {
            // uploads klasörü
            $uploadDir = __DIR__ . "/../uploads";
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0777, true);
            }

            // güvenli dosya adı
            $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($origName, PATHINFO_FILENAME));
            $filename = $safeBase . "-" . date("Ymd-His") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
            $dest = $uploadDir . "/" . $filename;

            if (!move_uploaded_file($tmp, $dest)) {
                $error = "Upload failed. Check /uploads permissions.";
            } else {
                // 1) photos tablosuna ekle
                $ins = $pdo->prepare("INSERT INTO photos (album_id, filename, tags) VALUES (?,?,?)");
                $ins->execute([$selectedAlbumId, $filename, $tags]);

                // yeni photo id
                $photoId = (int)$pdo->lastInsertId();

                // 2) Albümde kapak yoksa bu ilk foto kapak olsun
                $setCover = $pdo->prepare("
                    UPDATE albums
                    SET cover_photo_id = ?
                    WHERE id = ?
                      AND (cover_photo_id IS NULL OR cover_photo_id = 0)
                ");
                $setCover->execute([$photoId, $selectedAlbumId]);

                header("Location: /eventphoto/public/album_view.php?id=" . (int)$selectedAlbumId);
                exit;
            }
        }
    }
}

$page_title = "Upload Photo";
require_once __DIR__ . "/../includes/layout_top.php";
?>

<div class="wix-section">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
    <div>
      <div class="wix-h2">Upload Photo</div>
      <div class="wix-hint">Upload a photo to your album (jpg/png/webp). You can crop & apply filters before upload.</div>
    </div>
    <a class="wix-btn" href="/eventphoto/public/dashboard.php">← Back to Dashboard</a>
  </div>

  <div class="wix-card" style="margin-top:14px; max-width:980px;">
    <?php if ($error): ?>
      <div class="hero-alert" style="margin-bottom:12px;"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (empty($myAlbums)): ?>
      <div class="wix-hint">You don’t have any albums yet. Create one first.</div>
      <div style="margin-top:10px;">
        <a class="wix-btn" href="/eventphoto/public/album_create.php">Create Album</a>
      </div>
    <?php else: ?>

      <form id="uploadForm" method="post" enctype="multipart/form-data" class="form" style="margin-top:8px;">
        <div style="display:grid; gap:12px;">
          <div>
            <div class="label">Album</div>
            <select class="hero-input" name="album_id" required>
              <?php foreach ($myAlbums as $a): ?>
                <option value="<?php echo (int)$a["id"]; ?>"
                  <?php echo ((int)$a["id"] === (int)$selectedAlbumId) ? "selected" : ""; ?>>
                  <?php echo htmlspecialchars($a["title"] ?? ("Album #" . (int)$a["id"])); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <div class="label">Photo file (jpg/png/webp)</div>
            <input id="photoInput" class="hero-input" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" required>
          </div>

          <div>
            <div class="label">Tags (comma separated)</div>
            <input class="hero-input" type="text" name="tags" placeholder="wedding, family, night">
          </div>

          <!-- EDIT UI -->
          <div class="wix-card" style="background:rgba(255,255,255,.35);">
            <div class="wix-h2" style="margin:0 0 6px;">Edit Photo</div>
            <div class="wix-hint">Crop box’u sürükle, köşedeki noktadan büyüt/küçült, filtreleri ayarla.</div>

            <div style="display:grid;grid-template-columns:1fr 280px;gap:14px;align-items:start;margin-top:12px;">
              <div style="position:relative; width:100%; overflow:auto;">
                <canvas id="editCanvas" style="max-width:100%; border-radius:14px; background:rgba(255,255,255,.35);"></canvas>

                <div id="cropBox" style="
                  position:absolute; left:20px; top:20px; width:220px; height:220px;
                  border:2px dashed rgba(60,66,30,.85);
                  background: rgba(255,255,255,.08);
                  border-radius:12px;
                  cursor:move;
                  display:none;
                  box-sizing:border-box;
                ">
                  <div id="cropHandle" style="
                    position:absolute; right:-10px; bottom:-10px; width:18px; height:18px;
                    background: rgba(60,66,30,.85);
                    border-radius:999px;
                    cursor:nwse-resize;
                  "></div>
                </div>
              </div>

              <div>
                <div class="label">Filters</div>

                <div class="wix-hint" style="margin-top:8px;">Brightness</div>
                <input id="fBrightness" type="range" min="50" max="150" value="100" style="width:100%;">

                <div class="wix-hint" style="margin-top:8px;">Contrast</div>
                <input id="fContrast" type="range" min="50" max="150" value="100" style="width:100%;">

                <div class="wix-hint" style="margin-top:8px;">Saturation</div>
                <input id="fSaturate" type="range" min="0" max="200" value="100" style="width:100%;">

                <div class="wix-hint" style="margin-top:8px;">Grayscale</div>
                <input id="fGray" type="range" min="0" max="100" value="0" style="width:100%;">

                <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap;">
                  <button type="button" class="wix-btn" id="btnReset">Reset</button>
                  <button type="button" class="wix-btn" id="btnApplyCrop">Apply Crop</button>
                </div>

                <div class="wix-hint" style="margin-top:10px;">
                  Upload: düzenlenmiş hali (JPG) gönderir.
                </div>
              </div>
            </div>
          </div>

          <div style="display:flex; gap:10px; align-items:center;">
            <button class="wix-btn" type="submit">Upload</button>
            <a class="wix-btn" href="/eventphoto/public/album_view.php?id=<?php echo (int)$selectedAlbumId; ?>">Open Album</a>
          </div>
        </div>
      </form>

      <script>
(() => {
  const form = document.getElementById("uploadForm");
  const fileInput = document.getElementById("photoInput");
  const canvas = document.getElementById("editCanvas");
  const ctx = canvas.getContext("2d");

  const cropBox = document.getElementById("cropBox");
  const cropHandle = document.getElementById("cropHandle");

  const fBrightness = document.getElementById("fBrightness");
  const fContrast   = document.getElementById("fContrast");
  const fSaturate   = document.getElementById("fSaturate");
  const fGray       = document.getElementById("fGray");

  const btnReset = document.getElementById("btnReset");
  const btnApplyCrop = document.getElementById("btnApplyCrop");

  let img = new Image();
  let imgLoaded = false;

  function clamp(v, min, max) { return Math.max(min, Math.min(max, v)); }

  function applyPixelFilters() {
    const br = Number(fBrightness.value || 100) / 100; // 0.5 - 1.5
    const co = Number(fContrast.value   || 100) / 100; // 0.5 - 1.5
    const sa = Number(fSaturate.value   || 100) / 100; // 0 - 2
    const gr = Number(fGray.value       || 0)   / 100; // 0 - 1

    const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const d = imageData.data;

    for (let i = 0; i < d.length; i += 4) {
      let r = d[i], g = d[i+1], b = d[i+2];

      // brightness
      r *= br; g *= br; b *= br;

      // contrast
      r = (r - 128) * co + 128;
      g = (g - 128) * co + 128;
      b = (b - 128) * co + 128;

      // saturation (quick)
      const lum = 0.2126*r + 0.7152*g + 0.0722*b;
      r = lum + (r - lum) * sa;
      g = lum + (g - lum) * sa;
      b = lum + (b - lum) * sa;

      // grayscale blend
      r = r*(1-gr) + lum*gr;
      g = g*(1-gr) + lum*gr;
      b = b*(1-gr) + lum*gr;

      d[i]   = clamp(r, 0, 255);
      d[i+1] = clamp(g, 0, 255);
      d[i+2] = clamp(b, 0, 255);
    }

    ctx.putImageData(imageData, 0, 0);
  }

  function draw() {
    if (!imgLoaded) return;
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    applyPixelFilters();
  }

  // ✅ Safari: FileReader dataURL
  fileInput.addEventListener("change", () => {
    const file = fileInput.files?.[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = () => {
      img = new Image();
      img.onload = () => {
        imgLoaded = true;

        const maxW = 1000;
        const ratio = img.width / img.height;

        canvas.width = Math.min(maxW, img.width);
        canvas.height = Math.round(canvas.width / ratio);

        cropBox.style.display = "block";
        cropBox.style.left = "20px";
        cropBox.style.top = "20px";
        cropBox.style.width = Math.min(240, canvas.width - 40) + "px";
        cropBox.style.height = Math.min(240, canvas.height - 40) + "px";

        requestAnimationFrame(draw);
      };
      img.onerror = () => {
        imgLoaded = false;
        alert("Image could not be loaded. Try another JPG/PNG.");
      };
      img.src = reader.result;
    };
    reader.readAsDataURL(file);
  });

  [fBrightness, fContrast, fSaturate, fGray].forEach(el => el.addEventListener("input", draw));

  btnReset.addEventListener("click", () => {
    fBrightness.value = 100;
    fContrast.value = 100;
    fSaturate.value = 100;
    fGray.value = 0;
    draw();
  });

  // Drag + resize crop box
  let dragging = false, resizing = false;
  let startX=0, startY=0, startLeft=0, startTop=0, startW=0, startH=0;

  function clampBox() {
    const l = parseInt(cropBox.style.left, 10);
    const t = parseInt(cropBox.style.top, 10);
    const w = parseInt(cropBox.style.width, 10);
    const h = parseInt(cropBox.style.height, 10);
    cropBox.style.left = Math.max(0, Math.min(l, canvas.width - w)) + "px";
    cropBox.style.top  = Math.max(0, Math.min(t, canvas.height - h)) + "px";
  }

  cropBox.addEventListener("mousedown", (e) => {
    if (e.target === cropHandle) return;
    dragging = true;
    startX = e.clientX; startY = e.clientY;
    startLeft = parseInt(cropBox.style.left, 10);
    startTop  = parseInt(cropBox.style.top, 10);
    e.preventDefault();
  });

  cropHandle.addEventListener("mousedown", (e) => {
    resizing = true;
    startX = e.clientX; startY = e.clientY;
    startW = parseInt(cropBox.style.width, 10);
    startH = parseInt(cropBox.style.height, 10);
    e.preventDefault();
    e.stopPropagation();
  });

  window.addEventListener("mousemove", (e) => {
    if (!dragging && !resizing) return;

    const dx = e.clientX - startX;
    const dy = e.clientY - startY;

    if (dragging) {
      cropBox.style.left = (startLeft + dx) + "px";
      cropBox.style.top  = (startTop + dy) + "px";
      clampBox();
    }

    if (resizing) {
      const minSize = 80;
      let newW = Math.max(minSize, startW + dx);
      let newH = Math.max(minSize, startH + dy);

      const left = parseInt(cropBox.style.left, 10);
      const top  = parseInt(cropBox.style.top, 10);

      newW = Math.min(newW, canvas.width - left);
      newH = Math.min(newH, canvas.height - top);

      cropBox.style.width  = newW + "px";
      cropBox.style.height = newH + "px";
    }
  });

  window.addEventListener("mouseup", () => { dragging = false; resizing = false; });

  btnApplyCrop.addEventListener("click", () => {
    if (!imgLoaded) return;

    draw();

    const l = parseInt(cropBox.style.left, 10);
    const t = parseInt(cropBox.style.top, 10);
    const w = parseInt(cropBox.style.width, 10);
    const h = parseInt(cropBox.style.height, 10);

    const tmp = document.createElement("canvas");
    tmp.width = w; tmp.height = h;
    const tctx = tmp.getContext("2d");
    tctx.drawImage(canvas, l, t, w, h, 0, 0, w, h);

    canvas.width = w;
    canvas.height = h;
    ctx.clearRect(0,0,w,h);
    ctx.drawImage(tmp, 0, 0);

    cropBox.style.left = "10px";
    cropBox.style.top = "10px";
    cropBox.style.width = Math.min(220, w - 20) + "px";
    cropBox.style.height = Math.min(220, h - 20) + "px";

    img = new Image();
    img.onload = () => { imgLoaded = true; draw(); };
    img.src = canvas.toDataURL("image/jpeg", 0.92);
  });

  // Submit: canvas -> upload (Safari uyumlu)
  form.addEventListener("submit", async (e) => {
    if (!imgLoaded) return;

    e.preventDefault();
    draw();

    const blob = await new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", 0.92));
    if (!blob) { alert("Could not create edited image blob."); return; }

    const fd = new FormData(form);
    fd.set("photo", new File([blob], "edited.jpg", { type: "image/jpeg" }));

    const res = await fetch(window.location.href, { method: "POST", body: fd, redirect: "follow" });

    if (res.redirected) { window.location.href = res.url; return; }

    const html = await res.text();
    document.open(); document.write(html); document.close();
  });
})();
</script>

    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . "/../includes/layout_bottom.php"; ?> 
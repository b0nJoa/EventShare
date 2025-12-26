<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . "/../includes/config.php";
require_once __DIR__ . "/../includes/auth.php";
require_login();

$user = current_user();
$role = strtolower(trim($user["role"] ?? ""));

$album_id = (int)($_GET["id"] ?? 0);
if (!$album_id) die("Album not found.");

$stmt = $pdo->prepare("SELECT * FROM albums WHERE id = ?");
$stmt->execute([$album_id]);
$album = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$album) die("Album not found.");

/**
 * ✅ STATUS CHECK
 * - deleted: herkes için "not found" (gizlilik)
 * - disabled: admin + album owner photographer görebilir
 */
$status = strtolower(trim($album["status"] ?? "active"));
$isOwnerPhotographer = ($role === "photographer" && (int)$album["owner_user_id"] === (int)$user["id"]);
$isAdmin = ($role === "admin");

if ($status === "deleted") {
  http_response_code(404);
  die("Album not found.");
}

if ($status === "disabled" && !$isAdmin && !$isOwnerPhotographer) {
  http_response_code(403);
  ?>
  <!doctype html>
  <html>
  <head>
    <meta charset="utf-8">
    <title>Album Unavailable</title>
    <link rel="stylesheet" href="/eventphoto/assets/css/style.css?v=20251221-1002">
  </head>
  <body class="site-page">
    <div class="container">
      <div class="wix-card" style="margin-top:18px;max-width:720px;">
        <div class="wix-h2">This album is temporarily disabled.</div>
        <div class="wix-hint" style="margin-top:8px;">
          Please contact the photographer for help.
        </div>
        <div style="margin-top:14px;">
          <a class="wix-btn" href="/eventphoto/public/dashboard.php">← Back to Dashboard</a>
        </div>
      </div>
    </div>
  </body>
  </html>
  <?php
  exit;
}

/**
 * ✅ AUTHZ
 * admin: always
 * photographer: only own album
 * user: public ise ok, değilse album_access gerekli
 */
if ($isAdmin) {
  // allow
} elseif ($isOwnerPhotographer) {
  // allow
} else {
  if (($album["privacy"] ?? "") === "public") {
    // allow
  } else {
    $chk = $pdo->prepare("SELECT 1 FROM album_access WHERE album_id = ? AND user_id = ? LIMIT 1");
    $chk->execute([$album_id, (int)$user["id"]]);
    if (!$chk->fetchColumn()) die("Access denied. Please enter access code.");
  }
}

// Photos
$stmt = $pdo->prepare("
  SELECT p.*,
         (SELECT COUNT(*) FROM likes l WHERE l.photo_id = p.id) AS like_count,
         (SELECT COUNT(*) FROM likes l2 WHERE l2.photo_id = p.id AND l2.user_id = ?) AS i_liked
    FROM photos p
   WHERE p.album_id = ?
   ORDER BY p.id DESC
");
$stmt->execute([(int)$user["id"], $album_id]);
$photos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Share URL
$albumLink = "/eventphoto/public/album_view.php?id=" . (int)$album_id;
$shareUrl = (isset($_SERVER["HTTPS"]) ? "https" : "http") . "://" . ($_SERVER["HTTP_HOST"] ?? "localhost") . $albumLink;
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Album</title>
  <link rel="stylesheet" href="/eventphoto/assets/css/style.css?v=20251221-1002">

  <style>
    .share-link-wrap{
      position: relative;
      display:flex;
      align-items:center;
      gap:10px;
    }
    .share-link-input{
      width: 100%;
      padding-right: 52px;
    }
    .copy-btn{
      position:absolute;
      right:10px;
      top:50%;
      transform:translateY(-50%);
      border:none;
      border-radius:999px;
      padding:8px 10px;
      cursor:pointer;
      display:none;
      background: rgba(255,255,255,.75);
      box-shadow: 0 6px 18px rgba(0,0,0,.10);
    }
    .share-link-wrap:hover .copy-btn{
      display:block;
    }
  </style>
</head>

<body class="site-page">
  <div class="container">

    <div class="wix-topbar">
      <div>
        <h1 class="wix-title"><?php echo htmlspecialchars($album["title"] ?? "Album"); ?></h1>
        <p class="wix-sub">
          Album • <?php echo htmlspecialchars($album["privacy"] ?? "private"); ?>
          <?php if ($isAdmin && $status !== "active"): ?>
            • <b style="margin-left:6px;"><?php echo htmlspecialchars($status); ?></b>
          <?php endif; ?>
          <?php if ($isOwnerPhotographer && $status === "disabled"): ?>
            • <b style="margin-left:6px;">disabled</b>
          <?php endif; ?>
        </p>
      </div>

      <div class="wix-actions">
        <a class="wix-btn" href="/eventphoto/public/dashboard.php">← Back</a>

        <?php if ($isOwnerPhotographer): ?>
          <a class="wix-btn" href="/eventphoto/public/photo_upload.php?album_id=<?php echo (int)$album["id"]; ?>">
            Upload Photo
          </a>

          <a class="wix-btn" href="/eventphoto/public/access_create.php?album_id=<?php echo (int)$album["id"]; ?>">
            Access Code
          </a>
        <?php endif; ?>

        <!-- ✅ Share: admin + user + photographer hepsi görür -->
        <a class="wix-btn" href="#" id="btnShareToggle">Share Link</a>

        <div id="shareBox" style="display:none; margin-top:8px;">
          <div class="share-link-wrap">
            <input
              id="shareLinkInput"
              class="hero-input share-link-input"
              value="<?php echo htmlspecialchars($shareUrl); ?>"
              readonly
            >
            <button type="button" class="copy-btn" onclick="copyShareLink()" title="Copy link">📋</button>
          </div>

          <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap;">
            <a class="wix-btn" id="waShare" target="_blank" rel="noopener">WhatsApp</a>
            <a class="wix-btn" id="xShare" target="_blank" rel="noopener">X</a>
            <a class="wix-btn" id="fbShare" target="_blank" rel="noopener">Facebook</a>
            <a class="wix-btn" id="mailShare">Email</a>
          </div>
        </div>

      </div>
    </div>

    <?php if (empty($photos)): ?>
      <div class="wix-card" style="margin-top:12px;">
        <b>No photos yet.</b><br>
        <span class="wix-hint">Upload photos to start the gallery.</span>
      </div>
    <?php else: ?>

      <div class="masonry" style="margin-top:12px;">
        <?php foreach ($photos as $p): ?>
          <?php
            $photoId = (int)$p["id"];
            $filename = $p["filename"] ?? "";
            $imgSrc = "/eventphoto/uploads/" . rawurlencode($filename);
            $tags = $p["tags"] ?? "";
            $likeCount = (int)($p["like_count"] ?? 0);
            $iLiked = ((int)($p["i_liked"] ?? 0) === 1);
            $licensesLeft = (int)($p["available_licenses"] ?? 0);
          ?>

          <div class="photo-card" data-photo-id="<?php echo $photoId; ?>" data-img="<?php echo htmlspecialchars($imgSrc); ?>">
            <div class="photo-media">
              <img class="photo-img" loading="lazy" src="<?php echo htmlspecialchars($imgSrc); ?>" alt="photo">

              <div class="photo-top">
                <?php if ($licensesLeft <= 0): ?>
                  <span class="badge badge-soldout">Sold out</span>
                <?php else: ?>
                  <span class="badge badge-live"><?php echo $licensesLeft; ?> left</span>
                <?php endif; ?>
              </div>

              <div class="photo-overlay">
                <button class="wix-btn small like-btn"
                        data-photo-id="<?php echo $photoId; ?>"
                        data-liked="<?php echo $iLiked ? 1 : 0; ?>">
                  <?php echo $iLiked ? "Unlike" : "Like"; ?>
                  <span class="count" id="like-count-<?php echo $photoId; ?>"><?php echo $likeCount; ?></span>
                </button>

                <button class="wix-btn small open-modal-btn" data-photo-id="<?php echo $photoId; ?>">View</button>

                <?php if ($licensesLeft > 0): ?>
                  <a class="wix-btn small" href="/eventphoto/public/buy.php?photo_id=<?php echo $photoId; ?>">Buy Hi-Res</a>
                <?php endif; ?>
              </div>
            </div>

            <div class="photo-meta">
              <div class="photo-title"><?php echo htmlspecialchars($filename); ?></div>
              <div class="photo-tags"><?php echo htmlspecialchars($tags); ?></div>

              <div class="photo-comments">
                <button class="link-btn load-comments-btn" data-photo-id="<?php echo $photoId; ?>">Load comments</button>
                <div id="comments-<?php echo $photoId; ?>" class="comments-box"></div>

                <div class="comment-row">
                  <input type="text" id="comment-input-<?php echo $photoId; ?>" placeholder="Write a comment...">
                  <button class="wix-btn small send-comment-btn" data-photo-id="<?php echo $photoId; ?>">Send</button>
                </div>
              </div>
            </div>
          </div>

        <?php endforeach; ?>
      </div>

      <!-- Modal -->
      <div id="photoModal" class="modal hidden" aria-hidden="true">
        <div class="modal-backdrop"></div>
        <div class="modal-panel">
          <button id="modalClose" class="modal-close" type="button">✕</button>
          <img id="modalImg" class="modal-img" src="" alt="preview">
        </div>
      </div>

      <script>
        async function postForm(url, data) {
          const res = await fetch(url, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: new URLSearchParams(data)
          });
          return res.json();
        }

        function escapeHtml(s) {
          return String(s)
            .replaceAll("&", "&amp;")
            .replaceAll("<", "&lt;")
            .replaceAll(">", "&gt;")
            .replaceAll('"', "&quot;")
            .replaceAll("'", "&#039;");
        }

        async function loadComments(photoId) {
          const res = await fetch(`/eventphoto/public/api/get_comments.php?photo_id=${photoId}`);
          const data = await res.json();
          const box = document.getElementById(`comments-${photoId}`);
          if (!data.ok) {
            box.innerHTML = `<div style="color:red;">${data.error}</div>`;
            return;
          }
          if (data.comments.length === 0) {
            box.innerHTML = "<div class='wix-hint'>No comments.</div>";
            return;
          }
          box.innerHTML = data.comments.map(c =>
            `<div class="comment-item">
              <b>${escapeHtml(c.full_name)}</b>: ${escapeHtml(c.comment_text)}
              <div class="comment-time">${escapeHtml(c.created_at)}</div>
            </div>`
          ).join("");
        }

        document.querySelectorAll(".like-btn").forEach(btn => {
          btn.addEventListener("click", async () => {
            const photoId = btn.dataset.photoId;
            const data = await postForm("/eventphoto/public/api/toggle_like.php", { photo_id: photoId });
            if (!data.ok) return alert(data.error);

            document.getElementById(`like-count-${photoId}`).textContent = data.count;
            btn.dataset.liked = data.liked ? "1" : "0";
            btn.childNodes[0].textContent = data.liked ? "Unlike " : "Like ";
          });
        });

        document.querySelectorAll(".load-comments-btn").forEach(btn => {
          btn.addEventListener("click", async () => loadComments(btn.dataset.photoId));
        });

        document.querySelectorAll(".send-comment-btn").forEach(btn => {
          btn.addEventListener("click", async () => {
            const photoId = btn.dataset.photoId;
            const input = document.getElementById(`comment-input-${photoId}`);
            const text = input.value.trim();
            if (!text) return;

            const data = await postForm("/eventphoto/public/api/add_comment.php", {
              photo_id: photoId,
              comment_text: text
            });
            if (!data.ok) return alert(data.error);

            input.value = "";
            await loadComments(photoId);
          });
        });

        const modal = document.getElementById("photoModal");
        const modalImg = document.getElementById("modalImg");
        const modalClose = document.getElementById("modalClose");

        function openModal(imgSrc) {
          modalImg.src = imgSrc;
          modal.classList.remove("hidden");
          modal.setAttribute("aria-hidden", "false");
          document.body.style.overflow = "hidden";
        }
        function closeModal() {
          modal.classList.add("hidden");
          modal.setAttribute("aria-hidden", "true");
          modalImg.src = "";
          document.body.style.overflow = "";
        }

        modalClose.addEventListener("click", closeModal);
        modal.querySelector(".modal-backdrop").addEventListener("click", closeModal);
        document.addEventListener("keydown", (e) => { if (e.key === "Escape") closeModal(); });

        document.querySelectorAll(".open-modal-btn").forEach(btn => {
          btn.addEventListener("click", () => {
            const card = btn.closest(".photo-card");
            openModal(card.dataset.img);
          });
        });
      </script>
    <?php endif; ?>

    <!-- ✅ Share + Copy JS -->
    <script>
      function copyShareLink() {
        const input = document.getElementById("shareLinkInput");
        if (!input) return;

        const txt = input.value;

        navigator.clipboard.writeText(txt).then(() => {
          const btn = document.querySelector(".copy-btn");
          if (!btn) return;
          const old = btn.textContent;
          btn.textContent = "✓";
          setTimeout(() => btn.textContent = old, 1200);
        }).catch(() => {
          input.focus();
          input.select();
          document.execCommand("copy");
        });
      }

      (() => {
        const btn = document.getElementById("btnShareToggle");
        const box = document.getElementById("shareBox");
        const input = document.getElementById("shareLinkInput");
        if (!btn || !box || !input) return;

        const url = input.value;
        const text = encodeURIComponent("Event album link:");
        const encUrl = encodeURIComponent(url);

        const wa = document.getElementById("waShare");
        const xs = document.getElementById("xShare");
        const fb = document.getElementById("fbShare");
        const ml = document.getElementById("mailShare");

        if (wa) wa.href = `https://wa.me/?text=${text}%20${encUrl}`;
        if (xs) xs.href = `https://twitter.com/intent/tweet?text=${text}&url=${encUrl}`;
        if (fb) fb.href = `https://www.facebook.com/sharer/sharer.php?u=${encUrl}`;
        if (ml) ml.href = `mailto:?subject=Event Album&body=${text}%0A${encUrl}`;

        btn.addEventListener("click", (e) => {
          e.preventDefault();
          box.style.display = (box.style.display === "none" || box.style.display === "") ? "block" : "none";
        });
      })();
    </script>

  </div>
</body>
</html>
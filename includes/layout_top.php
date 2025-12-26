<?php

// Ortak üst layout (Wix teması)
// Beklenen değişkenler:
// $page_title -> sayfa başlığı
// $body_class -> body class (opsiyonel)
// $role       -> kullanıcı rolü (opsiyonel, dashboard.php gibi sayfalardan gelebilir)

if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($page_title)) {
  $page_title = "Online Event Photo Sharing";
}

/*
  Arkaplan kuralı:
  - Login/Signup gibi sayfalar: hero-page (sincaplı)
  - Dashboard ve diğerleri: site-page (dashboard-bg)
*/
if (!isset($body_class) || !$body_class) {
  $body_class = "site-page";
}

// session user (fallback)
$u = $_SESSION["user"] ?? null;

// role fallback: eğer sayfadan gelmediyse session'dan al
if (!isset($role) || $role === "") {
  $role = $u["role"] ?? "";
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo htmlspecialchars($page_title); ?></title>
  <link rel="stylesheet" href="/eventphoto/assets/css/style.css?v=12346">
</head>

<body class="<?php echo htmlspecialchars($body_class); ?>">
  <div class="container">

    <header class="wix-topbar">
      <div class="wix-brand">
        <h1 class="wix-title">Online Event Photo Sharing</h1>
        <p class="wix-sub"><?php echo htmlspecialchars($page_title); ?></p>
      </div>

      <nav class="wix-actions">
        <a class="wix-btn" href="/eventphoto/public/dashboard.php">Dashboard</a>

        <?php if ($role === "user"): ?>
          <a class="wix-btn" href="/eventphoto/public/access.php">Client Albums</a>
        <?php endif; ?>

        <?php if ($role === "photographer"): ?>
          <a class="wix-btn" href="/eventphoto/public/album_create.php">Create Album</a>
        <?php endif; ?>

        <?php if ($role === "admin"): ?>
          <a class="wix-btn" href="/eventphoto/admin/admin_panel.php">Admin Panel</a>
        <?php endif; ?>

        <?php if (!empty($u)): ?>
          <a class="wix-btn" href="/eventphoto/public/logout.php">Logout</a>
        <?php else: ?>
          <a class="wix-btn" href="/eventphoto/public/login.php">Login</a>
        <?php endif; ?>
      </nav>
    </header>
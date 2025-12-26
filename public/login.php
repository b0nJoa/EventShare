<?php
require_once __DIR__ . "/../includes/config.php";
if (session_status() === PHP_SESSION_NONE) session_start();

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";

    // ✅ status YOK -> banned VAR
    $stmt = $pdo->prepare("
        SELECT id, full_name, email, password_hash, role, plan, quota_mb, used_mb, banned
        FROM users
        WHERE email = ?
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $error = "Wrong email or password.";
    }
    // ✅ BAN KONTROLÜ: şifre doğru olsa bile login olamaz
    else if ((int)($user["banned"] ?? 0) === 1) {
        $error = "Your account has been banned. Please contact support.";
    }
    else if (!password_verify($password, $user["password_hash"])) {
        $error = "Wrong email or password.";
    }
    else {
        session_regenerate_id(true);
        unset($user["password_hash"]);
        // banned'i session'da tutmak faydalı (sayfalarda kontrol için)
        $_SESSION["user"] = $user;

        header("Location: /eventphoto/public/dashboard.php");
        exit;
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Online Event Photo Sharing - Login</title>
  <link rel="stylesheet" href="/eventphoto/assets/css/style.css?v=20251221-99">
</head>

<body class="hero-page">
  <div class="container">

    <div class="hero-nav">
      <div class="hero-brand">
        <div class="hero-mark">📷</div>
        <div>
          <p class="title">Online Event Photo Sharing</p>
        </div>
      </div>

      <div class="hero-menu">
        <a href="/eventphoto/public/login.php">Home</a>
        <a href="/eventphoto/public/signup.php">Create Account</a>
        <a href="/eventphoto/public/access.php">Client Albums</a>
      </div>
    </div>

    <div class="hero-center">
      <div class="hero-eyebrow">Event Photographer</div>
      <h1 class="hero-title">
        Professional Event Photography & Secure Photo Sharing
     </h1>

      <div class="hero-card">
        <p class="card-title">Login</p>

        <?php if (!empty($error)): ?>
          <div class="hero-alert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="post" class="form">
          <div>
            <div class="label">Email</div>
            <input class="hero-input" type="email" name="email" required>
          </div>

          <div>
            <div class="label">Password</div>
            <input class="hero-input" type="password" name="password" required>
          </div>

          <button class="hero-btn" type="submit">Login</button>
          <div class="hero-help">
            No account? <a href="/eventphoto/public/signup.php">Sign up</a>
            <br>
            Guest access? <a href="/eventphoto/public/access.php">Use access code</a>
          </div>
        </form>
      </div>
    </div>

  </div>
</body>
</html>
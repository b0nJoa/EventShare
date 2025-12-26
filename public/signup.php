<?php
require_once __DIR__ . "/../includes/config.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $role = $_POST["role"] ?? "user"; // guest yerine user

    if ($full_name === "" || $email === "" || $password === "") {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email.";
    } elseif (!in_array($role, ["photographer", "user"], true)) {
        $error = "Invalid role.";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $exists = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($exists) {
            $error = "Email already registered.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("
                INSERT INTO users (full_name, email, password_hash, role)
                VALUES (?,?,?,?)
            ");
            $stmt->execute([$full_name, $email, $hash, $role]);

            header("Location: /eventphoto/public/login.php");
            exit;
        }
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Online Event Photo Sharing - Sign up</title>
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
      <div class="hero-eyebrow">Create your account</div>
      <h1 class="hero-headline">Join the Gallery.<br>Share Moments Securely.</h1>

      <div class="hero-card">
        <p class="card-title">Sign up</p>

        <?php if (!empty($error)): ?>
          <div class="hero-alert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="post" class="form">

          <div>
            <div class="label">Full name</div>
            <input class="hero-input" type="text" name="full_name" required>
          </div>

          <div>
            <div class="label">Email</div>
            <input class="hero-input" type="email" name="email" required>
          </div>

          <div>
            <div class="label">Password</div>
            <input class="hero-input" type="password" name="password" required>
          </div>

          <div>
            <div class="label">Role</div>
            <select class="hero-input" name="role" required>
              <option value="user">User</option>
              <option value="photographer">Photographer</option>
            </select>
          </div>

          <button class="hero-btn" type="submit">Sign up</button>

          <div class="hero-help">
            Already have an account? <a href="/eventphoto/public/login.php">Login</a>
            <br>
            Guest access? <a href="/eventphoto/public/access.php">Use access code</a>
          </div>

        </form>
      </div>
    </div>

  </div>
</body>
</html>
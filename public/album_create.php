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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $title    = trim($_POST["title"] ?? "");
    $privacy  = $_POST["privacy"] ?? "private";
    $question = trim($_POST["security_question"] ?? "");
    $answer   = trim($_POST["security_answer"] ?? "");

    if ($title === "" || $question === "" || $answer === "") {
        $error = "All fields are required.";
    } else {
        $answer_hash = password_hash($answer, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare("
            INSERT INTO albums (owner_user_id, title, privacy, security_question, security_answer_hash)
            VALUES (?,?,?,?,?)
        ");
        $stmt->execute([(int)$user["id"], $title, $privacy, $question, $answer_hash]);

        header("Location: /eventphoto/public/dashboard.php");
        exit;
    }
}

$page_title = "Create Album";
require_once __DIR__ . "/../includes/layout_top.php";
?>

<div class="wix-section">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
    <div>
      <div class="wix-h2">Create Album</div>
      <div class="wix-hint">Create a new album and set a security question for guest access.</div>
    </div>
    <a class="wix-btn" href="/eventphoto/public/dashboard.php">← Back to Dashboard</a>
  </div>

  <div class="wix-card" style="margin-top:14px;max-width:720px;">
    <?php if ($error): ?>
      <div class="hero-alert" style="margin-bottom:12px;"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="post">
      <div class="label">Album title</div>
      <input class="hero-input" name="title" required placeholder="e.g., Wedding - Ayşe & Mehmet">

      <div class="label" style="margin-top:12px;">Privacy</div>
      <select class="hero-input" name="privacy">
        <option value="private">Private</option>
        <option value="shared">Shared</option>
        <option value="public">Public</option>
      </select>

      <div class="label" style="margin-top:12px;">Security question</div>
      <input class="hero-input" name="security_question" required placeholder="e.g., What is the event code?">

      <div class="label" style="margin-top:12px;">Security answer</div>
      <input class="hero-input" name="security_answer" required placeholder="e.g., 1234">

      <div style="margin-top:14px;">
        <button class="wix-btn" type="submit">Create Album</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . "/../includes/layout_bottom.php"; ?>
<?php
require_once __DIR__ . "/../includes/config.php";
require_once __DIR__ . "/../includes/auth.php";
require_login();

if (session_status() === PHP_SESSION_NONE) session_start();

$user = current_user();

$page_title = "Client Albums";

$error = "";
$step = "1";          // 1: code, 2: question+answer
$email = strtolower(trim($user["email"] ?? ""));   // login email
$access_code = "";
$question = "";
$album_id = 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $step = $_POST["step"] ?? "1";
  $access_code = trim($_POST["access_code"] ?? "");

  if ($email === "" || $access_code === "") {
    $error = "Email and access code are required.";
  } else {
    // En yeni ACTIVE daveti bul
    $stmt = $pdo->prepare("
      SELECT aa.id AS access_id,
             aa.album_id,
             aa.access_code_hash,
             aa.user_id,
             al.security_question,
             al.security_answer_hash
        FROM album_access aa
        JOIN albums al ON al.id = aa.album_id
       WHERE aa.guest_email = ?
         AND aa.status = 'active'
       ORDER BY aa.id DESC
       LIMIT 1
    ");
    $stmt->execute([$email]);
    $access = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$access) {
      $error = "No active access found for this email.";
    } elseif (!password_verify($access_code, $access["access_code_hash"])) {
      $error = "Invalid access code.";
    } else {
      // code doğru → soru göster
      $album_id = (int)$access["album_id"];
      $question = (string)($access["security_question"] ?? "");
      $step = "2";

      // 2. adımda cevap kontrol
      if (($_POST["step"] ?? "1") === "2") {
        $answer = trim($_POST["answer"] ?? "");
        if ($answer === "") {
          $error = "Please answer the security question.";
        } else {
          $is_correct = password_verify($answer, $access["security_answer_hash"]) ? 1 : 0;

          // attempt kaydı
          $stmt = $pdo->prepare("
            INSERT INTO access_attempts
              (album_id, guest_email, question_text, answer_given, is_correct)
            VALUES (?,?,?,?,?)
          ");
          $stmt->execute([$album_id, $email, $question, $answer, $is_correct]);

          if ($is_correct) {

            // ✅ EN ÖNEMLİ KISIM: bu erişimi login olan kullanıcıya bağla
            $upd = $pdo->prepare("UPDATE album_access SET user_id = ? WHERE id = ? LIMIT 1");
            $upd->execute([(int)$user["id"], (int)$access["access_id"]]);

            // (opsiyonel) session flag kalsın
            $_SESSION["guest_album_access"][$album_id] = true;

            header("Location: /eventphoto/public/album_view.php?id=" . $album_id);
            exit;

          } else {
            $error = "Wrong answer.";
          }
        }
      }
    }
  }
}

require_once __DIR__ . "/../includes/layout_top.php";
?>

<div class="wix-section">
  <div class="wix-card" style="max-width:560px;">
    <div class="wix-h2">Guest Album Access</div>
    <div class="wix-hint">Enter your access code, then answer the security question.</div>

    <?php if ($error): ?>
      <div class="wix-card" style="margin-top:12px;border:1px solid rgba(120,40,40,.28);">
        <b class="msg-error"><?php echo htmlspecialchars($error); ?></b>
      </div>
    <?php endif; ?>

    <form method="post" style="margin-top:12px;">
      <input type="hidden" name="step" value="<?php echo htmlspecialchars($step); ?>">

      <label class="field-label">Email</label>
      <input class="field-input" type="email" value="<?php echo htmlspecialchars($email); ?>" readonly>

      <label class="field-label" style="margin-top:10px;">Access Code</label>
      <input class="field-input" type="text" name="access_code" value="<?php echo htmlspecialchars($access_code); ?>" required>

      <?php if ($step === "2" && $question): ?>
        <div class="security-box" style="margin-top:14px;">
          <div class="security-label">Security Question</div>
          <div class="security-q"><?php echo htmlspecialchars($question); ?></div>
        </div>

        <label class="field-label" style="margin-top:10px;">Your Answer</label>
        <input class="field-input" type="text" name="answer" required>
      <?php endif; ?>

      <button class="wix-btn" style="margin-top:14px;">
        <?php echo ($step === "2" && $question) ? "Access Album →" : "Continue →"; ?>
      </button>
    </form>

    <div class="wix-hint" style="margin-top:12px;">
      Tip: Photographer creates the album and shares your access code.
    </div>
  </div>
</div>

<?php require_once __DIR__ . "/../includes/layout_bottom.php"; ?>
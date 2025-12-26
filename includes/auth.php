<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_login(): void {
    if (!isset($_SESSION["user"])) {
        header("Location: /eventphoto/public/login.php");
        exit;
    }
}

function current_user(): ?array {
    return $_SESSION["user"] ?? null;
}

function is_admin(): bool {
    return isset($_SESSION["user"]) && $_SESSION["user"]["role"] === "admin";
}

function require_admin() {
  if (!isset($_SESSION["user"]) || ($_SESSION["user"]["role"] ?? "") !== "admin") {
    header("Location: /eventphoto/public/dashboard.php");
    exit;
  }
}
<?php
session_start();
$_SESSION = [];
session_destroy();
header("Location: /eventphoto/public/login.php");
exit;
<?php
require_once __DIR__ . "/../includes/config.php";

$stmt = $pdo->query("SELECT NOW() AS server_time");
$row = $stmt->fetch();

echo "DB connection OK ✅<br>";
echo "Server time: " . $row["server_time"];
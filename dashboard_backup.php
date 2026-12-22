<?php
session_start();
if (isset($_GET["logout"])) {
    session_destroy();
    header("Location: index.html");
    exit;
}
if (!isset($_SESSION["id"])) {
    header("Location: index.html?msg=" . urlencode("Silakan login dulu."));
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Dashboard CaloriMate</title></head>
<body style="font-family:sans-serif;background:#EFE8D0;text-align:center;padding-top:80px;color:#2F6B4A">
  <h1>Halo, <?= htmlspecialchars($_SESSION["name"]) ?>!</h1>
  <p>Anda login sebagai <b><?= htmlspecialchars($_SESSION["role"]) ?></b>.</p>
  <p><a href="dashboard.php?logout=1">Logout</a></p>
</body>
</html>

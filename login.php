<?php
session_start();
require "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") back("Akses tidak valid.");

$input = trim($_POST["username"] ?? "");
$pass  = $_POST["password"] ?? "";
if ($input === "" || $pass === "") back("Username dan password wajib diisi.");

// 1) cek tabel users (username atau email)
$stmt = $conn->prepare("SELECT id, username, password FROM users WHERE username = ? OR email = ? LIMIT 1");
$stmt->bind_param("ss", $input, $input);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();

if ($u && password_verify($pass, $u["password"])) {
    session_regenerate_id(true);
    $_SESSION["id"] = $u["id"];
    $_SESSION["name"] = $u["username"];
    $_SESSION["role"] = "user";
    header("Location: index.html?view=home&user=" . urlencode($u["username"]));
    exit;
}

// 2) cek tabel trainers (nama atau email)
$stmt = $conn->prepare("SELECT id, trainer_name, password FROM trainers WHERE trainer_name = ? OR email = ? LIMIT 1");
$stmt->bind_param("ss", $input, $input);
$stmt->execute();
$t = $stmt->get_result()->fetch_assoc();

if ($t && password_verify($pass, $t["password"])) {
    session_regenerate_id(true);
    $_SESSION["id"] = $t["id"];
    $_SESSION["name"] = $t["trainer_name"];
    $_SESSION["role"] = "trainer";
    header("Location: dashboard.php");
    exit;
}

back("Username atau password salah.");

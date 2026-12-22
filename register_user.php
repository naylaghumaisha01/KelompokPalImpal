<?php
require "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") back("Akses tidak valid.");

$username = trim($_POST["username"] ?? "");
$email    = trim($_POST["email"] ?? "");
$password = $_POST["password"] ?? "";
$gender   = $_POST["gender"] ?? "";
$age      = (int)($_POST["age"] ?? 0);
$height   = (float)($_POST["height"] ?? 0);
$weight   = (float)($_POST["weight"] ?? 0);

if ($username === "" || $email === "" || strlen($password) < 6 || !in_array($gender, ["Male","Female"]) || $age <= 0 || $height <= 0 || $weight <= 0) {
    back("Data belum lengkap atau tidak valid.", "err", "regUser");
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) back("Format email salah.", "err", "regUser");

// cek duplikat
$cek = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
$cek->bind_param("ss", $username, $email);
$cek->execute();
if ($cek->get_result()->num_rows > 0) back("Username atau email sudah terdaftar.", "err", "regUser");

// simpan dengan password ter-hash
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO users (username, email, password, gender, age, height, weight) VALUES (?,?,?,?,?,?,?)");
$stmt->bind_param("ssssidd", $username, $email, $hash, $gender, $age, $height, $weight);
$stmt->execute();

back("Registrasi berhasil, silakan login.", "ok", "login");

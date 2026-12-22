<?php
require "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") back("Akses tidak valid.");

$name   = trim($_POST["trainer_name"] ?? "");
$email  = trim($_POST["email"] ?? "");
$pass   = $_POST["password"] ?? "";
$spec   = trim($_POST["specialization"] ?? "");
$exp    = (int)($_POST["experience"] ?? 0);

if ($name === "" || $email === "" || strlen($pass) < 6 || $spec === "") {
    back("Data belum lengkap atau tidak valid.", "err", "regTrainer");
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) back("Format email salah.", "err", "regTrainer");

$cek = $conn->prepare("SELECT id FROM trainers WHERE trainer_name = ? OR email = ?");
$cek->bind_param("ss", $name, $email);
$cek->execute();
if ($cek->get_result()->num_rows > 0) back("Nama trainer atau email sudah terdaftar.", "err", "regTrainer");

// upload sertifikat (opsional)
$certFile = null;
if (!empty($_FILES["certificate"]["name"]) && $_FILES["certificate"]["error"] === UPLOAD_ERR_OK) {
    $ext = strtolower(pathinfo($_FILES["certificate"]["name"], PATHINFO_EXTENSION));
    if (!in_array($ext, ["pdf","jpg","jpeg","png"])) back("Sertifikat harus PDF/JPG/PNG.", "err", "regTrainer");
    if ($_FILES["certificate"]["size"] > 2 * 1024 * 1024) back("Ukuran sertifikat maksimal 2 MB.", "err", "regTrainer");
    if (!is_dir("uploads")) mkdir("uploads", 0755, true);
    $certFile = uniqid("cert_", true) . "." . $ext;
    move_uploaded_file($_FILES["certificate"]["tmp_name"], "uploads/" . $certFile);
}

$hash = password_hash($pass, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO trainers (trainer_name, email, password, specialization, experience, certificate) VALUES (?,?,?,?,?,?)");
$stmt->bind_param("ssssis", $name, $email, $hash, $spec, $exp, $certFile);
$stmt->execute();

back("Registrasi trainer berhasil, silakan login.", "ok", "login");

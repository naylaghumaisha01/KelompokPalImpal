<?php
// Koneksi ke MySQL (XAMPP default: user root, password kosong)
$host = "localhost";
$user = "root";
$pass = "";
$db   = "calorimate";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($host, $user, $pass, $db);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    die("Koneksi database gagal. Pastikan MySQL di XAMPP sudah Start dan database 'calorimate' sudah dibuat.");
}

function back($msg, $type = "err", $view = "login") {
    header("Location: index.html?msg=" . urlencode($msg) . "&type=$type&view=$view");
    exit;
}

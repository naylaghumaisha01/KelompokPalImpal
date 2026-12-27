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

// Database lama belum punya tabel program_diikuti -> dibuat otomatis (sama dengan database.sql)
try {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS program_diikuti (
           userID INT NOT NULL,
           programID INT NOT NULL,
           tanggalIkut TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
           PRIMARY KEY (userID, programID),
           CONSTRAINT fk_ikut_user FOREIGN KEY (userID) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
           CONSTRAINT fk_ikut_program FOREIGN KEY (programID) REFERENCES program_latihan(programID) ON DELETE CASCADE ON UPDATE CASCADE,
           INDEX idx_ikut_program (programID)
         ) ENGINE=InnoDB"
    );
} catch (mysqli_sql_exception $e) {
    // users / program_latihan belum ada: import database.sql dulu
}

function back($msg, $type = "err", $view = "login") {
    header("Location: index.html?msg=" . urlencode($msg) . "&type=$type&view=$view");
    exit;
}

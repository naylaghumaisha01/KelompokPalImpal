<?php
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);

// Unduh riwayat konsumsi + riwayat latihan sebagai CSV
header("Content-Type: text/csv; charset=utf-8");
header("Content-Disposition: attachment; filename=calorimate_" . preg_replace('/[^A-Za-z0-9_-]/', '', $u["username"]) . "_" . date("Ymd") . ".csv");
$out = fopen("php://output", "w");
fwrite($out, "\xEF\xBB\xBF");   // BOM agar Excel membaca UTF-8

fputcsv($out, ["RIWAYAT KONSUMSI"]);
fputcsv($out, ["Tanggal", "Waktu Makan", "Makanan", "Jumlah Porsi", "Total Kalori (kkal)"]);
$st = $conn->prepare(
    "SELECT r.consumedAt, r.mealTime, f.name, r.quantity, r.caloriesTotal
     FROM riwayat_konsumsi r JOIN food f ON f.foodID = r.foodID
     WHERE r.userID = ? ORDER BY r.consumedAt DESC"
);
$st->bind_param("i", $u["id"]);
$st->execute();
foreach ($st->get_result() as $row) fputcsv($out, array_values($row));

fputcsv($out, []);
fputcsv($out, ["RIWAYAT LATIHAN"]);
fputcsv($out, ["Tanggal", "Program", "Durasi (menit)", "Kalori Terbakar (kkal)", "Catatan"]);
$st = $conn->prepare(
    "SELECT h.tanggalLatihan, p.nama_program, h.durasiMenit, h.kaloriTerbakar, h.catatan
     FROM riwayat_latihan h JOIN program_latihan p ON p.programID = h.programID
     WHERE h.userID = ? ORDER BY h.tanggalLatihan DESC"
);
$st->bind_param("i", $u["id"]);
$st->execute();
foreach ($st->get_result() as $row) fputcsv($out, array_values($row));
fclose($out);

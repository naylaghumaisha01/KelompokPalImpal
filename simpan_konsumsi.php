<?php
// Dipanggil dari tombol "Simpan" di search.html -> menambah baris ke riwayat_konsumsi
// Body JSON: {name, grams, mealTime, cal}   (cal = kkal per 100 g, hanya dipakai bila makanan belum ada di tabel food)
session_start();
require_once __DIR__ . "/db.php";
header("Content-Type: application/json; charset=utf-8");

function out(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") out(405, ["ok" => false, "message" => "Metode tidak valid."]);
// Hanya JSON: form lintas-situs tidak bisa mengirim tipe ini tanpa preflight (perlindungan CSRF)
if (stripos($_SERVER["CONTENT_TYPE"] ?? "", "application/json") !== 0) out(415, ["ok" => false, "message" => "Permintaan tidak valid."]);

if (!isset($_SESSION["id"])) out(401, ["ok" => false, "message" => "Silakan login sebagai User dulu."]);
if (($_SESSION["role"] ?? "") !== "user") out(403, ["ok" => false, "message" => "Hanya User yang bisa mencatat konsumsi."]);

$in    = json_decode(file_get_contents("php://input"), true) ?: [];
$name  = trim((string)($in["name"] ?? ""));
$grams = (float)($in["grams"] ?? 0);
$meal  = (string)($in["mealTime"] ?? "");
$calClient = (float)($in["cal"] ?? 0);
$meals = ["Sarapan", "Makan Siang", "Makan Malam", "Camilan"];

if ($name === "" || !in_array($meal, $meals, true) || $grams <= 0 || $grams > 50000) {
    out(422, ["ok" => false, "message" => "Data makanan atau jumlah tidak valid."]);
}

try {
    $uid = (int)$_SESSION["id"];

    // Cari makanan di tabel food (nama unik)
    $st = $conn->prepare("SELECT foodID, calories, portion_size FROM food WHERE name = ? LIMIT 1");
    $st->bind_param("s", $name);
    $st->execute();
    $food = $st->get_result()->fetch_assoc();

    // Belum ada (database lama) -> tambahkan dari data pencarian
    if (!$food) {
        if ($calClient < 0 || $calClient > 1000) out(422, ["ok" => false, "message" => "Data kalori tidak valid."]);
        $ins = $conn->prepare("INSERT INTO food (name, calories, portion_size) VALUES (?, ?, 100)");
        $ins->bind_param("sd", $name, $calClient);
        $ins->execute();
        $food = ["foodID" => $conn->insert_id, "calories" => $calClient, "portion_size" => 100];
    }

    $porsi = $grams / (float)$food["portion_size"];            // jumlah porsi
    $total = round((float)$food["calories"] * $porsi, 1);       // Food.getKaloriByPorsi()

    $st = $conn->prepare(
        "INSERT INTO riwayat_konsumsi (userID, foodID, mealTime, quantity, caloriesTotal) VALUES (?,?,?,?,?)"
    );
    $qty = round($porsi, 2);
    $fid = (int)$food["foodID"];
    $st->bind_param("iisdd", $uid, $fid, $meal, $qty, $total);
    $st->execute();

    out(200, ["ok" => true, "kcal" => $total, "message" => "$name (" . rtrim(rtrim(number_format($grams, 2, ".", ""), "0"), ".") . " gr) tersimpan ke riwayat · " . $total . " kkal"]);
} catch (Throwable $e) {
    out(500, ["ok" => false, "message" => "Gagal menyimpan ke database."]);
}

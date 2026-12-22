<?php
// Layout & fungsi bantu bersama untuk halaman-halaman Trainer (file baru, tidak mengubah file lama).
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/db.php";

function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, "UTF-8");
}

function angka($n, $desimal = 1) {
    $s = number_format((float)$n, $desimal, ".", "");
    return $desimal > 0 ? rtrim(rtrim($s, "0"), ".") : $s;
}

// Hanya Trainer yang boleh masuk; mengembalikan id trainer
function trainer_guard() {
    if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "trainer") {
        header("Location: index.html?msg=" . urlencode("Silakan login sebagai Trainer."));
        exit;
    }
    return (int)$_SESSION["id"];
}

function t_csrf() {
    if (empty($_SESSION["csrf_trainer"])) {
        $_SESSION["csrf_trainer"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf_trainer"];
}

function t_csrf_ok() {
    return hash_equals($_SESSION["csrf_trainer"] ?? "", $_POST["csrf_token"] ?? "");
}

function t_csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . aman(t_csrf()) . '">';
}

// Simpan pesan lalu pindah halaman
function t_redirect($pesan, $url) {
    $_SESSION["t_flash"] = $pesan;
    header("Location: " . $url);
    exit;
}

// Kirim notifikasi ke satu user (jika notif_enabled = 1) atau semua user. Mengembalikan jumlah terkirim.
function trainer_kirim_notifikasi($conn, $userID, $pesan) {
    $pesan = mb_substr($pesan, 0, 255);
    if ($userID === null) {
        $st = $conn->prepare(
            "INSERT INTO notification (userID, message)
             SELECT id, ? FROM users WHERE notif_enabled = 1"
        );
        $st->bind_param("s", $pesan);
    } else {
        $st = $conn->prepare(
            "INSERT INTO notification (userID, message)
             SELECT id, ? FROM users WHERE id = ? AND notif_enabled = 1"
        );
        $st->bind_param("si", $pesan, $userID);
    }
    $st->execute();
    return $st->affected_rows;
}

function trainer_head($judul, $aktif = "") {
    $menu = [
        "beranda"    => ["dashboard.php", "Beranda"],
        "profil"     => ["dashboard.php#profil", "Profil Saya"],
        "program"    => ["program_latihan.php", "Program Latihan"],
        "makanan"    => ["kelola_makanan.php", "Kelola Makanan"],
        "rumus"      => ["kelola_rumus.php", "Rumus Kalori"],
        "menu"       => ["rekomendasi_menu.php", "Rekomendasi Menu"],
        "notif"      => ["kirim_notifikasi.php", "Kirim Notifikasi"],
        "peserta"    => ["peserta_program.php", "Peserta Program"],
        "statistik"  => ["statistik_trainer.php", "Statistik"],
        "editprofil" => ["edit_profil_trainer_baru.php", "Edit Profil"],
        "akun"       => ["akun_trainer.php", "Pengaturan Akun"],
    ];
    $flash = $_SESSION["t_flash"] ?? "";
    unset($_SESSION["t_flash"]);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= aman($judul) ?> | CaloriMate</title>
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background-color: #F4EED5;
    background-image:
        radial-gradient(
            ellipse 9px 17px at 28px 28px,
            transparent 62%,
            rgba(117, 132, 94, 0.20) 66%,
            transparent 73%
        ),
        radial-gradient(
            ellipse 8px 15px at 78px 75px,
            transparent 62%,
            rgba(117, 132, 94, 0.16) 66%,
            transparent 73%
        ),
        radial-gradient(
            ellipse 13px 8px at 105px 25px,
            transparent 62%,
            rgba(117, 132, 94, 0.12) 66%,
            transparent 73%
        );
    background-size: 120px 105px;
    background-attachment: fixed;
    color: #344B3B;
}

.layout {
    display: flex;
    min-height: 100vh;
}

.sidebar {
    width: 240px;
    background: #2F6B4A;
    color: white;
    padding: 30px 20px;
    flex-shrink: 0;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 45px;
}

.sidebar p {
    font-size: 12px;
    opacity: 0.7;
    margin: 20px 10px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 8px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #477F5D;
}

.main {
    flex: 1;
    padding: 35px;
    min-width: 0;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.logout {
    background: #2F6B4A;
    color: white;
    padding: 11px 20px;
    border-radius: 8px;
    text-decoration: none;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.card h2 {
    margin-bottom: 20px;
    color: #2F6B4A;
}

input, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 7px;
    margin: 8px 0 16px;
    font-family: Arial, sans-serif;
}

textarea {
    min-height: 90px;
    resize: vertical;
}

label {
    font-weight: bold;
    font-size: 14px;
}

.btn {
    border: none;
    padding: 11px 17px;
    border-radius: 7px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 14px;
}

.primary {
    background: #2F6B4A;
    color: white;
}

.edit {
    background: #E9EFD9;
    color: #2F6B4A;
}

.delete {
    background: #FBE5E1;
    color: #B43D30;
}

.cancel {
    background: #eee;
    color: #333;
    margin-left: 5px;
}

.message {
    background: #E9EFD9;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.program {
    border: 1px solid #eee;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 15px;
}

.program h3 {
    color: #2F6B4A;
    margin-bottom: 10px;
}

.program p {
    line-height: 1.6;
    margin-bottom: 10px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.info {
    color: #777;
    font-size: 13px;
    margin-bottom: 15px;
}

.actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.actions form {
    display: inline;
}

.empty {
    color: #777;
    padding: 15px 0;
}

@media(max-width: 700px) {
    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
    }

    .main {
        padding: 20px;
    }
}

.hint { font-size: 12px; color: #777; margin: -8px 0 16px; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
.search { display: flex; gap: 8px; margin-bottom: 18px; }
.search input { margin: 0; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th, td { text-align: left; padding: 11px 10px; border-bottom: 1px solid #eee; }
th { color: #2F6B4A; font-size: 13px; }
.badge { background: #E9EFD9; color: #2F6B4A; padding: 3px 9px; border-radius: 20px; font-size: 12px; }
.muted { color: #999; font-size: 12px; }
.actions form { display: inline; }
.btn-sm { padding: 7px 12px; font-size: 13px; }
@media(max-width: 700px) { .grid2 { grid-template-columns: 1fr; } }

.formula { font-family: Consolas, monospace; background: #F4F7EC; padding: 10px 12px; border-radius: 7px; margin-bottom: 10px; overflow-wrap: anywhere; font-size: 13px; }
.hasil { color: #2F6B4A; font-weight: bold; margin-bottom: 10px; }
.hasil.err { color: #B43D30; }
select { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 7px; margin: 8px 0 16px; font-family: Arial, sans-serif; background: white; }
.grid4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
@media(max-width: 700px) { .grid4 { grid-template-columns: 1fr 1fr; } }

.stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 15px; margin-bottom: 25px; }
.stat { background: white; border-radius: 14px; padding: 20px; box-shadow: 0 3px 12px rgba(0,0,0,0.05); }
.stat b { display: block; font-size: 28px; color: #2F6B4A; margin-bottom: 4px; }
.stat small { color: #777; }
.bar-bg { background: #E9EFD9; border-radius: 20px; height: 10px; overflow: hidden; min-width: 90px; }
.bar-fill { background: #2F6B4A; height: 100%; }
.checkline { display: flex; align-items: center; gap: 10px; margin: 4px 0 16px; font-weight: normal; }
.checkline input { width: auto; margin: 0; }
.ok { color: #2F6B4A; font-weight: bold; }
.warn { color: #B43D30; font-weight: bold; }
.sub { color: #2F6B4A; margin: 18px 0 8px; font-size: 15px; }
textarea { min-height: 90px; }
</style>
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="logo">CaloriMate</div>
        <p>MENU TRAINER</p>
        <?php foreach ($menu as $kunci => $m): ?>
            <a href="<?= aman($m[0]) ?>" class="<?= $kunci === $aktif ? "active" : "" ?>"><?= aman($m[1]) ?></a>
        <?php endforeach; ?>
    </aside>
    <main class="main">
        <div class="topbar">
            <h2><?= aman($judul) ?></h2>
            <a href="dashboard.php?logout=1" class="logout">Logout</a>
        </div>
        <?php if ($flash !== ""): ?>
            <div class="message"><?= aman($flash) ?></div>
        <?php endif; ?>
<?php
}

function trainer_foot() {
    ?>
    </main>
</div>
</body>
</html>
<?php
}

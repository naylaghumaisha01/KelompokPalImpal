<?php
session_start();
require_once "db.php";

// Pastikan hanya Trainer yang bisa masuk
if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "trainer") {
    header("Location: index.html?msg=" . urlencode("Silakan login sebagai Trainer."));
    exit;
}

// trainerID = id akun trainer yang sedang login (tabel trainers)
$trainerID = (int)$_SESSION["id"];

$cekTrainer = $conn->prepare("SELECT id FROM trainers WHERE id = ? LIMIT 1");
$cekTrainer->bind_param("i", $trainerID);
$cekTrainer->execute();

if (!$cekTrainer->get_result()->fetch_assoc()) {
    session_destroy();
    header("Location: index.html?msg=" . urlencode("Akun Trainer tidak ditemukan."));
    exit;
}

// Token keamanan
if (empty($_SESSION["csrf_program"])) {
    $_SESSION["csrf_program"] = bin2hex(random_bytes(32));
}

// Fungsi pesan
function pesanProgram($pesan) {
    $_SESSION["program_flash"] = $pesan;
    header("Location: program_latihan.php");
    exit;
}

// Proses formulir
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_program"], $token)) {
        pesanProgram("Permintaan tidak valid.");
    }

    $aksi = $_POST["aksi"] ?? "";

    // TAMBAH DAN EDIT PROGRAM
    if ($aksi === "tambah" || $aksi === "edit") {

        $nama = trim($_POST["nama_program"] ?? "");
        $deskripsi = trim($_POST["deskripsi"] ?? "");
        $durasiInput = trim($_POST["durasi_menit"] ?? "");
        $targetInput = trim($_POST["target_kalori"] ?? "");

        if ($nama === "") {
            pesanProgram("Nama program wajib diisi.");
        }

        if ($durasiInput !== "" &&
            (!ctype_digit($durasiInput) || (int)$durasiInput <= 0)) {
            pesanProgram("Durasi harus berupa angka lebih dari 0.");
        }

        if ($targetInput !== "" &&
            (!is_numeric($targetInput) || (float)$targetInput < 0)) {
            pesanProgram("Target kalori tidak valid.");
        }

        $durasi = $durasiInput === "" ? null : (int)$durasiInput;
        $target = $targetInput === "" ? null : (float)$targetInput;

        // TAMBAH PROGRAM
        if ($aksi === "tambah") {

            $stmt = $conn->prepare(
                "INSERT INTO program_latihan
                (trainerID, nama_program, deskripsi, durasi_menit, target_kalori)
                VALUES (?, ?, ?, ?, ?)"
            );

                        $stmt->bind_param(
                "issid",
                $trainerID,
                $nama,
                $deskripsi,
                $durasi,
                $target
            );

            $stmt->execute();

            pesanProgram("Program latihan berhasil ditambahkan!");

        } else {

            // EDIT PROGRAM
            $programID = (int)($_POST["programID"] ?? 0);

            $stmt = $conn->prepare(
                "UPDATE program_latihan
                 SET nama_program = ?,
                     deskripsi = ?,
                     durasi_menit = ?,
                     target_kalori = ?
                 WHERE programID = ? AND trainerID = ?"
            );

            $stmt->bind_param(
                "ssidii",
                $nama,
                $deskripsi,
                $durasi,
                $target,
                $programID,
                $trainerID
            );

            $stmt->execute();

            pesanProgram("Program berhasil diperbarui!");
        }
    }

    // HAPUS PROGRAM
    if ($aksi === "hapus") {

        $programID = (int)($_POST["programID"] ?? 0);

        $stmt = $conn->prepare(
            "DELETE FROM program_latihan
             WHERE programID = ? AND trainerID = ?"
        );

        $stmt->bind_param("ii", $programID, $trainerID);
        $stmt->execute();

        pesanProgram(
            $stmt->affected_rows > 0
            ? "Program berhasil dihapus."
            : "Program tidak ditemukan."
        );
    }
}

// Ambil pesan
$pesan = $_SESSION["program_flash"] ?? "";
unset($_SESSION["program_flash"]);

// Ambil data untuk diedit
$editData = null;

if (isset($_GET["edit"])) {

    $programID = (int)$_GET["edit"];

    $stmt = $conn->prepare(
        "SELECT programID, nama_program, deskripsi,
                durasi_menit, target_kalori
         FROM program_latihan
         WHERE programID = ? AND trainerID = ?"
    );

    $stmt->bind_param("ii", $programID, $trainerID);
    $stmt->execute();

    $editData = $stmt->get_result()->fetch_assoc();

    if (!$editData) {
        pesanProgram("Program tidak ditemukan.");
    }
}

// Ambil program milik Trainer yang sedang login
$stmt = $conn->prepare(
    "SELECT programID, nama_program, deskripsi,
            durasi_menit, target_kalori, tanggal_dibuat
     FROM program_latihan
     WHERE trainerID = ?
     ORDER BY tanggal_dibuat DESC, programID DESC"
);

$stmt->bind_param("i", $trainerID);
$stmt->execute();

$programs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Program Latihan | CaloriMate</title>

<style>
- {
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
</style>
</head>

<body>

<div class="layout">

    <aside class="sidebar">

        <div class="logo">CaloriMate</div>

        <p>MENU TRAINER</p>

        <a href="dashboard.php">Beranda</a>
        <a href="dashboard.php#profil">Profil Saya</a>
        <a href="program_latihan.php" class="active">Program Latihan</a>
        <a href="kelola_makanan.php">Kelola Makanan</a>
        <a href="kelola_rumus.php">Rumus Kalori</a>
        <a href="rekomendasi_menu.php">Rekomendasi Menu</a>
        <a href="kirim_notifikasi.php">Kirim Notifikasi</a>
        <a href="peserta_program.php">Peserta Program</a>
        <a href="statistik_trainer.php">Statistik</a>
        <a href="akun_trainer.php">Pengaturan Akun</a>

    </aside>

    <main class="main">

        <div class="topbar">

            <h2>Program Latihan</h2>

            <a href="dashboard.php?logout=1" class="logout">
                Logout
            </a>

        </div>

        <?php if ($pesan !== ""): ?>
            <div class="message">
                <?= aman($pesan) ?>
            </div>
        <?php endif; ?>

        <section class="card">

            <h2>
                <?= $editData ? "Edit Program Latihan" : "Tambah Program Latihan" ?>
            </h2>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= aman($_SESSION["csrf_program"]) ?>"
                >

                <input
                    type="hidden"
                    name="aksi"
                    value="<?= $editData ? "edit" : "tambah" ?>"
                >

                <?php if ($editData): ?>
                    <input
                        type="hidden"
                        name="programID"
                        value="<?= (int)$editData["programID"] ?>"
                    >
                <?php endif; ?>

                <label>Nama Program</label>

                <input
                    type="text"
                    name="nama_program"
                    maxlength="100"
                    placeholder="Contoh: Latihan Kardio"
                    value="<?= aman($editData["nama_program"] ?? "") ?>"
                    required
                >

                <label>Deskripsi Program</label>

                <textarea
                    name="deskripsi"
                    placeholder="Jelaskan program latihan..."
                ><?= aman($editData["deskripsi"] ?? "") ?></textarea>

                <label>Durasi (menit)</label>

                <input
                    type="number"
                    name="durasi_menit"
                    min="1"
                    placeholder="Contoh: 30"
                    value="<?= aman($editData["durasi_menit"] ?? "") ?>"
                >

                <label>Target Kalori</label>

                <input
                    type="number"
                    name="target_kalori"
                    min="0"
                    step="0.01"
                    placeholder="Contoh: 250"
                    value="<?= aman($editData["target_kalori"] ?? "") ?>"
                >

                <button type="submit" class="btn primary">
                    <?= $editData ? "Simpan Perubahan" : "Tambah Program" ?>
                </button>

                <?php if ($editData): ?>
                    <a href="program_latihan.php" class="btn cancel">
                        Batal
                    </a>
                <?php endif; ?>

            </form>

        </section>

        <section class="card">

            <h2>Daftar Program Saya</h2>

            <?php if (count($programs) === 0): ?>

                <p class="empty">
                    Belum ada program latihan.
                    Silakan tambahkan program baru.
                </p>

            <?php else: ?>

                <?php foreach ($programs as $program): ?>

                    <div class="program">

                        <h3>
                            <?= aman($program["nama_program"]) ?>
                        </h3>

                        <p>
                            <?= aman($program["deskripsi"] ?? "") ?>
                        </p>

                        <div class="info">

                            Durasi:
                            <?= $program["durasi_menit"] !== null
                                ? aman($program["durasi_menit"]) . " menit"
                                : "Belum diisi" ?>

                            |

                            Target kalori:
                            <?= $program["target_kalori"] !== null
                                ? aman($program["target_kalori"]) . " kkal"
                                : "Belum diisi" ?>

                        </div>

                        <div class="info">
                            Dibuat: <?= aman($program["tanggal_dibuat"]) ?>
                        </div>

                        <div class="actions">

                            <a
                                href="program_latihan.php?edit=<?= (int)$program["programID"] ?>"
                                class="btn edit"
                            >
                                Edit
                            </a>

                            <form
                                method="POST"
                                onsubmit="return confirm('Yakin ingin menghapus program ini?')"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= aman($_SESSION["csrf_program"]) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="aksi"
                                    value="hapus"
                                >

                                <input
                                    type="hidden"
                                    name="programID"
                                    value="<?= (int)$program["programID"] ?>"
                                >

                                <button type="submit" class="btn delete">
                                    Hapus
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</div>

</body>
</html>
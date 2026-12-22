<?php
session_start();
require_once "db.php";

// Hanya Trainer yang boleh masuk
if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "trainer") {
    header("Location: index.html?msg=" . urlencode("Silakan login sebagai Trainer."));
    exit;
}

$trainerID = (int)$_SESSION["id"];

if (empty($_SESSION["csrf_food"])) {
    $_SESSION["csrf_food"] = bin2hex(random_bytes(32));
}

function pesanFood($pesan) {
    $_SESSION["food_flash"] = $pesan;
    header("Location: kelola_makanan.php");
    exit;
}

function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, "UTF-8");
}

// ---------- PROSES FORM ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION["csrf_food"], $_POST["csrf_token"] ?? "")) {
        pesanFood("Permintaan tidak valid.");
    }

    $aksi = $_POST["aksi"] ?? "";

    if ($aksi === "tambah" || $aksi === "edit") {

        $nama      = trim($_POST["name"] ?? "");
        $kaloriIn  = trim($_POST["calories"] ?? "");
        $porsiIn   = trim($_POST["portion_size"] ?? "");
        $kelompok  = trim($_POST["food_group"] ?? "");

        if ($nama === "" || mb_strlen($nama) > 100) {
            pesanFood("Nama makanan wajib diisi (maksimal 100 karakter).");
        }
        if (!is_numeric($kaloriIn) || (float)$kaloriIn < 0) {
            pesanFood("Kalori harus berupa angka 0 atau lebih.");
        }
        if (!is_numeric($porsiIn) || (float)$porsiIn <= 0) {
            pesanFood("Ukuran porsi harus lebih dari 0.");
        }
        if (mb_strlen($kelompok) > 50) {
            pesanFood("Kelompok makanan maksimal 50 karakter.");
        }

        $kalori = (float)$kaloriIn;
        $porsi  = (float)$porsiIn;
        $kelompok = $kelompok === "" ? null : $kelompok;

        try {
            if ($aksi === "tambah") {
                $stmt = $conn->prepare(
                    "INSERT INTO food (name, calories, portion_size, food_group, trainerID)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $stmt->bind_param("sddsi", $nama, $kalori, $porsi, $kelompok, $trainerID);
                $stmt->execute();
                pesanFood("Makanan berhasil ditambahkan!");

            } else {
                $foodID = (int)($_POST["foodID"] ?? 0);
                $stmt = $conn->prepare(
                    "UPDATE food
                     SET name = ?, calories = ?, portion_size = ?, food_group = ?
                     WHERE foodID = ? AND trainerID = ?"
                );
                $stmt->bind_param("sddsii", $nama, $kalori, $porsi, $kelompok, $foodID, $trainerID);
                $stmt->execute();
                pesanFood("Data makanan berhasil diperbarui!");
            }
        } catch (mysqli_sql_exception $e) {
            if ((int)$e->getCode() === 1062) {
                pesanFood("Nama makanan \"" . $nama . "\" sudah ada.");
            }
            pesanFood("Gagal menyimpan data makanan.");
        }
    }

    if ($aksi === "hapus") {
        $foodID = (int)($_POST["foodID"] ?? 0);
        try {
            $stmt = $conn->prepare("DELETE FROM food WHERE foodID = ? AND trainerID = ?");
            $stmt->bind_param("ii", $foodID, $trainerID);
            $stmt->execute();
            pesanFood($stmt->affected_rows > 0
                ? "Makanan berhasil dihapus."
                : "Makanan tidak ditemukan atau bukan milikmu.");
        } catch (mysqli_sql_exception $e) {
            // foreign key RESTRICT dari riwayat_konsumsi / detail_rekomendasi_menu
            pesanFood("Makanan tidak bisa dihapus karena sudah dipakai di riwayat konsumsi atau rekomendasi menu.");
        }
    }
}

// ---------- DATA TAMPILAN ----------
$pesan = $_SESSION["food_flash"] ?? "";
unset($_SESSION["food_flash"]);

$editData = null;
if (isset($_GET["edit"])) {
    $foodID = (int)$_GET["edit"];
    $stmt = $conn->prepare(
        "SELECT foodID, name, calories, portion_size, food_group
         FROM food WHERE foodID = ? AND trainerID = ?"
    );
    $stmt->bind_param("ii", $foodID, $trainerID);
    $stmt->execute();
    $editData = $stmt->get_result()->fetch_assoc();
    if (!$editData) {
        pesanFood("Makanan tidak ditemukan atau bukan milikmu.");
    }
}

$q = trim($_GET["q"] ?? "");
$like = "%" . $q . "%";
$stmt = $conn->prepare(
    "SELECT f.foodID, f.name, f.calories, f.portion_size, f.food_group,
            f.trainerID, t.trainer_name
     FROM food f
     LEFT JOIN trainers t ON t.id = f.trainerID
     WHERE f.name LIKE ? OR f.food_group LIKE ?
     ORDER BY f.name ASC"
);
$stmt->bind_param("ss", $like, $like);
$stmt->execute();
$foods = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

function angka($n) {
    return rtrim(rtrim(number_format((float)$n, 1, ".", ""), "0"), ".");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kelola Makanan | CaloriMate</title>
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
</style>
</head>
<body>

<div class="layout">

    <aside class="sidebar">
        <div class="logo">CaloriMate</div>
        <p>MENU TRAINER</p>
        <a href="dashboard.php">Beranda</a>
        <a href="dashboard.php#profil">Profil Saya</a>
        <a href="program_latihan.php">Program Latihan</a>
        <a href="kelola_makanan.php" class="active">Kelola Makanan</a>
        <a href="kelola_rumus.php">Rumus Kalori</a>
        <a href="rekomendasi_menu.php">Rekomendasi Menu</a>
        <a href="kirim_notifikasi.php">Kirim Notifikasi</a>
        <a href="peserta_program.php">Peserta Program</a>
        <a href="statistik_trainer.php">Statistik</a>
        <a href="edit_profil_trainer_baru.php">Edit Profil</a>
        <a href="akun_trainer.php">Pengaturan Akun</a>
    </aside>

    <main class="main">

        <div class="topbar">
            <h2>Kelola Data Makanan</h2>
            <a href="dashboard.php?logout=1" class="logout">Logout</a>
        </div>

        <?php if ($pesan !== ""): ?>
            <div class="message"><?= aman($pesan) ?></div>
        <?php endif; ?>

        <section class="card">
            <h2><?= $editData ? "Edit Makanan" : "Tambah Makanan" ?></h2>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= aman($_SESSION["csrf_food"]) ?>">
                <input type="hidden" name="aksi" value="<?= $editData ? "edit" : "tambah" ?>">
                <?php if ($editData): ?>
                    <input type="hidden" name="foodID" value="<?= (int)$editData["foodID"] ?>">
                <?php endif; ?>

                <label>Nama Makanan</label>
                <input type="text" name="name" maxlength="100"
                       placeholder="Contoh: Ayam Bakar"
                       value="<?= aman($editData["name"] ?? "") ?>" required>

                <div class="grid2">
                    <div>
                        <label>Kalori (kkal)</label>
                        <input type="number" name="calories" min="0" step="0.1"
                               placeholder="Contoh: 215"
                               value="<?= aman(isset($editData) ? angka($editData["calories"]) : "") ?>" required>
                    </div>
                    <div>
                        <label>Ukuran Porsi (gram / ml)</label>
                        <input type="number" name="portion_size" min="0.1" step="0.1"
                               placeholder="Contoh: 100"
                               value="<?= aman(isset($editData) ? angka($editData["portion_size"]) : "") ?>" required>
                    </div>
                </div>
                <p class="hint">Kalori dihitung per ukuran porsi yang diisi.</p>

                <label>Kelompok Makanan</label>
                <input type="text" name="food_group" maxlength="50" list="daftar-kelompok"
                       placeholder="Contoh: Lauk"
                       value="<?= aman($editData["food_group"] ?? "") ?>">
                <datalist id="daftar-kelompok">
                    <option value="Lauk"><option value="Karbohidrat"><option value="Sayur">
                    <option value="Buah"><option value="Sup"><option value="Minuman"><option value="Camilan">
                </datalist>

                <button type="submit" class="btn primary">
                    <?= $editData ? "Simpan Perubahan" : "Tambah Makanan" ?>
                </button>
                <?php if ($editData): ?>
                    <a href="kelola_makanan.php" class="btn cancel">Batal</a>
                <?php endif; ?>
            </form>
        </section>

        <section class="card">
            <h2>Daftar Makanan</h2>

            <form method="GET" class="search">
                <input type="text" name="q" placeholder="Cari nama atau kelompok makanan..."
                       value="<?= aman($q) ?>">
                <button type="submit" class="btn primary">Cari</button>
                <?php if ($q !== ""): ?>
                    <a href="kelola_makanan.php" class="btn cancel">Reset</a>
                <?php endif; ?>
            </form>

            <?php if (!$foods): ?>
                <p class="empty">Tidak ada data makanan.</p>
            <?php else: ?>
            <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Makanan</th>
                        <th>Kalori</th>
                        <th>Porsi</th>
                        <th>Kelompok</th>
                        <th>Diinput oleh</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($foods as $f): ?>
                    <?php $milikku = ((int)$f["trainerID"] === $trainerID); ?>
                    <tr>
                        <td><strong><?= aman($f["name"]) ?></strong></td>
                        <td><?= aman(angka($f["calories"])) ?> kkal</td>
                        <td><?= aman(angka($f["portion_size"])) ?> g</td>
                        <td>
                            <?php if (!empty($f["food_group"])): ?>
                                <span class="badge"><?= aman($f["food_group"]) ?></span>
                            <?php else: ?>
                                <span class="muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $milikku ? "Kamu" : aman($f["trainer_name"] ?? "Data awal") ?>
                        </td>
                        <td>
                            <?php if ($milikku): ?>
                            <div class="actions">
                                <a href="kelola_makanan.php?edit=<?= (int)$f["foodID"] ?>"
                                   class="btn edit btn-sm">Edit</a>
                                <form method="POST"
                                      onsubmit="return confirm('Yakin ingin menghapus makanan ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= aman($_SESSION["csrf_food"]) ?>">
                                    <input type="hidden" name="aksi" value="hapus">
                                    <input type="hidden" name="foodID" value="<?= (int)$f["foodID"] ?>">
                                    <button type="submit" class="btn delete btn-sm">Hapus</button>
                                </form>
                            </div>
                            <?php else: ?>
                                <span class="muted">Hanya pemilik</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        </section>

    </main>
</div>

</body>
</html>

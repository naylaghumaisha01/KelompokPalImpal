<?php
session_start();
require_once "db.php";

// Hanya Trainer yang boleh masuk
if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "trainer") {
    header("Location: index.html?msg=" . urlencode("Silakan login sebagai Trainer."));
    exit;
}

$trainerID = (int)$_SESSION["id"];

if (empty($_SESSION["csrf_rumus"])) {
    $_SESSION["csrf_rumus"] = bin2hex(random_bytes(32));
}

function pesanRumus($pesan) {
    $_SESSION["rumus_flash"] = $pesan;
    header("Location: kelola_rumus.php");
    exit;
}

function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, "UTF-8");
}

// 1 rumus default otomatis (Mifflin-St Jeor)
const DEFAULT_NAMA_RUMUS = "BMR Mifflin-St Jeor";
const DEFAULT_RUMUS      = "(10*berat)+(6.25*tinggi)-(5*usia)+(5*gender)-(161*(1-gender))";
const DEFAULT_DESKRIPSI  = "Kebutuhan kalori dasar harian otomatis berdasarkan berat (kg), tinggi (cm), usia (tahun), dan gender (Male = 1, Female = 0).";

/*
 * Evaluator rumus yang aman (tanpa eval).
 * Mendukung: angka, + - * / ( ), minus unary, dan variabel:
 *   berat (kg), tinggi (cm), usia (tahun), gender (Male = 1, Female = 0)
 */
const VARIABEL_RUMUS = ["berat", "tinggi", "usia", "gender"];

function hitungRumus(string $expr, array $vars): float {
    if (!preg_match_all('/\s*(\d+(?:\.\d+)?|[a-z_]+|[-+*\/()])/A', $expr, $m)
        || strlen(implode("", $m[0])) !== strlen($expr)) {
        throw new InvalidArgumentException("Ada karakter yang tidak diizinkan.");
    }
    $t = $m[1];
    $i = 0;

    $expr_ = function () use (&$expr_, &$term, &$t, &$i) {
        $v = $term();
        while (isset($t[$i]) && ($t[$i] === "+" || $t[$i] === "-")) {
            $op = $t[$i++];
            $r = $term();
            $v = $op === "+" ? $v + $r : $v - $r;
        }
        return $v;
    };
    $term = function () use (&$expr_, &$term, &$factor, &$t, &$i) {
        $v = $factor();
        while (isset($t[$i]) && ($t[$i] === "*" || $t[$i] === "/")) {
            $op = $t[$i++];
            $r = $factor();
            if ($op === "/" && $r == 0) {
                throw new InvalidArgumentException("Pembagian dengan nol.");
            }
            $v = $op === "*" ? $v * $r : $v / $r;
        }
        return $v;
    };
    $factor = function () use (&$expr_, &$factor, &$t, &$i, $vars) {
        if (!isset($t[$i])) {
            throw new InvalidArgumentException("Rumus belum lengkap.");
        }
        $tok = $t[$i++];
        if ($tok === "-") return -$factor();
        if ($tok === "(") {
            $v = $expr_();
            if (!isset($t[$i]) || $t[$i++] !== ")") {
                throw new InvalidArgumentException("Tanda kurung tidak seimbang.");
            }
            return $v;
        }
        if (is_numeric($tok)) return (float)$tok;
        if (in_array($tok, VARIABEL_RUMUS, true)) return (float)$vars[$tok];
        throw new InvalidArgumentException("Variabel \"$tok\" tidak dikenal.");
    };

    $hasil = $expr_();
    if ($i !== count($t)) {
        throw new InvalidArgumentException("Susunan rumus tidak valid.");
    }
    return $hasil;
}

// ---------- PROSES FORM ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION["csrf_rumus"], $_POST["csrf_token"] ?? "")) {
        pesanRumus("Permintaan tidak valid.");
    }

    $aksi = $_POST["aksi"] ?? "";

    if ($aksi === "tambah" || $aksi === "edit") {

        $nama      = trim($_POST["namaRumus"] ?? "");
        $ekspresi  = trim($_POST["formulaExpression"] ?? "");
        $deskripsi = trim($_POST["deskripsi"] ?? "");

        if ($nama === "" || mb_strlen($nama) > 100) {
            pesanRumus("Nama rumus wajib diisi (maksimal 100 karakter).");
        }
        if ($ekspresi === "" || strlen($ekspresi) > 255) {
            pesanRumus("Rumus wajib diisi (maksimal 255 karakter).");
        }
        if (mb_strlen($deskripsi) > 255) {
            pesanRumus("Deskripsi maksimal 255 karakter.");
        }

        // Uji rumus dengan data contoh agar rumus rusak tidak tersimpan
        try {
            hitungRumus($ekspresi, ["berat" => 70, "tinggi" => 170, "usia" => 25, "gender" => 1]);
        } catch (InvalidArgumentException $e) {
            pesanRumus("Rumus tidak valid: " . $e->getMessage());
        }

        $deskripsi = $deskripsi === "" ? null : $deskripsi;

        if ($aksi === "tambah") {
            $stmt = $conn->prepare(
                "INSERT INTO rumus_kalori (trainerID, namaRumus, formulaExpression, deskripsi)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->bind_param("isss", $trainerID, $nama, $ekspresi, $deskripsi);
            $stmt->execute();
            pesanRumus("Rumus kalori berhasil ditambahkan!");
        } else {
            $formulaID = (int)($_POST["formulaID"] ?? 0);
            $stmt = $conn->prepare(
                "UPDATE rumus_kalori
                 SET namaRumus = ?, formulaExpression = ?, deskripsi = ?
                 WHERE formulaID = ? AND trainerID = ?"
            );
            $stmt->bind_param("sssii", $nama, $ekspresi, $deskripsi, $formulaID, $trainerID);
            $stmt->execute();
            pesanRumus("Rumus kalori berhasil diperbarui!");
        }
    }

    if ($aksi === "hapus") {
        $formulaID = (int)($_POST["formulaID"] ?? 0);
        $stmt = $conn->prepare("DELETE FROM rumus_kalori WHERE formulaID = ? AND trainerID = ?");
        $stmt->bind_param("ii", $formulaID, $trainerID);
        $stmt->execute();
        pesanRumus($stmt->affected_rows > 0
            ? "Rumus berhasil dihapus."
            : "Rumus tidak ditemukan.");
    }
}

// ---------- DATA TAMPILAN ----------
$pesan = $_SESSION["rumus_flash"] ?? "";
unset($_SESSION["rumus_flash"]);

$editData = null;
if (isset($_GET["edit"])) {
    $formulaID = (int)$_GET["edit"];
    $stmt = $conn->prepare(
        "SELECT formulaID, namaRumus, formulaExpression, deskripsi
         FROM rumus_kalori WHERE formulaID = ? AND trainerID = ?"
    );
    $stmt->bind_param("ii", $formulaID, $trainerID);
    $stmt->execute();
    $editData = $stmt->get_result()->fetch_assoc();
    if (!$editData) {
        pesanRumus("Rumus tidak ditemukan.");
    }
}

$stmt = $conn->prepare(
    "SELECT formulaID, namaRumus, formulaExpression, deskripsi, tanggalDibuat
     FROM rumus_kalori
     WHERE trainerID = ?
     ORDER BY tanggalDibuat DESC, formulaID DESC"
);
$stmt->bind_param("i", $trainerID);
$stmt->execute();
$rumusList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Simulasi: kosong di awal, baru dihitung jika data valid
$adaSimulasi = isset($_GET["berat"], $_GET["tinggi"], $_GET["usia"], $_GET["gender"])
    && $_GET["berat"] !== "" && $_GET["tinggi"] !== "" && $_GET["usia"] !== "" && $_GET["gender"] !== "";

$sim = null;
$simError = "";

if ($adaSimulasi) {
    $berat  = (float)$_GET["berat"];
    $tinggi = (float)$_GET["tinggi"];
    $usia   = (float)$_GET["usia"];
    $gender = $_GET["gender"];

    if ($berat < 20 || $berat > 300) {
        $simError = "Berat badan harus antara 20 sampai 300 kg.";
    } elseif ($tinggi < 50 || $tinggi > 250) {
        $simError = "Tinggi badan harus antara 50 sampai 250 cm.";
    } elseif ($usia < 5 || $usia > 120) {
        $simError = "Usia harus antara 5 sampai 120 tahun.";
    } elseif ($gender !== "0" && $gender !== "1") {
        $simError = "Silakan pilih gender yang valid.";
    } else {
        $sim = [
            "berat"  => $berat,
            "tinggi" => $tinggi,
            "usia"   => $usia,
            "gender" => (int)$gender,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rumus Kalori | CaloriMate</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    font-family: Arial, sans-serif;
    background-color: #F4EED5;
    background-image:
        radial-gradient(ellipse 9px 17px at 28px 28px, transparent 62%, rgba(117, 132, 94, 0.20) 66%, transparent 73%),
        radial-gradient(ellipse 8px 15px at 78px 75px, transparent 62%, rgba(117, 132, 94, 0.16) 66%, transparent 73%),
        radial-gradient(ellipse 13px 8px at 105px 25px, transparent 62%, rgba(117, 132, 94, 0.12) 66%, transparent 73%);
    background-size: 120px 105px;
    background-attachment: fixed;
    color: #344B3B;
}

.layout { display: flex; min-height: 100vh; }
.sidebar { width: 240px; background: #2F6B4A; color: white; padding: 30px 20px; flex-shrink: 0; }
.logo { font-size: 25px; font-weight: bold; margin-bottom: 45px; }
.sidebar p { font-size: 12px; opacity: 0.7; margin: 20px 10px; }
.sidebar a { display: block; color: white; text-decoration: none; padding: 13px 15px; border-radius: 8px; margin-bottom: 8px; }
.sidebar a:hover, .sidebar a.active { background: #477F5D; }
.main { flex: 1; padding: 35px; min-width: 0; }
.topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; gap: 15px; }
.logout { background: #2F6B4A; color: white; padding: 11px 20px; border-radius: 8px; text-decoration: none; }
.card { background: white; padding: 25px; border-radius: 14px; margin-bottom: 25px; box-shadow: 0 3px 12px rgba(0,0,0,0.05); }
.card h2 { margin-bottom: 20px; color: #2F6B4A; }

input, textarea, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 7px;
    margin: 8px 0 16px;
    font-family: Arial, sans-serif;
    background: white;
}
label { font-weight: bold; font-size: 14px; }
.btn { border: none; padding: 11px 17px; border-radius: 7px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 14px; }
.primary { background: #2F6B4A; color: white; }
.edit { background: #E9EFD9; color: #2F6B4A; }
.delete { background: #FBE5E1; color: #B43D30; }
.cancel { background: #eee; color: #333; margin-left: 5px; }
.message { background: #E9EFD9; padding: 14px; border-radius: 8px; margin-bottom: 20px; }
.message.err { background: #FBE5E1; color: #B43D30; }
.program { border: 1px solid #eee; border-radius: 10px; padding: 20px; margin-bottom: 15px; }
.program h3 { color: #2F6B4A; margin-bottom: 10px; }
.program p { line-height: 1.6; margin-bottom: 10px; white-space: pre-wrap; overflow-wrap: anywhere; }
.info { color: #777; font-size: 13px; margin-bottom: 15px; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.actions form { display: inline; }
.empty { color: #777; padding: 15px 0; }
.hint { font-size: 12px; color: #55665A; margin: -8px 0 16px; line-height: 1.5; }
.formula { font-family: Consolas, monospace; background: #F4F7EC; padding: 10px 12px; border-radius: 7px; margin-bottom: 10px; overflow-wrap: anywhere; font-size: 13px; }
.hasil { color: #2F6B4A; font-weight: bold; margin-bottom: 10px; }
.hasil.err { color: #B43D30; }
.grid4 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }

@media(max-width: 700px) {
    .layout { flex-direction: column; }
    .sidebar { width: 100%; }
    .main { padding: 20px; }
    .grid4 { grid-template-columns: 1fr; }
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
        <a href="program_latihan.php">Program Latihan</a>
        <a href="kelola_makanan.php">Kelola Makanan</a>
        <a href="kelola_rumus.php" class="active">Rumus Kalori</a>
        <a href="rekomendasi_menu.php">Rekomendasi Menu</a>
        <a href="kirim_notifikasi.php">Kirim Notifikasi</a>
        <a href="peserta_program.php">Peserta Program</a>
        <a href="statistik_trainer.php">Statistik</a>
        <a href="edit_profil_trainer_baru.php">Edit Profil</a>
        <a href="akun_trainer.php">Pengaturan Akun</a>
    </aside>

    <main class="main">

        <div class="topbar">
            <h2>Rumus Kalori</h2>
            <a href="dashboard.php?logout=1" class="logout">Logout</a>
        </div>

        <?php if ($pesan !== ""): ?>
            <div class="message"><?= aman($pesan) ?></div>
        <?php endif; ?>

        <section class="card">
            <h2><?= $editData ? "Edit Rumus" : "Tambah Rumus" ?></h2>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= aman($_SESSION["csrf_rumus"]) ?>">
                <input type="hidden" name="aksi" value="<?= $editData ? "edit" : "tambah" ?>">
                <?php if ($editData): ?>
                    <input type="hidden" name="formulaID" value="<?= (int)$editData["formulaID"] ?>">
                <?php endif; ?>

                <label>Nama Rumus</label>
                <input type="text" name="namaRumus" maxlength="100"
                       value="<?= aman($editData["namaRumus"] ?? DEFAULT_NAMA_RUMUS) ?>" required>

                <label>Rumus</label>
                <input type="text" name="formulaExpression" maxlength="255"
                       value="<?= aman($editData["formulaExpression"] ?? DEFAULT_RUMUS) ?>" required>
                <p class="hint">
                    Sudah terisi otomatis dengan rumus standar <b>BMR Mifflin-St Jeor</b>.
                    Tinggal klik <b>Tambah Rumus</b>, atau ubah manual memakai variabel:
                    <b>berat</b> (kg), <b>tinggi</b> (cm), <b>usia</b> (tahun), <b>gender</b> (Male = 1, Female = 0).
                </p>

                <label>Deskripsi (opsional)</label>
                <input type="text" name="deskripsi" maxlength="255"
                       value="<?= aman($editData["deskripsi"] ?? DEFAULT_DESKRIPSI) ?>">

                <button type="submit" class="btn primary">
                    <?= $editData ? "Simpan Perubahan" : "Tambah Rumus" ?>
                </button>
                <?php if ($editData): ?>
                    <a href="kelola_rumus.php" class="btn cancel">Batal</a>
                <?php endif; ?>
            </form>
        </section>

        <section class="card">
            <h2>Simulasi Data Pengguna</h2>

            <?php if ($simError !== ""): ?>
                <div class="message err"><?= aman($simError) ?></div>
            <?php endif; ?>

            <form method="GET">
                <div class="grid4">
                    <div>
                        <label>Berat (kg)</label>
                        <input type="number" name="berat" min="20" max="300" step="0.1"
                               placeholder="Contoh: 70"
                               value="<?= $adaSimulasi ? aman($_GET["berat"]) : "" ?>" required>
                    </div>
                    <div>
                        <label>Tinggi (cm)</label>
                        <input type="number" name="tinggi" min="50" max="250" step="0.1"
                               placeholder="Contoh: 170"
                               value="<?= $adaSimulasi ? aman($_GET["tinggi"]) : "" ?>" required>
                    </div>
                    <div>
                        <label>Usia</label>
                        <input type="number" name="usia" min="5" max="120" step="1"
                               placeholder="Contoh: 25"
                               value="<?= $adaSimulasi ? aman($_GET["usia"]) : "" ?>" required>
                    </div>
                    <div>
                        <label>Gender</label>
                        <select name="gender" required>
                            <option value="" <?= !$adaSimulasi ? "selected" : "" ?>>Pilih Gender</option>
                            <option value="1" <?= ($adaSimulasi && $_GET["gender"] === "1") ? "selected" : "" ?>>Male</option>
                            <option value="0" <?= ($adaSimulasi && $_GET["gender"] === "0") ? "selected" : "" ?>>Female</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn primary">Hitung Semua Rumus</button>
            </form>
        </section>

        <section class="card">
            <h2>Daftar Rumus Saya</h2>

            <?php if (!$rumusList): ?>
                <p class="empty">Belum ada rumus kalori. Silakan langsung klik Tambah Rumus di atas.</p>
            <?php endif; ?>

            <?php foreach ($rumusList as $r): ?>
                <?php
                    if ($sim === null) {
                        $teksHasil = "Hasil simulasi: isi data pengguna yang valid di atas lalu klik Hitung Semua Rumus.";
                        $hasilErr = false;
                    } else {
                        try {
                            $hasil = round(hitungRumus($r["formulaExpression"], $sim), 1);
                            $teksHasil = "Hasil simulasi: " . number_format($hasil, 1, ",", ".") . " kkal";
                            $hasilErr = false;
                        } catch (InvalidArgumentException $e) {
                            $teksHasil = "Rumus tidak dapat dihitung: " . $e->getMessage();
                            $hasilErr = true;
                        }
                    }
                ?>
                <div class="program">
                    <h3><?= aman($r["namaRumus"]) ?></h3>
                    <div class="formula"><?= aman($r["formulaExpression"]) ?></div>
                    <?php if (!empty($r["deskripsi"])): ?>
                        <p><?= aman($r["deskripsi"]) ?></p>
                    <?php endif; ?>
                    <div class="hasil <?= $hasilErr ? "err" : "" ?>"><?= aman($teksHasil) ?></div>
                    <div class="info">Dibuat: <?= aman($r["tanggalDibuat"]) ?></div>

                    <div class="actions">
                        <a href="kelola_rumus.php?edit=<?= (int)$r["formulaID"] ?>" class="btn edit">Edit</a>
                        <form method="POST" onsubmit="return confirm('Yakin ingin menghapus rumus ini?')">
                            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION["csrf_rumus"]) ?>">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="formulaID" value="<?= (int)$r["formulaID"] ?>">
                            <button type="submit" class="btn delete">Hapus</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

    </main>
</div>

</body>
</html>
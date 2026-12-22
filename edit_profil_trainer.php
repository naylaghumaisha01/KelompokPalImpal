
<?php
session_start();

// Pastikan hanya Trainer yang bisa mengakses
if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "trainer") {
    header("Location: index.html");
    exit;
}

require_once "db.php";

$id = $_SESSION["id"];
$pesan = "";

// Ambil data Trainer
$stmt = $conn->prepare(
    "SELECT trainer_name, email, specialization, experience
     FROM trainers
     WHERE id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $id);
$stmt->execute();

$trainer = $stmt->get_result()->fetch_assoc();

if (!$trainer) {
    die("Data Trainer tidak ditemukan.");
}

// Proses ketika tombol Simpan ditekan
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nama = trim($_POST["trainer_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $spesialisasi = trim($_POST["specialization"] ?? "");
    $pengalaman = filter_var(
        $_POST["experience"] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($nama === "" || $email === "" || $spesialisasi === "") {
        $pesan = "Semua kolom wajib diisi.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesan = "Format email tidak valid.";

    } elseif ($pengalaman === false || $pengalaman < 0) {
        $pesan = "Pengalaman harus berupa angka 0 atau lebih.";

    } else {

        try {
            $conn->begin_transaction();

            // Update tabel trainers
            $update = $conn->prepare(
                "UPDATE trainers
                 SET trainer_name = ?,
                     email = ?,
                     specialization = ?,
                     experience = ?
                 WHERE id = ?"
            );

            $update->bind_param(
                "sssii",
                $nama,
                $email,
                $spesialisasi,
                $pengalaman,
                $id
            );

            $update->execute();

            // Simpan perubahan
            $conn->commit();

            header("Location: dashboard.php");
            exit;

        } catch (Throwable $e) {

            $conn->rollback();

            $pesan = "Gagal memperbarui profil. Periksa kembali data email.";
        }
    }

    // Tampilkan kembali data jika validasi gagal
    $trainer["trainer_name"] = $nama;
    $trainer["email"] = $email;
    $trainer["specialization"] = $spesialisasi;
    $trainer["experience"] = $_POST["experience"] ?? "";
}

// Fungsi keamanan tampilan
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Profil Trainer | CaloriMate</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background-color: #F4EED5;
    color: #344B3B;
    padding: 30px;
}

.container {
    background: white;
    max-width: 550px;
    margin: 30px auto;
    padding: 30px;
    border-radius: 15px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

h2 {
    color: #2F6B4A;
    margin-bottom: 20px;
}

label {
    display: block;
    margin-top: 17px;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 12px;
    margin-top: 8px;
    border: 1px solid #ccc;
    border-radius: 7px;
}

button, .back {
    display: inline-block;
    margin-top: 22px;
    padding: 12px 18px;
    border: none;
    border-radius: 7px;
    background: #2F6B4A;
    color: white;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
}

button:hover, .back:hover {
    background: #245638;
}

.pesan {
    color: #b00020;
    margin-bottom: 15px;
}
</style>
</head>

<body>

<div class="container">

    <h2>Edit Profil Trainer</h2>

    <?php if ($pesan): ?>
        <p class="pesan"><?= e($pesan) ?></p>
    <?php endif; ?>

    <form method="POST">

        <label>Nama Trainer</label>
        <input
            type="text"
            name="trainer_name"
            value="<?= e($trainer["trainer_name"]) ?>"
            required
        >

        <label>Email</label>
        <input
            type="email"
            name="email"
            value="<?= e($trainer["email"]) ?>"
            required
        >

        <label>Spesialisasi</label>
        <input
            type="text"
            name="specialization"
            value="<?= e($trainer["specialization"]) ?>"
            required
        >

        <label>Pengalaman (tahun)</label>
        <input
            type="number"
            name="experience"
            min="0"
            value="<?= e($trainer["experience"]) ?>"
            required
        >

        <button type="submit">Simpan Perubahan</button>

        <a href="dashboard.php" class="back">Kembali</a>

    </form>

</div>

</body>
</html>

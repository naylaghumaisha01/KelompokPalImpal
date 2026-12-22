<?php
require_once __DIR__ . "/trainer_layout.php";
$trainerID = trainer_guard();

$stmt = $conn->prepare(
    "SELECT trainer_name, email, specialization, experience
     FROM trainers
     WHERE id = ?
     LIMIT 1"
);
$stmt->bind_param("i", $trainerID);
$stmt->execute();
$trainer = $stmt->get_result()->fetch_assoc();

if (!$trainer) {
    die("Data Trainer tidak ditemukan.");
}

$pesan = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nama         = trim($_POST["trainer_name"] ?? "");
    $email        = trim($_POST["email"] ?? "");
    $spesialisasi = trim($_POST["specialization"] ?? "");
    $pengalaman   = filter_var($_POST["experience"] ?? null, FILTER_VALIDATE_INT);

    if (!t_csrf_ok()) {
        $pesan = "Permintaan tidak valid.";

    } elseif ($nama === "" || $email === "" || $spesialisasi === "") {
        $pesan = "Semua kolom wajib diisi.";

    } elseif (mb_strlen($nama) > 100 || mb_strlen($email) > 100 || mb_strlen($spesialisasi) > 100) {
        $pesan = "Nama, email, dan spesialisasi maksimal 100 karakter.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesan = "Format email tidak valid.";

    } elseif ($pengalaman === false || $pengalaman < 0 || $pengalaman > 80) {
        $pesan = "Pengalaman harus berupa angka antara 0 sampai 80 tahun.";

    } else {
        // Cek nama / email yang sudah dipakai trainer lain, dengan pesan yang spesifik
        $cek = $conn->prepare(
            "SELECT trainer_name, email FROM trainers
             WHERE (trainer_name = ? OR email = ?) AND id <> ?
             LIMIT 1"
        );
        $cek->bind_param("ssi", $nama, $email, $trainerID);
        $cek->execute();
        $bentrok = $cek->get_result()->fetch_assoc();

        if ($bentrok) {
            $pesan = strcasecmp($bentrok["email"], $email) === 0
                ? "Email sudah dipakai trainer lain."
                : "Nama trainer sudah dipakai trainer lain.";
        } else {
            try {
                $conn->begin_transaction();

                $update = $conn->prepare(
                    "UPDATE trainers
                     SET trainer_name = ?, email = ?, specialization = ?, experience = ?
                     WHERE id = ?"
                );
                $update->bind_param("sssii", $nama, $email, $spesialisasi, $pengalaman, $trainerID);
                $update->execute();

                $conn->commit();

                $_SESSION["name"] = $nama;   // agar nama di sesi ikut berubah
                t_redirect("Profil berhasil diperbarui.", "edit_profil_trainer_baru.php");

            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $pesan = "Gagal memperbarui profil. Silakan coba lagi.";
            }
        }
    }

    // Tampilkan kembali input jika gagal
    $trainer["trainer_name"]   = $nama;
    $trainer["email"]          = $email;
    $trainer["specialization"] = $spesialisasi;
    $trainer["experience"]     = $_POST["experience"] ?? "";
}

trainer_head("Edit Profil Trainer", "editprofil");
?>
<section class="card" style="max-width:600px">
    <h2>Data Profil</h2>

    <?php if ($pesan !== ""): ?>
        <p class="warn" style="margin-bottom:15px"><?= aman($pesan) ?></p>
    <?php endif; ?>

    <form method="POST">
        <?= t_csrf_field() ?>

        <label>Nama Trainer</label>
        <input type="text" name="trainer_name" maxlength="100"
               value="<?= aman($trainer["trainer_name"]) ?>" required>

        <label>Email</label>
        <input type="email" name="email" maxlength="100"
               value="<?= aman($trainer["email"]) ?>" required>

        <label>Spesialisasi</label>
        <input type="text" name="specialization" maxlength="100"
               value="<?= aman($trainer["specialization"]) ?>" required>

        <label>Pengalaman (tahun)</label>
        <input type="number" name="experience" min="0" max="80"
               value="<?= aman($trainer["experience"]) ?>" required>

        <button type="submit" class="btn primary">Simpan Perubahan</button>
        <a href="dashboard.php" class="btn cancel">Kembali</a>
    </form>
</section>
<?php trainer_foot();

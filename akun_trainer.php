<?php
require_once __DIR__ . "/trainer_layout.php";
$trainerID = trainer_guard();

$uploadDir = __DIR__ . "/uploads/";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!t_csrf_ok()) {
        t_redirect("Permintaan tidak valid.", "akun_trainer.php");
    }

    $aksi = $_POST["aksi"] ?? "";

    // ---------- GANTI PASSWORD ----------
    if ($aksi === "password") {
        $lama    = $_POST["password_lama"] ?? "";
        $baru    = $_POST["password_baru"] ?? "";
        $konfirm = $_POST["password_konfirmasi"] ?? "";

        $st = $conn->prepare("SELECT password FROM trainers WHERE id = ?");
        $st->bind_param("i", $trainerID);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();

        if (!$row || !password_verify($lama, $row["password"])) {
            t_redirect("Password lama salah.", "akun_trainer.php");
        }
        if (strlen($baru) < 6) {
            t_redirect("Password baru minimal 6 karakter.", "akun_trainer.php");
        }
        if ($baru !== $konfirm) {
            t_redirect("Konfirmasi password tidak sama.", "akun_trainer.php");
        }
        if ($baru === $lama) {
            t_redirect("Password baru harus berbeda dari password lama.", "akun_trainer.php");
        }

        $hash = password_hash($baru, PASSWORD_DEFAULT);
        $st = $conn->prepare("UPDATE trainers SET password = ? WHERE id = ?");
        $st->bind_param("si", $hash, $trainerID);
        $st->execute();

        session_regenerate_id(true);
        t_redirect("Password berhasil diganti.", "akun_trainer.php");
    }

    // ---------- UNGGAH SERTIFIKAT ----------
    if ($aksi === "sertifikat") {
        $f = $_FILES["certificate"] ?? null;

        if (!$f || $f["error"] === UPLOAD_ERR_NO_FILE) {
            t_redirect("Pilih file sertifikat terlebih dahulu.", "akun_trainer.php");
        }
        if ($f["error"] !== UPLOAD_ERR_OK) {
            t_redirect("Unggah gagal. Coba lagi dengan file yang lebih kecil.", "akun_trainer.php");
        }
        if ($f["size"] > 2 * 1024 * 1024) {
            t_redirect("Ukuran sertifikat maksimal 2 MB.", "akun_trainer.php");
        }

        // Cek ekstensi sekaligus isi file (MIME) agar tidak bisa menyamar
        $izin = [
            "pdf"  => "application/pdf",
            "jpg"  => "image/jpeg",
            "jpeg" => "image/jpeg",
            "png"  => "image/png",
        ];
        $ext = strtolower(pathinfo($f["name"], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f["tmp_name"]);

        if (!isset($izin[$ext]) || $izin[$ext] !== $mime) {
            t_redirect("Sertifikat harus berupa file PDF, JPG, atau PNG yang valid.", "akun_trainer.php");
        }

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $namaBaru = uniqid("cert_", true) . "." . $ext;
        if (!move_uploaded_file($f["tmp_name"], $uploadDir . $namaBaru)) {
            t_redirect("Gagal menyimpan file sertifikat.", "akun_trainer.php");
        }

        // Ambil file lama untuk dihapus setelah database berhasil diperbarui
        $st = $conn->prepare("SELECT certificate FROM trainers WHERE id = ?");
        $st->bind_param("i", $trainerID);
        $st->execute();
        $lama = $st->get_result()->fetch_assoc()["certificate"] ?? null;

        $st = $conn->prepare("UPDATE trainers SET certificate = ? WHERE id = ?");
        $st->bind_param("si", $namaBaru, $trainerID);
        $st->execute();

        if (!empty($lama)) {
            $pathLama = $uploadDir . basename($lama);
            if (is_file($pathLama)) {
                @unlink($pathLama);
            }
        }
        t_redirect("Sertifikat berhasil diperbarui.", "akun_trainer.php");
    }

    t_redirect("Aksi tidak dikenal.", "akun_trainer.php");
}

$st = $conn->prepare("SELECT certificate FROM trainers WHERE id = ?");
$st->bind_param("i", $trainerID);
$st->execute();
$sertifikat = $st->get_result()->fetch_assoc()["certificate"] ?? null;

trainer_head("Pengaturan Akun", "akun");
?>
<section class="card">
    <h2>Ganti Password</h2>
    <form method="POST">
        <?= t_csrf_field() ?>
        <input type="hidden" name="aksi" value="password">

        <label>Password Lama</label>
        <input type="password" name="password_lama" autocomplete="current-password" required>

        <label>Password Baru</label>
        <input type="password" name="password_baru" minlength="6" autocomplete="new-password" required>

        <label>Konfirmasi Password Baru</label>
        <input type="password" name="password_konfirmasi" minlength="6" autocomplete="new-password" required>

        <button type="submit" class="btn primary">Ganti Password</button>
    </form>
</section>

<section class="card">
    <h2>Sertifikat</h2>

    <p style="margin-bottom:16px">
        <?php if (!empty($sertifikat)): ?>
            Sertifikat saat ini:
            <a href="uploads/<?= rawurlencode(basename($sertifikat)) ?>" target="_blank">Lihat Sertifikat</a>
        <?php else: ?>
            Belum ada sertifikat.
        <?php endif; ?>
    </p>

    <form method="POST" enctype="multipart/form-data">
        <?= t_csrf_field() ?>
        <input type="hidden" name="aksi" value="sertifikat">

        <label>Unggah Sertifikat Baru</label>
        <input type="file" name="certificate" accept=".pdf,.jpg,.jpeg,.png" required>
        <p class="hint">Format PDF, JPG, atau PNG. Maksimal 2 MB. File lama akan diganti.</p>

        <button type="submit" class="btn primary">Unggah Sertifikat</button>
    </form>
</section>
<?php trainer_foot();

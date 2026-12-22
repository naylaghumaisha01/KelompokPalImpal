<?php
require_once __DIR__ . "/trainer_layout.php";
$trainerID = trainer_guard();
$namaTrainer = $_SESSION["name"] ?? "Trainer";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!t_csrf_ok()) {
        t_redirect("Permintaan tidak valid.", "kirim_notifikasi.php");
    }

    $tujuan = $_POST["tujuan"] ?? "";
    $pesan  = trim($_POST["pesan"] ?? "");

    if ($pesan === "" || mb_strlen($pesan) > 200) {
        t_redirect("Pesan wajib diisi (maksimal 200 karakter).", "kirim_notifikasi.php");
    }

    // Awali dengan nama trainer agar user tahu pengirimnya
    $isi = $namaTrainer . ": " . $pesan;

    if ($tujuan === "all") {
        $n = trainer_kirim_notifikasi($conn, null, $isi);
        t_redirect("Notifikasi terkirim ke " . $n . " user.", "kirim_notifikasi.php");
    }

    $userID = (int)$tujuan;
    $st = $conn->prepare("SELECT username, notif_enabled FROM users WHERE id = ?");
    $st->bind_param("i", $userID);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();

    if (!$u) {
        t_redirect("User tujuan tidak ditemukan.", "kirim_notifikasi.php");
    }
    if ((int)$u["notif_enabled"] !== 1) {
        t_redirect("User " . $u["username"] . " menonaktifkan notifikasi, pesan tidak dikirim.", "kirim_notifikasi.php");
    }

    trainer_kirim_notifikasi($conn, $userID, $isi);
    t_redirect("Notifikasi terkirim ke " . $u["username"] . ".", "kirim_notifikasi.php");
}

$users = $conn->query(
    "SELECT id, username, notif_enabled FROM users ORDER BY username ASC"
)->fetch_all(MYSQLI_ASSOC);

$aktif = 0;
foreach ($users as $u) {
    if ((int)$u["notif_enabled"] === 1) $aktif++;
}

trainer_head("Kirim Notifikasi", "notif");
?>
<section class="card">
    <h2>Kirim Pengingat atau Pesan</h2>

    <?php if (!$users): ?>
        <p class="empty">Belum ada user terdaftar.</p>
    <?php else: ?>
    <form method="POST">
        <?= t_csrf_field() ?>

        <label>Tujuan</label>
        <select name="tujuan" required>
            <option value="all">Semua user dengan notifikasi aktif (<?= (int)$aktif ?> user)</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int)$u["id"] ?>">
                    <?= aman($u["username"]) ?><?= (int)$u["notif_enabled"] === 1 ? "" : " (notifikasi nonaktif)" ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Pesan</label>
        <textarea name="pesan" maxlength="200" placeholder="Contoh: Jangan lupa catat makan siangmu hari ini!" required></textarea>
        <p class="hint">Maksimal 200 karakter. Nama kamu otomatis ditambahkan di awal pesan.</p>

        <button type="submit" class="btn primary">Kirim Notifikasi</button>
    </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Catatan</h2>
    <p class="hint" style="margin:0">
        Notifikasi hanya dikirim ke user yang mengaktifkan pengaturan Notification.
        User yang menonaktifkannya akan dilewati.
    </p>
</section>
<?php trainer_foot();

<?php
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);

$pages = [
  "language" => ["Language", ["Saat ini CaloriMate tersedia dalam satu bahasa tampilan (English dengan konten Bahasa Indonesia).", "Pilihan bahasa lain akan ditambahkan pada pengembangan berikutnya."], "profile.php"],
  "help" => ["Help", ["Mencatat konsumsi: buka Profile > History and Statistics, lalu isi form Catat Konsumsi.", "Mencari kalori makanan: gunakan kolom Search di halaman utama.", "Mengubah data diri: Profile > Edit Profile.", "Butuh bantuan lain? Hubungi kelompok PalImpal."], "profile.php"],
  "privacy" => ["Privacy Policy", ["CaloriMate menyimpan data akun (username, email, data fisik) dan riwayat konsumsi serta latihan untuk menghitung kalori dan statistik kamu.", "Password disimpan dalam bentuk hash, tidak pernah dalam teks asli.", "Kamu dapat mengunduh data lewat Profile > Download Data dan menghapus akun kapan saja lewat Settings."], "settings.php"],
  "terms" => ["Terms and Condition", ["Aplikasi ini dibuat untuk tujuan pembelajaran (tugas besar) dan bukan pengganti saran dokter atau ahli gizi.", "Nilai kalori adalah perkiraan berdasarkan data yang diinput Trainer.", "Pengguna bertanggung jawab atas keakuratan data yang dimasukkan."], "settings.php"],
  "about" => ["About us", ["CaloriMate: Care yourself like CaloriMate do.", "Aplikasi pencatat kalori makanan, riwayat latihan, dan rekomendasi menu.", "Dikembangkan oleh kelompok PalImpal, S1 Informatika, Telkom University."], "settings.php"],
];
$key = $_GET["p"] ?? "help";
if (!isset($pages[$key])) $key = "help";
[$title, $paras, $back] = $pages[$key];

ui_head($title); ?>
<div class="hero logo-hero">
  <a class="back" href="<?= e($back) ?>" aria-label="Kembali">&larr;</a>
  <div><div class="logo">Calori<span> Mate</span></div><div class="tagline">Care yourself like CaloriMate do</div></div>
</div>
<div class="wrap info">
  <h1 class="title"><?= e($title) ?></h1>
  <?php foreach ($paras as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
  <a class="btn-green" href="<?= e($back) ?>">Back</a>
</div>
<?php ui_nav($back === "settings.php" ? 0 : 2, $u); ?>
<?php ui_foot();

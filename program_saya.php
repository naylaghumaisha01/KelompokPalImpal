<?php
// Program Latihan (User): ikuti / berhenti mengikuti program buatan Trainer.
// Data: program_latihan (dibuat Trainer) -> program_diikuti (pilihan User) -> riwayat_latihan (dicatat di history.php)
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);
$uid = (int)$u["id"];

// ---- Ikuti / berhenti ----
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $aksi = $_POST["aksi"] ?? "";
    $pid  = (int)($_POST["programID"] ?? 0);
    $tab  = ($_POST["tab"] ?? "") === "semua" ? "semua" : "saya";

    if (!csrf_ok()) {
        flash("Permintaan tidak valid.", "err");
    } elseif (!in_array($aksi, ["ikuti", "berhenti"], true)) {
        flash("Aksi tidak dikenal.", "err");
    } else {
        $st = $conn->prepare("SELECT nama_program FROM program_latihan WHERE programID = ?");
        $st->bind_param("i", $pid);
        $st->execute();
        $nama = $st->get_result()->fetch_column();
        if ($nama === null || $nama === false) {
            flash("Program tidak ditemukan.", "err");
        } elseif ($aksi === "ikuti") {
            $ins = $conn->prepare("INSERT IGNORE INTO program_diikuti (userID, programID) VALUES (?, ?)");
            $ins->bind_param("ii", $uid, $pid);
            $ins->execute();
            flash("Kamu sekarang mengikuti \"$nama\". Catat latihannya di History & Statistics.");
            $tab = "saya";
        } else {
            $del = $conn->prepare("DELETE FROM program_diikuti WHERE userID = ? AND programID = ?");
            $del->bind_param("ii", $uid, $pid);
            $del->execute();
            flash("Berhenti mengikuti \"$nama\". Riwayat latihanmu tetap tersimpan.");
        }
    }
    header("Location: program_saya.php?tab=" . $tab);
    exit;
}

// ---- Data ----
$q = trim($_GET["q"] ?? "");
$trainerFilter = (int)($_GET["trainer"] ?? 0);

// Program yang diikuti + statistik latihan user pada program itu
$st = $conn->prepare(
    "SELECT p.programID, p.nama_program, p.deskripsi, p.durasi_menit, p.target_kalori, t.trainer_name, d.tanggalIkut,
            (SELECT COUNT(*) FROM riwayat_latihan h WHERE h.userID = d.userID AND h.programID = p.programID) AS sesi,
            (SELECT COALESCE(SUM(h.kaloriTerbakar), 0) FROM riwayat_latihan h WHERE h.userID = d.userID AND h.programID = p.programID) AS kkal
     FROM program_diikuti d
     JOIN program_latihan p ON p.programID = d.programID
     JOIN trainers t ON t.id = p.trainerID
     WHERE d.userID = ?
     ORDER BY d.tanggalIkut DESC"
);
$st->bind_param("i", $uid);
$st->execute();
$saya = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$diikuti = array_map("intval", array_column($saya, "programID"));

// Semua program dari Trainer (dengan pencarian + filter trainer)
$like = "%" . $q . "%";
$sql = "SELECT p.programID, p.nama_program, p.deskripsi, p.durasi_menit, p.target_kalori, p.trainerID, t.trainer_name, t.specialization,
               (SELECT COUNT(*) FROM program_diikuti x WHERE x.programID = p.programID) AS peserta
        FROM program_latihan p
        JOIN trainers t ON t.id = p.trainerID
        WHERE (p.nama_program LIKE ? OR t.trainer_name LIKE ? OR p.deskripsi LIKE ?)";
$types = "sss"; $args = [$like, $like, $like];
if ($trainerFilter > 0) { $sql .= " AND p.trainerID = ?"; $types .= "i"; $args[] = $trainerFilter; }
$sql .= " ORDER BY p.tanggal_dibuat DESC, p.nama_program";
$st = $conn->prepare($sql);
$st->bind_param($types, ...$args);
$st->execute();
$semua = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$trainers = $conn->query(
    "SELECT DISTINCT t.id, t.trainer_name FROM trainers t JOIN program_latihan p ON p.trainerID = t.id ORDER BY t.trainer_name"
)->fetch_all(MYSQLI_ASSOC);

$tab = $_GET["tab"] ?? "";
if (!in_array($tab, ["saya", "semua"], true)) $tab = $saya ? "saya" : "semua";

function chips(array $p): string {
    $c = [];
    if ($p["durasi_menit"] !== null) $c[] = (int)$p["durasi_menit"] . " menit";
    if ($p["target_kalori"] !== null) $c[] = "target " . number_format((float)$p["target_kalori"], 0, ",", ".") . " kkal";
    return $c ? '<div class="chips">' . implode("", array_map(fn($x) => '<span class="chip">' . e($x) . '</span>', $c)) . '</div>' : "";
}
function post_btn(string $aksi, int $pid, string $tab, string $label, string $cls): string {
    return '<form method="post" style="display:inline">'
         . '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
         . '<input type="hidden" name="aksi" value="' . $aksi . '"><input type="hidden" name="programID" value="' . $pid . '">'
         . '<input type="hidden" name="tab" value="' . $tab . '">'
         . '<button type="submit" class="btn-sm ' . $cls . '">' . $label . '</button></form>';
}

ui_head("Program Latihan"); ?>
<div class="hero logo-hero">
  <a class="back" href="profile.php" aria-label="Kembali">&larr;</a>
  <div><div class="logo">Calori<span> Mate</span></div><div class="tagline">Care yourself like CaloriMate do</div></div>
</div>
<?php ui_flash(); ?>
<div class="wrap">
  <h1 class="title">Program Latihan</h1>

  <div class="tabs">
    <a href="?tab=saya" class="<?= $tab === "saya" ? "on" : "" ?>">Program Saya (<?= count($saya) ?>)</a>
    <a href="?tab=semua" class="<?= $tab === "semua" ? "on" : "" ?>">Program dari Trainer (<?= count($semua) ?>)</a>
  </div>

<?php if ($tab === "saya"): ?>
  <?php if (!$saya): ?>
    <div class="pcard"><p>Kamu belum mengikuti program latihan.</p>
      <a class="btn-sm" href="?tab=semua">Lihat program dari Trainer</a></div>
  <?php endif; ?>
  <?php foreach ($saya as $p): ?>
    <div class="pcard">
      <h3><?= e($p["nama_program"]) ?></h3>
      <div class="by">oleh <?= e($p["trainer_name"]) ?> · diikuti sejak <?= e(date("d M Y", strtotime($p["tanggalIkut"]))) ?></div>
      <?php if ($p["deskripsi"]): ?><p><?= e($p["deskripsi"]) ?></p><?php endif; ?>
      <?= chips($p) ?>
      <div class="chips">
        <span class="chip"><?= (int)$p["sesi"] ?> sesi tercatat</span>
        <span class="chip"><?= e(number_format((float)$p["kkal"], 0, ",", ".")) ?> kkal terbakar</span>
      </div>
      <div class="pact">
        <a class="btn-sm" href="history.php?program=<?= (int)$p["programID"] ?>#latihan">Catat latihan</a>
        <?= post_btn("berhenti", (int)$p["programID"], "saya", "Berhenti", "danger") ?>
      </div>
    </div>
  <?php endforeach; ?>

<?php else: ?>
  <form method="get" class="searchrow">
    <input type="hidden" name="tab" value="semua">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari program atau trainer" aria-label="Cari program">
    <select name="trainer" onchange="this.form.submit()" aria-label="Filter trainer">
      <option value="0">Semua trainer</option>
      <?php foreach ($trainers as $t): ?>
        <option value="<?= (int)$t["id"] ?>" <?= $trainerFilter === (int)$t["id"] ? "selected" : "" ?>><?= e($t["trainer_name"]) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?php if (!$semua): ?>
    <div class="pcard"><p><?= ($q !== "" || $trainerFilter) ? "Tidak ada program yang cocok." : "Belum ada program latihan dari Trainer." ?></p></div>
  <?php endif; ?>
  <?php foreach ($semua as $p): $sudah = in_array((int)$p["programID"], $diikuti, true); ?>
    <div class="pcard">
      <h3><?= e($p["nama_program"]) ?></h3>
      <div class="by">oleh <?= e($p["trainer_name"]) ?> · <?= e($p["specialization"]) ?> · <?= (int)$p["peserta"] ?> peserta</div>
      <?php if ($p["deskripsi"]): ?><p><?= e($p["deskripsi"]) ?></p><?php endif; ?>
      <?= chips($p) ?>
      <div class="pact">
        <?php if ($sudah): ?>
          <span class="btn-sm alt" style="cursor:default">✓ Sudah diikuti</span>
          <a class="btn-sm" href="history.php?program=<?= (int)$p["programID"] ?>#latihan">Catat latihan</a>
        <?php else: ?>
          <?= post_btn("ikuti", (int)$p["programID"], "semua", "Ikuti program", "") ?>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

  <a class="btn-green" href="profile.php" style="margin:26px auto 0;width:170px">Back</a>
</div>
<?php ui_nav(2, $u); ?>
<?php ui_foot();

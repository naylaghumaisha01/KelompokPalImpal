<?php
// History & Statistics: riwayat_konsumsi (kalori masuk) + riwayat_latihan (kalori terbakar)
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);

$meals = ["Sarapan", "Makan Siang", "Makan Malam", "Camilan"];

// ---- Catat konsumsi (User.catatKonsumsi) ----
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["aksi"] ?? "") === "latihan") {
    // ---- Catat latihan: jenis latihan = program_latihan buatan Trainer ----
    $programID = (int)($_POST["programID"] ?? 0);
    $durasi    = (int)($_POST["durasi"] ?? 0);
    $kaloriIn  = trim($_POST["kalori"] ?? "");
    $tanggal   = $_POST["tanggal"] ?? date("Y-m-d");
    $catatan   = trim($_POST["catatan"] ?? "");
    $d = DateTime::createFromFormat("Y-m-d", $tanggal);

    if (!csrf_ok()) {
        flash("Permintaan tidak valid.", "err");
    } elseif ($durasi <= 0 || $durasi > 1440 || !$d || $d->format("Y-m-d") !== $tanggal || $tanggal > date("Y-m-d")
              || ($kaloriIn !== "" && (!is_numeric($kaloriIn) || (float)$kaloriIn < 0 || (float)$kaloriIn > 20000))
              || mb_strlen($catatan) > 255) {
        flash("Data latihan tidak valid.", "err");
    } else {
        // Program harus sudah diikuti user (lihat program_saya.php)
        $st = $conn->prepare(
            "SELECT p.durasi_menit, p.target_kalori
             FROM program_latihan p
             JOIN program_diikuti d ON d.programID = p.programID AND d.userID = ?
             WHERE p.programID = ?"
        );
        $st->bind_param("ii", $u["id"], $programID);
        $st->execute();
        $prog = $st->get_result()->fetch_assoc();
        if (!$prog) {
            flash("Program belum kamu ikuti. Ikuti dulu di halaman Program Latihan.", "err");
        } else {
            if ($kaloriIn !== "") {
                $kal = round((float)$kaloriIn, 1);
            } elseif ($prog["target_kalori"] !== null && (int)$prog["durasi_menit"] > 0) {
                $kal = round((float)$prog["target_kalori"] * $durasi / (int)$prog["durasi_menit"], 1);   // proporsional durasi
            } else {
                $kal = 0.0;
            }
            $waktu = $tanggal === date("Y-m-d") ? date("Y-m-d H:i:s") : $tanggal . " 12:00:00";
            $cat = $catatan === "" ? null : $catatan;
            $ins = $conn->prepare(
                "INSERT INTO riwayat_latihan (userID, programID, tanggalLatihan, durasiMenit, kaloriTerbakar, catatan) VALUES (?,?,?,?,?,?)"
            );
            $ins->bind_param("iisids", $u["id"], $programID, $waktu, $durasi, $kal, $cat);
            $ins->execute();
            flash("Latihan dicatat ($durasi menit, " . $kal . " kkal terbakar).");
        }
    }
    header("Location: history.php?period=" . urlencode($_GET["period"] ?? "today"));
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $foodID = (int)($_POST["foodID"] ?? 0);
    $meal   = $_POST["mealTime"] ?? "";
    $qty    = (float)($_POST["quantity"] ?? 0);

    if (!csrf_ok()) {
        flash("Permintaan tidak valid.", "err");
    } elseif (!in_array($meal, $meals, true) || $qty <= 0 || $qty > 50) {
        flash("Data konsumsi tidak valid.", "err");
    } else {
        $st = $conn->prepare("SELECT calories FROM food WHERE foodID = ?");
        $st->bind_param("i", $foodID);
        $st->execute();
        $cal = $st->get_result()->fetch_column();
        if ($cal === null || $cal === false) {
            flash("Makanan tidak ditemukan.", "err");
        } else {
            $total = round((float)$cal * $qty, 1);   // Food.getKaloriByPorsi()
            $ins = $conn->prepare(
                "INSERT INTO riwayat_konsumsi (userID, foodID, mealTime, quantity, caloriesTotal) VALUES (?,?,?,?,?)"
            );
            $ins->bind_param("iisdd", $u["id"], $foodID, $meal, $qty, $total);
            $ins->execute();
            flash("Konsumsi dicatat (" . $total . " kkal).");
        }
    }
    header("Location: history.php?period=" . urlencode($_GET["period"] ?? "today"));
    exit;
}

// ---- Periode ----
$periods = ["today" => "Today", "week" => "Last Week", "month" => "Last Month"];
$period = $_GET["period"] ?? "today";
if (!isset($periods[$period])) $period = "today";
$days  = ["today" => 1, "week" => 7, "month" => 30][$period];
$end   = date("Y-m-d");
$start = date("Y-m-d", strtotime("-" . ($days - 1) . " days"));

// Riwayat konsumsi
$st = $conn->prepare(
    "SELECT r.consumedAt, r.mealTime, r.quantity, r.caloriesTotal, f.name
     FROM riwayat_konsumsi r JOIN food f ON f.foodID = r.foodID
     WHERE r.userID = ? AND DATE(r.consumedAt) BETWEEN ? AND ?
     ORDER BY r.consumedAt DESC, r.consumptionID DESC"
);
$st->bind_param("iss", $u["id"], $start, $end);
$st->execute();
$konsumsi = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Kalori terbakar dari riwayat latihan
$st = $conn->prepare(
    "SELECT h.tanggalLatihan, h.durasiMenit, h.kaloriTerbakar, h.catatan, p.nama_program
     FROM riwayat_latihan h JOIN program_latihan p ON p.programID = h.programID
     WHERE h.userID = ? AND DATE(h.tanggalLatihan) BETWEEN ? AND ?
     ORDER BY h.tanggalLatihan DESC"
);
$st->bind_param("iss", $u["id"], $start, $end);
$st->execute();
$latihan = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Statistik
$masuk = array_sum(array_column($konsumsi, "caloriesTotal"));
$terbakar = array_sum(array_column($latihan, "kaloriTerbakar"));
$perHari = [];
for ($i = 0; $i < $days; $i++) $perHari[date("Y-m-d", strtotime("$start +$i days"))] = 0;
foreach ($konsumsi as $k) $perHari[substr($k["consumedAt"], 0, 10)] += (float)$k["caloriesTotal"];
$bakarHari = array_fill_keys(array_keys($perHari), 0);
foreach ($latihan as $l) $bakarHari[substr($l["tanggalLatihan"], 0, 10)] += (float)$l["kaloriTerbakar"];
$maxHari = max(1, max($perHari), max($bakarHari));
$menitLatihan = array_sum(array_column($latihan, "durasiMenit"));

// Perkembangan: bandingkan dengan periode sebelumnya yang panjangnya sama
$prevEnd   = date("Y-m-d", strtotime("$start -1 day"));
$prevStart = date("Y-m-d", strtotime("$prevEnd -" . ($days - 1) . " days"));
$st = $conn->prepare("SELECT COALESCE(SUM(caloriesTotal),0) FROM riwayat_konsumsi WHERE userID = ? AND DATE(consumedAt) BETWEEN ? AND ?");
$st->bind_param("iss", $u["id"], $prevStart, $prevEnd); $st->execute();
$prevMasuk = (float)$st->get_result()->fetch_column();
$st = $conn->prepare("SELECT COALESCE(SUM(kaloriTerbakar),0) FROM riwayat_latihan WHERE userID = ? AND DATE(tanggalLatihan) BETWEEN ? AND ?");
$st->bind_param("iss", $u["id"], $prevStart, $prevEnd); $st->execute();
$prevBakar = (float)$st->get_result()->fetch_column();
$prevLabel = ["today" => "kemarin", "week" => "7 hari sebelumnya", "month" => "30 hari sebelumnya"][$period];
function delta(float $now, float $prev, string $label, string $nama): string {
    if ($prev <= 0 && $now <= 0) return "$nama: belum ada data pada periode ini maupun $label";
    if ($prev <= 0) return "$nama: " . number_format($now, 0, ",", ".") . " kkal (belum ada data $label)";
    $d = $now - $prev; $pct = round(abs($d) / $prev * 100);
    $arah = $d > 0 ? "▲ naik" : ($d < 0 ? "▼ turun" : "● sama");
    return "$nama: $arah" . ($d != 0 ? " $pct% (" . ($d > 0 ? "+" : "−") . number_format(abs($d), 0, ",", ".") . " kkal)" : "") . " dibanding $label";
}

// Program latihan buatan Trainer yang sudah diikuti user ini
$st = $conn->prepare(
    "SELECT p.programID, p.nama_program, p.durasi_menit, p.target_kalori, t.trainer_name
     FROM program_diikuti d
     JOIN program_latihan p ON p.programID = d.programID
     JOIN trainers t ON t.id = p.trainerID
     WHERE d.userID = ?
     ORDER BY p.nama_program"
);
$st->bind_param("i", $u["id"]);
$st->execute();
$programs = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$pilihProgram = (int)($_GET["program"] ?? 0);   // dari tombol "Catat latihan" di Program Latihan
$rata = $masuk / $days;

$foods = $conn->query("SELECT foodID, name, calories, portion_size FROM food ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$label = $period === "today" ? "Today, " . date("d M Y") : date("d M", strtotime($start)) . " – " . date("d M Y");

ui_head("History & Statistics"); ?>
<div class="hero logo-hero">
  <a class="back" href="profile.php" aria-label="Kembali">&larr;</a>
  <div><div class="logo">Calori<span> Mate</span></div><div class="tagline">Care yourself like CaloriMate do</div></div>
</div>
<?php ui_flash(); ?>
<div class="wrap">
  <label>Period Time</label>
  <div class="card">
    <form method="get">
      <select name="period" onchange="this.form.submit()" aria-label="Period Time">
        <?php foreach ($periods as $k => $v): ?>
          <option value="<?= $k ?>" <?= $k === $period ? "selected" : "" ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <div class="date"><?= e($label) ?></div>

    <div class="stats">
      <div class="stat"><b><?= number_format($masuk, 0, ",", ".") ?></b><small>Kalori masuk (kkal)</small></div>
      <div class="stat"><b><?= number_format($terbakar, 0, ",", ".") ?></b><small>Kalori terbakar (kkal)</small></div>
      <div class="stat"><b><?= number_format($masuk - $terbakar, 0, ",", ".") ?></b><small>Selisih (kkal)</small></div>
    </div>

    <?php if ($days > 1): ?>
      <div class="sub">Riwayat kalori per hari <span style="font-weight:400">(rata-rata <?= number_format($rata, 0, ",", ".") ?> kkal/hari)</span></div>
      <div class="bars">
        <?php foreach ($perHari as $tgl => $v): $bk = $bakarHari[$tgl]; ?>
          <div class="grp" title="<?= e(date("d M", strtotime($tgl))) ?>: masuk <?= round($v) ?> kkal, terbakar <?= round($bk) ?> kkal">
            <div class="bar" style="height:<?= round($v / $maxHari * 100) ?>%"></div>
            <div class="bar burn" style="height:<?= round($bk / $maxHari * 100) ?>%"></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="bar-lbl">
        <?php foreach (array_keys($perHari) as $tgl): ?>
          <span><?= $days <= 7 ? e(date("D", strtotime($tgl))) : e(date("j", strtotime($tgl))) ?></span>
        <?php endforeach; ?>
      </div>
      <div class="legend"><span><i></i>Kalori masuk</span><span><i class="burn"></i>Kalori terbakar</span></div>
    <?php endif; ?>

    <div class="sub">Perkembangan</div>
    <div class="trend"><?= e(delta($masuk, $prevMasuk, $prevLabel, "Kalori masuk")) ?></div>
    <div class="trend"><?= e(delta($terbakar, $prevBakar, $prevLabel, "Kalori terbakar")) ?></div>

    <div class="sub">Riwayat konsumsi</div>
    <?php if (!$konsumsi): ?>
      <div class="empty">Belum ada konsumsi tercatat pada periode ini.</div>
    <?php endif; ?>
    <?php foreach ($konsumsi as $k): ?>
      <div class="entry">
        <div><?= e($k["name"]) ?> × <?= e(rtrim(rtrim(number_format((float)$k["quantity"], 2, ".", ""), "0"), ".")) ?>
          <small><?= e($k["mealTime"]) ?> · <?= e(date("d M H:i", strtotime($k["consumedAt"]))) ?></small></div>
        <div class="kcal"><?= e(number_format((float)$k["caloriesTotal"], 0, ",", ".")) ?> kkal</div>
      </div>
    <?php endforeach; ?>

    <div class="sub">Riwayat latihan <span style="font-weight:400">(<?= count($latihan) ?> sesi · <?= (int)$menitLatihan ?> menit)</span></div>
    <?php if (!$latihan): ?>
      <div class="empty">Belum ada latihan tercatat pada periode ini.</div>
    <?php endif; ?>
    <?php foreach ($latihan as $l): ?>
      <div class="entry">
        <div><?= e($l["nama_program"]) ?>
          <small><?= e($l["durasiMenit"]) ?> menit · <?= e(date("d M H:i", strtotime($l["tanggalLatihan"]))) ?><?= $l["catatan"] ? " · " . e($l["catatan"]) : "" ?></small></div>
        <div class="kcal">−<?= e(number_format((float)$l["kaloriTerbakar"], 0, ",", ".")) ?> kkal</div>
      </div>
    <?php endforeach; ?>
  </div>

  <label>Catat Konsumsi</label>
  <div class="card">
    <form method="post" action="history.php?period=<?= e($period) ?>">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <select name="foodID" required aria-label="Makanan">
        <?php foreach ($foods as $f): ?>
          <option value="<?= (int)$f["foodID"] ?>"><?= e($f["name"]) ?> (<?= e($f["calories"] + 0) ?> kkal / <?= e($f["portion_size"] + 0) ?> g)</option>
        <?php endforeach; ?>
      </select>
      <div class="row" style="margin-top:10px">
        <div><select name="mealTime" aria-label="Waktu makan"><?php foreach ($meals as $m) echo "<option>" . e($m) . "</option>"; ?></select></div>
        <div><input type="number" name="quantity" value="1" min="0.25" max="50" step="0.25" aria-label="Jumlah porsi" style="height:36px;background:rgba(255,255,255,.5);border-color:#8fb89a;font-size:12px" required></div>
      </div>
      <button type="submit" class="btn-green" style="margin-top:14px">Simpan</button>
    </form>
  </div>

  <label id="latihan">Catat Latihan</label>
  <div class="card">
    <?php if (!$programs): ?>
      <div class="empty">Kamu belum mengikuti program latihan.<br><a href="program_saya.php" style="text-decoration:underline;font-weight:600">Pilih program dari Trainer</a></div>
    <?php else: ?>
    <form method="post" action="history.php?period=<?= e($period) ?>" id="formLatihan">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="aksi" value="latihan">
      <select name="programID" id="selProgram" required aria-label="Program latihan">
        <?php foreach ($programs as $pr): ?>
          <option value="<?= (int)$pr["programID"] ?>" <?= $pilihProgram === (int)$pr["programID"] ? "selected" : "" ?>
                  data-durasi="<?= e($pr["durasi_menit"] ?? "") ?>" data-kalori="<?= e($pr["target_kalori"] ?? "") ?>">
            <?= e($pr["nama_program"]) ?> — <?= e($pr["trainer_name"]) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="row" style="margin-top:10px">
        <div><input type="number" name="durasi" id="inDurasi" min="1" max="1440" placeholder="Durasi (menit)" aria-label="Durasi menit" class="mini" required></div>
        <div><input type="number" name="kalori" id="inKalori" min="0" step="0.1" placeholder="Kalori terbakar (kkal)" aria-label="Kalori terbakar" class="mini"></div>
      </div>
      <div class="row" style="margin-top:10px">
        <div><input type="date" name="tanggal" value="<?= e(date("Y-m-d")) ?>" max="<?= e(date("Y-m-d")) ?>" aria-label="Tanggal latihan" class="mini" required></div>
        <div><input type="text" name="catatan" maxlength="255" placeholder="Catatan (opsional)" aria-label="Catatan" class="mini"></div>
      </div>
      <button type="submit" class="btn-green" style="margin-top:14px">Simpan</button>
      <a href="program_saya.php" style="display:block;text-align:center;margin-top:10px;font-size:12px;font-weight:600;text-decoration:underline">Kelola program yang diikuti</a>
    </form>
    <script>
      (function(){
        var sel = document.getElementById('selProgram'), d = document.getElementById('inDurasi'), k = document.getElementById('inKalori');
        var baseD = null, baseK = null, kEdited = false;
        function load(){
          var o = sel.options[sel.selectedIndex];
          baseD = parseFloat(o.dataset.durasi) || null; baseK = parseFloat(o.dataset.kalori);
          if (isNaN(baseK)) baseK = null; kEdited = false;
          d.value = baseD || ''; k.value = (baseK !== null) ? baseK : '';
        }
        sel.addEventListener('change', load);
        k.addEventListener('input', function(){ kEdited = true; });
        // kalori terbakar ikut proporsional dengan durasi, kecuali sudah diubah manual
        d.addEventListener('input', function(){
          if (!kEdited && baseD && baseK !== null) k.value = Math.round(baseK * (parseFloat(d.value) || 0) / baseD * 10) / 10;
        });
        load();
      })();
    </script>
    <?php endif; ?>
  </div>

  <a class="btn-green" href="profile.php" style="margin:26px auto 0;width:170px">Back</a>
</div>
<?php ui_nav(2, $u); ?>
<?php ui_foot();

<?php
// History & Statistics: riwayat_konsumsi (kalori masuk) + riwayat_latihan (kalori terbakar)
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);

$meals = ["Sarapan", "Makan Siang", "Makan Malam", "Camilan"];

// ---- Catat konsumsi (User.catatKonsumsi) ----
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
    "SELECT h.tanggalLatihan, h.durasiMenit, h.kaloriTerbakar, p.nama_program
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
$maxHari = max(1, max($perHari));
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
        <?php foreach ($perHari as $tgl => $v): ?>
          <div class="bar" style="height:<?= round($v / $maxHari * 100) ?>%" title="<?= e(date("d M", strtotime($tgl))) ?>: <?= round($v) ?> kkal"></div>
        <?php endforeach; ?>
      </div>
      <div class="bar-lbl">
        <?php foreach (array_keys($perHari) as $tgl): ?>
          <span><?= $days <= 7 ? e(date("D", strtotime($tgl))) : e(date("j", strtotime($tgl))) ?></span>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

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

    <?php if ($latihan): ?>
      <div class="sub">Riwayat latihan</div>
      <?php foreach ($latihan as $l): ?>
        <div class="entry">
          <div><?= e($l["nama_program"]) ?>
            <small><?= e($l["durasiMenit"]) ?> menit · <?= e(date("d M H:i", strtotime($l["tanggalLatihan"]))) ?></small></div>
          <div class="kcal">−<?= e(number_format((float)$l["kaloriTerbakar"], 0, ",", ".")) ?> kkal</div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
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

  <a class="btn-green" href="profile.php" style="margin:26px auto 0;width:170px">Back</a>
</div>
<?php ui_nav(2, $u); ?>
<?php ui_foot();

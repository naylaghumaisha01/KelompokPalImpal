<?php
require_once __DIR__ . "/trainer_layout.php";
require_once __DIR__ . "/rumus_helper.php";
$trainerID = trainer_guard();

function hitungBMI($berat, $tinggiCm) {
    $m = (float)$tinggiCm / 100;
    return $m > 0 ? (float)$berat / ($m * $m) : 0;
}

function kategoriBMI($bmi) {
    if ($bmi < 18.5) return "Berat badan kurang";
    if ($bmi < 25)   return "Normal";
    if ($bmi < 30)   return "Berat badan berlebih";
    return "Obesitas";
}

$userID = (int)($_GET["user"] ?? 0);

// ================= DETAIL USER =================
if ($userID > 0) {
    $st = $conn->prepare("SELECT id, username, gender, age, height, weight FROM users WHERE id = ?");
    $st->bind_param("i", $userID);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    if (!$u) {
        t_redirect("User tidak ditemukan.", "pantau_user.php");
    }

    // Data 7 hari terakhir (termasuk hari ini)
    $mulai = date("Y-m-d", strtotime("-6 days"));

    $st = $conn->prepare(
        "SELECT DATE(consumedAt) AS tgl, SUM(caloriesTotal) AS kal
         FROM riwayat_konsumsi
         WHERE userID = ? AND DATE(consumedAt) >= ?
         GROUP BY DATE(consumedAt)"
    );
    $st->bind_param("is", $userID, $mulai);
    $st->execute();
    $masukHari = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), "kal", "tgl");

    $st = $conn->prepare(
        "SELECT DATE(tanggalLatihan) AS tgl, SUM(kaloriTerbakar) AS kal
         FROM riwayat_latihan
         WHERE userID = ? AND DATE(tanggalLatihan) >= ?
         GROUP BY DATE(tanggalLatihan)"
    );
    $st->bind_param("is", $userID, $mulai);
    $st->execute();
    $bakarHari = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), "kal", "tgl");

    $hari = [];
    $totalMasuk = 0;
    $totalBakar = 0;
    for ($i = 0; $i < 7; $i++) {
        $tgl = date("Y-m-d", strtotime("$mulai +$i days"));
        $m = (float)($masukHari[$tgl] ?? 0);
        $b = (float)($bakarHari[$tgl] ?? 0);
        $hari[$tgl] = ["masuk" => $m, "bakar" => $b];
        $totalMasuk += $m;
        $totalBakar += $b;
    }
    $rataMasuk = $totalMasuk / 7;
    $maxHari = max(1, ...array_map(fn($h) => $h["masuk"], array_values($hari)));

    // Konsumsi terbaru
    $st = $conn->prepare(
        "SELECT r.consumedAt, r.mealTime, r.quantity, r.caloriesTotal, f.name
         FROM riwayat_konsumsi r JOIN food f ON f.foodID = r.foodID
         WHERE r.userID = ?
         ORDER BY r.consumedAt DESC, r.consumptionID DESC
         LIMIT 10"
    );
    $st->bind_param("i", $userID);
    $st->execute();
    $konsumsiBaru = $st->get_result()->fetch_all(MYSQLI_ASSOC);

    // Rumus milik trainer untuk memperkirakan kebutuhan kalori
    $st = $conn->prepare(
        "SELECT formulaID, namaRumus, formulaExpression
         FROM rumus_kalori WHERE trainerID = ? ORDER BY namaRumus ASC"
    );
    $st->bind_param("i", $trainerID);
    $st->execute();
    $rumusList = $st->get_result()->fetch_all(MYSQLI_ASSOC);

    $rumusDipilih = null;
    $pilihID = (int)($_GET["rumus"] ?? 0);
    foreach ($rumusList as $r) {
        if ((int)$r["formulaID"] === $pilihID) $rumusDipilih = $r;
    }
    if (!$rumusDipilih && $rumusList) $rumusDipilih = $rumusList[0];

    $kebutuhan = null;
    $errRumus = "";
    if ($rumusDipilih) {
        try {
            $kebutuhan = hitungRumus($rumusDipilih["formulaExpression"], [
                "berat"  => (float)$u["weight"],
                "tinggi" => (float)$u["height"],
                "usia"   => (float)$u["age"],
                "gender" => $u["gender"] === "Male" ? 1 : 0,
            ]);
        } catch (InvalidArgumentException $e) {
            $errRumus = $e->getMessage();
        }
    }

    $bmi = hitungBMI($u["weight"], $u["height"]);

    trainer_head("Pantau User", "pantau");
    ?>
    <p style="margin-bottom:15px"><a href="pantau_user.php">&larr; Kembali ke daftar user</a></p>

    <section class="card">
        <h2><?= aman($u["username"]) ?></h2>
        <div class="stat-grid" style="margin-bottom:10px">
            <div class="stat"><b><?= aman($u["gender"]) ?></b><small>Gender</small></div>
            <div class="stat"><b><?= (int)$u["age"] ?></b><small>Usia (tahun)</small></div>
            <div class="stat"><b><?= aman(angka($u["height"])) ?> / <?= aman(angka($u["weight"])) ?></b><small>Tinggi (cm) / Berat (kg)</small></div>
            <div class="stat"><b><?= aman(number_format($bmi, 1)) ?></b><small>BMI: <?= aman(kategoriBMI($bmi)) ?></small></div>
        </div>
        <div class="actions">
            <a href="rekomendasi_menu.php?untuk=<?= (int)$u["id"] ?>" class="btn primary">Buat Rekomendasi Menu</a>
            <a href="kirim_notifikasi.php?untuk=<?= (int)$u["id"] ?>" class="btn edit">Kirim Notifikasi</a>
        </div>
    </section>

    <section class="card">
        <h2>Perkiraan Kebutuhan Kalori</h2>
        <?php if (!$rumusList): ?>
            <p class="empty">Kamu belum punya rumus kalori. Buat dulu di <a href="kelola_rumus.php">Rumus Kalori</a>.</p>
        <?php else: ?>
            <form method="GET" class="search">
                <input type="hidden" name="user" value="<?= (int)$userID ?>">
                <select name="rumus" style="margin:0" onchange="this.form.submit()">
                    <?php foreach ($rumusList as $r): ?>
                        <option value="<?= (int)$r["formulaID"] ?>"
                            <?= $rumusDipilih && (int)$rumusDipilih["formulaID"] === (int)$r["formulaID"] ? "selected" : "" ?>>
                            <?= aman($r["namaRumus"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn primary">Terapkan</button></noscript>
            </form>

            <?php if ($errRumus !== ""): ?>
                <p class="hasil err">Rumus tidak dapat dihitung: <?= aman($errRumus) ?></p>
            <?php else: ?>
                <p class="hasil">Kebutuhan: <?= aman(number_format($kebutuhan, 0, ",", ".")) ?> kkal/hari</p>
                <p>
                    Rata-rata asupan 7 hari terakhir: <strong><?= aman(number_format($rataMasuk, 0, ",", ".")) ?> kkal/hari</strong>
                    <?php $selisih = $rataMasuk - $kebutuhan; ?>
                    <?php if ($totalMasuk <= 0): ?>
                        <span class="muted">(belum ada konsumsi tercatat)</span>
                    <?php elseif ($selisih > 0): ?>
                        <span class="warn">(lebih <?= aman(number_format($selisih, 0, ",", ".")) ?> kkal dari kebutuhan)</span>
                    <?php else: ?>
                        <span class="ok">(kurang <?= aman(number_format(-$selisih, 0, ",", ".")) ?> kkal dari kebutuhan)</span>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Kalori 7 Hari Terakhir</h2>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Tanggal</th><th>Kalori Masuk</th><th></th><th>Kalori Terbakar</th></tr></thead>
            <tbody>
            <?php foreach ($hari as $tgl => $h): ?>
                <tr>
                    <td><?= aman(date("D, d M", strtotime($tgl))) ?></td>
                    <td><?= aman(number_format($h["masuk"], 0, ",", ".")) ?> kkal</td>
                    <td style="width:35%">
                        <div class="bar-bg"><div class="bar-fill" style="width:<?= round($h["masuk"] / $maxHari * 100) ?>%"></div></div>
                    </td>
                    <td><?= aman(number_format($h["bakar"], 0, ",", ".")) ?> kkal</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="card">
        <h2>Konsumsi Terbaru</h2>
        <?php if (!$konsumsiBaru): ?>
            <p class="empty">User ini belum mencatat konsumsi.</p>
        <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Waktu</th><th>Makanan</th><th>Porsi</th><th>Kalori</th></tr></thead>
            <tbody>
            <?php foreach ($konsumsiBaru as $k): ?>
                <tr>
                    <td><?= aman(date("d M H:i", strtotime($k["consumedAt"]))) ?> <span class="badge"><?= aman($k["mealTime"]) ?></span></td>
                    <td><?= aman($k["name"]) ?></td>
                    <td><?= aman(angka($k["quantity"], 2)) ?></td>
                    <td><?= aman(angka($k["caloriesTotal"])) ?> kkal</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </section>
    <?php
    trainer_foot();
    exit;
}

// ================= DAFTAR USER =================
$q = trim($_GET["q"] ?? "");
$like = "%" . $q . "%";
$mulai = date("Y-m-d", strtotime("-6 days")) . " 00:00:00";

$st = $conn->prepare(
    "SELECT u.id, u.username, u.gender, u.age, u.height, u.weight,
            (SELECT COALESCE(SUM(r.caloriesTotal), 0) FROM riwayat_konsumsi r
              WHERE r.userID = u.id AND r.consumedAt >= ?) AS masuk,
            (SELECT COALESCE(SUM(h.kaloriTerbakar), 0) FROM riwayat_latihan h
              WHERE h.userID = u.id AND h.tanggalLatihan >= ?) AS bakar
     FROM users u
     WHERE u.username LIKE ?
     ORDER BY u.username ASC"
);
$st->bind_param("sss", $mulai, $mulai, $like);
$st->execute();
$users = $st->get_result()->fetch_all(MYSQLI_ASSOC);

trainer_head("Pantau User", "pantau");
?>
<section class="card">
    <h2>Daftar User</h2>

    <form method="GET" class="search">
        <input type="text" name="q" placeholder="Cari username..." value="<?= aman($q) ?>">
        <button type="submit" class="btn primary">Cari</button>
        <?php if ($q !== ""): ?><a href="pantau_user.php" class="btn cancel">Reset</a><?php endif; ?>
    </form>

    <?php if (!$users): ?>
        <p class="empty">Tidak ada user ditemukan.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Username</th><th>Gender</th><th>Usia</th><th>BMI</th>
                <th>Rata-rata Masuk / Hari</th><th>Rata-rata Terbakar / Hari</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <?php $bmi = hitungBMI($u["weight"], $u["height"]); ?>
            <tr>
                <td><strong><?= aman($u["username"]) ?></strong></td>
                <td><?= aman($u["gender"]) ?></td>
                <td><?= (int)$u["age"] ?></td>
                <td><?= aman(number_format($bmi, 1)) ?> <span class="badge"><?= aman(kategoriBMI($bmi)) ?></span></td>
                <td><?= aman(number_format((float)$u["masuk"] / 7, 0, ",", ".")) ?> kkal</td>
                <td><?= aman(number_format((float)$u["bakar"] / 7, 0, ",", ".")) ?> kkal</td>
                <td><a href="pantau_user.php?user=<?= (int)$u["id"] ?>" class="btn edit btn-sm">Detail</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="hint" style="margin-top:12px">Rata-rata dihitung dari 7 hari terakhir.</p>
    <?php endif; ?>
</section>
<?php trainer_foot();

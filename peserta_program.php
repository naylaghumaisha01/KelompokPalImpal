<?php
require_once __DIR__ . "/trainer_layout.php";
$trainerID = trainer_guard();

// Ringkasan per program milik trainer
$st = $conn->prepare(
    "SELECT p.programID, p.nama_program, p.target_kalori,
            (SELECT COUNT(*) FROM program_diikuti d WHERE d.programID = p.programID) AS peserta,
            (SELECT COUNT(*) FROM riwayat_latihan h WHERE h.programID = p.programID) AS sesi,
            (SELECT COALESCE(SUM(h.kaloriTerbakar), 0) FROM riwayat_latihan h WHERE h.programID = p.programID) AS total_kalori,
            (SELECT MAX(h.tanggalLatihan) FROM riwayat_latihan h WHERE h.programID = p.programID) AS terakhir
     FROM program_latihan p
     WHERE p.trainerID = ?
     ORDER BY peserta DESC, p.nama_program ASC"
);
$st->bind_param("i", $trainerID);
$st->execute();
$ringkasan = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Filter program untuk daftar sesi terbaru
$filter = (int)($_GET["program"] ?? 0);
$idProgramku = array_map("intval", array_column($ringkasan, "programID"));
if (!in_array($filter, $idProgramku, true)) {
    $filter = 0;
}

$sql = "SELECT h.tanggalLatihan, h.durasiMenit, h.kaloriTerbakar, h.catatan,
               p.nama_program, u.username
        FROM riwayat_latihan h
        JOIN program_latihan p ON p.programID = h.programID
        JOIN users u ON u.id = h.userID
        WHERE p.trainerID = ?";
if ($filter > 0) {
    $sql .= " AND p.programID = ?";
}
$sql .= " ORDER BY h.tanggalLatihan DESC LIMIT 20";

$st = $conn->prepare($sql);
if ($filter > 0) {
    $st->bind_param("ii", $trainerID, $filter);
} else {
    $st->bind_param("i", $trainerID);
}
$st->execute();
$sesiTerbaru = $st->get_result()->fetch_all(MYSQLI_ASSOC);

trainer_head("Peserta Program", "peserta");
?>
<section class="card">
    <h2>Ringkasan per Program</h2>

    <?php if (!$ringkasan): ?>
        <p class="empty">
            Kamu belum punya program latihan.
            Buat dulu di <a href="program_latihan.php">Program Latihan</a>.
        </p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Program</th>
                <th>Peserta Terdaftar</th>
                <th>Sesi</th>
                <th>Total Kalori Terbakar</th>
                <th>Latihan Terakhir</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($ringkasan as $r): ?>
            <tr>
                <td><strong><?= aman($r["nama_program"]) ?></strong></td>
                <td><?= (int)$r["peserta"] ?> user</td>
                <td><?= (int)$r["sesi"] ?></td>
                <td><?= aman(number_format((float)$r["total_kalori"], 0, ",", ".")) ?> kkal</td>
                <td>
                    <?php if ($r["terakhir"]): ?>
                        <?= aman(date("d M Y H:i", strtotime($r["terakhir"]))) ?>
                    <?php else: ?>
                        <span class="muted">Belum ada</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>

<?php if ($ringkasan): ?>
<section class="card">
    <h2>Sesi Latihan Terbaru</h2>

    <form method="GET" class="search">
        <select name="program" style="margin:0" onchange="this.form.submit()">
            <option value="0">Semua program</option>
            <?php foreach ($ringkasan as $r): ?>
                <option value="<?= (int)$r["programID"] ?>" <?= $filter === (int)$r["programID"] ? "selected" : "" ?>>
                    <?= aman($r["nama_program"]) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn primary">Terapkan</button></noscript>
    </form>

    <?php if (!$sesiTerbaru): ?>
        <p class="empty">Belum ada user yang mencatat latihan pada program ini.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead>
            <tr><th>Tanggal</th><th>User</th><th>Program</th><th>Durasi</th><th>Kalori Terbakar</th><th>Catatan</th></tr>
        </thead>
        <tbody>
        <?php foreach ($sesiTerbaru as $s): ?>
            <tr>
                <td><?= aman(date("d M Y H:i", strtotime($s["tanggalLatihan"]))) ?></td>
                <td><?= aman($s["username"]) ?></td>
                <td><?= aman($s["nama_program"]) ?></td>
                <td><?= (int)$s["durasiMenit"] ?> menit</td>
                <td><?= aman(angka($s["kaloriTerbakar"])) ?> kkal</td>
                <td><?= $s["catatan"] !== null && $s["catatan"] !== "" ? aman($s["catatan"]) : '<span class="muted">-</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="hint" style="margin-top:12px">Menampilkan maksimal 20 sesi terbaru.</p>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php trainer_foot();

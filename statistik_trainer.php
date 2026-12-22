<?php
require_once __DIR__ . "/trainer_layout.php";
$trainerID = trainer_guard();

// Ambil satu angka dari query dengan satu parameter trainerID
function hitung($conn, $sql, $trainerID) {
    $st = $conn->prepare($sql);
    $st->bind_param("i", $trainerID);
    $st->execute();
    $row = $st->get_result()->fetch_row();
    return $row ? (float)$row[0] : 0;
}

$jmlProgram = hitung($conn, "SELECT COUNT(*) FROM program_latihan WHERE trainerID = ?", $trainerID);
$jmlMakanan = hitung($conn, "SELECT COUNT(*) FROM food WHERE trainerID = ?", $trainerID);
$jmlRumus   = hitung($conn, "SELECT COUNT(*) FROM rumus_kalori WHERE trainerID = ?", $trainerID);
$jmlMenu    = hitung($conn, "SELECT COUNT(*) FROM rekomendasi_menu WHERE trainerID = ?", $trainerID);

$jmlPeserta = hitung($conn,
    "SELECT COUNT(DISTINCT h.userID)
     FROM riwayat_latihan h JOIN program_latihan p ON p.programID = h.programID
     WHERE p.trainerID = ?", $trainerID);
$jmlSesi = hitung($conn,
    "SELECT COUNT(*)
     FROM riwayat_latihan h JOIN program_latihan p ON p.programID = h.programID
     WHERE p.trainerID = ?", $trainerID);
$totalBakar = hitung($conn,
    "SELECT COALESCE(SUM(h.kaloriTerbakar), 0)
     FROM riwayat_latihan h JOIN program_latihan p ON p.programID = h.programID
     WHERE p.trainerID = ?", $trainerID);

// Program terpopuler
$st = $conn->prepare(
    "SELECT p.nama_program, COUNT(DISTINCT h.userID) AS peserta
     FROM program_latihan p
     LEFT JOIN riwayat_latihan h ON h.programID = p.programID
     WHERE p.trainerID = ?
     GROUP BY p.programID, p.nama_program
     ORDER BY peserta DESC, p.nama_program ASC
     LIMIT 5"
);
$st->bind_param("i", $trainerID);
$st->execute();
$topProgram = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$maxPeserta = max(1, ...array_map("intval", array_column($topProgram, "peserta") ?: [0]));

// Makanan buatan trainer yang paling sering dicatat user
$st = $conn->prepare(
    "SELECT f.name, COUNT(r.consumptionID) AS dicatat
     FROM food f
     JOIN riwayat_konsumsi r ON r.foodID = f.foodID
     WHERE f.trainerID = ?
     GROUP BY f.foodID, f.name
     ORDER BY dicatat DESC, f.name ASC
     LIMIT 5"
);
$st->bind_param("i", $trainerID);
$st->execute();
$topMakanan = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$maxDicatat = max(1, ...array_map("intval", array_column($topMakanan, "dicatat") ?: [0]));

trainer_head("Statistik Trainer", "statistik");
?>
<div class="stat-grid">
    <div class="stat"><b><?= (int)$jmlProgram ?></b><small>Program latihan</small></div>
    <div class="stat"><b><?= (int)$jmlMakanan ?></b><small>Makanan yang kamu input</small></div>
    <div class="stat"><b><?= (int)$jmlRumus ?></b><small>Rumus kalori</small></div>
    <div class="stat"><b><?= (int)$jmlMenu ?></b><small>Rekomendasi menu</small></div>
</div>

<div class="stat-grid">
    <div class="stat"><b><?= (int)$jmlPeserta ?></b><small>User yang mengikuti programmu</small></div>
    <div class="stat"><b><?= (int)$jmlSesi ?></b><small>Total sesi latihan</small></div>
    <div class="stat"><b><?= aman(number_format($totalBakar, 0, ",", ".")) ?></b><small>Total kalori terbakar (kkal)</small></div>
</div>

<section class="card">
    <h2>Program Terpopuler</h2>
    <?php if (!$topProgram): ?>
        <p class="empty">Belum ada program latihan.</p>
    <?php else: ?>
    <table>
        <tbody>
        <?php foreach ($topProgram as $p): ?>
            <tr>
                <td style="width:40%"><strong><?= aman($p["nama_program"]) ?></strong></td>
                <td>
                    <div class="bar-bg"><div class="bar-fill" style="width:<?= round(((int)$p["peserta"] / $maxPeserta) * 100) ?>%"></div></div>
                </td>
                <td style="width:90px"><?= (int)$p["peserta"] ?> user</td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Makanan Buatanmu yang Paling Sering Dicatat</h2>
    <?php if (!$topMakanan): ?>
        <p class="empty">Belum ada makanan buatanmu yang dicatat user.</p>
    <?php else: ?>
    <table>
        <tbody>
        <?php foreach ($topMakanan as $m): ?>
            <tr>
                <td style="width:40%"><strong><?= aman($m["name"]) ?></strong></td>
                <td>
                    <div class="bar-bg"><div class="bar-fill" style="width:<?= round(((int)$m["dicatat"] / $maxDicatat) * 100) ?>%"></div></div>
                </td>
                <td style="width:90px"><?= (int)$m["dicatat"] ?> kali</td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>
<?php trainer_foot();

<?php
require_once __DIR__ . "/trainer_layout.php";
$trainerID = trainer_guard();
$namaTrainer = $_SESSION["name"] ?? "Trainer";

$waktuList = ["Sarapan", "Makan Siang", "Makan Malam", "Camilan"];

// Ambil menu milik trainer (null jika bukan miliknya)
function menuMilikku($conn, $menuID, $trainerID) {
    $st = $conn->prepare(
        "SELECT r.recommendationID, r.namaMenu, r.userID, r.tanggalRekomendasi,
                r.targetKalori, r.deskripsi, u.username
         FROM rekomendasi_menu r
         LEFT JOIN users u ON u.id = r.userID
         WHERE r.recommendationID = ? AND r.trainerID = ?"
    );
    $st->bind_param("ii", $menuID, $trainerID);
    $st->execute();
    return $st->get_result()->fetch_assoc();
}

// Baca & validasi field menu dari form. Hasil: ["err" => "..."] atau data bersih
function bacaMenu($conn) {
    $nama      = trim($_POST["namaMenu"] ?? "");
    $tanggal   = trim($_POST["tanggalRekomendasi"] ?? "");
    $targetIn  = trim($_POST["targetKalori"] ?? "");
    $deskripsi = trim($_POST["deskripsi"] ?? "");
    $userIn    = trim($_POST["userID"] ?? "");

    if ($nama === "" || mb_strlen($nama) > 100) {
        return ["err" => "Nama menu wajib diisi (maksimal 100 karakter)."];
    }
    $d = DateTime::createFromFormat("Y-m-d", $tanggal);
    if (!$d || $d->format("Y-m-d") !== $tanggal) {
        return ["err" => "Tanggal rekomendasi tidak valid."];
    }
    if ($targetIn !== "" && (!is_numeric($targetIn) || (float)$targetIn < 0)) {
        return ["err" => "Target kalori tidak valid."];
    }
    if (mb_strlen($deskripsi) > 255) {
        return ["err" => "Deskripsi maksimal 255 karakter."];
    }

    $userID = null;
    if ($userIn !== "") {
        $userID = (int)$userIn;
        $st = $conn->prepare("SELECT id FROM users WHERE id = ?");
        $st->bind_param("i", $userID);
        $st->execute();
        if (!$st->get_result()->fetch_assoc()) {
            return ["err" => "User tujuan tidak ditemukan."];
        }
    }

    return [
        "nama"      => $nama,
        "tanggal"   => $tanggal,
        "target"    => $targetIn === "" ? null : (float)$targetIn,
        "deskripsi" => $deskripsi === "" ? null : $deskripsi,
        "userID"    => $userID,
    ];
}

// ---------- PROSES FORM ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $aksi   = $_POST["aksi"] ?? "";
    $menuID = (int)($_POST["menuID"] ?? 0);
    $kembali = $menuID > 0 ? "rekomendasi_menu.php?menu=" . $menuID : "rekomendasi_menu.php";

    if (!t_csrf_ok()) {
        t_redirect("Permintaan tidak valid.", "rekomendasi_menu.php");
    }

    if ($aksi === "tambah_menu" || $aksi === "edit_menu") {

        $m = bacaMenu($conn);
        if (isset($m["err"])) {
            t_redirect($m["err"], $kembali);
        }

        if ($aksi === "tambah_menu") {
            $st = $conn->prepare(
                "INSERT INTO rekomendasi_menu
                 (trainerID, userID, namaMenu, tanggalRekomendasi, targetKalori, deskripsi)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $st->bind_param("iissds", $trainerID, $m["userID"], $m["nama"], $m["tanggal"], $m["target"], $m["deskripsi"]);
            $st->execute();
            $baru = (int)$conn->insert_id;

            $info = "";
            if (!empty($_POST["kirim_notif"])) {
                $pesan = "Trainer " . $namaTrainer . " membuat rekomendasi menu: " . $m["nama"];
                $n = trainer_kirim_notifikasi($conn, $m["userID"], $pesan);
                $info = " Notifikasi terkirim ke " . $n . " user.";
            }
            t_redirect("Menu dibuat. Sekarang tambahkan makanan ke menu ini." . $info, "rekomendasi_menu.php?menu=" . $baru);
        }

        if (!menuMilikku($conn, $menuID, $trainerID)) {
            t_redirect("Menu tidak ditemukan.", "rekomendasi_menu.php");
        }
        $st = $conn->prepare(
            "UPDATE rekomendasi_menu
             SET userID = ?, namaMenu = ?, tanggalRekomendasi = ?, targetKalori = ?, deskripsi = ?
             WHERE recommendationID = ? AND trainerID = ?"
        );
        $st->bind_param("issdsii", $m["userID"], $m["nama"], $m["tanggal"], $m["target"], $m["deskripsi"], $menuID, $trainerID);
        $st->execute();
        t_redirect("Informasi menu diperbarui.", $kembali);
    }

    if ($aksi === "hapus_menu") {
        $st = $conn->prepare("DELETE FROM rekomendasi_menu WHERE recommendationID = ? AND trainerID = ?");
        $st->bind_param("ii", $menuID, $trainerID);
        $st->execute();
        t_redirect($st->affected_rows > 0 ? "Menu berhasil dihapus." : "Menu tidak ditemukan.", "rekomendasi_menu.php");
    }

    if ($aksi === "tambah_detail") {
        if (!menuMilikku($conn, $menuID, $trainerID)) {
            t_redirect("Menu tidak ditemukan.", "rekomendasi_menu.php");
        }
        $foodID = (int)($_POST["foodID"] ?? 0);
        $waktu  = $_POST["waktuMakan"] ?? "";
        $porsiIn = trim($_POST["jumlahPorsi"] ?? "");

        if (!in_array($waktu, $waktuList, true)) {
            t_redirect("Waktu makan tidak valid.", $kembali);
        }
        if (!is_numeric($porsiIn) || (float)$porsiIn <= 0 || (float)$porsiIn > 50) {
            t_redirect("Jumlah porsi harus lebih dari 0 dan maksimal 50.", $kembali);
        }
        $porsi = (float)$porsiIn;

        $st = $conn->prepare("SELECT calories FROM food WHERE foodID = ?");
        $st->bind_param("i", $foodID);
        $st->execute();
        $f = $st->get_result()->fetch_assoc();
        if (!$f) {
            t_redirect("Makanan tidak ditemukan.", $kembali);
        }
        $kalori = round((float)$f["calories"] * $porsi, 1);   // sama seperti history.php

        $st = $conn->prepare(
            "INSERT INTO detail_rekomendasi_menu (recommendationID, foodID, waktuMakan, jumlahPorsi, kalori)
             VALUES (?, ?, ?, ?, ?)"
        );
        $st->bind_param("iisdd", $menuID, $foodID, $waktu, $porsi, $kalori);
        $st->execute();
        t_redirect("Makanan ditambahkan ke menu (" . angka($kalori) . " kkal).", $kembali);
    }

    if ($aksi === "hapus_detail") {
        $detailID = (int)($_POST["detailID"] ?? 0);
        $st = $conn->prepare(
            "DELETE d FROM detail_rekomendasi_menu d
             JOIN rekomendasi_menu r ON r.recommendationID = d.recommendationID
             WHERE d.detailID = ? AND r.trainerID = ?"
        );
        $st->bind_param("ii", $detailID, $trainerID);
        $st->execute();
        t_redirect($st->affected_rows > 0 ? "Makanan dihapus dari menu." : "Data tidak ditemukan.", $kembali);
    }

    t_redirect("Aksi tidak dikenal.", "rekomendasi_menu.php");
}

// ---------- DATA TAMPILAN ----------
$users = $conn->query("SELECT id, username FROM users ORDER BY username ASC")->fetch_all(MYSQLI_ASSOC);

// Form menu dipakai untuk tambah dan edit
function formMenu($aksi, $data, $users, $menuID = 0) {
    $tujuan = (string)($data["userID"] ?? "");
    ?>
    <form method="POST">
        <?= t_csrf_field() ?>
        <input type="hidden" name="aksi" value="<?= aman($aksi) ?>">
        <?php if ($menuID): ?><input type="hidden" name="menuID" value="<?= (int)$menuID ?>"><?php endif; ?>

        <label>Nama Menu</label>
        <input type="text" name="namaMenu" maxlength="100" placeholder="Contoh: Menu Diet 1500 kkal"
               value="<?= aman($data["namaMenu"] ?? "") ?>" required>

        <div class="grid2">
            <div>
                <label>Tanggal Rekomendasi</label>
                <input type="date" name="tanggalRekomendasi"
                       value="<?= aman($data["tanggalRekomendasi"] ?? date("Y-m-d")) ?>" required>
            </div>
            <div>
                <label>Target Kalori (kkal, opsional)</label>
                <input type="number" name="targetKalori" min="0" step="0.1" placeholder="Contoh: 1500"
                       value="<?= aman(isset($data["targetKalori"]) ? angka($data["targetKalori"]) : "") ?>">
            </div>
        </div>

        <label>Ditujukan untuk</label>
        <select name="userID">
            <option value="">Semua user (rekomendasi umum)</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int)$u["id"] ?>" <?= $tujuan === (string)$u["id"] ? "selected" : "" ?>>
                    <?= aman($u["username"]) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Deskripsi (opsional)</label>
        <input type="text" name="deskripsi" maxlength="255" placeholder="Catatan singkat untuk menu ini"
               value="<?= aman($data["deskripsi"] ?? "") ?>">

        <?php if ($aksi === "tambah_menu"): ?>
            <label class="checkline">
                <input type="checkbox" name="kirim_notif" value="1">
                Kirim notifikasi ke user tujuan (atau ke semua user jika menu umum)
            </label>
        <?php endif; ?>

        <button type="submit" class="btn primary"><?= $aksi === "tambah_menu" ? "Buat Menu" : "Simpan Informasi" ?></button>
    </form>
    <?php
}

$menuID = isset($_GET["menu"]) ? (int)$_GET["menu"] : 0;

// ================= HALAMAN DETAIL MENU =================
if ($menuID > 0) {
    $menu = menuMilikku($conn, $menuID, $trainerID);
    if (!$menu) {
        t_redirect("Menu tidak ditemukan.", "rekomendasi_menu.php");
    }

    $st = $conn->prepare(
        "SELECT d.detailID, d.waktuMakan, d.jumlahPorsi, d.kalori, f.name, f.portion_size
         FROM detail_rekomendasi_menu d
         JOIN food f ON f.foodID = d.foodID
         WHERE d.recommendationID = ?
         ORDER BY FIELD(d.waktuMakan, 'Sarapan', 'Makan Siang', 'Makan Malam', 'Camilan'), d.detailID"
    );
    $st->bind_param("i", $menuID);
    $st->execute();
    $items = $st->get_result()->fetch_all(MYSQLI_ASSOC);

    $total = 0;
    $perWaktu = [];
    foreach ($items as $it) {
        $total += (float)$it["kalori"];
        $perWaktu[$it["waktuMakan"]][] = $it;
    }

    $foods = $conn->query("SELECT foodID, name, calories, portion_size FROM food ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

    trainer_head("Rekomendasi Menu", "menu");
    ?>
    <p style="margin-bottom:15px"><a href="rekomendasi_menu.php">&larr; Kembali ke daftar menu</a></p>

    <section class="card">
        <h2><?= aman($menu["namaMenu"]) ?></h2>
        <div class="info">
            Untuk: <?= $menu["username"] !== null ? aman($menu["username"]) : "Semua user" ?>
            | Tanggal: <?= aman($menu["tanggalRekomendasi"]) ?>
        </div>
        <p class="hasil">
            Total kalori menu: <?= aman(number_format($total, 1, ",", ".")) ?> kkal
            <?php if ($menu["targetKalori"] !== null): ?>
                dari target <?= aman(angka($menu["targetKalori"])) ?> kkal
                <?php $selisih = $total - (float)$menu["targetKalori"]; ?>
                <?php if (abs($selisih) < 0.05): ?>
                    <span class="ok">(tepat sesuai target)</span>
                <?php elseif ($selisih > 0): ?>
                    <span class="warn">(lebih <?= aman(angka($selisih)) ?> kkal)</span>
                <?php else: ?>
                    <span class="ok">(kurang <?= aman(angka(-$selisih)) ?> kkal)</span>
                <?php endif; ?>
            <?php endif; ?>
        </p>
    </section>

    <section class="card">
        <h2>Isi Menu</h2>
        <?php if (!$items): ?>
            <p class="empty">Belum ada makanan di menu ini.</p>
        <?php endif; ?>

        <?php foreach ($waktuList as $w): ?>
            <?php if (empty($perWaktu[$w])) continue; ?>
            <div class="sub"><?= aman($w) ?></div>
            <div class="table-wrap">
            <table>
                <thead><tr><th>Makanan</th><th>Porsi</th><th>Kalori</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($perWaktu[$w] as $it): ?>
                    <tr>
                        <td><strong><?= aman($it["name"]) ?></strong></td>
                        <td>
                            <?= aman(angka($it["jumlahPorsi"], 2)) ?> &times; <?= aman(angka($it["portion_size"])) ?> g
                        </td>
                        <td><?= aman(angka($it["kalori"])) ?> kkal</td>
                        <td>
                            <form method="POST" onsubmit="return confirm('Hapus makanan ini dari menu?')">
                                <?= t_csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus_detail">
                                <input type="hidden" name="menuID" value="<?= (int)$menuID ?>">
                                <input type="hidden" name="detailID" value="<?= (int)$it["detailID"] ?>">
                                <button type="submit" class="btn delete btn-sm">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h2>Tambah Makanan ke Menu</h2>
        <?php if (!$foods): ?>
            <p class="empty">Belum ada data makanan. Tambahkan dulu di <a href="kelola_makanan.php">Kelola Makanan</a>.</p>
        <?php else: ?>
        <form method="POST">
            <?= t_csrf_field() ?>
            <input type="hidden" name="aksi" value="tambah_detail">
            <input type="hidden" name="menuID" value="<?= (int)$menuID ?>">

            <label>Makanan</label>
            <select name="foodID" required>
                <?php foreach ($foods as $f): ?>
                    <option value="<?= (int)$f["foodID"] ?>">
                        <?= aman($f["name"]) ?> (<?= aman(angka($f["calories"])) ?> kkal / <?= aman(angka($f["portion_size"])) ?> g)
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="grid2">
                <div>
                    <label>Waktu Makan</label>
                    <select name="waktuMakan">
                        <?php foreach ($waktuList as $w): ?>
                            <option><?= aman($w) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>Jumlah Porsi</label>
                    <input type="number" name="jumlahPorsi" value="1" min="0.25" max="50" step="0.25" required>
                </div>
            </div>
            <button type="submit" class="btn primary">Tambah ke Menu</button>
        </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Edit Informasi Menu</h2>
        <?php formMenu("edit_menu", $menu, $users, $menuID); ?>
    </section>

    <section class="card">
        <h2>Hapus Menu</h2>
        <p class="hint" style="margin:0 0 14px">Menu beserta seluruh isinya akan dihapus permanen.</p>
        <form method="POST" onsubmit="return confirm('Yakin ingin menghapus menu ini beserta isinya?')">
            <?= t_csrf_field() ?>
            <input type="hidden" name="aksi" value="hapus_menu">
            <input type="hidden" name="menuID" value="<?= (int)$menuID ?>">
            <button type="submit" class="btn delete">Hapus Menu</button>
        </form>
    </section>
    <?php
    trainer_foot();
    exit;
}

// ================= HALAMAN DAFTAR MENU =================
$st = $conn->prepare(
    "SELECT r.recommendationID, r.namaMenu, r.tanggalRekomendasi, r.targetKalori,
            r.deskripsi, u.username,
            (SELECT COUNT(*) FROM detail_rekomendasi_menu d
              WHERE d.recommendationID = r.recommendationID) AS jumlah_item,
            (SELECT COALESCE(SUM(d.kalori), 0) FROM detail_rekomendasi_menu d
              WHERE d.recommendationID = r.recommendationID) AS total_kalori
     FROM rekomendasi_menu r
     LEFT JOIN users u ON u.id = r.userID
     WHERE r.trainerID = ?
     ORDER BY r.tanggalRekomendasi DESC, r.recommendationID DESC"
);
$st->bind_param("i", $trainerID);
$st->execute();
$menus = $st->get_result()->fetch_all(MYSQLI_ASSOC);

trainer_head("Rekomendasi Menu", "menu");
?>
<section class="card">
    <h2>Buat Rekomendasi Menu</h2>
    <?php formMenu("tambah_menu", [], $users); ?>
</section>

<section class="card">
    <h2>Daftar Menu Saya</h2>

    <?php if (!$menus): ?>
        <p class="empty">Belum ada rekomendasi menu. Buat menu pertamamu di atas.</p>
    <?php endif; ?>

    <?php foreach ($menus as $m): ?>
        <div class="program">
            <h3><?= aman($m["namaMenu"]) ?></h3>
            <?php if (!empty($m["deskripsi"])): ?>
                <p><?= aman($m["deskripsi"]) ?></p>
            <?php endif; ?>
            <div class="info">
                Untuk: <?= $m["username"] !== null ? aman($m["username"]) : "Semua user" ?>
                | Tanggal: <?= aman($m["tanggalRekomendasi"]) ?>
                | <?= (int)$m["jumlah_item"] ?> makanan
                | Total: <?= aman(angka($m["total_kalori"])) ?> kkal
                <?php if ($m["targetKalori"] !== null): ?>
                    (target <?= aman(angka($m["targetKalori"])) ?> kkal)
                <?php endif; ?>
            </div>
            <div class="actions">
                <a href="rekomendasi_menu.php?menu=<?= (int)$m["recommendationID"] ?>" class="btn edit">Kelola Isi Menu</a>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php trainer_foot();

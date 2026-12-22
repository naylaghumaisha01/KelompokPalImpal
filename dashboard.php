<?php
session_start();

// Pastikan hanya Trainer yang bisa masuk
if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "trainer") {
    header("Location: index.html?msg=" . urlencode("Silakan login sebagai Trainer."));
    exit;
}

// Logout
if (isset($_GET["logout"])) {
    session_unset();
    session_destroy();
    header("Location: index.html");
    exit;
}

// Koneksi database
require_once "db.php";

// Ambil data Trainer
$id = $_SESSION["id"];

$stmt = $conn->prepare(
    "SELECT trainer_name, email, specialization, experience, certificate
     FROM trainers
     WHERE id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $id);
$stmt->execute();

$trainer = $stmt->get_result()->fetch_assoc();

if (!$trainer) {
    die("Data Trainer tidak ditemukan.");
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Trainer | CaloriMate</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background-color: #F4EED5;
            background-image:
                radial-gradient(
                    ellipse 9px 17px at 28px 28px,
                    transparent 62%,
                    rgba(117, 132, 94, 0.20) 66%,
                    transparent 73%
                ),
                radial-gradient(
                    ellipse 8px 15px at 78px 75px,
                    transparent 62%,
                    rgba(117, 132, 94, 0.16) 66%,
                    transparent 73%
                ),
                radial-gradient(
                    ellipse 13px 8px at 105px 25px,
                    transparent 62%,
                    rgba(117, 132, 94, 0.12) 66%,
                    transparent 73%
                );
            background-size: 120px 105px;
            background-attachment: fixed;
            color: #344B3B;
        }

        .container {
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: 240px;
            background: #2F6B4A;
            color: white;
            padding: 30px 20px;
            flex-shrink: 0;
        }

        .logo {
            font-size: 25px;
            font-weight: bold;
            margin-bottom: 45px;
        }

        .menu-title {
            font-size: 12px;
            margin: 20px 10px;
            opacity: 0.7;
        }

        .menu a {
            display: block;
            color: white;
            text-decoration: none;
            padding: 13px 15px;
            border-radius: 8px;
            margin-bottom: 8px;
        }

        .menu a.active,
        .menu a:hover {
            background: #477F5D;
        }

        .main {
            flex: 1;
            padding: 35px;
            min-width: 0;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .topbar h2 {
            font-size: 25px;
        }

        .logout {
            background: #2F6B4A;
            color: white;
            text-decoration: none;
            padding: 11px 20px;
            border-radius: 8px;
        }

        /* Beranda */
        .welcome {
            background: #E9EFD9;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 25px;
        }

        .welcome h1 {
            color: #2F6B4A;
            margin-bottom: 12px;
        }

        .welcome p {
            line-height: 1.6;
        }

        .home-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            max-width: 750px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .home-card h3 {
            color: #2F6B4A;
            margin-bottom: 12px;
        }

        .home-card p {
            line-height: 1.6;
            margin-bottom: 15px;
        }

        .program-button {
            display: inline-block;
            padding: 11px 18px;
            background: #2F6B4A;
            color: white;
            text-decoration: none;
            border-radius: 8px;
        }

        .program-button:hover {
            background: #245638;
        }

        /* Profil */
        .section-title {
            margin-bottom: 20px;
        }

        .profile-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            max-width: 750px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .profile-row {
            padding: 16px 0;
            border-bottom: 1px solid #eee;
        }

        .profile-row:last-child {
            border-bottom: none;
        }

        .profile-row small {
            display: block;
            color: #888;
            margin-bottom: 8px;
        }

        .certificate {
            color: #2F6B4A;
        }

        @media(max-width: 700px) {
            .container {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
            }

            .main {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="logo">CaloriMate</div>

        <div class="menu-title">MENU TRAINER</div>

        <div class="menu">

            <a href="#beranda"
               class="menu-link active"
               onclick="tampilkanHalaman(event, 'beranda')">
                Beranda
            </a>

            <a href="#profil"
               class="menu-link"
               onclick="tampilkanHalaman(event, 'profil')">
                Profil Saya
            </a>

            <a href="program_latihan.php">
                Program Latihan
            </a>

            <a href="kelola_makanan.php">Kelola Makanan</a>
            <a href="kelola_rumus.php">Rumus Kalori</a>
            <a href="rekomendasi_menu.php">Rekomendasi Menu</a>
            <a href="kirim_notifikasi.php">Kirim Notifikasi</a>
            <a href="peserta_program.php">Peserta Program</a>
            <a href="statistik_trainer.php">Statistik</a>
            <a href="akun_trainer.php">Pengaturan Akun</a>

        </div>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="main">

        <div class="topbar">

            <h2>Dashboard Trainer</h2>

            <a href="dashboard.php?logout=1" class="logout">
                Logout
            </a>

        </div>

        <!-- HALAMAN BERANDA -->
        <section id="beranda" class="page-section">

            <div class="welcome">

                <h1>
                    Halo, <?= e($trainer["trainer_name"]) ?>!
                </h1>

                <p>
                    Selamat datang di Dashboard Trainer CaloriMate.
                    Tetap semangat membantu pengguna mencapai
                    pola hidup sehat melalui program latihan.
                </p>

            </div>

            <div class="home-card">

                <h3>Selamat Datang di Dashboard Trainer</h3>

                <p>
                    Melalui dashboard ini, kamu dapat mengelola
                    informasi profil dan program latihan yang
                    tersedia di CaloriMate.
                </p>

                <a href="program_latihan.php" class="program-button">
                    Kelola Program Latihan
                </a>

            </div>

        </section>

        <!-- HALAMAN PROFIL -->
        <section id="profil" class="page-section" style="display: none;">

            <h2 class="section-title">Profil Trainer</h2>
            <a href="edit_profil_trainer.php"
                class="program-button"
                style="margin-bottom: 20px;">
                Edit Profil
            </a>

            <section class="profile-card">

                <div class="profile-row">
                    <small>Nama Trainer</small>
                    <strong><?= e($trainer["trainer_name"]) ?></strong>
                </div>

                <div class="profile-row">
                    <small>Email</small>
                    <strong><?= e($trainer["email"]) ?></strong>
                </div>

                <div class="profile-row">
                    <small>Spesialisasi</small>
                    <strong><?= e($trainer["specialization"]) ?></strong>
                </div>

                <div class="profile-row">
                    <small>Pengalaman</small>
                    <strong><?= e($trainer["experience"]) ?> tahun</strong>
                </div>

                <div class="profile-row">

                    <small>Sertifikat</small>

                    <?php if (!empty($trainer["certificate"])): ?>

                        <a
                            class="certificate"
                            href="uploads/<?= rawurlencode(basename($trainer["certificate"])) ?>"
                            target="_blank"
                        >
                            Lihat Sertifikat
                        </a>

                    <?php else: ?>

                        <strong>Belum ada sertifikat</strong>

                    <?php endif; ?>

                </div>

            </section>

        </section>

    </main>

</div>

<script>
function tampilkanHalaman(event, halaman) {

    // Mencegah halaman berpindah ke anchor
    event.preventDefault();

    // Sembunyikan semua halaman
    document.querySelectorAll(".page-section").forEach(function(section) {
        section.style.display = "none";
    });

    // Tampilkan halaman yang dipilih
    document.getElementById(halaman).style.display = "block";

    // Hapus status aktif dari semua menu
    document.querySelectorAll(".menu-link").forEach(function(menu) {
        menu.classList.remove("active");
    });

    // Aktifkan menu yang diklik
    event.currentTarget.classList.add("active");
}
</script>

</body>
</html>
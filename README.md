# Calorimate — Kelompok PalImpal

**Implementasi dan Pengujian Perangkat Lunak — Tugas Besar**  
Kelas: **IF-48-03**

Aplikasi web berbasis PHP dan MySQL untuk memantau konsumsi kalori, rekomendasi menu makanan, dan program latihan dengan dua peran utama (**User** dan **Trainer**).

## Anggota Kelompok
1. **Nayla Ghumaisha** — `104012400012` 
2. **Dillah Emeylia Putri** — `103012430061`
3. **Muhammad Abid Muthi** — `103012400010`
4. **Fadhlurrahman Azra** — `103012400127`

## Fitur Utama

### Umum
- Halaman utama, pencarian, dan artikel (`index.html`, `search.html`, `article.html`)
- Informasi aplikasi (`info.php`)
- Login, logout, dan profil (`login.php`, `logout.php`, `profile.php`)

### User
- Registrasi dan edit profil user (`register_user.php`, `edit_profil_user.php`)
- Dashboard dan riwayat konsumsi (`dashboard.php`, `history.php`, `simpan_konsumsi.php`)
- Rekomendasi menu makanan dan program latihan (`rekomendasi_menu.php`, `program_latihan.php`)
- Mengikuti program latihan buatan Trainer (`program_saya.php`, tabel `program_diikuti`); latihan dicatat di `history.php`
- Pengaturan dan unduh data (`settings.php`, `download_data.php`)
- Template tampilan user (`user_layout.php`)

### Trainer
- Registrasi, akun, dan edit profil trainer (`register_trainer.php`, `akun_trainer.php`, `edit_profil_trainer.php`, `edit_profil_trainer_baru.php`)
- Kelola data makanan dan rumus (`kelola_makanan.php`, `kelola_rumus.php`)
- Pantau user, peserta program, statistik, dan kirim notifikasi (`pantau_user.php`, `peserta_program.php`, `statistik_trainer.php`, `kirim_notifikasi.php`)
- Template tampilan trainer (`trainer_layout.php`)

## Struktur File
- `database.sql` — skema dan data awal database MySQL
- `db.php` — konfigurasi koneksi database (`calorimate`)
- `index.html`, `search.html`, `article.html`, `info.php` — halaman utama & informasi
- `login.php`, `logout.php`, `profile.php`, `settings.php` — autentikasi & pengaturan
- `register_user.php`, `edit_profil_user.php`, `user_layout.php` — akun & layout user
- `dashboard.php`, `dashboard_backup.php`, `history.php`, `simpan_konsumsi.php`, `download_data.php` — aktivitas & konsumsi user
- `rekomendasi_menu.php`, `program_latihan.php` — menu & program latihan
- `register_trainer.php`, `akun_trainer.php`, `edit_profil_trainer.php`, `edit_profil_trainer_baru.php`, `trainer_layout.php` — akun & layout trainer
- `rumus_helper.php` — evaluator rumus kalori (dipakai `kelola_rumus.php` dan `pantau_user.php`)
- `kelola_makanan.php`, `kelola_rumus.php`, `pantau_user.php`, `peserta_program.php`, `statistik_trainer.php`, `kirim_notifikasi.php` — fitur manajemen trainer
- `images/` — foto makanan `food-<id>.jpg` (dipakai `search.html`, folder diatur lewat `IMG_DIR`) dan aset gambar (`BACA-SAYA.txt`, `exercise-1.jpg`, `exercise-2.jpg`, `exercise-3.jpg`, `meal-1.jpg`, `meal-2.jpg`, `meal-3.jpg`)
- `uploads/` — berkas unggahan sertifikat trainer (`cert_6b0e8a2f1d12c6.84455187.jpg`, `cert_6b0e8ac9a31972.75694619.jpeg`)

## Cara Menjalankan (XAMPP)
1. Clone atau download repository ini ke dalam folder `htdocs` XAMPP (misalnya `C:\xampp\htdocs\calorimate`).
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka phpMyAdmin (`http://localhost/phpmyadmin`), buat database baru bernama **`calorimate`**.
4. **Import** file `database.sql` ke database `calorimate`.
5. Pastikan konfigurasi di `db.php` sudah sesuai (default XAMPP: user `root`, password kosong).
6. Buka project di browser melalui `http://localhost/calorimate`.

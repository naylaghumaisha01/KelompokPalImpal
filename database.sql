-- =====================================================================
-- CaloriMate - database.sql (Tugas Week 6, kelompok PalImpal)
-- 11 tabel hasil pemetaan class diagram -> MySQL/MariaDB (XAMPP)
--
-- Cara pakai: phpMyAdmin -> tab Import -> pilih file ini.
-- Aman dijalankan ulang (CREATE TABLE IF NOT EXISTS), data lama tidak dihapus.
--
-- Pemetaan class -> tabel
--   Akun (User)               -> users
--   Akun (Trainer)            -> trainers
--   Food                      -> food
--   CatatanKonsumsi           -> riwayat_konsumsi
--   ProgramLatihan            -> program_latihan
--   Riwayat_Latihan           -> riwayat_latihan
--   User mengikuti Program    -> program_diikuti  (relasi User *--* ProgramLatihan)
--   RumusKalori               -> rumus_kalori
--   RekomendasiMenu           -> rekomendasi_menu
--   Detail_Rekomendasi_Menu   -> detail_rekomendasi_menu
--   Notifikasi                -> notification
--
-- Catatan: tabel `trainer` (tanpa s) yang dulu dipakai program_latihan.php
-- sudah tidak diperlukan; trainers.id langsung menjadi trainerID.
-- Kalau di phpMyAdmin masih ada tabel `trainer` / `program_latihan` versi lama
-- (struktur berbeda), hapus dulu dengan 2 baris di bawah ini (buang tanda --):
--   DROP TABLE IF EXISTS program_latihan;
--   DROP TABLE IF EXISTS trainer;
-- =====================================================================

CREATE DATABASE IF NOT EXISTS calorimate CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE calorimate;

-- ---------------------------------------------------------------------
-- 1. Akun: User
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,              -- hasil password_hash()
  gender ENUM('Male','Female') NOT NULL,
  age TINYINT UNSIGNED NOT NULL,
  height DECIMAL(5,1) NOT NULL,                -- cm
  weight DECIMAL(5,1) NOT NULL,                -- kg
  notif_enabled TINYINT(1) NOT NULL DEFAULT 1, -- pengaturan Notification (Settings)
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Untuk database lama: tambahkan kolom notif_enabled bila belum ada
-- (kompatibel MySQL dan MariaDB)
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'notif_enabled');
SET @sql := IF(@ada = 0,
  'ALTER TABLE users ADD COLUMN notif_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER weight',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
-- 2. Akun: Trainer
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS trainers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  trainer_name VARCHAR(100) NOT NULL UNIQUE,
  email VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,              -- hasil password_hash()
  specialization VARCHAR(100) NOT NULL,
  experience TINYINT UNSIGNED NOT NULL,        -- tahun
  certificate VARCHAR(255) NULL,               -- nama file di folder uploads/
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. Food (diinput Trainer, dicari User)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS food (
  foodID INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  calories DECIMAL(7,1) NOT NULL,              -- kkal per portion_size
  portion_size DECIMAL(7,1) NOT NULL,          -- gram atau ml
  food_group VARCHAR(50) NULL,
  trainerID INT NULL,                          -- trainer yang menginput
  CONSTRAINT fk_food_trainer FOREIGN KEY (trainerID)
    REFERENCES trainers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_food_calories CHECK (calories >= 0),
  CONSTRAINT chk_food_portion CHECK (portion_size > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. Riwayat_Konsumsi (CatatanKonsumsi: User 1 --- 0..* Food)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS riwayat_konsumsi (
  consumptionID INT AUTO_INCREMENT PRIMARY KEY,
  userID INT NOT NULL,
  foodID INT NOT NULL,
  consumedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  mealTime ENUM('Sarapan','Makan Siang','Makan Malam','Camilan') NOT NULL,
  quantity DECIMAL(6,2) NOT NULL,              -- jumlah porsi
  caloriesTotal DECIMAL(9,1) NOT NULL,         -- calories * quantity
  CONSTRAINT fk_konsumsi_user FOREIGN KEY (userID)
    REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_konsumsi_food FOREIGN KEY (foodID)
    REFERENCES food(foodID) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_konsumsi_qty CHECK (quantity > 0),
  INDEX idx_konsumsi_user_tanggal (userID, consumedAt)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. Program_Latihan (dibuat Trainer)
--    Nama kolom disamakan dengan program_latihan.php
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS program_latihan (
  programID INT AUTO_INCREMENT PRIMARY KEY,
  trainerID INT NOT NULL,
  nama_program VARCHAR(100) NOT NULL,
  deskripsi TEXT NULL,
  durasi_menit INT NULL,
  target_kalori DECIMAL(8,1) NULL,
  tanggal_dibuat TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_program_trainer FOREIGN KEY (trainerID)
    REFERENCES trainers(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_program_durasi CHECK (durasi_menit IS NULL OR durasi_menit > 0),
  CONSTRAINT chk_program_target CHECK (target_kalori IS NULL OR target_kalori >= 0),
  INDEX idx_program_trainer (trainerID)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. Riwayat_Latihan (User mengikuti Program_Latihan)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS riwayat_latihan (
  exerciseHistoryID INT AUTO_INCREMENT PRIMARY KEY,
  userID INT NOT NULL,
  programID INT NOT NULL,
  tanggalLatihan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  durasiMenit INT NOT NULL,
  kaloriTerbakar DECIMAL(8,1) NOT NULL DEFAULT 0,
  catatan VARCHAR(255) NULL,
  CONSTRAINT fk_rlatihan_user FOREIGN KEY (userID)
    REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rlatihan_program FOREIGN KEY (programID)
    REFERENCES program_latihan(programID) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_rlatihan_durasi CHECK (durasiMenit > 0),
  INDEX idx_rlatihan_user (userID, tanggalLatihan)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6b. Program_Diikuti: program latihan Trainer yang dipilih User
--     (relasi banyak-ke-banyak User <-> Program_Latihan)
--     Dipakai halaman Program Latihan (user) dan Peserta Program (trainer).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS program_diikuti (
  userID INT NOT NULL,
  programID INT NOT NULL,
  tanggalIkut TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (userID, programID),
  CONSTRAINT fk_ikut_user FOREIGN KEY (userID)
    REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ikut_program FOREIGN KEY (programID)
    REFERENCES program_latihan(programID) ON DELETE CASCADE ON UPDATE CASCADE,
  INDEX idx_ikut_program (programID)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. Rumus_Kalori (dibuat Trainer)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rumus_kalori (
  formulaID INT AUTO_INCREMENT PRIMARY KEY,
  trainerID INT NOT NULL,
  namaRumus VARCHAR(100) NOT NULL,
  formulaExpression VARCHAR(255) NOT NULL,
  deskripsi VARCHAR(255) NULL,
  tanggalDibuat DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rumus_trainer FOREIGN KEY (trainerID)
    REFERENCES trainers(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. Rekomendasi_Menu (dibuat Trainer, diterima User)
--    userID NULL = rekomendasi umum untuk semua user
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rekomendasi_menu (
  recommendationID INT AUTO_INCREMENT PRIMARY KEY,
  trainerID INT NOT NULL,
  userID INT NULL,
  namaMenu VARCHAR(100) NOT NULL,
  tanggalRekomendasi DATE NOT NULL,
  targetKalori DECIMAL(8,1) NULL,
  deskripsi VARCHAR(255) NULL,
  CONSTRAINT fk_rekomendasi_trainer FOREIGN KEY (trainerID)
    REFERENCES trainers(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rekomendasi_user FOREIGN KEY (userID)
    REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. Detail_Rekomendasi_Menu (komposisi: dihapus bersama induknya)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS detail_rekomendasi_menu (
  detailID INT AUTO_INCREMENT PRIMARY KEY,
  recommendationID INT NOT NULL,
  foodID INT NOT NULL,
  waktuMakan ENUM('Sarapan','Makan Siang','Makan Malam','Camilan') NOT NULL,
  jumlahPorsi DECIMAL(6,2) NOT NULL,
  kalori DECIMAL(8,1) NOT NULL,
  CONSTRAINT fk_detail_rekomendasi FOREIGN KEY (recommendationID)
    REFERENCES rekomendasi_menu(recommendationID) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_detail_food FOREIGN KEY (foodID)
    REFERENCES food(foodID) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_detail_porsi CHECK (jumlahPorsi > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. Notification (pengingat untuk User)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notification (
  notificationID INT AUTO_INCREMENT PRIMARY KEY,
  userID INT NOT NULL,
  message VARCHAR(255) NOT NULL,
  timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  isRead TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_notif_user FOREIGN KEY (userID)
    REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  INDEX idx_notif_user (userID, isRead)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Data awal makanan (sama dengan daftar di search.html; kalori per 100 gram)
-- Nama harus sama persis dengan search.html agar tombol Simpan terhubung ke riwayat konsumsi.
INSERT IGNORE INTO food (name, calories, portion_size, food_group) VALUES
  ('Ayam Goreng', 260, 100, 'Lauk'),
  ('Ayam Goreng Tepung', 290, 100, 'Lauk'),
  ('Ayam Goreng Kecap', 245, 100, 'Lauk'),
  ('Ayam Bakar', 215, 100, 'Lauk'),
  ('Dada Ayam Rebus', 165, 100, 'Lauk'),
  ('Sate Ayam', 225, 100, 'Lauk'),
  ('Soto Ayam', 75, 100, 'Sup'),
  ('Nasi Putih', 130, 100, 'Karbohidrat'),
  ('Nasi Goreng', 185, 100, 'Karbohidrat'),
  ('Mie Goreng', 190, 100, 'Karbohidrat'),
  ('Bakso', 202, 100, 'Lauk'),
  ('Telur Rebus', 155, 100, 'Lauk'),
  ('Telur Dadar', 190, 100, 'Lauk'),
  ('Tempe Goreng', 335, 100, 'Lauk'),
  ('Tahu Goreng', 271, 100, 'Lauk'),
  ('Gado-gado', 137, 100, 'Sayur'),
  ('Salmon Panggang', 206, 100, 'Lauk'),
  ('Pisang', 89, 100, 'Buah'),
  ('Apel', 52, 100, 'Buah'),
  ('Alpukat', 160, 100, 'Buah');

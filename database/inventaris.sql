-- ============================================================
-- D-STOKIN - DATABASE FINAL TERPADU
-- Nama database : inventaris
-- Kegunaan      : instalasi baru/bersih D-Stokin
--
-- PERINGATAN:
-- File ini menghapus tabel D-Stokin yang sudah ada sebelum
-- membuat ulang struktur final. Backup database lama terlebih
-- dahulu apabila sudah memiliki data penting.
--
-- Login awal:
-- Username : admin
-- Password : password
-- Segera ubah password setelah berhasil masuk.
-- ============================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `inventaris`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `inventaris`;

DROP TABLE IF EXISTS `barang_keluar`;
DROP TABLE IF EXISTS `barang_masuk`;
DROP TABLE IF EXISTS `barang`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `stores`;

CREATE TABLE `stores` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama_toko` VARCHAR(160) NOT NULL,
  `owner_name` VARCHAR(160) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_store_name` (`nama_toko`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('superadmin','owner','staff') NOT NULL DEFAULT 'staff',
  `store_id` INT DEFAULT NULL,
  `full_name` VARCHAR(160) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_store` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `barang` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `store_id` INT NOT NULL,
  `sku` VARCHAR(100) NOT NULL,
  `nama_barang` VARCHAR(200) NOT NULL,
  `kategori` VARCHAR(120) NOT NULL DEFAULT 'Lainnya',
  `stok` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_barang_store_sku` (`store_id`,`sku`),
  KEY `idx_barang_store` (`store_id`),
  KEY `idx_barang_store_nama` (`store_id`,`nama_barang`),
  KEY `idx_barang_store_kategori` (`store_id`,`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `barang_masuk` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `store_id` INT NOT NULL,
  `id_barang` INT NOT NULL,
  `tanggal` DATE NOT NULL,
  `jumlah` INT NOT NULL,
  `import_hash` VARCHAR(64) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_barang_masuk_import_hash` (`import_hash`),
  KEY `idx_barang_masuk_store_tanggal` (`store_id`,`tanggal`),
  KEY `idx_barang_masuk_barang_tanggal` (`id_barang`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `barang_keluar` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `store_id` INT NOT NULL,
  `id_barang` INT NOT NULL,
  `tanggal` DATE NOT NULL,
  `jumlah` INT NOT NULL,
  `import_hash` VARCHAR(64) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_barang_keluar_import_hash` (`import_hash`),
  KEY `idx_barang_keluar_store_tanggal` (`store_id`,`tanggal`),
  KEY `idx_barang_keluar_barang_tanggal` (`id_barang`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Toko bawaan untuk akun Platform Admin dan data demonstrasi.
INSERT INTO `stores` (`id`, `nama_toko`, `owner_name`, `is_active`) VALUES
(1, 'Toko Demo D-Stokin', 'Administrator', 1);

-- Akun awal. Password: password
INSERT INTO `users` (`id`, `username`, `password`, `role`, `store_id`, `full_name`) VALUES
(1, 'admin', '$2y$12$tua8g3R/BH2OeCXlUrianeRvL4WVGa6LtNLwlTj2nIzWw7eJmQx7u', 'superadmin', NULL, 'Administrator D-Stokin');

-- Master barang demonstrasi. Pengguna dapat menghapus atau mengubahnya.
INSERT INTO `barang` (`id`, `store_id`, `sku`, `nama_barang`, `kategori`, `stok`) VALUES
(1, 1, 'ATK-001', 'Pensil 2B', 'Alat Tulis', 150),
(2, 1, 'ATK-002', 'Pulpen Hitam', 'Alat Tulis', 200),
(3, 1, 'BKU-001', 'Buku Tulis A4', 'Kertas & Buku', 80),
(4, 1, 'ATK-003', 'Penghapus', 'Alat Tulis', 120),
(5, 1, 'ATK-004', 'Penggaris 30cm', 'Alat Tulis', 60),
(6, 1, 'AKK-001', 'Staples', 'Aksesoris Kantor', 45),
(7, 1, 'AKK-002', 'Isi Staples', 'Aksesoris Kantor', 300),
(8, 1, 'KRT-001', 'Kertas HVS A4 (rim)', 'Kertas & Buku', 50),
(9, 1, 'ATK-005', 'Spidol Marker', 'Alat Tulis', 75),
(10, 1, 'ATK-006', 'Tip-Ex', 'Alat Tulis', 90);

-- Riwayat barang masuk demonstrasi.
INSERT INTO `barang_masuk` (`store_id`, `id_barang`, `tanggal`, `jumlah`, `import_hash`) VALUES
(1, 1, DATE_SUB(CURDATE(), INTERVAL 14 DAY), 80, NULL),
(1, 2, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 50, NULL),
(1, 6, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 20, NULL),
(1, 7, DATE_SUB(CURDATE(), INTERVAL 8 DAY), 150, NULL),
(1, 8, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 25, NULL),
(1, 3, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 30, NULL),
(1, 9, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 40, NULL),
(1, 10, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 50, NULL),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 60, NULL),
(1, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 70, NULL),
(1, 4, CURDATE(), 30, NULL);

-- Riwayat barang keluar demonstrasi untuk pengujian prediksi.
INSERT INTO `barang_keluar` (`store_id`, `id_barang`, `tanggal`, `jumlah`, `import_hash`) VALUES
(1, 1, DATE_SUB(CURDATE(), INTERVAL 15 DAY), 15, NULL),
(1, 2, DATE_SUB(CURDATE(), INTERVAL 14 DAY), 22, NULL),
(1, 3, DATE_SUB(CURDATE(), INTERVAL 13 DAY), 7, NULL),
(1, 4, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 10, NULL),
(1, 5, DATE_SUB(CURDATE(), INTERVAL 11 DAY), 4, NULL),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 18, NULL),
(1, 2, DATE_SUB(CURDATE(), INTERVAL 9 DAY), 25, NULL),
(1, 6, DATE_SUB(CURDATE(), INTERVAL 8 DAY), 6, NULL),
(1, 7, DATE_SUB(CURDATE(), INTERVAL 7 DAY), 30, NULL),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 20, NULL),
(1, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 28, NULL),
(1, 3, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 9, NULL),
(1, 8, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 5, NULL),
(1, 9, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 10, NULL),
(1, 10, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 15, NULL),
(1, 1, CURDATE(), 12, NULL),
(1, 2, CURDATE(), 16, NULL);

SET FOREIGN_KEY_CHECKS = 1;

-- ===========================================================
-- Database : tlpro  (Pusat Data Telkom Property) - sesuai ERD
-- Untuk pemasangan BARU: buat database `tlpro` di phpMyAdmin,
-- lalu Import file ini.
-- Database yang sudah berjalan: pakai migrasi_perbaikan.sql.
-- Relasi (ERD):
--   user 1 - n data         (pemilik dokumen)
--   kategori 1 - n data     (kategori dokumen)
--   user 1 - n riwayat      (pelaku aktivitas)
--   data 1 - n riwayat      (dokumen yang terkait aktivitas)
--   data 1 - n versi_dokumen (riwayat versi, tabel tambahan)
-- ===========================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";
/*!40101 SET NAMES utf8mb4 */;

CREATE TABLE `user` (
  `id_user` int(10) NOT NULL AUTO_INCREMENT,
  `username` char(255) NOT NULL,
  `Password` varchar(255) NOT NULL,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uniq_username` (`username`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `kategori` (
  `id_kategori` int(5) NOT NULL AUTO_INCREMENT,
  `nama_kategori` char(255) NOT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `uniq_nama_kategori` (`nama_kategori`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `data` (
  `id_data` int(5) NOT NULL AUTO_INCREMENT,
  `id_user` int(10) DEFAULT NULL,
  `id_kategori` int(5) DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `file` varchar(255) NOT NULL,
  `nama_file` char(255) NOT NULL,
  `jenis_file` varchar(20) NOT NULL,
  `deskripsi` char(255) NOT NULL,
  PRIMARY KEY (`id_data`),
  KEY `idx_data_user` (`id_user`),
  KEY `idx_data_kategori` (`id_kategori`),
  CONSTRAINT `fk_data_user` FOREIGN KEY (`id_user`) REFERENCES `user` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_data_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `riwayat` (
  `id_riwayat` int(5) NOT NULL AUTO_INCREMENT,
  `id_user` int(10) DEFAULT NULL,
  `id_data` int(5) DEFAULT NULL,
  `aksi` char(255) NOT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_riwayat`),
  KEY `idx_riwayat_user` (`id_user`),
  KEY `idx_riwayat_data` (`id_data`),
  CONSTRAINT `fk_riwayat_user` FOREIGN KEY (`id_user`) REFERENCES `user` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_riwayat_data` FOREIGN KEY (`id_data`) REFERENCES `data` (`id_data`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Riwayat versi dokumen (v1.0, v1.1, ...). `file`/`nama_file` = file & nama pada versi itu.
CREATE TABLE `versi_dokumen` (
  `id_versi` int(10) NOT NULL AUTO_INCREMENT,
  `id_data` int(5) NOT NULL,
  `versi` varchar(10) NOT NULL,
  `username` varchar(255) NOT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  `perubahan` text NOT NULL,
  `file` varchar(255) DEFAULT NULL,
  `nama_file` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_versi`),
  KEY `idx_id_data` (`id_data`),
  CONSTRAINT `fk_versi_data` FOREIGN KEY (`id_data`) REFERENCES `data` (`id_data`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Kategori awal (bisa diubah/ditambah)
INSERT INTO `kategori` (`nama_kategori`) VALUES
  ('Dokumen Gedung'), ('Denah dan CAD'), ('Laporan Aset'), ('Lainnya');

-- Akun admin awal: username admin, password admin123 (SEGERA ganti lewat menu Ubah Password)
INSERT INTO `user` (`username`, `Password`) VALUES
('admin', '$2y$10$e13pk9Brs80m9z40Xo411uInBTqtt3S0nPTqTq2p6vx09cjubc29i');

COMMIT;

-- ===========================================================
-- LUPA PASSWORD ADMIN? Jalankan di phpMyAdmin (tab SQL):
--   UPDATE `user`
--   SET `Password` = '$2y$10$e13pk9Brs80m9z40Xo411uInBTqtt3S0nPTqTq2p6vx09cjubc29i'
--   WHERE `username` = 'admin';
-- Hash password lain:  php -r "echo password_hash('PASSWORD_BARU', PASSWORD_DEFAULT);"
-- ===========================================================

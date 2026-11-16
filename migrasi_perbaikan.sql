-- ===========================================================
-- MIGRASI PERBAIKAN DATABASE `tlpro` agar sesuai ERD
-- Jalankan di phpMyAdmin: pilih database `tlpro` > tab SQL > tempel > Kirim.
-- Aman dijalankan lebih dari sekali dan TIDAK menghapus dokumen/riwayat.
-- (Disarankan Export database dulu sebagai cadangan.)
-- ===========================================================

-- 1. Tabel `user`: hapus akun ganda (username sama), simpan yang id-nya paling kecil,
--    lalu cegah username ganda di masa depan.
DELETE u1 FROM `user` u1
JOIN `user` u2 ON u1.username = u2.username AND u1.id_user > u2.id_user;

ALTER TABLE `user` ADD UNIQUE KEY IF NOT EXISTS `uniq_username` (`username`(191));

-- 2. Tabel `kategori`: nama unik + isi awal (bisa diubah/ditambah sendiri)
ALTER TABLE `kategori` ADD UNIQUE KEY IF NOT EXISTS `uniq_nama_kategori` (`nama_kategori`(191));
INSERT IGNORE INTO `kategori` (`nama_kategori`) VALUES
  ('Dokumen Gedung'), ('Denah dan CAD'), ('Laporan Aset'), ('Lainnya');

-- 3. Tabel `data`: tambah id_user (pemilik) dan id_kategori sesuai ERD
ALTER TABLE `data`
  ADD COLUMN IF NOT EXISTS `id_user` int(10) NULL AFTER `id_data`,
  ADD COLUMN IF NOT EXISTS `id_kategori` int(5) NULL AFTER `id_user`;

-- Dokumen lama belum punya pemilik: diisi akun pertama (admin)
UPDATE `data` SET `id_user` = (SELECT MIN(`id_user`) FROM `user`) WHERE `id_user` IS NULL;

-- jenis_file cukup teks pendek (sebelumnya BLOB)
ALTER TABLE `data` MODIFY `jenis_file` varchar(20) NOT NULL;

-- 4. Tabel `riwayat`: tambah id_user dan id_data sesuai ERD
--    waktu log tidak boleh berubah sendiri, jadi ON UPDATE dihapus.
ALTER TABLE `riwayat`
  ADD COLUMN IF NOT EXISTS `id_user` int(10) NULL AFTER `id_riwayat`,
  ADD COLUMN IF NOT EXISTS `id_data` int(5) NULL AFTER `id_user`,
  MODIFY `waktu` timestamp NOT NULL DEFAULT current_timestamp();

-- Riwayat lama menulis nama pengguna sebagai awalan "[admin] ..." -> isi id_user dari situ
UPDATE `riwayat` r
JOIN `user` u ON r.`aksi` LIKE CONCAT('[', u.`username`, '] %')
SET r.`id_user` = u.`id_user`
WHERE r.`id_user` IS NULL;

-- 5. Tabel `versi_dokumen`: bersihkan data yatim sebelum dipasang relasi
DELETE FROM `versi_dokumen` WHERE `id_data` NOT IN (SELECT `id_data` FROM `data`);

-- 6. Indeks + relasi (foreign key) sesuai ERD
ALTER TABLE `data`
  ADD INDEX IF NOT EXISTS `idx_data_user` (`id_user`),
  ADD INDEX IF NOT EXISTS `idx_data_kategori` (`id_kategori`);
ALTER TABLE `riwayat`
  ADD INDEX IF NOT EXISTS `idx_riwayat_user` (`id_user`),
  ADD INDEX IF NOT EXISTS `idx_riwayat_data` (`id_data`);

ALTER TABLE `data`
  ADD CONSTRAINT `fk_data_user`     FOREIGN KEY IF NOT EXISTS (`id_user`)     REFERENCES `user` (`id_user`)           ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_data_kategori` FOREIGN KEY IF NOT EXISTS (`id_kategori`) REFERENCES `kategori` (`id_kategori`)   ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `riwayat`
  ADD CONSTRAINT `fk_riwayat_user`  FOREIGN KEY IF NOT EXISTS (`id_user`) REFERENCES `user` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_riwayat_data`  FOREIGN KEY IF NOT EXISTS (`id_data`) REFERENCES `data` (`id_data`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `versi_dokumen`
  ADD CONSTRAINT `fk_versi_data`    FOREIGN KEY IF NOT EXISTS (`id_data`) REFERENCES `data` (`id_data`) ON DELETE CASCADE;

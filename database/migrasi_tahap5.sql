-- =========================================================================
-- Migrasi Tahap 5 - Verifikasi Pelatihan
-- Aplikasi: Student Achievement and Portfolio System (FST)
--
-- Menambahkan kolom status verifikasi pada tabel `pelatihan` agar admin dapat
-- menyetujui atau menolak data pelatihan/seminar mahasiswa.
--
-- Jalankan file ini SATU KALI pada database `student_portfolio` yang sudah ada.
-- Aman dijalankan ulang karena setiap kolom diperiksa lebih dahulu.
--
-- Cara menjalankan:
--   C:\xampp\mysql\bin\mysql.exe -u root student_portfolio < migrasi_tahap5.sql
-- atau impor melalui phpMyAdmin.
-- =========================================================================

USE `student_portfolio`;

-- -------------------------------------------------------------------------
-- 1. Catat apakah kolom status sudah ada (untuk menjaga data lama).
-- -------------------------------------------------------------------------
SET @punya_status := (
  SELECT COUNT(*)
  FROM `information_schema`.`COLUMNS`
  WHERE `TABLE_SCHEMA` = DATABASE()
    AND `TABLE_NAME`   = 'pelatihan'
    AND `COLUMN_NAME`  = 'status'
);

-- -------------------------------------------------------------------------
-- 2. Tambahkan kolom verifikasi bila belum ada.
-- -------------------------------------------------------------------------
SET @sql := IF(
  @punya_status = 0,
  'ALTER TABLE `pelatihan` ADD COLUMN `status` ENUM(''Menunggu Verifikasi'',''Terverifikasi'',''Ditolak'') NOT NULL DEFAULT ''Menunggu Verifikasi'' AFTER `deskripsi`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ada_catatan := (
  SELECT COUNT(*) FROM `information_schema`.`COLUMNS`
  WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'pelatihan' AND `COLUMN_NAME` = 'catatan_admin'
);
SET @sql := IF(
  @ada_catatan = 0,
  'ALTER TABLE `pelatihan` ADD COLUMN `catatan_admin` TEXT NULL AFTER `status`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ada_verified_by := (
  SELECT COUNT(*) FROM `information_schema`.`COLUMNS`
  WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'pelatihan' AND `COLUMN_NAME` = 'verified_by'
);
SET @sql := IF(
  @ada_verified_by = 0,
  'ALTER TABLE `pelatihan` ADD COLUMN `verified_by` INT UNSIGNED NULL AFTER `catatan_admin`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ada_verified_at := (
  SELECT COUNT(*) FROM `information_schema`.`COLUMNS`
  WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'pelatihan' AND `COLUMN_NAME` = 'verified_at'
);
SET @sql := IF(
  @ada_verified_at = 0,
  'ALTER TABLE `pelatihan` ADD COLUMN `verified_at` DATETIME NULL AFTER `verified_by`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- -------------------------------------------------------------------------
-- 3. Tambahkan indeks dan foreign key verifikator bila belum ada.
-- -------------------------------------------------------------------------
SET @ada_index_status := (
  SELECT COUNT(*) FROM `information_schema`.`STATISTICS`
  WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'pelatihan' AND `INDEX_NAME` = 'idx_pelatihan_status'
);
SET @sql := IF(
  @ada_index_status = 0,
  'ALTER TABLE `pelatihan` ADD KEY `idx_pelatihan_status` (`status`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ada_index_verifier := (
  SELECT COUNT(*) FROM `information_schema`.`STATISTICS`
  WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'pelatihan' AND `INDEX_NAME` = 'idx_pelatihan_verified_by'
);
SET @sql := IF(
  @ada_index_verifier = 0,
  'ALTER TABLE `pelatihan` ADD KEY `idx_pelatihan_verified_by` (`verified_by`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ada_fk_verifier := (
  SELECT COUNT(*) FROM `information_schema`.`REFERENTIAL_CONSTRAINTS`
  WHERE `CONSTRAINT_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'pelatihan' AND `CONSTRAINT_NAME` = 'fk_pelatihan_verified_by'
);
SET @sql := IF(
  @ada_fk_verifier = 0,
  'ALTER TABLE `pelatihan` ADD CONSTRAINT `fk_pelatihan_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- -------------------------------------------------------------------------
-- 4. Data lama dianggap sudah terverifikasi agar tetap tampil di portofolio
--    publik. Data baru wajib melewati proses verifikasi admin.
-- -------------------------------------------------------------------------
SET @admin_id := (
  SELECT `id` FROM `users` WHERE `role` = 'admin' ORDER BY `id` ASC LIMIT 1
);

UPDATE `pelatihan`
SET `status`      = 'Terverifikasi',
    `verified_by` = @admin_id,
    `verified_at` = NOW()
WHERE @punya_status = 0
  AND `status` = 'Menunggu Verifikasi';

-- =========================================================================
-- Selesai.
-- =========================================================================

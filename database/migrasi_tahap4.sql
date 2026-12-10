-- =========================================================================
-- Migrasi Tahap 4 - Penyelarasan Skema Prestasi
-- Aplikasi: Student Achievement and Portfolio System (FST)
--
-- Jalankan file ini SATU KALI pada database `student_portfolio` yang masih
-- menggunakan skema lama (sebelum Tahap 2), agar sesuai dengan kode aplikasi
-- dan fitur panel Admin Tahap 4.
--
-- Cara menjalankan:
--   C:\xampp\mysql\bin\mysql.exe -u root student_portfolio < migrasi_tahap4.sql
-- atau impor melalui phpMyAdmin.
-- =========================================================================

USE `student_portfolio`;

-- -------------------------------------------------------------------------
-- 1. Perluas sementara ENUM kategori agar nilai lama tetap aman saat diubah.
-- -------------------------------------------------------------------------
ALTER TABLE `prestasi`
  MODIFY COLUMN `kategori`
    ENUM(
      'Akademik',
      'Nonakademik',
      'Penelitian',
      'Kompetisi',
      'Organisasi',
      'Pelatihan',
      'Pengabdian Masyarakat',
      'Non-Akademik',
      'Publikasi',
      'Beasiswa',
      'Lainnya'
    ) NOT NULL DEFAULT 'Kompetisi';

-- -------------------------------------------------------------------------
-- 2. Konversi nilai kategori lama ke kategori baru.
-- -------------------------------------------------------------------------
UPDATE `prestasi`
SET `kategori` = CASE `kategori`
    WHEN 'Non-Akademik' THEN 'Nonakademik'
    WHEN 'Publikasi'    THEN 'Penelitian'
    WHEN 'Beasiswa'     THEN 'Akademik'
    WHEN 'Lainnya'      THEN 'Nonakademik'
    ELSE `kategori`
END;

-- -------------------------------------------------------------------------
-- 3. Kunci kembali ENUM kategori ke tujuh nilai resmi.
-- -------------------------------------------------------------------------
ALTER TABLE `prestasi`
  MODIFY COLUMN `kategori`
    ENUM(
      'Akademik',
      'Nonakademik',
      'Penelitian',
      'Kompetisi',
      'Organisasi',
      'Pelatihan',
      'Pengabdian Masyarakat'
    ) NOT NULL DEFAULT 'Kompetisi';

-- -------------------------------------------------------------------------
-- 4. Selaraskan ENUM tingkat: 'Kampus' menjadi 'Lokal'.
-- -------------------------------------------------------------------------
ALTER TABLE `prestasi`
  MODIFY COLUMN `tingkat`
    ENUM('Kampus', 'Lokal', 'Regional', 'Nasional', 'Internasional')
    NOT NULL DEFAULT 'Nasional';

UPDATE `prestasi`
SET `tingkat` = 'Lokal'
WHERE `tingkat` = 'Kampus';

ALTER TABLE `prestasi`
  MODIFY COLUMN `tingkat`
    ENUM('Lokal', 'Regional', 'Nasional', 'Internasional')
    NOT NULL DEFAULT 'Nasional';

-- -------------------------------------------------------------------------
-- 5. Tambahkan kolom yang dibutuhkan kode Tahap 2 - Tahap 4.
--    Pemeriksaan INFORMATION_SCHEMA membuat langkah ini aman dijalankan ulang.
-- -------------------------------------------------------------------------
SET @kolom_peringkat := (
  SELECT COUNT(*)
  FROM `information_schema`.`COLUMNS`
  WHERE `TABLE_SCHEMA` = DATABASE()
    AND `TABLE_NAME`   = 'prestasi'
    AND `COLUMN_NAME`  = 'peringkat'
);

SET @sql_peringkat := IF(
  @kolom_peringkat = 0,
  'ALTER TABLE `prestasi` ADD COLUMN `peringkat` VARCHAR(100) NOT NULL DEFAULT '''' AFTER `tanggal_perolehan`',
  'SELECT 1'
);
PREPARE stmt_peringkat FROM @sql_peringkat;
EXECUTE stmt_peringkat;
DEALLOCATE PREPARE stmt_peringkat;

SET @kolom_dokumentasi := (
  SELECT COUNT(*)
  FROM `information_schema`.`COLUMNS`
  WHERE `TABLE_SCHEMA` = DATABASE()
    AND `TABLE_NAME`   = 'prestasi'
    AND `COLUMN_NAME`  = 'foto_dokumentasi'
);

SET @sql_dokumentasi := IF(
  @kolom_dokumentasi = 0,
  'ALTER TABLE `prestasi` ADD COLUMN `foto_dokumentasi` VARCHAR(255) NULL AFTER `file_sertifikat`',
  'SELECT 1'
);
PREPARE stmt_dokumentasi FROM @sql_dokumentasi;
EXECUTE stmt_dokumentasi;
DEALLOCATE PREPARE stmt_dokumentasi;

-- -------------------------------------------------------------------------
-- 6. Isi peringkat untuk data lama yang masih kosong berdasarkan judul.
-- -------------------------------------------------------------------------
UPDATE `prestasi`
SET `peringkat` = CASE
    WHEN `judul` LIKE 'Juara 1%' THEN 'Juara 1'
    WHEN `judul` LIKE 'Juara 2%' THEN 'Juara 2'
    WHEN `judul` LIKE 'Juara 3%' THEN 'Juara 3'
    WHEN `judul` LIKE 'Medali Emas%' THEN 'Medali Emas'
    WHEN `judul` LIKE 'Medali Perak%' THEN 'Medali Perak'
    WHEN `judul` LIKE 'Medali Perunggu%' THEN 'Medali Perunggu'
    WHEN `judul` LIKE 'Finalis%' THEN 'Finalis'
    WHEN `judul` LIKE 'Penerima%' THEN 'Penerima'
    WHEN `judul` LIKE 'Publikasi%' THEN 'Penulis Pertama'
    ELSE `peringkat`
END
WHERE `peringkat` = '';

-- -------------------------------------------------------------------------
-- 7. Selaraskan tautan notifikasi lama ke struktur folder terbaru.
-- -------------------------------------------------------------------------
UPDATE `notifications`
SET `link` = 'admin/verifikasi.php'
WHERE `link` = 'modules/admin/verifikasi.php';

UPDATE `notifications`
SET `link` = 'mahasiswa/prestasi.php'
WHERE `link` = 'modules/mahasiswa/prestasi.php';

-- =========================================================================
-- Selesai.
-- =========================================================================

-- =========================================================================
-- Database: student_portfolio
-- Aplikasi: Student Achievement and Portfolio System (FST)
-- =========================================================================

CREATE DATABASE IF NOT EXISTS `student_portfolio`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `student_portfolio`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `bookmarks`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `pelatihan`;
DROP TABLE IF EXISTS `organisasi`;
DROP TABLE IF EXISTS `prestasi`;
DROP TABLE IF EXISTS `mahasiswa_profiles`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- -------------------------------------------------------------------------
-- 1. Tabel `users`
-- -------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(100) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'mahasiswa') NOT NULL DEFAULT 'mahasiswa',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 2. Tabel `mahasiswa_profiles`
-- -------------------------------------------------------------------------
CREATE TABLE `mahasiswa_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `nim` VARCHAR(25) NOT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `prodi` VARCHAR(100) NOT NULL,
  `angkatan` YEAR NOT NULL,
  `bio` TEXT NULL,
  `foto_profil` VARCHAR(255) NOT NULL DEFAULT 'default-avatar.png',
  `no_hp` VARCHAR(25) NULL,
  `linkedin_url` VARCHAR(255) NULL,
  `github_url` VARCHAR(255) NULL,
  `portfolio_url` VARCHAR(255) NULL,
  `skills` TEXT NULL,
  `is_public` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_profiles_user_id` (`user_id`),
  UNIQUE KEY `uq_profiles_nim` (`nim`),
  CONSTRAINT `fk_profiles_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 3. Tabel `prestasi`
-- -------------------------------------------------------------------------
CREATE TABLE `prestasi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `judul` VARCHAR(200) NOT NULL,
  `kategori` ENUM('Akademik', 'Nonakademik', 'Penelitian', 'Kompetisi', 'Organisasi', 'Pelatihan', 'Pengabdian Masyarakat') NOT NULL DEFAULT 'Kompetisi',
  `tingkat` ENUM('Lokal', 'Regional', 'Nasional', 'Internasional') NOT NULL DEFAULT 'Nasional',
  `penyelenggara` VARCHAR(150) NOT NULL,
  `tanggal_perolehan` DATE NOT NULL,
  `peringkat` VARCHAR(100) NOT NULL DEFAULT '',
  `deskripsi` TEXT NULL,
  `file_sertifikat` VARCHAR(255) NULL,
  `foto_dokumentasi` VARCHAR(255) NULL,
  `status` ENUM('Menunggu Verifikasi', 'Terverifikasi', 'Ditolak') NOT NULL DEFAULT 'Menunggu Verifikasi',
  `catatan_admin` TEXT NULL,
  `verified_by` INT UNSIGNED NULL,
  `verified_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_prestasi_user` (`user_id`),
  KEY `idx_prestasi_status` (`status`),
  CONSTRAINT `fk_prestasi_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_prestasi_verified_by`
    FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 4. Tabel `organisasi`
-- -------------------------------------------------------------------------
CREATE TABLE `organisasi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `nama_organisasi` VARCHAR(150) NOT NULL,
  `jabatan` VARCHAR(100) NOT NULL,
  `periode_mulai` DATE NOT NULL,
  `periode_selesai` DATE NULL,
  `masih_aktif` TINYINT(1) NOT NULL DEFAULT 0,
  `deskripsi` TEXT NULL,
  `file_bukti` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_organisasi_user` (`user_id`),
  CONSTRAINT `fk_organisasi_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 5. Tabel `pelatihan`
-- -------------------------------------------------------------------------
CREATE TABLE `pelatihan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `nama_pelatihan` VARCHAR(200) NOT NULL,
  `penyelenggara` VARCHAR(150) NOT NULL,
  `tanggal_pelaksanaan` DATE NOT NULL,
  `durasi_jam` INT UNSIGNED NOT NULL DEFAULT 0,
  `nomor_sertifikat` VARCHAR(100) NULL,
  `file_sertifikat` VARCHAR(255) NULL,
  `deskripsi` TEXT NULL,
  `status` ENUM('Menunggu Verifikasi','Terverifikasi','Ditolak') NOT NULL DEFAULT 'Menunggu Verifikasi',
  `catatan_admin` TEXT NULL,
  `verified_by` INT UNSIGNED NULL,
  `verified_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pelatihan_user` (`user_id`),
  KEY `idx_pelatihan_status` (`status`),
  KEY `idx_pelatihan_verified_by` (`verified_by`),
  CONSTRAINT `fk_pelatihan_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pelatihan_verified_by`
    FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 6. Tabel `notifications`
-- -------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `judul` VARCHAR(150) NOT NULL,
  `pesan` TEXT NOT NULL,
  `link` VARCHAR(255) NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`),
  CONSTRAINT `fk_notifications_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 7. Tabel `bookmarks`
-- -------------------------------------------------------------------------
CREATE TABLE `bookmarks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `target_mahasiswa_id` INT UNSIGNED NOT NULL,
  `catatan` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bookmark_pair` (`user_id`, `target_mahasiswa_id`),
  CONSTRAINT `fk_bookmarks_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_bookmarks_target`
    FOREIGN KEY (`target_mahasiswa_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------------
-- 8. Tabel `activity_logs`
-- -------------------------------------------------------------------------
CREATE TABLE `activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `action` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_user` (`user_id`),
  KEY `idx_logs_created_at` (`created_at`),
  CONSTRAINT `fk_logs_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- DATA DUMMY
-- Password akun mahasiswa di bawah adalah: password
-- Password akun admin adalah: Admin123!
-- Hash BCRYPT admin : $2y$10$sr54yr8bjKCv1HXexih/Ru6qKvKockVUJ5bUfQ/27xM3CyXObg5s2
-- Hash BCRYPT mahasiswa: $2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi
-- =========================================================================

-- 1 Admin + 5 Mahasiswa
INSERT INTO `users` (`id`, `email`, `password`, `role`, `is_active`) VALUES
(1, 'admin.fst@kampus.ac.id', '$2y$10$sr54yr8bjKCv1HXexih/Ru6qKvKockVUJ5bUfQ/27xM3CyXObg5s2', 'admin', 1),
(2, 'ahmad.fauzan@mhs.kampus.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', 1),
(3, 'siti.rahmawati@mhs.kampus.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', 1),
(4, 'budi.santoso@mhs.kampus.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', 1),
(5, 'nadia.putri@mhs.kampus.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', 1),
(6, 'dimas.pratama@mhs.kampus.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', 1);

-- Profil untuk 5 Mahasiswa
INSERT INTO `mahasiswa_profiles` (`user_id`, `nim`, `nama_lengkap`, `prodi`, `angkatan`, `bio`, `foto_profil`, `no_hp`, `linkedin_url`, `github_url`, `portfolio_url`, `skills`, `is_public`) VALUES
(2, '11220910000001', 'Ahmad Fauzan', 'Teknik Informatika', 2022, 'Mahasiswa Teknik Informatika yang fokus pada pengembangan web full-stack, keamanan siber, dan analitik data.', 'default-avatar.png', '081234567801', 'https://linkedin.com/in/ahmadfauzan', 'https://github.com/ahmadfauzan', 'https://ahmadfauzan.dev', 'PHP, MySQL, Python, Machine Learning, Linux', 1),
(3, '11220930000002', 'Siti Rahmawati', 'Sistem Informasi', 2022, 'Antusias di bidang UI/UX Design, Business Intelligence, dan manajemen proyek teknologi informasi.', 'default-avatar.png', '081234567802', 'https://linkedin.com/in/sitirahmawati', 'https://github.com/sitirahmawati', 'https://sitirahmawati.me', 'Figma, SQL, Tableau, Product Management, HTML/CSS', 1),
(4, '11230940000003', 'Budi Santoso', 'Matematika', 2023, 'Tertarik pada pemodelan matematika, statistika komputasi, dan riset aktuaria.', 'default-avatar.png', '081234567803', 'https://linkedin.com/in/budisantoso', 'https://github.com/budisantoso', NULL, 'R, Python, Statistika, LaTeX, MATLAB', 1),
(5, '11230950000004', 'Nadia Putri Lestari', 'Biologi', 2023, 'Peneliti muda bidang mikrobiologi terapan dan bioteknologi lingkungan di laboratorium FST.', 'default-avatar.png', '081234567804', 'https://linkedin.com/in/nadiaputri', NULL, NULL, 'Mikrobiologi, PCR, Analisis Lab, Penulisan Ilmiah', 1),
(6, '11240960000005', 'Dimas Pratama', 'Kimia', 2024, 'Mahasiswa Kimia yang aktif dalam riset material nanopartikel dan energi terbarukan.', 'default-avatar.png', '081234567805', 'https://linkedin.com/in/dimaspratama', NULL, NULL, 'Kimia Analitik, Spektroskopi, Sintesis Material', 1);

-- Data Prestasi (mencakup status Terverifikasi, Menunggu Verifikasi, dan Ditolak)
INSERT INTO `prestasi` (`user_id`, `judul`, `kategori`, `tingkat`, `penyelenggara`, `tanggal_perolehan`, `peringkat`, `deskripsi`, `file_sertifikat`, `foto_dokumentasi`, `status`, `catatan_admin`, `verified_by`, `verified_at`) VALUES
(2, 'Juara 1 Kompetisi Capture The Flag (CTF) Nasional', 'Kompetisi', 'Nasional', 'Kementerian Komunikasi dan Digital', '2025-10-14', 'Juara 1', 'Meraih peringkat pertama dari 120 tim mahasiswa se-Indonesia pada kategori Web Exploitation dan Cryptography.', 'sertifikat_ctf_fauzan.pdf', NULL, 'Terverifikasi', 'Dokumen sertifikat valid dan sesuai dengan pengumuman resmi penyelenggara.', 1, '2025-10-20 10:15:00'),
(2, 'Finalis GEMASTIK Divisi Data Mining', 'Kompetisi', 'Nasional', 'Puspresnas Kemendikbudristek', '2026-08-22', 'Finalis', 'Berhasil masuk 15 besar nasional dengan model prediksi anomali transaksi digital.', 'sertifikat_gemastik_fauzan.pdf', NULL, 'Menunggu Verifikasi', NULL, NULL, NULL),
(3, 'Juara 2 UI/UX Design Competition', 'Kompetisi', 'Nasional', 'Institut Teknologi Bandung', '2025-11-05', 'Juara 2', 'Merancang prototipe aplikasi layanan inklusif untuk penyandang disabilitas netra.', 'sertifikat_uiux_siti.pdf', NULL, 'Terverifikasi', 'Sertifikat terverifikasi.', 1, '2025-11-10 14:30:00'),
(3, 'Penerima Beasiswa Bank Indonesia', 'Akademik', 'Nasional', 'Bank Indonesia', '2026-02-15', 'Penerima', 'Terpilih sebagai penerima beasiswa unggulan Bank Indonesia periode 2026.', 'sk_beasiswa_siti.pdf', NULL, 'Ditolak', 'Berkas yang diunggah buram dan tidak menyertakan nomor SK resmi. Silakan unggah ulang dokumen yang jelas.', 1, '2026-02-20 09:00:00'),
(4, 'Medali Perak Olimpiade Nasional MIPA (ONMIPA) Bidang Matematika', 'Akademik', 'Nasional', 'Puspresnas Kemendikbudristek', '2026-05-18', 'Medali Perak', 'Meraih medali perak pada cabang Analisis Real dan Aljabar Linear.', 'sertifikat_onmipa_budi.pdf', NULL, 'Terverifikasi', 'Terverifikasi berdasarkan surat tugas fakultas dan sertifikat resmi.', 1, '2026-05-25 11:20:00'),
(5, 'Publikasi Jurnal Terindeks SINTA 2: Bioremediasi Limbah Cair', 'Penelitian', 'Nasional', 'Jurnal Biologi Tropis Indonesia', '2026-09-10', 'Penulis Pertama', 'Penulis pertama artikel ilmiah mengenai efektivitas bakteri lokal dalam degradasi limbah domestik.', 'loa_jurnal_nadia.pdf', NULL, 'Menunggu Verifikasi', NULL, NULL, NULL),
(6, 'Juara 3 Lomba Karya Tulis Ilmiah (LKTI) Energi Hijau', 'Akademik', 'Regional', 'Himpunan Mahasiswa Kimia Jabodetabek', '2026-07-12', 'Juara 3', 'Karya tulis mengenai pemanfaatan limbah sekam padi sebagai katalis ramah lingkungan.', 'sertifikat_lkti_dimas.pdf', NULL, 'Terverifikasi', 'Dokumen lengkap dan sah.', 1, '2026-07-18 16:05:00');

-- Data Pengalaman Organisasi
INSERT INTO `organisasi` (`user_id`, `nama_organisasi`, `jabatan`, `periode_mulai`, `periode_selesai`, `masih_aktif`, `deskripsi`, `file_bukti`) VALUES
(2, 'Himpunan Mahasiswa Teknik Informatika (HIMTI)', 'Kepala Departemen Riset dan Teknologi', '2025-01-15', NULL, 1, 'Mengelola program pelatihan pemrograman, hackathon kampus, dan pendampingan lomba mahasiswa.', 'sk_himti_fauzan.pdf'),
(3, 'Badan Eksekutif Mahasiswa Fakultas Sains dan Teknologi', 'Sekretaris Jenderal', '2025-02-01', '2026-01-31', 0, 'Bertanggung jawab atas administrasi kesekretariatan, surat-menyurat, dan koordinasi program kerja antar departemen.', 'sk_bem_siti.pdf'),
(4, 'Himpunan Mahasiswa Matematika (HIMATIKA)', 'Koordinator Divisi Akademik', '2025-03-01', NULL, 1, 'Menyelenggarakan tentir persiapan UTS/UAS serta kelas pembinaan ONMIPA.', 'sk_himatika_budi.pdf'),
(5, 'Kelompok Studi Biologi Lingkungan (KSBL)', 'Ketua Umum', '2025-04-10', NULL, 1, 'Memimpin kegiatan ekspedisi lapangan, konservasi mangrove, dan seminar lingkungan.', 'sk_ksbl_nadia.pdf'),
(6, 'Unit Kegiatan Mahasiswa Riset dan Penalaran', 'Anggota Divisi Karya Ilmiah', '2025-09-01', NULL, 1, 'Aktif mengikuti klinik penulisan PKM dan pendampingan lomba karya tulis.', 'sk_ukm_dimas.pdf');

-- Data Pelatihan & Sertifikasi
INSERT INTO `pelatihan` (`user_id`, `nama_pelatihan`, `penyelenggara`, `tanggal_pelaksanaan`, `durasi_jam`, `nomor_sertifikat`, `file_sertifikat`, `deskripsi`, `status`, `verified_by`, `verified_at`) VALUES
(2, 'Red Hat System Administration I (RH124)', 'Red Hat Academy', '2025-08-10', 40, 'RHA-2025-88210', 'cert_rh124_fauzan.pdf', 'Pelatihan administrasi sistem Linux, manajemen user, storage, dan jaringan dasar.', 'Terverifikasi', 1, '2026-12-08 10:30:00'),
(2, 'Belajar Analisis Data dengan Python', 'Dicoding Indonesia', '2026-01-18', 35, 'DCD-PY-2026-1029', 'cert_dicoding_fauzan.pdf', 'Pengolahan data menggunakan pandas, NumPy, Matplotlib, serta pembuatan dashboard interaktif.', 'Terverifikasi', 1, '2026-12-08 10:30:00'),
(3, 'Google UX Design Professional Certificate', 'Coursera / Google', '2025-09-22', 60, 'GUX-2025-44192', 'cert_ux_siti.pdf', 'Riset pengguna, wireframing, prototyping di Figma, dan usability testing.', 'Terverifikasi', 1, '2026-12-08 10:30:00'),
(4, 'Pelatihan Statistika Komputasi dengan R', 'Badan Pusat Statistik (BPS) Academy', '2026-03-05', 24, 'BPS-R-2026-0091', 'cert_bps_budi.pdf', 'Analisis regresi, visualisasi data statistik, dan pemodelan time series.', 'Terverifikasi', 1, '2026-12-08 10:30:00'),
(5, 'Pelatihan Biosafety dan Teknik Kultur Jaringan', 'Pusat Riset Biologi BRIN', '2026-04-14', 30, 'BRIN-BIO-2026-312', 'cert_brin_nadia.pdf', 'Standar keselamatan kerja laboratorium level 2 dan praktik kultur aseptik.', 'Terverifikasi', 1, '2026-12-08 10:30:00'),
(6, 'Workshop Instrumentasi FTIR dan GC-MS', 'Laboratorium Terpadu FST', '2026-06-20', 16, 'FST-LAB-2026-077', 'cert_ftir_dimas.pdf', 'Pengoperasian alat spektroskopi inframerah dan interpretasi spektrum senyawa organik.', 'Terverifikasi', 1, '2026-12-08 10:30:00');

-- Data Notifikasi Awal
INSERT INTO `notifications` (`user_id`, `judul`, `pesan`, `link`, `is_read`) VALUES
(1, 'Pengajuan Prestasi Baru', 'Ahmad Fauzan mengajukan prestasi "Finalis GEMASTIK Divisi Data Mining" untuk diverifikasi.', 'admin/verifikasi.php', 0),
(1, 'Pengajuan Prestasi Baru', 'Nadia Putri Lestari mengajukan prestasi "Publikasi Jurnal Terindeks SINTA 2: Bioremediasi Limbah Cair" untuk diverifikasi.', 'admin/verifikasi.php', 0),
(2, 'Prestasi Terverifikasi', 'Selamat! Prestasi "Juara 1 Kompetisi Capture The Flag (CTF) Nasional" telah diverifikasi oleh Admin FST.', 'mahasiswa/prestasi.php', 0),
(3, 'Prestasi Perlu Perbaikan', 'Pengajuan "Penerima Beasiswa Bank Indonesia" ditolak. Silakan cek catatan admin untuk mengunggah ulang berkas.', 'mahasiswa/prestasi.php', 0);

-- Data Bookmark Awal
INSERT INTO `bookmarks` (`user_id`, `target_mahasiswa_id`, `catatan`) VALUES
(1, 2, 'Kandidat delegasi lomba keamanan siber tingkat internasional'),
(1, 4, 'Kandidat mahasiswa berprestasi (Pilmapres) FST'),
(2, 3, 'Rekan tim proyek UI/UX');

-- Data Activity Logs Awal
INSERT INTO `activity_logs` (`user_id`, `action`, `description`, `ip_address`, `user_agent`) VALUES
(1, 'LOGIN', 'Admin FST masuk ke dalam sistem.', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'),
(1, 'VERIFY_PRESTASI', 'Memverifikasi prestasi ID #1 milik Ahmad Fauzan.', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'),
(2, 'SUBMIT_PRESTASI', 'Mengajukan prestasi baru: Finalis GEMASTIK Divisi Data Mining.', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
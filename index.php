<?php
declare(strict_types=1);

require_once __DIR__ . '/config/app.php';

// ---------------------------------------------------------------------------
// Statistik publik (hanya mahasiswa dengan portofolio publik)
// ---------------------------------------------------------------------------
$stats = [
    'mahasiswa'  => 0,
    'prestasi'   => 0,
    'organisasi' => 0,
    'pelatihan'  => 0,
];

$stats['mahasiswa'] = (int) $pdo
    ->query('SELECT COUNT(*) FROM mahasiswa_profiles WHERE is_public = 1')
    ->fetchColumn();

$stats['prestasi'] = (int) $pdo
    ->query(
        'SELECT COUNT(*)
         FROM prestasi p
         INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
         WHERE p.status = "Terverifikasi" AND mp.is_public = 1'
    )
    ->fetchColumn();

$stats['organisasi'] = (int) $pdo
    ->query(
        'SELECT COUNT(*)
         FROM organisasi o
         INNER JOIN mahasiswa_profiles mp ON mp.user_id = o.user_id
         WHERE mp.is_public = 1'
    )
    ->fetchColumn();

$stats['pelatihan'] = (int) $pdo
    ->query(
        'SELECT COUNT(*)
         FROM pelatihan pl
         INNER JOIN mahasiswa_profiles mp ON mp.user_id = pl.user_id
         WHERE mp.is_public = 1 AND pl.status = \'Terverifikasi\''
    )
    ->fetchColumn();

// ---------------------------------------------------------------------------
// Prestasi terbaru yang sudah terverifikasi
// ---------------------------------------------------------------------------
$stmtLatest = $pdo->query(
    'SELECT p.id, p.judul, p.kategori, p.tingkat, p.peringkat, p.penyelenggara,
            p.tanggal_perolehan, p.deskripsi,
            mp.user_id, mp.nama_lengkap, mp.prodi, mp.angkatan, mp.foto_profil
     FROM prestasi p
     INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
     WHERE p.status = "Terverifikasi" AND mp.is_public = 1
     ORDER BY p.tanggal_perolehan DESC, p.id DESC
     LIMIT 6'
);
$latestAchievements = $stmtLatest->fetchAll();

// ---------------------------------------------------------------------------
// Mahasiswa dengan prestasi terverifikasi terbanyak
// ---------------------------------------------------------------------------
$stmtTopStudents = $pdo->query(
    'SELECT mp.user_id, mp.nama_lengkap, mp.nim, mp.prodi, mp.angkatan,
            mp.foto_profil, mp.skills,
            COUNT(p.id) AS total_prestasi
     FROM mahasiswa_profiles mp
     LEFT JOIN prestasi p ON p.user_id = mp.user_id AND p.status = "Terverifikasi"
     WHERE mp.is_public = 1
     GROUP BY mp.user_id, mp.nama_lengkap, mp.nim, mp.prodi, mp.angkatan, mp.foto_profil, mp.skills
     HAVING total_prestasi > 0
     ORDER BY total_prestasi DESC, mp.nama_lengkap ASC
     LIMIT 4'
);
$topStudents = $stmtTopStudents->fetchAll();

$pageTitle = '';
require_once __DIR__ . '/includes/header.php';
?>

<!-- ================= HERO ================= -->
<section class="hero-section p-4 p-md-5 mb-4 mb-md-5 shadow-sm">
    <div class="hero-content">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <span class="badge bg-light text-primary fw-semibold mb-3 px-3 py-2">
                    <i class="bi bi-stars me-1"></i><?= t('faculty_name') ?>
                </span>
                <h1 class="display-5 fw-bold lh-sm mb-3">
                    Panggung Digital Prestasi<br class="d-none d-md-block"> Mahasiswa FST
                </h1>
                <p class="lead opacity-75 mb-4">
                    Satu tempat untuk mendokumentasikan prestasi akademik, kompetisi, penelitian,
                    organisasi, dan pelatihan mahasiswa Fakultas Sains dan Teknologi.
                </p>

                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-light text-primary fw-semibold px-4">
                        <i class="bi bi-collection me-1"></i>Jelajahi Portofolio
                    </a>
                    <?php if (isLoggedIn()): ?>
                        <a href="<?= BASE_URL ?><?= isAdmin() ? 'admin/dashboard.php' : 'mahasiswa/dashboard.php' ?>" class="btn btn-outline-light px-4">
                            <i class="bi bi-speedometer2 me-1"></i>Buka Dashboard
                        </a>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>auth/register.php" class="btn btn-outline-light px-4">
                            <i class="bi bi-person-plus me-1"></i>Daftar Sekarang
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="row g-2 g-sm-3">
                    <div class="col-6">
                        <div class="hero-stat p-3 h-100">
                            <div class="hero-stat-value"><?= number_format($stats['mahasiswa'], 0, ',', '.') ?></div>
                            <div class="hero-stat-label"><i class="bi bi-people me-1"></i>Mahasiswa Publik</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="hero-stat p-3 h-100">
                            <div class="hero-stat-value"><?= number_format($stats['prestasi'], 0, ',', '.') ?></div>
                            <div class="hero-stat-label"><i class="bi bi-trophy me-1"></i>Prestasi Terverifikasi</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="hero-stat p-3 h-100">
                            <div class="hero-stat-value"><?= number_format($stats['organisasi'], 0, ',', '.') ?></div>
                            <div class="hero-stat-label"><i class="bi bi-diagram-3 me-1"></i>Pengalaman Organisasi</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="hero-stat p-3 h-100">
                            <div class="hero-stat-value"><?= number_format($stats['pelatihan'], 0, ',', '.') ?></div>
                            <div class="hero-stat-label"><i class="bi bi-award me-1"></i>Pelatihan</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= PRESTASI TERBARU ================= -->
<section class="mb-4 mb-md-5">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1"><i class="bi bi-trophy-fill me-1 text-primary"></i>Prestasi Terbaru</h2>
            <p class="text-muted small mb-0">Capaian mahasiswa yang telah diverifikasi oleh Admin FST.</p>
        </div>
        <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-outline-primary btn-sm">
            Lihat Semua <i class="bi bi-arrow-right ms-1"></i>
        </a>
    </div>

    <?php if (empty($latestAchievements)): ?>
        <div class="card border-0 shadow-sm rounded-3">
            <div class="empty-state">
                <i class="bi bi-trophy d-block mb-2"></i>
                <p class="mb-0">Belum ada prestasi terverifikasi untuk ditampilkan.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($latestAchievements as $item): ?>
                <div class="col-md-6 col-xl-4">
                    <div class="card h-100 border-0 shadow-sm achievement-card">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <span class="badge <?= categoryBadgeClass($item['kategori']) ?>">
                                    <?= sanitize($item['kategori']) ?>
                                </span>
                                <span class="badge bg-light text-dark border"><?= sanitize($item['tingkat']) ?></span>
                            </div>

                            <h3 class="h6 fw-bold mb-1"><?= sanitize($item['judul']) ?></h3>
                            <?php if (!empty($item['peringkat'])): ?>
                                <div class="text-primary small fw-semibold mb-2">
                                    <i class="bi bi-award me-1"></i><?= sanitize($item['peringkat']) ?>
                                </div>
                            <?php endif; ?>

                            <p class="text-muted small text-truncate-2 mb-3">
                                <?= sanitize($item['deskripsi'] ?? '') ?>
                            </p>

                            <div class="d-flex align-items-center gap-2 pt-3 border-top mt-auto">
                                <img
                                    src="<?= profilePhotoUrl($item['foto_profil']) ?>"
                                    alt="Foto <?= sanitize($item['nama_lengkap']) ?>"
                                    class="avatar-circle"
                                    width="38"
                                    height="38"
                                >
                                <div class="min-w-0">
                                    <a href="<?= BASE_URL ?>portfolio/detail.php?id=<?= (int) $item['user_id'] ?>"
                                       class="text-dark text-decoration-none fw-semibold small d-block text-truncate">
                                        <?= sanitize($item['nama_lengkap']) ?>
                                    </a>
                                    <span class="text-muted" style="font-size: 0.76rem;">
                                        <?= sanitize($item['prodi']) ?> &middot; <?= date('M Y', strtotime($item['tanggal_perolehan'])) ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ================= MAHASISWA BERPRESTASI ================= -->
<section class="mb-4 mb-md-5">
    <div class="mb-3">
        <h2 class="h4 fw-bold mb-1"><i class="bi bi-stars me-1 text-primary"></i>Mahasiswa Berprestasi</h2>
        <p class="text-muted small mb-0">Mahasiswa dengan jumlah prestasi terverifikasi terbanyak.</p>
    </div>

    <?php if (empty($topStudents)): ?>
        <div class="card border-0 shadow-sm rounded-3">
            <div class="empty-state">
                <i class="bi bi-person-badge d-block mb-2"></i>
                <p class="mb-0">Belum ada mahasiswa dengan portofolio publik.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php
            $altClasses = ['', 'alt-1', 'alt-2', 'alt-3'];
            foreach ($topStudents as $index => $student):
                $skills = array_filter(array_map('trim', explode(',', (string) ($student['skills'] ?? ''))));
                ?>
                <div class="col-sm-6 col-xl-3">
                    <div class="card h-100 border-0 shadow-sm portfolio-card overflow-hidden">
                        <div class="cover-gradient <?= $altClasses[$index % count($altClasses)] ?>"></div>
                        <div class="card-body text-center p-4 pt-0">
                            <img
                                src="<?= profilePhotoUrl($student['foto_profil']) ?>"
                                alt="Foto <?= sanitize($student['nama_lengkap']) ?>"
                                class="avatar-circle avatar-frame mt-0 mb-3"
                                width="92"
                                height="92"
                            >
                            <h3 class="h6 fw-bold mb-1 text-truncate"><?= sanitize($student['nama_lengkap']) ?></h3>
                            <p class="text-muted small mb-2"><?= sanitize($student['nim']) ?></p>
                            <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle mb-2">
                                <?= sanitize($student['prodi']) ?>
                            </span>
                            <p class="text-muted small mb-3">Angkatan <?= sanitize((string) $student['angkatan']) ?></p>

                            <div class="d-flex justify-content-center gap-3 mb-3">
                                <div>
                                    <div class="fw-bold text-primary"><?= (int) $student['total_prestasi'] ?></div>
                                    <div class="text-muted" style="font-size: 0.72rem;">Prestasi</div>
                                </div>
                            </div>

                            <?php if (!empty($skills)): ?>
                                <div class="mb-3">
                                    <?php foreach (array_slice($skills, 0, 2) as $skill): ?>
                                        <span class="skill-chip"><?= sanitize($skill) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <a href="<?= BASE_URL ?>portfolio/detail.php?id=<?= (int) $student['user_id'] ?>"
                               class="btn btn-outline-primary btn-sm w-100">
                                <i class="bi bi-eye me-1"></i>Lihat Portofolio
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ================= CARA KERJA ================= -->
<section class="mb-4 mb-md-5">
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <h2 class="h4 fw-bold mb-1">Bagaimana Cara Kerjanya?</h2>
                <p class="text-muted small mb-0">Tiga langkah sederhana untuk membangun portofolio digital Anda.</p>
            </div>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="text-center">
                        <div class="stat-icon bg-primary-subtle text-primary mx-auto mb-3">
                            <i class="bi bi-person-plus"></i>
                        </div>
                        <h3 class="h6 fw-bold">1. Daftar &amp; Lengkapi Profil</h3>
                        <p class="text-muted small mb-0">Buat akun mahasiswa, lengkapi data diri, keahlian, dan foto profil Anda.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-center">
                        <div class="stat-icon bg-success-subtle text-success mx-auto mb-3">
                            <i class="bi bi-cloud-arrow-up"></i>
                        </div>
                        <h3 class="h6 fw-bold">2. Unggah Prestasi</h3>
                        <p class="text-muted small mb-0">Tambahkan prestasi, organisasi, dan pelatihan beserta dokumen pendukungnya.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-center">
                        <div class="stat-icon bg-warning-subtle text-warning-emphasis mx-auto mb-3">
                            <i class="bi bi-patch-check"></i>
                        </div>
                        <h3 class="h6 fw-bold">3. Verifikasi &amp; Publikasi</h3>
                        <p class="text-muted small mb-0">Admin FST memverifikasi data, lalu portofolio Anda tampil di direktori publik.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= CTA ================= -->
<section class="pb-2">
    <div class="card border-0 shadow-sm rounded-3 bg-primary text-white">
        <div class="card-body p-4 p-md-5 text-center">
            <h2 class="h4 fw-bold mb-2">Sudah siap menunjukkan prestasimu?</h2>
            <p class="opacity-75 mb-4">Bergabung bersama mahasiswa FST lainnya dan bangun portofolio digital yang membanggakan.</p>
            <?php if (isLoggedIn()): ?>
                <a href="<?= BASE_URL ?><?= isAdmin() ? 'admin/dashboard.php' : 'mahasiswa/dashboard.php' ?>" class="btn btn-light text-primary fw-semibold px-4">
                    <i class="bi bi-speedometer2 me-1"></i>Buka Dashboard
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>auth/register.php" class="btn btn-light text-primary fw-semibold px-4 me-2">
                    <i class="bi bi-person-plus me-1"></i>Daftar Sekarang
                </a>
                <a href="<?= BASE_URL ?>auth/login.php" class="btn btn-outline-light px-4">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Masuk
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

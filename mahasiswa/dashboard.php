<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];

// ---------------------------------------------------------------------------
// Data profil
// ---------------------------------------------------------------------------
$stmtProfile = $pdo->prepare('SELECT * FROM mahasiswa_profiles WHERE user_id = :user_id LIMIT 1');
$stmtProfile->execute([':user_id' => $userId]);
$profile = $stmtProfile->fetch();

// ---------------------------------------------------------------------------
// Statistik prestasi
// ---------------------------------------------------------------------------
$stmtStats = $pdo->prepare(
    'SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = "Terverifikasi" THEN 1 ELSE 0 END) AS terverifikasi,
        SUM(CASE WHEN status = "Menunggu Verifikasi" THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = "Ditolak" THEN 1 ELSE 0 END) AS ditolak
     FROM prestasi
     WHERE user_id = :user_id'
);
$stmtStats->execute([':user_id' => $userId]);
$stats = $stmtStats->fetch() ?: ['total' => 0, 'terverifikasi' => 0, 'menunggu' => 0, 'ditolak' => 0];

foreach (['total', 'terverifikasi', 'menunggu', 'ditolak'] as $statKey) {
    $stats[$statKey] = (int) $stats[$statKey];
}

// ---------------------------------------------------------------------------
// Statistik organisasi, pelatihan, dan bookmark
// ---------------------------------------------------------------------------
$stmtOrgCount = $pdo->prepare('SELECT COUNT(*) FROM organisasi WHERE user_id = :user_id');
$stmtOrgCount->execute([':user_id' => $userId]);
$totalOrganisasi = (int) $stmtOrgCount->fetchColumn();

$stmtTraining = $pdo->prepare(
    'SELECT COUNT(*) AS total, COALESCE(SUM(durasi_jam), 0) AS total_jam
     FROM pelatihan
     WHERE user_id = :user_id'
);
$stmtTraining->execute([':user_id' => $userId]);
$trainingStats = $stmtTraining->fetch() ?: ['total' => 0, 'total_jam' => 0];
$totalPelatihan = (int) $trainingStats['total'];
$totalJam = (int) $trainingStats['total_jam'];

$stmtBookmarkCount = $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = :user_id');
$stmtBookmarkCount->execute([':user_id' => $userId]);
$totalBookmark = (int) $stmtBookmarkCount->fetchColumn();

// ---------------------------------------------------------------------------
// Prestasi terbaru
// ---------------------------------------------------------------------------
$stmtRecent = $pdo->prepare(
    'SELECT id, judul, kategori, tingkat, peringkat, penyelenggara, tanggal_perolehan, status, catatan_admin
     FROM prestasi
     WHERE user_id = :user_id
     ORDER BY tanggal_perolehan DESC, id DESC
     LIMIT 5'
);
$stmtRecent->execute([':user_id' => $userId]);
$recentAchievements = $stmtRecent->fetchAll();

// ---------------------------------------------------------------------------
// Notifikasi terbaru
// ---------------------------------------------------------------------------
$recentNotifications = getRecentNotifications($pdo, $userId, 5);

// ---------------------------------------------------------------------------
// Distribusi prestasi per kategori (untuk grafik)
// ---------------------------------------------------------------------------
$stmtCategories = $pdo->prepare(
    'SELECT kategori, COUNT(*) AS total
     FROM prestasi
     WHERE user_id = :user_id
     GROUP BY kategori
     ORDER BY total DESC, kategori ASC'
);
$stmtCategories->execute([':user_id' => $userId]);
$categoryRows = $stmtCategories->fetchAll();

$categoryLabels = [];
$categoryValues = [];
foreach ($categoryRows as $row) {
    $categoryLabels[] = $row['kategori'];
    $categoryValues[] = (int) $row['total'];
}

$verifiedPercent = $stats['total'] > 0
    ? (int) round(($stats['terverifikasi'] / $stats['total']) * 100)
    : 0;

$displayName = $profile['nama_lengkap'] ?? ($_SESSION['nama_lengkap'] ?? 'Mahasiswa');
$fotoProfil = $profile['foto_profil'] ?? ($_SESSION['foto_profil'] ?? 'default-avatar.png');

$pageTitle = t('nav_dashboard');
require_once __DIR__ . '/../includes/header.php';
?>

<!-- ================= SAMBUTAN ================= -->
<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <img
                    src="<?= profilePhotoUrl($fotoProfil) ?>"
                    alt="Foto <?= sanitize($displayName) ?>"
                    class="avatar-circle avatar-frame flex-shrink-0"
                    width="76"
                    height="76"
                >
                <div class="min-w-0">
                    <p class="text-muted small mb-1"><?= date('l, d F Y') ?></p>
                    <h3 class="h4 fw-bold mb-1 text-truncate">Selamat datang, <?= sanitize($displayName) ?>!</h3>
                    <p class="text-muted small mb-0">
                        <?php if ($profile): ?>
                            <?= sanitize($profile['prodi']) ?> &middot; NIM <?= sanitize($profile['nim']) ?> &middot; Angkatan <?= sanitize((string) $profile['angkatan']) ?>
                        <?php else: ?>
                            Lengkapi profil Anda untuk mulai membangun portofolio.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="<?= BASE_URL ?>portfolio/detail.php?id=<?= $userId ?>" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-eye me-1"></i>Lihat Portofolio
                </a>
                <a href="<?= BASE_URL ?>mahasiswa/profil.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-pencil-square me-1"></i>Edit Profil
                </a>
                <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-circle me-1"></i>Tambah Prestasi
                </a>
            </div>
        </div>

        <?php if (!$profile): ?>
            <div class="alert alert-warning mt-3 mb-0 small">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Data profil belum ditemukan. Silakan lengkapi profil Anda terlebih dahulu.
            </div>
        <?php elseif ((int) $profile['is_public'] !== 1): ?>
            <div class="alert alert-info mt-3 mb-0 small">
                <i class="bi bi-info-circle me-1"></i>
                Portofolio Anda saat ini <strong>privat</strong>. Aktifkan opsi portofolio publik di halaman
                <a href="<?= BASE_URL ?>mahasiswa/profil.php" class="alert-link">Edit Profil</a>
                agar dapat dilihat pada direktori.
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ================= STATISTIK PRESTASI ================= -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-trophy"></i></div>
                    <div>
                        <div class="h4 fw-bold mb-0 text-dark"><?= $stats['total'] ?></div>
                        <div class="text-muted small">Total Prestasi</div>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= BASE_URL ?>mahasiswa/prestasi.php?status=Terverifikasi" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-patch-check"></i></div>
                    <div>
                        <div class="h4 fw-bold mb-0 text-dark"><?= $stats['terverifikasi'] ?></div>
                        <div class="text-muted small">Terverifikasi</div>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= BASE_URL ?>mahasiswa/prestasi.php?status=Menunggu+Verifikasi" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split"></i></div>
                    <div>
                        <div class="h4 fw-bold mb-0 text-dark"><?= $stats['menunggu'] ?></div>
                        <div class="text-muted small">Menunggu Verifikasi</div>
                        <div class="text-muted" style="font-size: 0.7rem;">sedang diverifikasi</div>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= BASE_URL ?>mahasiswa/prestasi.php?status=Ditolak" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-danger-subtle text-danger"><i class="bi bi-x-circle"></i></div>
                    <div>
                        <div class="h4 fw-bold mb-0 text-dark"><?= $stats['ditolak'] ?></div>
                        <div class="text-muted small">Ditolak</div>
                        <div class="text-muted" style="font-size: 0.7rem;">tidak diverifikasi</div>
                    </div>
                </div>
            </div>
        </a>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Progres verifikasi -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-patch-check me-1 text-primary"></i>Progres Verifikasi Prestasi</h2>
                    <span class="fw-semibold small"><?= $verifiedPercent ?>%</span>
                </div>
                <div class="progress mb-3" style="height: 12px;" role="progressbar" aria-valuenow="<?= $verifiedPercent ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" style="width: <?= $verifiedPercent ?>%;"></div>
                </div>
                <p class="text-muted small mb-3">
                    <?= $stats['terverifikasi'] ?> dari <?= $stats['total'] ?> prestasi telah diverifikasi oleh Admin FST.
                    <?php if ($stats['menunggu'] > 0): ?>
                        <?= $stats['menunggu'] ?> pengajuan masih menunggu proses verifikasi.
                    <?php endif; ?>
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-list-check me-1"></i>Kelola Prestasi
                    </a>
                    <a href="<?= BASE_URL ?>mahasiswa/organisasi.php" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-diagram-3 me-1"></i>Organisasi (<?= $totalOrganisasi ?>)
                    </a>
                    <a href="<?= BASE_URL ?>mahasiswa/pelatihan.php" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-award me-1"></i>Pelatihan (<?= $totalPelatihan ?>)
                    </a>
                    <a href="<?= BASE_URL ?>portfolio/bookmark.php" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-bookmark-star me-1"></i>Bookmark (<?= $totalBookmark ?>)
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Ringkasan aktivitas -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body p-4">
                <h2 class="h6 fw-bold mb-3"><i class="bi bi-stars me-1 text-primary"></i>Ringkasan Aktivitas</h2>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small"><i class="bi bi-diagram-3 me-1"></i>Pengalaman organisasi</span>
                    <span class="fw-bold"><?= $totalOrganisasi ?></span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small"><i class="bi bi-award me-1"></i>Pelatihan diikuti</span>
                    <span class="fw-bold"><?= $totalPelatihan ?></span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small"><i class="bi bi-clock-history me-1"></i>Total jam pelatihan</span>
                    <span class="fw-bold"><?= number_format($totalJam, 0, ',', '.') ?> jam</span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small"><i class="bi bi-bookmark-star me-1"></i>Portofolio disimpan</span>
                    <span class="fw-bold"><?= $totalBookmark ?></span>
                </div>

                <?php if (!empty($categoryLabels)): ?>
                    <hr>
                    <h3 class="h6 fw-semibold mb-3">Distribusi Kategori</h3>
                    <canvas id="categoryChart" height="190" aria-label="Grafik distribusi kategori prestasi" role="img"></canvas>
                <?php else: ?>
                    <div class="empty-state py-4">
                        <i class="bi bi-bar-chart d-block mb-2"></i>
                        <p class="mb-0 small">Grafik akan muncul setelah Anda menambahkan prestasi.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Prestasi terbaru -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-clock-history me-1 text-primary"></i>Prestasi Terbaru</h2>
                <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="small text-decoration-none">Lihat semua</a>
            </div>

            <?php if (empty($recentAchievements)): ?>
                <div class="empty-state">
                    <i class="bi bi-trophy d-block mb-2"></i>
                    <p class="mb-3">Anda belum menambahkan prestasi.</p>
                    <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-circle me-1"></i>Tambah Prestasi Pertama
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th class="ps-4">Prestasi</th>
                                <th>Tanggal</th>
                                <th class="pe-4">Status</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <?php foreach ($recentAchievements as $item): ?>
                                <tr>
                                    <td class="ps-4" style="min-width: 220px;">
                                        <div class="fw-semibold text-dark"><?= sanitize($item['judul']) ?></div>
                                        <div class="text-muted">
                                            <span class="badge <?= categoryBadgeClass($item['kategori']) ?> me-1"><?= sanitize($item['kategori']) ?></span>
                                            <?= sanitize($item['tingkat']) ?>
                                            <?php if (!empty($item['peringkat'])): ?>
                                                &middot; <?= sanitize($item['peringkat']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-nowrap"><?= date('d M Y', strtotime($item['tanggal_perolehan'])) ?></td>
                                    <td class="pe-4">
                                        <?= verificationBadge($item['status']) ?>
                                        <?php if ($item['status'] === 'Ditolak' && !empty($item['catatan_admin'])): ?>
                                            <div class="text-danger mt-1" style="font-size: 0.75rem;">
                                                <?= sanitize($item['catatan_admin']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Notifikasi -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-bell me-1 text-primary"></i>Notifikasi Terbaru</h2>
                <a href="<?= BASE_URL ?>mahasiswa/notifikasi.php" class="small text-decoration-none">Lihat semua</a>
            </div>

            <?php if (empty($recentNotifications)): ?>
                <div class="empty-state">
                    <i class="bi bi-bell-slash d-block mb-2"></i>
                    <p class="mb-0">Belum ada notifikasi.</p>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentNotifications as $notif): ?>
                        <?php
                        $notifUrl = !empty($notif['link'])
                            ? BASE_URL . ltrim($notif['link'], '/')
                            : BASE_URL . 'mahasiswa/notifikasi.php';
                        ?>
                        <a href="<?= sanitize($notifUrl) ?>" class="list-group-item list-group-item-action py-3 <?= (int) $notif['is_read'] === 0 ? 'notif-item-unread' : '' ?>">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <strong class="small text-dark"><?= sanitize($notif['judul']) ?></strong>
                                <?php if ((int) $notif['is_read'] === 0): ?>
                                    <span class="badge bg-primary rounded-pill" style="font-size: 0.6rem;">New</span>
                                <?php endif; ?>
                            </div>
                            <p class="mb-1 small text-secondary"><?= sanitize($notif['pesan']) ?></p>
                            <small class="text-muted" style="font-size: 0.72rem;">
                                <i class="bi bi-clock me-1"></i><?= date('d M Y, H:i', strtotime($notif['created_at'])) ?>
                            </small>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!empty($categoryLabels)): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
        const categoryCanvas = document.getElementById('categoryChart');
        if (categoryCanvas && typeof Chart !== 'undefined') {
            new Chart(categoryCanvas, {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode($categoryLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>,
                    datasets: [{
                        data: <?= json_encode($categoryValues, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                        backgroundColor: ['#0d6efd', '#20c997', '#ffc107', '#dc3545', '#6f42c1', '#0dcaf0', '#6c757d'],
                        borderWidth: 2,
                        borderColor: '#ffffff'
                    }]
                },
                options: {
                    responsive: true,
                    cutout: '62%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 12,
                                font: { size: 11 }
                            }
                        }
                    }
                }
            });
        }
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

// ---------------------------------------------------------------------------
// Validasi parameter ID mahasiswa
// ---------------------------------------------------------------------------
$studentId = 0;
if (isset($_GET['id']) && ctype_digit((string) $_GET['id'])) {
    $studentId = (int) $_GET['id'];
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($studentId <= 0) {
    setFlash('warning', 'Pilih mahasiswa dari direktori portofolio.');
    redirect('portfolio/index.php');
}

// ---------------------------------------------------------------------------
// Ambil data profil mahasiswa
// ---------------------------------------------------------------------------
$stmtProfile = $pdo->prepare(
    'SELECT mp.user_id, mp.nim, mp.nama_lengkap, mp.prodi, mp.angkatan, mp.bio,
            mp.foto_profil, mp.no_hp, mp.linkedin_url, mp.github_url, mp.portfolio_url,
            mp.skills, mp.is_public, mp.updated_at, u.email
     FROM mahasiswa_profiles mp
     INNER JOIN users u ON u.id = mp.user_id
     WHERE mp.user_id = :user_id
     LIMIT 1'
);
$stmtProfile->execute([':user_id' => $studentId]);
$profile = $stmtProfile->fetch();

if (!$profile) {
    http_response_code(404);
    $pageTitle = 'Portofolio Tidak Ditemukan';
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="card border-0 shadow-sm rounded-3">
        <div class="empty-state">
            <i class="bi bi-person-x d-block mb-2"></i>
            <h4 class="fw-bold">Portofolio tidak ditemukan</h4>
            <p class="mb-3">Mahasiswa yang Anda cari tidak tersedia atau sudah tidak aktif.</p>
            <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-primary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Direktori
            </a>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$viewerId       = isLoggedIn() ? (int) $_SESSION['user_id'] : 0;
$isOwner        = $viewerId > 0 && $viewerId === $studentId;
$isAdminViewer  = isLoggedIn() && isAdmin();
$isPublicProfile = (int) $profile['is_public'] === 1;
$canSeePrivate  = $isOwner || $isAdminViewer;

if (!$isPublicProfile && !$canSeePrivate) {
    http_response_code(404);
    $pageTitle = 'Portofolio Privat';
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="card border-0 shadow-sm rounded-3">
        <div class="empty-state">
            <i class="bi bi-lock d-block mb-2"></i>
            <h4 class="fw-bold">Portofolio ini bersifat privat</h4>
            <p class="mb-3">Pemilik belum mengaktifkan portofolionya untuk ditampilkan secara publik.</p>
            <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-primary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Direktori
            </a>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// ---------------------------------------------------------------------------
// Ambil data prestasi, organisasi, dan pelatihan
// ---------------------------------------------------------------------------
$sqlAchievements = 'SELECT * FROM prestasi WHERE user_id = :user_id';
if (!$canSeePrivate) {
    $sqlAchievements .= ' AND status = "Terverifikasi"';
}
$sqlAchievements .= ' ORDER BY tanggal_perolehan DESC, id DESC';

$stmtAchievements = $pdo->prepare($sqlAchievements);
$stmtAchievements->execute([':user_id' => $studentId]);
$achievements = $stmtAchievements->fetchAll();

$stmtOrganisasi = $pdo->prepare(
    'SELECT * FROM organisasi WHERE user_id = :user_id ORDER BY masih_aktif DESC, periode_mulai DESC, id DESC'
);
$stmtOrganisasi->execute([':user_id' => $studentId]);
$organisasiList = $stmtOrganisasi->fetchAll();

$sqlPelatihan = 'SELECT * FROM pelatihan WHERE user_id = :user_id';
if (!$canSeePrivate) {
    $sqlPelatihan .= ' AND status = "Terverifikasi"';
}
$sqlPelatihan .= ' ORDER BY tanggal_pelaksanaan DESC, id DESC';

$stmtPelatihan = $pdo->prepare($sqlPelatihan);
$stmtPelatihan->execute([':user_id' => $studentId]);
$pelatihanList = $stmtPelatihan->fetchAll();

// Statistik
$stmtStats = $pdo->prepare(
    'SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = "Terverifikasi" THEN 1 ELSE 0 END) AS terverifikasi,
        SUM(CASE WHEN status = "Menunggu Verifikasi" THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = "Ditolak" THEN 1 ELSE 0 END) AS ditolak
     FROM prestasi
     WHERE user_id = :user_id'
);
$stmtStats->execute([':user_id' => $studentId]);
$prestasiStats = $stmtStats->fetch() ?: ['total' => 0, 'terverifikasi' => 0, 'menunggu' => 0, 'ditolak' => 0];

$totalJamPelatihan = 0;
foreach ($pelatihanList as $pelatihan) {
    $totalJamPelatihan += (int) $pelatihan['durasi_jam'];
}

// ---------------------------------------------------------------------------
// Status bookmark (hanya untuk mahasiswa yang login dan bukan pemilik)
// ---------------------------------------------------------------------------
$isBookmarked = false;
if ($viewerId > 0 && !$isAdminViewer && !$isOwner) {
    $stmtBookmark = $pdo->prepare(
        'SELECT COUNT(*) FROM bookmarks WHERE user_id = :user_id AND target_mahasiswa_id = :target LIMIT 1'
    );
    $stmtBookmark->execute([':user_id' => $viewerId, ':target' => $studentId]);
    $isBookmarked = (int) $stmtBookmark->fetchColumn() > 0;
}

$skills = array_filter(array_map('trim', explode(',', (string) ($profile['skills'] ?? ''))));

$validSocialUrl = static function (?string $url): ?string {
    $url = trim((string) $url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $url : null;
};

$linkedinUrl  = $validSocialUrl($profile['linkedin_url']);
$githubUrl    = $validSocialUrl($profile['github_url']);
$portfolioUrl = $validSocialUrl($profile['portfolio_url']);

$pageTitle = 'Portofolio ' . $profile['nama_lengkap'];
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!$isPublicProfile): ?>
    <div class="alert alert-warning shadow-sm d-flex align-items-center gap-2">
        <i class="bi bi-lock-fill"></i>
        <span>
            Portofolio ini sedang <strong>privat</strong>.
            <?= $isOwner ? 'Hanya Anda dan Admin FST yang dapat melihat halaman ini.' : 'Anda melihat halaman ini sebagai Admin FST.' ?>
        </span>
    </div>
<?php endif; ?>

<!-- ================= KARTU PROFIL ================= -->
<div class="card border-0 shadow-sm rounded-3 overflow-hidden mb-4">
    <div class="cover-gradient" style="height: 140px;"></div>
    <div class="card-body p-4">
        <div class="row g-4 align-items-start">
            <div class="col-auto">
                <img
                    src="<?= profilePhotoUrl($profile['foto_profil']) ?>"
                    alt="Foto <?= sanitize($profile['nama_lengkap']) ?>"
                    class="avatar-circle avatar-frame"
                    width="132"
                    height="132"
                    style="margin-top: -5rem;"
                >
            </div>

            <div class="col min-w-0">
                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                    <div class="min-w-0">
                        <h1 class="h3 fw-bold mb-1"><?= sanitize($profile['nama_lengkap']) ?></h1>
                        <div class="text-muted mb-2">
                            <i class="bi bi-hash me-1"></i><?= sanitize($profile['nim']) ?>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                                <?= sanitize($profile['prodi']) ?>
                            </span>
                            <span class="badge bg-light text-dark border">
                                Angkatan <?= sanitize((string) $profile['angkatan']) ?>
                            </span>
                            <?php if ($isPublicProfile): ?>
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                    <i class="bi bi-globe2 me-1"></i>Portofolio Publik
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                                    <i class="bi bi-lock me-1"></i>Privat
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 align-items-start">
                        <?php if ($isOwner): ?>
                            <a href="<?= BASE_URL ?>mahasiswa/profil.php" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-pencil-square me-1"></i>Edit Profil
                            </a>
                        <?php endif; ?>

                        <?php if ($viewerId > 0 && !$isAdminViewer && !$isOwner): ?>
                            <form action="<?= BASE_URL ?>actions/bookmark_proses.php" method="POST" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token'] ?? '') ?>">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="target_mahasiswa_id" value="<?= (int) $studentId ?>">
                                <button type="submit" class="btn btn-sm <?= $isBookmarked ? 'btn-warning' : 'btn-outline-warning' ?>">
                                    <i class="bi <?= $isBookmarked ? 'bi-bookmark-fill' : 'bi-bookmark' ?> me-1"></i>
                                    <?= $isBookmarked ? 'Tersimpan' : 'Simpan' ?>
                                </button>
                            </form>
                        <?php endif; ?>

                        <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-arrow-left me-1"></i>Direktori
                        </a>
                    </div>
                </div>

                <?php if (!empty($profile['bio'])): ?>
                    <p class="text-secondary mt-3 mb-3"><?= nl2br(sanitize($profile['bio'])) ?></p>
                <?php endif; ?>

                <?php if (!empty($skills)): ?>
                    <div class="mb-1">
                        <?php foreach ($skills as $skill): ?>
                            <span class="skill-chip"><?= sanitize($skill) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="mailto:<?= sanitize($profile['email']) ?>" class="btn btn-light border btn-sm">
                        <i class="bi bi-envelope me-1 text-primary"></i><?= sanitize($profile['email']) ?>
                    </a>
                    <?php if (!empty($profile['no_hp'])): ?>
                        <a href="tel:<?= sanitize(preg_replace('/[^0-9+]/', '', $profile['no_hp'])) ?>" class="btn btn-light border btn-sm">
                            <i class="bi bi-telephone me-1 text-primary"></i><?= sanitize($profile['no_hp']) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($linkedinUrl !== null): ?>
                        <a href="<?= sanitize($linkedinUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-light border btn-sm">
                            <i class="bi bi-linkedin me-1 text-primary"></i>LinkedIn
                        </a>
                    <?php endif; ?>
                    <?php if ($githubUrl !== null): ?>
                        <a href="<?= sanitize($githubUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-light border btn-sm">
                            <i class="bi bi-github me-1"></i>GitHub
                        </a>
                    <?php endif; ?>
                    <?php if ($portfolioUrl !== null): ?>
                        <a href="<?= sanitize($portfolioUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-light border btn-sm">
                            <i class="bi bi-globe me-1 text-primary"></i>Website
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ================= STATISTIK ================= -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-trophy"></i></div>
                <div>
                    <div class="h4 fw-bold mb-0"><?= (int) $prestasiStats['terverifikasi'] ?></div>
                    <div class="text-muted small">Prestasi Terverifikasi</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-diagram-3"></i></div>
                <div>
                    <div class="h4 fw-bold mb-0"><?= count($organisasiList) ?></div>
                    <div class="text-muted small">Organisasi</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-award"></i></div>
                <div>
                    <div class="h4 fw-bold mb-0"><?= count($pelatihanList) ?></div>
                    <div class="text-muted small">Pelatihan</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-info-subtle text-info-emphasis"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="h4 fw-bold mb-0"><?= number_format($totalJamPelatihan, 0, ',', '.') ?></div>
                    <div class="text-muted small">Jam Pelatihan</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($isOwner && (int) $prestasiStats['total'] > 0): ?>
    <?php
    $verifiedPercent = (int) round(((int) $prestasiStats['terverifikasi'] / max(1, (int) $prestasiStats['total'])) * 100);
    ?>
    <div class="card border-0 shadow-sm rounded-3 mb-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-patch-check me-1 text-primary"></i>Progres Verifikasi Prestasi</h2>
                <span class="fw-semibold small"><?= $verifiedPercent ?>%</span>
            </div>
            <div class="progress" style="height: 10px;" role="progressbar" aria-valuenow="<?= $verifiedPercent ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar bg-success" style="width: <?= $verifiedPercent ?>%;"></div>
            </div>
            <div class="d-flex flex-wrap gap-3 mt-3 small text-muted">
                <span><i class="bi bi-check-circle text-success me-1"></i><?= (int) $prestasiStats['terverifikasi'] ?> terverifikasi</span>
                <span><i class="bi bi-hourglass-split text-warning me-1"></i><?= (int) $prestasiStats['menunggu'] ?> menunggu</span>
                <span><i class="bi bi-x-circle text-danger me-1"></i><?= (int) $prestasiStats['ditolak'] ?> ditolak</span>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ================= TAB KONTEN ================= -->
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white border-bottom pt-3 px-3 px-md-4">
        <ul class="nav nav-tabs card-header-tabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active fw-semibold" id="tab-prestasi-tab" data-bs-toggle="tab" data-bs-target="#tab-prestasi" type="button" role="tab" aria-controls="tab-prestasi" aria-selected="true">
                    <i class="bi bi-trophy me-1"></i>Prestasi
                    <span class="badge bg-primary-subtle text-primary-emphasis ms-1"><?= count($achievements) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="tab-organisasi-tab" data-bs-toggle="tab" data-bs-target="#tab-organisasi" type="button" role="tab" aria-controls="tab-organisasi" aria-selected="false">
                    <i class="bi bi-diagram-3 me-1"></i>Organisasi
                    <span class="badge bg-success-subtle text-success-emphasis ms-1"><?= count($organisasiList) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="tab-pelatihan-tab" data-bs-toggle="tab" data-bs-target="#tab-pelatihan" type="button" role="tab" aria-controls="tab-pelatihan" aria-selected="false">
                    <i class="bi bi-award me-1"></i>Pelatihan
                    <span class="badge bg-warning-subtle text-warning-emphasis ms-1"><?= count($pelatihanList) ?></span>
                </button>
            </li>
        </ul>
    </div>

    <div class="card-body p-3 p-md-4">
        <div class="tab-content">
            <!-- ---------- Prestasi ---------- -->
            <div class="tab-pane fade show active" id="tab-prestasi" role="tabpanel" aria-labelledby="tab-prestasi-tab" tabindex="0">
                <?php if (empty($achievements)): ?>
                    <div class="empty-state">
                        <i class="bi bi-trophy d-block mb-2"></i>
                        <p class="mb-0">Belum ada prestasi yang ditampilkan.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($achievements as $achievement): ?>
                            <div class="col-12">
                                <div class="border rounded-3 p-3 p-md-4">
                                    <div class="d-flex flex-column flex-md-row justify-content-between gap-2">
                                        <div class="min-w-0">
                                            <div class="d-flex flex-wrap gap-2 mb-2">
                                                <span class="badge <?= categoryBadgeClass($achievement['kategori']) ?>">
                                                    <?= sanitize($achievement['kategori']) ?>
                                                </span>
                                                <span class="badge bg-light text-dark border"><?= sanitize($achievement['tingkat']) ?></span>
                                                <?php if ($canSeePrivate || $achievement['status'] === 'Terverifikasi'): ?>
                                                    <?= verificationBadge($achievement['status']) ?>
                                                <?php endif; ?>
                                            </div>

                                            <h3 class="h6 fw-bold mb-1"><?= sanitize($achievement['judul']) ?></h3>

                                            <div class="text-muted small mb-2">
                                                <i class="bi bi-building me-1"></i><?= sanitize($achievement['penyelenggara']) ?>
                                                <span class="mx-1">&middot;</span>
                                                <i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($achievement['tanggal_perolehan'])) ?>
                                                <?php if (!empty($achievement['peringkat'])): ?>
                                                    <span class="mx-1">&middot;</span>
                                                    <span class="text-primary fw-semibold">
                                                        <i class="bi bi-award me-1"></i><?= sanitize($achievement['peringkat']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <?php if (!empty($achievement['deskripsi'])): ?>
                                                <p class="text-secondary small mb-2"><?= nl2br(sanitize($achievement['deskripsi'])) ?></p>
                                            <?php endif; ?>

                                            <?php if ($canSeePrivate && $achievement['status'] === 'Ditolak' && !empty($achievement['catatan_admin'])): ?>
                                                <div class="alert alert-danger py-2 px-3 mb-2 small">
                                                    <strong>Catatan Admin:</strong> <?= sanitize($achievement['catatan_admin']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div class="flex-shrink-0 text-md-end">
                                            <?php
                                            $certName = (string) ($achievement['file_sertifikat'] ?? '');
                                            $docName  = (string) ($achievement['foto_dokumentasi'] ?? '');
                                            $certExists = $certName !== '' && is_file(ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat' . DIRECTORY_SEPARATOR . $certName);
                                            $docExists  = $docName !== '' && is_file(ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'dokumentasi' . DIRECTORY_SEPARATOR . $docName);
                                            ?>
                                            <?php if ($certExists): ?>
                                                <a href="<?= BASE_URL ?>uploads/sertifikat/<?= rawurlencode($certName) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm mb-1">
                                                    <i class="bi bi-file-earmark-check me-1"></i>Sertifikat
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($docExists): ?>
                                                <a href="<?= BASE_URL ?>uploads/dokumentasi/<?= rawurlencode($docName) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm mb-1">
                                                    <i class="bi bi-image me-1"></i>Dokumentasi
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!$certExists && !$docExists): ?>
                                                <span class="badge bg-light text-muted border">
                                                    <i class="bi bi-paperclip me-1"></i>Dokumen tidak tersedia
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ---------- Organisasi ---------- -->
            <div class="tab-pane fade" id="tab-organisasi" role="tabpanel" aria-labelledby="tab-organisasi-tab" tabindex="0">
                <?php if (empty($organisasiList)): ?>
                    <div class="empty-state">
                        <i class="bi bi-diagram-3 d-block mb-2"></i>
                        <p class="mb-0">Belum ada pengalaman organisasi yang ditampilkan.</p>
                    </div>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($organisasiList as $organisasi): ?>
                            <div class="timeline-item">
                                <div class="d-flex flex-column flex-md-row justify-content-between gap-1">
                                    <div>
                                        <h3 class="h6 fw-bold mb-0"><?= sanitize($organisasi['nama_organisasi']) ?></h3>
                                        <div class="text-primary small fw-semibold"><?= sanitize($organisasi['jabatan']) ?></div>
                                    </div>
                                    <div class="text-muted small text-nowrap">
                                        <i class="bi bi-calendar-range me-1"></i>
                                        <?= date('M Y', strtotime($organisasi['periode_mulai'])) ?>
                                        &ndash;
                                        <?= (int) $organisasi['masih_aktif'] === 1 || empty($organisasi['periode_selesai'])
                                            ? 'Sekarang'
                                            : date('M Y', strtotime($organisasi['periode_selesai'])) ?>
                                    </div>
                                </div>
                                <?php if (!empty($organisasi['deskripsi'])): ?>
                                    <p class="text-secondary small mb-0 mt-2"><?= nl2br(sanitize($organisasi['deskripsi'])) ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ---------- Pelatihan ---------- -->
            <div class="tab-pane fade" id="tab-pelatihan" role="tabpanel" aria-labelledby="tab-pelatihan-tab" tabindex="0">
                <?php if (empty($pelatihanList)): ?>
                    <div class="empty-state">
                        <i class="bi bi-award d-block mb-2"></i>
                        <p class="mb-0">Belum ada pelatihan yang ditampilkan.</p>
                    </div>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($pelatihanList as $pelatihan): ?>
                            <div class="timeline-item">
                                <div class="d-flex flex-column flex-md-row justify-content-between gap-1">
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <h3 class="h6 fw-bold mb-0"><?= sanitize($pelatihan['nama_pelatihan']) ?></h3>
                                            <?php if ($canSeePrivate || $pelatihan['status'] === 'Terverifikasi'): ?>
                                                <?= verificationBadge($pelatihan['status']) ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-muted small">
                                            <i class="bi bi-building me-1"></i><?= sanitize($pelatihan['penyelenggara']) ?>
                                            <span class="mx-1">&middot;</span>
                                            <i class="bi bi-clock me-1"></i><?= (int) $pelatihan['durasi_jam'] ?> jam
                                        </div>
                                    </div>
                                    <div class="text-muted small text-nowrap">
                                        <i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($pelatihan['tanggal_pelaksanaan'])) ?>
                                    </div>
                                </div>
                                <?php if ($canSeePrivate && $pelatihan['status'] === 'Ditolak' && !empty($pelatihan['catatan_admin'])): ?>
                                    <div class="alert alert-danger py-2 px-3 mt-2 mb-0 small">
                                        <strong>Catatan Admin:</strong> <?= sanitize($pelatihan['catatan_admin']) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($pelatihan['deskripsi'])): ?>
                                    <p class="text-secondary small mb-2 mt-2"><?= nl2br(sanitize($pelatihan['deskripsi'])) ?></p>
                                <?php endif; ?>
                                <?php
                                $trainingCert = (string) ($pelatihan['file_sertifikat'] ?? '');
                                $trainingCertExists = $trainingCert !== ''
                                    && is_file(ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat_pelatihan' . DIRECTORY_SEPARATOR . $trainingCert);
                                ?>
                                <?php if ($trainingCertExists): ?>
                                    <a href="<?= BASE_URL ?>uploads/sertifikat_pelatihan/<?= rawurlencode($trainingCert) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-file-earmark-check me-1"></i>Sertifikat
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

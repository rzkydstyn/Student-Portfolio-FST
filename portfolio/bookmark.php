<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];

$stmtBookmarks = $pdo->prepare(
    'SELECT b.id AS bookmark_id, b.catatan, b.created_at,
            mp.user_id, mp.nim, mp.nama_lengkap, mp.prodi, mp.angkatan,
            mp.foto_profil, mp.bio, mp.skills, mp.is_public,
            (SELECT COUNT(*) FROM prestasi p
              WHERE p.user_id = mp.user_id AND p.status = "Terverifikasi") AS total_prestasi
     FROM bookmarks b
     INNER JOIN mahasiswa_profiles mp ON mp.user_id = b.target_mahasiswa_id
     WHERE b.user_id = :user_id
     ORDER BY b.created_at DESC, b.id DESC'
);
$stmtBookmarks->execute([':user_id' => $userId]);
$bookmarks = $stmtBookmarks->fetchAll();

$pageTitle = t('nav_bookmarks');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-bookmark-star me-2 text-primary"></i><?= t('nav_bookmarks') ?></h3>
        <p class="text-muted small mb-0">Portofolio mahasiswa yang Anda simpan untuk dilihat kembali.</p>
    </div>
    <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-collection me-1"></i>Jelajahi Direktori
    </a>
</div>

<?php if (empty($bookmarks)): ?>
    <div class="card border-0 shadow-sm rounded-3">
        <div class="empty-state">
            <i class="bi bi-bookmark d-block mb-2"></i>
            <h5 class="fw-bold">Belum ada bookmark</h5>
            <p class="mb-3">Simpan portofolio mahasiswa yang menarik agar mudah ditemukan kembali.</p>
            <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-primary btn-sm">
                <i class="bi bi-search me-1"></i>Cari Portofolio
            </a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 g-md-4">
        <?php foreach ($bookmarks as $bookmark): ?>
            <?php
            $skills = array_filter(array_map('trim', explode(',', (string) ($bookmark['skills'] ?? ''))));
            $isPublic = (int) $bookmark['is_public'] === 1;
            ?>
            <div class="col-sm-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm portfolio-card overflow-hidden">
                    <div class="cover-gradient alt-2"></div>
                    <div class="card-body p-4 pt-0 d-flex flex-column">
                        <div class="d-flex align-items-end gap-3 mb-3" style="margin-top: -2.25rem;">
                            <img
                                src="<?= profilePhotoUrl($bookmark['foto_profil']) ?>"
                                alt="Foto <?= sanitize($bookmark['nama_lengkap']) ?>"
                                class="avatar-circle avatar-frame flex-shrink-0"
                                width="84"
                                height="84"
                            >
                            <div class="min-w-0 pb-1">
                                <h4 class="h6 fw-bold mb-0 text-truncate"><?= sanitize($bookmark['nama_lengkap']) ?></h4>
                                <div class="text-muted small text-truncate"><?= sanitize($bookmark['nim']) ?></div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                                <?= sanitize($bookmark['prodi']) ?>
                            </span>
                            <span class="badge bg-light text-dark border">
                                Angkatan <?= sanitize((string) $bookmark['angkatan']) ?>
                            </span>
                            <?php if ($isPublic): ?>
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                    <i class="bi bi-globe2 me-1"></i>Publik
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                                    <i class="bi bi-lock me-1"></i>Privat
                                </span>
                            <?php endif; ?>
                        </div>

                        <p class="text-muted small mb-2 text-truncate-2">
                            <?= sanitize($bookmark['bio'] ?? '') !== '' ? sanitize($bookmark['bio']) : 'Belum menambahkan bio singkat.' ?>
                        </p>

                        <div class="d-flex align-items-center gap-1 text-muted small mb-3">
                            <i class="bi bi-trophy text-primary me-1"></i>
                            <?= (int) $bookmark['total_prestasi'] ?> prestasi terverifikasi
                        </div>

                        <?php if (!empty($skills)): ?>
                            <div class="mb-3">
                                <?php foreach (array_slice($skills, 0, 2) as $skill): ?>
                                    <span class="skill-chip"><?= sanitize($skill) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="mt-auto d-flex gap-2">
                            <?php if ($isPublic): ?>
                                <a href="<?= BASE_URL ?>portfolio/detail.php?id=<?= (int) $bookmark['user_id'] ?>"
                                   class="btn btn-primary btn-sm flex-grow-1">
                                    <i class="bi bi-eye me-1"></i>Lihat
                                </a>
                            <?php else: ?>
                                <button type="button" class="btn btn-secondary btn-sm flex-grow-1" disabled
                                        title="Portofolio sedang privat">
                                    <i class="bi bi-lock me-1"></i>Privat
                                </button>
                            <?php endif; ?>
                            <form action="<?= BASE_URL ?>actions/bookmark_proses.php" method="POST"
                                  onsubmit="return confirm('Hapus portofolio ini dari bookmark?');">
                                <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="target_mahasiswa_id" value="<?= (int) $bookmark['user_id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus bookmark">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>

                        <div class="text-muted mt-2" style="font-size: 0.72rem;">
                            <i class="bi bi-clock me-1"></i>Disimpan <?= date('d M Y', strtotime($bookmark['created_at'])) ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

// ---------------------------------------------------------------------------
// Parameter pencarian, filter, pengurutan, dan pagination
// ---------------------------------------------------------------------------
$search = trim((string) ($_GET['q'] ?? ''));
$prodi  = trim((string) ($_GET['prodi'] ?? ''));
$sort   = trim((string) ($_GET['sort'] ?? 'terbaru'));
$page   = max(1, (int) ($_GET['page'] ?? 1));

$allowedSorts = ['terbaru', 'nama', 'prestasi', 'angkatan'];
if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'terbaru';
}

$perPage = 9;
$offset  = ($page - 1) * $perPage;

$whereClauses = ['mp.is_public = 1'];
$params = [];

if ($search !== '') {
    $whereClauses[] = '(mp.nama_lengkap LIKE :q1 OR mp.nim LIKE :q2 OR mp.prodi LIKE :q3 OR mp.skills LIKE :q4)';
    $searchLike = '%' . $search . '%';
    $params[':q1'] = $searchLike;
    $params[':q2'] = $searchLike;
    $params[':q3'] = $searchLike;
    $params[':q4'] = $searchLike;
}

$prodiOptions = $pdo
    ->query('SELECT DISTINCT prodi FROM mahasiswa_profiles WHERE is_public = 1 ORDER BY prodi ASC')
    ->fetchAll(PDO::FETCH_COLUMN);

if ($prodi !== '' && in_array($prodi, $prodiOptions, true)) {
    $whereClauses[] = 'mp.prodi = :prodi';
    $params[':prodi'] = $prodi;
} elseif ($prodi !== '') {
    $prodi = '';
}

$whereSql = implode(' AND ', $whereClauses);

// ---------------------------------------------------------------------------
// Total data untuk pagination
// ---------------------------------------------------------------------------
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM mahasiswa_profiles mp WHERE {$whereSql}");
$stmtCount->execute($params);
$totalRows  = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));

if ($page > $totalPages) {
    $page   = $totalPages;
    $offset = ($page - 1) * $perPage;
}

// ---------------------------------------------------------------------------
// Daftar mahasiswa
// ---------------------------------------------------------------------------
$orderBy = match ($sort) {
    'nama'     => 'mp.nama_lengkap ASC',
    'prestasi' => 'total_prestasi DESC, mp.nama_lengkap ASC',
    'angkatan' => 'mp.angkatan DESC, mp.nama_lengkap ASC',
    default    => 'mp.updated_at DESC, mp.user_id DESC',
};

$sqlList = "SELECT mp.user_id, mp.nim, mp.nama_lengkap, mp.prodi, mp.angkatan,
                   mp.foto_profil, mp.bio, mp.skills,
                   (SELECT COUNT(*) FROM prestasi p
                     WHERE p.user_id = mp.user_id AND p.status = 'Terverifikasi') AS total_prestasi,
                   (SELECT COUNT(*) FROM organisasi o
                     WHERE o.user_id = mp.user_id) AS total_organisasi,
                   (SELECT COUNT(*) FROM pelatihan pl
                     WHERE pl.user_id = mp.user_id AND pl.status = 'Terverifikasi') AS total_pelatihan
            FROM mahasiswa_profiles mp
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT :limit OFFSET :offset";

$stmtList = $pdo->prepare($sqlList);
foreach ($params as $key => $value) {
    $stmtList->bindValue($key, $value);
}
$stmtList->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtList->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtList->execute();
$students = $stmtList->fetchAll();

$pageTitle = t('nav_portfolio');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-collection me-2 text-primary"></i><?= t('nav_portfolio') ?></h3>
        <p class="text-muted small mb-0">
            Jelajahi portofolio digital mahasiswa Fakultas Sains dan Teknologi.
        </p>
    </div>
    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle px-3 py-2">
        <i class="bi bi-people me-1"></i><?= number_format($totalRows, 0, ',', '.') ?> mahasiswa
    </span>
</div>

<!-- Filter & Pencarian -->
<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-body p-3 p-md-4">
        <form method="GET" action="<?= BASE_URL ?>portfolio/index.php" class="row g-2 align-items-end">
            <div class="col-12 col-md-5 col-lg-4">
                <label for="q" class="form-label fw-semibold small mb-1">Cari Mahasiswa</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input
                        type="text"
                        class="form-control"
                        id="q"
                        name="q"
                        value="<?= sanitize($search) ?>"
                        placeholder="Nama, NIM, prodi, atau keahlian..."
                    >
                </div>
            </div>

            <div class="col-6 col-md-3 col-lg-2">
                <label for="prodi" class="form-label fw-semibold small mb-1">Program Studi</label>
                <select class="form-select" id="prodi" name="prodi">
                    <option value="">Semua Prodi</option>
                    <?php foreach ($prodiOptions as $prodiOption): ?>
                        <option value="<?= sanitize($prodiOption) ?>" <?= $prodi === $prodiOption ? 'selected' : '' ?>>
                            <?= sanitize($prodiOption) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2 col-lg-2">
                <label for="sort" class="form-label fw-semibold small mb-1">Urutkan</label>
                <select class="form-select" id="sort" name="sort">
                    <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
                    <option value="nama" <?= $sort === 'nama' ? 'selected' : '' ?>>Nama A-Z</option>
                    <option value="prestasi" <?= $sort === 'prestasi' ? 'selected' : '' ?>>Prestasi Terbanyak</option>
                    <option value="angkatan" <?= $sort === 'angkatan' ? 'selected' : '' ?>>Angkatan Terbaru</option>
                </select>
            </div>

            <div class="col-12 col-md-2 col-lg-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">
                    <i class="bi bi-funnel me-1"></i>Terapkan
                </button>
                <?php if ($search !== '' || $prodi !== '' || $sort !== 'terbaru'): ?>
                    <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-outline-secondary" title="Reset filter">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Hasil -->
<?php if (empty($students)): ?>
    <div class="card border-0 shadow-sm rounded-3">
        <div class="empty-state">
            <i class="bi bi-search d-block mb-2"></i>
            <h5 class="fw-bold">Tidak ada portofolio yang cocok</h5>
            <p class="mb-3">Coba ubah kata kunci atau filter program studi.</p>
            <a href="<?= BASE_URL ?>portfolio/index.php" class="btn btn-outline-primary btn-sm">Tampilkan Semua</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 g-md-4">
        <?php
        $altClasses = ['', 'alt-1', 'alt-2', 'alt-3', 'alt-4'];
        foreach ($students as $index => $student):
            $skills = array_filter(array_map('trim', explode(',', (string) ($student['skills'] ?? ''))));
            ?>
            <div class="col-sm-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm portfolio-card overflow-hidden">
                    <div class="cover-gradient <?= $altClasses[$index % count($altClasses)] ?>"></div>
                    <div class="card-body p-4 pt-0 d-flex flex-column">
                        <div class="d-flex align-items-end gap-3 mb-3" style="margin-top: -2.25rem;">
                            <img
                                src="<?= profilePhotoUrl($student['foto_profil']) ?>"
                                alt="Foto <?= sanitize($student['nama_lengkap']) ?>"
                                class="avatar-circle avatar-frame flex-shrink-0"
                                width="84"
                                height="84"
                            >
                            <div class="min-w-0 pb-1">
                                <h4 class="h6 fw-bold mb-0 text-truncate"><?= sanitize($student['nama_lengkap']) ?></h4>
                                <div class="text-muted small text-truncate"><?= sanitize($student['nim']) ?></div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                                <?= sanitize($student['prodi']) ?>
                            </span>
                            <span class="badge bg-light text-dark border">
                                Angkatan <?= sanitize((string) $student['angkatan']) ?>
                            </span>
                        </div>

                        <p class="text-muted small mb-3 text-truncate-2">
                            <?= sanitize($student['bio'] ?? '') !== '' ? sanitize($student['bio']) : 'Belum menambahkan bio singkat.' ?>
                        </p>

                        <div class="row text-center g-2 mb-3">
                            <div class="col-4">
                                <div class="border rounded-3 py-2">
                                    <div class="fw-bold text-primary"><?= (int) $student['total_prestasi'] ?></div>
                                    <div class="text-muted" style="font-size: 0.72rem;">Prestasi</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="border rounded-3 py-2">
                                    <div class="fw-bold text-success"><?= (int) $student['total_organisasi'] ?></div>
                                    <div class="text-muted" style="font-size: 0.72rem;">Organisasi</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="border rounded-3 py-2">
                                    <div class="fw-bold text-warning-emphasis"><?= (int) $student['total_pelatihan'] ?></div>
                                    <div class="text-muted" style="font-size: 0.72rem;">Pelatihan</div>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($skills)): ?>
                            <div class="mb-3">
                                <?php foreach (array_slice($skills, 0, 3) as $skill): ?>
                                    <span class="skill-chip"><?= sanitize($skill) ?></span>
                                <?php endforeach; ?>
                                <?php if (count($skills) > 3): ?>
                                    <span class="skill-chip">+<?= count($skills) - 3 ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <a href="<?= BASE_URL ?>portfolio/detail.php?id=<?= (int) $student['user_id'] ?>"
                           class="btn btn-primary btn-sm w-100 mt-auto">
                            <i class="bi bi-eye me-1"></i>Lihat Portofolio
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <nav class="mt-4" aria-label="Navigasi halaman direktori">
            <ul class="pagination justify-content-center mb-0">
                <?php
                $baseQuery = ['q' => $search, 'prodi' => $prodi, 'sort' => $sort];
                ?>
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= sanitize(http_build_query(array_merge($baseQuery, ['page' => $page - 1]))) ?>">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                </li>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                        <a class="page-link" href="?<?= sanitize(http_build_query(array_merge($baseQuery, ['page' => $p]))) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= sanitize(http_build_query(array_merge($baseQuery, ['page' => $page + 1]))) ?>">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

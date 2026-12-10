<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$kategoriList = [
    'Akademik',
    'Nonakademik',
    'Penelitian',
    'Kompetisi',
    'Organisasi',
    'Pelatihan',
    'Pengabdian Masyarakat',
];

$statusList = [
    'Menunggu Verifikasi',
    'Terverifikasi',
    'Ditolak',
];

$prodiList = $pdo->query(
    'SELECT DISTINCT prodi FROM mahasiswa_profiles ORDER BY prodi ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$tahunList = $pdo->query(
    'SELECT DISTINCT YEAR(tanggal_perolehan) AS tahun
     FROM prestasi
     WHERE tanggal_perolehan IS NOT NULL
     ORDER BY tahun DESC'
)->fetchAll(PDO::FETCH_COLUMN);

// -------------------------------------------------------------------------
// Parameter filter
// -------------------------------------------------------------------------
$statusFilter = isset($_GET['status'])
    ? trim((string) $_GET['status'])
    : 'Menunggu Verifikasi';

if ($statusFilter !== '' && !in_array($statusFilter, $statusList, true)) {
    $statusFilter = '';
}

$kategoriFilter = trim((string) ($_GET['kategori'] ?? ''));
if ($kategoriFilter !== '' && !in_array($kategoriFilter, $kategoriList, true)) {
    $kategoriFilter = '';
}

$prodiFilter = trim((string) ($_GET['prodi'] ?? ''));
if ($prodiFilter !== '' && !in_array($prodiFilter, $prodiList, true)) {
    $prodiFilter = '';
}

$tahunFilter = trim((string) ($_GET['tahun'] ?? ''));
$tahunInt = ctype_digit($tahunFilter) ? (int) $tahunFilter : 0;
if ($tahunInt < 2000 || $tahunInt > (int) date('Y')) {
    $tahunInt = 0;
    $tahunFilter = '';
}

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// -------------------------------------------------------------------------
// Susun kondisi WHERE
// -------------------------------------------------------------------------
$whereClauses = ['1 = 1'];
$params = [];

if ($statusFilter !== '') {
    $whereClauses[] = 'p.status = :status';
    $params[':status'] = $statusFilter;
}

if ($kategoriFilter !== '') {
    $whereClauses[] = 'p.kategori = :kategori';
    $params[':kategori'] = $kategoriFilter;
}

if ($prodiFilter !== '') {
    $whereClauses[] = 'mp.prodi = :prodi';
    $params[':prodi'] = $prodiFilter;
}

if ($tahunInt > 0) {
    $whereClauses[] = 'YEAR(p.tanggal_perolehan) = :tahun';
    $params[':tahun'] = $tahunInt;
}

if ($search !== '') {
    $whereClauses[] = '(mp.nama_lengkap LIKE :q_nama OR mp.nim LIKE :q_nim OR p.judul LIKE :q_judul)';
    $searchLike = '%' . $search . '%';
    $params[':q_nama'] = $searchLike;
    $params[':q_nim'] = $searchLike;
    $params[':q_judul'] = $searchLike;
}

$whereSql = implode(' AND ', $whereClauses);

$fromSql = 'FROM prestasi p
            INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
            INNER JOIN users u ON u.id = p.user_id';

// Hitung total data
$stmtCount = $pdo->prepare("SELECT COUNT(*) {$fromSql} WHERE {$whereSql}");
$stmtCount->execute($params);
$totalRows = (int) $stmtCount->fetchColumn();

$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

// Ambil data halaman aktif
$stmtList = $pdo->prepare(
    "SELECT
        p.*,
        mp.nim,
        mp.nama_lengkap,
        mp.prodi,
        mp.angkatan,
        mp.foto_profil,
        u.email
     {$fromSql}
     WHERE {$whereSql}
     ORDER BY FIELD(p.status, 'Menunggu Verifikasi', 'Terverifikasi', 'Ditolak'),
              p.tanggal_perolehan DESC,
              p.id DESC
     LIMIT :limit OFFSET :offset"
);

foreach ($params as $key => $value) {
    $stmtList->bindValue($key, $value);
}
$stmtList->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtList->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtList->execute();
$prestasiList = $stmtList->fetchAll();

// Jumlah global yang menunggu verifikasi (untuk badge)
$totalMenunggu = (int) $pdo->query(
    "SELECT COUNT(*) FROM prestasi WHERE status = 'Menunggu Verifikasi'"
)->fetchColumn();

// -------------------------------------------------------------------------
// Helper
// -------------------------------------------------------------------------
/**
 * Menghasilkan URL halaman verifikasi dengan filter yang sedang aktif.
 *
 * @param array<string, string|int> $filter
 */
function buildVerifikasiUrl(array $filter, int $page = 1): string
{
    $query = array_filter(
        $filter,
        static function ($value): bool {
            return $value !== '' && $value !== null;
        }
    );

    if ($page > 1) {
        $query['page'] = $page;
    }

    $queryString = http_build_query($query);

    return $queryString === ''
        ? 'admin/verifikasi.php'
        : 'admin/verifikasi.php?' . $queryString;
}

/**
 * Menyusun metadata pratinjau dokumen.
 *
 * @return array{url: string, type: string, name: string, exists: bool, extension: string}|null
 */
function buildDocumentPreview(?string $filename, string $folder): ?array
{
    $filename = (string) $filename;
    if ($filename === '') {
        return null;
    }

    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $type = 'other';
    if ($extension === 'pdf') {
        $type = 'pdf';
    } elseif (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
        $type = 'image';
    }

    $fullPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . $filename;

    return [
        'url'       => BASE_URL . 'uploads/' . $folder . '/' . rawurlencode($filename),
        'type'      => $type,
        'name'      => $filename,
        'exists'    => is_file($fullPath),
        'extension' => $extension,
    ];
}

/**
 * Mengembalikan URL foto profil jika tersedia.
 */
function verifikasiAvatarUrl(?string $foto): ?string
{
    $foto = (string) $foto;
    if ($foto === '' || $foto === 'default-avatar.png') {
        return null;
    }

    $path = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'profil' . DIRECTORY_SEPARATOR . $foto;
    if (!is_file($path)) {
        return null;
    }

    return BASE_URL . 'uploads/profil/' . rawurlencode($foto);
}

$filterParams = [
    'status'   => $statusFilter,
    'kategori' => $kategoriFilter,
    'prodi'    => $prodiFilter,
    'tahun'    => $tahunFilter,
    'q'        => $search,
];

$returnUrl = buildVerifikasiUrl($filterParams, $page);

$pageTitle = 'Verifikasi Prestasi';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1">
            <i class="bi bi-patch-check-fill me-2 text-primary"></i>Verifikasi Dokumen Prestasi
        </h3>
        <p class="text-muted small mb-0">
            Tinjau dokumen bukti prestasi mahasiswa, lalu ubah statusnya menjadi terverifikasi atau tolak dengan catatan yang jelas.
        </p>
    </div>
    <div class="text-md-end">
        <span class="badge bg-warning text-dark px-3 py-2">
            <i class="bi bi-hourglass-split me-1"></i><?= $totalMenunggu ?> menunggu verifikasi
        </span>
    </div>
</div>

<!-- Filter -->
<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-header bg-white border-bottom py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-funnel me-2 text-primary"></i>Filter Data</h6>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= BASE_URL ?>admin/verifikasi.php" class="row g-3 align-items-end">
            <div class="col-lg-3 col-md-6">
                <label for="filter-q" class="form-label small fw-semibold">Cari Nama / NIM / Judul</label>
                <input
                    type="text"
                    class="form-control form-control-sm"
                    id="filter-q"
                    name="q"
                    value="<?= sanitize($search) ?>"
                    placeholder="Contoh: Ahmad atau 112209..."
                    maxlength="100"
                >
            </div>

            <div class="col-lg-2 col-md-6">
                <label for="filter-status" class="form-label small fw-semibold">Status</label>
                <select class="form-select form-select-sm" id="filter-status" name="status">
                    <option value="">Semua Status</option>
                    <?php foreach ($statusList as $status): ?>
                        <option value="<?= sanitize($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= sanitize($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-2 col-md-6">
                <label for="filter-kategori" class="form-label small fw-semibold">Kategori</label>
                <select class="form-select form-select-sm" id="filter-kategori" name="kategori">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($kategoriList as $kategori): ?>
                        <option value="<?= sanitize($kategori) ?>" <?= $kategoriFilter === $kategori ? 'selected' : '' ?>>
                            <?= sanitize($kategori) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-2 col-md-6">
                <label for="filter-prodi" class="form-label small fw-semibold">Program Studi</label>
                <select class="form-select form-select-sm" id="filter-prodi" name="prodi">
                    <option value="">Semua Prodi</option>
                    <?php foreach ($prodiList as $prodi): ?>
                        <option value="<?= sanitize((string) $prodi) ?>" <?= $prodiFilter === (string) $prodi ? 'selected' : '' ?>>
                            <?= sanitize((string) $prodi) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-1 col-md-6">
                <label for="filter-tahun" class="form-label small fw-semibold">Tahun</label>
                <select class="form-select form-select-sm" id="filter-tahun" name="tahun">
                    <option value="">Semua</option>
                    <?php foreach ($tahunList as $tahun): ?>
                        <option value="<?= (int) $tahun ?>" <?= $tahunInt === (int) $tahun ? 'selected' : '' ?>>
                            <?= (int) $tahun ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-2 col-md-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="bi bi-search me-1"></i>Terapkan
                </button>
                <a href="<?= BASE_URL ?>admin/verifikasi.php" class="btn btn-outline-secondary btn-sm" title="Reset filter">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Data -->
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0">
            <i class="bi bi-table me-2 text-primary"></i>Daftar Pengajuan
            <span class="badge bg-light text-dark border ms-1"><?= $totalRows ?></span>
        </h6>
        <span class="small text-muted">Halaman <?= $page ?> dari <?= $totalPages ?></span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($prestasiList)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                <p class="mb-1 fw-semibold">Tidak ada data yang sesuai filter.</p>
                <p class="small mb-0">Coba ubah status, kategori, program studi, tahun, atau kata kunci pencarian.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th class="ps-4">Mahasiswa</th>
                            <th style="min-width: 230px;">Prestasi</th>
                            <th>Kategori / Tingkat</th>
                            <th>Tanggal</th>
                            <th>Dokumen</th>
                            <th>Status</th>
                            <th class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php foreach ($prestasiList as $item): ?>
                            <?php
                            $sertifikat = buildDocumentPreview($item['file_sertifikat'] ?? null, 'sertifikat');
                            $dokumentasi = buildDocumentPreview($item['foto_dokumentasi'] ?? null, 'dokumentasi');
                            $avatarUrl = verifikasiAvatarUrl($item['foto_profil'] ?? null);
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if ($avatarUrl !== null): ?>
                                            <img
                                                src="<?= sanitize($avatarUrl) ?>"
                                                alt="Foto <?= sanitize($item['nama_lengkap']) ?>"
                                                class="rounded-circle object-fit-cover"
                                                width="40"
                                                height="40"
                                            >
                                        <?php else: ?>
                                            <span class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 40px; height: 40px;">
                                                <i class="bi bi-person-fill"></i>
                                            </span>
                                        <?php endif; ?>
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-dark text-truncate" style="max-width: 190px;">
                                                <?= sanitize($item['nama_lengkap']) ?>
                                            </div>
                                            <div class="text-muted"><?= sanitize($item['nim']) ?></div>
                                            <div class="text-muted"><?= sanitize($item['prodi']) ?></div>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <div class="fw-semibold text-dark"><?= sanitize($item['judul']) ?></div>
                                    <?php if (!empty($item['peringkat'])): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle mt-1">
                                            <?= sanitize($item['peringkat']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <div class="text-muted mt-1">
                                        <i class="bi bi-building me-1"></i><?= sanitize($item['penyelenggara']) ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="badge bg-light text-dark border"><?= sanitize($item['kategori']) ?></span>
                                    <div class="text-muted mt-1"><?= sanitize($item['tingkat']) ?></div>
                                </td>

                                <td class="text-nowrap">
                                    <?= date('d M Y', strtotime((string) $item['tanggal_perolehan'])) ?>
                                </td>

                                <td>
                                    <div class="d-flex flex-column gap-1">
                                        <?php if ($sertifikat !== null): ?>
                                            <button
                                                type="button"
                                                class="btn btn-outline-primary btn-sm py-0 px-2 text-start"
                                                data-bs-toggle="modal"
                                                data-bs-target="#previewModal"
                                                data-doc-url="<?= sanitize($sertifikat['url']) ?>"
                                                data-doc-type="<?= sanitize($sertifikat['type']) ?>"
                                                data-doc-name="<?= sanitize($sertifikat['name']) ?>"
                                                data-doc-title="Sertifikat - <?= sanitize($item['judul']) ?>"
                                            >
                                                <i class="bi bi-file-earmark-check me-1"></i>Sertifikat
                                                <?php if (!$sertifikat['exists']): ?>
                                                    <i class="bi bi-exclamation-triangle text-warning ms-1" title="Berkas tidak ditemukan di server"></i>
                                                <?php endif; ?>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($dokumentasi !== null): ?>
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm py-0 px-2 text-start"
                                                data-bs-toggle="modal"
                                                data-bs-target="#previewModal"
                                                data-doc-url="<?= sanitize($dokumentasi['url']) ?>"
                                                data-doc-type="<?= sanitize($dokumentasi['type']) ?>"
                                                data-doc-name="<?= sanitize($dokumentasi['name']) ?>"
                                                data-doc-title="Dokumentasi - <?= sanitize($item['judul']) ?>"
                                            >
                                                <i class="bi bi-image me-1"></i>Dokumentasi
                                                <?php if (!$dokumentasi['exists']): ?>
                                                    <i class="bi bi-exclamation-triangle text-warning ms-1" title="Berkas tidak ditemukan di server"></i>
                                                <?php endif; ?>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($sertifikat === null && $dokumentasi === null): ?>
                                            <span class="text-muted">Tidak ada berkas</span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td style="min-width: 150px;">
                                    <?= verificationBadge($item['status'], 'px-2 py-1') ?>
                                    <?php if (!empty($item['catatan_admin'])): ?>
                                        <div class="text-muted mt-1" style="font-size: 0.75rem;">
                                            <i class="bi bi-chat-left-text me-1"></i><?= sanitize($item['catatan_admin']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($item['verified_at'])): ?>
                                        <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                            <i class="bi bi-clock-history me-1"></i><?= date('d M Y, H:i', strtotime((string) $item['verified_at'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end pe-4 text-nowrap">
                                    <a
                                        href="<?= BASE_URL ?>portfolio/detail.php?id=<?= (int) $item['user_id'] ?>"
                                        class="btn btn-outline-secondary btn-sm"
                                        title="Lihat portofolio mahasiswa"
                                    >
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <button
                                        type="button"
                                        class="btn btn-primary btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#verifyModal"
                                        data-intent="verify"
                                        data-id="<?= (int) $item['id'] ?>"
                                        data-judul="<?= sanitize($item['judul']) ?>"
                                        data-mahasiswa="<?= sanitize($item['nama_lengkap'] . ' (' . $item['nim'] . ')') ?>"
                                        data-status="<?= sanitize($item['status']) ?>"
                                        data-catatan="<?= sanitize((string) ($item['catatan_admin'] ?? '')) ?>"
                                    >
                                        <i class="bi bi-shield-check me-1"></i>Verifikasi
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#verifyModal"
                                        data-intent="reject"
                                        data-id="<?= (int) $item['id'] ?>"
                                        data-judul="<?= sanitize($item['judul']) ?>"
                                        data-mahasiswa="<?= sanitize($item['nama_lengkap'] . ' (' . $item['nim'] . ')') ?>"
                                        data-status="<?= sanitize($item['status']) ?>"
                                        data-catatan="<?= sanitize((string) ($item['catatan_admin'] ?? '')) ?>"
                                    >
                                        <i class="bi bi-x-octagon me-1"></i>Tolak
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white border-top py-3">
            <nav aria-label="Navigasi halaman verifikasi">
                <ul class="pagination pagination-sm justify-content-center mb-0">
                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= BASE_URL . buildVerifikasiUrl($filterParams, max(1, $page - 1)) ?>">&laquo;</a>
                    </li>

                    <?php if ($startPage > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= BASE_URL . buildVerifikasiUrl($filterParams, 1) ?>">1</a>
                        </li>
                        <?php if ($startPage > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= BASE_URL . buildVerifikasiUrl($filterParams, $p) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= BASE_URL . buildVerifikasiUrl($filterParams, $totalPages) ?>"><?= $totalPages ?></a>
                        </li>
                    <?php endif; ?>

                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= BASE_URL . buildVerifikasiUrl($filterParams, min($totalPages, $page + 1)) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Pratinjau Dokumen -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="previewModalLabel">
                    <i class="bi bi-file-earmark-medical me-2 text-primary"></i>Pratinjau Dokumen
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body bg-light" id="previewBody" style="min-height: 320px;">
                <div class="text-center text-muted py-5">
                    <i class="bi bi-hourglass-split fs-1 d-block mb-2 opacity-50"></i>
                    Memuat dokumen...
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto small text-muted text-truncate" id="previewFileName"></span>
                <a href="#" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm" id="previewOpenLink">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Buka di Tab Baru
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Verifikasi -->
<div class="modal fade" id="verifyModal" tabindex="-1" aria-labelledby="verifyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form action="<?= BASE_URL ?>actions/verifikasi_proses.php" method="POST" id="verifyForm">
                <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="id" id="verifyId" value="0">
                <input type="hidden" name="return_url" value="<?= sanitize($returnUrl) ?>">

                <div class="modal-header">
                    <h5 class="modal-title" id="verifyModalLabel">
                        <i class="bi bi-shield-check me-2 text-primary"></i><span id="verifyTitleText">Verifikasi Prestasi</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-light border mb-3">
                        <div class="fw-semibold text-dark" id="verifyJudul">-</div>
                        <div class="small text-muted mt-1">
                            <i class="bi bi-person me-1"></i><span id="verifyMahasiswa">-</span>
                        </div>
                        <div class="small text-muted mt-1">
                            <i class="bi bi-info-circle me-1"></i>Status saat ini:
                            <span class="fw-semibold" id="verifyStatus">-</span>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="verifyCatatan" class="form-label fw-semibold small">
                            Catatan Admin
                        </label>
                        <textarea
                            class="form-control"
                            id="verifyCatatan"
                            name="catatan"
                            rows="4"
                            maxlength="1000"
                            placeholder="Tuliskan pertimbangan verifikasi atau alasan penolakan yang jelas untuk mahasiswa..."
                        ></textarea>
                        <div class="form-text">
                            Wajib diisi ketika menolak pengajuan. Catatan akan dikirimkan kepada mahasiswa melalui notifikasi.
                        </div>
                    </div>

                    <div class="alert alert-info py-2 px-3 small mb-2" id="verifyIntentHint">
                        <i class="bi bi-info-circle me-1"></i>
                        Pilih <strong>Terverifikasi</strong> untuk menyetujui, atau <strong>Tolak</strong> dengan menuliskan alasan penolakan.
                    </div>

                    <div class="alert alert-danger py-2 px-3 small d-none" id="verifyError">
                        <i class="bi bi-exclamation-triangle me-1"></i>Catatan admin wajib diisi sebelum menolak pengajuan.
                    </div>
                </div>

                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-outline-danger" name="decision" value="Ditolak" id="btnReject">
                            <i class="bi bi-x-octagon me-1"></i>Tolak
                        </button>
                        <button type="submit" class="btn btn-success" name="decision" value="Terverifikasi" id="btnVerify">
                            <i class="bi bi-check2-circle me-1"></i>Terverifikasi
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function () {
        const previewModal = document.getElementById('previewModal');
        const previewBody = document.getElementById('previewBody');
        const previewTitle = document.getElementById('previewModalLabel');
        const previewFileName = document.getElementById('previewFileName');
        const previewOpenLink = document.getElementById('previewOpenLink');

        if (previewModal) {
            previewModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                if (!button) {
                    return;
                }

                const url = button.getAttribute('data-doc-url') || '';
                const type = button.getAttribute('data-doc-type') || 'other';
                const name = button.getAttribute('data-doc-name') || '';
                const title = button.getAttribute('data-doc-title') || 'Pratinjau Dokumen';

                previewTitle.textContent = title;
                previewFileName.textContent = name;
                previewOpenLink.setAttribute('href', url);
                previewBody.replaceChildren();

                if (type === 'pdf') {
                    const iframe = document.createElement('iframe');
                    iframe.setAttribute('src', url);
                    iframe.setAttribute('title', title);
                    iframe.style.width = '100%';
                    iframe.style.height = '72vh';
                    iframe.style.border = '0';
                    iframe.style.borderRadius = '0.5rem';
                    iframe.style.backgroundColor = '#ffffff';
                    previewBody.appendChild(iframe);
                    return;
                }

                if (type === 'image') {
                    const wrapper = document.createElement('div');
                    wrapper.className = 'text-center';

                    const image = document.createElement('img');
                    image.setAttribute('src', url);
                    image.setAttribute('alt', title);
                    image.className = 'img-fluid rounded shadow-sm';
                    image.style.maxHeight = '72vh';

                    wrapper.appendChild(image);
                    previewBody.appendChild(wrapper);
                    return;
                }

                const fallback = document.createElement('div');
                fallback.className = 'text-center text-muted py-5';
                fallback.innerHTML = '<i class="bi bi-file-earmark-x fs-1 d-block mb-2 opacity-50"></i>' +
                    '<p class="mb-0">Tipe dokumen ini tidak dapat dipratinjau langsung. Gunakan tombol "Buka di Tab Baru".</p>';
                previewBody.appendChild(fallback);
            });

            previewModal.addEventListener('hidden.bs.modal', function () {
                previewBody.replaceChildren();
            });
        }

        const verifyModal = document.getElementById('verifyModal');
        if (verifyModal) {
            const verifyId = document.getElementById('verifyId');
            const verifyJudul = document.getElementById('verifyJudul');
            const verifyMahasiswa = document.getElementById('verifyMahasiswa');
            const verifyStatus = document.getElementById('verifyStatus');
            const verifyCatatan = document.getElementById('verifyCatatan');
            const verifyError = document.getElementById('verifyError');
            const verifyTitleText = document.getElementById('verifyTitleText');
            const verifyIntentHint = document.getElementById('verifyIntentHint');
            const btnReject = document.getElementById('btnReject');
            const btnVerify = document.getElementById('btnVerify');

            verifyModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                if (!button) {
                    return;
                }

                const intent = button.getAttribute('data-intent') === 'reject' ? 'reject' : 'verify';
                verifyModal.dataset.intent = intent;

                verifyId.value = button.getAttribute('data-id') || '0';
                verifyJudul.textContent = button.getAttribute('data-judul') || '-';
                verifyMahasiswa.textContent = button.getAttribute('data-mahasiswa') || '-';
                verifyStatus.textContent = button.getAttribute('data-status') || '-';
                verifyCatatan.value = button.getAttribute('data-catatan') || '';
                verifyCatatan.classList.remove('is-invalid');
                verifyError.classList.add('d-none');

                if (verifyTitleText) {
                    verifyTitleText.textContent = intent === 'reject' ? 'Tolak Prestasi' : 'Verifikasi Prestasi';
                }
                if (verifyIntentHint) {
                    verifyIntentHint.className = 'alert py-2 px-3 small mb-2 ' + (intent === 'reject' ? 'alert-warning' : 'alert-info');
                    verifyIntentHint.innerHTML = intent === 'reject'
                        ? '<i class="bi bi-exclamation-triangle me-1"></i>Anda akan <strong>menolak</strong> pengajuan ini. Tuliskan alasan yang jelas pada Catatan Admin sebelum menekan tombol Tolak.'
                        : '<i class="bi bi-info-circle me-1"></i>Pilih <strong>Terverifikasi</strong> untuk menyetujui, atau <strong>Tolak</strong> dengan menuliskan alasan penolakan.';
                }
                if (btnReject) {
                    btnReject.classList.toggle('btn-danger', intent === 'reject');
                    btnReject.classList.toggle('btn-outline-danger', intent !== 'reject');
                }
            });

            verifyModal.addEventListener('shown.bs.modal', function () {
                if (verifyModal.dataset.intent === 'reject' && verifyCatatan) {
                    verifyCatatan.focus();
                }
            });

            if (btnReject) {
                btnReject.addEventListener('click', function (event) {
                    if (verifyCatatan.value.trim() === '') {
                        event.preventDefault();
                        verifyCatatan.classList.add('is-invalid');
                        verifyError.classList.remove('d-none');
                        verifyCatatan.focus();
                        return;
                    }

                    if (!window.confirm('Tolak pengajuan prestasi ini? Mahasiswa akan menerima notifikasi berisi alasan penolakan.')) {
                        event.preventDefault();
                    }
                });
            }

            if (btnVerify) {
                btnVerify.addEventListener('click', function () {
                    verifyCatatan.classList.remove('is-invalid');
                    verifyError.classList.add('d-none');
                });
            }

            if (verifyCatatan) {
                verifyCatatan.addEventListener('input', function () {
                    if (verifyCatatan.value.trim() !== '') {
                        verifyCatatan.classList.remove('is-invalid');
                        verifyError.classList.add('d-none');
                    }
                });
            }
        }
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

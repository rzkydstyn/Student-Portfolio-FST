<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];

$kategoriList = [
    'Akademik',
    'Nonakademik',
    'Penelitian',
    'Kompetisi',
    'Organisasi',
    'Pelatihan',
    'Pengabdian Masyarakat',
];

$tingkatList = [
    'Lokal',
    'Regional',
    'Nasional',
    'Internasional',
];

$statusList = [
    'Menunggu Verifikasi',
    'Terverifikasi',
    'Ditolak',
];

// Parameter pencarian, filter status, dan pagination
$search       = trim($_GET['q'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 5;
$offset       = ($page - 1) * $perPage;

// Mode edit jika parameter ?edit=ID dikirim
$editData = null;
if (isset($_GET['edit']) && ctype_digit((string) $_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('SELECT * FROM prestasi WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtEdit->execute([':id' => $editId, ':user_id' => $userId]);
    $editData = $stmtEdit->fetch() ?: null;
}

// Susun kondisi WHERE
$whereClauses = ['user_id = :user_id'];
$params = [':user_id' => $userId];

if ($search !== '') {
    $whereClauses[] = '(judul LIKE :q1 OR penyelenggara LIKE :q2 OR kategori LIKE :q3 OR peringkat LIKE :q4)';
    $searchLike = '%' . $search . '%';
    $params[':q1'] = $searchLike;
    $params[':q2'] = $searchLike;
    $params[':q3'] = $searchLike;
    $params[':q4'] = $searchLike;
}

if ($filterStatus !== '' && in_array($filterStatus, $statusList, true)) {
    $whereClauses[] = 'status = :status';
    $params[':status'] = $filterStatus;
}

$whereSql = implode(' AND ', $whereClauses);

// Hitung total data untuk pagination
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM prestasi WHERE {$whereSql}");
$stmtCount->execute($params);
$totalRows  = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page   = $totalPages;
    $offset = ($page - 1) * $perPage;
}

// Ambil daftar prestasi sesuai halaman
$stmtList = $pdo->prepare(
    "SELECT * FROM prestasi
     WHERE {$whereSql}
     ORDER BY tanggal_perolehan DESC, id DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $key => $val) {
    $stmtList->bindValue($key, $val);
}
$stmtList->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtList->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtList->execute();
$prestasiList = $stmtList->fetchAll();

// Ringkasan statistik status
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

$pageTitle = t('nav_achievements');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-trophy-fill me-2 text-primary"></i>Prestasi Mahasiswa</h3>
        <p class="text-muted small mb-0">Kelola data prestasi akademik, kompetisi, penelitian, dan unggah dokumen bukti untuk verifikasi Admin FST.</p>
    </div>
    <?php if ($editData !== null): ?>
        <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Tambah Prestasi Baru
        </a>
    <?php endif; ?>
</div>

<!-- Ringkasan Status -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Total Prestasi</div>
                <div class="fs-4 fw-bold text-dark"><?= (int) $stats['total'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-3">
                <div class="text-muted small">Terverifikasi</div>
                <div class="fs-4 fw-bold text-success"><?= (int) $stats['terverifikasi'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-3">
                <div class="text-muted small">Menunggu Verifikasi</div>
                <div class="fs-4 fw-bold text-warning"><?= (int) $stats['menunggu'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-danger">
            <div class="card-body py-3">
                <div class="text-muted small">Ditolak</div>
                <div class="fs-4 fw-bold text-danger"><?= (int) $stats['ditolak'] ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Keterangan Status Verifikasi -->
<div class="alert alert-light border shadow-sm small mb-4">
    <div class="fw-semibold mb-2"><i class="bi bi-info-circle me-1 text-primary"></i>Arti status verifikasi:</div>
    <ul class="mb-0 ps-3">
        <li class="mb-1">
            <?= verificationBadge('Menunggu Verifikasi') ?>
            &ndash; <?= sanitize(verificationStatusDescription('Menunggu Verifikasi')) ?>
        </li>
        <li class="mb-1">
            <?= verificationBadge('Terverifikasi') ?>
            &ndash; <?= sanitize(verificationStatusDescription('Terverifikasi')) ?>
        </li>
        <li>
            <?= verificationBadge('Ditolak') ?>
            &ndash; <?= sanitize(verificationStatusDescription('Ditolak')) ?>
        </li>
    </ul>
</div>

<!-- Form Input / Edit Prestasi -->
<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0">
            <i class="bi <?= $editData ? 'bi-pencil-square' : 'bi-plus-circle' ?> me-2 text-primary"></i>
            <?= $editData ? 'Edit Data Prestasi' : 'Tambah Prestasi Baru' ?>
        </h6>
        <?php if ($editData): ?>
            <span class="badge bg-info-subtle text-info border border-info-subtle">Mode Edit ID #<?= (int) $editData['id'] ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body p-4">
        <?php if ($editData && $editData['status'] === 'Ditolak' && !empty($editData['catatan_admin'])): ?>
            <div class="alert alert-danger small mb-3">
                <strong><i class="bi bi-exclamation-triangle me-1"></i>Catatan Penolakan Admin:</strong><br>
                <?= sanitize($editData['catatan_admin']) ?>
            </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>actions/prestasi_proses.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="<?= $editData ? 'update' : 'create' ?>">
            <?php if ($editData): ?>
                <input type="hidden" name="id" value="<?= (int) $editData['id'] ?>">
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-md-8">
                    <label for="judul" class="form-label fw-semibold small">Nama Kegiatan / Prestasi <span class="text-danger">*</span></label>
                    <input
                        type="text"
                        class="form-control"
                        id="judul"
                        name="judul"
                        value="<?= sanitize($editData['judul'] ?? '') ?>"
                        placeholder="Contoh: Juara 1 Kompetisi Data Science Nasional"
                        required
                    >
                </div>

                <div class="col-md-4">
                    <label for="peringkat" class="form-label fw-semibold small">Peringkat / Capaian <span class="text-danger">*</span></label>
                    <input
                        type="text"
                        class="form-control"
                        id="peringkat"
                        name="peringkat"
                        value="<?= sanitize($editData['peringkat'] ?? '') ?>"
                        placeholder="Contoh: Juara 1 / Medali Perak / Finalis"
                        required
                    >
                </div>

                <div class="col-md-4">
                    <label for="kategori" class="form-label fw-semibold small">Kategori <span class="text-danger">*</span></label>
                    <select class="form-select" id="kategori" name="kategori" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($kategoriList as $kat): ?>
                            <option value="<?= sanitize($kat) ?>" <?= ($editData['kategori'] ?? '') === $kat ? 'selected' : '' ?>>
                                <?= sanitize($kat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label for="tingkat" class="form-label fw-semibold small">Tingkat Kompetisi <span class="text-danger">*</span></label>
                    <select class="form-select" id="tingkat" name="tingkat" required>
                        <option value="">-- Pilih Tingkat --</option>
                        <?php foreach ($tingkatList as $tkt): ?>
                            <option value="<?= sanitize($tkt) ?>" <?= ($editData['tingkat'] ?? '') === $tkt ? 'selected' : '' ?>>
                                <?= sanitize($tkt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label for="tanggal_perolehan" class="form-label fw-semibold small">Tanggal Perolehan <span class="text-danger">*</span></label>
                    <input
                        type="date"
                        class="form-control"
                        id="tanggal_perolehan"
                        name="tanggal_perolehan"
                        value="<?= sanitize($editData['tanggal_perolehan'] ?? '') ?>"
                        min="<?= minimumDataDate() ?>"
                        max="<?= maximumDataDate() ?>"
                        required
                    >
                    <div class="form-text">Tahun harus wajar (2000–<?= date('Y') ?>) dan tidak melebihi hari ini.</div>
                </div>

                <div class="col-md-12">
                    <label for="penyelenggara" class="form-label fw-semibold small">Penyelenggara <span class="text-danger">*</span></label>
                    <input
                        type="text"
                        class="form-control"
                        id="penyelenggara"
                        name="penyelenggara"
                        value="<?= sanitize($editData['penyelenggara'] ?? '') ?>"
                        placeholder="Contoh: Puspresnas Kemendikbudristek / Institut Teknologi Bandung"
                        required
                    >
                </div>

                <div class="col-md-12">
                    <label for="deskripsi" class="form-label fw-semibold small">Deskripsi Singkat</label>
                    <textarea
                        class="form-control"
                        id="deskripsi"
                        name="deskripsi"
                        rows="2"
                        placeholder="Jelaskan peran Anda, karya yang dilombakan, atau ringkasan kegiatan..."
                    ><?= sanitize($editData['deskripsi'] ?? '') ?></textarea>
                </div>

                <div class="col-md-6">
                    <label for="file_sertifikat" class="form-label fw-semibold small">
                        Bukti Sertifikat / Piagam (PDF, JPG, PNG) <?= $editData ? '' : '<span class="text-danger">*</span>' ?>
                    </label>
                    <input
                        type="file"
                        class="form-control"
                        id="file_sertifikat"
                        name="file_sertifikat"
                        accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                        <?= $editData ? '' : 'required' ?>
                    >
                    <div class="form-text">Maksimal 5MB. <?= !empty($editData['file_sertifikat']) ? 'File saat ini: <strong>' . sanitize($editData['file_sertifikat']) . '</strong>' : '' ?></div>
                </div>

                <div class="col-md-6">
                    <label for="foto_dokumentasi" class="form-label fw-semibold small">
                        Foto Dokumentasi Kegiatan (JPG, PNG)
                    </label>
                    <input
                        type="file"
                        class="form-control"
                        id="foto_dokumentasi"
                        name="foto_dokumentasi"
                        accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                    >
                    <div class="form-text">Opsional, maksimal 3MB. <?= !empty($editData['foto_dokumentasi']) ? 'File saat ini: <strong>' . sanitize($editData['foto_dokumentasi']) . '</strong>' : '' ?></div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <?php if ($editData): ?>
                    <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="btn btn-light border px-4"><?= t('btn_cancel') ?></a>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary px-4 fw-semibold">
                    <i class="bi bi-save me-1"></i><?= $editData ? 'Simpan & Ajukan Ulang' : 'Simpan Prestasi' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Daftar Prestasi + Pencarian + Filter + Pagination -->
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white border-bottom py-3">
        <div class="row g-2 align-items-center">
            <div class="col-md-4">
                <h6 class="fw-bold mb-0"><i class="bi bi-list-ul me-2 text-primary"></i>Daftar Prestasi Saya (<?= $totalRows ?>)</h6>
            </div>
            <div class="col-md-8">
                <form method="GET" action="" class="row g-2 justify-content-md-end">
                    <div class="col-sm-5">
                        <input
                            type="text"
                            name="q"
                            class="form-control form-control-sm"
                            value="<?= sanitize($search) ?>"
                            placeholder="Cari nama prestasi, penyelenggara..."
                        >
                    </div>
                    <div class="col-sm-4">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            <?php foreach ($statusList as $st): ?>
                                <option value="<?= sanitize($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>>
                                    <?= sanitize($st) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-3 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                            <i class="bi bi-search"></i> Cari
                        </button>
                        <?php if ($search !== '' || $filterStatus !== ''): ?>
                            <a href="<?= BASE_URL ?>mahasiswa/prestasi.php" class="btn btn-outline-secondary btn-sm" title="Reset">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <?php if (empty($prestasiList)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-trophy fs-1 d-block mb-2 opacity-50"></i>
                <p class="mb-0">Belum ada data prestasi yang sesuai.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th class="ps-4">Kegiatan &amp; Penyelenggara</th>
                            <th>Kategori / Tingkat</th>
                            <th>Tanggal</th>
                            <th>Dokumen</th>
                            <th>Status Verifikasi</th>
                            <th class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php foreach ($prestasiList as $item): ?>
                            <tr>
                                <td class="ps-4" style="min-width: 240px;">
                                    <div class="fw-semibold text-dark"><?= sanitize($item['judul']) ?></div>
                                    <?php if (!empty($item['peringkat'])): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle mt-1">
                                            <?= sanitize($item['peringkat']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <div class="text-muted mt-1"><?= sanitize($item['penyelenggara']) ?></div>
                                    <?php if ($item['status'] === 'Ditolak' && !empty($item['catatan_admin'])): ?>
                                        <div class="alert alert-danger py-1 px-2 mt-2 mb-0" style="font-size: 0.78rem;">
                                            <strong>Alasan Ditolak:</strong> <?= sanitize($item['catatan_admin']) ?>
                                        </div>
                                    <?php elseif ($item['status'] === 'Terverifikasi' && !empty($item['catatan_admin'])): ?>
                                        <div class="text-success mt-1" style="font-size: 0.78rem;">
                                            <i class="bi bi-chat-left-text me-1"></i><?= sanitize($item['catatan_admin']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= sanitize($item['kategori']) ?></span>
                                    <div class="text-muted mt-1"><?= sanitize($item['tingkat']) ?></div>
                                </td>
                                <td class="text-nowrap">
                                    <?= date('d M Y', strtotime($item['tanggal_perolehan'])) ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php if (!empty($item['file_sertifikat'])): ?>
                                        <a href="<?= BASE_URL ?>uploads/sertifikat/<?= rawurlencode($item['file_sertifikat']) ?>" target="_blank" class="btn btn-outline-primary btn-sm py-0 px-2 mb-1 d-inline-block">
                                            <i class="bi bi-file-earmark-check me-1"></i>Sertifikat
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($item['foto_dokumentasi'])): ?>
                                        <br>
                                        <a href="<?= BASE_URL ?>uploads/dokumentasi/<?= rawurlencode($item['foto_dokumentasi']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2 d-inline-block">
                                            <i class="bi bi-image me-1"></i>Dokumentasi
                                        </a>
                                    <?php endif; ?>
                                    <?php if (empty($item['file_sertifikat']) && empty($item['foto_dokumentasi'])): ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= verificationBadge($item['status'], 'px-2 py-1') ?>
                                    <div class="text-muted mt-1" style="font-size: 0.72rem; max-width: 190px;">
                                        <?= sanitize(verificationStatusDescription($item['status'])) ?>
                                    </div>
                                </td>
                                <td class="text-end pe-4 text-nowrap">
                                    <a href="<?= BASE_URL ?>mahasiswa/prestasi.php?edit=<?= (int) $item['id'] ?>" class="btn btn-outline-warning btn-sm" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form action="<?= BASE_URL ?>actions/prestasi_proses.php" method="POST" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus data prestasi ini beserta berkasnya?');">
                                        <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white border-top py-3">
            <nav aria-label="Navigasi halaman prestasi">
                <ul class="pagination pagination-sm justify-content-center mb-0">
                    <?php
                    $baseQuery = ['q' => $search, 'status' => $filterStatus];
                    ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($baseQuery, ['page' => $page - 1])) ?>">Sebelumnya</a>
                    </li>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($baseQuery, ['page' => $p])) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($baseQuery, ['page' => $page + 1])) ?>">Berikutnya</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
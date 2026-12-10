<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$statusList = [
    'Menunggu Verifikasi',
    'Terverifikasi',
    'Ditolak',
];

$prodiList = $pdo->query(
    'SELECT DISTINCT prodi FROM mahasiswa_profiles ORDER BY prodi ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$stmtRentang = $pdo->query(
    'SELECT MIN(YEAR(tanggal_perolehan)) AS tahun_awal, MAX(YEAR(tanggal_perolehan)) AS tahun_akhir
     FROM prestasi
     WHERE tanggal_perolehan IS NOT NULL'
);
$rentang = $stmtRentang->fetch() ?: ['tahun_awal' => null, 'tahun_akhir' => null];

$tahunTersediaAwal = (int) ($rentang['tahun_awal'] ?? date('Y'));
$tahunTersediaAkhir = (int) ($rentang['tahun_akhir'] ?? date('Y'));

if ($tahunTersediaAwal <= 0) {
    $tahunTersediaAwal = (int) date('Y');
}
if ($tahunTersediaAkhir <= 0) {
    $tahunTersediaAkhir = (int) date('Y');
}

$tahunMin = min($tahunTersediaAwal, $tahunTersediaAkhir);
$tahunMax = max($tahunTersediaAwal, $tahunTersediaAkhir);

$daftarTahun = range($tahunMin, $tahunMax);

// -------------------------------------------------------------------------
// Parameter filter
// -------------------------------------------------------------------------
$prodiFilter = trim((string) ($_GET['prodi'] ?? ''));
if ($prodiFilter !== '' && !in_array($prodiFilter, $prodiList, true)) {
    $prodiFilter = '';
}

$statusFilter = isset($_GET['status'])
    ? trim((string) $_GET['status'])
    : 'Terverifikasi';
if ($statusFilter !== '' && !in_array($statusFilter, $statusList, true)) {
    $statusFilter = 'Terverifikasi';
}

$tahunAwal = (int) ($_GET['tahun_awal'] ?? $tahunMin);
$tahunAkhir = (int) ($_GET['tahun_akhir'] ?? $tahunMax);

if ($tahunAwal < $tahunMin || $tahunAwal > $tahunMax) {
    $tahunAwal = $tahunMin;
}
if ($tahunAkhir < $tahunMin || $tahunAkhir > $tahunMax) {
    $tahunAkhir = $tahunMax;
}
if ($tahunAwal > $tahunAkhir) {
    [$tahunAwal, $tahunAkhir] = [$tahunAkhir, $tahunAwal];
}

// -------------------------------------------------------------------------
// Query laporan
// -------------------------------------------------------------------------
$whereClauses = ['p.tanggal_perolehan BETWEEN :tanggal_awal AND :tanggal_akhir'];
$params = [
    ':tanggal_awal'  => sprintf('%04d-01-01', $tahunAwal),
    ':tanggal_akhir' => sprintf('%04d-12-31', $tahunAkhir),
];

if ($prodiFilter !== '') {
    $whereClauses[] = 'mp.prodi = :prodi';
    $params[':prodi'] = $prodiFilter;
}

if ($statusFilter !== '') {
    $whereClauses[] = 'p.status = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $whereClauses);

$fromSql = 'FROM prestasi p
            INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
            INNER JOIN users u ON u.id = p.user_id';

$stmtSummary = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COUNT(DISTINCT p.user_id) AS total_mahasiswa,
        SUM(CASE WHEN p.tingkat = 'Internasional' THEN 1 ELSE 0 END) AS total_internasional,
        SUM(CASE WHEN p.tingkat = 'Nasional' THEN 1 ELSE 0 END) AS total_nasional
     {$fromSql}
     WHERE {$whereSql}"
);
$stmtSummary->execute($params);
$summary = $stmtSummary->fetch() ?: [];

$totalPrestasi = (int) ($summary['total'] ?? 0);
$totalMahasiswaTerlibat = (int) ($summary['total_mahasiswa'] ?? 0);
$totalInternasional = (int) ($summary['total_internasional'] ?? 0);
$totalNasional = (int) ($summary['total_nasional'] ?? 0);

$stmtTingkat = $pdo->prepare(
    "SELECT p.tingkat, COUNT(*) AS total
     {$fromSql}
     WHERE {$whereSql}
     GROUP BY p.tingkat
     ORDER BY total DESC"
);
$stmtTingkat->execute($params);
$tingkatRows = $stmtTingkat->fetchAll();

$stmtLaporan = $pdo->prepare(
    "SELECT
        p.id,
        p.judul,
        p.kategori,
        p.tingkat,
        p.peringkat,
        p.penyelenggara,
        p.tanggal_perolehan,
        p.status,
        p.catatan_admin,
        mp.nim,
        mp.nama_lengkap,
        mp.prodi,
        mp.angkatan,
        u.email
     {$fromSql}
     WHERE {$whereSql}
     ORDER BY p.tanggal_perolehan DESC, mp.nama_lengkap ASC, p.id DESC"
);
$stmtLaporan->execute($params);
$laporanList = $stmtLaporan->fetchAll();

$filterParams = [
    'prodi'       => $prodiFilter,
    'status'      => $statusFilter,
    'tahun_awal'  => $tahunAwal,
    'tahun_akhir' => $tahunAkhir,
];

$exportQuery = http_build_query($filterParams);
$exportXlsUrl = BASE_URL . 'actions/export_excel.php?format=xls&' . $exportQuery;
$exportCsvUrl = BASE_URL . 'actions/export_excel.php?format=csv&' . $exportQuery;

$periodeLabel = $tahunAwal === $tahunAkhir
    ? 'Tahun ' . $tahunAwal
    : 'Tahun ' . $tahunAwal . ' - ' . $tahunAkhir;

$prodiLabel = $prodiFilter !== '' ? $prodiFilter : 'Semua Program Studi';
$statusLabel = $statusFilter !== '' ? $statusFilter : 'Semua Status';

$pageTitle = 'Laporan Prestasi';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    @media print {
        nav.navbar,
        footer,
        .no-print,
        .alert {
            display: none !important;
        }

        body {
            background-color: #ffffff !important;
        }

        main {
            padding-top: 0 !important;
            padding-bottom: 0 !important;
        }

        main > .container {
            max-width: 100% !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }

        .print-area .card {
            border: 0 !important;
            box-shadow: none !important;
        }

        .print-area .card-body,
        .print-area .card-header {
            padding: 0 !important;
            border: 0 !important;
        }

        .table {
            border-collapse: collapse !important;
            width: 100% !important;
            font-size: 9.5pt;
        }

        .table th,
        .table td {
            border: 1px solid #6c757d !important;
            padding: 4px 6px !important;
        }

        .table thead {
            display: table-header-group;
            background-color: #e9ecef !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .table tr {
            page-break-inside: avoid;
        }

        a[href] {
            text-decoration: none !important;
            color: inherit !important;
        }

        .badge {
            border: 1px solid #adb5bd !important;
            color: #000000 !important;
            background-color: transparent !important;
            font-weight: normal !important;
        }
    }
</style>

<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 gap-3 no-print">
    <div>
        <h3 class="fw-bold mb-1">
            <i class="bi bi-file-earmark-bar-graph-fill me-2 text-primary"></i>Laporan Prestasi Mahasiswa
        </h3>
        <p class="text-muted small mb-0">
            Susun laporan prestasi berdasarkan program studi dan periode tahun, lalu cetak atau ekspor ke Microsoft Excel.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Cetak Laporan
        </button>
        <a href="<?= sanitize($exportXlsUrl) ?>" class="btn btn-success btn-sm">
            <i class="bi bi-file-earmark-excel me-1"></i>Ekspor Excel
        </a>
        <a href="<?= sanitize($exportCsvUrl) ?>" class="btn btn-outline-success btn-sm">
            <i class="bi bi-filetype-csv me-1"></i>Ekspor CSV
        </a>
    </div>
</div>

<!-- Filter -->
<div class="card border-0 shadow-sm rounded-3 mb-4 no-print">
    <div class="card-header bg-white border-bottom py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-funnel me-2 text-primary"></i>Filter Laporan</h6>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= BASE_URL ?>admin/laporan.php" class="row g-3 align-items-end">
            <div class="col-lg-3 col-md-6">
                <label for="filter-prodi" class="form-label small fw-semibold">Program Studi</label>
                <select class="form-select form-select-sm" id="filter-prodi" name="prodi">
                    <option value="">Semua Program Studi</option>
                    <?php foreach ($prodiList as $prodi): ?>
                        <option value="<?= sanitize((string) $prodi) ?>" <?= $prodiFilter === (string) $prodi ? 'selected' : '' ?>>
                            <?= sanitize((string) $prodi) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-2 col-md-3">
                <label for="filter-tahun-awal" class="form-label small fw-semibold">Tahun Awal</label>
                <select class="form-select form-select-sm" id="filter-tahun-awal" name="tahun_awal">
                    <?php foreach ($daftarTahun as $tahun): ?>
                        <option value="<?= $tahun ?>" <?= $tahunAwal === $tahun ? 'selected' : '' ?>>
                            <?= $tahun ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-2 col-md-3">
                <label for="filter-tahun-akhir" class="form-label small fw-semibold">Tahun Akhir</label>
                <select class="form-select form-select-sm" id="filter-tahun-akhir" name="tahun_akhir">
                    <?php foreach ($daftarTahun as $tahun): ?>
                        <option value="<?= $tahun ?>" <?= $tahunAkhir === $tahun ? 'selected' : '' ?>>
                            <?= $tahun ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-3 col-md-6">
                <label for="filter-status" class="form-label small fw-semibold">Status Prestasi</label>
                <select class="form-select form-select-sm" id="filter-status" name="status">
                    <option value="">Semua Status</option>
                    <?php foreach ($statusList as $status): ?>
                        <option value="<?= sanitize($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= sanitize($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-2 col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="bi bi-search me-1"></i>Tampilkan
                </button>
                <a href="<?= BASE_URL ?>admin/laporan.php" class="btn btn-outline-secondary btn-sm" title="Reset filter">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Ringkasan -->
<div class="row g-3 mb-4 no-print">
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-3">
                <div class="text-muted small">Total Prestasi</div>
                <div class="fs-4 fw-bold text-dark"><?= $totalPrestasi ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-3">
                <div class="text-muted small">Mahasiswa Terlibat</div>
                <div class="fs-4 fw-bold text-info"><?= $totalMahasiswaTerlibat ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-3">
                <div class="text-muted small">Tingkat Nasional</div>
                <div class="fs-4 fw-bold text-success"><?= $totalNasional ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-3">
                <div class="text-muted small">Tingkat Internasional</div>
                <div class="fs-4 fw-bold text-warning"><?= $totalInternasional ?></div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($tingkatRows)): ?>
    <div class="d-flex flex-wrap gap-2 mb-3 no-print">
        <span class="small text-muted me-1">Sebaran tingkat:</span>
        <?php foreach ($tingkatRows as $tingkat): ?>
            <span class="badge bg-light text-dark border">
                <?= sanitize((string) $tingkat['tingkat']) ?>: <?= (int) $tingkat['total'] ?>
            </span>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Area Cetak / Pratinjau Laporan -->
<div class="print-area">
    <div class="d-none d-print-block text-center mb-4">
        <h4 class="fw-bold mb-1 text-uppercase"><?= t('faculty_name') ?></h4>
        <h5 class="mb-1">Laporan Prestasi Mahasiswa</h5>
        <p class="mb-0 small">
            Program Studi: <strong><?= sanitize($prodiLabel) ?></strong> |
            Periode: <strong><?= sanitize($periodeLabel) ?></strong> |
            Status: <strong><?= sanitize($statusLabel) ?></strong>
        </p>
        <p class="small mb-0">Dicetak pada <?= date('d F Y, H:i') ?> WIB</p>
        <hr>
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white border-bottom py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-1">
            <h6 class="fw-bold mb-0">
                <i class="bi bi-list-columns-reverse me-2 text-primary"></i>Rekapitulasi Prestasi
            </h6>
            <span class="small text-muted">
                <?= sanitize($prodiLabel) ?> &middot; <?= sanitize($periodeLabel) ?> &middot; <?= sanitize($statusLabel) ?>
                &middot; <?= $totalPrestasi ?> data
            </span>
        </div>

        <div class="card-body p-0">
            <?php if (empty($laporanList)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-clipboard-x fs-1 d-block mb-2 opacity-50"></i>
                    <p class="mb-0">Tidak ada data prestasi pada filter yang dipilih.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle mb-0">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th class="ps-3" style="width: 45px;">No</th>
                                <th>Mahasiswa</th>
                                <th>Program Studi</th>
                                <th style="min-width: 240px;">Prestasi</th>
                                <th>Kategori / Tingkat</th>
                                <th>Penyelenggara</th>
                                <th>Tanggal</th>
                                <th class="pe-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <?php foreach ($laporanList as $index => $item): ?>
                                <?php
                                $statusBadge = match ($item['status']) {
                                    'Terverifikasi' => 'bg-success',
                                    'Ditolak'       => 'bg-danger',
                                    default         => 'bg-warning text-dark',
                                };
                                ?>
                                <tr>
                                    <td class="ps-3"><?= $index + 1 ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= sanitize($item['nama_lengkap']) ?></div>
                                        <div class="text-muted"><?= sanitize($item['nim']) ?><?= !empty($item['angkatan']) ? ' &middot; ' . sanitize((string) $item['angkatan']) : '' ?></div>
                                    </td>
                                    <td><?= sanitize($item['prodi']) ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= sanitize($item['judul']) ?></div>
                                        <?php if (!empty($item['peringkat'])): ?>
                                            <div class="text-primary"><?= sanitize($item['peringkat']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= sanitize($item['kategori']) ?></span>
                                        <div class="text-muted mt-1"><?= sanitize($item['tingkat']) ?></div>
                                    </td>
                                    <td><?= sanitize($item['penyelenggara']) ?></td>
                                    <td class="text-nowrap"><?= date('d M Y', strtotime((string) $item['tanggal_perolehan'])) ?></td>
                                    <td class="pe-3">
                                        <span class="badge <?= $statusBadge ?>"><?= sanitize($item['status']) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-footer bg-white border-top py-3 d-none d-print-block">
            <div class="row small">
                <div class="col-6">
                    <p class="mb-0">Total data: <strong><?= $totalPrestasi ?></strong></p>
                    <p class="mb-0">Mahasiswa terlibat: <strong><?= $totalMahasiswaTerlibat ?></strong></p>
                </div>
                <div class="col-6 text-end">
                    <p class="mb-5">Mengetahui,<br>Admin Fakultas Sains dan Teknologi</p>
                    <p class="mb-0">(............................................)</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

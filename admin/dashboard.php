<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$adminId = (int) $_SESSION['user_id'];

$kategoriList = [
    'Akademik',
    'Nonakademik',
    'Penelitian',
    'Kompetisi',
    'Organisasi',
    'Pelatihan',
    'Pengabdian Masyarakat',
];

// -------------------------------------------------------------------------
// Statistik utama
// -------------------------------------------------------------------------
$totalMahasiswa = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'mahasiswa'"
)->fetchColumn();

$totalMahasiswaAktif = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'mahasiswa' AND is_active = 1"
)->fetchColumn();

$totalPrestasi = (int) $pdo->query('SELECT COUNT(*) FROM prestasi')->fetchColumn();

$stmtStatus = $pdo->query(
    "SELECT
        SUM(CASE WHEN status = 'Menunggu Verifikasi' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = 'Terverifikasi' THEN 1 ELSE 0 END) AS terverifikasi,
        SUM(CASE WHEN status = 'Ditolak' THEN 1 ELSE 0 END) AS ditolak
     FROM prestasi"
);
$statusStats = $stmtStatus->fetch() ?: [];

$totalMenunggu      = (int) ($statusStats['menunggu'] ?? 0);
$totalTerverifikasi = (int) ($statusStats['terverifikasi'] ?? 0);
$totalDitolak       = (int) ($statusStats['ditolak'] ?? 0);

// Statistik verifikasi pelatihan
$totalPelatihan = (int) $pdo->query('SELECT COUNT(*) FROM pelatihan')->fetchColumn();

$stmtPelatihanStatus = $pdo->query(
    "SELECT
        SUM(CASE WHEN status = 'Menunggu Verifikasi' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = 'Terverifikasi' THEN 1 ELSE 0 END) AS terverifikasi,
        SUM(CASE WHEN status = 'Ditolak' THEN 1 ELSE 0 END) AS ditolak
     FROM pelatihan"
);
$pelatihanStatusStats = $stmtPelatihanStatus->fetch() ?: [];

$totalPelatihanMenunggu   = (int) ($pelatihanStatusStats['menunggu'] ?? 0);
$totalPelatihanTerverifikasi = (int) ($pelatihanStatusStats['terverifikasi'] ?? 0);
$totalMenungguSemua = $totalMenunggu + $totalPelatihanMenunggu;

// -------------------------------------------------------------------------
// Jumlah prestasi per kategori
// -------------------------------------------------------------------------
$stmtKategori = $pdo->query(
    'SELECT kategori, COUNT(*) AS total FROM prestasi GROUP BY kategori'
);
$kategoriCounts = array_fill_keys($kategoriList, 0);
foreach ($stmtKategori->fetchAll() as $row) {
    $namaKategori = (string) $row['kategori'];
    if (array_key_exists($namaKategori, $kategoriCounts)) {
        $kategoriCounts[$namaKategori] = (int) $row['total'];
    }
}

// -------------------------------------------------------------------------
// Data grafik prestasi per tahun
// -------------------------------------------------------------------------
$stmtTahun = $pdo->query(
    "SELECT
        YEAR(tanggal_perolehan) AS tahun,
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Terverifikasi' THEN 1 ELSE 0 END) AS terverifikasi
     FROM prestasi
     WHERE tanggal_perolehan IS NOT NULL
     GROUP BY YEAR(tanggal_perolehan)
     ORDER BY tahun ASC"
);
$tahunRows = $stmtTahun->fetchAll();

$chartLabels     = [];
$chartTotal      = [];
$chartTerverifikasi = [];

if (!empty($tahunRows)) {
    $yearMap = [];
    $tahunTersedia = [];

    foreach ($tahunRows as $row) {
        $tahun = (int) $row['tahun'];
        $tahunTersedia[] = $tahun;
        $yearMap[$tahun] = [
            'total'         => (int) $row['total'],
            'terverifikasi' => (int) $row['terverifikasi'],
        ];
    }

    $tahunAwal = min($tahunTersedia);
    $tahunAkhir = max($tahunTersedia);
    $rentangTahun = $tahunAkhir - $tahunAwal;

    if ($rentangTahun > 20) {
        $daftarTahun = $tahunTersedia;
    } else {
        $daftarTahun = range($tahunAwal, $tahunAkhir);
    }

    foreach ($daftarTahun as $tahun) {
        $chartLabels[]        = (string) $tahun;
        $chartTotal[]         = $yearMap[$tahun]['total'] ?? 0;
        $chartTerverifikasi[] = $yearMap[$tahun]['terverifikasi'] ?? 0;
    }
}

$chartLabelsJson        = json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$chartTotalJson         = json_encode($chartTotal, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$chartTerverifikasiJson = json_encode($chartTerverifikasi, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

// -------------------------------------------------------------------------
// Ranking mahasiswa berdasarkan prestasi terverifikasi
// -------------------------------------------------------------------------
$stmtRanking = $pdo->query(
    "SELECT
        mp.user_id,
        mp.nim,
        mp.nama_lengkap,
        mp.prodi,
        mp.angkatan,
        mp.foto_profil,
        (SELECT COUNT(*) FROM prestasi p WHERE p.user_id = mp.user_id AND p.status = 'Terverifikasi') AS total_terverifikasi,
        (SELECT COUNT(*) FROM prestasi p WHERE p.user_id = mp.user_id) AS total_prestasi
     FROM mahasiswa_profiles mp
     INNER JOIN users u ON u.id = mp.user_id
     WHERE u.role = 'mahasiswa' AND u.is_active = 1
     ORDER BY total_terverifikasi DESC, total_prestasi DESC, mp.nama_lengkap ASC
     LIMIT 10"
);
$rankingList = $stmtRanking->fetchAll();

// -------------------------------------------------------------------------
// Pengajuan terbaru yang menunggu verifikasi
// -------------------------------------------------------------------------
$stmtMenunggu = $pdo->query(
    "SELECT
        p.id,
        p.judul,
        p.kategori,
        p.tingkat,
        p.tanggal_perolehan,
        p.created_at,
        mp.nama_lengkap,
        mp.nim
     FROM prestasi p
     INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
     WHERE p.status = 'Menunggu Verifikasi'
     ORDER BY p.created_at ASC, p.id ASC
     LIMIT 5"
);
$pengajuanMenunggu = $stmtMenunggu->fetchAll();

/**
 * Mengembalikan URL foto profil jika file benar-benar ada di server.
 */
function adminAvatarUrl(?string $foto): ?string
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

$pageTitle = 'Dashboard Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">
            <i class="bi bi-speedometer2 me-2 text-primary"></i>Dashboard Admin
        </h3>
        <p class="text-muted small mb-0">
            Ringkasan data mahasiswa, prestasi, dan antrean verifikasi Fakultas Sains dan Teknologi.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= BASE_URL ?>admin/verifikasi.php" class="btn btn-primary btn-sm">
            <i class="bi bi-patch-check me-1"></i>Verifikasi Prestasi
        </a>
        <a href="<?= BASE_URL ?>admin/verifikasi_pelatihan.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-award me-1"></i>Verifikasi Pelatihan
        </a>
        <a href="<?= BASE_URL ?>admin/laporan.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-file-earmark-bar-graph me-1"></i>Lihat Laporan
        </a>
    </div>
</div>

<!-- Kartu Statistik Utama -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Total Mahasiswa</div>
                        <div class="fs-2 fw-bold text-dark"><?= $totalMahasiswa ?></div>
                        <div class="small text-muted"><?= $totalMahasiswaAktif ?> akun aktif</div>
                    </div>
                    <div class="bg-primary-subtle text-primary rounded-3 p-3">
                        <i class="bi bi-people-fill fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Total Prestasi</div>
                        <div class="fs-2 fw-bold text-dark"><?= $totalPrestasi ?></div>
                        <div class="small text-muted"><?= $totalTerverifikasi ?> terverifikasi</div>
                    </div>
                    <div class="bg-info-subtle text-info rounded-3 p-3">
                        <i class="bi bi-trophy-fill fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Menunggu Verifikasi</div>
                        <div class="fs-2 fw-bold text-warning"><?= $totalMenungguSemua ?></div>
                        <div class="small text-muted"><?= $totalMenunggu ?> prestasi &middot; <?= $totalPelatihanMenunggu ?> pelatihan</div>
                    </div>
                    <div class="bg-warning-subtle text-warning rounded-3 p-3">
                        <i class="bi bi-hourglass-split fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-danger">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Prestasi Ditolak</div>
                        <div class="fs-2 fw-bold text-danger"><?= $totalDitolak ?></div>
                        <div class="small text-muted">Perlu perbaikan berkas</div>
                    </div>
                    <div class="bg-danger-subtle text-danger rounded-3 p-3">
                        <i class="bi bi-x-octagon-fill fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Prestasi per Kategori -->
<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-header bg-white border-bottom py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-grid-3x3-gap me-2 text-primary"></i>Prestasi per Kategori</h6>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <?php
            $kategoriIcon = [
                'Akademik'              => 'bi-mortarboard-fill',
                'Nonakademik'           => 'bi-stars',
                'Penelitian'            => 'bi-journal-text',
                'Kompetisi'             => 'bi-trophy-fill',
                'Organisasi'            => 'bi-diagram-3-fill',
                'Pelatihan'             => 'bi-award-fill',
                'Pengabdian Masyarakat' => 'bi-people-fill',
            ];
            $kategoriWarna = [
                'Akademik'              => 'primary',
                'Nonakademik'           => 'info',
                'Penelitian'            => 'success',
                'Kompetisi'             => 'warning',
                'Organisasi'            => 'purple',
                'Pelatihan'             => 'danger',
                'Pengabdian Masyarakat' => 'secondary',
            ];
            ?>
            <?php foreach ($kategoriCounts as $namaKategori => $jumlah): ?>
                <?php
                $warna = $kategoriWarna[$namaKategori] ?? 'primary';
                $icon  = $kategoriIcon[$namaKategori] ?? 'bi-collection';
                $style = $warna === 'purple' ? 'style="color:#6f42c1;background-color:#f3e8ff;"' : '';
                ?>
                <div class="col-6 col-md-4 col-xl-3">
                    <div class="border rounded-3 p-3 h-100 d-flex align-items-center gap-3 bg-light-subtle">
                        <span class="rounded-3 p-2 text-<?= $warna === 'purple' ? 'primary' : $warna ?>" <?= $style ?>>
                            <i class="bi <?= $icon ?> fs-5"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="small text-muted text-truncate"><?= sanitize($namaKategori) ?></div>
                            <div class="fw-bold fs-5 text-dark"><?= $jumlah ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Grafik Prestasi per Tahun -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-line-fill me-2 text-primary"></i>Pencapaian Prestasi per Tahun</h6>
                <span class="badge bg-light text-muted border">Chart.js</span>
            </div>
            <div class="card-body">
                <?php if (empty($chartLabels)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-bar-chart fs-1 d-block mb-2 opacity-50"></i>
                        <p class="mb-0">Belum ada data prestasi untuk ditampilkan pada grafik.</p>
                    </div>
                <?php else: ?>
                    <div style="position: relative; height: 320px;">
                        <canvas id="chartPrestasiTahunan" aria-label="Grafik pencapaian prestasi per tahun" role="img"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Pengajuan Menunggu -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-hourglass-split me-2 text-warning"></i>Antrean Verifikasi</h6>
                <a href="<?= BASE_URL ?>admin/verifikasi.php" class="small text-decoration-none">Lihat semua</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($pengajuanMenunggu)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-check2-circle fs-1 d-block mb-2 text-success opacity-75"></i>
                        <p class="mb-0 small">Tidak ada pengajuan yang menunggu verifikasi.</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($pengajuanMenunggu as $pengajuan): ?>
                            <a
                                href="<?= BASE_URL ?>admin/verifikasi.php?q=<?= rawurlencode((string) $pengajuan['nim']) ?>&amp;status=Menunggu+Verifikasi"
                                class="list-group-item list-group-item-action py-3"
                            >
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-semibold small text-dark text-truncate"><?= sanitize($pengajuan['judul']) ?></div>
                                        <div class="text-muted small text-truncate">
                                            <?= sanitize($pengajuan['nama_lengkap']) ?> &middot; <?= sanitize($pengajuan['nim']) ?>
                                        </div>
                                    </div>
                                    <span class="badge bg-warning text-dark text-nowrap"><i class="bi bi-hourglass-split me-1"></i>Menunggu</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-2 small text-muted">
                                    <span><i class="bi bi-tag me-1"></i><?= sanitize($pengajuan['kategori']) ?></span>
                                    <span><i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime((string) $pengajuan['tanggal_perolehan'])) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Ranking Mahasiswa -->
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0"><i class="bi bi-trophy me-2 text-primary"></i>Ranking Mahasiswa Berprestasi</h6>
        <span class="badge bg-success-subtle text-success border border-success-subtle">Berdasarkan prestasi terverifikasi</span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($rankingList)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-trophy fs-1 d-block mb-2 opacity-50"></i>
                <p class="mb-0">Belum ada data mahasiswa berprestasi.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th class="ps-4" style="width: 70px;">Peringkat</th>
                            <th>Mahasiswa</th>
                            <th>Program Studi</th>
                            <th class="text-center">Terverifikasi</th>
                            <th class="text-center">Total Prestasi</th>
                            <th class="text-end pe-4">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rankingList as $index => $mahasiswa): ?>
                            <?php
                            $posisi = $index + 1;
                            $avatarUrl = adminAvatarUrl($mahasiswa['foto_profil']);
                            $medali = match ($posisi) {
                                1 => ['bg-warning text-dark', 'bi-trophy-fill'],
                                2 => ['bg-secondary text-white', 'bi-award-fill'],
                                3 => ['bg-danger text-white', 'bi-award-fill'],
                                default => ['bg-light text-muted border', 'bi-hash'],
                            };
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <span class="badge <?= $medali[0] ?> d-inline-flex align-items-center gap-1 px-2 py-2">
                                        <i class="bi <?= $medali[1] ?>"></i>
                                        <?= $posisi ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if ($avatarUrl !== null): ?>
                                            <img src="<?= sanitize($avatarUrl) ?>" alt="Foto <?= sanitize($mahasiswa['nama_lengkap']) ?>" class="rounded-circle object-fit-cover" width="38" height="38">
                                        <?php else: ?>
                                            <span class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                                <i class="bi bi-person-fill"></i>
                                            </span>
                                        <?php endif; ?>
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-dark text-truncate"><?= sanitize($mahasiswa['nama_lengkap']) ?></div>
                                            <div class="text-muted small"><?= sanitize($mahasiswa['nim']) ?> &middot; <?= sanitize((string) $mahasiswa['angkatan']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= sanitize($mahasiswa['prodi']) ?></span></td>
                                <td class="text-center">
                                    <span class="badge bg-success rounded-pill px-3"><?= (int) $mahasiswa['total_terverifikasi'] ?></span>
                                </td>
                                <td class="text-center text-muted"><?= (int) $mahasiswa['total_prestasi'] ?></td>
                                <td class="text-end pe-4">
                                    <a
                                        href="<?= BASE_URL ?>admin/verifikasi.php?q=<?= rawurlencode((string) $mahasiswa['nim']) ?>&amp;status=Terverifikasi"
                                        class="btn btn-outline-primary btn-sm"
                                        title="Lihat prestasi terverifikasi"
                                    >
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($chartLabels)): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const canvas = document.getElementById('chartPrestasiTahunan');
            if (!canvas || typeof Chart === 'undefined') {
                return;
            }

            const labels = <?= $chartLabelsJson ?>;

            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Total Prestasi',
                            data: <?= $chartTotalJson ?>,
                            backgroundColor: 'rgba(13, 110, 253, 0.55)',
                            borderColor: 'rgba(13, 110, 253, 1)',
                            borderWidth: 1,
                            borderRadius: 6,
                            maxBarThickness: 48
                        },
                        {
                            label: 'Terverifikasi',
                            data: <?= $chartTerverifikasiJson ?>,
                            backgroundColor: 'rgba(25, 135, 84, 0.65)',
                            borderColor: 'rgba(25, 135, 84, 1)',
                            borderWidth: 1,
                            borderRadius: 6,
                            maxBarThickness: 48
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                usePointStyle: true,
                                boxWidth: 8
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(15, 23, 42, 0.9)',
                            padding: 10,
                            cornerRadius: 8
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                stepSize: 1
                            },
                            grid: {
                                color: 'rgba(148, 163, 184, 0.2)'
                            }
                        }
                    }
                }
            });
        })();
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

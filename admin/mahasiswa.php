<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$adminId = (int) $_SESSION['user_id'];

/**
 * Menyusun URL halaman manajemen mahasiswa dengan filter aktif.
 *
 * @param array<string, string|int> $filter
 */
function buildMahasiswaUrl(array $filter, int $page = 1): string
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
        ? 'admin/mahasiswa.php'
        : 'admin/mahasiswa.php?' . $queryString;
}

/**
 * Mengembalikan URL foto profil jika file tersedia.
 */
function mahasiswaAvatarUrl(?string $foto): ?string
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

// -------------------------------------------------------------------------
// Aksi hapus akun mahasiswa
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)) {
        setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
        redirect('admin/mahasiswa.php');
    }

    $returnUrl = (string) ($_POST['return_url'] ?? 'admin/mahasiswa.php');
    if (!preg_match('/^admin\/mahasiswa\.php(?:\?[^\r\n]*)?$/', $returnUrl)) {
        $returnUrl = 'admin/mahasiswa.php';
    }

    $deleteId = (int) ($_POST['user_id'] ?? 0);
    if ($deleteId <= 0) {
        setFlash('danger', 'Data mahasiswa tidak valid.');
        redirect($returnUrl);
    }

    $stmtUser = $pdo->prepare(
        "SELECT
            u.id,
            u.email,
            u.role,
            mp.nim,
            mp.nama_lengkap,
            mp.foto_profil
         FROM users u
         LEFT JOIN mahasiswa_profiles mp ON mp.user_id = u.id
         WHERE u.id = :id
         LIMIT 1"
    );
    $stmtUser->execute([':id' => $deleteId]);
    $mahasiswa = $stmtUser->fetch();

    if (!$mahasiswa || $mahasiswa['role'] !== 'mahasiswa') {
        setFlash('danger', 'Akun mahasiswa tidak ditemukan atau bukan merupakan akun mahasiswa.');
        redirect($returnUrl);
    }

    $namaMahasiswa = (string) ($mahasiswa['nama_lengkap'] ?? $mahasiswa['email']);
    $nimMahasiswa = (string) ($mahasiswa['nim'] ?? '-');

    // Kumpulkan seluruh berkas milik mahasiswa sebelum data dihapus.
    $filesToDelete = [];

    $fotoProfil = (string) ($mahasiswa['foto_profil'] ?? '');
    if ($fotoProfil !== '' && $fotoProfil !== 'default-avatar.png') {
        $filesToDelete[] = ['folder' => 'profil', 'file' => $fotoProfil];
    }

    $stmtPrestasi = $pdo->prepare(
        'SELECT file_sertifikat, foto_dokumentasi FROM prestasi WHERE user_id = :user_id'
    );
    $stmtPrestasi->execute([':user_id' => $deleteId]);
    foreach ($stmtPrestasi->fetchAll() as $row) {
        if (!empty($row['file_sertifikat'])) {
            $filesToDelete[] = ['folder' => 'sertifikat', 'file' => (string) $row['file_sertifikat']];
        }
        if (!empty($row['foto_dokumentasi'])) {
            $filesToDelete[] = ['folder' => 'dokumentasi', 'file' => (string) $row['foto_dokumentasi']];
        }
    }

    $stmtOrganisasi = $pdo->prepare(
        'SELECT file_bukti FROM organisasi WHERE user_id = :user_id'
    );
    $stmtOrganisasi->execute([':user_id' => $deleteId]);
    foreach ($stmtOrganisasi->fetchAll(PDO::FETCH_COLUMN) as $fileBukti) {
        if (!empty($fileBukti)) {
            $filesToDelete[] = ['folder' => 'bukti_organisasi', 'file' => (string) $fileBukti];
        }
    }

    $stmtPelatihan = $pdo->prepare(
        'SELECT file_sertifikat FROM pelatihan WHERE user_id = :user_id'
    );
    $stmtPelatihan->execute([':user_id' => $deleteId]);
    foreach ($stmtPelatihan->fetchAll(PDO::FETCH_COLUMN) as $fileSertifikat) {
        if (!empty($fileSertifikat)) {
            $filesToDelete[] = ['folder' => 'sertifikat_pelatihan', 'file' => (string) $fileSertifikat];
        }
    }

    try {
        $pdo->beginTransaction();

        $stmtDelete = $pdo->prepare(
            "DELETE FROM users WHERE id = :id AND role = 'mahasiswa'"
        );
        $stmtDelete->execute([':id' => $deleteId]);

        if ($stmtDelete->rowCount() === 0) {
            $pdo->rollBack();
            setFlash('danger', 'Akun mahasiswa gagal dihapus karena data tidak ditemukan.');
            redirect($returnUrl);
        }

        logActivity(
            $pdo,
            $adminId,
            'DELETE_MAHASISWA',
            'Menghapus akun mahasiswa ' . $namaMahasiswa . ' (' . $nimMahasiswa . ') beserta seluruh data terkait.'
        );

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setFlash('danger', 'Terjadi kesalahan saat menghapus akun mahasiswa. Silakan coba lagi.');
        redirect($returnUrl);
    }

    // Hapus berkas fisik setelah data database berhasil dihapus.
    foreach ($filesToDelete as $file) {
        $path = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . $file['folder'] . DIRECTORY_SEPARATOR . $file['file'];
        if (is_file($path)) {
            @unlink($path);
        }
    }

    setFlash('success', 'Akun mahasiswa "' . $namaMahasiswa . '" berhasil dihapus beserta seluruh data dan berkasnya.');
    redirect($returnUrl);
}

// -------------------------------------------------------------------------
// Filter & pencarian
// -------------------------------------------------------------------------
$prodiList = $pdo->query(
    'SELECT DISTINCT prodi FROM mahasiswa_profiles ORDER BY prodi ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);

$prodiFilter = trim((string) ($_GET['prodi'] ?? ''));
if ($prodiFilter !== '' && !in_array($prodiFilter, $prodiList, true)) {
    $prodiFilter = '';
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$whereClauses = ["u.role = 'mahasiswa'"];
$params = [];

if ($search !== '') {
    $whereClauses[] = '(mp.nama_lengkap LIKE :q_nama OR mp.nim LIKE :q_nim OR u.email LIKE :q_email)';
    $searchLike = '%' . $search . '%';
    $params[':q_nama'] = $searchLike;
    $params[':q_nim'] = $searchLike;
    $params[':q_email'] = $searchLike;
}

if ($prodiFilter !== '') {
    $whereClauses[] = 'mp.prodi = :prodi';
    $params[':prodi'] = $prodiFilter;
}

$whereSql = implode(' AND ', $whereClauses);

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM users u
     LEFT JOIN mahasiswa_profiles mp ON mp.user_id = u.id
     WHERE {$whereSql}"
);
$stmtCount->execute($params);
$totalRows = (int) $stmtCount->fetchColumn();

$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$stmtList = $pdo->prepare(
    "SELECT
        u.id,
        u.email,
        u.is_active,
        u.created_at,
        mp.nim,
        mp.nama_lengkap,
        mp.prodi,
        mp.angkatan,
        mp.foto_profil,
        (SELECT COUNT(*) FROM prestasi p WHERE p.user_id = u.id) AS total_prestasi,
        (SELECT COUNT(*) FROM prestasi p WHERE p.user_id = u.id AND p.status = 'Terverifikasi') AS total_terverifikasi,
        (SELECT MAX(p.tanggal_perolehan) FROM prestasi p WHERE p.user_id = u.id) AS prestasi_terakhir
     FROM users u
     LEFT JOIN mahasiswa_profiles mp ON mp.user_id = u.id
     WHERE {$whereSql}
     ORDER BY COALESCE(mp.nama_lengkap, u.email) ASC
     LIMIT :limit OFFSET :offset"
);

foreach ($params as $key => $value) {
    $stmtList->bindValue($key, $value);
}
$stmtList->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtList->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtList->execute();
$mahasiswaList = $stmtList->fetchAll();

// Statistik ringkas
$totalMahasiswa = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'mahasiswa'"
)->fetchColumn();

$totalMahasiswaAktif = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'mahasiswa' AND is_active = 1"
)->fetchColumn();

$totalProdi = count($prodiList);

$filterParams = [
    'q'     => $search,
    'prodi' => $prodiFilter,
];

$returnUrl = buildMahasiswaUrl($filterParams, $page);

$pageTitle = 'Kelola Mahasiswa';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1">
            <i class="bi bi-people-fill me-2 text-primary"></i>Manajemen Data Mahasiswa
        </h3>
        <p class="text-muted small mb-0">
            Cari, telusuri, dan kelola akun mahasiswa Fakultas Sains dan Teknologi.
        </p>
    </div>
    <a href="<?= BASE_URL ?>admin/verifikasi.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-patch-check me-1"></i>Buka Verifikasi Prestasi
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Total Mahasiswa</div>
                <div class="fs-4 fw-bold text-dark"><?= $totalMahasiswa ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-3">
                <div class="text-muted small">Akun Aktif</div>
                <div class="fs-4 fw-bold text-success"><?= $totalMahasiswaAktif ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-3">
                <div class="text-muted small">Program Studi Terdaftar</div>
                <div class="fs-4 fw-bold text-info"><?= $totalProdi ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white border-bottom py-3">
        <div class="row g-2 align-items-center">
            <div class="col-lg-4">
                <h6 class="fw-bold mb-0">
                    <i class="bi bi-person-lines-fill me-2 text-primary"></i>Daftar Mahasiswa
                    <span class="badge bg-light text-dark border ms-1"><?= $totalRows ?></span>
                </h6>
            </div>
            <div class="col-lg-8">
                <form method="GET" action="<?= BASE_URL ?>admin/mahasiswa.php" class="row g-2 justify-content-lg-end">
                    <div class="col-sm-6 col-md-5">
                        <input
                            type="text"
                            name="q"
                            class="form-control form-control-sm"
                            value="<?= sanitize($search) ?>"
                            placeholder="Cari nama, NIM, atau email..."
                            maxlength="100"
                        >
                    </div>
                    <div class="col-sm-4 col-md-4">
                        <select name="prodi" class="form-select form-select-sm">
                            <option value="">Semua Program Studi</option>
                            <?php foreach ($prodiList as $prodi): ?>
                                <option value="<?= sanitize((string) $prodi) ?>" <?= $prodiFilter === (string) $prodi ? 'selected' : '' ?>>
                                    <?= sanitize((string) $prodi) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-2 col-md-3 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                            <i class="bi bi-search"></i>
                        </button>
                        <?php if ($search !== '' || $prodiFilter !== ''): ?>
                            <a href="<?= BASE_URL ?>admin/mahasiswa.php" class="btn btn-outline-secondary btn-sm" title="Reset filter">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <?php if (empty($mahasiswaList)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-person-x fs-1 d-block mb-2 opacity-50"></i>
                <p class="mb-0">Tidak ada data mahasiswa yang sesuai filter.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th class="ps-4">Mahasiswa</th>
                            <th>Program Studi</th>
                            <th>Kontak</th>
                            <th class="text-center">Prestasi</th>
                            <th>Terdaftar</th>
                            <th>Status</th>
                            <th class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php foreach ($mahasiswaList as $mahasiswa): ?>
                            <?php
                            $avatarUrl = mahasiswaAvatarUrl($mahasiswa['foto_profil'] ?? null);
                            $namaTampil = (string) ($mahasiswa['nama_lengkap'] ?? $mahasiswa['email']);
                            $nimTampil = (string) ($mahasiswa['nim'] ?? '-');
                            $prestasiLink = BASE_URL . 'admin/verifikasi.php?q=' . rawurlencode($nimTampil) . '&status=';
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if ($avatarUrl !== null): ?>
                                            <img
                                                src="<?= sanitize($avatarUrl) ?>"
                                                alt="Foto <?= sanitize($namaTampil) ?>"
                                                class="rounded-circle object-fit-cover"
                                                width="42"
                                                height="42"
                                            >
                                        <?php else: ?>
                                            <span class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                                                <i class="bi bi-person-fill fs-5"></i>
                                            </span>
                                        <?php endif; ?>
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-dark text-truncate" style="max-width: 220px;">
                                                <?= sanitize($namaTampil) ?>
                                            </div>
                                            <div class="text-muted"><?= sanitize($nimTampil) ?></div>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <?php if (!empty($mahasiswa['prodi'])): ?>
                                        <span class="badge bg-light text-dark border"><?= sanitize((string) $mahasiswa['prodi']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                    <div class="text-muted mt-1">
                                        <?= !empty($mahasiswa['angkatan']) ? 'Angkatan ' . sanitize((string) $mahasiswa['angkatan']) : 'Angkatan -' ?>
                                    </div>
                                </td>

                                <td class="text-truncate" style="max-width: 220px;">
                                    <i class="bi bi-envelope me-1 text-muted"></i><?= sanitize((string) $mahasiswa['email']) ?>
                                </td>

                                <td class="text-center">
                                    <div class="d-flex flex-column align-items-center gap-1">
                                        <span class="badge bg-success rounded-pill px-2">
                                            <?= (int) $mahasiswa['total_terverifikasi'] ?> terverifikasi
                                        </span>
                                        <span class="text-muted small"><?= (int) $mahasiswa['total_prestasi'] ?> total</span>
                                    </div>
                                </td>

                                <td class="text-nowrap">
                                    <?= date('d M Y', strtotime((string) $mahasiswa['created_at'])) ?>
                                </td>

                                <td>
                                    <?php if ((int) $mahasiswa['is_active'] === 1): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Nonaktif</span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end pe-4 text-nowrap">
                                    <a
                                        href="<?= sanitize($prestasiLink) ?>"
                                        class="btn btn-outline-primary btn-sm"
                                        title="Lihat seluruh prestasi mahasiswa"
                                    >
                                        <i class="bi bi-trophy"></i>
                                    </a>
                                    <form
                                        action="<?= BASE_URL ?>admin/mahasiswa.php"
                                        method="POST"
                                        class="d-inline"
                                        onsubmit="return confirm('Hapus akun <?= sanitize(addslashes($namaTampil)) ?>? Seluruh profil, prestasi, organisasi, pelatihan, notifikasi, bookmark, dan berkas milik mahasiswa ini akan dihapus permanen.');"
                                    >
                                        <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?= (int) $mahasiswa['id'] ?>">
                                        <input type="hidden" name="return_url" value="<?= sanitize($returnUrl) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus akun">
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

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white border-top py-3">
            <nav aria-label="Navigasi halaman mahasiswa">
                <ul class="pagination pagination-sm justify-content-center mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= BASE_URL . buildMahasiswaUrl($filterParams, max(1, $page - 1)) ?>">&laquo;</a>
                    </li>

                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <?php if ($p === 1 || $p === $totalPages || abs($p - $page) <= 2): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= BASE_URL . buildMahasiswaUrl($filterParams, $p) ?>"><?= $p ?></a>
                            </li>
                        <?php elseif (abs($p - $page) === 3): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= BASE_URL . buildMahasiswaUrl($filterParams, min($totalPages, $page + 1)) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<div class="alert alert-light border small text-muted mt-3 mb-0">
    <i class="bi bi-info-circle me-1 text-primary"></i>
    Menghapus akun mahasiswa bersifat permanen. Data prestasi, organisasi, pelatihan, notifikasi, dan bookmark akan ikut terhapus melalui <em>foreign key cascade</em>.
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

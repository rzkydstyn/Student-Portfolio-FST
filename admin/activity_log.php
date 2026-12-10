<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Menyusun URL halaman log aktivitas dengan filter aktif.
 *
 * @param array<string, string|int> $filter
 */
function buildLogUrl(array $filter, int $page = 1): string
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
        ? 'admin/activity_log.php'
        : 'admin/activity_log.php?' . $queryString;
}

$actionList = $pdo->query(
    'SELECT DISTINCT action FROM activity_logs ORDER BY action ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);

$actionFilter = trim((string) ($_GET['action'] ?? ''));
if ($actionFilter !== '' && !in_array($actionFilter, $actionList, true)) {
    $actionFilter = '';
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$whereClauses = ['1 = 1'];
$params = [];

if ($search !== '') {
    $whereClauses[] = '(u.email LIKE :q_email OR mp.nama_lengkap LIKE :q_nama OR al.action LIKE :q_action OR al.description LIKE :q_description)';
    $searchLike = '%' . $search . '%';
    $params[':q_email'] = $searchLike;
    $params[':q_nama'] = $searchLike;
    $params[':q_action'] = $searchLike;
    $params[':q_description'] = $searchLike;
}

if ($actionFilter !== '') {
    $whereClauses[] = 'al.action = :action';
    $params[':action'] = $actionFilter;
}

$whereSql = implode(' AND ', $whereClauses);

$fromSql = 'FROM activity_logs al
            LEFT JOIN users u ON u.id = al.user_id
            LEFT JOIN mahasiswa_profiles mp ON mp.user_id = al.user_id';

$stmtCount = $pdo->prepare("SELECT COUNT(*) {$fromSql} WHERE {$whereSql}");
$stmtCount->execute($params);
$totalRows = (int) $stmtCount->fetchColumn();

$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$stmtList = $pdo->prepare(
    "SELECT
        al.id,
        al.user_id,
        al.action,
        al.description,
        al.ip_address,
        al.user_agent,
        al.created_at,
        u.email,
        u.role,
        mp.nama_lengkap,
        mp.nim
     {$fromSql}
     WHERE {$whereSql}
     ORDER BY al.created_at DESC, al.id DESC
     LIMIT :limit OFFSET :offset"
);

foreach ($params as $key => $value) {
    $stmtList->bindValue($key, $value);
}
$stmtList->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtList->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtList->execute();
$logList = $stmtList->fetchAll();

$totalLog = (int) $pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
$totalHariIni = (int) $pdo->query(
    'SELECT COUNT(*) FROM activity_logs WHERE DATE(created_at) = CURDATE()'
)->fetchColumn();
$totalPengguna = (int) $pdo->query(
    'SELECT COUNT(DISTINCT user_id) FROM activity_logs WHERE user_id IS NOT NULL'
)->fetchColumn();

$filterParams = [
    'q'      => $search,
    'action' => $actionFilter,
];

$pageTitle = 'Log Aktivitas';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1">
            <i class="bi bi-journal-text me-2 text-primary"></i>Riwayat Aktivitas Sistem
        </h3>
        <p class="text-muted small mb-0">
            Jejak audit seluruh aktivitas pengguna, termasuk login, pengajuan prestasi, verifikasi, dan ekspor laporan.
        </p>
    </div>
    <span class="badge bg-light text-dark border px-3 py-2">
        <i class="bi bi-shield-lock me-1 text-primary"></i>Audit Trail
    </span>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-muted small">Total Aktivitas</div>
                <div class="fs-4 fw-bold text-dark"><?= $totalLog ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-3">
                <div class="text-muted small">Aktivitas Hari Ini</div>
                <div class="fs-4 fw-bold text-primary"><?= $totalHariIni ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-3">
                <div class="text-muted small">Pengguna Unik</div>
                <div class="fs-4 fw-bold text-info"><?= $totalPengguna ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white border-bottom py-3">
        <div class="row g-2 align-items-center">
            <div class="col-lg-4">
                <h6 class="fw-bold mb-0">
                    <i class="bi bi-clock-history me-2 text-primary"></i>Log Aktivitas
                    <span class="badge bg-light text-dark border ms-1"><?= $totalRows ?></span>
                </h6>
            </div>
            <div class="col-lg-8">
                <form method="GET" action="<?= BASE_URL ?>admin/activity_log.php" class="row g-2 justify-content-lg-end">
                    <div class="col-sm-6 col-md-5">
                        <input
                            type="text"
                            name="q"
                            class="form-control form-control-sm"
                            value="<?= sanitize($search) ?>"
                            placeholder="Cari pengguna, aksi, atau deskripsi..."
                            maxlength="100"
                        >
                    </div>
                    <div class="col-sm-4 col-md-4">
                        <select name="action" class="form-select form-select-sm">
                            <option value="">Semua Aksi</option>
                            <?php foreach ($actionList as $action): ?>
                                <option value="<?= sanitize((string) $action) ?>" <?= $actionFilter === (string) $action ? 'selected' : '' ?>>
                                    <?= sanitize((string) $action) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-2 col-md-3 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                            <i class="bi bi-search"></i>
                        </button>
                        <?php if ($search !== '' || $actionFilter !== ''): ?>
                            <a href="<?= BASE_URL ?>admin/activity_log.php" class="btn btn-outline-secondary btn-sm" title="Reset filter">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <?php if (empty($logList)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-journal-x fs-1 d-block mb-2 opacity-50"></i>
                <p class="mb-0">Tidak ada catatan aktivitas yang sesuai filter.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th class="ps-4">Waktu</th>
                            <th>Pengguna</th>
                            <th>Aksi</th>
                            <th style="min-width: 300px;">Deskripsi</th>
                            <th>IP Address</th>
                            <th class="pe-4">User Agent</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php foreach ($logList as $log): ?>
                            <?php
                            $actionName = (string) $log['action'];
                            $actionClass = 'bg-secondary-subtle text-secondary border border-secondary-subtle';

                            if (str_contains($actionName, 'LOGIN') || str_contains($actionName, 'REGISTER')) {
                                $actionClass = 'bg-info-subtle text-info border border-info-subtle';
                            } elseif (str_starts_with($actionName, 'VERIFY') || str_starts_with($actionName, 'APPROVE')) {
                                $actionClass = 'bg-success-subtle text-success border border-success-subtle';
                            } elseif (str_contains($actionName, 'REJECT') || str_starts_with($actionName, 'DELETE')) {
                                $actionClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                            } elseif (str_starts_with($actionName, 'CREATE') || str_starts_with($actionName, 'SUBMIT')) {
                                $actionClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                            } elseif (str_starts_with($actionName, 'UPDATE')) {
                                $actionClass = 'bg-warning-subtle text-warning border border-warning-subtle';
                            } elseif (str_starts_with($actionName, 'EXPORT')) {
                                $actionClass = 'bg-dark-subtle text-dark border border-dark-subtle';
                            }

                            $namaPengguna = (string) ($log['nama_lengkap'] ?? '');
                            if ($namaPengguna === '') {
                                $namaPengguna = (string) ($log['email'] ?? 'Pengguna tidak dikenal');
                            }

                            $userAgent = (string) ($log['user_agent'] ?? '');
                            $userAgentShort = $userAgent !== ''
                                ? mb_strimwidth($userAgent, 0, 60, '...')
                                : '-';
                            ?>
                            <tr>
                                <td class="ps-4 text-nowrap">
                                    <div class="fw-semibold text-dark"><?= date('d M Y', strtotime((string) $log['created_at'])) ?></div>
                                    <div class="text-muted"><?= date('H:i:s', strtotime((string) $log['created_at'])) ?> WIB</div>
                                </td>

                                <td>
                                    <div class="fw-semibold text-dark text-truncate" style="max-width: 190px;">
                                        <?= sanitize($namaPengguna) ?>
                                    </div>
                                    <?php if (!empty($log['nim'])): ?>
                                        <div class="text-muted"><?= sanitize((string) $log['nim']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($log['role'])): ?>
                                        <span class="badge bg-light text-muted border mt-1 text-capitalize"><?= sanitize((string) $log['role']) ?></span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="badge <?= $actionClass ?> text-uppercase"><?= sanitize($actionName) ?></span>
                                </td>

                                <td><?= sanitize((string) $log['description']) ?></td>

                                <td class="text-nowrap">
                                    <code class="text-dark"><?= sanitize((string) $log['ip_address']) ?></code>
                                </td>

                                <td class="pe-4 text-muted" title="<?= sanitize($userAgent) ?>">
                                    <?= sanitize($userAgentShort) ?>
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
            <nav aria-label="Navigasi halaman log aktivitas">
                <ul class="pagination pagination-sm justify-content-center mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= BASE_URL . buildLogUrl($filterParams, max(1, $page - 1)) ?>">&laquo;</a>
                    </li>

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    ?>

                    <?php if ($startPage > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= BASE_URL . buildLogUrl($filterParams, 1) ?>">1</a>
                        </li>
                        <?php if ($startPage > 2): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= BASE_URL . buildLogUrl($filterParams, $p) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= BASE_URL . buildLogUrl($filterParams, $totalPages) ?>"><?= $totalPages ?></a>
                        </li>
                    <?php endif; ?>

                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= BASE_URL . buildLogUrl($filterParams, min($totalPages, $page + 1)) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<div class="alert alert-light border small text-muted mt-3 mb-0">
    <i class="bi bi-info-circle me-1 text-primary"></i>
    Log aktivitas bersifat <strong>read-only</strong> dan digunakan untuk kebutuhan audit keamanan serta pemantauan penggunaan sistem.
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

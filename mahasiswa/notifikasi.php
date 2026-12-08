<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];

// Tangani aksi POST: tandai 1 dibaca / tandai semua dibaca
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        setFlash('danger', 'Sesi formulir tidak valid.');
        redirect('mahasiswa/notifikasi.php');
    }

    $notifAction = $_POST['notif_action'] ?? '';

    if ($notifAction === 'mark_one') {
        $notifId = (int) ($_POST['id'] ?? 0);
        $stmtMarkOne = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :user_id');
        $stmtMarkOne->execute([':id' => $notifId, ':user_id' => $userId]);
        setFlash('success', 'Notifikasi ditandai sudah dibaca.');
        redirect('mahasiswa/notifikasi.php');
    }

    if ($notifAction === 'mark_all') {
        $stmtMarkAll = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :user_id AND is_read = 0');
        $stmtMarkAll->execute([':user_id' => $userId]);
        setFlash('success', 'Semua notifikasi telah ditandai sudah dibaca.');
        redirect('mahasiswa/notifikasi.php');
    }
}

$filter = $_GET['filter'] ?? 'all';
$whereSql = 'user_id = :user_id';
if ($filter === 'unread') {
    $whereSql .= ' AND is_read = 0';
}

$stmtList = $pdo->prepare(
    "SELECT * FROM notifications
     WHERE {$whereSql}
     ORDER BY is_read ASC, created_at DESC"
);
$stmtList->execute([':user_id' => $userId]);
$notifications = $stmtList->fetchAll();

$unreadTotal = getUnreadNotificationCount($pdo, $userId);

$pageTitle = t('notif_title');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1">
            <i class="bi bi-bell-fill me-2 text-primary"></i><?= t('notif_title') ?>
            <?php if ($unreadTotal > 0): ?>
                <span class="badge bg-danger fs-6 align-middle ms-1"><?= $unreadTotal ?> Baru</span>
            <?php endif; ?>
        </h3>
        <p class="text-muted small mb-0">Riwayat pembaruan verifikasi prestasi dan informasi penting dari Admin FST.</p>
    </div>

    <div class="d-flex gap-2">
        <div class="btn-group btn-group-sm" role="group">
            <a href="<?= BASE_URL ?>mahasiswa/notifikasi.php?filter=all" class="btn <?= $filter !== 'unread' ? 'btn-primary' : 'btn-outline-primary' ?>">
                Semua
            </a>
            <a href="<?= BASE_URL ?>mahasiswa/notifikasi.php?filter=unread" class="btn <?= $filter === 'unread' ? 'btn-primary' : 'btn-outline-primary' ?>">
                Belum Dibaca (<?= $unreadTotal ?>)
            </a>
        </div>

        <?php if ($unreadTotal > 0): ?>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="notif_action" value="mark_all">
                <button type="submit" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-check2-all me-1"></i><?= t('notif_mark_all_read') ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-3">
    <div class="card-body p-0">
        <?php if (empty($notifications)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-bell-slash fs-1 d-block mb-2 opacity-50"></i>
                <p class="mb-0"><?= $filter === 'unread' ? 'Tidak ada notifikasi yang belum dibaca.' : t('notif_empty') ?></p>
            </div>
        <?php else: ?>
            <div class="list-group list-group-flush">
                <?php foreach ($notifications as $notif): ?>
                    <?php
                    $isUnread = (int) $notif['is_read'] === 0;
                    $judulLower = mb_strtolower($notif['judul']);
                    $iconClass = 'bi-info-circle-fill text-primary';
                    if (str_contains($judulLower, 'terverifikasi') || str_contains($judulLower, 'disetujui')) {
                        $iconClass = 'bi-patch-check-fill text-success';
                    } elseif (str_contains($judulLower, 'ditolak') || str_contains($judulLower, 'perbaikan')) {
                        $iconClass = 'bi-x-octagon-fill text-danger';
                    }
                    ?>
                    <div class="list-group-item p-4 <?= $isUnread ? 'notif-item-unread' : '' ?>">
                        <div class="d-flex justify-content-between align-items-start gap-3">
                            <div class="d-flex gap-3">
                                <div class="fs-4 pt-1">
                                    <i class="bi <?= $iconClass ?>"></i>
                                </div>
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <h6 class="fw-bold mb-0 text-dark"><?= sanitize($notif['judul']) ?></h6>
                                        <?php if ($isUnread): ?>
                                            <span class="badge bg-primary rounded-pill" style="font-size: 0.65rem;">Belum Dibaca</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border rounded-pill" style="font-size: 0.65rem;">Sudah Dibaca</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="small text-secondary mb-2"><?= nl2br(sanitize($notif['pesan'])) ?></p>
                                    <div class="d-flex align-items-center gap-3 small text-muted">
                                        <span><i class="bi bi-clock me-1"></i><?= date('d M Y, H:i', strtotime($notif['created_at'])) ?></span>
                                        <?php if (!empty($notif['link'])): ?>
                                            <a href="<?= BASE_URL . ltrim(sanitize($notif['link']), '/') ?>" class="text-decoration-none fw-semibold">
                                                Lihat Detail <i class="bi bi-arrow-right"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <?php if ($isUnread): ?>
                                <form method="POST" action="" class="text-nowrap">
                                    <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="notif_action" value="mark_one">
                                    <input type="hidden" name="id" value="<?= (int) $notif['id'] ?>">
                                    <button type="submit" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-check2 me-1"></i>Tandai Dibaca
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
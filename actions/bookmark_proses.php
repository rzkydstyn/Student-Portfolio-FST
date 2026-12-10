<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('portfolio/index.php');
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect('portfolio/index.php');
}

$userId = (int) $_SESSION['user_id'];
$action = (string) ($_POST['action'] ?? 'toggle');
$targetId = (int) ($_POST['target_mahasiswa_id'] ?? 0);

$redirectTarget = $targetId > 0
    ? 'portfolio/detail.php?id=' . $targetId
    : 'portfolio/index.php';

if (!in_array($action, ['toggle', 'remove'], true)) {
    setFlash('danger', 'Aksi bookmark tidak valid.');
    redirect($redirectTarget);
}

if ($targetId <= 0) {
    setFlash('danger', 'Mahasiswa yang dipilih tidak valid.');
    redirect('portfolio/index.php');
}

if ($targetId === $userId) {
    setFlash('warning', 'Anda tidak dapat menyimpan portofolio sendiri.');
    redirect($redirectTarget);
}

// Pastikan akun target masih ada.
$stmtTarget = $pdo->prepare(
    'SELECT mp.user_id, mp.nama_lengkap, mp.is_public
     FROM mahasiswa_profiles mp
     INNER JOIN users u ON u.id = mp.user_id
     WHERE mp.user_id = :user_id AND u.is_active = 1
     LIMIT 1'
);
$stmtTarget->execute([':user_id' => $targetId]);
$target = $stmtTarget->fetch();

if (!$target) {
    setFlash('danger', 'Mahasiswa yang dipilih tidak ditemukan.');
    redirect('portfolio/index.php');
}

$stmtExisting = $pdo->prepare(
    'SELECT id FROM bookmarks WHERE user_id = :user_id AND target_mahasiswa_id = :target LIMIT 1'
);
$stmtExisting->execute([':user_id' => $userId, ':target' => $targetId]);
$existingBookmarkId = $stmtExisting->fetchColumn();

if ($action === 'remove' || ($action === 'toggle' && $existingBookmarkId !== false)) {
    $stmtDelete = $pdo->prepare(
        'DELETE FROM bookmarks WHERE user_id = :user_id AND target_mahasiswa_id = :target'
    );
    $stmtDelete->execute([':user_id' => $userId, ':target' => $targetId]);

    logActivity(
        $pdo,
        $userId,
        'REMOVE_BOOKMARK',
        'Menghapus bookmark portofolio ' . $target['nama_lengkap'] . '.'
    );

    setFlash('success', 'Bookmark portofolio ' . $target['nama_lengkap'] . ' telah dihapus.');
    redirect($action === 'remove' ? 'portfolio/bookmark.php' : $redirectTarget);
}

if ((int) $target['is_public'] !== 1) {
    setFlash('warning', 'Portofolio mahasiswa tersebut sedang privat dan tidak dapat disimpan.');
    redirect($redirectTarget);
}

$stmtInsert = $pdo->prepare(
    'INSERT INTO bookmarks (user_id, target_mahasiswa_id) VALUES (:user_id, :target)'
);
$stmtInsert->execute([':user_id' => $userId, ':target' => $targetId]);

logActivity(
    $pdo,
    $userId,
    'ADD_BOOKMARK',
    'Menyimpan bookmark portofolio ' . $target['nama_lengkap'] . '.'
);

setFlash('success', 'Portofolio ' . $target['nama_lengkap'] . ' berhasil disimpan ke bookmark.');
redirect($redirectTarget);

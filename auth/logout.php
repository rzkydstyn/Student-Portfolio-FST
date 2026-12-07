<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

if (isLoggedIn()) {
    $userId = (int) $_SESSION['user_id'];
    $role = $_SESSION['role'] ?? 'unknown';

    logActivity(
        $pdo,
        $userId,
        'LOGOUT',
        'Pengguna (' . $role . ') keluar dari sistem.'
    );
}

$savedLang = $_SESSION['lang'] ?? 'id';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

session_start();
$_SESSION['lang'] = $savedLang;
setFlash('info', 'Anda telah berhasil keluar dari sistem.');

redirect('auth/login.php');
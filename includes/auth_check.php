<?php
declare(strict_types=1);

if (!defined('BASE_URL')) {
    require_once dirname(__DIR__) . '/config/app.php';
}

/**
 * Memastikan pengguna sudah login dan akunnya masih aktif.
 */
function requireLogin(): void
{
    global $pdo;

    if (!isLoggedIn()) {
        setFlash('warning', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
        redirect('auth/login.php');
    }

    $stmt = $pdo->prepare('SELECT id, role, is_active FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        $_SESSION = [];
        session_destroy();
        session_start();
        setFlash('danger', 'Akun Anda tidak aktif atau tidak ditemukan. Silakan hubungi Admin FST.');
        redirect('auth/login.php');
    }

    $_SESSION['role'] = $user['role'];
}

/**
 * Membatasi akses halaman berdasarkan role tertentu ('admin', 'mahasiswa', atau array role).
 *
 * @param string|array<int, string> $allowedRoles
 */
function requireRole(string|array $allowedRoles): void
{
    requireLogin();

    $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];
    $currentRole = $_SESSION['role'] ?? '';

    if (!in_array($currentRole, $roles, true)) {
        setFlash('danger', 'Anda tidak memiliki izin untuk mengakses halaman tersebut.');
        if ($currentRole === 'admin') {
            redirect('admin/dashboard.php');
        }
        redirect('mahasiswa/dashboard.php');
    }
}

/**
 * Mengarahkan pengguna yang sudah login agar tidak mengakses halaman login/register lagi.
 */
function requireGuest(): void
{
    if (isLoggedIn()) {
        if (isAdmin()) {
            redirect('admin/dashboard.php');
        }
        redirect('mahasiswa/dashboard.php');
    }
}

// Otomatis jalankan pengecekan jika variabel $requiredRole didefinisikan sebelum include
if (isset($requiredRole)) {
    requireRole($requiredRole);
}
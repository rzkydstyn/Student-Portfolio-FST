<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

// Konstanta aplikasi
define('BASE_URL', 'http://localhost/student-portfolio/');
define('APP_NAME', 'FST Student Portfolio');
define('ROOT_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);

// Muat koneksi database
require_once __DIR__ . '/database.php';

// Pengaturan bahasa (ID / EN)
$allowedLangs = ['id', 'en'];
if (isset($_GET['lang']) && in_array($_GET['lang'], $allowedLangs, true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

$currentLang = $_SESSION['lang'] ?? 'id';
$langFile = ROOT_PATH . 'lang' . DIRECTORY_SEPARATOR . $currentLang . '.php';

if (!file_exists($langFile)) {
    $currentLang = 'id';
    $langFile = ROOT_PATH . 'lang' . DIRECTORY_SEPARATOR . 'id.php';
}

/** @var array<string, string> $LANG */
$LANG = require $langFile;

/**
 * Mengambil teks terjemahan berdasarkan key.
 */
function t(string $key, ?string $fallback = null): string
{
    global $LANG;
    return $LANG[$key] ?? ($fallback ?? $key);
}

/**
 * Membersihkan input string dari karakter berbahaya (XSS).
 */
function sanitize(?string $value): string
{
    if ($value === null) {
        return '';
    }
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

/**
 * Mengarahkan pengguna ke path internal atau URL eksternal.
 */
function redirect(string $path): never
{
    if (preg_match('#^https?://#i', $path)) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . BASE_URL . ltrim($path, '/'));
    }
    exit;
}

/**
 * Menyimpan pesan flash ke dalam session.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus pesan flash dari session.
 */
function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Memeriksa status login pengguna.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

/**
 * Memeriksa apakah pengguna yang login adalah admin.
 */
function isAdmin(): bool
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Mencatat aktivitas pengguna ke tabel activity_logs.
 */
function logActivity(PDO $pdo, ?int $userId, string $action, string $description): bool
{
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255);

    $stmt = $pdo->prepare(
        'INSERT INTO activity_logs (user_id, action, description, ip_address, user_agent)
         VALUES (:user_id, :action, :description, :ip_address, :user_agent)'
    );

    return $stmt->execute([
        ':user_id'     => $userId,
        ':action'      => $action,
        ':description' => $description,
        ':ip_address'  => $ipAddress,
        ':user_agent'  => $userAgent,
    ]);
}

/**
 * Membuat notifikasi baru untuk pengguna tertentu.
 */
function createNotification(PDO $pdo, int $userId, string $judul, string $pesan, ?string $link = null): bool
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, judul, pesan, link)
         VALUES (:user_id, :judul, :pesan, :link)'
    );

    return $stmt->execute([
        ':user_id' => $userId,
        ':judul'   => $judul,
        ':pesan'   => $pesan,
        ':link'    => $link,
    ]);
}

/**
 * Menghitung jumlah notifikasi yang belum dibaca oleh pengguna.
 */
function getUnreadNotificationCount(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0'
    );
    $stmt->execute([':user_id' => $userId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Mengambil daftar notifikasi terbaru milik pengguna untuk dropdown navbar.
 */
function getRecentNotifications(PDO $pdo, int $userId, int $limit = 5): array
{
    $stmt = $pdo->prepare(
        'SELECT id, judul, pesan, link, is_read, created_at
         FROM notifications
         WHERE user_id = :user_id
         ORDER BY created_at DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Membangun URL saat ini dengan parameter bahasa baru tanpa menghilangkan query lain.
 */
function buildLangUrl(string $langCode): string
{
    $queryParams = $_GET;
    $queryParams['lang'] = $langCode;
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    return $path . '?' . http_build_query($queryParams);
}
<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

// Konstanta aplikasi
// BASE_URL dideteksi otomatis dari lokasi proyek di dalam DocumentRoot,
// sehingga aplikasi tetap berjalan meskipun nama folder proyek berbeda.
// Nilai fallback dipertahankan sesuai konfigurasi deployment yang didokumentasikan.
$appBaseUrl = 'http://localhost/student-portfolio/';
$documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
$projectRoot = dirname(__DIR__);

if (PHP_SAPI !== 'cli' && $documentRoot !== '') {
    $documentRootReal = realpath($documentRoot);
    $projectRootReal = realpath($projectRoot);

    if ($documentRootReal !== false && $projectRootReal !== false) {
        $normalizedDocumentRoot = rtrim(str_replace('\\', '/', $documentRootReal), '/');
        $normalizedProjectRoot = rtrim(str_replace('\\', '/', $projectRootReal), '/');

        $isInsideDocumentRoot = $normalizedDocumentRoot !== ''
            && (
                $normalizedProjectRoot === $normalizedDocumentRoot
                || str_starts_with($normalizedProjectRoot, $normalizedDocumentRoot . '/')
            );

        if ($isInsideDocumentRoot) {
            $relativePath = substr($normalizedProjectRoot, strlen($normalizedDocumentRoot));
            $relativePath = '/' . trim(str_replace('\\', '/', $relativePath), '/');
            if ($relativePath !== '/') {
                $relativePath .= '/';
            }

            $requestHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
            if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $requestHost)) {
                $requestHost = 'localhost';
            }

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $appBaseUrl = $scheme . '://' . $requestHost . ($relativePath === '/' ? '/' : $relativePath);
        }
    }
}

define('BASE_URL', $appBaseUrl);
define('APP_NAME', 'FST Student Portfolio');
define('ROOT_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);

// Kode rahasia untuk pendaftaran akun admin.
// Dapat diganti melalui environment variable ADMIN_REGISTRATION_CODE.
define(
    'ADMIN_REGISTRATION_CODE',
    (getenv('ADMIN_REGISTRATION_CODE') !== false && getenv('ADMIN_REGISTRATION_CODE') !== '')
        ? (string) getenv('ADMIN_REGISTRATION_CODE')
        : 'FST-ADMIN-2026'
);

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
 * Membangun URL foto profil mahasiswa dengan fallback avatar default.
 */
function profilePhotoUrl(?string $fileName): string
{
    $fileName = trim((string) $fileName);

    if ($fileName !== '' && $fileName !== 'default-avatar.png') {
        $photoPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'profil' . DIRECTORY_SEPARATOR . $fileName;
        if (is_file($photoPath)) {
            return BASE_URL . 'uploads/profil/' . rawurlencode($fileName);
        }
    }

    if (is_file(ROOT_PATH . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'default-avatar.png')) {
        return BASE_URL . 'assets/img/default-avatar.png';
    }

    return 'data:image/svg+xml;utf8,' . rawurlencode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160" viewBox="0 0 160 160">'
        . '<rect width="160" height="160" fill="#e2e8f0"/>'
        . '<circle cx="80" cy="60" r="30" fill="#94a3b8"/>'
        . '<path d="M30 145 C30 112, 130 112, 130 145 Z" fill="#94a3b8"/>'
        . '</svg>'
    );
}

/**
 * Mengambil inisial nama untuk ditampilkan pada avatar fallback.
 */
function nameInitials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $initials = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
    }

    return $initials !== '' ? $initials : '?';
}

/**
 * Kelas badge Bootstrap untuk kategori prestasi.
 */
function categoryBadgeClass(string $category): string
{
    return match ($category) {
        'Akademik'                => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
        'Nonakademik'             => 'bg-info-subtle text-info-emphasis border border-info-subtle',
        'Penelitian'              => 'bg-success-subtle text-success-emphasis border border-success-subtle',
        'Kompetisi'               => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'Organisasi'              => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
        'Pelatihan'               => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        'Pengabdian Masyarakat'   => 'bg-dark-subtle text-dark-emphasis border border-dark-subtle',
        default                   => 'bg-light text-dark border',
    };
}

/**
 * Kelas badge Bootstrap untuk status verifikasi prestasi.
 */
function statusBadgeClass(string $status): string
{
    return match ($status) {
        'Terverifikasi' => 'bg-success',
        'Ditolak'       => 'bg-danger',
        default         => 'bg-warning text-dark',
    };
}

/**
 * Label status verifikasi prestasi (mengikuti istilah resmi pada database).
 */
function verificationStatusLabel(string $status): string
{
    return match ($status) {
        'Terverifikasi'       => 'Terverifikasi',
        'Ditolak'             => 'Ditolak',
        'Menunggu Verifikasi' => 'Menunggu Verifikasi',
        default               => $status,
    };
}

/**
 * Ikon Bootstrap untuk status verifikasi.
 */
function verificationStatusIcon(string $status): string
{
    return match ($status) {
        'Terverifikasi'      => 'bi-patch-check-fill',
        'Ditolak'            => 'bi-x-octagon-fill',
        'Menunggu Verifikasi' => 'bi-hourglass-split',
        default              => 'bi-info-circle',
    };
}

/**
 * Penjelasan singkat status verifikasi untuk mahasiswa.
 */
function verificationStatusDescription(string $status): string
{
    return match ($status) {
        'Terverifikasi'      => 'Prestasi telah diperiksa dan disetujui oleh Admin FST.',
        'Ditolak'            => 'Pengajuan tidak disetujui. Perbaiki data/berkas lalu ajukan ulang.',
        'Menunggu Verifikasi' => 'Pengajuan sedang dalam proses verifikasi Admin FST.',
        default              => '',
    };
}

/**
 * Merender badge status verifikasi beserta ikonnya.
 */
function verificationBadge(string $status, string $extraClass = ''): string
{
    $class = trim('badge ' . statusBadgeClass($status) . ' ' . $extraClass);
    $description = verificationStatusDescription($status);

    return '<span class="' . $class . '"'
        . ($description !== '' ? ' title="' . sanitize($description) . '"' : '')
        . '>'
        . '<i class="bi ' . verificationStatusIcon($status) . ' me-1"></i>'
        . sanitize(verificationStatusLabel($status))
        . '</span>';
}

/**
 * Batas bawah tanggal data yang dianggap wajar.
 */
function minimumDataDate(): string
{
    return '2000-01-01';
}

/**
 * Batas atas tanggal data: tidak boleh melebihi hari ini.
 */
function maximumDataDate(): string
{
    return date('Y-m-d');
}

/**
 * Memvalidasi tanggal berformat Y-m-d beserta batas rentangnya.
 */
function parseValidDate(?string $value, ?string $minDate = null, ?string $maxDate = null): ?DateTimeImmutable
{
    $value = trim((string) $value);

    if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $lastErrors = DateTimeImmutable::getLastErrors();

    if ($date === false
        || ($lastErrors !== false && ($lastErrors['warning_count'] > 0 || $lastErrors['error_count'] > 0))
        || $date->format('Y-m-d') !== $value
    ) {
        return null;
    }

    if ($minDate !== null) {
        $minimum = DateTimeImmutable::createFromFormat('!Y-m-d', $minDate);
        if ($minimum !== false && $date < $minimum) {
            return null;
        }
    }

    if ($maxDate !== null) {
        $maximum = DateTimeImmutable::createFromFormat('!Y-m-d', $maxDate);
        if ($maximum !== false && $date > $maximum) {
            return null;
        }
    }

    return $date;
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
<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('mahasiswa/profil.php');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect('mahasiswa/profil.php');
}

$userId = (int) $_SESSION['user_id'];

$daftarProdi = [
    'Teknik Informatika',
    'Sistem Informasi',
    'Matematika',
    'Biologi',
    'Kimia',
    'Fisika',
    'Agribisnis',
    'Teknik Pertambangan',
];

$namaLengkap  = trim($_POST['nama_lengkap'] ?? '');
$nim          = trim($_POST['nim'] ?? '');
$prodi        = trim($_POST['prodi'] ?? '');
$angkatan     = (int) ($_POST['angkatan'] ?? 0);
$email        = trim($_POST['email'] ?? '');
$noHp         = trim($_POST['no_hp'] ?? '');
$bio          = trim($_POST['bio'] ?? '');
$skills       = trim($_POST['skills'] ?? '');
$linkedinUrl  = trim($_POST['linkedin_url'] ?? '');
$githubUrl    = trim($_POST['github_url'] ?? '');
$portfolioUrl = trim($_POST['portfolio_url'] ?? '');
$isPublic     = isset($_POST['is_public']) ? 1 : 0;

$errors = [];

if ($namaLengkap === '' || mb_strlen($namaLengkap) < 3) {
    $errors[] = 'Nama lengkap minimal 3 karakter.';
}

if ($nim === '' || !preg_match('/^[0-9A-Za-z\-]{5,25}$/', $nim)) {
    $errors[] = 'Format NIM tidak valid (5-25 karakter).';
}

if (!in_array($prodi, $daftarProdi, true)) {
    $errors[] = 'Program Studi yang dipilih tidak valid.';
}

$currentYear = (int) date('Y');
if ($angkatan < 2015 || $angkatan > $currentYear + 1) {
    $errors[] = 'Tahun angkatan tidak valid.';
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Format email tidak valid.';
}

if ($noHp !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $noHp)) {
    $errors[] = 'Format nomor HP tidak valid.';
}

foreach (['LinkedIn' => $linkedinUrl, 'GitHub' => $githubUrl, 'Website' => $portfolioUrl] as $label => $url) {
    if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) {
        $errors[] = "URL {$label} tidak valid.";
    }
}

// Cek duplikasi email & NIM milik pengguna lain
if (empty($errors)) {
    $stmtCheckEmail = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1');
    $stmtCheckEmail->execute([':email' => $email, ':id' => $userId]);
    if ($stmtCheckEmail->fetch()) {
        $errors[] = 'Email sudah digunakan oleh akun lain.';
    }

    $stmtCheckNim = $pdo->prepare('SELECT id FROM mahasiswa_profiles WHERE nim = :nim AND user_id != :user_id LIMIT 1');
    $stmtCheckNim->execute([':nim' => $nim, ':user_id' => $userId]);
    if ($stmtCheckNim->fetch()) {
        $errors[] = 'NIM sudah digunakan oleh mahasiswa lain.';
    }
}

// Ambil nama foto lama dari database
$stmtOld = $pdo->prepare('SELECT foto_profil FROM mahasiswa_profiles WHERE user_id = :user_id LIMIT 1');
$stmtOld->execute([':user_id' => $userId]);
$oldPhoto = (string) ($stmtOld->fetchColumn() ?: 'default-avatar.png');
$newPhotoName = $oldPhoto;
$uploadedNewFile = false;

// Proses upload foto profil jika ada file yang dikirim
if (empty($errors) && isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['foto_profil'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Gagal mengunggah foto profil. Kode error: ' . (int) $file['error'];
    } else {
        $maxSize = 2 * 1024 * 1024; // 2MB
        if ($file['size'] > $maxSize) {
            $errors[] = 'Ukuran foto profil tidak boleh melebihi 2MB.';
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        $allowedMimeMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
        ];

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png'];

        if (!isset($allowedMimeMap[$mimeType]) || !in_array($ext, $allowedExt, true)) {
            $errors[] = 'Format foto profil hanya diperbolehkan JPG atau PNG.';
        }

        if (empty($errors)) {
            $uploadDir = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'profil' . DIRECTORY_SEPARATOR;
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                $errors[] = 'Folder penyimpanan foto profil gagal dibuat.';
            } else {
                $safeExt = $allowedMimeMap[$mimeType];
                $newPhotoName = 'profil_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $safeExt;
                $destination = $uploadDir . $newPhotoName;

                if (!move_uploaded_file($file['tmp_name'], $destination)) {
                    $errors[] = 'Gagal memindahkan file foto profil ke server.';
                } else {
                    $uploadedNewFile = true;
                }
            }
        }
    }
}

if (!empty($errors)) {
    setFlash('danger', implode(' ', $errors));
    redirect('mahasiswa/profil.php');
}

// Simpan pembaruan ke database
try {
    $pdo->beginTransaction();

    $stmtUpdateUser = $pdo->prepare('UPDATE users SET email = :email WHERE id = :id');
    $stmtUpdateUser->execute([
        ':email' => $email,
        ':id'    => $userId,
    ]);

    $stmtUpdateProfile = $pdo->prepare(
        'UPDATE mahasiswa_profiles
         SET nim = :nim,
             nama_lengkap = :nama_lengkap,
             prodi = :prodi,
             angkatan = :angkatan,
             bio = :bio,
             foto_profil = :foto_profil,
             no_hp = :no_hp,
             linkedin_url = :linkedin_url,
             github_url = :github_url,
             portfolio_url = :portfolio_url,
             skills = :skills,
             is_public = :is_public
         WHERE user_id = :user_id'
    );
    $stmtUpdateProfile->execute([
        ':nim'           => $nim,
        ':nama_lengkap'  => $namaLengkap,
        ':prodi'         => $prodi,
        ':angkatan'      => $angkatan,
        ':bio'           => $bio !== '' ? $bio : null,
        ':foto_profil'   => $newPhotoName,
        ':no_hp'         => $noHp !== '' ? $noHp : null,
        ':linkedin_url'  => $linkedinUrl !== '' ? $linkedinUrl : null,
        ':github_url'    => $githubUrl !== '' ? $githubUrl : null,
        ':portfolio_url' => $portfolioUrl !== '' ? $portfolioUrl : null,
        ':skills'        => $skills !== '' ? $skills : null,
        ':is_public'     => $isPublic,
        ':user_id'       => $userId,
    ]);

    logActivity(
        $pdo,
        $userId,
        'UPDATE_PROFIL',
        'Memperbarui informasi profil mahasiswa (' . $namaLengkap . ').'
    );

    $pdo->commit();

    // Hapus file foto lama jika upload foto baru berhasil
    if ($uploadedNewFile && $oldPhoto !== '' && $oldPhoto !== 'default-avatar.png') {
        $oldPhotoPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'profil' . DIRECTORY_SEPARATOR . $oldPhoto;
        if (file_exists($oldPhotoPath)) {
            unlink($oldPhotoPath);
        }
    }

    // Perbarui session
    $_SESSION['email'] = $email;
    $_SESSION['nama_lengkap'] = $namaLengkap;
    $_SESSION['foto_profil'] = $newPhotoName;

    setFlash('success', 'Profil Anda berhasil diperbarui.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Hapus file baru jika transaksi database gagal
    if ($uploadedNewFile) {
        $failedFilePath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'profil' . DIRECTORY_SEPARATOR . $newPhotoName;
        if (file_exists($failedFilePath)) {
            unlink($failedFilePath);
        }
    }

    setFlash('danger', 'Terjadi kesalahan saat memperbarui profil. Silakan coba lagi.');
}

redirect('mahasiswa/profil.php');
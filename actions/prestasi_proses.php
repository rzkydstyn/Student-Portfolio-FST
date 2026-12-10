<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('mahasiswa/prestasi.php');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect('mahasiswa/prestasi.php');
}

$userId = (int) $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

$kategoriList = [
    'Akademik',
    'Nonakademik',
    'Penelitian',
    'Kompetisi',
    'Organisasi',
    'Pelatihan',
    'Pengabdian Masyarakat',
];

$tingkatList = [
    'Lokal',
    'Regional',
    'Nasional',
    'Internasional',
];

/**
 * Helper upload file dengan validasi MIME dan ukuran.
 *
 * @param array<string, mixed> $file
 * @param array<string, string> $allowedMimeMap
 * @param array<int, string> $allowedExts
 * @return array{success: bool, filename?: string, error?: string}
 */
function handleUploadPrestasi(
    array $file,
    string $subFolder,
    string $prefix,
    int $userId,
    array $allowedMimeMap,
    array $allowedExts,
    int $maxSizeBytes
): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Gagal mengunggah file (Kode error: ' . (int) $file['error'] . ').'];
    }

    if ($file['size'] > $maxSizeBytes) {
        $maxMb = round($maxSizeBytes / (1024 * 1024), 1);
        return ['success' => false, 'error' => "Ukuran file melebihi batas maksimal {$maxMb}MB."];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowedMimeMap[$mimeType]) || !in_array($ext, $allowedExts, true)) {
        return ['success' => false, 'error' => 'Format file tidak diizinkan.'];
    }

    $targetDir = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . $subFolder . DIRECTORY_SEPARATOR;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return ['success' => false, 'error' => 'Folder tujuan upload gagal dibuat.'];
    }

    $safeExt  = $allowedMimeMap[$mimeType];
    $filename = $prefix . '_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $safeExt;
    $destPath = $targetDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'error' => 'Gagal memindahkan file ke server.'];
    }

    return ['success' => true, 'filename' => $filename];
}

/**
 * Mengirim notifikasi ke semua akun Admin aktif saat ada pengajuan prestasi baru/perbaikan.
 */
function notifyAdminsPrestasi(PDO $pdo, string $namaMahasiswa, string $judulPrestasi, bool $isResubmit = false): void
{
    $stmtAdmins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1");
    $adminIds = $stmtAdmins->fetchAll(PDO::FETCH_COLUMN);

    $notifTitle = $isResubmit ? 'Perbaikan Pengajuan Prestasi' : 'Pengajuan Prestasi Baru';
    $notifBody  = $isResubmit
        ? "{$namaMahasiswa} memperbarui pengajuan prestasi \"{$judulPrestasi}\" untuk diverifikasi ulang."
        : "{$namaMahasiswa} mengajukan prestasi baru \"{$judulPrestasi}\" untuk diverifikasi.";

    foreach ($adminIds as $adminId) {
        createNotification($pdo, (int) $adminId, $notifTitle, $notifBody, 'admin/verifikasi.php');
    }
}

// -------------------------------------------------------------------------
// AKSI DELETE
// -------------------------------------------------------------------------
if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);

    $stmtFind = $pdo->prepare('SELECT id, judul, file_sertifikat, foto_dokumentasi FROM prestasi WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtFind->execute([':id' => $id, ':user_id' => $userId]);
    $row = $stmtFind->fetch();

    if (!$row) {
        setFlash('danger', 'Data prestasi tidak ditemukan atau bukan milik Anda.');
        redirect('mahasiswa/prestasi.php');
    }

    $stmtDel = $pdo->prepare('DELETE FROM prestasi WHERE id = :id AND user_id = :user_id');
    $stmtDel->execute([':id' => $id, ':user_id' => $userId]);

    if (!empty($row['file_sertifikat'])) {
        $certPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat' . DIRECTORY_SEPARATOR . $row['file_sertifikat'];
        if (file_exists($certPath)) {
            unlink($certPath);
        }
    }

    if (!empty($row['foto_dokumentasi'])) {
        $docPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'dokumentasi' . DIRECTORY_SEPARATOR . $row['foto_dokumentasi'];
        if (file_exists($docPath)) {
            unlink($docPath);
        }
    }

    logActivity($pdo, $userId, 'DELETE_PRESTASI', 'Menghapus prestasi: ' . $row['judul']);
    setFlash('success', 'Data prestasi berhasil dihapus.');
    redirect('mahasiswa/prestasi.php');
}

// -------------------------------------------------------------------------
// AKSI CREATE / UPDATE
// -------------------------------------------------------------------------
if (!in_array($action, ['create', 'update'], true)) {
    setFlash('danger', 'Aksi tidak dikenali.');
    redirect('mahasiswa/prestasi.php');
}

$id               = (int) ($_POST['id'] ?? 0);
$judul            = trim($_POST['judul'] ?? '');
$peringkat        = trim($_POST['peringkat'] ?? '');
$kategori         = trim($_POST['kategori'] ?? '');
$tingkat          = trim($_POST['tingkat'] ?? '');
$penyelenggara    = trim($_POST['penyelenggara'] ?? '');
$tanggalPerolehan = trim($_POST['tanggal_perolehan'] ?? '');
$deskripsi        = trim($_POST['deskripsi'] ?? '');

$errors = [];

if ($judul === '' || mb_strlen($judul) < 3) {
    $errors[] = 'Nama kegiatan/prestasi minimal 3 karakter.';
}
if ($peringkat === '') {
    $errors[] = 'Peringkat/capaian wajib diisi.';
}
if (!in_array($kategori, $kategoriList, true)) {
    $errors[] = 'Kategori prestasi tidak valid.';
}
if (!in_array($tingkat, $tingkatList, true)) {
    $errors[] = 'Tingkat kompetisi tidak valid.';
}
if ($penyelenggara === '') {
    $errors[] = 'Penyelenggara wajib diisi.';
}
if ($tanggalPerolehan === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalPerolehan)) {
    $errors[] = 'Tanggal perolehan wajib diisi dengan format yang valid.';
} elseif (parseValidDate($tanggalPerolehan, minimumDataDate(), maximumDataDate()) === null) {
    $errors[] = 'Tanggal perolehan tidak valid. Gunakan tahun antara 2000 dan ' . date('Y') . ' serta tidak melebihi hari ini.';
}

$existing = null;
if ($action === 'update') {
    $stmtExisting = $pdo->prepare('SELECT * FROM prestasi WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtExisting->execute([':id' => $id, ':user_id' => $userId]);
    $existing = $stmtExisting->fetch();

    if (!$existing) {
        setFlash('danger', 'Data prestasi tidak ditemukan.');
        redirect('mahasiswa/prestasi.php');
    }
}

$hasNewCert = isset($_FILES['file_sertifikat']) && $_FILES['file_sertifikat']['error'] !== UPLOAD_ERR_NO_FILE;
$hasNewDoc  = isset($_FILES['foto_dokumentasi']) && $_FILES['foto_dokumentasi']['error'] !== UPLOAD_ERR_NO_FILE;

if ($action === 'create' && !$hasNewCert) {
    $errors[] = 'File sertifikat/piagam wajib diunggah.';
}

if (!empty($errors)) {
    setFlash('danger', implode(' ', $errors));
    redirect($action === 'update' ? 'mahasiswa/prestasi.php?edit=' . $id : 'mahasiswa/prestasi.php');
}

$newCertFilename = $existing['file_sertifikat'] ?? null;
$newDocFilename  = $existing['foto_dokumentasi'] ?? null;
$uploadedCert    = false;
$uploadedDoc     = false;

// Proses upload sertifikat (PDF, JPG, PNG - maks 5MB)
if ($hasNewCert) {
    $certUpload = handleUploadPrestasi(
        $_FILES['file_sertifikat'],
        'sertifikat',
        'sertifikat',
        $userId,
        [
            'application/pdf' => 'pdf',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
        ],
        ['pdf', 'jpg', 'jpeg', 'png'],
        5 * 1024 * 1024
    );

    if (!$certUpload['success']) {
        setFlash('danger', 'Sertifikat: ' . $certUpload['error']);
        redirect($action === 'update' ? 'mahasiswa/prestasi.php?edit=' . $id : 'mahasiswa/prestasi.php');
    }

    $newCertFilename = $certUpload['filename'];
    $uploadedCert    = true;
}

// Proses upload foto dokumentasi (JPG, PNG - maks 3MB)
if ($hasNewDoc) {
    $docUpload = handleUploadPrestasi(
        $_FILES['foto_dokumentasi'],
        'dokumentasi',
        'dokumentasi',
        $userId,
        [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
        ],
        ['jpg', 'jpeg', 'png'],
        3 * 1024 * 1024
    );

    if (!$docUpload['success']) {
        // Bersihkan sertifikat yang baru terupload jika dokumentasi gagal
        if ($uploadedCert && $newCertFilename !== null) {
            @unlink(ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat' . DIRECTORY_SEPARATOR . $newCertFilename);
        }
        setFlash('danger', 'Foto Dokumentasi: ' . $docUpload['error']);
        redirect($action === 'update' ? 'mahasiswa/prestasi.php?edit=' . $id : 'mahasiswa/prestasi.php');
    }

    $newDocFilename = $docUpload['filename'];
    $uploadedDoc    = true;
}

$namaMahasiswa = $_SESSION['nama_lengkap'] ?? $_SESSION['email'] ?? 'Mahasiswa';

try {
    if ($action === 'create') {
        $stmtInsert = $pdo->prepare(
            'INSERT INTO prestasi
                (user_id, judul, kategori, tingkat, penyelenggara, tanggal_perolehan, peringkat, deskripsi, file_sertifikat, foto_dokumentasi, status)
             VALUES
                (:user_id, :judul, :kategori, :tingkat, :penyelenggara, :tanggal_perolehan, :peringkat, :deskripsi, :file_sertifikat, :foto_dokumentasi, "Menunggu Verifikasi")'
        );
        $stmtInsert->execute([
            ':user_id'           => $userId,
            ':judul'             => $judul,
            ':kategori'          => $kategori,
            ':tingkat'           => $tingkat,
            ':penyelenggara'     => $penyelenggara,
            ':tanggal_perolehan' => $tanggalPerolehan,
            ':peringkat'         => $peringkat,
            ':deskripsi'         => $deskripsi !== '' ? $deskripsi : null,
            ':file_sertifikat'   => $newCertFilename,
            ':foto_dokumentasi'  => $newDocFilename,
        ]);

        logActivity($pdo, $userId, 'CREATE_PRESTASI', 'Menambahkan prestasi baru: ' . $judul);
        notifyAdminsPrestasi($pdo, $namaMahasiswa, $judul, false);

        setFlash('success', 'Prestasi berhasil ditambahkan dan sedang menunggu verifikasi Admin FST.');
    } else {
        $stmtUpdate = $pdo->prepare(
            'UPDATE prestasi
             SET judul = :judul,
                 kategori = :kategori,
                 tingkat = :tingkat,
                 penyelenggara = :penyelenggara,
                 tanggal_perolehan = :tanggal_perolehan,
                 peringkat = :peringkat,
                 deskripsi = :deskripsi,
                 file_sertifikat = :file_sertifikat,
                 foto_dokumentasi = :foto_dokumentasi,
                 status = "Menunggu Verifikasi",
                 catatan_admin = NULL,
                 verified_by = NULL,
                 verified_at = NULL
             WHERE id = :id AND user_id = :user_id'
        );
        $stmtUpdate->execute([
            ':judul'             => $judul,
            ':kategori'          => $kategori,
            ':tingkat'           => $tingkat,
            ':penyelenggara'     => $penyelenggara,
            ':tanggal_perolehan' => $tanggalPerolehan,
            ':peringkat'         => $peringkat,
            ':deskripsi'         => $deskripsi !== '' ? $deskripsi : null,
            ':file_sertifikat'   => $newCertFilename,
            ':foto_dokumentasi'  => $newDocFilename,
            ':id'                => $id,
            ':user_id'           => $userId,
        ]);

        // Hapus file lama jika ada file baru yang menggantikannya
        if ($uploadedCert && !empty($existing['file_sertifikat'])) {
            $oldCertPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat' . DIRECTORY_SEPARATOR . $existing['file_sertifikat'];
            if (file_exists($oldCertPath)) {
                unlink($oldCertPath);
            }
        }
        if ($uploadedDoc && !empty($existing['foto_dokumentasi'])) {
            $oldDocPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'dokumentasi' . DIRECTORY_SEPARATOR . $existing['foto_dokumentasi'];
            if (file_exists($oldDocPath)) {
                unlink($oldDocPath);
            }
        }

        logActivity($pdo, $userId, 'UPDATE_PRESTASI', 'Memperbarui data prestasi ID #' . $id . ': ' . $judul);
        notifyAdminsPrestasi($pdo, $namaMahasiswa, $judul, true);

        setFlash('success', 'Data prestasi berhasil diperbarui dan diajukan ulang untuk verifikasi Admin.');
    }
} catch (Throwable $e) {
    if ($uploadedCert && $newCertFilename !== null) {
        @unlink(ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat' . DIRECTORY_SEPARATOR . $newCertFilename);
    }
    if ($uploadedDoc && $newDocFilename !== null) {
        @unlink(ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'dokumentasi' . DIRECTORY_SEPARATOR . $newDocFilename);
    }
    setFlash('danger', 'Terjadi kesalahan saat menyimpan data prestasi. Silakan coba lagi.');
}

redirect('mahasiswa/prestasi.php');
<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('mahasiswa/pelatihan.php');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect('mahasiswa/pelatihan.php');
}

$userId = (int) $_SESSION['user_id'];
$action = $_POST['action'] ?? '';
$uploadDir = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat_pelatihan' . DIRECTORY_SEPARATOR;

// -------------------------------------------------------------------------
// AKSI DELETE
// -------------------------------------------------------------------------
if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);

    $stmtFind = $pdo->prepare('SELECT id, nama_pelatihan, file_sertifikat FROM pelatihan WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtFind->execute([':id' => $id, ':user_id' => $userId]);
    $row = $stmtFind->fetch();

    if (!$row) {
        setFlash('danger', 'Data pelatihan tidak ditemukan.');
        redirect('mahasiswa/pelatihan.php');
    }

    $stmtDel = $pdo->prepare('DELETE FROM pelatihan WHERE id = :id AND user_id = :user_id');
    $stmtDel->execute([':id' => $id, ':user_id' => $userId]);

    if (!empty($row['file_sertifikat'])) {
        $certPath = $uploadDir . $row['file_sertifikat'];
        if (file_exists($certPath)) {
            unlink($certPath);
        }
    }

    logActivity($pdo, $userId, 'DELETE_PELATIHAN', 'Menghapus data pelatihan: ' . $row['nama_pelatihan']);
    setFlash('success', 'Data pelatihan berhasil dihapus.');
    redirect('mahasiswa/pelatihan.php');
}

// -------------------------------------------------------------------------
// AKSI CREATE / UPDATE
// -------------------------------------------------------------------------
if (!in_array($action, ['create', 'update'], true)) {
    setFlash('danger', 'Aksi tidak dikenali.');
    redirect('mahasiswa/pelatihan.php');
}

$id                 = (int) ($_POST['id'] ?? 0);
$namaPelatihan      = trim($_POST['nama_pelatihan'] ?? '');
$penyelenggara      = trim($_POST['penyelenggara'] ?? '');
$tanggalPelaksanaan = trim($_POST['tanggal_pelaksanaan'] ?? '');
$durasiJam          = max(0, (int) ($_POST['durasi_jam'] ?? 0));
$nomorSertifikat    = trim($_POST['nomor_sertifikat'] ?? '');
$deskripsi          = trim($_POST['deskripsi'] ?? '');

$errors = [];

if ($namaPelatihan === '' || mb_strlen($namaPelatihan) < 3) {
    $errors[] = 'Nama kegiatan/pelatihan minimal 3 karakter.';
}
if ($penyelenggara === '') {
    $errors[] = 'Penyelenggara wajib diisi.';
}
if ($tanggalPelaksanaan === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalPelaksanaan)) {
    $errors[] = 'Tanggal pelaksanaan wajib diisi dengan format yang valid.';
}

$existing = null;
if ($action === 'update') {
    $stmtExisting = $pdo->prepare('SELECT * FROM pelatihan WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtExisting->execute([':id' => $id, ':user_id' => $userId]);
    $existing = $stmtExisting->fetch();

    if (!$existing) {
        setFlash('danger', 'Data pelatihan tidak ditemukan.');
        redirect('mahasiswa/pelatihan.php');
    }
}

if (!empty($errors)) {
    setFlash('danger', implode(' ', $errors));
    redirect($action === 'update' ? 'mahasiswa/pelatihan.php?edit=' . $id : 'mahasiswa/pelatihan.php');
}

$newCertName  = $existing['file_sertifikat'] ?? null;
$uploadedCert = false;

if (isset($_FILES['file_sertifikat']) && $_FILES['file_sertifikat']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['file_sertifikat'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        setFlash('danger', 'Gagal mengunggah file sertifikat.');
        redirect($action === 'update' ? 'mahasiswa/pelatihan.php?edit=' . $id : 'mahasiswa/pelatihan.php');
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        setFlash('danger', 'Ukuran file sertifikat maksimal 5MB.');
        redirect($action === 'update' ? 'mahasiswa/pelatihan.php?edit=' . $id : 'mahasiswa/pelatihan.php');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowedMimeMap = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
    ];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!isset($allowedMimeMap[$mimeType]) || !in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
        setFlash('danger', 'Format sertifikat harus PDF, JPG, atau PNG.');
        redirect($action === 'update' ? 'mahasiswa/pelatihan.php?edit=' . $id : 'mahasiswa/pelatihan.php');
    }

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        setFlash('danger', 'Folder penyimpanan sertifikat pelatihan gagal dibuat.');
        redirect($action === 'update' ? 'mahasiswa/pelatihan.php?edit=' . $id : 'mahasiswa/pelatihan.php');
    }

    $newCertName = 'pelatihan_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimeMap[$mimeType];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $newCertName)) {
        setFlash('danger', 'Gagal memindahkan file sertifikat ke server.');
        redirect($action === 'update' ? 'mahasiswa/pelatihan.php?edit=' . $id : 'mahasiswa/pelatihan.php');
    }

    $uploadedCert = true;
}

try {
    if ($action === 'create') {
        $stmtInsert = $pdo->prepare(
            'INSERT INTO pelatihan
                (user_id, nama_pelatihan, penyelenggara, tanggal_pelaksanaan, durasi_jam, nomor_sertifikat, file_sertifikat, deskripsi)
             VALUES
                (:user_id, :nama_pelatihan, :penyelenggara, :tanggal_pelaksanaan, :durasi_jam, :nomor_sertifikat, :file_sertifikat, :deskripsi)'
        );
        $stmtInsert->execute([
            ':user_id'             => $userId,
            ':nama_pelatihan'      => $namaPelatihan,
            ':penyelenggara'       => $penyelenggara,
            ':tanggal_pelaksanaan' => $tanggalPelaksanaan,
            ':durasi_jam'          => $durasiJam,
            ':nomor_sertifikat'    => $nomorSertifikat !== '' ? $nomorSertifikat : null,
            ':file_sertifikat'     => $newCertName,
            ':deskripsi'           => $deskripsi !== '' ? $deskripsi : null,
        ]);

        logActivity($pdo, $userId, 'CREATE_PELATIHAN', 'Menambahkan pelatihan/seminar: ' . $namaPelatihan);
        setFlash('success', 'Data pelatihan/seminar berhasil ditambahkan.');
    } else {
        $stmtUpdate = $pdo->prepare(
            'UPDATE pelatihan
             SET nama_pelatihan = :nama_pelatihan,
                 penyelenggara = :penyelenggara,
                 tanggal_pelaksanaan = :tanggal_pelaksanaan,
                 durasi_jam = :durasi_jam,
                 nomor_sertifikat = :nomor_sertifikat,
                 file_sertifikat = :file_sertifikat,
                 deskripsi = :deskripsi
             WHERE id = :id AND user_id = :user_id'
        );
        $stmtUpdate->execute([
            ':nama_pelatihan'      => $namaPelatihan,
            ':penyelenggara'       => $penyelenggara,
            ':tanggal_pelaksanaan' => $tanggalPelaksanaan,
            ':durasi_jam'          => $durasiJam,
            ':nomor_sertifikat'    => $nomorSertifikat !== '' ? $nomorSertifikat : null,
            ':file_sertifikat'     => $newCertName,
            ':deskripsi'           => $deskripsi !== '' ? $deskripsi : null,
            ':id'                  => $id,
            ':user_id'             => $userId,
        ]);

        if ($uploadedCert && !empty($existing['file_sertifikat'])) {
            $oldPath = $uploadDir . $existing['file_sertifikat'];
            if (file_exists($oldPath)) {
                unlink($oldPath);
            }
        }

        logActivity($pdo, $userId, 'UPDATE_PELATIHAN', 'Memperbarui pelatihan/seminar ID #' . $id . ': ' . $namaPelatihan);
        setFlash('success', 'Data pelatihan/seminar berhasil diperbarui.');
    }
} catch (Throwable $e) {
    if ($uploadedCert && $newCertName !== null) {
        @unlink($uploadDir . $newCertName);
    }
    setFlash('danger', 'Terjadi kesalahan saat menyimpan data pelatihan.');
}

redirect('mahasiswa/pelatihan.php');
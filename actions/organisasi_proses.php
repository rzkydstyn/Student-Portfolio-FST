<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('mahasiswa/organisasi.php');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect('mahasiswa/organisasi.php');
}

$userId = (int) $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);

    $stmtFind = $pdo->prepare('SELECT id, nama_organisasi FROM organisasi WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtFind->execute([':id' => $id, ':user_id' => $userId]);
    $row = $stmtFind->fetch();

    if (!$row) {
        setFlash('danger', 'Data organisasi tidak ditemukan.');
        redirect('mahasiswa/organisasi.php');
    }

    $stmtDel = $pdo->prepare('DELETE FROM organisasi WHERE id = :id AND user_id = :user_id');
    $stmtDel->execute([':id' => $id, ':user_id' => $userId]);

    logActivity($pdo, $userId, 'DELETE_ORGANISASI', 'Menghapus pengalaman organisasi: ' . $row['nama_organisasi']);
    setFlash('success', 'Pengalaman organisasi berhasil dihapus.');
    redirect('mahasiswa/organisasi.php');
}

if (!in_array($action, ['create', 'update'], true)) {
    setFlash('danger', 'Aksi tidak valid.');
    redirect('mahasiswa/organisasi.php');
}

$id             = (int) ($_POST['id'] ?? 0);
$namaOrganisasi = trim($_POST['nama_organisasi'] ?? '');
$jabatan        = trim($_POST['jabatan'] ?? '');
$periodeMulai   = trim($_POST['periode_mulai'] ?? '');
$masihAktif     = isset($_POST['masih_aktif']) ? 1 : 0;
$periodeSelesai = $masihAktif === 1 ? '' : trim($_POST['periode_selesai'] ?? '');
$deskripsi      = trim($_POST['deskripsi'] ?? '');

$errors = [];

if ($namaOrganisasi === '' || mb_strlen($namaOrganisasi) < 2) {
    $errors[] = 'Nama organisasi wajib diisi.';
}
if ($jabatan === '' || mb_strlen($jabatan) < 2) {
    $errors[] = 'Jabatan wajib diisi.';
}
if ($periodeMulai === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodeMulai)) {
    $errors[] = 'Periode mulai wajib diisi dengan format tanggal yang valid.';
} elseif (parseValidDate($periodeMulai, minimumDataDate(), maximumDataDate()) === null) {
    $errors[] = 'Periode mulai tidak valid. Gunakan tahun antara 2000 dan ' . date('Y') . ' serta tidak melebihi hari ini.';
}
if ($masihAktif === 0 && $periodeSelesai !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodeSelesai)) {
        $errors[] = 'Format tanggal periode selesai tidak valid.';
    } elseif (parseValidDate($periodeSelesai, minimumDataDate(), maximumDataDate()) === null) {
        $errors[] = 'Periode selesai tidak valid. Gunakan tahun antara 2000 dan ' . date('Y') . ' serta tidak melebihi hari ini.';
    } elseif ($periodeSelesai < $periodeMulai) {
        $errors[] = 'Periode selesai tidak boleh lebih awal dari periode mulai.';
    }
}

if (!empty($errors)) {
    setFlash('danger', implode(' ', $errors));
    redirect($action === 'update' ? 'mahasiswa/organisasi.php?edit=' . $id : 'mahasiswa/organisasi.php');
}

try {
    if ($action === 'create') {
        $stmtInsert = $pdo->prepare(
            'INSERT INTO organisasi (user_id, nama_organisasi, jabatan, periode_mulai, periode_selesai, masih_aktif, deskripsi)
             VALUES (:user_id, :nama_organisasi, :jabatan, :periode_mulai, :periode_selesai, :masih_aktif, :deskripsi)'
        );
        $stmtInsert->execute([
            ':user_id'         => $userId,
            ':nama_organisasi' => $namaOrganisasi,
            ':jabatan'         => $jabatan,
            ':periode_mulai'   => $periodeMulai,
            ':periode_selesai' => $periodeSelesai !== '' ? $periodeSelesai : null,
            ':masih_aktif'     => $masihAktif,
            ':deskripsi'       => $deskripsi !== '' ? $deskripsi : null,
        ]);

        logActivity($pdo, $userId, 'CREATE_ORGANISASI', 'Menambahkan pengalaman organisasi: ' . $namaOrganisasi);
        setFlash('success', 'Pengalaman organisasi berhasil ditambahkan.');
    } else {
        $stmtCheck = $pdo->prepare('SELECT id FROM organisasi WHERE id = :id AND user_id = :user_id LIMIT 1');
        $stmtCheck->execute([':id' => $id, ':user_id' => $userId]);
        if (!$stmtCheck->fetch()) {
            setFlash('danger', 'Data organisasi tidak ditemukan.');
            redirect('mahasiswa/organisasi.php');
        }

        $stmtUpdate = $pdo->prepare(
            'UPDATE organisasi
             SET nama_organisasi = :nama_organisasi,
                 jabatan = :jabatan,
                 periode_mulai = :periode_mulai,
                 periode_selesai = :periode_selesai,
                 masih_aktif = :masih_aktif,
                 deskripsi = :deskripsi
             WHERE id = :id AND user_id = :user_id'
        );
        $stmtUpdate->execute([
            ':nama_organisasi' => $namaOrganisasi,
            ':jabatan'         => $jabatan,
            ':periode_mulai'   => $periodeMulai,
            ':periode_selesai' => $periodeSelesai !== '' ? $periodeSelesai : null,
            ':masih_aktif'     => $masihAktif,
            ':deskripsi'       => $deskripsi !== '' ? $deskripsi : null,
            ':id'              => $id,
            ':user_id'         => $userId,
        ]);

        logActivity($pdo, $userId, 'UPDATE_ORGANISASI', 'Memperbarui pengalaman organisasi ID #' . $id . ': ' . $namaOrganisasi);
        setFlash('success', 'Pengalaman organisasi berhasil diperbarui.');
    }
} catch (Throwable $e) {
    setFlash('danger', 'Terjadi kesalahan saat menyimpan data organisasi.');
}

redirect('mahasiswa/organisasi.php');
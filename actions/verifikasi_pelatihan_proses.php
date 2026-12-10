<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/verifikasi_pelatihan.php');
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect('admin/verifikasi_pelatihan.php');
}

$adminId = (int) $_SESSION['user_id'];
$pelatihanId = (int) ($_POST['id'] ?? 0);
$decision = trim((string) ($_POST['decision'] ?? ''));
$catatan = mb_substr(trim((string) ($_POST['catatan'] ?? '')), 0, 1000);

$returnUrl = (string) ($_POST['return_url'] ?? 'admin/verifikasi_pelatihan.php');
if (!preg_match('/^admin\/verifikasi_pelatihan\.php(?:\?[^\r\n]*)?$/', $returnUrl)) {
    $returnUrl = 'admin/verifikasi_pelatihan.php';
}

if ($pelatihanId <= 0) {
    setFlash('danger', 'Data pelatihan tidak valid.');
    redirect($returnUrl);
}

if (!in_array($decision, ['Terverifikasi', 'Ditolak'], true)) {
    setFlash('danger', 'Keputusan verifikasi tidak valid.');
    redirect($returnUrl);
}

if ($decision === 'Ditolak' && $catatan === '') {
    setFlash('warning', 'Catatan admin wajib diisi ketika menolak pengajuan pelatihan.');
    redirect($returnUrl);
}

$stmtFind = $pdo->prepare(
    'SELECT
        p.id,
        p.user_id,
        p.nama_pelatihan,
        p.status,
        mp.nama_lengkap,
        mp.nim
     FROM pelatihan p
     INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
     WHERE p.id = :id
     LIMIT 1'
);
$stmtFind->execute([':id' => $pelatihanId]);
$pelatihan = $stmtFind->fetch();

if (!$pelatihan) {
    setFlash('danger', 'Data pelatihan tidak ditemukan.');
    redirect($returnUrl);
}

$catatanFinal = $catatan !== '' ? $catatan : null;
$mahasiswaId = (int) $pelatihan['user_id'];
$namaPelatihan = (string) $pelatihan['nama_pelatihan'];
$namaMahasiswa = (string) $pelatihan['nama_lengkap'];
$nimMahasiswa = (string) $pelatihan['nim'];

try {
    $pdo->beginTransaction();

    $stmtUpdate = $pdo->prepare(
        'UPDATE pelatihan
         SET status = :status,
             catatan_admin = :catatan_admin,
             verified_by = :verified_by,
             verified_at = NOW()
         WHERE id = :id'
    );
    $stmtUpdate->execute([
        ':status'        => $decision,
        ':catatan_admin' => $catatanFinal,
        ':verified_by'   => $adminId,
        ':id'            => $pelatihanId,
    ]);

    if ($decision === 'Terverifikasi') {
        $judulNotifikasi = 'Pelatihan Terverifikasi';
        $pesanNotifikasi = 'Selamat! Pelatihan "' . $namaPelatihan . '" telah diverifikasi oleh Admin FST.';
        if ($catatanFinal !== null) {
            $pesanNotifikasi .= ' Catatan admin: ' . $catatanFinal;
        }

        logActivity(
            $pdo,
            $adminId,
            'VERIFY_PELATIHAN',
            'Memverifikasi pelatihan "' . $namaPelatihan . '" milik ' . $namaMahasiswa . ' (' . $nimMahasiswa . ').'
        );
    } else {
        $judulNotifikasi = 'Pelatihan Perlu Perbaikan';
        $pesanNotifikasi = 'Pengajuan pelatihan "' . $namaPelatihan . '" ditolak oleh Admin FST. Alasan: ' . (string) $catatanFinal;

        logActivity(
            $pdo,
            $adminId,
            'REJECT_PELATIHAN',
            'Menolak pelatihan "' . $namaPelatihan . '" milik ' . $namaMahasiswa . ' (' . $nimMahasiswa . ').'
        );
    }

    createNotification(
        $pdo,
        $mahasiswaId,
        $judulNotifikasi,
        $pesanNotifikasi,
        'mahasiswa/pelatihan.php'
    );

    $pdo->commit();

    setFlash(
        'success',
        $decision === 'Terverifikasi'
            ? 'Pelatihan "' . $namaPelatihan . '" berhasil diverifikasi.'
            : 'Pelatihan "' . $namaPelatihan . '" telah ditolak dan mahasiswa menerima notifikasi.'
    );
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    setFlash('danger', 'Terjadi kesalahan saat memproses verifikasi pelatihan. Silakan coba lagi.');
}

redirect($returnUrl);

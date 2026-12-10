<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/verifikasi.php');
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)) {
    setFlash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect('admin/verifikasi.php');
}

$adminId = (int) $_SESSION['user_id'];
$prestasiId = (int) ($_POST['id'] ?? 0);
$decision = trim((string) ($_POST['decision'] ?? ''));
$catatan = mb_substr(trim((string) ($_POST['catatan'] ?? '')), 0, 1000);

$returnUrl = (string) ($_POST['return_url'] ?? 'admin/verifikasi.php');
if (!preg_match('/^admin\/verifikasi\.php(?:\?[^\r\n]*)?$/', $returnUrl)) {
    $returnUrl = 'admin/verifikasi.php';
}

if ($prestasiId <= 0) {
    setFlash('danger', 'Data prestasi tidak valid.');
    redirect($returnUrl);
}

if (!in_array($decision, ['Terverifikasi', 'Ditolak'], true)) {
    setFlash('danger', 'Keputusan verifikasi tidak valid.');
    redirect($returnUrl);
}

if ($decision === 'Ditolak' && $catatan === '') {
    setFlash('warning', 'Catatan admin wajib diisi ketika menolak pengajuan prestasi.');
    redirect($returnUrl);
}

$stmtFind = $pdo->prepare(
    'SELECT
        p.id,
        p.user_id,
        p.judul,
        p.status,
        p.catatan_admin,
        mp.nama_lengkap,
        mp.nim
     FROM prestasi p
     INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
     WHERE p.id = :id
     LIMIT 1'
);
$stmtFind->execute([':id' => $prestasiId]);
$prestasi = $stmtFind->fetch();

if (!$prestasi) {
    setFlash('danger', 'Data prestasi tidak ditemukan.');
    redirect($returnUrl);
}

$catatanFinal = $catatan !== '' ? $catatan : null;
$mahasiswaId = (int) $prestasi['user_id'];
$judulPrestasi = (string) $prestasi['judul'];
$namaMahasiswa = (string) $prestasi['nama_lengkap'];
$nimMahasiswa = (string) $prestasi['nim'];

try {
    $pdo->beginTransaction();

    $stmtUpdate = $pdo->prepare(
        'UPDATE prestasi
         SET status = :status,
             catatan_admin = :catatan_admin,
             verified_by = :verified_by,
             verified_at = NOW()
         WHERE id = :id'
    );
    $stmtUpdate->execute([
        ':status'         => $decision,
        ':catatan_admin'  => $catatanFinal,
        ':verified_by'    => $adminId,
        ':id'             => $prestasiId,
    ]);

    if ($decision === 'Terverifikasi') {
        $judulNotifikasi = 'Prestasi Terverifikasi';
        $pesanNotifikasi = 'Selamat! Prestasi "' . $judulPrestasi . '" telah diverifikasi oleh Admin FST.';
        if ($catatanFinal !== null) {
            $pesanNotifikasi .= ' Catatan admin: ' . $catatanFinal;
        }

        logActivity(
            $pdo,
            $adminId,
            'VERIFY_PRESTASI',
            'Memverifikasi prestasi "' . $judulPrestasi . '" milik ' . $namaMahasiswa . ' (' . $nimMahasiswa . ').'
        );
    } else {
        $judulNotifikasi = 'Prestasi Perlu Perbaikan';
        $pesanNotifikasi = 'Pengajuan prestasi "' . $judulPrestasi . '" ditolak oleh Admin FST. Alasan: ' . (string) $catatanFinal;

        logActivity(
            $pdo,
            $adminId,
            'REJECT_PRESTASI',
            'Menolak prestasi "' . $judulPrestasi . '" milik ' . $namaMahasiswa . ' (' . $nimMahasiswa . ').'
        );
    }

    createNotification(
        $pdo,
        $mahasiswaId,
        $judulNotifikasi,
        $pesanNotifikasi,
        'mahasiswa/prestasi.php'
    );

    $pdo->commit();

    setFlash(
        'success',
        $decision === 'Terverifikasi'
            ? 'Prestasi "' . $judulPrestasi . '" berhasil diverifikasi.'
            : 'Prestasi "' . $judulPrestasi . '" telah ditolak dan mahasiswa menerima notifikasi.'
    );
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    setFlash('danger', 'Terjadi kesalahan saat memproses verifikasi. Silakan coba lagi.');
}

redirect($returnUrl);

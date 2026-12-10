<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId = (int) $_SESSION['user_id'];

$statusList = [
    'Menunggu Verifikasi',
    'Terverifikasi',
    'Ditolak',
];

$prodiList = $pdo->query(
    'SELECT DISTINCT prodi FROM mahasiswa_profiles ORDER BY prodi ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$stmtRentang = $pdo->query(
    'SELECT MIN(YEAR(tanggal_perolehan)) AS tahun_awal, MAX(YEAR(tanggal_perolehan)) AS tahun_akhir
     FROM prestasi
     WHERE tanggal_perolehan IS NOT NULL'
);
$rentang = $stmtRentang->fetch() ?: ['tahun_awal' => null, 'tahun_akhir' => null];

$tahunMin = (int) ($rentang['tahun_awal'] ?? date('Y'));
$tahunMax = (int) ($rentang['tahun_akhir'] ?? date('Y'));

if ($tahunMin <= 0) {
    $tahunMin = (int) date('Y');
}
if ($tahunMax <= 0) {
    $tahunMax = (int) date('Y');
}
if ($tahunMin > $tahunMax) {
    [$tahunMin, $tahunMax] = [$tahunMax, $tahunMin];
}

$format = strtolower((string) ($_GET['format'] ?? 'xls'));
if (!in_array($format, ['xls', 'csv'], true)) {
    $format = 'xls';
}

$prodiFilter = trim((string) ($_GET['prodi'] ?? ''));
if ($prodiFilter !== '' && !in_array($prodiFilter, $prodiList, true)) {
    $prodiFilter = '';
}

$statusFilter = isset($_GET['status'])
    ? trim((string) $_GET['status'])
    : 'Terverifikasi';
if ($statusFilter !== '' && !in_array($statusFilter, $statusList, true)) {
    $statusFilter = 'Terverifikasi';
}

$tahunAwal = (int) ($_GET['tahun_awal'] ?? $tahunMin);
$tahunAkhir = (int) ($_GET['tahun_akhir'] ?? $tahunMax);

if ($tahunAwal < $tahunMin || $tahunAwal > $tahunMax) {
    $tahunAwal = $tahunMin;
}
if ($tahunAkhir < $tahunMin || $tahunAkhir > $tahunMax) {
    $tahunAkhir = $tahunMax;
}
if ($tahunAwal > $tahunAkhir) {
    [$tahunAwal, $tahunAkhir] = [$tahunAkhir, $tahunAwal];
}

// -------------------------------------------------------------------------
// Query data laporan
// -------------------------------------------------------------------------
$whereClauses = ['p.tanggal_perolehan BETWEEN :tanggal_awal AND :tanggal_akhir'];
$params = [
    ':tanggal_awal'  => sprintf('%04d-01-01', $tahunAwal),
    ':tanggal_akhir' => sprintf('%04d-12-31', $tahunAkhir),
];

if ($prodiFilter !== '') {
    $whereClauses[] = 'mp.prodi = :prodi';
    $params[':prodi'] = $prodiFilter;
}

if ($statusFilter !== '') {
    $whereClauses[] = 'p.status = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $whereClauses);

$stmtData = $pdo->prepare(
    "SELECT
        mp.nim,
        mp.nama_lengkap,
        mp.prodi,
        mp.angkatan,
        u.email,
        p.judul,
        p.kategori,
        p.tingkat,
        p.peringkat,
        p.penyelenggara,
        p.tanggal_perolehan,
        p.status,
        p.catatan_admin
     FROM prestasi p
     INNER JOIN mahasiswa_profiles mp ON mp.user_id = p.user_id
     INNER JOIN users u ON u.id = p.user_id
     WHERE {$whereSql}
     ORDER BY p.tanggal_perolehan DESC, mp.nama_lengkap ASC, p.id DESC"
);
$stmtData->execute($params);
$data = $stmtData->fetchAll();

$prodiLabel = $prodiFilter !== '' ? $prodiFilter : 'Semua Program Studi';
$statusLabel = $statusFilter !== '' ? $statusFilter : 'Semua Status';
$periodeLabel = $tahunAwal === $tahunAkhir
    ? 'Tahun ' . $tahunAwal
    : 'Tahun ' . $tahunAwal . ' - ' . $tahunAkhir;

logActivity(
    $pdo,
    $adminId,
    'EXPORT_LAPORAN',
    'Mengekspor laporan prestasi (' . strtoupper($format) . ') - ' . $prodiLabel . ', ' . $periodeLabel . ', ' . $statusLabel . '.'
);

$timestamp = date('Ymd_His');
$filenameBase = 'laporan_prestasi_fst_' . $timestamp;

/**
 * Mencegah formula injection saat file CSV dibuka di Microsoft Excel.
 */
function csvSafe(string $value): string
{
    if ($value === '') {
        return '';
    }

    $firstCharacter = $value[0];
    if (in_array($firstCharacter, ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }

    return $value;
}

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.csv"');
    header('Cache-Control: max-age=0, no-store, no-cache, must-revalidate');
    header('Pragma: public');

    $output = fopen('php://output', 'wb');
    if ($output === false) {
        exit;
    }

    // BOM agar karakter UTF-8 (huruf beraksen) tampil benar di Excel.
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv(
        $output,
        ['No', 'NIM', 'Nama Mahasiswa', 'Program Studi', 'Angkatan', 'Email', 'Judul Prestasi', 'Kategori', 'Tingkat', 'Peringkat', 'Penyelenggara', 'Tanggal Perolehan', 'Status', 'Catatan Admin'],
        ';',
        '"',
        ''
    );

    foreach ($data as $index => $row) {
        fputcsv(
            $output,
            [
                $index + 1,
                csvSafe((string) $row['nim']),
                csvSafe((string) $row['nama_lengkap']),
                csvSafe((string) $row['prodi']),
                csvSafe((string) $row['angkatan']),
                csvSafe((string) $row['email']),
                csvSafe((string) $row['judul']),
                csvSafe((string) $row['kategori']),
                csvSafe((string) $row['tingkat']),
                csvSafe((string) $row['peringkat']),
                csvSafe((string) $row['penyelenggara']),
                date('d-m-Y', strtotime((string) $row['tanggal_perolehan'])),
                csvSafe((string) $row['status']),
                csvSafe((string) ($row['catatan_admin'] ?? '')),
            ],
            ';',
            '"',
            ''
        );
    }

    fclose($output);
    exit;
}

// -------------------------------------------------------------------------
// Ekspor .xls (HTML table yang kompatibel dengan Microsoft Excel)
// -------------------------------------------------------------------------
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filenameBase . '.xls"');
header('Cache-Control: max-age=0, no-store, no-cache, must-revalidate');
header('Pragma: public');

echo "\xEF\xBB\xBF";
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta charset="UTF-8">
    <!--[if gte mso 9]>
    <xml>
        <x:ExcelWorkbook>
            <x:ExcelWorksheets>
                <x:ExcelWorksheet>
                    <x:Name>Laporan Prestasi</x:Name>
                    <x:WorksheetOptions>
                        <x:DisplayGridlines/>
                    </x:WorksheetOptions>
                </x:ExcelWorksheet>
            </x:ExcelWorksheets>
        </x:ExcelWorkbook>
    </xml>
    <![endif]-->
    <style>
        body {
            font-family: Arial, Calibri, sans-serif;
            font-size: 11pt;
            color: #1f2937;
        }
        table {
            border-collapse: collapse;
            width: 100%;
        }
        th, td {
            border: 1px solid #9ca3af;
            padding: 5px 7px;
            vertical-align: top;
        }
        th {
            background-color: #dbeafe;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9pt;
        }
        .title {
            font-size: 15pt;
            font-weight: bold;
            text-align: center;
        }
        .subtitle {
            font-size: 11pt;
            text-align: center;
        }
        .meta {
            font-size: 9.5pt;
            color: #4b5563;
            text-align: center;
        }
        .text-center {
            text-align: center;
        }
        .nowrap {
            white-space: nowrap;
        }
    </style>
</head>
<body>
    <table>
        <tr>
            <td colspan="14" class="title" style="border: 0; padding-bottom: 2px;">
                <?= sanitize(t('faculty_name')) ?>
            </td>
        </tr>
        <tr>
            <td colspan="14" class="subtitle" style="border: 0; padding-bottom: 2px;">
                Laporan Prestasi Mahasiswa
            </td>
        </tr>
        <tr>
            <td colspan="14" class="meta" style="border: 0; padding-bottom: 10px;">
                Program Studi: <?= sanitize($prodiLabel) ?>
                &nbsp;|&nbsp; Periode: <?= sanitize($periodeLabel) ?>
                &nbsp;|&nbsp; Status: <?= sanitize($statusLabel) ?>
                &nbsp;|&nbsp; Dicetak: <?= date('d-m-Y H:i') ?> WIB
            </td>
        </tr>
        <tr>
            <th class="text-center" style="width: 40px;">No</th>
            <th style="width: 110px;">NIM</th>
            <th style="width: 160px;">Nama Mahasiswa</th>
            <th style="width: 140px;">Program Studi</th>
            <th class="text-center" style="width: 70px;">Angkatan</th>
            <th style="width: 210px;">Email</th>
            <th style="width: 280px;">Judul Prestasi</th>
            <th style="width: 120px;">Kategori</th>
            <th class="text-center" style="width: 95px;">Tingkat</th>
            <th style="width: 120px;">Peringkat</th>
            <th style="width: 210px;">Penyelenggara</th>
            <th class="text-center" style="width: 100px;">Tanggal</th>
            <th class="text-center" style="width: 120px;">Status</th>
            <th style="width: 230px;">Catatan Admin</th>
        </tr>

        <?php if (empty($data)): ?>
            <tr>
                <td colspan="14" class="text-center" style="padding: 20px;">
                    Tidak ada data prestasi pada filter yang dipilih.
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($data as $index => $row): ?>
                <tr>
                    <td class="text-center"><?= $index + 1 ?></td>
                    <td style="mso-number-format:'\@';"><?= sanitize((string) $row['nim']) ?></td>
                    <td><?= sanitize((string) $row['nama_lengkap']) ?></td>
                    <td><?= sanitize((string) $row['prodi']) ?></td>
                    <td class="text-center" style="mso-number-format:'\@';"><?= sanitize((string) $row['angkatan']) ?></td>
                    <td><?= sanitize((string) $row['email']) ?></td>
                    <td><?= sanitize((string) $row['judul']) ?></td>
                    <td><?= sanitize((string) $row['kategori']) ?></td>
                    <td class="text-center"><?= sanitize((string) $row['tingkat']) ?></td>
                    <td><?= sanitize((string) $row['peringkat']) ?></td>
                    <td><?= sanitize((string) $row['penyelenggara']) ?></td>
                    <td class="text-center nowrap" style="mso-number-format:'dd\/mm\/yyyy';">
                        <?= date('d/m/Y', strtotime((string) $row['tanggal_perolehan'])) ?>
                    </td>
                    <td class="text-center"><?= sanitize((string) $row['status']) ?></td>
                    <td><?= sanitize((string) ($row['catatan_admin'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </table>
</body>
</html>

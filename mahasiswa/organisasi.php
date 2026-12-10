<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];

$editData = null;
if (isset($_GET['edit']) && ctype_digit((string) $_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmtEdit = $pdo->prepare('SELECT * FROM organisasi WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtEdit->execute([':id' => $editId, ':user_id' => $userId]);
    $editData = $stmtEdit->fetch() ?: null;
}

$stmtList = $pdo->prepare(
    'SELECT * FROM organisasi
     WHERE user_id = :user_id
     ORDER BY masih_aktif DESC, periode_mulai DESC, id DESC'
);
$stmtList->execute([':user_id' => $userId]);
$organisasiList = $stmtList->fetchAll();

$pageTitle = t('nav_organizations');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-diagram-3-fill me-2 text-primary"></i>Pengalaman Organisasi</h3>
        <p class="text-muted small mb-0">Catat riwayat keaktifan Anda di himpunan, BEM, UKM, maupun komunitas eksternal.</p>
    </div>
    <?php if ($editData): ?>
        <a href="<?= BASE_URL ?>mahasiswa/organisasi.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Tambah Organisasi Baru
        </a>
    <?php endif; ?>
</div>

<div class="row g-4">
    <!-- Form Tambah / Edit Organisasi -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="fw-bold mb-0">
                    <i class="bi <?= $editData ? 'bi-pencil-square' : 'bi-plus-circle' ?> me-2 text-primary"></i>
                    <?= $editData ? 'Edit Pengalaman Organisasi' : 'Tambah Pengalaman Organisasi' ?>
                </h6>
            </div>
            <div class="card-body p-4">
                <form action="<?= BASE_URL ?>actions/organisasi_proses.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="<?= $editData ? 'update' : 'create' ?>">
                    <?php if ($editData): ?>
                        <input type="hidden" name="id" value="<?= (int) $editData['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="nama_organisasi" class="form-label fw-semibold small">Nama Organisasi <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            class="form-control"
                            id="nama_organisasi"
                            name="nama_organisasi"
                            value="<?= sanitize($editData['nama_organisasi'] ?? '') ?>"
                            placeholder="Contoh: Himpunan Mahasiswa Teknik Informatika (HIMTI)"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="jabatan" class="form-label fw-semibold small">Jabatan / Peran <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            class="form-control"
                            id="jabatan"
                            name="jabatan"
                            value="<?= sanitize($editData['jabatan'] ?? '') ?>"
                            placeholder="Contoh: Ketua Departemen Riset & Teknologi"
                            required
                        >
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="periode_mulai" class="form-label fw-semibold small">Periode Mulai <span class="text-danger">*</span></label>
                            <input
                                type="date"
                                class="form-control"
                                id="periode_mulai"
                                name="periode_mulai"
                                value="<?= sanitize($editData['periode_mulai'] ?? '') ?>"
                                min="<?= minimumDataDate() ?>"
                                max="<?= maximumDataDate() ?>"
                                required
                            >
                            <div class="form-text">Tahun harus wajar (2000–<?= date('Y') ?>) dan tidak melebihi hari ini.</div>
                        </div>
                        <div class="col-6">
                            <label for="periode_selesai" class="form-label fw-semibold small">Periode Selesai</label>
                            <input
                                type="date"
                                class="form-control"
                                id="periode_selesai"
                                name="periode_selesai"
                                value="<?= sanitize($editData['periode_selesai'] ?? '') ?>"
                                min="<?= minimumDataDate() ?>"
                                max="<?= maximumDataDate() ?>"
                                <?= !empty($editData['masih_aktif']) ? 'disabled' : '' ?>
                            >
                        </div>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                            id="masih_aktif"
                            name="masih_aktif"
                            value="1"
                            <?= !empty($editData['masih_aktif']) ? 'checked' : '' ?>
                        >
                        <label class="form-check-label small" for="masih_aktif">Saya masih aktif di organisasi ini</label>
                    </div>

                    <div class="mb-4">
                        <label for="deskripsi" class="form-label fw-semibold small">Deskripsi Kegiatan &amp; Kontribusi</label>
                        <textarea
                            class="form-control"
                            id="deskripsi"
                            name="deskripsi"
                            rows="4"
                            placeholder="Jelaskan tanggung jawab utama, program kerja, atau pencapaian selama menjabat..."
                        ><?= sanitize($editData['deskripsi'] ?? '') ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <?php if ($editData): ?>
                            <a href="<?= BASE_URL ?>mahasiswa/organisasi.php" class="btn btn-light border"><?= t('btn_cancel') ?></a>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-primary fw-semibold px-4">
                            <i class="bi bi-save me-1"></i><?= $editData ? 'Simpan Perubahan' : 'Simpan Organisasi' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Daftar Pengalaman Organisasi -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-briefcase me-2 text-primary"></i>Riwayat Organisasi (<?= count($organisasiList) ?>)</h6>
            </div>
            <div class="card-body p-0">
                <?php if (empty($organisasiList)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-diagram-3 fs-1 d-block mb-2 opacity-50"></i>
                        <p class="mb-0">Belum ada pengalaman organisasi yang dicatat.</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($organisasiList as $org): ?>
                            <?php
                            $mulaiStr = date('M Y', strtotime($org['periode_mulai']));
                            $selesaiStr = (int) $org['masih_aktif'] === 1
                                ? 'Sekarang'
                                : (!empty($org['periode_selesai']) ? date('M Y', strtotime($org['periode_selesai'])) : '-');
                            ?>
                            <div class="list-group-item p-4">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <h6 class="fw-bold mb-1 text-dark"><?= sanitize($org['nama_organisasi']) ?></h6>
                                        <div class="text-primary fw-semibold small mb-1"><?= sanitize($org['jabatan']) ?></div>
                                        <div class="text-muted small mb-2">
                                            <i class="bi bi-calendar-range me-1"></i><?= sanitize($mulaiStr) ?> &ndash; <?= sanitize($selesaiStr) ?>
                                            <?php if ((int) $org['masih_aktif'] === 1): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">Aktif</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($org['deskripsi'])): ?>
                                            <p class="small text-secondary mb-0"><?= nl2br(sanitize($org['deskripsi'])) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex gap-1 text-nowrap">
                                        <a href="<?= BASE_URL ?>mahasiswa/organisasi.php?edit=<?= (int) $org['id'] ?>" class="btn btn-outline-warning btn-sm" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form action="<?= BASE_URL ?>actions/organisasi_proses.php" method="POST" onsubmit="return confirm('Yakin ingin menghapus pengalaman organisasi ini?');">
                                            <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $org['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
const masihAktifCheckbox = document.getElementById('masih_aktif');
const periodeSelesaiInput = document.getElementById('periode_selesai');

masihAktifCheckbox.addEventListener('change', function () {
    if (this.checked) {
        periodeSelesaiInput.value = '';
        periodeSelesaiInput.disabled = true;
    } else {
        periodeSelesaiInput.disabled = false;
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
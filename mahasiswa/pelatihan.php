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
    $stmtEdit = $pdo->prepare('SELECT * FROM pelatihan WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmtEdit->execute([':id' => $editId, ':user_id' => $userId]);
    $editData = $stmtEdit->fetch() ?: null;
}

$stmtList = $pdo->prepare(
    'SELECT * FROM pelatihan
     WHERE user_id = :user_id
     ORDER BY tanggal_pelaksanaan DESC, id DESC'
);
$stmtList->execute([':user_id' => $userId]);
$pelatihanList = $stmtList->fetchAll();

$pageTitle = t('nav_trainings');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-award-fill me-2 text-primary"></i>Pelatihan &amp; Seminar</h3>
        <p class="text-muted small mb-0">Kelola daftar pelatihan, bootcamp, workshop, dan seminar beserta sertifikat keikutsertaan Anda.</p>
    </div>
    <?php if ($editData): ?>
        <a href="<?= BASE_URL ?>mahasiswa/pelatihan.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Tambah Pelatihan Baru
        </a>
    <?php endif; ?>
</div>

<div class="row g-4">
    <!-- Form Tambah / Edit Pelatihan -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="fw-bold mb-0">
                    <i class="bi <?= $editData ? 'bi-pencil-square' : 'bi-plus-circle' ?> me-2 text-primary"></i>
                    <?= $editData ? 'Edit Pelatihan / Seminar' : 'Tambah Pelatihan / Seminar' ?>
                </h6>
            </div>
            <div class="card-body p-4">
                <form action="<?= BASE_URL ?>actions/pelatihan_proses.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="<?= $editData ? 'update' : 'create' ?>">
                    <?php if ($editData): ?>
                        <input type="hidden" name="id" value="<?= (int) $editData['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="nama_pelatihan" class="form-label fw-semibold small">Nama Kegiatan / Pelatihan <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            class="form-control"
                            id="nama_pelatihan"
                            name="nama_pelatihan"
                            value="<?= sanitize($editData['nama_pelatihan'] ?? '') ?>"
                            placeholder="Contoh: Red Hat System Administration I (RH124)"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="penyelenggara" class="form-label fw-semibold small">Penyelenggara <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            class="form-control"
                            id="penyelenggara"
                            name="penyelenggara"
                            value="<?= sanitize($editData['penyelenggara'] ?? '') ?>"
                            placeholder="Contoh: Dicoding Indonesia / Red Hat Academy"
                            required
                        >
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label for="tanggal_pelaksanaan" class="form-label fw-semibold small">Tanggal Pelaksanaan <span class="text-danger">*</span></label>
                            <input
                                type="date"
                                class="form-control"
                                id="tanggal_pelaksanaan"
                                name="tanggal_pelaksanaan"
                                value="<?= sanitize($editData['tanggal_pelaksanaan'] ?? '') ?>"
                                required
                            >
                        </div>
                        <div class="col-5">
                            <label for="durasi_jam" class="form-label fw-semibold small">Durasi (Jam)</label>
                            <input
                                type="number"
                                class="form-control"
                                id="durasi_jam"
                                name="durasi_jam"
                                min="0"
                                max="1000"
                                value="<?= sanitize((string) ($editData['durasi_jam'] ?? '0')) ?>"
                            >
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="nomor_sertifikat" class="form-label fw-semibold small">Nomor Sertifikat (Opsional)</label>
                        <input
                            type="text"
                            class="form-control"
                            id="nomor_sertifikat"
                            name="nomor_sertifikat"
                            value="<?= sanitize($editData['nomor_sertifikat'] ?? '') ?>"
                            placeholder="Contoh: CERT-2026-00123"
                        >
                    </div>

                    <div class="mb-3">
                        <label for="file_sertifikat" class="form-label fw-semibold small">Sertifikat Keikutsertaan (PDF, JPG, PNG)</label>
                        <input
                            type="file"
                            class="form-control"
                            id="file_sertifikat"
                            name="file_sertifikat"
                            accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                        >
                        <div class="form-text">
                            Maksimal 5MB.
                            <?= !empty($editData['file_sertifikat']) ? 'File saat ini: <strong>' . sanitize($editData['file_sertifikat']) . '</strong>' : '' ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="deskripsi" class="form-label fw-semibold small">Deskripsi Materi / Ringkasan</label>
                        <textarea
                            class="form-control"
                            id="deskripsi"
                            name="deskripsi"
                            rows="3"
                            placeholder="Topik utama atau kompetensi yang diperoleh dari kegiatan ini..."
                        ><?= sanitize($editData['deskripsi'] ?? '') ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <?php if ($editData): ?>
                            <a href="<?= BASE_URL ?>mahasiswa/pelatihan.php" class="btn btn-light border"><?= t('btn_cancel') ?></a>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-primary fw-semibold px-4">
                            <i class="bi bi-save me-1"></i><?= $editData ? 'Simpan Perubahan' : 'Simpan Pelatihan' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Daftar Pelatihan & Seminar -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-journal-bookmark me-2 text-primary"></i>Daftar Pelatihan &amp; Seminar (<?= count($pelatihanList) ?>)</h6>
            </div>
            <div class="card-body p-0">
                <?php if (empty($pelatihanList)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-award fs-1 d-block mb-2 opacity-50"></i>
                        <p class="mb-0">Belum ada data pelatihan atau seminar yang dicatat.</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($pelatihanList as $plt): ?>
                            <div class="list-group-item p-4">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <h6 class="fw-bold mb-1 text-dark"><?= sanitize($plt['nama_pelatihan']) ?></h6>
                                        <div class="text-primary fw-semibold small mb-1"><?= sanitize($plt['penyelenggara']) ?></div>
                                        <div class="text-muted small mb-2">
                                            <i class="bi bi-calendar-event me-1"></i><?= date('d M Y', strtotime($plt['tanggal_pelaksanaan'])) ?>
                                            <?php if ((int) $plt['durasi_jam'] > 0): ?>
                                                &bull; <i class="bi bi-clock ms-1 me-1"></i><?= (int) $plt['durasi_jam'] ?> Jam
                                            <?php endif; ?>
                                            <?php if (!empty($plt['nomor_sertifikat'])): ?>
                                                &bull; <span class="ms-1">No: <?= sanitize($plt['nomor_sertifikat']) ?></span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if (!empty($plt['deskripsi'])): ?>
                                            <p class="small text-secondary mb-2"><?= nl2br(sanitize($plt['deskripsi'])) ?></p>
                                        <?php endif; ?>

                                        <?php if (!empty($plt['file_sertifikat'])): ?>
                                            <a href="<?= BASE_URL ?>uploads/sertifikat_pelatihan/<?= rawurlencode($plt['file_sertifikat']) ?>" target="_blank" class="btn btn-outline-primary btn-sm py-0 px-2">
                                                <i class="bi bi-file-earmark-pdf me-1"></i>Lihat Sertifikat
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex gap-1 text-nowrap">
                                        <a href="<?= BASE_URL ?>mahasiswa/pelatihan.php?edit=<?= (int) $plt['id'] ?>" class="btn btn-outline-warning btn-sm" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form action="<?= BASE_URL ?>actions/pelatihan_proses.php" method="POST" onsubmit="return confirm('Yakin ingin menghapus data pelatihan ini?');">
                                            <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $plt['id'] ?>">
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
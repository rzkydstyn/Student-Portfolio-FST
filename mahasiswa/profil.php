<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$requiredRole = 'mahasiswa';
require_once __DIR__ . '/../includes/auth_check.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare(
    'SELECT u.id AS user_id, u.email,
            mp.nim, mp.nama_lengkap, mp.prodi, mp.angkatan, mp.bio,
            mp.foto_profil, mp.no_hp, mp.linkedin_url, mp.github_url,
            mp.portfolio_url, mp.skills, mp.is_public, mp.updated_at
     FROM users u
     INNER JOIN mahasiswa_profiles mp ON mp.user_id = u.id
     WHERE u.id = :user_id
     LIMIT 1'
);
$stmt->execute([':user_id' => $userId]);
$profil = $stmt->fetch();

if (!$profil) {
    setFlash('danger', 'Data profil mahasiswa tidak ditemukan.');
    redirect('auth/logout.php');
}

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

// Tentukan URL foto profil (cek di uploads/profil/ terlebih dahulu)
$fotoFile = $profil['foto_profil'] ?? 'default-avatar.png';
$uploadedPhotoPath = ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'profil' . DIRECTORY_SEPARATOR . $fotoFile;
$defaultAvatarSvg = 'data:image/svg+xml;utf8,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160" viewBox="0 0 160 160">' .
    '<rect width="160" height="160" fill="#e2e8f0"/>' .
    '<circle cx="80" cy="60" r="30" fill="#94a3b8"/>' .
    '<path d="M30 145 C30 112, 130 112, 130 145 Z" fill="#94a3b8"/>' .
    '</svg>'
);

if ($fotoFile !== '' && $fotoFile !== 'default-avatar.png' && file_exists($uploadedPhotoPath)) {
    $photoUrl = BASE_URL . 'uploads/profil/' . rawurlencode($fotoFile);
} elseif (file_exists(ROOT_PATH . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'default-avatar.png')) {
    $photoUrl = BASE_URL . 'assets/img/default-avatar.png';
} else {
    $photoUrl = $defaultAvatarSvg;
}

$pageTitle = t('nav_profile');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="bi bi-person-badge me-2 text-primary"></i><?= t('nav_profile') ?></h3>
        <p class="text-muted small mb-0">Kelola informasi pribadi, kontak, dan foto portofolio digital Anda.</p>
    </div>
    <a href="<?= BASE_URL ?>modules/portfolio/detail.php?id=<?= $userId ?>" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-eye me-1"></i>Lihat Portofolio Publik
    </a>
</div>

<div class="row g-4">
    <!-- Kartu Ringkasan Profil -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body text-center p-4">
                <div class="mb-3">
                    <img
                        id="avatarPreview"
                        src="<?= $photoUrl ?>"
                        alt="Foto Profil <?= sanitize($profil['nama_lengkap']) ?>"
                        class="rounded-circle object-fit-cover border border-3 border-primary shadow-sm"
                        style="width: 140px; height: 140px;"
                    >
                </div>

                <h5 class="fw-bold mb-1"><?= sanitize($profil['nama_lengkap']) ?></h5>
                <p class="text-muted small mb-2">NIM: <?= sanitize($profil['nim']) ?></p>

                <span class="badge bg-primary bg-opacity-10 text-primary mb-2">
                    <?= sanitize($profil['prodi']) ?>
                </span>
                <p class="small text-secondary mb-3">
                    Fakultas Sains dan Teknologi &bull; Angkatan <?= sanitize((string) $profil['angkatan']) ?>
                </p>

                <?php if ((int) $profil['is_public'] === 1): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                        <i class="bi bi-globe2 me-1"></i>Portofolio Publik Aktif
                    </span>
                <?php else: ?>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-2">
                        <i class="bi bi-lock me-1"></i>Portofolio Privat
                    </span>
                <?php endif; ?>

                <hr class="my-4">

                <div class="text-start small">
                    <div class="mb-2">
                        <i class="bi bi-envelope text-primary me-2"></i><?= sanitize($profil['email']) ?>
                    </div>
                    <div class="mb-2">
                        <i class="bi bi-telephone text-primary me-2"></i><?= $profil['no_hp'] ? sanitize($profil['no_hp']) : '<span class="text-muted">Belum diisi</span>' ?>
                    </div>
                    <?php if (!empty($profil['updated_at'])): ?>
                        <div class="text-muted mt-3" style="font-size: 0.78rem;">
                            <i class="bi bi-clock-history me-1"></i>Diperbarui: <?= date('d M Y, H:i', strtotime($profil['updated_at'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Form Edit Profil -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Informasi Profil</h6>
            </div>
            <div class="card-body p-4">
                <form action="<?= BASE_URL ?>actions/profil_update.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="nama_lengkap" class="form-label fw-semibold small">Nama Lengkap <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                class="form-control"
                                id="nama_lengkap"
                                name="nama_lengkap"
                                value="<?= sanitize($profil['nama_lengkap']) ?>"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="nim" class="form-label fw-semibold small">NIM <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                class="form-control"
                                id="nim"
                                name="nim"
                                value="<?= sanitize($profil['nim']) ?>"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="prodi" class="form-label fw-semibold small">Program Studi <span class="text-danger">*</span></label>
                            <select class="form-select" id="prodi" name="prodi" required>
                                <?php foreach ($daftarProdi as $prodiOption): ?>
                                    <option value="<?= sanitize($prodiOption) ?>" <?= $profil['prodi'] === $prodiOption ? 'selected' : '' ?>>
                                        <?= sanitize($prodiOption) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="fakultas" class="form-label fw-semibold small">Fakultas</label>
                            <input
                                type="text"
                                class="form-control bg-light"
                                id="fakultas"
                                name="fakultas"
                                value="Fakultas Sains dan Teknologi"
                                readonly
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="angkatan" class="form-label fw-semibold small">Angkatan <span class="text-danger">*</span></label>
                            <input
                                type="number"
                                class="form-control"
                                id="angkatan"
                                name="angkatan"
                                min="2015"
                                max="<?= (int) date('Y') + 1 ?>"
                                value="<?= sanitize((string) $profil['angkatan']) ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="email" class="form-label fw-semibold small">Email <span class="text-danger">*</span></label>
                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                value="<?= sanitize($profil['email']) ?>"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="no_hp" class="form-label fw-semibold small">Nomor HP</label>
                            <input
                                type="text"
                                class="form-control"
                                id="no_hp"
                                name="no_hp"
                                value="<?= sanitize($profil['no_hp'] ?? '') ?>"
                                placeholder="0812xxxxxxxx"
                            >
                        </div>

                        <div class="col-12">
                            <label for="bio" class="form-label fw-semibold small">Bio Singkat</label>
                            <textarea
                                class="form-control"
                                id="bio"
                                name="bio"
                                rows="3"
                                maxlength="500"
                                placeholder="Ceritakan minat akademik, fokus riset, atau tujuan karier Anda..."
                            ><?= sanitize($profil['bio'] ?? '') ?></textarea>
                        </div>

                        <div class="col-12">
                            <label for="skills" class="form-label fw-semibold small">Keahlian / Skills</label>
                            <input
                                type="text"
                                class="form-control"
                                id="skills"
                                name="skills"
                                value="<?= sanitize($profil['skills'] ?? '') ?>"
                                placeholder="Pisahkan dengan koma, contoh: PHP, Python, MySQL, Analisis Data"
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="linkedin_url" class="form-label fw-semibold small">URL LinkedIn</label>
                            <input
                                type="url"
                                class="form-control"
                                id="linkedin_url"
                                name="linkedin_url"
                                value="<?= sanitize($profil['linkedin_url'] ?? '') ?>"
                                placeholder="https://linkedin.com/in/username"
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="github_url" class="form-label fw-semibold small">URL GitHub</label>
                            <input
                                type="url"
                                class="form-control"
                                id="github_url"
                                name="github_url"
                                value="<?= sanitize($profil['github_url'] ?? '') ?>"
                                placeholder="https://github.com/username"
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="portfolio_url" class="form-label fw-semibold small">URL Website / Portofolio</label>
                            <input
                                type="url"
                                class="form-control"
                                id="portfolio_url"
                                name="portfolio_url"
                                value="<?= sanitize($profil['portfolio_url'] ?? '') ?>"
                                placeholder="https://domainanda.com"
                            >
                        </div>

                        <div class="col-12">
                            <label for="foto_profil" class="form-label fw-semibold small">Upload Foto Profil</label>
                            <input
                                type="file"
                                class="form-control"
                                id="foto_profil"
                                name="foto_profil"
                                accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                            >
                            <div class="form-text">Format yang didukung: JPG atau PNG. Ukuran maksimal 2MB. Kosongkan jika tidak ingin mengganti foto.</div>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch mt-1">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    role="switch"
                                    id="is_public"
                                    name="is_public"
                                    value="1"
                                    <?= (int) $profil['is_public'] === 1 ? 'checked' : '' ?>
                                >
                                <label class="form-check-label small" for="is_public">
                                    Tampilkan profil saya di Direktori Portofolio Publik FST
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                        <button type="reset" class="btn btn-light border px-4"><?= t('btn_reset') ?></button>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-save me-1"></i><?= t('btn_save') ?> Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('foto_profil').addEventListener('change', function (event) {
    const file = event.target.files[0];
    if (!file) return;

    const allowedTypes = ['image/jpeg', 'image/png'];
    const maxSize = 2 * 1024 * 1024;

    if (!allowedTypes.includes(file.type)) {
        alert('Format foto harus JPG atau PNG.');
        event.target.value = '';
        return;
    }

    if (file.size > maxSize) {
        alert('Ukuran file maksimal adalah 2MB.');
        event.target.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = function (e) {
        document.getElementById('avatarPreview').src = e.target.result;
    };
    reader.readAsDataURL(file);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
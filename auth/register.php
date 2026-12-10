<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth_check.php';

requireGuest();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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

$errors = [];
$old = [
    'role'         => 'mahasiswa',
    'nama_lengkap' => '',
    'nim'          => '',
    'prodi'        => '',
    'angkatan'     => date('Y'),
    'email'        => '',
    'no_hp'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';

    $old['role']         = (($_POST['role'] ?? 'mahasiswa') === 'admin') ? 'admin' : 'mahasiswa';
    $old['nama_lengkap'] = trim($_POST['nama_lengkap'] ?? '');
    $old['nim']          = trim($_POST['nim'] ?? '');
    $old['prodi']        = trim($_POST['prodi'] ?? '');
    $old['angkatan']     = trim($_POST['angkatan'] ?? '');
    $old['email']        = trim($_POST['email'] ?? '');
    $old['no_hp']        = trim($_POST['no_hp'] ?? '');
    $password            = $_POST['password'] ?? '';
    $passwordConfirm     = $_POST['password_confirm'] ?? '';
    $adminCode           = trim($_POST['admin_code'] ?? '');

    $isAdminRegistration = $old['role'] === 'admin';
    $angkatanInt = (int) $old['angkatan'];

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    }

    if ($isAdminRegistration) {
        if (!hash_equals(ADMIN_REGISTRATION_CODE, $adminCode)) {
            $errors[] = 'Kode registrasi admin tidak valid. Hubungi pengelola sistem.';
        }
    } else {
        if ($old['nama_lengkap'] === '' || mb_strlen($old['nama_lengkap']) < 3) {
            $errors[] = 'Nama lengkap minimal 3 karakter.';
        }

        if ($old['nim'] === '' || !preg_match('/^[0-9A-Za-z\-]{5,25}$/', $old['nim'])) {
            $errors[] = 'NIM wajib diisi (5-25 karakter angka/huruf).';
        }

        if (!in_array($old['prodi'], $daftarProdi, true)) {
            $errors[] = 'Silakan pilih Program Studi yang valid.';
        }

        $angkatanInt = (int) $old['angkatan'];
        $currentYear = (int) date('Y');
        if ($angkatanInt < 2015 || $angkatanInt > $currentYear + 1) {
            $errors[] = 'Tahun angkatan tidak valid.';
        }

        if ($old['no_hp'] !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $old['no_hp'])) {
            $errors[] = 'Format nomor HP tidak valid.';
        }
    }

    if ($old['email'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter.';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Konfirmasi password tidak cocok.';
    }

    // Cek duplikasi email (semua peran) dan NIM (khusus mahasiswa)
    if (empty($errors)) {
        $stmtEmail = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmtEmail->execute([':email' => $old['email']]);
        if ($stmtEmail->fetch()) {
            $errors[] = 'Email sudah terdaftar. Silakan gunakan email lain.';
        }

        if (!$isAdminRegistration) {
            $stmtNim = $pdo->prepare('SELECT id FROM mahasiswa_profiles WHERE nim = :nim LIMIT 1');
            $stmtNim->execute([':nim' => $old['nim']]);
            if ($stmtNim->fetch()) {
                $errors[] = 'NIM sudah terdaftar di sistem.';
            }
        }
    }

    // Simpan ke tabel users & mahasiswa_profiles dalam transaksi
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

            $stmtUser = $pdo->prepare(
                'INSERT INTO users (email, password, role, is_active)
                 VALUES (:email, :password, :role, 1)'
            );
            $stmtUser->execute([
                ':email'    => $old['email'],
                ':password' => $hashedPassword,
                ':role'     => $isAdminRegistration ? 'admin' : 'mahasiswa',
            ]);

            $newUserId = (int) $pdo->lastInsertId();

            if ($isAdminRegistration) {
                logActivity(
                    $pdo,
                    $newUserId,
                    'REGISTER_ADMIN',
                    'Pendaftaran akun admin baru: ' . $old['email'] . '.'
                );

                createNotification(
                    $pdo,
                    $newUserId,
                    'Akun Admin Berhasil Dibuat',
                    'Akun admin FST Anda telah aktif. Anda dapat mulai memverifikasi prestasi mahasiswa melalui dashboard admin.',
                    'admin/dashboard.php'
                );
            } else {
                $stmtProfile = $pdo->prepare(
                    'INSERT INTO mahasiswa_profiles (user_id, nim, nama_lengkap, prodi, angkatan, no_hp, foto_profil, is_public)
                     VALUES (:user_id, :nim, :nama_lengkap, :prodi, :angkatan, :no_hp, :foto_profil, 1)'
                );
                $stmtProfile->execute([
                    ':user_id'      => $newUserId,
                    ':nim'          => $old['nim'],
                    ':nama_lengkap' => $old['nama_lengkap'],
                    ':prodi'        => $old['prodi'],
                    ':angkatan'     => $angkatanInt,
                    ':no_hp'        => $old['no_hp'] !== '' ? $old['no_hp'] : null,
                    ':foto_profil'  => 'default-avatar.png',
                ]);

                logActivity(
                    $pdo,
                    $newUserId,
                    'REGISTER',
                    'Pendaftaran akun mahasiswa baru: ' . $old['nama_lengkap'] . ' (NIM: ' . $old['nim'] . ').'
                );

                createNotification(
                    $pdo,
                    $newUserId,
                    'Selamat Datang di FST Student Portfolio!',
                    'Akun Anda berhasil dibuat. Lengkapi profil dan mulai unggah prestasi, pengalaman organisasi, serta sertifikat pelatihan Anda.',
                    'mahasiswa/profil.php'
                );
            }

            $pdo->commit();

            setFlash('success', 'Pendaftaran berhasil! Silakan masuk menggunakan email dan password Anda.');
            redirect('auth/login.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Terjadi kesalahan saat menyimpan data pendaftaran. Silakan coba lagi.';
        }
    }
}

$pageTitle = t('nav_register');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center py-3">
    <div class="col-md-8 col-lg-7">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-circle mb-3" style="width: 56px; height: 56px;">
                        <i class="bi bi-person-plus-fill fs-3"></i>
                    </div>
                    <h4 class="fw-bold mb-1">Registrasi Akun</h4>
                    <p class="text-muted small mb-0">Daftar sebagai mahasiswa atau admin <?= t('faculty_name') ?></p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= sanitize($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" novalidate id="registerForm">
                    <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="role" class="form-label fw-semibold small">Daftar Sebagai <span class="text-danger">*</span></label>
                            <select class="form-select" id="role" name="role" required>
                                <option value="mahasiswa" <?= $old['role'] === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
                                <option value="admin" <?= $old['role'] === 'admin' ? 'selected' : '' ?>>Admin FST</option>
                            </select>
                            <div class="form-text" id="roleHint">
                                Daftar sebagai mahasiswa untuk mulai membangun portofolio prestasi.
                            </div>
                        </div>

                        <div class="col-12 d-none" id="adminFields">
                            <label for="admin_code" class="form-label fw-semibold small">Kode Registrasi Admin <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-shield-lock"></i></span>
                                <input
                                    type="password"
                                    class="form-control"
                                    id="admin_code"
                                    name="admin_code"
                                    placeholder="Masukkan kode dari pengelola sistem"
                                    autocomplete="off"
                                >
                            </div>
                            <div class="form-text">
                                Kode ini wajib diisi untuk mencegah pendaftaran akun admin tanpa izin.
                            </div>
                        </div>

                        <div class="col-12" id="mahasiswaFields">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="nama_lengkap" class="form-label fw-semibold small">Nama Lengkap <span class="text-danger">*</span></label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="nama_lengkap"
                                        name="nama_lengkap"
                                        value="<?= sanitize($old['nama_lengkap']) ?>"
                                        placeholder="Contoh: Ahmad Fauzan"
                                        data-required="1"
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
                                        value="<?= sanitize($old['nim']) ?>"
                                        placeholder="Contoh: 11230910000010"
                                        data-required="1"
                                        required
                                    >
                                </div>

                                <div class="col-md-7">
                                    <label for="prodi" class="form-label fw-semibold small">Program Studi <span class="text-danger">*</span></label>
                                    <select class="form-select" id="prodi" name="prodi" data-required="1" required>
                                        <option value="">-- Pilih Program Studi --</option>
                                        <?php foreach ($daftarProdi as $prodiOption): ?>
                                            <option value="<?= sanitize($prodiOption) ?>" <?= $old['prodi'] === $prodiOption ? 'selected' : '' ?>>
                                                <?= sanitize($prodiOption) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-5">
                                    <label for="angkatan" class="form-label fw-semibold small">Angkatan <span class="text-danger">*</span></label>
                                    <input
                                        type="number"
                                        class="form-control"
                                        id="angkatan"
                                        name="angkatan"
                                        min="2015"
                                        max="<?= (int) date('Y') + 1 ?>"
                                        value="<?= sanitize((string) $old['angkatan']) ?>"
                                        data-required="1"
                                        required
                                    >
                                </div>

                                <div class="col-md-6">
                                    <label for="no_hp" class="form-label fw-semibold small">Nomor HP / WhatsApp</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="no_hp"
                                        name="no_hp"
                                        value="<?= sanitize($old['no_hp']) ?>"
                                        placeholder="0812xxxxxxxx"
                                    >
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label fw-semibold small" id="emailLabel">Email Mahasiswa <span class="text-danger">*</span></label>
                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                value="<?= sanitize($old['email']) ?>"
                                placeholder="nama@mhs.kampus.ac.id"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="password" class="form-label fw-semibold small">Password <span class="text-danger">*</span></label>
                            <input
                                type="password"
                                class="form-control"
                                id="password"
                                name="password"
                                placeholder="Minimal 6 karakter"
                                minlength="6"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="password_confirm" class="form-label fw-semibold small">Konfirmasi Password <span class="text-danger">*</span></label>
                            <input
                                type="password"
                                class="form-control"
                                id="password_confirm"
                                name="password_confirm"
                                placeholder="Ulangi password"
                                minlength="6"
                                required
                            >
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
                            <i class="bi bi-check-circle me-1"></i>Daftar Sekarang
                        </button>
                    </div>
                </form>

                <hr class="my-4">

                <p class="text-center small text-muted mb-0">
                    Sudah memiliki akun?
                    <a href="<?= BASE_URL ?>auth/login.php" class="text-decoration-none fw-semibold">Masuk di sini</a>
                </p>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('role');
    const mahasiswaFields = document.getElementById('mahasiswaFields');
    const adminFields = document.getElementById('adminFields');
    const adminCode = document.getElementById('admin_code');
    const emailLabel = document.getElementById('emailLabel');
    const emailInput = document.getElementById('email');
    const roleHint = document.getElementById('roleHint');

    function syncRole() {
        const isAdmin = roleSelect.value === 'admin';

        mahasiswaFields.classList.toggle('d-none', isAdmin);
        adminFields.classList.toggle('d-none', !isAdmin);

        mahasiswaFields.querySelectorAll('[data-required="1"]').forEach(function (field) {
            field.required = !isAdmin;
        });
        adminCode.required = isAdmin;

        emailLabel.innerHTML = isAdmin
            ? 'Email Admin <span class="text-danger">*</span>'
            : 'Email Mahasiswa <span class="text-danger">*</span>';
        emailInput.placeholder = isAdmin ? 'admin@kampus.ac.id' : 'nama@mhs.kampus.ac.id';
        roleHint.textContent = isAdmin
            ? 'Pendaftaran admin memerlukan kode registrasi resmi dari pengelola sistem.'
            : 'Daftar sebagai mahasiswa untuk mulai membangun portofolio prestasi.';
    }

    roleSelect.addEventListener('change', syncRole);
    syncRole();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
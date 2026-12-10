<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth_check.php';

requireGuest();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $emailInput = trim($_POST['email'] ?? '');
    $passwordInput = $_POST['password'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    }

    if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }

    if ($passwordInput === '') {
        $errors[] = 'Password wajib diisi.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.email, u.password, u.role, u.is_active,
                    mp.nama_lengkap, mp.foto_profil
             FROM users u
             LEFT JOIN mahasiswa_profiles mp ON mp.user_id = u.id
             WHERE u.email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $emailInput]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($passwordInput, $user['password'])) {
            $errors[] = 'Email atau password salah.';
        } elseif ((int) $user['is_active'] !== 1) {
            $errors[] = 'Akun Anda sedang dinonaktifkan. Hubungi Admin FST.';
        } else {
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['nama_lengkap'] = $user['role'] === 'admin'
                ? 'Admin FST'
                : ($user['nama_lengkap'] ?? $user['email']);
            $_SESSION['foto_profil'] = $user['foto_profil'] ?? 'default-avatar.png';
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            logActivity(
                $pdo,
                (int) $user['id'],
                'LOGIN',
                'Pengguna (' . $user['role'] . ') berhasil masuk ke sistem.'
            );

            setFlash('success', 'Selamat datang kembali, ' . $_SESSION['nama_lengkap'] . '!');

            if ($user['role'] === 'admin') {
                redirect('admin/dashboard.php');
            }
            redirect('mahasiswa/dashboard.php');
        }
    }
}

$pageTitle = t('nav_login');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center align-items-center py-4">
    <div class="col-md-6 col-lg-5">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-circle mb-3" style="width: 60px; height: 60px;">
                        <i class="bi bi-mortarboard-fill fs-2"></i>
                    </div>
                    <h4 class="fw-bold mb-1"><?= t('nav_login') ?></h4>
                    <p class="text-muted small mb-0"><?= t('faculty_name') ?></p>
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

                <form method="POST" action="" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>">

                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold small">Email</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                value="<?= sanitize($emailInput) ?>"
                                placeholder="nama@mhs.kampus.ac.id"
                                required
                                autofocus
                            >
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label fw-semibold small">Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                            <input
                                type="password"
                                class="form-control"
                                id="password"
                                name="password"
                                placeholder="Masukkan password"
                                required
                            >
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword" aria-label="Tampilkan password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
                        <i class="bi bi-box-arrow-in-right me-1"></i><?= t('nav_login') ?>
                    </button>
                </form>

                <hr class="my-4">

                <p class="text-center small text-muted mb-0">
                    Belum punya akun?
                    <a href="<?= BASE_URL ?>auth/register.php" class="text-decoration-none fw-semibold">Daftar di sini</a>
                </p>
            </div>
        </div>

        <div class="card border-0 bg-light mt-3">
            <div class="card-body py-2 px-3 small text-muted">
                <strong>Akun Dummy:</strong><br>
                Admin: <code>admin.fst@kampus.ac.id</code> / <code>Admin123!</code><br>
                Mahasiswa: <code>ahmad.fauzan@mhs.kampus.ac.id</code> / <code>password</code>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('togglePassword').addEventListener('click', function () {
    const input = document.getElementById('password');
    const icon = this.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('bi-eye', 'bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('bi-eye-slash', 'bi-eye');
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
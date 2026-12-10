<?php
declare(strict_types=1);

$unreadCount = 0;
$recentNotifications = [];

if (isLoggedIn()) {
    $currentUserId = (int) $_SESSION['user_id'];
    $unreadCount = getUnreadNotificationCount($pdo, $currentUserId);
    $recentNotifications = getRecentNotifications($pdo, $currentUserId, 5);
}

$currentScript = $_SERVER['SCRIPT_NAME'] ?? '';
$notifPageUrl  = isAdmin() ? 'admin/verifikasi.php' : 'mahasiswa/notifikasi.php';
$isHomePage    = basename($currentScript) === 'index.php' && !str_contains($currentScript, '/portfolio/');
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= BASE_URL ?>index.php">
            <i class="bi bi-mortarboard-fill fs-4"></i>
            <span>FST Portfolio</span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">
            <!-- Menu Kiri -->
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $isHomePage ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>index.php">
                        <i class="bi bi-house-door me-1"></i><?= t('nav_home') ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= str_contains($currentScript, '/portfolio/') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>portfolio/index.php">
                        <i class="bi bi-collection me-1"></i><?= t('nav_portfolio') ?>
                    </a>
                </li>

                <?php if (isLoggedIn() && isAdmin()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/admin/dashboard.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>admin/dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i><?= t('nav_dashboard') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/admin/verifikasi.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>admin/verifikasi.php">
                            <i class="bi bi-patch-check me-1"></i><?= t('nav_verification') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/admin/verifikasi_pelatihan.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>admin/verifikasi_pelatihan.php">
                            <i class="bi bi-award me-1"></i><?= t('nav_training_verification') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/admin/mahasiswa.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>admin/mahasiswa.php">
                            <i class="bi bi-people me-1"></i><?= t('nav_students') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/admin/laporan.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>admin/laporan.php">
                            <i class="bi bi-file-earmark-bar-graph me-1"></i><?= t('nav_reports') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/admin/activity_log.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>admin/activity_log.php">
                            <i class="bi bi-journal-text me-1"></i><?= t('nav_logs') ?>
                        </a>
                    </li>
                <?php elseif (isLoggedIn()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/mahasiswa/dashboard.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>mahasiswa/dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i><?= t('nav_dashboard') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/mahasiswa/prestasi.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>mahasiswa/prestasi.php">
                            <i class="bi bi-trophy me-1"></i><?= t('nav_achievements') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/mahasiswa/organisasi.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>mahasiswa/organisasi.php">
                            <i class="bi bi-diagram-3 me-1"></i><?= t('nav_organizations') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/mahasiswa/pelatihan.php') ? 'active fw-semibold' : '' ?>" href="<?= BASE_URL ?>mahasiswa/pelatihan.php">
                            <i class="bi bi-award me-1"></i><?= t('nav_trainings') ?>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>

            <!-- Menu Kanan: Bahasa, Notifikasi, Akun -->
            <ul class="navbar-nav align-items-lg-center gap-2">
                <!-- Language Switcher (ID / EN) -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle btn btn-sm btn-outline-light px-2 py-1 text-white" href="#" id="langDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-translate me-1"></i><?= strtoupper(sanitize($currentLang)) ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="langDropdown">
                        <li>
                            <a class="dropdown-item <?= $currentLang === 'id' ? 'active' : '' ?>" href="<?= sanitize(buildLangUrl('id')) ?>">
                                ID - <?= t('lang_id') ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item <?= $currentLang === 'en' ? 'active' : '' ?>" href="<?= sanitize(buildLangUrl('en')) ?>">
                                EN - <?= t('lang_en') ?>
                            </a>
                        </li>
                    </ul>
                </li>

                <?php if (isLoggedIn()): ?>
                    <!-- Ikon Lonceng Notifikasi -->
                    <li class="nav-item dropdown">
                        <a class="nav-link position-relative px-2" href="#" id="notifDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= t('notif_title') ?>">
                            <i class="bi bi-bell-fill fs-5"></i>
                            <?php if ($unreadCount > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem;">
                                    <?= $unreadCount > 99 ? '99+' : $unreadCount ?>
                                </span>
                            <?php endif; ?>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end shadow notif-dropdown p-0" aria-labelledby="notifDropdown">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom bg-light">
                                <span class="fw-semibold small"><?= t('notif_title') ?></span>
                                <?php if ($unreadCount > 0): ?>
                                    <a href="<?= BASE_URL . $notifPageUrl ?>" class="text-decoration-none small">
                                        <?= $unreadCount ?> Baru
                                    </a>
                                <?php endif; ?>
                            </div>

                            <?php if (empty($recentNotifications)): ?>
                                <div class="p-3 text-center text-muted small">
                                    <i class="bi bi-bell-slash d-block fs-4 mb-1"></i>
                                    <?= t('notif_empty') ?>
                                </div>
                            <?php else: ?>
                                <div class="list-group list-group-flush">
                                    <?php foreach ($recentNotifications as $notif): ?>
                                        <?php
                                        $targetUrl = !empty($notif['link'])
                                            ? BASE_URL . ltrim($notif['link'], '/')
                                            : BASE_URL . $notifPageUrl;
                                        ?>
                                        <a href="<?= sanitize($targetUrl) ?>" class="list-group-item list-group-item-action py-2 px-3 <?= (int) $notif['is_read'] === 0 ? 'notif-item-unread' : '' ?>">
                                            <div class="d-flex justify-content-between align-items-start gap-2">
                                                <strong class="small text-dark"><?= sanitize($notif['judul']) ?></strong>
                                                <?php if ((int) $notif['is_read'] === 0): ?>
                                                    <span class="badge bg-primary rounded-pill" style="font-size: 0.6rem;">New</span>
                                                <?php endif; ?>
                                            </div>
                                            <p class="mb-1 small text-secondary text-truncate"><?= sanitize($notif['pesan']) ?></p>
                                            <small class="text-muted" style="font-size: 0.72rem;">
                                                <i class="bi bi-clock me-1"></i><?= date('d M Y, H:i', strtotime($notif['created_at'])) ?>
                                            </small>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="border-top text-center py-2 bg-light">
                                <a href="<?= BASE_URL . $notifPageUrl ?>" class="text-decoration-none small fw-semibold">
                                    <?= t('notif_view_all') ?>
                                </a>
                            </div>
                        </div>
                    </li>

                    <!-- Dropdown Profil Pengguna -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center gap-1" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle fs-5"></i>
                            <span class="d-none d-xl-inline"><?= sanitize($_SESSION['nama_lengkap'] ?? $_SESSION['email'] ?? 'User') ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="userDropdown">
                            <?php if (!isAdmin()): ?>
                                <li>
                                    <a class="dropdown-item" href="<?= BASE_URL ?>mahasiswa/profil.php">
                                        <i class="bi bi-person-badge me-2"></i><?= t('nav_profile') ?>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="<?= BASE_URL ?>mahasiswa/notifikasi.php">
                                        <i class="bi bi-bell me-2"></i><?= t('notif_title') ?>
                                        <?php if ($unreadCount > 0): ?>
                                            <span class="badge bg-danger rounded-pill ms-1"><?= $unreadCount ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <?php if (!isAdmin()): ?>
                                <li>
                                    <a class="dropdown-item" href="<?= BASE_URL ?>portfolio/bookmark.php">
                                        <i class="bi bi-bookmark-star me-2"></i><?= t('nav_bookmarks') ?>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-danger" href="<?= BASE_URL ?>auth/logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i><?= t('nav_logout') ?>
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="btn btn-outline-light btn-sm px-3" href="<?= BASE_URL ?>auth/login.php">
                            <i class="bi bi-box-arrow-in-right me-1"></i><?= t('nav_login') ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-light text-primary fw-semibold btn-sm px-3" href="<?= BASE_URL ?>auth/register.php">
                            <?= t('nav_register') ?>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
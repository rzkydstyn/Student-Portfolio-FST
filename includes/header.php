<?php
declare(strict_types=1);

if (!defined('BASE_URL')) {
    require_once dirname(__DIR__) . '/config/app.php';
}

$pageTitle = isset($pageTitle) && $pageTitle !== ''
    ? sanitize($pageTitle) . ' | ' . t('app_title')
    : t('app_title');

$flashMessage = getFlash();
?>
<!DOCTYPE html>
<html lang="<?= sanitize($currentLang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>

    <!-- Bootstrap 5.3 CSS CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">

    <!-- Bootstrap Icons CDN -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">

    <style>
        body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background-color: #f8fafc;
        }
        main {
            flex: 1;
        }
        .navbar-brand fw-bold {
            letter-spacing: -0.3px;
        }
        .notif-dropdown {
            width: 340px;
            max-height: 400px;
            overflow-y: auto;
        }
        .notif-item-unread {
            background-color: #eef6ff;
        }
        .min-w-0 {
            min-width: 0;
        }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/navbar.php'; ?>

<main class="py-4">
    <div class="container">
        <?php if ($flashMessage !== null): ?>
            <?php
            $alertType = match ($flashMessage['type']) {
                'success' => 'success',
                'error', 'danger' => 'danger',
                'warning' => 'warning',
                default => 'info',
            };
            ?>
            <div class="alert alert-<?= $alertType ?> alert-dismissible fade show shadow-sm" role="alert">
                <?= sanitize($flashMessage['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
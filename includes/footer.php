<?php
declare(strict_types=1);
?>
    </div><!-- /.container -->
</main>

<footer class="bg-dark text-light pt-5 pb-3 mt-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-5">
                <h5 class="fw-bold d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-mortarboard-fill text-primary"></i>
                    <span><?= t('app_title') ?></span>
                </h5>
                <p class="text-secondary small mb-0">
                    <?= t('footer_desc') ?>
                </p>
            </div>

            <div class="col-md-3">
                <h6 class="fw-semibold mb-3"><?= t('footer_quick_links') ?></h6>
                <ul class="list-unstyled small">
                    <li class="mb-2">
                        <a href="<?= BASE_URL ?>index.php" class="text-secondary text-decoration-none">
                            <i class="bi bi-chevron-right me-1"></i><?= t('nav_home') ?>
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="<?= BASE_URL ?>modules/portfolio/index.php" class="text-secondary text-decoration-none">
                            <i class="bi bi-chevron-right me-1"></i><?= t('nav_portfolio') ?>
                        </a>
                    </li>
                    <?php if (!isLoggedIn()): ?>
                        <li class="mb-2">
                            <a href="<?= BASE_URL ?>modules/auth/login.php" class="text-secondary text-decoration-none">
                                <i class="bi bi-chevron-right me-1"></i><?= t('nav_login') ?>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="col-md-4">
                <h6 class="fw-semibold mb-3"><?= t('footer_contact') ?></h6>
                <ul class="list-unstyled small text-secondary">
                    <li class="mb-2">
                        <i class="bi bi-building me-2 text-primary"></i><?= t('faculty_name') ?>
                    </li>
                    <li class="mb-2">
                        <i class="bi bi-envelope me-2 text-primary"></i>admin.fst@kampus.ac.id
                    </li>
                    <li class="mb-0">
                        <i class="bi bi-geo-alt me-2 text-primary"></i>Gedung Fakultas Sains dan Teknologi
                    </li>
                </ul>
            </div>
        </div>

        <hr class="border-secondary my-4">

        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center small text-secondary">
            <div>&copy; <?= date('Y') ?> <?= t('faculty_name') ?>. <?= t('footer_copyright') ?></div>
            <div>Built with PHP 8 Native &amp; Bootstrap 5</div>
        </div>
    </div>
</footer>

<!-- Bootstrap 5.3 JS Bundle CDN -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

<!-- Custom JS -->
<script src="<?= BASE_URL ?>assets/js/main.js"></script>
</body>
</html>
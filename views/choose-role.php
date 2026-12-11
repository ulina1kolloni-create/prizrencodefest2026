<?php
declare(strict_types=1);
$title = t('auth.join_counsel').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="role-selection-section">
    <div class="container role-selection-container">
        <p class="eyebrow"><?= e(t('auth.join_counsel')) ?></p>
        <h1><?= e(t('auth.how_use')) ?></h1>
        <p class="role-selection-intro"><?= e(t('ui.role_selection_intro')) ?></p>
        <div class="role-card-grid">
            <a class="account-role-card" href="<?= e(url('/register/client')) ?>">
                <span class="role-card-number">01</span><span class="role-card-icon" aria-hidden="true">↗</span>
                <h2><?= e(t('auth.client_account')) ?></h2><p><?= e(t('ui.role_client_copy')) ?></p>
                <span class="role-card-link"><?= e(t('auth.continue_client')) ?> <span aria-hidden="true">→</span></span>
            </a>
            <a class="account-role-card" href="<?= e(url('/register/lawyer')) ?>">
                <span class="role-card-number">02</span><span class="role-card-icon" aria-hidden="true">§</span>
                <h2><?= e(t('auth.lawyer_account')) ?></h2><p><?= e(t('ui.role_lawyer_copy')) ?></p>
                <span class="role-card-link"><?= e(t('auth.join_lawyer')) ?> <span aria-hidden="true">→</span></span>
            </a>
        </div>
        <p class="auth-switch"><?= e(t('ui.role_already_account')) ?> <a href="<?= e(url('/login')) ?>"><?= e(t('log_in')) ?></a></p>
    </div>
</section>
<?php require __DIR__.'/layout-end.php'; ?>

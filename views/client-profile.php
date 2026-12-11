<?php
declare(strict_types=1);
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><a class="back-link" href="<?= e(url('/dashboard')) ?>">← <?= e(t('ui.back_dashboard')) ?></a><p class="eyebrow"><?= e(t('profile')) ?></p><h1><?= e(t('profile')) ?><em>.</em></h1><p><?= e(t('ui.client_profile_intro')) ?></p></div></section>
<section class="section"><div class="container narrow-container"><form class="form-card wide-form" method="POST" action="<?= e(url('/profile')) ?>">
    <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="_method" value="PUT">
    <h2><?= e(t('ui.account_details')) ?></h2>
    <label class="field-label" for="name"><?= e(t('ui.account_name')) ?></label><input class="form-control" id="name" name="name" value="<?= e($old['name']) ?>" maxlength="120" required><?php if (isset($errors['name'])): ?><p class="field-error"><?= e($errors['name']) ?></p><?php endif; ?>
    <label class="field-label" for="email"><?= e(t('ui.email_address')) ?></label><input class="form-control" id="email" name="email" type="email" value="<?= e($old['email']) ?>" maxlength="255" required><?php if (isset($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>
    <label class="field-label" for="phone"><?= e(t('ui.phone')) ?></label><input class="form-control" id="phone" name="phone" type="tel" value="<?= e($old['phone']) ?>" maxlength="40"><?php if (isset($errors['phone'])): ?><p class="field-error"><?= e($errors['phone']) ?></p><?php endif; ?>
    <label class="field-label" for="city"><?= e(t('ui.city')) ?></label><input class="form-control" id="city" name="city" value="<?= e($old['city']) ?>" maxlength="100"><?php if (isset($errors['city'])): ?><p class="field-error"><?= e($errors['city']) ?></p><?php endif; ?>
    <h2><?= e(t('ui.change_password')) ?></h2>
    <p class="form-footnote"><?= e(t('ui.password_change_optional')) ?></p>
    <label class="field-label" for="current_password"><?= e(t('ui.current_password')) ?></label><input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password"><?php if (isset($errors['current_password'])): ?><p class="field-error"><?= e($errors['current_password']) ?></p><?php endif; ?>
    <label class="field-label" for="new_password"><?= e(t('ui.new_password')) ?></label><input class="form-control" id="new_password" name="new_password" type="password" autocomplete="new-password"><?php if (isset($errors['new_password'])): ?><p class="field-error"><?= e($errors['new_password']) ?></p><?php endif; ?>
    <label class="field-label" for="new_password_confirmation"><?= e(t('ui.confirm_new_password')) ?></label><input class="form-control" id="new_password_confirmation" name="new_password_confirmation" type="password" autocomplete="new-password">
    <button class="button button-dark" type="submit"><?= e(t('ui.save_settings')) ?> <span aria-hidden="true">→</span></button>
</form></div></section>
<?php require __DIR__.'/layout-end.php'; ?>

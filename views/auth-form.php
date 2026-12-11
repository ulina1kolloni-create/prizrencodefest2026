<?php
declare(strict_types=1);
$title = t($mode === 'login' ? 'log_in' : 'sign_up').' — '.t('brand');
$errors = $_SESSION['auth_errors'] ?? [];
$old = $_SESSION['auth_old'] ?? [];
unset($_SESSION['auth_errors'], $_SESSION['auth_old']);
require __DIR__.'/layout-start.php';
?>
<section class="auth-section"><div class="auth-aside"><p class="eyebrow eyebrow-light"><?= e(t('ui.simple_next_step')) ?></p><h1><?= e(t($mode === 'login' ? 'auth.welcome_back' : 'auth.find_way_forward')) ?></h1><p><?= e(t($mode === 'login' ? 'ui.login_intro' : 'ui.register_intro')) ?></p><div class="auth-aside-note"><span>“</span><p><?= e(t('ui.clear_information_quote')) ?></p></div></div>
    <div class="auth-form-wrap"><form class="form-card" method="POST" action="<?= e(url($mode === 'login' ? '/login' : '/register')) ?>"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
        <p class="eyebrow"><?= e(t($mode === 'login' ? 'ui.your_account' : 'ui.get_started')) ?></p><h2><?= e(t($mode === 'login' ? 'ui.login_title' : 'ui.register_title')) ?></h2>
        <?php if ($mode === 'register'): ?>
            <input type="hidden" name="role" value="<?= e($role) ?>">
            <p class="selected-role"><?= e(str_replace(':role', t($role === 'lawyer' ? 'auth.lawyer' : 'auth.client'), t('ui.creating_account'))) ?> · <a href="<?= e(url('/register')) ?>"><?= e(t('ui.change_account_type')) ?></a></p>
            <label class="field-label" for="name"><?= e(t('ui.full_name')) ?></label><input class="form-control" id="name" name="name" value="<?= e($old['name'] ?? '') ?>" autocomplete="name" required><?php if (isset($errors['name'])): ?><p class="field-error"><?= e($errors['name']) ?></p><?php endif; ?>
        <?php elseif ($role === 'administrator'): ?>
            <input type="hidden" name="role" value="administrator">
            <p class="selected-role"><?= e(t('ui.administrator_sign_in')) ?> · <a href="<?= e(url('/login')) ?>"><?= e(t('ui.client_or_lawyer_sign_in')) ?></a></p>
        <?php else: ?>
            <fieldset class="role-choice"><legend><?= e(t('auth.account_type')) ?></legend><label><input type="radio" name="role" value="client"<?= ($old['role'] ?? $role) === 'client' ? ' checked' : '' ?>><span><?= e(t('auth.client')) ?></span></label><label><input type="radio" name="role" value="lawyer"<?= ($old['role'] ?? $role) === 'lawyer' ? ' checked' : '' ?>><span><?= e(t('auth.lawyer')) ?></span></label></fieldset>
        <?php endif; ?>
        <?php if (isset($errors['role'])): ?><p class="field-error"><?= e($errors['role']) ?></p><?php endif; ?>
        <label class="field-label" for="email"><?= e(t('contact.email_address')) ?></label><input class="form-control" id="email" type="email" name="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="email" required><?php if (isset($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>
        <label class="field-label" for="password"><?= e(t('auth.password')) ?></label><input class="form-control" id="password" type="password" name="password" autocomplete="<?= $mode === 'login' ? 'current-password' : 'new-password' ?>" required><?php if (isset($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>
        <?php if ($mode === 'register'): ?><label class="field-label" for="password_confirmation"><?= e(t('ui.confirm_password')) ?></label><input class="form-control" id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required><?php endif; ?>
        <?php if ($mode === 'login'): ?><label class="remember-option"><input type="checkbox" name="remember"> <?= e(t('ui.remember_me')) ?></label><?php endif; ?>
        <button class="button button-dark button-wide" type="submit"><?= e(t($mode === 'login' ? 'log_in' : 'sign_up')) ?> <span aria-hidden="true">→</span></button>
        <?php if ($mode === 'register' && $role === 'lawyer'): ?><p class="form-footnote"><?= e(t('ui.lawyer_profile_note')) ?></p><?php endif; ?>
        <p class="auth-switch"><?php if ($mode === 'login'): ?><?= e(t('ui.new_to_counsel')) ?> <a href="<?= e(url('/register')) ?>"><?= e(t('ui.create_account')) ?></a>. <?php if ($role !== 'administrator'): ?><a href="<?= e(url('/admin/sign-in')) ?>"><?= e(t('ui.administrator_sign_in')) ?></a><?php endif; ?><?php else: ?><?= e(t('ui.already_account')) ?> <a href="<?= e(url('/login/'.$role)) ?>"><?= e(t('log_in')) ?></a><?php endif; ?></p>
    </form></div>
</section>
<?php require __DIR__.'/layout-end.php'; ?>

<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($_SESSION['csrf']) ?>">
    <meta name="description" content="<?= e(t('page_home.description')) ?>">
    <title><?= e($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('/assets/app-BwQEpY7d.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/mobile-menu.css?v=7')) ?>">
    <script type="module" src="<?= e(url('/assets/app-chat-focus-4A45ECD5E74D.js')) ?>"></script>
</head>
<body>
<header class="site-header"><div class="container nav-wrap<?= $user !== null ? ($user['role'] === 'lawyer' ? ' nav-wrap-lawyer' : ' nav-wrap-client') : '' ?>">
    <a class="brand" href="<?= e(url('/')) ?>" aria-label="<?= e(t('ui.brand_home')) ?>"><span class="brand-mark" aria-hidden="true">C</span><span><?= e(t('brand')) ?><span class="brand-period">.</span></span></a>
    <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-nav" aria-label="<?= e(t('navigation.open_menu')) ?>" data-open-menu-label="<?= e(t('navigation.open_menu')) ?>" data-close-menu-label="<?= e(t('navigation.close_menu')) ?>"><span></span><span></span></button>
    <nav class="primary-nav<?= $user !== null ? ($user['role'] === 'lawyer' ? ' primary-nav-lawyer' : ' primary-nav-client') : '' ?>" id="primary-nav" aria-label="<?= e(t('navigation.main')) ?>">
        <?php if ($user !== null && $user['role'] === 'lawyer'): ?>
        <a href="<?= e(url('/lawyer/dashboard')) ?>"><?= e(t('lawyer_nav.dashboard')) ?></a>
        <a href="<?= e(url('/lawyer/cases')) ?>"><?= e(t('case_assistant.title')) ?></a>
        <a href="<?= e(url('/lawyer/profile/edit')) ?>"><?= e(t('lawyer_nav.profile')) ?></a>
        <a href="<?= e(url('/lawyer/appointments')) ?>"><?= e(t('lawyer_nav.appointments')) ?></a>
        <a href="<?= e(url('/lawyer/clients')) ?>"><?= e(t('lawyer_nav.clients')) ?></a>
        <a href="<?= e(url('/lawyer/messages')) ?>"><?= e(t('lawyer_nav.messages')) ?></a>
        <a href="<?= e(url('/lawyer/reviews')) ?>"><?= e(t('lawyer_nav.reviews')) ?></a>
        <a href="<?= e(url('/lawyer/availability')) ?>"><?= e(t('lawyer_nav.availability')) ?></a>
        <a href="<?= e(url('/lawyer/settings')) ?>"><?= e(t('lawyer_nav.settings')) ?></a>
        <form method="POST" action="<?= e(url('/logout')) ?>" class="lawyer-nav-logout"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button type="submit"><?= e(t('log_out')) ?></button></form>
        <?php elseif ($user !== null): ?>
        <a href="<?= e(url('/')) ?>"><?= e(t('home')) ?></a>
        <a href="<?= e(url('/lawyers')) ?>"><?= e(t('find_lawyer')) ?></a>
        <a href="<?= e(url('/dashboard')) ?>"><?= e(t('dashboard')) ?></a>
        <a href="<?= e(url('/appointments')) ?>"><?= e(t('client_nav.appointments')) ?></a>
        <a href="<?= e(url('/saved-lawyers')) ?>"><?= e(t('saved_lawyers')) ?></a>
        <a href="<?= e(url('/messages')) ?>"><?= e(t('client_nav.messages')) ?></a>
        <a href="<?= e(url('/questionnaire')) ?>"><?= e(t('questionnaire.title')) ?></a>
        <a href="<?= e(url('/document-analyzer')) ?>"><?= e(t('document_analyzer.title')) ?></a>
        <a href="<?= e(url('/profile')) ?>"><?= e(t('profile')) ?></a>
        <form method="POST" action="<?= e(url('/logout')) ?>" class="client-nav-logout"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button type="submit"><?= e(t('log_out')) ?></button></form>
        <?php else: ?>
        <a href="<?= e(url('/')) ?>"><?= e(t('home')) ?></a>
        <a href="<?= e(url('/specializations')) ?>"><?= e(t('specializations')) ?></a>
        <a href="<?= e(url('/about')) ?>"><?= e(t('about')) ?></a>
        <a href="<?= e(url('/contact')) ?>"><?= e(t('contact.page_title')) ?></a>
        <a class="mobile-nav-auth" href="<?= e(url('/login')) ?>"><?= e(t('log_in')) ?></a>
        <a class="mobile-nav-auth" href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?></a>
        <?php endif; ?>
    </nav>
    <div class="nav-actions">
        <form method="POST" action="<?= e(url('/language')) ?>" class="language-switcher-form">
            <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="return_to" value="<?= e($path) ?>">
            <label class="sr-only" for="locale-switch"><?= e(t('language')) ?></label>
            <select id="locale-switch" name="locale" aria-label="<?= e(t('language')) ?>" onchange="this.form.submit()">
                <option value="sq"<?= $locale === 'sq' ? ' selected' : '' ?>><?= e(t('ui.language_albanian')) ?></option>
                <option value="en"<?= $locale === 'en' ? ' selected' : '' ?>><?= e(t('ui.language_english')) ?></option>
            </select>
        </form>
        <?php if ($user !== null): ?>
        <?php if ($user['role'] === 'lawyer'): ?><span class="nav-login"><?= e($user['name']) ?></span><?php endif; ?>
        <form method="POST" action="<?= e(url('/logout')) ?>"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button class="button button-small button-outline" type="submit"><?= e(t('log_out')) ?></button></form>
        <?php else: ?>
        <a class="nav-login" href="<?= e(url('/login')) ?>"><?= e(t('log_in')) ?></a>
        <a class="button button-small" href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?></a>
        <?php endif; ?>
    </div>
</div></header>
<?php if (isset($_SESSION['status']) && (is_string($_SESSION['status']) || is_numeric($_SESSION['status']))): ?>
<div class="container"><div class="flash-message" role="status"><?= e($_SESSION['status']) ?></div></div>
<?php unset($_SESSION['status']); endif; ?>
<main>

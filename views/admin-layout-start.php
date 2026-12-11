<?php
declare(strict_types=1);
$adminRoleKey = $user['role'] === 'super_admin' ? 'super_admin' : $user['role'];
$title = adminT($sections[$section][2]).' · '.t('brand');
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($_SESSION['csrf']) ?>">
    <title><?= e($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('/assets/app-BwQEpY7d.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/mobile-menu.css?v=7')) ?>">
    <script type="module" src="<?= e(url('/assets/app-chat-focus-4A45ECD5E74D.js')) ?>"></script>
</head>
<body class="admin-body"><div class="admin-shell">
    <aside class="admin-sidebar" id="admin-sidebar">
        <a class="admin-brand" href="<?= e(url('/admin')) ?>"><span class="admin-brand-mark">C</span><span><strong>Counsel</strong><small><?= e(adminT('layout.platform_admin')) ?></small></span></a>
        <div class="admin-profile"><span class="admin-avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span><span><strong><?= e($user['name']) ?></strong><small><?= e(adminT('layout.'.$adminRoleKey)) ?></small></span></div>
        <nav class="admin-nav" aria-label="<?= e(adminT('layout.navigation')) ?>">
            <?php foreach ($availableSections as $key => [$href, $permission, $label]): ?><a href="<?= e(url($href)) ?>"<?= $key === $section ? ' class="is-active"' : '' ?>><span><?= e(match ($key) { 'dashboard' => '◫', 'lawyers' => '♙', 'clients' => '♧', 'appointments' => '▣', 'reviews' => '★', 'contact_messages' => '✉', default => '✓' }) ?></span><?= e(adminT($label)) ?></a><?php endforeach; ?>
        </nav>
        <div class="admin-sidebar-bottom"><a href="<?= e(url('/')) ?>"><?= e(adminT('layout.view_public_site')) ?></a><form method="POST" action="<?= e(url('/logout')) ?>"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button type="submit"><?= e(adminT('layout.sign_out')) ?> <span>↗</span></button></form></div>
    </aside>
    <main class="admin-main">
        <header class="admin-topbar"><button class="admin-menu-toggle" type="button" aria-label="<?= e(adminT('layout.toggle_navigation')) ?>" aria-expanded="false" aria-controls="admin-sidebar" data-admin-menu-toggle>☰</button><div><span class="admin-breadcrumb"><?= e(adminT('layout.platform_management')) ?></span><h1><?= e(adminT($sections[$section][2])) ?></h1></div>
            <div class="admin-topbar-right"><span class="admin-live-dot"></span><span><?= e(adminT('layout.live_data')) ?></span>
                <form method="POST" action="<?= e(url('/language')) ?>" class="admin-language-switcher"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="return_to" value="<?= e($path) ?>"><label class="sr-only" for="admin-locale-switch"><?= e(adminT('layout.language')) ?></label><select id="admin-locale-switch" name="locale" aria-label="<?= e(adminT('layout.language')) ?>" onchange="this.form.submit()"><option value="sq"<?= $locale === 'sq' ? ' selected' : '' ?>><?= e(t('ui.language_albanian')) ?></option><option value="en"<?= $locale === 'en' ? ' selected' : '' ?>><?= e(t('ui.language_english')) ?></option></select></form>
                <?php if (in_array($user['role'], ['super_admin', 'admin', 'moderator'], true)): ?><a class="admin-bell-link" href="<?= e(url('/admin/notifications')) ?>" aria-label="<?= e(adminT('layout.notifications')) ?>">♧</a><?php endif; ?>
                <form method="POST" action="<?= e(url('/logout')) ?>" class="admin-topbar-signout"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button type="submit"><?= e(adminT('layout.sign_out')) ?></button></form><time><?= e((new DateTimeImmutable('now'))->format('D, j M')) ?></time>
            </div>
        </header>
        <div class="admin-content">
            <?php if (isset($_SESSION['status']) && (is_string($_SESSION['status']) || is_numeric($_SESSION['status']))): ?>
                <div class="flash-message" role="status"><?= e($_SESSION['status']) ?></div>
                <?php unset($_SESSION['status']); ?>
            <?php endif; ?>

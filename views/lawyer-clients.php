<?php
declare(strict_types=1);
$title = t('lawyer_nav.clients').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><a class="back-link" href="<?= e(url('/lawyer/dashboard')) ?>">← <?= e(t('ui.back_dashboard')) ?></a><p class="eyebrow"><?= e(t('ui.lawyer_workspace')) ?></p><h1><?= e(t('lawyer_nav.clients')) ?><em>.</em></h1><p><?= e(t('ui.clients_intro')) ?></p></div></section>
<section class="section"><div class="container account-dashboard">
    <?php foreach ($clients as $client): ?>
    <article class="dashboard-card client-record">
        <div><p class="eyebrow"><?= e(t('ui.client_record')) ?></p><h2><?= e($client['name']) ?></h2><a href="mailto:<?= e($client['email']) ?>"><?= e($client['email']) ?></a></div>
        <div><span><?= e(str_replace(':count', (string) $client['request_count'], t('ui.client_request_count'))) ?></span>
            <span><?= e(t('ui.last_contact')) ?>: <?= e(dashboardDate($client['last_contact'])) ?></span>
            <span><?= e(t('consultation_status.'.$client['last_status'])) ?></span>
        </div>
        <a class="button button-outline button-small" href="<?= e(url('/lawyer/messages')) ?>"><?= e(t('lawyer_nav.messages')) ?></a>
    </article>
    <?php endforeach; ?>
    <?php if ($clients === []): ?><div class="dashboard-card empty-state"><h2><?= e(t('ui.no_clients_yet')) ?></h2><p><?= e(t('ui.no_clients_detail')) ?></p></div><?php endif; ?>
    <?php if ($total > 12): ?>
    <nav role="navigation" aria-label="Pagination Navigation"><div class="flex gap-2 items-center justify-between">
        <?php if ($page > 1): ?><a rel="prev" class="button button-outline button-small" href="<?= e(url('/lawyer/clients?page='.($page - 1))) ?>">← <?= e($locale === 'sq' ? 'E mëparshme' : 'Previous') ?></a><?php endif; ?>
        <span><?= e($page) ?> / <?= e((int) ceil($total / 12)) ?></span>
        <?php if ($page * 12 < $total): ?><a rel="next" class="button button-outline button-small" href="<?= e(url('/lawyer/clients?page='.($page + 1))) ?>"><?= e($locale === 'sq' ? 'Tjetra' : 'Next') ?> →</a><?php endif; ?>
    </div></nav>
    <?php endif; ?>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

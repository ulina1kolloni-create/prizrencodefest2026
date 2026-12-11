<?php
declare(strict_types=1);
$title = t($isLawyer ? 'lawyer_nav.messages' : 'client_nav.messages').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><a class="back-link" href="<?= e(url($isLawyer ? '/lawyer/dashboard' : '/dashboard')) ?>">← <?= e(t('ui.back_dashboard')) ?></a><p class="eyebrow"><?= e(t($isLawyer ? 'ui.lawyer_workspace' : 'dashboard')) ?></p><h1><?= e(t($isLawyer ? 'lawyer_nav.messages' : 'client_nav.messages')) ?><em>.</em></h1><p><?= e(t($isLawyer ? 'ui.messages_intro' : 'ui.conversation_intro')) ?></p></div></section>
<section class="section"><div class="container account-dashboard">
    <?php foreach ($conversations as $conversation): ?>
    <article class="dashboard-card">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?php if ($isLawyer): ?><?= e(dashboardDate($conversation['created_at'])) ?> · <?php endif; ?><?= e(t('consultation_status.'.$conversation['status'])) ?></p><h2><?= e($isLawyer ? $conversation['client_name'] : $conversation['lawyer_name']) ?></h2></div><a class="button button-outline button-small" href="<?= e(url('/consultation-requests/'.$conversation['id'].'/messages')) ?>"><?= e(t('ui.open_conversation')) ?> →</a></div>
        <?php if ($isLawyer): ?><p><?= e($conversation['client_email']) ?></p><?php else: ?><p><?= e(specialtyLabel($conversation['specialization'] ?? '')) ?> · <?= e($conversation['city']) ?></p><?php endif; ?>
        <p<?= $isLawyer ? ' class="request-message"' : '' ?>><?= e($conversation['latest_body'] ?? $conversation['message']) ?></p>
    </article>
    <?php endforeach; ?>
    <?php if ($conversations === []): ?><div class="dashboard-card empty-state"><h2><?= e(t($isLawyer ? 'ui.no_messages_yet' : 'ui.no_conversations')) ?></h2><p><?= e(t($isLawyer ? 'ui.no_messages_detail' : 'ui.no_conversations_detail')) ?></p><?php if (! $isLawyer): ?><a class="button button-dark" href="<?= e(url('/lawyers')) ?>"><?= e(t('find_lawyer')) ?></a><?php endif; ?></div><?php endif; ?>
    <?php if ($total > 15): ?>
    <nav role="navigation" aria-label="Pagination Navigation"><div class="flex gap-2 items-center justify-between">
        <?php if ($page > 1): ?><a rel="prev" class="button button-outline button-small" href="<?= e(url($path.'?page='.($page - 1))) ?>">← <?= e($locale === 'sq' ? 'E mëparshme' : 'Previous') ?></a><?php endif; ?>
        <span><?= e($page) ?> / <?= e((int) ceil($total / 15)) ?></span>
        <?php if ($page * 15 < $total): ?><a rel="next" class="button button-outline button-small" href="<?= e(url($path.'?page='.($page + 1))) ?>"><?= e($locale === 'sq' ? 'Tjetra' : 'Next') ?> →</a><?php endif; ?>
    </div></nav>
    <?php endif; ?>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

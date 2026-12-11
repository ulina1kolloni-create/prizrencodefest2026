<?php

declare(strict_types=1);

$title = t('case_assistant.title').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero">
    <div class="container">
        <a class="back-link" href="<?= e(url('/lawyer/dashboard')) ?>">← <?= e(t('ui.back_dashboard')) ?></a>
        <p class="eyebrow"><?= e(t('ui.lawyer_workspace')) ?></p>
        <h1><?= e(t('case_assistant.title')) ?><em>.</em></h1>
        <p><?= e(t('case_assistant.index_intro')) ?></p>
    </div>
</section>
<section class="section">
    <div class="container account-dashboard case-list">
        <?php foreach ($cases as $case): ?>
            <article class="dashboard-card case-list-card">
                <div>
                    <p class="eyebrow"><?= e(t('case_assistant.case_number', ['id' => $case['id']])) ?></p>
                    <h2><?= e($case['client_name'] ?? t('case_assistant.removed_account')) ?></h2>
                    <p><?= e(t('consultation_status.'.$case['status'])) ?> · <?= e(dashboardDate($case['created_at'])) ?></p>
                </div>
                <div class="case-list-meta">
                    <span><?= e(t('case_assistant.message_count', ['count' => (int) $case['messages_count']])) ?></span>
                    <?php if ($case['appointment_at'] !== null): ?>
                        <span><?= e(t('case_assistant.next_appointment')) ?>: <?= e(dashboardDate($case['appointment_at'], true)) ?></span>
                    <?php endif; ?>
                </div>
                <p class="case-list-excerpt"><?= e(mb_substr($case['message'], 0, 237, 'UTF-8').(mb_strlen($case['message'], 'UTF-8') > 240 ? '…' : '')) ?></p>
                <a class="button button-dark" href="<?= e(url('/lawyer/cases/'.$case['id'])) ?>"><?= e(t('case_assistant.open_case')) ?> <span aria-hidden="true">→</span></a>
            </article>
        <?php endforeach; ?>
        <?php if ($cases === []): ?>
            <div class="dashboard-card empty-state">
                <h2><?= e(t('case_assistant.no_cases')) ?></h2>
                <p><?= e(t('case_assistant.no_cases_detail')) ?></p>
            </div>
        <?php endif; ?>
        <?php if ($total > 12): ?>
            <nav role="navigation" aria-label="Pagination Navigation">
                <div class="flex gap-2 items-center justify-between">
                    <?php if ($page > 1): ?><a rel="prev" class="button button-outline button-small" href="<?= e(url('/lawyer/cases?page='.($page - 1))) ?>">← <?= e($locale === 'sq' ? 'E mëparshme' : 'Previous') ?></a><?php endif; ?>
                    <span><?= e($page) ?> / <?= e((int) ceil($total / 12)) ?></span>
                    <?php if ($page * 12 < $total): ?><a rel="next" class="button button-outline button-small" href="<?= e(url('/lawyer/cases?page='.($page + 1))) ?>"><?= e($locale === 'sq' ? 'Tjetra' : 'Next') ?> →</a><?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__.'/layout-end.php'; ?>

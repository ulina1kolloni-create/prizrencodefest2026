<?php
declare(strict_types=1);
$title = t('lawyer_nav.appointments').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><a class="back-link" href="<?= e(url('/lawyer/dashboard')) ?>">← <?= e(t('ui.back_dashboard')) ?></a><p class="eyebrow"><?= e(t('ui.lawyer_workspace')) ?></p><h1><?= e(t('lawyer_nav.appointments')) ?><em>.</em></h1><p><?= e(t('ui.appointments_intro')) ?></p></div></section>
<section class="section"><div class="container account-dashboard">
    <?php if (is_string($statusError)): ?><div class="flash-message flash-message-error" role="alert"><?= e($statusError) ?></div><?php endif; ?>
    <?php foreach ($appointments as $appointment): ?>
    <article class="dashboard-card">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('ui.consultation_request')) ?> · <?= e(dashboardDate($appointment['created_at'])) ?></p><h2><?= e($appointment['client_name'] ?? '') ?></h2></div><span class="request-count"><?= e(t('consultation_status.'.$appointment['status'])) ?></span></div>
        <?php if ($appointment['appointment_at'] !== null): ?><p><strong><?= e(t('ui.preferred_appointment_time')) ?>:</strong> <?= e(dashboardDate($appointment['appointment_at'], true)) ?> · <?= e(t($appointment['status'] === 'accepted' ? 'ui.appointment_confirmed' : 'ui.awaiting_confirmation')) ?></p><?php endif; ?>
        <p><?= e($appointment['client_email'] ?? '') ?></p>
        <p class="request-message"><?= e($appointment['message']) ?></p>
        <div class="request-actions">
            <a class="button button-outline button-small" href="<?= e(url('/lawyer/cases/'.$appointment['id'])) ?>"><?= e(t('case_assistant.open_case')) ?></a>
            <a class="text-link" href="mailto:<?= e($appointment['client_email'] ?? '') ?>"><?= e(t('ui.reply_email')) ?> ↗</a>
            <form method="POST" action="<?= e(url('/lawyer/appointments/'.$appointment['id'].'/status')) ?>" class="request-status-form">
                <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="_method" value="PATCH"><input type="hidden" name="page" value="<?= e($page) ?>">
                <label class="sr-only" for="status-<?= e($appointment['id']) ?>"><?= e(t('ui.update_request_status')) ?></label>
                <select class="form-control" id="status-<?= e($appointment['id']) ?>" name="status">
                    <?php if ($appointment['status'] === 'pending'): ?><option value="pending" selected disabled><?= e(t('consultation_status.pending')) ?></option><?php endif; ?>
                    <?php foreach (['accepted', 'declined', 'completed'] as $status): ?><option value="<?= e($status) ?>"<?= $appointment['status'] === $status ? ' selected' : '' ?>><?= e(t('consultation_status.'.$status)) ?></option><?php endforeach; ?>
                </select>
                <button class="button button-outline button-small" type="submit"><?= e(t('ui.update_status')) ?></button>
            </form>
        </div>
    </article>
    <?php endforeach; ?>
    <?php if ($appointments === []): ?><div class="dashboard-card empty-state"><h2><?= e(t('ui.no_requests')) ?></h2><p><?= e(t('ui.no_appointments_detail')) ?></p></div><?php endif; ?>
    <?php if ($total > 12): ?>
    <nav role="navigation" aria-label="Pagination Navigation"><div class="flex gap-2 items-center justify-between">
        <?php if ($page > 1): ?><a rel="prev" class="button button-outline button-small" href="<?= e(url('/lawyer/appointments?page='.($page - 1))) ?>">← <?= e($locale === 'sq' ? 'E mëparshme' : 'Previous') ?></a><?php endif; ?>
        <span><?= e($page) ?> / <?= e((int) ceil($total / 12)) ?></span>
        <?php if ($page * 12 < $total): ?><a rel="next" class="button button-outline button-small" href="<?= e(url('/lawyer/appointments?page='.($page + 1))) ?>"><?= e($locale === 'sq' ? 'Tjetra' : 'Next') ?> →</a><?php endif; ?>
    </div></nav>
    <?php endif; ?>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

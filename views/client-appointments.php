<?php
declare(strict_types=1);
require __DIR__.'/layout-start.php';
?>
<section class="page-hero page-hero-soft"><div class="container">
    <p class="eyebrow"><?= e(t('client_nav.appointments')) ?></p>
    <h1><?= e(t('appointment_management.history_title')) ?><em>.</em></h1>
    <p><?= e(t('appointment_management.history_intro')) ?></p>
</div></section>
<section class="section"><div class="container dashboard-grid">
    <div class="dashboard-card dashboard-span-2">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('client_nav.appointments')) ?></p><h2><?= e(t('appointment_management.history_title')) ?></h2></div><a class="button button-outline button-small" href="<?= e(url('/dashboard')) ?>"><?= e(t('dashboard')) ?></a></div>
        <?php foreach ($appointments as $appointment): ?>
        <article class="consultation-item">
            <div><strong><?= e($appointment['lawyer_name'] ?? t('find_lawyer')) ?></strong><span><?= e(t('consultation_status.'.$appointment['status'])) ?> · <?= e(dashboardDate($appointment['created_at'])) ?></span></div>
            <?php if ($appointment['appointment_at'] !== null): ?><p><strong><?= e(t('ui.preferred_appointment_time')) ?>:</strong> <?= e(dashboardDate($appointment['appointment_at'], true)) ?></p><?php endif; ?>
            <?php if ($appointment['lawyer_slug'] !== null): ?><div class="inline-actions"><a class="text-link" href="<?= e(url('/lawyers/'.rawurlencode($appointment['lawyer_slug']))) ?>"><?= e(t('directory.view_profile')) ?> →</a><a class="text-link" href="<?= e(url('/consultation-requests/'.$appointment['id'].'/messages')) ?>"><?= e(t('client_nav.messages')) ?> →</a></div><?php endif; ?>
            <p><?= e($appointment['message']) ?></p>
            <?php if ($appointment['status'] === 'pending'): ?>
            <form class="review-form review-form-compact" method="POST" action="<?= e(url('/consultation-requests/'.$appointment['id'])) ?>">
                <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="_method" value="PATCH">
                <h3><?= e(t('appointment_management.edit_pending')) ?></h3>
                <label class="field-label" for="appointment-date-<?= e($appointment['id']) ?>"><?= e(t('ui.preferred_appointment_time')) ?></label>
                <input class="form-control" type="datetime-local" id="appointment-date-<?= e($appointment['id']) ?>" name="appointment_at" value="<?= e($appointment['appointment_input']) ?>" required>
                <?php if (isset($appointment['edit_errors']['appointment_at'])): ?><p class="field-error" role="alert"><?= e($appointment['edit_errors']['appointment_at']) ?></p><?php endif; ?>
                <label class="field-label" for="appointment-message-<?= e($appointment['id']) ?>"><?= e(t('contact.message')) ?></label>
                <textarea class="form-control" id="appointment-message-<?= e($appointment['id']) ?>" name="message" rows="3" minlength="20" maxlength="5000" required><?= e($appointment['edit_message'] ?? $appointment['message']) ?></textarea>
                <?php if (isset($appointment['edit_errors']['message'])): ?><p class="field-error" role="alert"><?= e($appointment['edit_errors']['message']) ?></p><?php endif; ?>
                <div class="inline-actions"><button class="button button-outline button-small" type="submit"><?= e(t('appointment_management.save_changes')) ?></button></div>
            </form>
            <?php endif; ?>
            <?php if (in_array($appointment['status'], ['pending', 'accepted'], true)): ?>
            <form method="POST" action="<?= e(url('/consultation-requests/'.$appointment['id'].'/cancel')) ?>">
                <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="_method" value="PATCH">
                <button class="button button-outline button-small" type="submit"><?= e(t('appointment_management.cancel_confirm')) ?></button>
            </form>
            <?php elseif ($appointment['status'] === 'completed' && $appointment['review_id'] === null && $appointment['lawyer_slug'] !== null): ?>
            <a class="text-link" href="<?= e(url('/lawyers/'.rawurlencode($appointment['lawyer_slug']))) ?>#reviews"><?= e(t('ui.rate_lawyer')) ?> →</a>
            <?php elseif ($appointment['review_id'] !== null): ?><p><?= e(t('ui.review_already_left')) ?> · <?= e($appointment['review_rating']) ?> / 5</p><?php endif; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($appointments === []): ?><p><?= e(t('appointment_management.empty')) ?></p><?php endif; ?>
        <?php if ($pageCount > 1): ?><nav class="pagination-wrap" aria-label="<?= e(t('ui.pagination')) ?>">
            <?php for ($index = 1; $index <= $pageCount; $index++): ?><a href="<?= e(url('/appointments?page='.$index)) ?>"<?= $index === $page ? ' aria-current="page"' : '' ?>><?= e($index) ?></a><?php endfor; ?>
        </nav><?php endif; ?>
    </div>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

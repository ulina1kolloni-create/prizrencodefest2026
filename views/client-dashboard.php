<?php
declare(strict_types=1);
$title = t('dashboard').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero page-hero-soft"><div class="container">
    <p class="eyebrow"><?= e(t('dashboard')) ?></p>
    <h1><?= e(t('dashboard')) ?><em>.</em></h1>
    <p><?= e(t('auth.welcome_back')) ?></p>
</div></section>
<section class="section"><div class="container dashboard-grid">
    <div class="dashboard-card">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('saved_lawyers')) ?></p><h2><?= e(t('saved_lawyers')) ?></h2></div><a class="button button-outline button-small" href="<?= e(url('/saved-lawyers')) ?>"><?= e(t('saved_lawyers')) ?></a></div>
        <?php foreach ($savedLawyers as $lawyer): ?>
        <article class="consultation-item">
            <div><strong><?= e($lawyer['name']) ?></strong><span><?= e(specialtyLabel($lawyer['specialization'])) ?> · <?= e($lawyer['city']) ?></span></div>
            <p><?= e($lawyer['summary']) ?></p>
            <div class="inline-actions"><a class="text-link" href="<?= e(url('/lawyers/'.rawurlencode($lawyer['slug']))) ?>"><?= e(t('directory.view_profile')) ?></a></div>
        </article>
        <?php endforeach; ?>
        <?php if ($savedLawyers === []): ?><p><?= e(t('directory.empty_message')) ?></p><?php endif; ?>
    </div>
    <div class="dashboard-card">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('questionnaire.title')) ?></p><h2><?= e(t('questionnaire.recommendations')) ?></h2></div><a class="button button-outline button-small" href="<?= e(url('/questionnaire')) ?>"><?= e(t('questionnaire.title')) ?></a></div>
        <?php foreach ($recommendedLawyers as $lawyer): ?><article class="consultation-item">
            <div><strong><?= e($lawyer['name']) ?></strong><span><?= e(specialtyLabel($lawyer['specialization'])) ?> · <?= e($lawyer['city']) ?></span></div>
            <p><?= e($lawyer['summary']) ?></p>
            <div class="inline-actions"><a class="text-link" href="<?= e(url('/lawyers/'.rawurlencode($lawyer['slug']))) ?>"><?= e(t('directory.view_profile')) ?></a></div>
        </article><?php endforeach; ?>
        <?php if ($recommendedLawyers === []): ?><p><?= e(t('ui.no_recommended_lawyers')) ?></p><?php endif; ?>
    </div>
    <div class="dashboard-card">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('document_analyzer.title')) ?></p><h2><?= e(t('document_analyzer.title')) ?></h2></div><a class="button button-outline button-small" href="<?= e(url('/document-analyzer')) ?>"><?= e(t('document_analyzer.analyze')) ?></a></div>
        <p><?= e(t('document_analyzer.intro')) ?></p>
    </div>
    <div class="dashboard-card dashboard-span-2">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('home')) ?></p><h2><?= e(t('questionnaire.saved')) ?></h2></div><div class="inline-actions"><a class="button button-outline button-small" href="<?= e(url('/appointments')) ?>"><?= e(t('client_nav.appointments')) ?></a><a class="button button-gold button-small" href="<?= e(url('/lawyers')) ?>"><?= e(t('find_lawyer')) ?></a></div></div>
        <?php foreach ($recentRequests as $request): ?>
        <article class="consultation-item">
            <div><strong><?= e($request['lawyer_name'] ?? t('find_lawyer')) ?></strong><span><?= e(t('consultation_status.'.$request['status'])) ?> · <?= e(dashboardDate($request['created_at'])) ?></span></div>
            <?php if ($request['appointment_at'] !== null): ?><p><strong><?= e(t('ui.preferred_appointment_time')) ?>:</strong> <?= e(dashboardDate($request['appointment_at'], true)) ?> · <?= e(t($request['status'] === 'accepted' ? 'ui.appointment_confirmed' : 'ui.awaiting_confirmation')) ?></p><?php endif; ?>
            <p><?= e($request['message']) ?></p>
            <div class="inline-actions">
                <a class="text-link" href="<?= e(url('/consultation-requests/'.$request['id'].'/messages')) ?>"><?= e(t('client_nav.messages')) ?> →</a>
                <?php if ($request['status'] === 'completed' && $request['review_id'] === null && $request['lawyer_slug'] !== null): ?><a class="text-link" href="<?= e(url('/lawyers/'.rawurlencode($request['lawyer_slug']))) ?>#reviews"><?= e(t('ui.rate_lawyer')) ?> →</a><?php endif; ?>
            </div>
            <?php if ($request['status'] === 'completed' && $request['review_id'] === null): ?>
            <form class="review-form review-form-compact" method="POST" action="<?= e(url('/consultation-requests/'.$request['id'].'/review')) ?>">
                <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                <label class="field-label" for="rating-<?= e($request['id']) ?>"><?= e(t('ui.your_rating')) ?></label>
                <select class="form-control" id="rating-<?= e($request['id']) ?>" name="rating" required><option value=""><?= e(t('ui.choose_rating')) ?></option><?php foreach (range(5, 1) as $rating): ?><option value="<?= e($rating) ?>"><?= e($rating) ?> / 5</option><?php endforeach; ?></select>
                <label class="field-label" for="comment-<?= e($request['id']) ?>"><?= e(t('ui.rating_comment')) ?></label>
                <textarea class="form-control" id="comment-<?= e($request['id']) ?>" name="comment" rows="2" maxlength="2000"></textarea>
                <button class="button button-outline button-small" type="submit"><?= e(t('ui.submit_review')) ?></button>
            </form>
            <?php elseif ($request['review_id'] !== null): ?><p><?= e(t('ui.review_already_left')) ?> · <?= e($request['review_rating']) ?> / 5</p><?php endif; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($recentRequests === []): ?><p><?= e(t('ui.no_consultations')) ?></p><?php endif; ?>
    </div>
    <div class="dashboard-card"><div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('client_nav.messages')) ?></p><h2><?= e(t('ui.your_conversations')) ?></h2></div><a class="button button-outline button-small" href="<?= e(url('/messages')) ?>"><?= e(t('ui.open_messages')) ?></a></div><p><?= e(t('ui.conversation_intro')) ?></p></div>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

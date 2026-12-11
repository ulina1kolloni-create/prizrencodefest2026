<?php
declare(strict_types=1);
$title = t('ui.lawyer_dashboard').' — '.t('brand');
$assistantCopy = [];
foreach (['consentRequired' => 'consent_required', 'missing' => 'missing', 'noMissing' => 'no_missing', 'suggestions' => 'suggestions', 'empty' => 'empty', 'original' => 'original', 'improved' => 'improved', 'reason' => 'reason', 'accept' => 'accept', 'reject' => 'reject', 'nothingApproved' => 'nothing_approved'] as $key => $translation) {
    $assistantCopy[$key] = t('profile_assistant.'.$translation);
}
$assistantCopy['fieldNames'] = [];
foreach (['biography', 'specialization_description', 'services', 'summary'] as $field) {
    $assistantCopy['fieldNames'][$field] = t('profile_assistant.'.$field);
}
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><p class="eyebrow"><?= e(t('ui.lawyer_workspace')) ?></p><h1><?= e(str_replace(':name', $user['name'], t('ui.welcome_name'))) ?><em>.</em></h1><p><?= e(t('ui.lawyer_workspace_intro')) ?></p></div></section>
<section class="section"><div class="container account-dashboard" data-profile-assistant
    data-analyze-url="<?= e(url('/lawyer/profile-assistant/analyze')) ?>"
    data-write-url="<?= e(url('/lawyer/profile-assistant/write')) ?>"
    data-save-url="<?= e(url('/lawyer/profile-assistant/save')) ?>">
    <div class="lawyer-workspace-stats">
        <a class="lawyer-workspace-stat" href="<?= e(url('/lawyer/appointments')) ?>"><span><?= e(t('lawyer_nav.appointments')) ?></span><strong><?= e(count($requests)) ?></strong></a>
        <a class="lawyer-workspace-stat" href="#saved-clients"><span><?= e(t('ui.saved_by_clients')) ?></span><strong><?= e($savedByClientsCount) ?></strong></a>
        <a class="lawyer-workspace-stat" href="<?= e(url('/lawyer/profile/edit')) ?>"><span><?= e(t('ui.public_profile')) ?></span><strong><?= e(t($profile !== false ? 'ui.profile_ready' : 'ui.profile_action_needed')) ?></strong></a>
    </div>
    <div class="dashboard-card">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('ui.public_profile')) ?></p><h2><?= e($profile !== false ? $profile['name'] : t('ui.profile_not_setup')) ?></h2></div><a class="button button-dark" href="<?= e(url('/lawyer/profile/edit')) ?>"><?= e(t($profile !== false ? 'ui.edit_profile' : 'ui.create_profile')) ?> <span aria-hidden="true">→</span></a></div>
        <?php if ($profile !== false): ?>
        <p><?= e(specialtyLabel($profile['specialization'])) ?> · <?= e($profile['city']) ?> · <?= e(str_replace(':years', (string) $profile['years_experience'], t('ui.profile_years'))) ?></p>
        <p class="profile-review-note"><?= e(t('ui.profile_status')) ?>: <?= e(t($profile['verified_at'] !== null ? 'ui.credentials_reviewed' : 'ui.not_verified')) ?>. <?= e(t('ui.verified_warning')) ?></p>
        <a class="text-link" href="<?= e(url('/lawyers/'.rawurlencode($profile['slug']))) ?>"><?= e(t('ui.view_public_profile')) ?> ↗</a>
        <?php else: ?><p><?= e(t('ui.create_discoverable_profile')) ?></p><?php endif; ?>
    </div>
    <script type="application/json" data-profile-copy><?= json_encode($assistantCopy, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <section class="dashboard-card profile-assistant profile-review-assistant" data-profile-assistant-panel="review">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('profile_assistant.title')) ?></p><h2><?= e(t('profile_assistant.score')) ?></h2></div></div><p><?= e(t('profile_assistant.intro')) ?></p>
        <?php if ($profile !== false): ?>
        <div class="profile-score-layout">
            <div class="profile-score-ring" style="--profile-score: <?= e($profileScore) ?>%" role="img" aria-label="<?= e(t('profile_assistant.score')) ?>: <?= e($profileScore) ?>%"><strong><?= e($profileScore) ?><small>%</small></strong></div>
            <div class="profile-score-breakdown"><?php foreach ($sections as $section): $percent = (int) round($section['score'] / $section['max'] * 100); ?>
                <div class="profile-score-row"><span><?= e($section['label']) ?></span><strong><?= e($section['score']) ?>/<?= e($section['max']) ?></strong><span class="profile-score-track" role="progressbar" aria-label="<?= e($section['label']) ?>" aria-valuenow="<?= e($percent) ?>" aria-valuemin="0" aria-valuemax="100"><span style="width: <?= e($percent) ?>%"></span></span></div>
            <?php endforeach; ?></div>
        </div>
        <p class="profile-assistant-note"><?= e(t('profile_assistant.score_note')) ?></p>
        <label class="profile-assistant-consent"><input type="checkbox" data-profile-consent> <span><?= e(t('profile_assistant.review_consent')) ?></span></label>
        <form class="profile-assistant-action" data-profile-analyze-form>
            <button class="button button-gold" type="submit" data-profile-analyze><?= e(t('profile_assistant.analyze')) ?></button>
            <span class="case-loading" hidden data-profile-analyzing role="status"><i class="document-spinner" aria-hidden="true"></i><?= e(t('profile_assistant.analyzing')) ?></span>
        </form>
        <div class="profile-assistant-results" data-profile-analysis hidden>
            <section><h3><?= e(t('profile_assistant.missing')) ?></h3><ul data-profile-missing></ul></section>
            <section><h3><?= e(t('profile_assistant.suggestions')) ?></h3><div class="profile-suggestion-list" data-profile-suggestions></div></section>
        </div>
        <div class="profile-assistant-save">
            <p><?= e(t('profile_assistant.review_save_note')) ?></p>
            <button class="button button-dark" type="button" data-profile-save><?= e(t('profile_assistant.review_save')) ?></button>
            <span class="case-loading" hidden data-profile-saving role="status"><i class="document-spinner" aria-hidden="true"></i><?= e(t('profile_assistant.saving')) ?></span>
        </div>
        <script type="application/json" data-profile-fields><?= json_encode([
            'biography' => $profile['biography'],
            'specialization_description' => $profile['specialization_description'],
            'services' => $profile['services'],
            'summary' => $profile['summary'],
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
        <p class="profile-assistant-error" hidden data-profile-error role="alert"></p>
        <?php else: ?><p><?= e(t('profile_assistant.create_first')) ?></p><a class="button button-dark" href="<?= e(url('/lawyer/profile/edit')) ?>"><?= e(t('ui.create_profile')) ?></a><?php endif; ?>
    </section>
    <div class="dashboard-card" id="consultation-requests"><div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('ui.inbox')) ?></p><h2><?= e(t('ui.consultation_requests')) ?></h2></div><a class="text-link" href="<?= e(url('/lawyer/appointments')) ?>"><?= e(t('ui.view_all')) ?> →</a></div>
        <?php foreach ($requests as $consultation): ?><article class="consultation-item"><div><strong><?= e($consultation['client_name']) ?></strong><span><?= e(dashboardDate($consultation['created_at'])) ?> · <?= e(t('consultation_status.'.$consultation['status'])) ?></span></div><p><?= e($consultation['message']) ?></p><a href="<?= e(url('/lawyer/cases/'.$consultation['id'])) ?>"><?= e(t('case_assistant.open_case')) ?> ↗</a></article><?php endforeach; ?>
        <?php if ($requests === []): ?><p><?= e(t('ui.no_requests')) ?></p><?php endif; ?>
    </div>
    <div class="dashboard-card" id="saved-clients"><div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('ui.client_interest')) ?></p><h2><?= e(t('ui.saved_by_clients')) ?></h2></div><span class="request-count"><?= e($savedByClientsCount) ?></span></div><p><?= e(t('ui.saved_by_clients_description')) ?></p></div>
    <?php if ($profile !== false): ?>
    <section class="dashboard-card profile-assistant profile-writing-assistant" data-profile-assistant-panel="writing">
        <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('profile_assistant.writing')) ?></p><h2><?= e(t('profile_assistant.writing_heading')) ?></h2></div></div>
        <p><?= e(t('profile_assistant.writing_intro')) ?></p>
        <label class="profile-assistant-consent"><input type="checkbox" data-profile-consent> <span><?= e(t('profile_assistant.writing_consent')) ?></span></label>
        <form class="profile-writing-form" data-profile-write-form>
            <div class="form-two-columns">
                <div><label class="field-label" for="profile-assistant-field"><?= e(t('profile_assistant.field')) ?></label>
                    <select class="form-control" id="profile-assistant-field" name="field" data-profile-field>
                        <?php foreach (['biography', 'specialization_description', 'services', 'summary'] as $field): ?>
                            <option value="<?= e($field) ?>"><?= e(t('profile_assistant.'.$field)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div><label class="field-label" for="profile-assistant-style"><?= e(t('profile_assistant.style')) ?></label>
                    <select class="form-control" id="profile-assistant-style" name="style">
                        <?php foreach (['formal', 'approachable', 'modern'] as $style): ?>
                            <option value="<?= e($style) ?>"><?= e(t('profile_assistant.'.$style)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <label class="field-label" for="profile-assistant-draft"><?= e(t('profile_assistant.draft')) ?></label>
            <textarea class="form-control" id="profile-assistant-draft" name="draft" rows="5" data-profile-draft><?= e($profile['biography']) ?></textarea>
            <div class="profile-assistant-action">
                <button class="button button-dark" type="submit" data-profile-write><?= e(t('profile_assistant.generate')) ?></button>
                <span class="case-loading" hidden data-profile-writing role="status"><i class="document-spinner" aria-hidden="true"></i><?= e(t('profile_assistant.generating')) ?></span>
            </div>
        </form>
        <div class="profile-assistant-results" data-profile-write-results hidden>
            <section><h3><?= e(t('profile_assistant.writing_result')) ?></h3><div class="profile-suggestion-list" data-profile-write-suggestions></div></section>
        </div>
        <div class="profile-assistant-save">
            <p><?= e(t('profile_assistant.writing_save_note')) ?></p>
            <button class="button button-dark" type="button" data-profile-save><?= e(t('profile_assistant.writing_save')) ?></button>
            <span class="case-loading" hidden data-profile-saving role="status"><i class="document-spinner" aria-hidden="true"></i><?= e(t('profile_assistant.saving')) ?></span>
        </div>
        <p class="profile-assistant-error" hidden data-profile-error role="alert"></p>
    </section>
    <?php endif; ?>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

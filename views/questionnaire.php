<?php

declare(strict_types=1);

require __DIR__.'/layout-start.php';
$selectedMatters = is_array($old['matters'] ?? null)
    ? $old['matters']
    : (is_array($answers['matters'] ?? null) ? $answers['matters'] : []);
$recommendations = is_array($answers['recommendations'] ?? null) ? $answers['recommendations'] : [];
?>
<section class="page-hero page-hero-soft">
    <div class="container">
        <p class="eyebrow"><?= e(t('questionnaire.title')) ?></p>
        <h1><?= e(t('questionnaire.title')) ?><em>.</em></h1>
        <p><?= e(t('questionnaire.intro')) ?></p>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="auth-form-wrap questionnaire-wrap">
            <?php if (is_string($status) && $status !== ''): ?><p class="form-success" role="status"><?= e($status) ?></p><?php endif; ?>
            <?php if (isset($errors['legal_need']) || isset($errors['urgency']) || isset($errors['location']) || isset($errors['matters'])): ?>
                <p class="field-error" role="alert"><?= e(t('ui.contact_form_error')) ?></p>
            <?php endif; ?>
            <form class="form-card" action="<?= e(url('/questionnaire')) ?>" method="POST">
                <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                <label class="field-label" for="legal_need"><?= e(t('questionnaire.legal_need')) ?></label>
                <input class="form-control" id="legal_need" name="legal_need" maxlength="100"
                    value="<?= e($old['legal_need'] ?? $answers['legal_need'] ?? '') ?>"
                    placeholder="<?= e(t('ui.example_legal_issue')) ?>">

                <label class="field-label" for="urgency"><?= e(t('questionnaire.urgency')) ?></label>
                <?php $urgency = $old['urgency'] ?? $answers['urgency'] ?? ''; ?>
                <select class="form-control" id="urgency" name="urgency">
                    <option value=""><?= e(t('home.search_label')) ?></option>
                    <option value="immediate"<?= $urgency === 'immediate' ? ' selected' : '' ?>><?= e(t('questionnaire.immediate')) ?></option>
                    <option value="soon"<?= $urgency === 'soon' ? ' selected' : '' ?>><?= e(t('questionnaire.soon')) ?></option>
                    <option value="not-urgent"<?= $urgency === 'not-urgent' ? ' selected' : '' ?>><?= e(t('questionnaire.not_urgent')) ?></option>
                </select>

                <label class="field-label" for="location"><?= e(t('questionnaire.location')) ?></label>
                <input class="form-control" id="location" name="location" maxlength="100"
                    value="<?= e($old['location'] ?? $answers['location'] ?? '') ?>"
                    placeholder="<?= e(t('ui.city_region_country')) ?>">

                <fieldset class="questionnaire-matters">
                    <legend class="field-label"><?= e(t('questionnaire.matters')) ?></legend>
                    <div class="checkbox-list">
                        <?php foreach ($categories as $category): ?>
                            <label class="check-option">
                                <input type="checkbox" name="matters[]" value="<?= e($category) ?>"
                                    <?= in_array($category, $selectedMatters, true) ? 'checked' : '' ?>>
                                <span><?= e(specialtyLabel($category)) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <button class="button button-gold button-wide" type="submit"><?= e(t('questionnaire.submit')) ?></button>
                <p class="form-footnote"><?= e(t('questionnaire.note')) ?></p>
            </form>
        </div>

        <?php if ($recommendations !== []): ?>
            <div class="dashboard-card recommendation-box">
                <div class="dashboard-card-heading">
                    <div>
                        <p class="eyebrow"><?= e(t('questionnaire.recommendations')) ?></p>
                        <h2><?= e(t('questionnaire.recommendations')) ?></h2>
                    </div>
                </div>
                <ul class="dashboard-list">
                    <?php foreach ($recommendations as $category => $score): ?>
                        <?php if (! is_string($category) || ! is_numeric($score)) { continue; } ?>
                        <li><strong><?= e(specialtyLabel($category)) ?></strong> — <?= e(t('ui.recommendation_score', ['score' => $score])) ?></li>
                    <?php endforeach; ?>
                </ul>
                <div class="inline-actions">
                    <a class="button button-outline" href="<?= e(url('/lawyers?'.http_build_query(['specialization' => (string) array_key_first($recommendations)]))) ?>">
                        <?= e(t('ui.matching_lawyers')) ?>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__.'/layout-end.php'; ?>

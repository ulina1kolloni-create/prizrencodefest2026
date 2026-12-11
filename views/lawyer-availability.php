<?php
declare(strict_types=1);
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><a class="back-link" href="<?= e(url('/lawyer/dashboard')) ?>">← <?= e(t('ui.back_dashboard')) ?></a><p class="eyebrow"><?= e(t('ui.lawyer_workspace')) ?></p><h1><?= e(t('lawyer_nav.availability')) ?><em>.</em></h1><p><?= e(t('availability.intro')) ?></p></div></section>
<section class="section"><div class="container narrow-container"><form class="form-card wide-form" method="POST" action="<?= e(url('/lawyer/availability')) ?>">
    <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="_method" value="PUT">
    <p class="form-footnote"><?= e(t('availability.timezone_notice')) ?></p>
    <?php if (isset($errors['schedule'])): ?><p class="field-error" role="alert"><?= e($errors['schedule']) ?></p><?php endif; ?>
    <?php foreach (range(0, 6) as $weekday): $day = $old[$weekday] ?? $availability[$weekday]; ?>
    <div class="availability-day">
        <label><input type="checkbox" name="enabled[]" value="<?= e($weekday) ?>"<?= $day['enabled'] ? ' checked' : '' ?>> <?= e(t('availability.days.'.$weekday)) ?></label>
        <label class="field-label"><?= e(t('availability.from')) ?><input class="form-control" type="time" name="start[<?= e($weekday) ?>]" value="<?= e($day['start']) ?>"></label>
        <label class="field-label"><?= e(t('availability.until')) ?><input class="form-control" type="time" name="end[<?= e($weekday) ?>]" value="<?= e($day['end']) ?>"></label>
    </div>
    <?php endforeach; ?>
    <button class="button button-dark" type="submit"><?= e(t('availability.save')) ?> <span aria-hidden="true">→</span></button>
</form></div></section>
<?php require __DIR__.'/layout-end.php'; ?>

<?php
declare(strict_types=1);
require __DIR__.'/layout-start.php';
?>
<section class="page-hero page-hero-soft"><div class="container"><p class="eyebrow"><?= e(t('saved_lawyers')) ?></p><h1><?= e(t('saved_lawyers')) ?><em>.</em></h1><p><?= e(t('ui.compare_saved')) ?></p></div></section>
<section class="section"><div class="container"><div class="comparison-table-wrap">
    <?php if ($lawyers === []): ?><div class="empty-state"><h3><?= e(t('directory.empty')) ?></h3><p><?= e(t('directory.empty_message')) ?></p><a class="button button-gold" href="<?= e(url('/lawyers')) ?>"><?= e(t('find_lawyer')) ?></a></div>
    <?php else: ?><table class="comparison-table"><thead><tr><th><?= e(t('ui.profile')) ?></th><?php foreach ($lawyers as $lawyer): ?><th><a href="<?= e(url('/lawyers/'.rawurlencode($lawyer['slug']))) ?>"><?= e($lawyer['name']) ?></a></th><?php endforeach; ?></tr></thead><tbody>
        <tr><td><?= e(t('ui.specialization')) ?></td><?php foreach ($lawyers as $lawyer): ?><td><?= e(specialtyLabel($lawyer['specialization'])) ?></td><?php endforeach; ?></tr>
        <tr><td><?= e(t('ui.location')) ?></td><?php foreach ($lawyers as $lawyer): ?><td><?= e($lawyer['city']) ?></td><?php endforeach; ?></tr>
        <tr><td><?= e(t('ui.experience')) ?></td><?php foreach ($lawyers as $lawyer): ?><td><?= e(t('ui.years_experience', ['years' => $lawyer['years_experience']])) ?></td><?php endforeach; ?></tr>
        <tr><td><?= e(t('ui.consultation')) ?></td><?php foreach ($lawyers as $lawyer): ?><td><?= $lawyer['consultation_fee'] !== null ? '$'.e(number_format((float) $lawyer['consultation_fee'])) : e(t('ui.fee_not_listed')) ?></td><?php endforeach; ?></tr>
    </tbody></table><?php endif; ?>
</div></div></section>
<?php require __DIR__.'/layout-end.php'; ?>

<?php
declare(strict_types=1);
$title = t('specializations').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero page-hero-soft"><div class="container">
    <p class="eyebrow"><?= e(t('ui.practice_areas')) ?></p>
    <h1><?= e(t('ui.specializations_headline')) ?><em>.</em></h1>
    <p><?= e(t('ui.specializations_intro')) ?></p>
</div></section>
<section class="section"><div class="container">
    <div class="section-heading">
        <div><p class="eyebrow"><?= e(t('ui.find_focus')) ?></p><h2><?= e(t('ui.practice_areas')) ?></h2></div>
        <p class="section-intro"><?= e(t('ui.every_matter_different')) ?></p>
    </div>
    <?php $categoryDestination = '/register'; $categoryLinkText = t('sign_up'); require __DIR__.'/categories.php'; ?>
</div></section>
<section class="section featured-section"><div class="container">
    <div class="section-heading section-heading-tight">
        <div><p class="eyebrow"><?= e(t('ui.popular_matches')) ?></p><h2><?= e(t('ui.featured_lawyers')) ?></h2></div>
        <?php if ($user !== null): ?><a class="text-link" href="<?= e(url('/lawyers')) ?>"><?= e(t('ui.browse_full_directory')) ?> <span aria-hidden="true">→</span></a><?php else: ?><a class="text-link" href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?> <span aria-hidden="true">→</span></a><?php endif; ?>
    </div>
    <?php if ($user !== null): ?>
    <div class="lawyer-grid">
        <?php if ($featuredLawyers !== []): ?><?php foreach ($featuredLawyers as $lawyer): ?><?php require __DIR__.'/lawyer-card.php'; ?><?php endforeach; ?>
        <?php else: ?><div class="empty-state"><h3><?= e(t('ui.search_starts_here')) ?></h3><p><?= e(t('ui.profiles_added')) ?></p><a class="button" href="<?= e(url('/lawyers')) ?>"><?= e(t('ui.browse_directory')) ?></a></div><?php endif; ?>
    </div>
    <?php else: ?><p class="demo-notice"><?= e(t('ui.guest_directory_notice')) ?></p><?php endif; ?>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

<?php
declare(strict_types=1);
$title = t('lawyer_nav.reviews').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><a class="back-link" href="<?= e(url('/lawyer/dashboard')) ?>">← <?= e(t('ui.back_dashboard')) ?></a><p class="eyebrow"><?= e(t('ui.lawyer_workspace')) ?></p><h1><?= e(t('lawyer_nav.reviews')) ?><em>.</em></h1><p><?= e(t('ui.reviews_intro')) ?></p></div></section>
<section class="section"><div class="container account-dashboard">
    <?php if ($reviewCount > 0): ?>
    <div class="dashboard-card review-summary"><p class="eyebrow"><?= e(t('ui.average_rating')) ?></p><strong><?= e(number_format((float) $averageRating, 1)) ?> / 5</strong><span>★ <?= e(t('ui.reviews_count', ['count' => $reviewCount])) ?></span></div>
    <?php foreach ($reviews as $review): $rating = (int) $review['rating']; ?>
    <article class="dashboard-card"><div class="dashboard-card-heading"><div><h2><?= e($review['reviewer_name'] ?? t('case_assistant.removed_account')) ?></h2><span class="review-stars" aria-label="<?= e($rating) ?> / 5"><?= e(str_repeat('★', $rating).str_repeat('☆', 5 - $rating)) ?></span></div><span><?= e(dashboardDate($review['created_at'])) ?></span></div><?php if ($review['comment'] !== null && $review['comment'] !== ''): ?><p><?= e($review['comment']) ?></p><?php endif; ?></article>
    <?php endforeach; ?>
    <?php if ($reviewCount > 12): ?><nav role="navigation" aria-label="Pagination"><div class="flex gap-2 items-center justify-between"><?php if ($page > 1): ?><a rel="prev" class="button button-outline button-small" href="<?= e(url('/lawyer/reviews?page='.($page - 1))) ?>">← <?= e($locale === 'sq' ? 'E mëparshme' : 'Previous') ?></a><?php endif; ?><span><?= e($page) ?> / <?= e((int) ceil($reviewCount / 12)) ?></span><?php if ($page * 12 < $reviewCount): ?><a rel="next" class="button button-outline button-small" href="<?= e(url('/lawyer/reviews?page='.($page + 1))) ?>"><?= e($locale === 'sq' ? 'Tjetra' : 'Next') ?> →</a><?php endif; ?></div></nav><?php endif; ?>
    <?php else: ?>
    <div class="dashboard-card empty-state"><h2><?= e(t('ui.no_reviews')) ?></h2><p><?= e(t('ui.review_eligibility')) ?></p></div>
    <?php endif; ?>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

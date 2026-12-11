<?php
declare(strict_types=1);
$title = t('brand').' — '.t('find_lawyer');
require __DIR__.'/layout-start.php';
?>
<section class="hero" id="home">
    <div class="hero-image" aria-hidden="true"></div>
    <div class="hero-justice-symbol" aria-hidden="true"></div>
    <div class="container hero-content">
        <div class="hero-copy">
            <p class="eyebrow eyebrow-light"><span></span> <?= e(t('page_home.eyebrow')) ?></p>
            <h1><?= e(t('page_home.headline')) ?></h1>
            <p class="hero-description"><?= e(t('page_home.description')) ?></p>
            <a class="button button-hero-outline" href="<?= e(url('/about')) ?>#how-it-works"><?= e(t('page_home.cta')) ?> <span aria-hidden="true">→</span></a>
        </div>
        <?php if ($user !== null): ?>
        <form class="search-panel" action="<?= e(url('/lawyers')) ?>" method="GET">
            <div class="search-panel-heading"><div><span class="search-icon" aria-hidden="true">⌕</span><strong><?= e(t('page_home.search_title')) ?></strong></div><span><?= e(t('page_home.search_free')) ?></span></div>
            <label class="field-label" for="hero-q"><?= e(t('page_home.search_label')) ?></label>
            <input class="form-control" type="search" id="hero-q" name="q" placeholder="<?= e(t('page_home.search_placeholder')) ?>">
            <div class="search-fields">
                <div><label class="field-label" for="hero-specialization"><?= e(t('page_home.specialization')) ?></label>
                    <select class="form-control" name="specialization" id="hero-specialization">
                        <option value=""><?= e(t('page_home.all_specializations')) ?></option>
                        <?php foreach ($categories as $category): ?><option value="<?= e($category['name']) ?>"><?= e(specialtyLabel($category['name'])) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div><label class="field-label" for="hero-location"><?= e(t('page_home.location')) ?></label><input class="form-control" type="search" name="location" id="hero-location" placeholder="<?= e(t('page_home.location_placeholder')) ?>"></div>
            </div>
            <button class="button button-gold button-wide" type="submit"><?= e(t('page_home.search_button')) ?> <span aria-hidden="true">→</span></button>
            <p class="search-note"><?= e(t('page_home.search_note')) ?></p>
        </form>
        <?php else: ?>
        <div class="search-panel">
            <div class="search-panel-heading"><div><span class="search-icon" aria-hidden="true">⌕</span><strong><?= e(t('ui.guest_directory_cta')) ?></strong></div></div>
            <p><?= e(t('ui.guest_directory_notice')) ?></p>
            <a class="button button-gold button-wide" href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?> <span aria-hidden="true">→</span></a>
            <p class="search-note"><a href="<?= e(url('/login')) ?>"><?= e(t('log_in')) ?></a></p>
        </div>
        <?php endif; ?>
    </div>
    <div class="hero-footnote"><span class="hero-line"></span> <?= e(t('page_home.legal_support_made_easier')) ?></div>
</section>
<section class="trust-strip"><div class="container trust-strip-inner">
    <div><span class="trust-icon">01</span><p><strong><?= e(t('ui.search_with_purpose')) ?></strong><span><?= e(t('ui.find_specialists_need')) ?></span></p></div>
    <div><span class="trust-icon">02</span><p><strong><?= e(t('ui.compare_with_clarity')) ?></strong><span><?= e(t('ui.review_experience')) ?></span></p></div>
    <div><span class="trust-icon">03</span><p><strong><?= e(t('ui.connect_on_terms')) ?></strong><span><?= e(t('ui.reach_out_ready')) ?></span></p></div>
</div></section>
<section class="section section-categories" id="specializations"><div class="container">
    <div class="section-heading"><div><p class="eyebrow"><?= e(t('ui.find_focus')) ?></p><h2><?= e(t('ui.legal_help_moments')) ?></h2></div><p class="section-intro"><?= e(t('ui.every_matter_different')) ?></p></div>
    <?php $categoryDestination = '/specializations'; $categoryLinkText = t('ui.explore_lawyers'); require __DIR__.'/categories.php'; ?>
    <?php if ($user !== null): ?><div class="center-action"><a class="text-link" href="<?= e(url('/lawyers')) ?>"><?= e(t('ui.explore_all_lawyers')) ?> <span aria-hidden="true">→</span></a></div><?php endif; ?>
</div></section>
<?php if ($user !== null): ?>
<section class="section featured-section" id="lawyers"><div class="container">
    <div class="section-heading section-heading-tight"><div><p class="eyebrow"><?= e(t('ui.place_begin')) ?></p><h2><?= e(t('ui.meet_directory')) ?></h2></div><a class="text-link" href="<?= e(url('/lawyers')) ?>"><?= e(t('ui.view_directory')) ?> <span aria-hidden="true">→</span></a></div>
    <p class="demo-notice"><span aria-hidden="true">i</span> <?= e(t('ui.directory_demo')) ?></p>
    <div class="lawyer-grid">
        <?php if ($featuredLawyers !== []): ?><?php foreach ($featuredLawyers as $lawyer): ?><?php require __DIR__.'/lawyer-card.php'; ?><?php endforeach; ?>
        <?php else: ?><div class="empty-state"><h3><?= e(t('ui.search_starts_here')) ?></h3><p><?= e(t('ui.profiles_added')) ?></p><a class="button" href="<?= e(url('/lawyers')) ?>"><?= e(t('ui.browse_directory')) ?></a></div><?php endif; ?>
    </div>
</div></section>
<?php else: ?>
<section class="section featured-section"><div class="container"><div class="empty-state"><h2><?= e(t('ui.guest_directory_cta')) ?></h2><p><?= e(t('ui.guest_directory_notice')) ?></p><a class="button button-gold" href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?></a></div></div></section>
<?php endif; ?>
<section class="section steps-section" id="how-it-works"><div class="container steps-layout">
    <div class="steps-intro"><p class="eyebrow eyebrow-light"><?= e(t('ui.simple_design')) ?></p><h2><?= e(t('ui.next_step_confidence')) ?></h2><p><?= e(t('ui.finding_help_stress')) ?></p><a class="button button-gold" href="<?= e(url('/about')) ?>#how-it-works"><?= e(t('how_it_works')) ?> <span aria-hidden="true">→</span></a></div>
    <div class="steps-list">
        <article class="step-item"><span>01</span><div><h3><?= e(t('ui.describe_case')) ?></h3><p><?= e(t('ui.search_by_issue')) ?></p></div></article>
        <article class="step-item"><span>02</span><div><h3><?= e(t('ui.compare_lawyers')) ?></h3><p><?= e(t('ui.review_public_profiles')) ?></p></div></article>
        <article class="step-item"><span>03</span><div><h3><?= e(t('ui.connect_lawyer')) ?></h3><p><?= e(t('ui.create_client_account')) ?></p></div></article>
    </div>
</div></section>
<section class="section about-section" id="about"><div class="container about-layout">
    <div class="about-image-wrap"><img src="https://images.unsplash.com/photo-1505664194779-8beaceb93744?auto=format&fit=crop&amp;w=1000&amp;q=85" alt="<?= e(t('ui.trust_caption')) ?>" loading="lazy"><span class="image-caption"><?= e(t('ui.legal_discovery')) ?></span></div>
    <div class="about-copy"><p class="eyebrow"><?= e(t('ui.why_counsel')) ?></p><h2><?= e(t('ui.legal_discovery')) ?></h2><p class="about-lead"><?= e(t('ui.right_professional')) ?></p>
        <ul class="benefit-list">
            <li><span>✓</span><div><strong><?= e(t('ui.easier_discovery')) ?></strong><p><?= e(t('ui.explore_specialties')) ?></p></div></li>
            <li><span>✓</span><div><strong><?= e(t('ui.search_fits_needs')) ?></strong><p><?= e(t('ui.refine_search')) ?></p></div></li>
            <li><span>✓</span><div><strong><?= e(t('ui.transparent_profiles')) ?></strong><p><?= e(t('ui.review_before_contact')) ?></p></div></li>
            <li><span>✓</span><div><strong><?= e(t('ui.private_by_default')) ?></strong><p><?= e(t('ui.private_information')) ?></p></div></li>
        </ul>
    </div>
</div></section>
<section class="faq-section section" id="faq"><div class="container faq-layout">
    <div><p class="eyebrow"><?= e(t('ui.good_to_know')) ?></p><h2><?= e(t('ui.things_you_might_ask')) ?></h2></div>
    <div class="faq-list">
        <details><summary><?= e(t('ui.browse_without_account')) ?><span>+</span></summary><p><?= e(t('ui.browse_without_account_answer')) ?></p></details>
        <details><summary><?= e(t('ui.does_counsel_advise')) ?><span>+</span></summary><p><?= e(t('ui.does_counsel_advise_answer')) ?></p></details>
        <details><summary><?= e(t('ui.profiles_real')) ?><span>+</span></summary><p><?= e(t('ui.profiles_real_answer')) ?></p></details>
    </div>
</div></section>
<section class="cta-section"><div class="container cta-inner"><div><p class="eyebrow eyebrow-light"><?= e(t('ui.next_step_starts')) ?></p><h2><?= e(t('ui.find_someone_understands')) ?></h2></div><?php if ($user !== null): ?><a class="button button-gold" href="<?= e(url('/lawyers')) ?>"><?= e(t('ui.explore_directory')) ?> <span aria-hidden="true">→</span></a><?php else: ?><a class="button button-gold" href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?> <span aria-hidden="true">→</span></a><?php endif; ?></div></section>
<section class="policy-section"><div class="container policy-grid">
    <article id="privacy"><p class="eyebrow"><?= e(t('ui.your_information')) ?></p><h2><?= e(t('ui.privacy')) ?></h2><p><?= e(t('ui.privacy_copy')) ?></p></article>
    <article id="terms"><p class="eyebrow"><?= e(t('ui.using_counsel')) ?></p><h2><?= e(t('ui.terms_disclaimer')) ?></h2><p><?= e(t('ui.terms_copy')) ?></p></article>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

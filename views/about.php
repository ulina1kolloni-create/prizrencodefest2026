<?php
declare(strict_types=1);
$title = t('about').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero page-hero-soft"><div class="container">
    <p class="eyebrow"><?= e(t('ui.about_eyebrow')) ?></p><h1><?= e(t('ui.about_headline')) ?><em>.</em></h1><p><?= e(t('ui.about_intro')) ?></p>
</div></section>
<section class="section"><div class="container about-layout">
    <div class="about-image-wrap"><img src="https://images.unsplash.com/photo-1522202176988-66273c2fd55f?auto=format&amp;fit=crop&amp;w=1200&amp;q=85" alt="<?= e(t('ui.team_alt')) ?>" loading="lazy"><span class="image-caption"><?= e(t('ui.trust_caption')) ?></span></div>
    <div class="about-copy">
        <p class="eyebrow"><?= e(t('ui.our_purpose')) ?></p><h2><?= e(t('ui.without_guesswork')) ?></h2><p class="about-lead"><?= e(t('ui.purpose_copy')) ?></p>
        <ul class="benefit-list">
            <li><span>✓</span><div><strong><?= e(t('ui.transparent_discovery')) ?></strong><p><?= e(t('ui.transparent_discovery_copy')) ?></p></div></li>
            <li><span>✓</span><div><strong><?= e(t('ui.professional_standards')) ?></strong><p><?= e(t('ui.professional_standards_copy')) ?></p></div></li>
            <li><span>✓</span><div><strong><?= e(t('ui.accessible_guidance')) ?></strong><p><?= e(t('ui.accessible_guidance_copy')) ?></p></div></li>
        </ul>
    </div>
</div></section>
<section class="section faq-section"><div class="container">
    <div class="section-heading"><div><p class="eyebrow"><?= e(t('ui.what_we_value')) ?></p><h2><?= e(t('ui.built_on_trust')) ?></h2></div><p class="section-intro"><?= e(t('ui.values_intro')) ?></p></div>
    <div class="info-grid info-grid-compact">
        <article class="info-card"><span class="info-pill"><?= e(t('ui.values')) ?></span><h3><?= e(t('ui.trust_transparency')) ?></h3><p><?= e(t('ui.trust_transparency_copy')) ?></p></article>
        <article class="info-card"><span class="info-pill"><?= e(t('ui.approach')) ?></span><h3><?= e(t('ui.professional_approachable')) ?></h3><p><?= e(t('ui.professional_approachable_copy')) ?></p></article>
        <article class="info-card"><span class="info-pill"><?= e(t('ui.mission')) ?></span><h3><?= e(t('ui.better_access')) ?></h3><p><?= e(t('ui.better_access_copy')) ?></p></article>
    </div>
</div></section>
<section class="section steps-section" id="how-it-works"><div class="container steps-layout">
    <div class="steps-intro"><p class="eyebrow eyebrow-light"><?= e(t('ui.simple_design')) ?></p><h2><?= e(t('ui.next_step_confidence')) ?></h2><p><?= e(t('ui.finding_help_stress')) ?></p><a class="button button-gold" href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?> <span aria-hidden="true">→</span></a></div>
    <div class="steps-list">
        <?php foreach (['identify', 'explore', 'search', 'compare', 'account', 'contact', 'manage'] as $index => $step): ?>
            <article class="step-item"><span><?= e(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span><div><h3><?= e(t('how_steps.'.$step)) ?></h3><p><?= e(t('how_steps.'.$step.'_copy')) ?></p></div></article>
        <?php endforeach; ?>
    </div>
</div></section>
<section class="section faq-section"><div class="container">
    <div class="section-heading"><div><p class="eyebrow"><?= e(t('ui.good_to_know')) ?></p><h2><?= e(t('ui.things_you_might_ask')) ?></h2></div></div>
    <div class="info-grid info-grid-compact">
        <article class="info-card"><h3><?= e(t('ui.browse_without_account')) ?></h3><p><?= e(t('ui.browse_without_account_answer')) ?></p></article>
        <article class="info-card"><h3><?= e(t('ui.does_counsel_advise')) ?></h3><p><?= e(t('ui.does_counsel_advise_answer')) ?></p></article>
        <article class="info-card"><h3><?= e(t('ui.profiles_real')) ?></h3><p><?= e(t('ui.profiles_real_answer')) ?></p></article>
    </div>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

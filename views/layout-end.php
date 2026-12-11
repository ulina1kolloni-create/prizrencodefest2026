</main>
<?php if (($user !== null && $user['role'] === 'client') || ($user === null && $path === '/')): require __DIR__.'/chat.php'; endif; ?>
<footer class="site-footer" id="contact"><div class="container footer-top">
    <div class="footer-brand"><a class="brand brand-light" href="<?= e(url('/')) ?>"><span class="brand-mark" aria-hidden="true">C</span><span><?= e(t('brand')) ?><span class="brand-period">.</span></span></a><p><?= e(t('page_home.legal_support_made_easier')) ?></p></div>
    <div class="footer-column"><h2><?= e(t('navigation.explore')) ?></h2><a href="<?= e(url('/specializations')) ?>"><?= e(t('specializations')) ?></a>
        <?php if ($user !== null && $user['role'] === 'lawyer'): ?>
        <a href="<?= e(url('/lawyer/appointments')) ?>"><?= e(t('lawyer_nav.appointments')) ?></a><a href="<?= e(url('/lawyer/clients')) ?>"><?= e(t('lawyer_nav.clients')) ?></a><a href="<?= e(url('/lawyer/messages')) ?>"><?= e(t('lawyer_nav.messages')) ?></a><a href="<?= e(url('/lawyer/reviews')) ?>"><?= e(t('lawyer_nav.reviews')) ?></a><a href="<?= e(url('/lawyer/settings')) ?>"><?= e(t('lawyer_nav.settings')) ?></a>
        <?php elseif ($user !== null): ?>
        <a href="<?= e(url('/lawyers')) ?>"><?= e(t('find_lawyer')) ?></a><a href="<?= e(url('/dashboard')) ?>"><?= e(t('dashboard')) ?></a><a href="<?= e(url('/saved-lawyers')) ?>"><?= e(t('saved_lawyers')) ?></a><a href="<?= e(url('/messages')) ?>"><?= e(t('client_nav.messages')) ?></a><a href="<?= e(url('/document-analyzer')) ?>"><?= e(t('document_analyzer.title')) ?></a><a href="<?= e(url('/questionnaire')) ?>"><?= e(t('questionnaire.title')) ?></a>
        <?php endif; ?>
    </div>
    <div class="footer-column"><h2><?= e(t('navigation.company')) ?></h2><a href="<?= e(url('/about')) ?>"><?= e(t('about')) ?></a><a href="<?= e(url('/contact')) ?>"><?= e(t('contact.page_title')) ?></a></div>
    <div class="footer-column"><h2><?= e(t('ui.your_account')) ?></h2>
        <?php if ($user !== null && $user['role'] === 'lawyer'): ?>
        <a href="<?= e(url('/lawyer/dashboard')) ?>"><?= e(t('lawyer_nav.dashboard')) ?></a><a href="<?= e(url('/lawyer/profile/edit')) ?>"><?= e(t('lawyer_nav.profile')) ?></a><a href="<?= e(url('/lawyer/profile/edit')) ?>"><?= e(t('profile')) ?></a>
        <?php elseif ($user !== null): ?>
        <a href="<?= e(url('/')) ?>"><?= e(t('home')) ?></a><a href="<?= e(url('/dashboard')) ?>"><?= e(t('dashboard')) ?></a><a href="<?= e(url('/saved-lawyers')) ?>"><?= e(t('saved_lawyers')) ?></a><a href="<?= e(url('/messages')) ?>"><?= e(t('client_nav.messages')) ?></a>
        <?php else: ?>
        <a href="<?= e(url('/')) ?>"><?= e(t('home')) ?></a><a href="<?= e(url('/login')) ?>"><?= e(t('log_in')) ?></a><a href="<?= e(url('/register')) ?>"><?= e(t('sign_up')) ?></a>
        <?php endif; ?>
    </div>
</div><div class="container footer-bottom"><span>© <?= e(date('Y')) ?> <?= e(t('brand')) ?>. <?= e(t('legal_support')) ?>.</span><p id="disclaimer"><?= e(t('footer.disclaimer')) ?></p></div></footer>
</body>
</html>

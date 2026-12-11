<?php
declare(strict_types=1);
$title = t('contact.page_title').' — '.t('brand');
$errors = $_SESSION['contact_errors'] ?? [];
$old = $_SESSION['contact_old'] ?? [];
$status = $_SESSION['contact_status'] ?? null;
unset($_SESSION['contact_errors'], $_SESSION['contact_old'], $_SESSION['contact_status']);
require __DIR__.'/layout-start.php';
?>
<section class="page-hero page-hero-soft"><div class="container">
    <p class="eyebrow"><?= e(t('ui.contact_eyebrow')) ?></p>
    <h1><?= e(t('ui.counsel_team')) ?><em>.</em></h1>
    <p><?= e(t('ui.contact_intro')) ?></p>
</div></section>
<section class="section"><div class="container contact-grid">
    <aside class="contact-card contact-details">
        <p class="eyebrow"><?= e(t('contact.get_in_touch')) ?></p>
        <h2><?= e(t('ui.here_to_help')) ?></h2>
        <ul>
            <li><strong><?= e(t('contact.support')) ?></strong><span><?= e(t('ui.contact_support')) ?></span></li>
            <li><strong><?= e(t('contact.response_time')) ?></strong><span><?= e(t('ui.contact_storage_notice')) ?></span></li>
        </ul>
    </aside>
    <div class="contact-card">
        <?php if (is_string($status)): ?><div class="flash-message" role="status"><?= e($status) ?></div><?php endif; ?>
        <?php if ($errors !== []): ?><div class="flash-message flash-message-error" role="alert"><strong><?= e(t('ui.contact_form_error')) ?></strong></div><?php endif; ?>
        <form class="contact-form" action="<?= e(url('/contact')) ?>" method="POST">
            <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
            <div class="form-two-columns">
                <div>
                    <label class="field-label" for="contact-name"><?= e(t('contact.your_name')) ?></label>
                    <input class="form-control" id="contact-name" name="name" type="text" value="<?= e($old['name'] ?? '') ?>" placeholder="<?= e(t('contact.your_name')) ?>" required>
                    <?php if (isset($errors['name'])): ?><p class="field-error"><?= e($errors['name']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="field-label" for="contact-email"><?= e(t('contact.email_address')) ?></label>
                    <input class="form-control" id="contact-email" name="email" type="email" value="<?= e($old['email'] ?? '') ?>" placeholder="jane@example.com" required>
                    <?php if (isset($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>
                </div>
            </div>
            <label class="field-label" for="contact-subject"><?= e(t('contact.subject')) ?></label>
            <input class="form-control" id="contact-subject" name="subject" type="text" value="<?= e($old['subject'] ?? '') ?>" placeholder="<?= e(t('ui.contact_subject_placeholder')) ?>" required>
            <?php if (isset($errors['subject'])): ?><p class="field-error"><?= e($errors['subject']) ?></p><?php endif; ?>
            <label class="field-label" for="contact-message"><?= e(t('contact.message')) ?></label>
            <textarea class="form-control textarea-control" id="contact-message" name="message" placeholder="<?= e(t('ui.contact_message_placeholder')) ?>" required><?= e($old['message'] ?? '') ?></textarea>
            <?php if (isset($errors['message'])): ?><p class="field-error"><?= e($errors['message']) ?></p><?php endif; ?>
            <button class="button button-gold" type="submit"><?= e(t('contact.send_message')) ?> <span aria-hidden="true">→</span></button>
        </form>
    </div>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

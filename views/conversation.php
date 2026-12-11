<?php
declare(strict_types=1);
$isLawyer = $user['role'] === 'lawyer';
$title = t('client_nav.messages').' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero"><div class="container"><a class="back-link" href="<?= e(url($isLawyer ? '/lawyer/messages' : '/messages')) ?>">← <?= e(t('ui.back_to_messages')) ?></a><p class="eyebrow"><?= e(t('ui.conversation')) ?></p><h1><?= e($isLawyer ? $conversation['client_name'] : $conversation['lawyer_name']) ?><em>.</em></h1><p><?= e(t('ui.conversation_intro')) ?></p></div></section>
<section class="section"><div class="container narrow-container conversation-layout">
    <div class="conversation-meta"><span><?= e(t('consultation_status.'.$conversation['status'])) ?></span>
        <?php if ($conversation['appointment_at'] !== null): ?><span><?= e(t('ui.preferred_appointment_time')) ?>: <?= e(dashboardDate($conversation['appointment_at'], true)) ?></span><?php endif; ?>
    </div>
    <div class="conversation-thread">
        <article class="message-bubble<?= (int) $user['id'] === (int) $conversation['user_id'] ? ' message-own' : '' ?>">
            <div><strong><?= e($conversation['client_name']) ?></strong><span><?= e(t('ui.original_request')) ?> · <?= e(dashboardDate($conversation['created_at'], true)) ?></span></div><p><?= e($conversation['message']) ?></p>
        </article>
        <?php foreach ($messages as $message): ?>
        <article class="message-bubble<?= (int) $message['sender_id'] === (int) $user['id'] ? ' message-own' : '' ?>">
            <div><strong><?= e($message['sender_name']) ?></strong><span><?= e(dashboardDate($message['created_at'], true)) ?></span></div><p><?= e($message['body']) ?></p>
        </article>
        <?php endforeach; ?>
    </div>
    <form class="form-card wide-form" method="POST" action="<?= e(url('/consultation-requests/'.$conversationId.'/messages')) ?>">
        <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
        <label class="field-label" for="body"><?= e(t('ui.write_message')) ?></label>
        <textarea class="form-control textarea-control" id="body" name="body" rows="4" maxlength="5000" required><?= e($messageOld) ?></textarea>
        <?php if (is_string($messageError)): ?><p class="field-error" role="alert"><?= e($messageError) ?></p><?php endif; ?>
        <p class="form-footnote"><?= e(t('ui.sensitive_details_warning')) ?></p><button class="button button-dark" type="submit"><?= e(t('ui.send_message')) ?> <span aria-hidden="true">→</span></button>
    </form>
</div></section>
<?php require __DIR__.'/layout-end.php'; ?>

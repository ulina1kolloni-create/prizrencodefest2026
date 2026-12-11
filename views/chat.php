<?php

declare(strict_types=1);

$textKeys = [
    'recommended' => 'recommended', 'confidence' => 'confidence', 'summary' => 'summary',
    'reason' => 'reason', 'other' => 'other', 'lawyers' => 'lawyers', 'viewProfile' => 'view_profile',
    'experience' => 'experience', 'noLawyers' => 'no_lawyers', 'urgent' => 'urgent',
    'error' => 'error', 'typing' => 'typing', 'welcome' => 'welcome',
];
$specialtyKeys = specialtyTranslationKeys();
$chatConfig = ['text' => [], 'specialties' => []];
foreach ($textKeys as $key => $translationKey) {
    $chatConfig['text'][$key] = t('chat.'.$translationKey);
}
foreach ($specialtyKeys as $name => $translationKey) {
    $chatConfig['specialties'][$name] = t('specialties.'.$translationKey);
}
?>
<div class="ai-chat-widget" data-ai-chat data-message-url="<?= e(url('/ai-assistant/message')) ?>" data-reset-url="<?= e(url('/ai-assistant/reset')) ?>">
    <script type="application/json" data-ai-chat-config><?= json_encode($chatConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <button class="ai-chat-launcher" type="button" aria-label="<?= e(t('chat.open')) ?>" aria-expanded="false" aria-controls="ai-chat-panel" data-ai-chat-launcher>
        <span class="ai-chat-launcher-icon" aria-hidden="true">⚖</span>
        <span class="ai-chat-launcher-label"><?= e(t('chat.launch')) ?></span>
    </button>
    <section class="ai-chat-panel" id="ai-chat-panel" aria-label="<?= e(t('chat.title')) ?>" aria-hidden="true" inert data-ai-chat-panel>
        <header class="ai-chat-header">
            <div class="ai-chat-brand"><span class="ai-chat-avatar" aria-hidden="true">C</span><div><strong><?= e(t('chat.title')) ?></strong><span><?= e(t('chat.online')) ?></span></div></div>
            <div class="ai-chat-header-actions">
                <button type="button" title="<?= e(t('chat.new_chat')) ?>" aria-label="<?= e(t('chat.new_chat')) ?>" data-ai-chat-reset>↻</button>
                <button type="button" title="<?= e(t('chat.close')) ?>" aria-label="<?= e(t('chat.close')) ?>" data-ai-chat-close>×</button>
            </div>
        </header>
        <div class="ai-chat-messages" data-ai-chat-messages aria-live="polite">
            <div class="ai-chat-message ai"><div class="ai-chat-bubble"><?= e(t('chat.welcome')) ?></div></div>
            <div class="ai-chat-suggestions" data-ai-chat-suggestions>
                <button type="button" data-ai-chat-example><?= e(t('chat.example_1')) ?></button>
                <button type="button" data-ai-chat-example><?= e(t('chat.example_2')) ?></button>
                <button type="button" data-ai-chat-example><?= e(t('chat.example_3')) ?></button>
            </div>
        </div>
        <form class="ai-chat-form" data-ai-chat-form>
            <label class="sr-only" for="ai-chat-input"><?= e(t('chat.placeholder')) ?></label>
            <textarea id="ai-chat-input" rows="1" maxlength="2000" placeholder="<?= e(t('chat.placeholder')) ?>" required data-ai-chat-input></textarea>
            <button type="submit" aria-label="<?= e(t('chat.send')) ?>" data-ai-chat-send><span aria-hidden="true">→</span></button>
        </form>
        <p class="ai-chat-disclaimer"><?= e(t('chat.disclaimer')) ?></p>
    </section>
</div>

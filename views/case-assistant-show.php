<?php

declare(strict_types=1);

$title = t('case_assistant.case_number', ['id' => $case['id']]).' — '.t('brand');
require __DIR__.'/layout-start.php';
?>
<section class="page-hero compact-page-hero">
    <div class="container">
        <a class="back-link" href="<?= e(url('/lawyer/cases')) ?>">← <?= e(t('case_assistant.back_to_cases')) ?></a>
        <p class="eyebrow"><?= e(t('case_assistant.case_number', ['id' => $case['id']])) ?></p>
        <h1><?= e($case['client_name'] ?? t('case_assistant.removed_account')) ?><em>.</em></h1>
        <p><?= e(t('case_assistant.case_intro')) ?></p>
    </div>
</section>
<section class="section case-assistant-section">
    <div class="container case-assistant-layout" data-case-assistant
        data-summary-url="<?= e(url('/lawyer/cases/'.$case['id'].'/summary')) ?>"
        data-summary-save-url="<?= e(url('/lawyer/cases/'.$case['id'].'/summary/save')) ?>"
        data-tasks-url="<?= e(url('/lawyer/cases/'.$case['id'].'/tasks')) ?>"
        data-chat-url="<?= e(url('/lawyer/cases/'.$case['id'].'/chat')) ?>"
        data-ai-error="<?= e(t('case_assistant.ai_error')) ?>"
        data-summary-saved="<?= e(t('case_assistant.summary_saved')) ?>"
        data-tasks-saved="<?= e(t('case_assistant.tasks_approved')) ?>"
        data-select-task="<?= e(t('case_assistant.select_task')) ?>"
        data-lawyer-label="<?= e(t('case_assistant.you')) ?>"
        data-assistant-label="<?= e(t('case_assistant.ai_assistant')) ?>">
        <script type="application/json" data-case-assistant-copy><?= json_encode($assistantCopy, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?></script>
        <div class="case-assistant-main">
            <article class="dashboard-card case-record-card">
                <div class="dashboard-card-heading">
                    <div><p class="eyebrow"><?= e(t('case_assistant.record_facts')) ?></p><h2><?= e(t('case_assistant.case_number', ['id' => $case['id']])) ?></h2></div>
                    <span class="case-status case-status-<?= e($case['status']) ?>"><?= e(t('consultation_status.'.$case['status'])) ?></span>
                </div>
                <div class="case-fact-grid">
                    <div><strong><?= e(t('case_assistant.client')) ?></strong><span><?= e($case['client_name'] ?? t('case_assistant.removed_account')) ?></span></div>
                    <div><strong><?= e(t('case_assistant.client_email')) ?></strong><span><?= e($case['client_email'] ?? '—') ?></span></div>
                    <div><strong><?= e(t('case_assistant.requested_at')) ?></strong><span><?= e(dashboardDate($case['created_at'], true)) ?></span></div>
                    <div><strong><?= e(t('case_assistant.appointment')) ?></strong><span><?= e($case['appointment_at'] === null ? t('case_assistant.not_scheduled') : dashboardDate($case['appointment_at'], true)) ?></span></div>
                </div>
                <div class="case-original-request"><h3><?= e(t('case_assistant.original_request')) ?></h3><p><?= e($case['message']) ?></p></div>
                <p class="case-source-note"><?= e(t('case_assistant.source_note')) ?></p>
            </article>
            <article class="dashboard-card case-timeline-card">
                <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('case_assistant.recorded_activity')) ?></p><h2><?= e(t('case_assistant.timeline')) ?></h2></div><span class="request-count"><?= e(count($timeline)) ?></span></div>
                <ol class="case-timeline">
                    <?php foreach ($timeline as $entry): ?>
                        <li><time datetime="<?= e((new DateTimeImmutable($entry['at']))->format(DATE_ATOM)) ?>"><?= e(dashboardDate($entry['at'], true)) ?></time><div><strong><?= e($entry['title']) ?></strong><?php if ($entry['actor']): ?><span><?= e($entry['actor']) ?></span><?php endif; ?><?php if ($entry['body']): ?><p><?= e($entry['body']) ?></p><?php endif; ?></div></li>
                    <?php endforeach; ?>
                </ol>
                <p class="case-source-note"><?= e(t('case_assistant.timeline_note')) ?></p>
            </article>
            <article class="dashboard-card case-ai-card">
                <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('case_assistant.ai_generated')) ?></p><h2><?= e(t('case_assistant.case_summary')) ?></h2></div><?php if ($savedSummary !== false): ?><span class="case-approved-badge"><?= e(t('case_assistant.saved_summary')) ?></span><?php endif; ?></div>
                <div class="case-ai-output" data-case-summary-output aria-live="polite">
                    <?php if ($savedSummary !== false): $summaryContent = $savedSummary['summary']; require __DIR__.'/case-assistant-summary.php'; else: ?><p class="case-empty-output"><?= e(t('case_assistant.summary_empty')) ?></p><?php endif; ?>
                </div>
                <?php if ($savedSummary !== false): ?><p class="case-approved-at"><?= e(t('case_assistant.approved_at')) ?>: <?= e(dashboardDate($savedSummary['approved_at'], true)) ?></p><?php endif; ?>
                <form class="case-consent-form" data-case-summary-form>
                    <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                    <label class="document-consent"><input type="checkbox" name="consent" value="1" required><span><?= e(t('case_assistant.processing_consent')) ?></span></label>
                    <button class="button button-gold" type="submit" data-summary-submit><?= e(t('case_assistant.generate_summary')) ?></button>
                    <span class="case-loading" hidden data-summary-loading role="status"><i class="document-spinner" aria-hidden="true"></i><?= e(t('case_assistant.generating')) ?></span>
                </form>
                <form class="case-save-summary-form" data-case-summary-save-form hidden><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button class="button button-dark" type="submit" data-summary-save-button><?= e(t('case_assistant.approve_save_summary')) ?></button></form>
                <p class="case-inline-error" hidden data-summary-error role="alert"></p>
            </article>
            <article class="dashboard-card case-task-card">
                <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('case_assistant.lawyer_controlled')) ?></p><h2><?= e(t('case_assistant.case_tasks')) ?></h2></div></div>
                <div data-case-suggestions<?= $pendingTasks === [] ? ' hidden' : '' ?>>
                    <form data-case-tasks-form><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                        <div class="case-suggestion-list" data-case-suggestion-list>
                            <?php foreach ($pendingTasks as $suggestion): ?>
                                <label class="case-task-suggestion"><input type="checkbox" name="task_ids[]" value="<?= e($suggestion['id']) ?>"><span><strong><?= e($suggestion['title']) ?></strong><?php if (! empty($suggestion['reason'])): ?><small><?= e($suggestion['reason']) ?></small><?php endif; ?><?php if (! empty($suggestion['due_date'])): ?><small><?= e(t('case_assistant.suggested_due_date')) ?>: <?= e($suggestion['due_date']) ?></small><?php endif; ?><?php if (! empty($suggestion['reference'])): ?><small><?= e(t('case_assistant.reference')) ?>: <?= e($suggestion['reference']) ?></small><?php endif; ?></span></label>
                            <?php endforeach; ?>
                        </div><button class="button button-dark" type="submit" data-tasks-submit><?= e(t('case_assistant.approve_selected_tasks')) ?></button>
                    </form>
                </div>
                <p class="case-empty-output" data-case-no-suggestions<?= $pendingTasks !== [] ? ' hidden' : '' ?>><?= e(t('case_assistant.tasks_empty')) ?></p>
                <p class="case-inline-error" hidden data-tasks-error role="alert"></p>
                <div class="case-approved-tasks" data-case-approved-tasks>
                    <?php foreach ($tasks as $task): ?>
                        <article class="case-approved-task<?= $task['status'] === 'completed' ? ' is-completed' : '' ?>"><div><strong><?= e($task['title']) ?></strong><?php if ($task['details']): ?><p><?= e($task['details']) ?></p><?php endif; ?><?php if ($task['due_date']): ?><span><?= e(t('case_assistant.due_date')) ?>: <?= e(dashboardDate($task['due_date'])) ?></span><?php endif; ?></div>
                            <?php if ($task['status'] !== 'completed'): ?><form method="POST" action="<?= e(url('/lawyer/cases/'.$case['id'].'/tasks/'.$task['id'].'/complete')) ?>"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="_method" value="PATCH"><button class="text-link" type="submit"><?= e(t('case_assistant.mark_complete')) ?></button></form><?php else: ?><span class="case-approved-badge"><?= e(t('case_assistant.completed')) ?></span><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </article>
        </div>
        <aside class="case-assistant-sidebar">
            <article class="dashboard-card case-privacy-card"><p class="eyebrow"><?= e(t('case_assistant.privacy_title')) ?></p><p><?= e(t('case_assistant.privacy_copy')) ?></p></article>
            <article class="dashboard-card case-chat-card">
                <div class="dashboard-card-heading"><div><p class="eyebrow"><?= e(t('case_assistant.ai_generated')) ?></p><h2><?= e(t('case_assistant.case_chat')) ?></h2></div></div>
                <div class="case-chat-prompts"><?php foreach (['prompt_summary', 'prompt_missing', 'prompt_timeline', 'prompt_deadlines', 'prompt_updates', 'prompt_tasks'] as $prompt): ?><button type="button" class="case-prompt-button" data-case-prompt="<?= e(t('case_assistant.'.$prompt)) ?>"><?= e(t('case_assistant.'.$prompt)) ?></button><?php endforeach; ?></div>
                <div class="case-chat-messages" data-case-chat-messages role="log" aria-live="polite"><p class="case-chat-message case-chat-assistant"><?= e(t('case_assistant.chat_welcome')) ?></p></div>
                <form class="case-chat-form" data-case-chat-form>
                    <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                    <label class="document-consent"><input type="checkbox" name="consent" value="1" required><span><?= e(t('case_assistant.processing_consent')) ?></span></label>
                    <label class="sr-only" for="case-chat-input"><?= e(t('case_assistant.chat_placeholder')) ?></label>
                    <textarea id="case-chat-input" name="message" rows="3" maxlength="2000" required placeholder="<?= e(t('case_assistant.chat_placeholder')) ?>" data-case-chat-input></textarea>
                    <button class="button button-dark" type="submit" data-chat-submit><?= e(t('case_assistant.send_question')) ?></button>
                    <span class="case-loading" hidden data-chat-loading role="status"><i class="document-spinner" aria-hidden="true"></i><?= e(t('case_assistant.thinking')) ?></span>
                </form>
                <p class="case-inline-error" hidden data-chat-error role="alert"></p>
            </article>
            <p class="case-assistant-disclaimer"><?= e(t('case_assistant.disclaimer')) ?></p>
        </aside>
    </div>
</section>
<?php require __DIR__.'/layout-end.php'; ?>

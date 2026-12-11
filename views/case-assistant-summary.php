<?php
declare(strict_types=1);
$summarySections = [
    ['parties', 'parties', ['party', 'role']],
    ['important_dates', 'importantDates', ['date', 'significance']],
    ['potential_issues', 'potentialIssues', ['issue', 'why_review']],
    ['missing_information', 'missingInformation', ['item', 'why']],
    ['important_documents', 'importantDocuments', ['document', 'status']],
    ['suggested_next_steps', 'suggestedNextSteps', ['step', 'reason']],
];
?>
<div class="case-summary-block">
    <h3><?= e($assistantCopy['summaryLabel']) ?></h3>
    <p><?= e($summaryContent['case_summary'] ?? $assistantCopy['notIdentified']) ?></p>
</div>
<div class="case-summary-block">
    <h3><?= e($assistantCopy['mainIssue']) ?></h3>
    <p><?= e($summaryContent['main_issue'] ?? $assistantCopy['notIdentified']) ?></p>
</div>
<div class="case-summary-columns">
    <?php foreach ($summarySections as [$key, $label, $fields]): ?>
        <section>
            <h3><?= e($assistantCopy[$label]) ?></h3>
            <?php if (empty($summaryContent[$key])): ?>
                <p class="case-empty-output"><?= e($key === 'important_documents' ? $assistantCopy['noDocuments'] : $assistantCopy['notIdentified']) ?></p>
            <?php else: foreach ($summaryContent[$key] as $entry): ?>
                <article>
                    <?php foreach ($fields as $index => $field): ?>
                        <?php if (! empty($entry[$field])): ?>
                            <?php if ($index === 0): ?><strong><?= e($entry[$field]) ?></strong><?php else: ?><p><?= e($entry[$field]) ?></p><?php endif; ?>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if (! empty($entry['deadline_state']) && isset($assistantCopy['deadlineStates'][$entry['deadline_state']])): ?>
                        <span class="case-deadline-badge case-deadline-<?= e($entry['deadline_state']) ?>"><?= e($assistantCopy['deadlineStates'][$entry['deadline_state']]) ?></span>
                    <?php endif; ?>
                    <?php if (! empty($entry['reference'])): ?><small><?= e($assistantCopy['reference']) ?>: <?= e($entry['reference']) ?></small><?php endif; ?>
                </article>
            <?php endforeach; endif; ?>
        </section>
    <?php endforeach; ?>
</div>
<section class="case-ai-timeline">
    <h3><?= e($assistantCopy['aiTimeline']) ?></h3>
    <?php if (empty($summaryContent['timeline'])): ?><p class="case-empty-output"><?= e($assistantCopy['notIdentified']) ?></p>
    <?php else: foreach ($summaryContent['timeline'] as $event): ?>
        <article><time><?= e($event['date'] ?? '') ?></time><div><strong><?= e($event['event'] ?? '') ?></strong><?php if (! empty($event['reference'])): ?><small><?= e($assistantCopy['reference']) ?>: <?= e($event['reference']) ?></small><?php endif; ?></div></article>
    <?php endforeach; endif; ?>
</section>
<section class="case-specializations">
    <h3><?= e($assistantCopy['specializations']) ?></h3>
    <?php if (empty($summaryContent['possible_specializations'])): ?><p class="case-empty-output"><?= e($assistantCopy['notIdentified']) ?></p>
    <?php else: foreach ($summaryContent['possible_specializations'] as $specialization): ?><span><?= e($assistantCopy['specialtyLabels'][$specialization] ?? $specialization) ?></span><?php endforeach; endif; ?>
</section>
<p class="case-source-note"><?= e($assistantCopy['confidenceLabel']) ?>: <?= e($assistantCopy['confidence'][$summaryContent['confidence'] ?? 'low'] ?? $assistantCopy['confidence']['low']) ?> · <?= e($assistantCopy['summaryDisclaimer']) ?></p>

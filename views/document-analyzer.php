<?php

declare(strict_types=1);

require __DIR__.'/layout-start.php';
?>
<section class="page-hero page-hero-soft">
    <div class="container">
        <p class="eyebrow"><?= e(t('document_analyzer.title')) ?></p>
        <h1><?= e(t('document_analyzer.title')) ?><em>.</em></h1>
        <p><?= e(t('document_analyzer.intro')) ?></p>
    </div>
</section>

<section class="section document-analyzer-section">
    <div class="container document-analyzer-layout">
        <div>
            <form class="document-upload-card" method="POST" action="<?= e(url('/document-analyzer')) ?>" enctype="multipart/form-data" data-document-analyzer>
                <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                <h2><?= e(t('document_analyzer.upload_title')) ?></h2>
                <label class="document-drop-zone" for="legal-document">
                    <span class="document-upload-icon" aria-hidden="true">⇧</span>
                    <strong><?= e(t('document_analyzer.upload_hint')) ?></strong>
                    <span class="button button-outline button-small"><?= e(t('document_analyzer.choose_file')) ?></span>
                    <input class="sr-only" id="legal-document" name="document" type="file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required data-document-file>
                </label>
                <?php if (is_string($documentError) && $documentError !== ''): ?><p class="field-error" role="alert"><?= e($documentError) ?></p><?php endif; ?>

                <div class="document-preview" hidden data-document-preview>
                    <div class="document-preview-heading">
                        <strong><?= e(t('document_analyzer.preview')) ?></strong>
                        <span data-document-name></span>
                    </div>
                    <iframe title="<?= e(t('document_analyzer.preview')) ?>" hidden data-document-pdf-preview></iframe>
                    <pre hidden data-document-text-preview></pre>
                    <p class="document-preview-error" hidden data-document-preview-error><?= e(t('document_analyzer.preview_unavailable')) ?></p>
                </div>

                <label class="document-consent">
                    <input type="checkbox" name="consent" value="1" required>
                    <span><?= e(t('document_analyzer.consent')) ?></span>
                </label>
                <button class="button button-gold document-analyze-button" type="submit" data-document-submit><?= e(t('document_analyzer.analyze')) ?> <span aria-hidden="true">→</span></button>
                <div class="document-loading" hidden data-document-loading role="status">
                    <span class="document-spinner" aria-hidden="true"></span>
                    <span><?= e(t('document_analyzer.processing')) ?></span>
                </div>
            </form>

            <?php if (is_array($selectedAnalysis) && is_array($report)): ?>
                <article class="document-report" id="document-report">
                    <div class="document-report-header">
                        <div>
                            <p class="eyebrow"><?= e(t('document_analyzer.document_overview')) ?></p>
                            <h2><?= e($selectedAnalysis['source_filename']) ?></h2>
                            <span><?= e(dashboardDate($selectedAnalysis['created_at'], true)) ?></span>
                        </div>
                        <div class="document-report-actions no-print">
                            <form class="document-report-language" method="POST" action="<?= e(url('/document-analyzer/'.$selectedAnalysis['id'].'/translate')) ?>" data-report-translation>
                                <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                                <label class="sr-only" for="document-report-language"><?= e(t('document_analyzer.result_language')) ?></label>
                                <select id="document-report-language" name="locale" aria-label="<?= e(t('document_analyzer.result_language')) ?>">
                                    <option value="sq"<?= $reportLocale === 'sq' ? ' selected' : '' ?>>Shqip</option>
                                    <option value="en"<?= $reportLocale === 'en' ? ' selected' : '' ?>>English</option>
                                </select>
                                <button class="button button-outline button-small" type="submit"><?= e(t('document_analyzer.change_language')) ?></button>
                                <span hidden data-report-translation-loading role="status"><?= e(t('document_analyzer.translating')) ?></span>
                            </form>
                            <button class="button button-outline button-small" type="button" data-document-download><?= e(t('document_analyzer.download')) ?></button>
                            <button class="button button-outline button-small" type="button" onclick="window.print()"><?= e(t('document_analyzer.print')) ?></button>
                            <a class="text-link" href="#legal-document"><?= e(t('document_analyzer.analyze_another')) ?></a>
                        </div>
                    </div>

                    <section class="document-report-section document-overview-grid">
                        <div><h3><?= e(t('document_analyzer.document_type')) ?></h3><p><?= e($report['document_type'] ?? t('document_analyzer.not_specified')) ?></p></div>
                        <div><h3><?= e(t('document_analyzer.jurisdiction')) ?></h3><p><?= e($report['jurisdiction'] ?? t('document_analyzer.not_specified')) ?></p></div>
                        <div class="document-report-wide"><h3><?= e(t('document_analyzer.description')) ?></h3><p><?= e($report['description'] ?? t('document_analyzer.not_specified')) ?></p></div>
                        <div class="document-report-wide"><h3><?= e(t('document_analyzer.main_purpose')) ?></h3><p><?= e($report['main_purpose'] ?? t('document_analyzer.not_specified')) ?></p></div>
                        <div class="document-report-wide document-summary"><h3><?= e(t('document_analyzer.summary')) ?></h3><p><?= e($report['summary'] ?? t('document_analyzer.not_specified')) ?></p></div>
                    </section>

                    <section class="document-report-section">
                        <h3><?= e(t('document_analyzer.important_information')) ?></h3>
                        <?php foreach ([
                            'obligations' => 'obligations',
                            'important_dates' => 'important_dates',
                            'financial_conditions' => 'financial_conditions',
                            'rights_and_responsibilities' => 'rights_and_responsibilities',
                        ] as $key => $label): ?>
                            <div class="document-report-list">
                                <h4><?= e(t('document_analyzer.'.$label)) ?></h4>
                                <?php if (is_array($report[$key] ?? null) && $report[$key] !== []): ?>
                                    <?php foreach ($report[$key] as $item): if (! is_array($item)) { continue; } ?>
                                        <article>
                                            <?php foreach ($item as $field => $value): if (! is_string($value) || $value === '') { continue; } ?>
                                                <p><?php if ($field === 'reference'): ?><strong><?= e(t('document_analyzer.reference')) ?>:</strong> <?php endif; ?><?= e($value) ?></p>
                                            <?php endforeach; ?>
                                        </article>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="document-muted"><?= e(t('document_analyzer.no_items')) ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </section>

                    <section class="document-report-section">
                        <h3><?= e(t('document_analyzer.potential_concerns')) ?></h3>
                        <?php if (is_array($report['potential_concerns'] ?? null) && $report['potential_concerns'] !== []): ?>
                            <?php foreach ($report['potential_concerns'] as $concern): if (! is_array($concern)) { continue; } ?>
                                <article class="document-concern">
                                    <?php if (! empty($concern['issue'])): ?><p><strong><?= e($concern['issue']) ?></strong></p><?php endif; ?>
                                    <?php if (! empty($concern['why_review'])): ?><p><?= e($concern['why_review']) ?></p><?php endif; ?>
                                    <?php if (! empty($concern['reference'])): ?><p><strong><?= e(t('document_analyzer.reference')) ?>:</strong> <?= e($concern['reference']) ?></p><?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="document-muted"><?= e(t('document_analyzer.no_items')) ?></p>
                        <?php endif; ?>
                    </section>

                    <section class="document-report-section">
                        <h3><?= e(t('document_analyzer.terminology')) ?></h3>
                        <?php if (is_array($report['terminology'] ?? null) && $report['terminology'] !== []): ?>
                            <?php foreach ($report['terminology'] as $term): if (! is_array($term)) { continue; } ?>
                                <article class="document-term">
                                    <p><strong><?= e($term['term'] ?? '') ?></strong> — <?= e($term['explanation'] ?? '') ?></p>
                                    <?php if (! empty($term['reference'])): ?><p><strong><?= e(t('document_analyzer.reference')) ?>:</strong> <?= e($term['reference']) ?></p><?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="document-muted"><?= e(t('document_analyzer.no_items')) ?></p>
                        <?php endif; ?>
                    </section>

                    <section class="document-report-section">
                        <h3><?= e(t('document_analyzer.lawyer_questions')) ?></h3>
                        <?php if (is_array($report['lawyer_questions'] ?? null) && $report['lawyer_questions'] !== []): ?>
                            <?php foreach ($report['lawyer_questions'] as $question): if (! is_string($question)) { continue; } ?>
                                <p class="document-question"><?= e($question) ?></p>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="document-muted"><?= e(t('document_analyzer.no_items')) ?></p>
                        <?php endif; ?>
                    </section>

                    <section class="document-recommendation">
                        <div>
                            <p class="eyebrow"><?= e(t('document_analyzer.recommended_specialization')) ?></p>
                            <h3><?= e(specialtyLabel($report['primary_specialization']['name'] ?? '')) ?></h3>
                            <span><?= e(t('document_analyzer.confidence')) ?>: <?= e(t('document_analyzer.confidence_'.($report['confidence'] ?? 'low'))) ?></span>
                            <?php if (is_array($report['other_specializations'] ?? null) && $report['other_specializations'] !== []): ?>
                                <p><?= e(t('document_analyzer.other_specializations')) ?>:
                                    <?php foreach ($report['other_specializations'] as $index => $other): if (! is_array($other)) { continue; } ?>
                                        <?= e(specialtyLabel($other['name'] ?? '')) ?><?= $index < count($report['other_specializations']) - 1 ? ', ' : '' ?>
                                    <?php endforeach; ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <a class="button button-dark" href="<?= e(url('/lawyers?'.http_build_query(['specialization' => $report['primary_specialization']['name'] ?? '']))) ?>"><?= e(t('document_analyzer.find_lawyers')) ?> <span aria-hidden="true">→</span></a>
                    </section>

                    <p class="document-disclaimer"><?= e(t('document_analyzer.disclaimer')) ?></p>
                    <form class="document-delete-form no-print" method="POST" action="<?= e(url('/document-analyzer/'.$selectedAnalysis['id'].'/delete')) ?>" onsubmit="return confirm(<?= e(json_encode(t('document_analyzer.delete_confirm'), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)">
                        <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="_method" value="DELETE">
                        <button class="admin-danger-link" type="submit"><?= e(t('document_analyzer.delete')) ?></button>
                    </form>
                </article>
            <?php endif; ?>
        </div>

        <aside class="document-analyzer-aside">
            <article class="dashboard-card">
                <p class="eyebrow"><?= e(t('document_analyzer.privacy_title')) ?></p>
                <p><?= e(t('document_analyzer.privacy_copy')) ?></p>
            </article>
            <article class="dashboard-card document-history">
                <h2><?= e(t('document_analyzer.saved_analyses')) ?></h2>
                <?php if ($analyses !== []): ?>
                    <?php foreach ($analyses as $analysis): ?>
                        <div class="document-history-item">
                            <a href="<?= e(url('/document-analyzer?analysis='.$analysis['id'])) ?>">
                                <strong><?= e($analysis['source_filename']) ?></strong>
                                <span><?= e(dashboardDate($analysis['created_at'])) ?></span>
                            </a>
                            <span><?= e($analysis['analysis']['document_type'] ?? '') ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p><?= e(t('document_analyzer.no_analyses')) ?></p>
                <?php endif; ?>
            </article>
        </aside>
    </div>
</section>
<?php require __DIR__.'/layout-end.php'; ?>

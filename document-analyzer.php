<?php

declare(strict_types=1);

require_once __DIR__.'/app/GroqAiService.php';
require_once __DIR__.'/app/LegalDocumentAnalysisService.php';

function documentAnalyzerRedirect(string $location): never
{
    header('Location: '.url($location), true, 303);
    exit;
}

function documentAnalyzerRateLimit(PDO $db, int $userId, int $maximum): void
{
    $now = time();
    $key = hash('sha256', 'document-analysis:'.$userId);
    $query = $db->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start)
        VALUES (?, LAST_INSERT_ID(1), ?)
        ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(IF(window_start <= ?, 1, attempts + 1)),
            window_start = IF(window_start <= ?, ?, window_start)');
    $query->execute([$key, $now, $now - 60, $now - 60, $now]);
    if ((int) $db->lastInsertId() > $maximum) {
        header('Retry-After: 60');
        $_SESSION['document_error'] = t('document_analyzer.ai_limit_error');
        documentAnalyzerRedirect('/document-analyzer');
    }
}

function documentAnalyzerAiError(GroqAiException $exception): string
{
    return t(match ($exception->reason) {
        'configuration_missing' => 'document_analyzer.ai_not_configured',
        'authentication' => 'document_analyzer.ai_auth_error',
        'model_unavailable' => 'document_analyzer.ai_model_error',
        'rate_limit' => 'document_analyzer.ai_limit_error',
        'pdf_extractor_unavailable' => 'document_analyzer.pdf_extractor_unavailable',
        'no_extractable_text' => 'document_analyzer.ocr_unavailable',
        'document_text_too_large' => 'document_analyzer.document_text_too_large',
        'invalid_response', 'blocked', 'empty_response' => 'document_analyzer.analysis_error',
        default => 'document_analyzer.ai_unavailable',
    });
}

if ($user === null || ($user['role'] ?? null) !== 'client') {
    http_response_code(403);
    exit('Forbidden.');
}

$method = $_SERVER['REQUEST_METHOD'];
$translationMatch = preg_match('~\A/document-analyzer/([1-9][0-9]{0,17})/translate\z~', $path, $translationMatches) === 1;
$deleteMatch = preg_match('~\A/document-analyzer/([1-9][0-9]{0,17})/delete\z~', $path, $deleteMatches) === 1;

if ($path === '/document-analyzer' && $method === 'POST') {
    if (! hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_token'] ?? ''))) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    if (($_POST['consent'] ?? null) !== '1') {
        $_SESSION['document_error'] = t('document_analyzer.consent_required');
        documentAnalyzerRedirect('/document-analyzer');
    }

    $file = $_FILES['document'] ?? null;
    if (! is_array($file) || ! isset($file['error'], $file['size'], $file['tmp_name'], $file['name'])
        || ! is_int($file['error']) || $file['error'] !== UPLOAD_ERR_OK
        || ! is_string($file['tmp_name']) || ! is_uploaded_file($file['tmp_name'])
        || ! is_int($file['size']) || $file['size'] < 1) {
        $_SESSION['document_error'] = t('document_analyzer.upload_error');
        documentAnalyzerRedirect('/document-analyzer');
    }
    if ($file['size'] > 10 * 1024 * 1024) {
        $_SESSION['document_error'] = t('document_analyzer.file_too_large');
        documentAnalyzerRedirect('/document-analyzer');
    }
    if (! extension_loaded('fileinfo')) {
        error_log('Legal document upload requires the PHP fileinfo extension.');
        http_response_code(503);
        exit(t('document_analyzer.ai_unavailable'));
    }

    $extension = strtolower(pathinfo(basename(str_replace('\\', '/', (string) $file['name'])), PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $signature = file_get_contents($file['tmp_name'], false, null, 0, 8);
    $validPdf = $extension === 'pdf' && $mime === 'application/pdf'
        && is_string($signature) && str_starts_with($signature, '%PDF-');
    $validDocx = $extension === 'docx'
        && in_array($mime, [
            'application/zip',
            'application/x-zip-compressed',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ], true)
        && is_string($signature) && str_starts_with($signature, "PK\x03\x04");
    if (! $validPdf && ! $validDocx) {
        $_SESSION['document_error'] = t('document_analyzer.unsupported_file');
        documentAnalyzerRedirect('/document-analyzer');
    }
    $documentMime = $validPdf
        ? 'application/pdf'
        : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    $safeName = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', (string) $file['name']))) ?: 'document.'.$extension;
    $sourceFilename = mb_substr($safeName, 0, 255, 'UTF-8');

    try {
        $db = database();
        documentAnalyzerRateLimit($db, (int) $user['id'], 3);
        $specializations = $db->query('SELECT id, name, description FROM specializations ORDER BY name')
            ->fetchAll(PDO::FETCH_ASSOC);
        $settings = require __DIR__.'/config.php';
        set_time_limit(max((int) ini_get('max_execution_time'), (int) $settings['chatbot']['groq_timeout'] + 30));
        $service = new LegalDocumentAnalysisService(new GroqAiService($settings['chatbot']));
        $report = $service->analyze($file['tmp_name'], $documentMime, $specializations, $locale);
        $insert = $db->prepare('INSERT INTO legal_document_analyses
            (user_id, specialization_id, source_filename, analysis, created_at, updated_at)
            VALUES (?, ?, ?, ?, NOW(), NOW())');
        $insert->execute([
            (int) $user['id'],
            $report['primary_specialization']['id'],
            $sourceFilename,
            json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $analysisId = (int) $db->lastInsertId();
        $_SESSION['status'] = t('document_analyzer.saved');
        documentAnalyzerRedirect('/document-analyzer?analysis='.$analysisId);
    } catch (GroqAiException $exception) {
        $httpStatus = $exception->httpStatus === null ? '' : ', HTTP '.$exception->httpStatus;
        $providerStatus = $exception->providerStatus === null ? '' : ', provider '.$exception->providerStatus;
        error_log('Legal document Groq analysis failed ('.$exception->reason.$httpStatus.$providerStatus.').');
        $_SESSION['document_error'] = documentAnalyzerAiError($exception);
        documentAnalyzerRedirect('/document-analyzer');
    } catch (PDOException $exception) {
        error_log('Legal document analysis database failure (SQLSTATE '.$exception->getCode().').');
        $_SESSION['document_error'] = t('document_analyzer.ai_unavailable');
        documentAnalyzerRedirect('/document-analyzer');
    }
}

if ($translationMatch && $method === 'POST') {
    if (! hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_token'] ?? ''))) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    $analysisId = filter_var($translationMatches[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $targetLocale = $_POST['locale'] ?? null;
    if ($analysisId === false || ! is_string($targetLocale) || ! in_array($targetLocale, ['en', 'sq'], true)) {
        http_response_code(422);
        exit('Invalid translation request.');
    }

    try {
        $db = database();
        $select = $db->prepare('SELECT analysis FROM legal_document_analyses WHERE id = ? AND user_id = ? LIMIT 1');
        $select->execute([$analysisId, (int) $user['id']]);
        $stored = $select->fetchColumn();
        if (! is_string($stored)) {
            http_response_code(404);
            exit('Analysis not found.');
        }
        $report = json_decode($stored, true);
        if (! is_array($report)) {
            throw new UnexpectedValueException('Stored document analysis is invalid.');
        }
        $reportTranslations = is_array($report['translations'] ?? null) ? $report['translations'] : [];
        if (! isset($reportTranslations[$targetLocale]) && ($report['locale'] ?? null) !== $targetLocale) {
            documentAnalyzerRateLimit($db, (int) $user['id'], 3);
            $settings = require __DIR__.'/config.php';
            set_time_limit(max((int) ini_get('max_execution_time'), (int) $settings['chatbot']['groq_timeout'] + 30));
            $service = new LegalDocumentAnalysisService(new GroqAiService($settings['chatbot']));
            $translated = $service->translateReport($report, $targetLocale);

            $db->beginTransaction();
            try {
                $latestSelect = $db->prepare('SELECT analysis FROM legal_document_analyses WHERE id = ? AND user_id = ? FOR UPDATE');
                $latestSelect->execute([$analysisId, (int) $user['id']]);
                $latestStored = $latestSelect->fetchColumn();
                if (! is_string($latestStored)) {
                    $db->rollBack();
                    http_response_code(404);
                    exit('Analysis not found.');
                }
                $latestReport = json_decode($latestStored, true);
                if (! is_array($latestReport)) {
                    throw new UnexpectedValueException('Stored document analysis is invalid.');
                }
                $latestTranslations = is_array($latestReport['translations'] ?? null) ? $latestReport['translations'] : [];
                $latestTranslations[$targetLocale] = $translated;
                $latestReport['translations'] = $latestTranslations;
                $update = $db->prepare('UPDATE legal_document_analyses SET analysis = ?, updated_at = NOW()
                    WHERE id = ? AND user_id = ?');
                $update->execute([
                    json_encode($latestReport, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $analysisId,
                    (int) $user['id'],
                ]);
                $db->commit();
            } finally {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            }
        }
        documentAnalyzerRedirect('/document-analyzer?analysis='.$analysisId.'&report_locale='.$targetLocale);
    } catch (GroqAiException $exception) {
        $httpStatus = $exception->httpStatus === null ? '' : ', HTTP '.$exception->httpStatus;
        $providerStatus = $exception->providerStatus === null ? '' : ', provider '.$exception->providerStatus;
        error_log('Legal document Groq translation failed ('.$exception->reason.$httpStatus.$providerStatus.').');
        $_SESSION['document_error'] = documentAnalyzerAiError($exception);
        documentAnalyzerRedirect('/document-analyzer?analysis='.$analysisId);
    } catch (PDOException $exception) {
        error_log('Legal document translation database failure (SQLSTATE '.$exception->getCode().').');
        $_SESSION['document_error'] = t('document_analyzer.ai_unavailable');
        documentAnalyzerRedirect('/document-analyzer?analysis='.$analysisId);
    } catch (UnexpectedValueException $exception) {
        error_log('Legal document analysis data is invalid.');
        $_SESSION['document_error'] = t('document_analyzer.analysis_error');
        documentAnalyzerRedirect('/document-analyzer?analysis='.$analysisId);
    }
}

if ($deleteMatch && $method === 'POST' && ($_POST['_method'] ?? null) === 'DELETE') {
    if (! hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_token'] ?? ''))) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        exit('Invalid request token.');
    }
    $analysisId = filter_var($deleteMatches[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($analysisId === false) {
        http_response_code(404);
        exit('Analysis not found.');
    }
    $delete = database()->prepare('DELETE FROM legal_document_analyses WHERE id = ? AND user_id = ?');
    $delete->execute([$analysisId, (int) $user['id']]);
    if ($delete->rowCount() !== 1) {
        http_response_code(404);
        exit('Analysis not found.');
    }
    $_SESSION['status'] = t('document_analyzer.deleted');
    documentAnalyzerRedirect('/document-analyzer');
}

if ($path === '/document-analyzer' && $method === 'GET') {
    try {
        $db = database();
        $list = $db->prepare('SELECT id, source_filename, analysis, created_at
            FROM legal_document_analyses WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 20');
        $list->execute([(int) $user['id']]);
        $analyses = $list->fetchAll(PDO::FETCH_ASSOC);
        foreach ($analyses as &$analysis) {
            $analysis['analysis'] = json_decode((string) $analysis['analysis'], true);
            if (! is_array($analysis['analysis'])) {
                $analysis['analysis'] = [];
            }
        }
        unset($analysis);

        $selectedAnalysis = null;
        $report = null;
        $reportLocale = $locale;
        $selectedId = filter_var($_GET['analysis'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($selectedId !== false && $selectedId !== null) {
            $selected = $db->prepare('SELECT id, source_filename, analysis, created_at
                FROM legal_document_analyses WHERE id = ? AND user_id = ? LIMIT 1');
            $selected->execute([$selectedId, (int) $user['id']]);
            $selectedAnalysis = $selected->fetch(PDO::FETCH_ASSOC);
            if ($selectedAnalysis === false) {
                http_response_code(404);
                exit('Analysis not found.');
            }
            $storedReport = json_decode((string) $selectedAnalysis['analysis'], true);
            if (! is_array($storedReport)) {
                throw new UnexpectedValueException('Stored document analysis is invalid.');
            }
            $reportTranslations = is_array($storedReport['translations'] ?? null) ? $storedReport['translations'] : [];
            $requestedLocale = $_GET['report_locale'] ?? $locale;
            $requestedLocale = is_string($requestedLocale) && in_array($requestedLocale, ['en', 'sq'], true)
                ? $requestedLocale
                : $locale;
            if (isset($reportTranslations[$requestedLocale]) && is_array($reportTranslations[$requestedLocale])) {
                $report = $reportTranslations[$requestedLocale];
                $reportLocale = $requestedLocale;
            } else {
                $report = $storedReport;
                $reportLocale = is_string($storedReport['locale'] ?? null) ? $storedReport['locale'] : $locale;
            }
        }
        $documentError = $_SESSION['document_error'] ?? null;
        unset($_SESSION['document_error']);
        $title = t('document_analyzer.title').' — '.t('brand');
        require __DIR__.'/views/document-analyzer.php';
        exit;
    } catch (PDOException $exception) {
        error_log('Legal document analysis lookup failed (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit(t('document_analyzer.ai_unavailable'));
    } catch (UnexpectedValueException $exception) {
        error_log('Legal document analysis data is invalid.');
        http_response_code(503);
        exit(t('document_analyzer.analysis_error'));
    }
}

http_response_code(405);
header('Allow: GET, POST');
exit('Method not allowed.');

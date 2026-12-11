<?php

declare(strict_types=1);

require_once __DIR__.'/app/CaseAssistant.php';
$config = require __DIR__.'/config.php';

function caseAssistantJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function caseAssistantBody(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (is_string($contentType) && str_contains(strtolower($contentType), 'application/json')) {
        $raw = file_get_contents('php://input');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    return $_POST;
}

function caseAssistantAudit(PDO $db, array $user, int $caseId, string $action, ?string $subjectType = null, ?int $subjectId = null, ?array $metadata = null): void
{
    $insert = $db->prepare('INSERT INTO case_assistant_audit_logs
        (lawyer_id, consultation_request_id, action, subject_type, subject_id, metadata, ip_address, user_agent, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $insert->execute([
        (int) $user['id'],
        $caseId,
        $action,
        $subjectType,
        $subjectId,
        $metadata === null ? null : json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
    ]);
}

function caseAssistantUuid(string $value): bool
{
    return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $value) === 1;
}

try {
    $db = database();
    $profileQuery = $db->prepare('SELECT id, name, email FROM lawyers WHERE user_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $profileQuery->execute([(int) $user['id']]);
    $lawyer = $profileQuery->fetch(PDO::FETCH_ASSOC);
    $isIndex = $path === '/lawyer/cases';

    if ($isIndex && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $pageInput = $_GET['page'] ?? '1';
        $page = is_string($pageInput) && ctype_digit($pageInput) && strlen($pageInput) <= 6 ? max(1, (int) $pageInput) : 1;
        if ($lawyer === false) {
            $cases = [];
            $total = 0;
        } else {
            $count = $db->prepare('SELECT COUNT(*) FROM consultation_requests WHERE lawyer_id = ? AND deleted_at IS NULL');
            $count->execute([(int) $lawyer['id']]);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT c.id, c.user_id, c.status, c.message, c.created_at, c.appointment_at, u.name AS client_name,
                    (SELECT COUNT(*) FROM conversation_messages m WHERE m.consultation_request_id = c.id) AS messages_count
                FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id
                WHERE c.lawyer_id = ? AND c.deleted_at IS NULL
                ORDER BY c.created_at DESC, c.id DESC LIMIT 12 OFFSET ?');
            $query->bindValue(1, (int) $lawyer['id'], PDO::PARAM_INT);
            $query->bindValue(2, ($page - 1) * 12, PDO::PARAM_INT);
            $query->execute();
            $cases = $query->fetchAll(PDO::FETCH_ASSOC);
        }
        require __DIR__.'/views/case-assistant-index.php';
        exit;
    }

    if ($lawyer === false || ! preg_match('~\A/lawyer/cases/([1-9][0-9]{0,17})(?:/(summary|summary/save|chat|tasks|tasks/[1-9][0-9]{0,17}/complete))?\z~', $path, $matches)) {
        http_response_code(404);
        exit('Case not found.');
    }

    $caseId = (int) $matches[1];
    $action = $matches[2] ?? '';
    $caseQuery = $db->prepare('SELECT c.id, c.user_id, c.lawyer_id, c.message, c.status, c.appointment_at, c.created_at, c.updated_at,
            u.name AS client_name, u.email AS client_email
        FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id
        WHERE c.id = ? AND c.lawyer_id = ? AND c.deleted_at IS NULL LIMIT 1');
    $caseQuery->execute([$caseId, (int) $lawyer['id']]);
    $case = $caseQuery->fetch(PDO::FETCH_ASSOC);
    if ($case === false) {
        http_response_code(404);
        exit('Case not found.');
    }

    if ($action === '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $messagesQuery = $db->prepare('SELECT m.id, m.sender_id, m.body, m.created_at, u.name AS sender_name
            FROM conversation_messages m LEFT JOIN users u ON u.id = m.sender_id
            WHERE m.consultation_request_id = ? ORDER BY m.created_at DESC, m.id DESC LIMIT 100');
        $messagesQuery->execute([$caseId]);
        $messages = array_reverse($messagesQuery->fetchAll(PDO::FETCH_ASSOC));
        $timeline = [[
            'at' => $case['created_at'],
            'title' => t('case_assistant.client_request'),
            'actor' => $case['client_name'] ?? t('case_assistant.removed_account'),
            'body' => $case['message'],
        ]];
        foreach ($messages as $message) {
            $timeline[] = [
                'at' => $message['created_at'],
                'title' => t('case_assistant.recorded_message'),
                'actor' => $message['sender_name'] ?? t('case_assistant.removed_account'),
                'body' => $message['body'],
            ];
        }
        if ($case['appointment_at'] !== null) {
            $timeline[] = [
                'at' => $case['appointment_at'],
                'title' => t('case_assistant.consultation_time'),
                'actor' => null,
                'body' => null,
            ];
        }
        usort($timeline, static fn (array $left, array $right): int => strcmp((string) $left['at'], (string) $right['at']));

        $summaryQuery = $db->prepare('SELECT summary, approved_at FROM case_assistant_summaries WHERE consultation_request_id = ? AND lawyer_id = ? LIMIT 1');
        $summaryQuery->execute([$caseId, (int) $user['id']]);
        $savedSummary = $summaryQuery->fetch(PDO::FETCH_ASSOC);
        if ($savedSummary !== false) {
            $savedSummary['summary'] = json_decode((string) $savedSummary['summary'], true) ?: [];
        }
        $tasksQuery = $db->prepare("SELECT id, title, details, due_date, status, approved_at FROM case_assistant_tasks
            WHERE consultation_request_id = ? AND lawyer_id = ?
            ORDER BY due_date IS NULL, due_date, created_at DESC");
        $tasksQuery->execute([$caseId, (int) $user['id']]);
        $tasks = $tasksQuery->fetchAll(PDO::FETCH_ASSOC);
        $pendingTasks = $_SESSION['case_assistant'][$caseId]['tasks'] ?? [];
        $specialtyLabels = [];
        foreach ($db->query('SELECT name FROM specializations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN) as $specialty) {
            $specialtyLabels[$specialty] = specialtyLabel((string) $specialty);
        }
        $assistantCopy = [];
        foreach ([
            'reference' => 'reference',
            'summaryLabel' => 'summary_label',
            'mainIssue' => 'main_issue',
            'parties' => 'parties',
            'importantDates' => 'important_dates',
            'potentialIssues' => 'potential_issues',
            'missingInformation' => 'missing_information',
            'importantDocuments' => 'important_documents',
            'suggestedNextSteps' => 'suggested_next_steps',
            'aiTimeline' => 'ai_timeline',
            'specializations' => 'possible_specializations',
            'suggestedDueDate' => 'suggested_due_date',
            'notIdentified' => 'not_identified',
            'noDocuments' => 'no_documents',
            'confidenceLabel' => 'ai_confidence',
            'summaryDisclaimer' => 'summary_disclaimer',
        ] as $key => $translation) {
            $assistantCopy[$key] = t('case_assistant.'.$translation);
        }
        $assistantCopy['confidence'] = [
            'high' => t('case_assistant.confidence_high'),
            'medium' => t('case_assistant.confidence_medium'),
            'low' => t('case_assistant.confidence_low'),
        ];
        $assistantCopy['deadlineStates'] = [
            'upcoming' => t('case_assistant.deadline_upcoming'),
            'past' => t('case_assistant.deadline_past'),
            'unconfirmed' => t('case_assistant.deadline_unconfirmed'),
        ];
        $assistantCopy['specialtyLabels'] = $specialtyLabels;
        require __DIR__.'/views/case-assistant-show.php';
        exit;
    }

    if (preg_match('~\Atasks/([1-9][0-9]{0,17})/complete\z~', $action, $taskMatch)) {
        $taskId = (int) $taskMatch[1];
    } else {
        $taskId = null;
    }

    if ($action === 'summary' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = caseAssistantBody();
        if (! in_array($input['consent'] ?? null, ['1', 1, true, 'yes', 'on'], true)) {
            caseAssistantJson(['message' => t('case_assistant.processing_consent_required')], 422);
        }
        unset($_SESSION['case_assistant'][$caseId]);
        try {
            set_time_limit(max((int) ini_get('max_execution_time'), (int) ($config['chatbot']['groq_timeout'] ?? 90) + 15));
            $assistant = new CaseAssistant($db, $config['chatbot']);
            $summary = $assistant->summarize($case, $lawyer);
        } catch (RuntimeException|JsonException $exception) {
            $reason = $exception instanceof GroqAiException ? $exception->reason : get_class($exception);
            error_log('Lawyer case summary generation failed ('.$reason.').');
            $message = $exception instanceof GroqAiException && $exception->reason === 'configuration_missing'
                ? t('ai.groq_config_missing')
                : t('case_assistant.ai_error');
            caseAssistantJson(['message' => $message], 503);
        }
        $_SESSION['case_assistant'][$caseId] = ['summary' => $summary, 'tasks' => $summary['suggested_tasks']];
        caseAssistantAudit($db, $user, $caseId, 'summary_generated');
        caseAssistantJson(['summary' => $summary]);
    }

    if ($action === 'summary/save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $summary = $_SESSION['case_assistant'][$caseId]['summary'] ?? null;
        if (! is_array($summary)) {
            caseAssistantJson(['message' => t('case_assistant.summary_expired')], 409);
        }
        try {
            $db->beginTransaction();
            $save = $db->prepare('INSERT INTO case_assistant_summaries
                (consultation_request_id, lawyer_id, summary, approved_at, created_at, updated_at)
                VALUES (?, ?, ?, NOW(), NOW(), NOW())
                ON DUPLICATE KEY UPDATE lawyer_id = VALUES(lawyer_id), summary = VALUES(summary), approved_at = VALUES(approved_at), updated_at = NOW()');
            $save->execute([
                $caseId,
                (int) $user['id'],
                json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $savedId = (int) $db->lastInsertId();
            if ($savedId === 0) {
                $idQuery = $db->prepare('SELECT id FROM case_assistant_summaries WHERE consultation_request_id = ?');
                $idQuery->execute([$caseId]);
                $savedId = (int) $idQuery->fetchColumn();
            }
            caseAssistantAudit($db, $user, $caseId, 'summary_approved', 'CaseAssistantSummary', $savedId);
            $db->commit();
        } catch (PDOException|JsonException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Lawyer case summary save failed ('.get_class($exception).').');
            caseAssistantJson(['message' => t('case_assistant.ai_error')], 503);
        }
        unset($_SESSION['case_assistant'][$caseId]['summary']);
        caseAssistantJson(['message' => t('case_assistant.summary_saved'), 'approved_at' => gmdate(DATE_ATOM)]);
    }

    if ($action === 'chat' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = caseAssistantBody();
        $consent = $input['consent'] ?? null;
        $message = $input['message'] ?? null;
        $history = $input['history'] ?? [];
        if (! in_array($consent, ['1', 1, true, 'yes', 'on'], true)) {
            caseAssistantJson(['message' => t('case_assistant.processing_consent_required')], 422);
        }
        if (! is_string($message) || trim($message) === '' || ! mb_check_encoding($message, 'UTF-8') || mb_strlen($message, 'UTF-8') > 2000) {
            caseAssistantJson(['message' => t('case_assistant.chat_validation')], 422);
        }
        if (! is_array($history) || count($history) > 8) {
            caseAssistantJson(['message' => t('case_assistant.chat_validation')], 422);
        }
        $cleanHistory = [];
        foreach ($history as $turn) {
            if (! is_array($turn) || ! in_array($turn['role'] ?? null, ['user', 'assistant'], true)
                || ! is_string($turn['content'] ?? null) || ! mb_check_encoding($turn['content'], 'UTF-8')
                || mb_strlen($turn['content'], 'UTF-8') > 2000) {
                caseAssistantJson(['message' => t('case_assistant.chat_validation')], 422);
            }
            $cleanHistory[] = ['role' => $turn['role'], 'content' => $turn['content']];
        }
        try {
            set_time_limit(max((int) ini_get('max_execution_time'), (int) ($config['chatbot']['groq_timeout'] ?? 90) + 15));
            $assistant = new CaseAssistant($db, $config['chatbot']);
            $reply = $assistant->answer($case, $lawyer, trim($message), $cleanHistory, $locale);
        } catch (RuntimeException|JsonException $exception) {
            $reason = $exception instanceof GroqAiException ? $exception->reason : get_class($exception);
            error_log('Lawyer case chat request failed ('.$reason.').');
            $message = $exception instanceof GroqAiException && $exception->reason === 'configuration_missing'
                ? t('ai.groq_config_missing')
                : t('case_assistant.ai_error');
            caseAssistantJson(['message' => $message], 503);
        }
        caseAssistantAudit($db, $user, $caseId, 'case_question_asked');
        caseAssistantJson(['reply' => $reply]);
    }

    if ($action === 'tasks' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = caseAssistantBody();
        $taskIds = $input['task_ids'] ?? null;
        if (! is_array($taskIds) || count($taskIds) < 1 || count($taskIds) > 8) {
            caseAssistantJson(['message' => t('case_assistant.task_selection_validation')], 422);
        }
        $suggestions = $_SESSION['case_assistant'][$caseId]['tasks'] ?? [];
        $indexed = [];
        foreach ($suggestions as $suggestion) {
            if (is_array($suggestion) && is_string($suggestion['id'] ?? null)) {
                $indexed[$suggestion['id']] = $suggestion;
            }
        }
        $selected = [];
        foreach ($taskIds as $taskIdValue) {
            if (! is_string($taskIdValue) || ! caseAssistantUuid($taskIdValue) || ! isset($indexed[$taskIdValue])
                || isset($selected[$taskIdValue])) {
                caseAssistantJson(['message' => t('case_assistant.tasks_expired')], 422);
            }
            $selected[$taskIdValue] = $indexed[$taskIdValue];
        }
        if ($indexed === []) {
            caseAssistantJson(['message' => t('case_assistant.tasks_expired')], 409);
        }
        try {
            $db->beginTransaction();
            $insert = $db->prepare('INSERT INTO case_assistant_tasks
                (consultation_request_id, lawyer_id, title, details, due_date, status, approved_at, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, \'pending\', NOW(), NOW(), NOW())');
            $savedTasks = [];
            foreach ($selected as $suggestion) {
                $dueDate = $suggestion['due_date'] ?? null;
                if (! is_string($dueDate) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $dueDate) !== 1) {
                    $dueDate = null;
                }
                $insert->execute([
                    $caseId,
                    (int) $user['id'],
                    mb_substr((string) ($suggestion['title'] ?? ''), 0, 180, 'UTF-8'),
                    $suggestion['reason'] ?? null,
                    $dueDate,
                ]);
                $savedTasks[] = [
                    'id' => (int) $db->lastInsertId(),
                    'title' => mb_substr((string) ($suggestion['title'] ?? ''), 0, 180, 'UTF-8'),
                    'details' => $suggestion['reason'] ?? null,
                    'due_date' => $dueDate,
                    'status' => 'pending',
                ];
            }
            caseAssistantAudit($db, $user, $caseId, 'tasks_approved', null, null, [
                'task_count' => count($savedTasks),
                'task_ids' => array_column($savedTasks, 'id'),
            ]);
            $db->commit();
        } catch (PDOException|JsonException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Lawyer case task approval failed ('.get_class($exception).').');
            caseAssistantJson(['message' => t('case_assistant.ai_error')], 503);
        }
        unset($_SESSION['case_assistant'][$caseId]['tasks']);
        caseAssistantJson(['message' => t('case_assistant.tasks_approved'), 'tasks' => $savedTasks]);
    }

    if ($taskId !== null && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_method'] ?? null) === 'PATCH') {
        $taskQuery = $db->prepare('SELECT id, status FROM case_assistant_tasks WHERE id = ? AND consultation_request_id = ? AND lawyer_id = ? LIMIT 1');
        $taskQuery->execute([$taskId, $caseId, (int) $user['id']]);
        $task = $taskQuery->fetch(PDO::FETCH_ASSOC);
        if ($task === false) {
            http_response_code(404);
            exit('Task not found.');
        }
        if ($task['status'] !== 'completed') {
            try {
                $db->beginTransaction();
                $update = $db->prepare("UPDATE case_assistant_tasks SET status = 'completed', completed_at = NOW(), updated_at = NOW()
                    WHERE id = ? AND consultation_request_id = ? AND lawyer_id = ?");
                $update->execute([$taskId, $caseId, (int) $user['id']]);
                caseAssistantAudit($db, $user, $caseId, 'task_completed', 'CaseAssistantTask', $taskId, ['status' => 'completed']);
                $db->commit();
            } catch (PDOException|JsonException $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Lawyer case task completion failed ('.get_class($exception).').');
                http_response_code(503);
                exit('The task could not be updated.');
            }
        }
        $_SESSION['status'] = t('case_assistant.task_completed');
        header('Location: '.url('/lawyer/cases/'.$caseId), true, 303);
        exit;
    }

    http_response_code(405);
    exit('Method not allowed.');
} catch (PDOException $exception) {
    error_log('Lawyer case assistant database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The case assistant is currently unavailable.');
}

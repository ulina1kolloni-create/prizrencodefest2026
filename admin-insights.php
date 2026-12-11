<?php

declare(strict_types=1);

require_once __DIR__.'/admin-insights-data.php';
require_once __DIR__.'/app/GroqAiService.php';
require_once __DIR__.'/app/AdminInsightsAssistant.php';

function adminInsightsJson(array $payload, int $status = 200): never
{
    if ($status === 419) {
        header('HTTP/1.1 419 Page Expired', true, $status);
    } else {
        http_response_code($status);
    }
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function adminInsightsRateLimit(PDO $db, int $userId, string $action, int $maximum): void
{
    $now = time();
    $key = hash('sha256', 'admin-insights:'.$userId.':'.$action);
    $query = $db->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start)
        VALUES (?, LAST_INSERT_ID(1), ?)
        ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(IF(window_start <= ?, 1, attempts + 1)),
            window_start = IF(window_start <= ?, ?, window_start)');
    $query->execute([$key, $now, $now - 60, $now - 60, $now]);
    if ((int) $db->lastInsertId() > $maximum) {
        header('Retry-After: 60');
        adminInsightsJson(['message' => adminT('insights.rate_limited')], 429);
    }
}

function adminInsightsAiMessage(GroqAiException $exception, bool $isChat): string
{
    return match ($exception->reason) {
        'configuration_missing' => adminT('insights.ai_not_configured'),
        'authentication' => adminT('insights.ai_auth_error'),
        'model_unavailable' => adminT('insights.ai_model_error'),
        'rate_limit' => adminT('insights.ai_rate_limit'),
        'invalid_response', 'blocked', 'empty_response' => adminT($isChat ? 'insights.ai_query_invalid' : 'insights.ai_invalid_response'),
        default => adminT('insights.ai_unavailable'),
    };
}

if (! Authentication::hasAdminPermission($user, 'dashboard')) {
    adminInsightsJson(['message' => adminT('assistant.permission_denied')], 403);
}

$method = $_SERVER['REQUEST_METHOD'];
$isChat = $path === '/admin/insights/chat' && $method === 'POST';
$isInsights = $path === '/admin/insights' && $method === 'GET';
if (! $isChat && ! $isInsights) {
    adminInsightsJson(['message' => 'Not found.'], 404);
}

if ($isChat) {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (! is_string($token) || ! hash_equals($_SESSION['csrf'] ?? '', $token)) {
        adminInsightsJson(['message' => adminT('insights.chat_error')], 419);
    }
    $raw = file_get_contents('php://input');
    $body = is_string($raw) ? json_decode($raw, true) : null;
    if (! is_array($body)) {
        adminInsightsJson(['message' => adminT('insights.chat_error')], 422);
    }
    $question = $body['question'] ?? null;
    if (! is_string($question) || ! mb_check_encoding($question, 'UTF-8')
        || mb_strlen(trim(strip_tags($question)), 'UTF-8') < 3
        || mb_strlen($question, 'UTF-8') > 500) {
        adminInsightsJson(['message' => adminT('insights.chat_error')], 422);
    }
    $history = $body['history'] ?? [];
    if (! is_array($history) || count($history) > 10) {
        adminInsightsJson(['message' => adminT('insights.chat_error')], 422);
    }
    $cleanHistory = [];
    foreach ($history as $message) {
        if (! is_array($message)
            || ! in_array($message['role'] ?? null, ['user', 'assistant'], true)
            || ! is_string($message['content'] ?? null)
            || ! mb_check_encoding($message['content'], 'UTF-8')
            || mb_strlen($message['content'], 'UTF-8') > 500) {
            adminInsightsJson(['message' => adminT('insights.chat_error')], 422);
        }
        $cleanHistory[] = [
            'role' => $message['role'],
            'content' => trim(strip_tags($message['content'])),
        ];
    }
    $rangeInput = $body;
} else {
    $rangeInput = $_GET;
}

try {
    $range = adminInsightsDateRange($rangeInput);
} catch (DomainException $exception) {
    adminInsightsJson(['message' => adminT('insights.'.$exception->getMessage())], 422);
}

try {
    $db = database();
    adminInsightsRateLimit($db, (int) $user['id'], $isChat ? 'chat' : 'generate', $isChat ? 12 : 10);
    $dashboard = adminInsightsDashboardData($db, $range['from'], $range['to'], $locale);
    if ($isInsights) {
        $settings = require __DIR__.'/config.php';
        $assistant = new AdminInsightsAssistant(
            new GroqAiService($settings['chatbot']),
            static fn (string $key, array $parameters = []): string => adminT('insights.'.$key, $parameters),
        );
        set_time_limit(max((int) ini_get('max_execution_time'), (int) $settings['chatbot']['groq_timeout'] + 15));
        adminInsightsJson($assistant->generateInsights($dashboard));
    }

    $settings = require __DIR__.'/config.php';
    $assistant = new AdminInsightsAssistant(
        new GroqAiService($settings['chatbot']),
        static fn (string $key, array $parameters = []): string => adminT('insights.'.$key, $parameters),
    );
    set_time_limit(max((int) ini_get('max_execution_time'), (int) $settings['chatbot']['groq_timeout'] + 15));
    $dashboardForPeriod = static function (string $period) use ($db, $dashboard, $locale): array {
        if ($period === 'selected') {
            return $dashboard;
        }
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        if ($period === 'all_time') {
            $firstRecord = $db->query('SELECT MIN(created_at) FROM (
                SELECT MIN(created_at) AS created_at FROM users
                UNION ALL SELECT MIN(created_at) FROM consultation_requests
                UNION ALL SELECT MIN(created_at) FROM lawyers
            ) first_activity')->fetchColumn();
            $from = is_string($firstRecord) && $firstRecord !== ''
                ? new DateTimeImmutable(substr($firstRecord, 0, 10), new DateTimeZone('UTC'))
                : $today;

            return adminInsightsDashboardData($db, $from, $today, $locale);
        }
        [$from, $to] = match ($period) {
            'last_7_days' => [$today->modify('-6 days'), $today],
            'last_30_days' => [$today->modify('-29 days'), $today],
            'this_month' => [$today->modify('first day of this month'), $today],
            'previous_month' => [$today->modify('first day of previous month'), $today->modify('last day of previous month')],
            'year_to_date' => [$today->setDate((int) $today->format('Y'), 1, 1), $today],
            default => throw new UnsupportedAdminInsightsQuestion('unsupported_question'),
        };

        return adminInsightsDashboardData(
            $db,
            $from,
            $to,
            $locale,
        );
    };
    adminInsightsJson($assistant->answerQuestion(trim(strip_tags($question)), $cleanHistory, $dashboard, $dashboardForPeriod));
} catch (UnsupportedAdminInsightsQuestion $exception) {
    $key = $exception->getMessage() === 'specialization_required'
        ? 'insights.specialization_required'
        : 'insights.unsupported_question';
    adminInsightsJson(['message' => adminT($key)], 422);
} catch (GroqAiException $exception) {
    error_log('Administrator Groq insights failed ('.$exception->reason.').');
    adminInsightsJson(['message' => adminInsightsAiMessage($exception, $isChat)], 503);
} catch (PDOException $exception) {
    error_log('Administrator insights database failure (SQLSTATE '.$exception->getCode().').');
    adminInsightsJson(['message' => adminT('insights.ai_unavailable')], 503);
}

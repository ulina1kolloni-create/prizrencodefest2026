<?php

declare(strict_types=1);

$config = require dirname(__DIR__).'/config.php';
$database = $config['database'];
if ($database['host'] !== '127.0.0.1' || (string) $database['port'] !== '3306' || $database['name'] !== 'counsel_php') {
    throw new RuntimeException('Case assistant tests require the isolated local counsel_php database.');
}

$db = new PDO(
    'mysql:host='.$database['host'].';port='.$database['port'].';dbname='.$database['name'].';charset=utf8mb4',
    $database['username'],
    $database['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

require_once dirname(__DIR__).'/app/GroqAiService.php';
require_once dirname(__DIR__).'/app/CaseAssistant.php';

function caseAssistantCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function expectCaseAssistantValidationFailure(callable $action, string $message): void
{
    try {
        $action();
    } catch (GroqAiException $exception) {
        throw new RuntimeException('Unexpected Groq failure: '.$exception->reason);
    } catch (RuntimeException) {
        return;
    }

    throw new RuntimeException($message);
}

$createdTemporaryTables = [];
try {
    $db->exec('CREATE TEMPORARY TABLE specializations (
        name VARCHAR(255) NOT NULL PRIMARY KEY,
        description TEXT NULL
    )');
    $createdTemporaryTables[] = 'specializations';
    $db->exec("INSERT INTO specializations (name, description) VALUES ('Synthetic Civil Law', 'Fictional test specialization.')");

    $db->exec('CREATE TEMPORARY TABLE conversation_messages (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        consultation_request_id BIGINT UNSIGNED NOT NULL,
        sender_id BIGINT UNSIGNED NOT NULL,
        body TEXT NOT NULL,
        created_at DATETIME NOT NULL
    )');
    $createdTemporaryTables[] = 'conversation_messages';
    $message = $db->prepare('INSERT INTO conversation_messages
        (id, consultation_request_id, sender_id, body, created_at) VALUES (?, ?, ?, ?, ?)');
    $message->execute([
        930001,
        910001,
        920001,
        'Synthetic Client synthetic-client@example.invalid stated that work begins on 2026-03-01.',
        '2026-02-21 09:00:00',
    ]);

    $case = [
        'id' => 910001,
        'message' => 'Synthetic Client synthetic-client@example.invalid reports a fictional agreement starting on 2026-03-01.',
        'user_id' => 920001,
        'client_name' => 'Synthetic Client',
        'client_email' => 'synthetic-client@example.invalid',
        'status' => 'accepted',
        'created_at' => '2026-02-20 10:00:00',
        'appointment_at' => null,
    ];
    $lawyer = ['name' => 'Synthetic Test Lawyer', 'email' => 'synthetic-lawyer@example.invalid'];
    $valid = [
        'case_summary' => 'Marrëveshja fiktive parashikon fillimin e punës më 2026-03-01.',
        'main_issue' => 'Duhet verifikuar data e fillimit e shënuar në marrëveshje.',
        'confidence' => 'medium',
        'parties' => [],
        'timeline' => [],
        'important_dates' => [[
            'date' => '2026-03-01',
            'significance' => 'Data e fillimit e shënuar në mesazh.',
            'reference' => 'Mesazhi nr. 930001, 2026-02-21 09:00:00',
        ]],
        'potential_issues' => [],
        'missing_information' => [],
        'important_documents' => [],
        'suggested_next_steps' => [],
        'suggested_tasks' => [[
            'title' => 'Verifikoni datën e fillimit.',
            'reason' => 'Data është shënuar në mesazhin sintetik.',
            'due_date' => '2026-03-01',
            'reference' => 'Mesazhi nr. 930001, 2026-02-21 09:00:00',
        ]],
        'possible_specializations' => ['Synthetic Civil Law'],
    ];
    $captured = [];
    $transportResponse = [];
    $transport = static function (string $url, array $headers, string $body, int $timeout) use (&$captured, &$transportResponse): array {
        $captured = [
            'url' => $url,
            'headers' => $headers,
            'payload' => json_decode($body, true, 512, JSON_THROW_ON_ERROR),
            'timeout' => $timeout,
        ];

        return $transportResponse;
    };
    $ai = new GroqAiService([
        'groq_api_key' => 'synthetic-only-groq-test-key',
        'groq_model' => 'openai/gpt-oss-120b',
        'groq_timeout' => 45,
    ], $transport);
    $assistant = new CaseAssistant($db, [], $ai);

    $transportResponse = [
        'status' => 200,
        'errno' => 0,
        'body' => json_encode([
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => json_encode($valid, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
                'finish_reason' => 'stop',
            ]],
        ], JSON_THROW_ON_ERROR),
    ];
    $summary = $assistant->summarize($case, $lawyer);
    caseAssistantCheck($summary['case_summary'] === $valid['case_summary']
        && $summary['main_issue'] === $valid['main_issue']
        && $summary['confidence'] === 'medium'
        && $summary['possible_specializations'] === ['Synthetic Civil Law'],
        'A valid synthetic case summary was not normalized correctly.');
    caseAssistantCheck($captured['url'] === 'https://api.groq.com/openai/v1/chat/completions'
        && ($captured['payload']['model'] ?? null) === 'openai/gpt-oss-120b'
        && ($captured['payload']['max_completion_tokens'] ?? null) === 2048,
        'The case summary request used an unexpected endpoint, model, or output limit.');
    $schemaRequest = $captured['payload']['response_format'] ?? [];
    caseAssistantCheck(($schemaRequest['type'] ?? null) === 'json_schema'
        && ($schemaRequest['json_schema']['strict'] ?? null) === true
        && ($schemaRequest['json_schema']['schema']['additionalProperties'] ?? null) === false
        && $schemaRequest['json_schema']['schema']['required'] === array_keys($schemaRequest['json_schema']['schema']['properties']),
        'The case summary did not request strict schema-constrained output.');
    $requestText = json_encode($captured['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    caseAssistantCheck(! str_contains($requestText, 'synthetic-client@example.invalid')
        && ! str_contains($requestText, 'Synthetic Client')
        && ! str_contains($requestText, 'synthetic-lawyer@example.invalid')
        && ! str_contains($requestText, 'Synthetic Test Lawyer'),
        'The case summary request did not redact synthetic account identities.');
    caseAssistantCheck(! str_contains($requestText, 'synthetic-only-groq-test-key')
        && in_array('Authorization: Bearer synthetic-only-groq-test-key', $captured['headers'], true),
        'The test Groq key was not isolated to the server-side authorization header.');

    $transportResponse['body'] = json_encode([
        'choices' => [['message' => ['role' => 'assistant', 'content' => 'not-json'], 'finish_reason' => 'stop']],
    ], JSON_THROW_ON_ERROR);
    expectCaseAssistantValidationFailure(
        static fn (): array => $assistant->summarize($case, $lawyer),
        'Malformed AI output was accepted as a case summary.',
    );

    $incomplete = $valid;
    $incomplete['case_summary'] = '';
    $transportResponse['body'] = json_encode([
        'choices' => [['message' => ['role' => 'assistant', 'content' => json_encode($incomplete, JSON_THROW_ON_ERROR)], 'finish_reason' => 'stop']],
    ], JSON_THROW_ON_ERROR);
    expectCaseAssistantValidationFailure(
        static fn (): array => $assistant->summarize($case, $lawyer),
        'An incomplete AI summary was accepted.',
    );

    $transportResponse = [
        'status' => 400,
        'errno' => 0,
        'body' => '{"error":{"code":"JSON_VALIDATE_FAILED","message":"synthetic private provider detail"}}',
    ];
    try {
        $assistant->summarize($case, $lawyer);
        throw new RuntimeException('A failed Groq response was accepted as a case summary.');
    } catch (GroqAiException $exception) {
        caseAssistantCheck($exception->httpStatus === 400 && $exception->providerStatus === 'JSON_VALIDATE_FAILED'
            && ! str_contains($exception->getMessage(), 'synthetic private provider detail'),
            'Groq failure diagnostics were not retained safely.');
    }

    echo "Case assistant strict-schema, valid, malformed, incomplete, and provider-failure checks passed.\n";
} finally {
    foreach (array_reverse($createdTemporaryTables) as $table) {
        $db->exec('DROP TEMPORARY TABLE IF EXISTS `'.$table.'`');
    }
}

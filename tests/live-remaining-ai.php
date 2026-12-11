<?php

declare(strict_types=1);

$project = dirname(__DIR__);
$config = require $project.'/config.php';
$database = $config['database'];
if ($database['host'] !== '127.0.0.1' || (string) $database['port'] !== '3306' || $database['name'] !== 'counsel_php') {
    throw new RuntimeException('Live AI tests require the isolated local counsel_php database.');
}
if (! is_string($config['chatbot']['groq_api_key'] ?? null) || trim($config['chatbot']['groq_api_key']) === '') {
    fwrite(STDOUT, "BLOCKED: Groq API key is not configured; no live requests were made.\n");
    exit(2);
}

$db = new PDO(
    'mysql:host='.$database['host'].';port='.$database['port'].';dbname='.$database['name'].';charset=utf8mb4',
    $database['username'],
    $database['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

require_once $project.'/app/GroqAiService.php';
require_once $project.'/app/ProfileImprovementAssistant.php';
require_once $project.'/app/CaseAssistant.php';
require_once $project.'/app/AdminInsightsAssistant.php';
require_once $project.'/app/Authentication.php';
require_once $project.'/app/AdminAssistantService.php';

if (! function_exists('t')) {
    function t(string $key, array $parameters = []): string
    {
        return $key;
    }
}

function liveRemainingAiCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$ai = new GroqAiService($config['chatbot']);
$translation = static fn (string $key, array $parameters = []): string => $key;
$dashboard = [
    'filters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
    'metrics' => [
        'lawyers' => ['accounts' => 3, 'active_accounts' => 2, 'pending_applications' => 1],
        'clients' => ['total' => 4, 'active' => 3],
        'bookings' => ['total' => 5, 'pending' => 1, 'accepted' => 2, 'completed' => 1, 'cancelled' => 1],
        'growth' => [
            'registrations' => ['current' => 3, 'previous' => 2, 'direction' => 'up'],
            'bookings' => ['current' => 5, 'previous' => 4, 'direction' => 'up'],
        ],
        'period_registrations' => 3,
        'period_lawyer_registrations' => 1,
        'period_client_registrations' => 2,
        'period_active_clients' => 2,
        'lawyer_client_ratio' => 0.75,
    ],
    'top_requested' => [[
        'name' => 'Synthetic Civil Law',
        'requests' => 2,
        'available_lawyers' => 0,
    ]],
    'specializations' => [[
        'name' => 'Synthetic Civil Law',
        'lawyers' => 1,
        'available_lawyers' => 0,
        'requests' => 2,
    ]],
    'locations' => [['name' => 'Synthetic City', 'lawyers' => 1]],
];

$profile = [
    'name' => 'Synthetic Test Lawyer',
    'title' => 'Synthetic Legal Counsel',
    'biography' => 'Synthetic legal professional providing fictional contract and civil-law assistance for testing purposes.',
    'specialization' => 'Synthetic Civil Law',
    'specialization_description' => 'Synthetic description of fictional civil-law services for this integration test.',
    'years_experience' => 4,
    'education' => 'Synthetic law degree',
    'qualifications' => 'Synthetic qualification details',
    'languages' => json_encode(['English', 'Albanian'], JSON_THROW_ON_ERROR),
    'city' => 'Synthetic City',
    'services' => 'Synthetic contract review and civil consultation',
    'summary' => 'Synthetic profile introduction',
    'email' => 'synthetic-lawyer@example.invalid',
    'phone' => '0000000000',
];

$case = [
    'id' => 910001,
    'message' => 'Synthetic matter: a fictional agreement records a start date of 2026-03-01. No real client, lawyer, or organization is involved.',
    'user_id' => 920001,
    'client_name' => 'Synthetic Client',
    'client_email' => 'synthetic-client@example.invalid',
    'status' => 'accepted',
    'created_at' => '2026-02-20 10:00:00',
    'appointment_at' => null,
];
$lawyer = ['name' => 'Synthetic Test Lawyer', 'email' => 'synthetic-lawyer@example.invalid'];

$failed = 0;
$blocked = 0;
$providerUnavailable = false;
$only = in_array('--case-summary-only', $argv, true)
    ? 'Lawyer case assistant summary'
    : (in_array('--profile-writing-only', $argv, true) ? 'Lawyer profile assistant writing' : null);
$run = static function (string $label, callable $check) use (&$failed, &$blocked, &$providerUnavailable, $only): void {
    if ($only !== null && $label !== $only) {
        echo $label.": SKIPPED (targeted run)\n";
        return;
    }
    if ($providerUnavailable) {
        ++$blocked;
        echo $label.": BLOCKED (not attempted after a provider failure)\n";
        return;
    }

    try {
        $check();
        echo $label.": PASS\n";
    } catch (GroqAiException $exception) {
        $status = $exception->httpStatus;
        $providerStatus = $exception->providerStatus;
        $isBlocked = in_array($status, [0, 401, 403, 404, 429, 500, 502, 503, 504], true)
            || in_array($exception->reason, [
                'configuration_missing', 'configuration_invalid', 'model_unavailable',
                    'network', 'timeout', 'transport_unavailable', 'empty_response',
            ], true);
        if ($isBlocked) {
            ++$blocked;
        } else {
            ++$failed;
        }
        echo $label.': '.($isBlocked ? 'BLOCKED' : 'FAIL').' (Groq '.$exception->reason
            .($status === null ? '' : ', HTTP '.$status)
            .($providerStatus === null ? '' : ', provider code '.$providerStatus).")\n";
        if ($isBlocked) {
            $providerUnavailable = true;
        }
    } catch (Throwable $exception) {
        ++$failed;
        echo $label.': FAIL ('.get_class($exception).")\n";
    }
};

$createdTemporaryTables = [];
try {
    $db->exec('CREATE TEMPORARY TABLE users (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL,
        city VARCHAR(255) NULL,
        role VARCHAR(32) NOT NULL,
        is_active TINYINT NOT NULL,
        deleted_at DATETIME NULL,
        created_at DATETIME NOT NULL
    )');
    $createdTemporaryTables[] = 'users';
    $db->exec("INSERT INTO users VALUES
        (920101, 'Synthetic Admin Assistant Client', 'synthetic-admin-client@example.invalid', 'Synthetic City', 'client', 1, NULL, '2026-01-15 12:00:00')");

    $db->exec('CREATE TEMPORARY TABLE specializations (
        name VARCHAR(255) NOT NULL PRIMARY KEY,
        description TEXT NULL
    )');
    $createdTemporaryTables[] = 'specializations';
    $specializationInsert = $db->prepare('INSERT INTO specializations (name, description) VALUES (?, ?)');
    $specializationInsert->execute(['Synthetic Civil Law', 'Fictional test specialization.']);

    $db->exec('CREATE TEMPORARY TABLE conversation_messages (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        consultation_request_id BIGINT UNSIGNED NOT NULL,
        sender_id BIGINT UNSIGNED NOT NULL,
        body TEXT NOT NULL,
        created_at DATETIME NOT NULL
    )');
    $createdTemporaryTables[] = 'conversation_messages';
    $messageInsert = $db->prepare('INSERT INTO conversation_messages
        (id, consultation_request_id, sender_id, body, created_at) VALUES (?, ?, ?, ?, ?)');
    $messageInsert->execute([
        930001,
        $case['id'],
        $case['user_id'],
        'Synthetic client message: the fictional agreement states that work begins on 2026-03-01.',
        '2026-02-21 09:00:00',
    ]);

    $run('Lawyer profile assistant analysis', static function () use ($config, $profile): void {
        $result = (new ProfileImprovementAssistant($config['chatbot']))->analyze($profile, 'en');
        liveRemainingAiCheck(isset($result['score']['score'])
            && is_array($result['score']['sections'])
            && $result['score']['score'] >= 0
            && $result['score']['score'] <= 100,
            'Profile assistant analysis returned an invalid score structure.');
    });

    $run('Lawyer profile assistant writing', static function () use ($config, $profile): void {
        $result = (new ProfileImprovementAssistant($config['chatbot']))
            ->write($profile, 'summary', 'formal', null, 'en');
        liveRemainingAiCheck(trim($result) !== '' && mb_strlen($result, 'UTF-8') <= 300,
            'Profile assistant writing returned empty or oversized content.');
    });

    $run('Administrator AI insights', static function () use ($ai, $translation, $dashboard): void {
        $result = (new AdminInsightsAssistant($ai, $translation))->generateInsights($dashboard);
        liveRemainingAiCheck(is_array($result['insights'] ?? null)
            && is_array($result['recommendations'] ?? null)
            && count($result['insights']) <= 4
            && count($result['recommendations']) <= 3,
            'Administrator insight selection failed validation.');
    });

    $run('Administrator AI analytics chat', static function () use ($ai, $translation, $dashboard): void {
        $assistant = new AdminInsightsAssistant($ai, $translation);
        $result = $assistant->answerQuestion(
            'How many lawyers are in the Synthetic Civil Law specialization?',
            [],
            $dashboard,
            static fn (string $period): array => $dashboard,
        );
        liveRemainingAiCheck(is_string($result['answer'] ?? null)
            && trim($result['answer']) !== ''
            && in_array($result['intent'] ?? null, [
                'overview', 'lawyer_registrations', 'client_registrations', 'registrations_comparison',
                'bookings_comparison', 'active_lawyers', 'pending_applications', 'booking_summary',
                'specialization_lawyer_count', 'top_lawyer_specialization', 'top_requested_specialization',
                'least_lawyer_specializations', 'active_clients', 'client_activity', 'location_breakdown',
                'lawyer_client_ratio',
            ], true),
            'Administrator analytics chat returned an invalid answer.');
    });

    $run('Administrator assistant', static function () use ($db, $ai, $translation): void {
        $assistant = new AdminAssistantService($db, $ai, $translation, '');
        $admin = [
            'id' => 920201,
            'role' => 'admin',
            'is_active' => 1,
            'admin_permissions' => json_encode(['dashboard', 'clients'], JSON_THROW_ON_ERROR),
        ];
        $result = $assistant->ask('Show the number of registered synthetic clients.', $admin);
        liveRemainingAiCheck(is_string($result['answer'] ?? null)
            && ($result['table']['total'] ?? null) === 1,
            'Administrator assistant did not return the synthetic client aggregate.');
    });

    $run('Lawyer case assistant summary', static function () use ($db, $config, $case, $lawyer): void {
        $result = (new CaseAssistant($db, $config['chatbot']))->summarize($case, $lawyer);
        liveRemainingAiCheck(is_string($result['case_summary'] ?? null)
            && trim($result['case_summary']) !== ''
            && is_string($result['main_issue'] ?? null)
            && trim($result['main_issue']) !== ''
            && in_array($result['confidence'] ?? null, ['high', 'medium', 'low'], true),
            'Lawyer case assistant summary failed output validation.');
    });

    $run('Lawyer case assistant chat', static function () use ($db, $config, $case, $lawyer): void {
        $result = (new CaseAssistant($db, $config['chatbot']))
            ->answer($case, $lawyer, 'What start date is recorded in the synthetic agreement?', [], 'sq');
        liveRemainingAiCheck(trim($result) !== '' && mb_strlen($result, 'UTF-8') <= 5000,
            'Lawyer case assistant returned empty or oversized content.');
    });
} finally {
    foreach (array_reverse($createdTemporaryTables) as $table) {
        $db->exec('DROP TEMPORARY TABLE IF EXISTS `'.$table.'`');
    }
}

if ($only === null) {
    echo 'Live synthetic AI checks: '.(7 - $failed - $blocked).' passed, '.$failed.' failed, '.$blocked." blocked.\n";
} else {
    echo 'Targeted live synthetic AI check: '.(1 - $failed - $blocked).' passed, '.$failed.' failed, '.$blocked." blocked.\n";
}
exit($failed > 0 ? 1 : ($blocked > 0 ? 2 : 0));

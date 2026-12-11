<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Authentication.php';
require_once dirname(__DIR__).'/app/GroqAiService.php';
require_once dirname(__DIR__).'/app/AdminAssistantService.php';

function assistantServiceCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

if (($argv[1] ?? null) === '--contact-messages-permission') {
    $config = require dirname(__DIR__).'/config.php';
    if ($config['database']['host'] !== '127.0.0.1'
        || (string) $config['database']['port'] !== '3306'
        || $config['database']['name'] !== 'counsel_php') {
        throw new RuntimeException('Admin assistant permission tests require the isolated local counsel_php database.');
    }
    $database = $config['database'];
    $db = new PDO(
        'mysql:host='.$database['host'].';port='.$database['port'].';dbname='.$database['name'].';charset=utf8mb4',
        $database['username'],
        $database['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
    );
    $db->exec('CREATE TEMPORARY TABLE contact_messages (
        id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(255) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        status VARCHAR(32) NOT NULL,
        created_at DATETIME NOT NULL
    )');
    try {
        $db->exec("INSERT INTO contact_messages VALUES (1, 'Synthetic Sender', 'Synthetic Subject', 'new', '2026-01-01 00:00:00')");
        $transport = static fn (): array => [
            'status' => 200,
            'errno' => 0,
            'body' => json_encode([
                'choices' => [['message' => ['content' => '{"intent":"contact_messages"}']]],
            ], JSON_THROW_ON_ERROR),
        ];
        $assistant = new AdminAssistantService(
            $db,
            new GroqAiService(['groq_api_key' => 'synthetic-test-key', 'groq_model' => 'synthetic-model'], $transport),
            static fn (string $key, array $parameters = []): string => $key,
            '',
        );
        $admin = ['id' => 1, 'role' => 'admin', 'is_active' => 1,
            'admin_permissions' => json_encode(['dashboard', 'reports'], JSON_THROW_ON_ERROR)];
        try {
            $assistant->ask('Show contact messages', $admin);
            assistantServiceCheck(false, 'An admin without contact_messages permission accessed contact messages.');
        } catch (AdminAssistantException $exception) {
            assistantServiceCheck($exception->httpStatus === 403, 'Missing contact_messages permission returned the wrong status.');
        }
        $admin['admin_permissions'] = json_encode(['dashboard', 'contact_messages'], JSON_THROW_ON_ERROR);
        $result = $assistant->ask('Show contact messages', $admin);
        assistantServiceCheck(($result['table']['rows'][0]['cells'][0] ?? null) === 'Synthetic Sender'
            && ($result['table']['rows'][0]['cells'][1] ?? null) === 'Synthetic Subject',
            'An admin with contact_messages permission could not access contact message metadata.');
        echo "Admin assistant contact_messages permission checks passed.\n";
    } finally {
        $db->exec('DROP TEMPORARY TABLE IF EXISTS contact_messages');
    }
    exit(0);
}

$config = require dirname(__DIR__).'/config.php';
if ($config['database']['host'] !== '127.0.0.1'
    || (string) $config['database']['port'] !== '3306'
    || $config['database']['name'] !== 'counsel_php') {
    throw new RuntimeException('Admin assistant service tests require the isolated local counsel_php database.');
}
$database = $config['database'];
$db = new PDO(
    'mysql:host='.$database['host'].';port='.$database['port'].';dbname='.$database['name'].';charset=utf8mb4',
    $database['username'],
    $database['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

$suffix = bin2hex(random_bytes(10));
$adminEmail = 'assistant-service-'.$suffix.'@example.invalid';
$lawyerSlugs = ['assistant-service-one-'.$suffix, 'assistant-service-two-'.$suffix];
$adminId = null;
$lawyerIds = [];
$classificationQueue = [
    ['intent' => 'client_count'],
    ['intent' => 'approve_lawyer', 'id' => 0],
    ['intent' => 'reject_lawyer', 'id' => 0],
    ['intent' => 'delete_lawyer', 'id' => 0],
];
$_SESSION = [];
$adminTranslations = require dirname(__DIR__).'/lang/en/admin.php';
$translate = static function (string $key, array $parameters = []) use ($adminTranslations): string {
    $value = $adminTranslations['assistant'];
    foreach (explode('.', $key) as $part) {
        if (! is_array($value) || ! array_key_exists($part, $value)) {
            return $key;
        }
        $value = $value[$part];
    }

    return is_string($value)
        ? strtr($value, array_combine(
            array_map(static fn (string $name): string => ':'.$name, array_keys($parameters)),
            array_map(static fn (mixed $item): string => (string) $item, array_values($parameters)),
        ) ?: [])
        : $key;
};

try {
    $insertAdmin = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at)
        VALUES (?, ?, \'super_admin\', ?, 1, NOW(), NOW())');
    $insertAdmin->execute(['Synthetic Assistant Administrator', $adminEmail, password_hash(bin2hex(random_bytes(20)), PASSWORD_BCRYPT)]);
    $adminId = (int) $db->lastInsertId();
    $adminQuery = $db->prepare('SELECT id, role, is_active, admin_permissions FROM users WHERE id = ?');
    $adminQuery->execute([$adminId]);
    $admin = $adminQuery->fetch(PDO::FETCH_ASSOC);
    assistantServiceCheck(is_array($admin), 'Synthetic administrator fixture was unavailable.');

    $insertLawyer = $db->prepare('INSERT INTO lawyers
        (slug, name, specialization, city, languages, summary, biography, verification_status, account_status,
         is_demo, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, \'pending\', \'active\', 0, NOW(), NOW())');
    foreach ($lawyerSlugs as $index => $slug) {
        $insertLawyer->execute([
            $slug, 'Synthetic Assistant Lawyer '.($index + 1), 'Civil Disputes', 'Synthetic City',
            '[]', 'Synthetic summary', 'Synthetic biography',
        ]);
        $lawyerIds[] = (int) $db->lastInsertId();
        $classificationQueue[$index + 1]['id'] = $lawyerIds[$index];
    }
    $classificationQueue[3]['id'] = $lawyerIds[0];

    $transport = static function (string $url, array $headers, string $body, int $timeout) use (&$classificationQueue): array {
        $classification = array_shift($classificationQueue);

        return [
            'status' => 200,
            'errno' => 0,
            'body' => json_encode([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => json_encode($classification, JSON_THROW_ON_ERROR),
                    ],
                    'finish_reason' => 'stop',
                ]],
            ], JSON_THROW_ON_ERROR),
        ];
    };
    $assistant = new AdminAssistantService(
        $db,
        new GroqAiService([
            'groq_api_key' => 'synthetic-test-key',
            'groq_model' => 'openai/gpt-oss-120b',
        ], $transport),
        $translate,
        '',
    );

    $clientCount = $assistant->ask('How many client accounts are registered?', $admin);
    assistantServiceCheck(($clientCount['table']['columns'][0] ?? null) === 'Registered clients',
        'The client count result column was not translated.');

    $prepared = $assistant->ask('Approve lawyer application #'.$lawyerIds[0], $admin);
    $confirmationToken = $prepared['confirmation']['token'] ?? null;
    assistantServiceCheck(is_string($confirmationToken) && preg_match('/\A[a-f0-9]{48}\z/', $confirmationToken) === 1,
        'The assistant did not create a valid confirmation token.');
    assistantServiceCheck($prepared['confirmation']['summary'] === $prepared['answer'],
        'The assistant confirmation summary did not match the reviewed action.');
    $confirmed = $assistant->confirm($confirmationToken, $admin);
    assistantServiceCheck(str_contains($confirmed['message'], 'Confirmed action completed'),
        'The confirmed action did not return its success message.');
    $status = $db->prepare('SELECT verification_status FROM lawyers WHERE id = ?');
    $status->execute([$lawyerIds[0]]);
    assistantServiceCheck($status->fetchColumn() === 'approved', 'The confirmed approval was not persisted.');
    $audit = $db->prepare('SELECT COUNT(*) FROM admin_audit_logs
        WHERE admin_id = ? AND action = ? AND subject_type = ? AND subject_id = ?');
    $audit->execute([$adminId, 'lawyer_verification_approved', 'App\\Models\\Lawyer', $lawyerIds[0]]);
    assistantServiceCheck((int) $audit->fetchColumn() === 1, 'The confirmed action was not audited.');

    $stale = $assistant->ask('Reject lawyer application #'.$lawyerIds[1], $admin);
    $staleToken = $stale['confirmation']['token'];
    $db->prepare('UPDATE lawyers SET verification_status = \'rejected\' WHERE id = ?')->execute([$lawyerIds[1]]);
    try {
        $assistant->confirm($staleToken, $admin);
        assistantServiceCheck(false, 'The assistant applied a confirmation after the target record changed.');
    } catch (AdminAssistantException $exception) {
        assistantServiceCheck($exception->httpStatus === 409, 'A stale confirmation returned the wrong status.');
    }

    $discard = $assistant->ask('Deactivate lawyer profile #'.$lawyerIds[0], $admin);
    $discardToken = $discard['confirmation']['token'];
    $assistant->discard(null, true, $adminId);
    try {
        $assistant->confirm($discardToken, $admin);
        assistantServiceCheck(false, 'A discarded action could still be confirmed.');
    } catch (AdminAssistantException $exception) {
        assistantServiceCheck($exception->httpStatus === 410, 'A discarded action returned the wrong status.');
    }

    echo "Admin assistant confirmation, permission-safe action, audit, stale-record, and discard checks passed.\n";
} finally {
    if ($lawyerIds !== []) {
        $placeholders = implode(',', array_fill(0, count($lawyerIds), '?'));
        $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id IN ('.$placeholders.')');
        $delete->execute(array_merge(['App\\Models\\Lawyer'], $lawyerIds));
        $delete = $db->prepare('DELETE FROM admin_notifications WHERE subject_type = ? AND subject_id IN ('.$placeholders.')');
        $delete->execute(array_merge(['App\\Models\\Lawyer'], $lawyerIds));
        $delete = $db->prepare('DELETE FROM lawyers WHERE id IN ('.$placeholders.')');
        $delete->execute($lawyerIds);
    }
    if ($adminId !== null) {
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$adminId]);
    }
}

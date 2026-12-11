<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/GroqAiService.php';
require_once dirname(__DIR__).'/app/AdminInsightsAssistant.php';

function adminInsightsAiCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function adminInsightsAiTransport(array $content): Closure
{
    return static fn (): array => [
        'status' => 200,
        'errno' => 0,
        'body' => json_encode([
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => json_encode($content, JSON_THROW_ON_ERROR),
                ],
                'finish_reason' => 'stop',
            ]],
        ], JSON_THROW_ON_ERROR),
    ];
}

$dashboard = [
    'filters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
    'metrics' => [
        'lawyers' => ['accounts' => 4, 'active_accounts' => 3, 'pending_applications' => 2],
        'clients' => ['total' => 12, 'active' => 7],
        'bookings' => ['total' => 8, 'pending' => 2, 'accepted' => 3, 'completed' => 2, 'cancelled' => 1],
        'growth' => [
            'registrations' => ['direction' => 'up', 'current' => 5, 'previous' => 2],
            'bookings' => ['direction' => 'down', 'current' => 8, 'previous' => 10],
        ],
        'period_lawyer_registrations' => 3,
        'period_client_registrations' => 2,
        'period_active_clients' => 4,
        'lawyer_client_ratio' => 0.33,
    ],
    'top_requested' => [[
        'name' => 'Criminal Law',
        'requests' => 8,
        'available_lawyers' => 3,
        'lawyers' => 4,
    ]],
    'specializations' => [
        ['name' => 'Criminal Law', 'lawyers' => 4, 'available_lawyers' => 3, 'requests' => 8],
        ['name' => 'Civil Disputes', 'lawyers' => 2, 'available_lawyers' => 1, 'requests' => 0],
    ],
    'locations' => [['name' => 'Prishtina', 'lawyers' => 4]],
];
$translate = static function (string $key, array $parameters = []): string {
    $text = $key;
    foreach ($parameters as $name => $value) {
        $text .= ' '.$name.'='.$value;
    }

    return $text;
};
$config = ['groq_api_key' => 'unit-test-only-groq-key', 'groq_model' => 'openai/gpt-oss-120b'];
$insights = new AdminInsightsAssistant(
    new GroqAiService($config, adminInsightsAiTransport([
        'insight_ids' => ['top_requested', 'invented_claim', 'pending_applications', 'top_requested'],
        'recommendation_ids' => ['review_applications'],
    ])),
    $translate,
);
$selected = $insights->generateInsights($dashboard);
adminInsightsAiCheck(count($selected['insights']) === 2, 'AI-selected insight IDs were not restricted to known candidates.');
adminInsightsAiCheck($selected['insights'][0]['text'] === 'facts.top_requested name=Criminal Law count=8',
    'Insight text was not kept grounded in the database-derived candidate.');
adminInsightsAiCheck(! str_contains(json_encode($selected, JSON_THROW_ON_ERROR), 'invented_claim'),
    'An unsupported AI-generated claim was returned.');

$chat = new AdminInsightsAssistant(
    new GroqAiService($config, adminInsightsAiTransport([
        'intent' => 'specialization_lawyer_count',
        'period' => 'selected',
        'specialization' => 'Criminal Law',
    ])),
    $translate,
);
$answer = $chat->answerQuestion('How many Criminal Law lawyers are available?', [], $dashboard, static fn (): array => []);
adminInsightsAiCheck($answer['intent'] === 'specialization_lawyer_count' && $answer['period'] === 'selected',
    'Analytics intent or period classification was not validated.');
adminInsightsAiCheck(str_contains($answer['answer'], 'name=Criminal Law')
    && str_contains($answer['answer'], 'count=4')
    && str_contains($answer['answer'], 'available=3'),
    'Chat answer did not use the fixed dashboard aggregates.');

$unsupported = new AdminInsightsAssistant(
    new GroqAiService($config, adminInsightsAiTransport([
        'intent' => 'unsupported',
        'period' => 'selected',
        'specialization' => null,
    ])),
    $translate,
);
try {
    $unsupported->answerQuestion('Show lawyer data.', [], $dashboard, static fn (): array => []);
    throw new RuntimeException('An unsupported analytics period was accepted.');
} catch (UnsupportedAdminInsightsQuestion) {
}

$invalidClassification = new AdminInsightsAssistant(
    new GroqAiService($config, adminInsightsAiTransport([
        'intent' => 'specialization_lawyer_count',
        'period' => 'unsupported_period',
        'specialization' => 'Criminal Law',
    ])),
    $translate,
);
try {
    $invalidClassification->answerQuestion('Show lawyer data.', [], $dashboard, static fn (): array => []);
    throw new RuntimeException('An invalid AI period was accepted.');
} catch (GroqAiException $exception) {
    adminInsightsAiCheck($exception->reason === 'invalid_response', 'An invalid AI period was not reported safely.');
}

echo "Admin Groq insights tests passed.\n";

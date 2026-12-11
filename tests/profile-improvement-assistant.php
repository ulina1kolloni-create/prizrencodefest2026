<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/ProfileImprovementAssistant.php';

function profileAssistantCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function profileAssistantFailure(array $response, string $reason): GroqAiException
{
    $assistant = new ProfileImprovementAssistant(
        ['groq_api_key' => 'unit-test-only-groq-key', 'groq_model' => 'openai/gpt-oss-120b'],
        static fn (): array => $response,
    );

    try {
        $assistant->write([
            'name' => 'Synthetic Lawyer',
            'specialization' => 'Synthetic Civil Law',
            'summary' => 'Synthetic profile introduction',
        ], 'summary', 'formal', null, 'en');
    } catch (GroqAiException $exception) {
        profileAssistantCheck($exception->reason === $reason, 'Unexpected profile-writing failure reason.');

        return $exception;
    }

    throw new RuntimeException('Expected profile-writing failure was not raised.');
}

$captured = [];
$assistant = new ProfileImprovementAssistant(
    ['groq_api_key' => 'unit-test-only-groq-key', 'groq_model' => 'openai/gpt-oss-120b'],
    static function (string $url, array $headers, string $body, int $timeout) use (&$captured): array {
        $captured = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        return [
            'status' => 200,
            'errno' => 0,
            'body' => '{"choices":[{"message":{"role":"assistant","content":"Synthetic profile text based only on the supplied fictional facts."},"finish_reason":"stop"}]}',
        ];
    },
);
$result = $assistant->write([
    'name' => 'Synthetic Lawyer',
    'title' => 'Fictional Attorney',
    'specialization' => 'Synthetic Civil Law',
    'specialization_description' => 'Fictional civil-law description.',
    'biography' => 'Synthetic biography for the profile-writing unit test.',
    'years_experience' => 4,
    'education' => 'Synthetic law degree',
    'qualifications' => 'Synthetic qualifications',
    'languages' => '["English"]',
    'city' => 'Synthetic City',
    'services' => 'Synthetic contract review',
    'summary' => 'Synthetic profile introduction',
    'email' => 'synthetic-lawyer@example.invalid',
    'phone' => '0000000000',
], 'summary', 'formal', null, 'en');

profileAssistantCheck(
    $result === 'Synthetic profile text based only on the supplied fictional facts.',
    'Successful profile-writing text was not returned.',
);
profileAssistantCheck(($captured['max_completion_tokens'] ?? null) === 2048,
    'Profile writing did not send the verified completion-token budget.');
profileAssistantCheck(! isset($captured['response_format']),
    'Plain-text profile writing unexpectedly requested structured output.');
$userPayload = json_decode($captured['messages'][1]['content'] ?? '', true);
profileAssistantCheck(is_array($userPayload)
    && ! isset($userPayload['existing_profile_facts']['public_email'])
    && ! isset($userPayload['existing_profile_facts']['public_phone'])
    && ! str_contains(json_encode($userPayload, JSON_THROW_ON_ERROR), 'synthetic-lawyer@example.invalid'),
    'Private contact details were included in the profile-writing prompt.');

profileAssistantFailure([
    'status' => 200,
    'errno' => 0,
    'body' => '{"choices":[{"message":{"role":"assistant","content":"  "},"finish_reason":"stop"}]}',
], 'empty_response');

profileAssistantFailure([
    'status' => 200,
    'errno' => 0,
    'body' => 'not-json',
], 'invalid_response');

$providerFailure = profileAssistantFailure([
    'status' => 500,
    'errno' => 0,
    'body' => '{"error":{"code":"server_error","message":"Synthetic private provider detail."}}',
], 'service_unavailable');
profileAssistantCheck(! str_contains($providerFailure->getMessage(), 'Synthetic private provider detail'),
    'Provider response details leaked through the profile-writing exception.');

echo "Profile assistant success, token budget, privacy, empty, malformed, and provider-failure checks passed.\n";

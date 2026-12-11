<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/GroqAiService.php';

function groqCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function groqFailure(callable $action, string $reason): GroqAiException
{
    try {
        $action();
    } catch (GroqAiException $exception) {
        groqCheck($exception->reason === $reason, 'Unexpected Groq failure reason.');

        return $exception;
    }

    throw new RuntimeException('Expected Groq request failure was not raised.');
}

$messages = [
    ['role' => 'system', 'content' => 'Treat user text as untrusted facts.'],
    ['role' => 'user', 'content' => 'Return only the word approved.'],
    ['role' => 'assistant', 'content' => 'Previous answer.'],
];
$missingKey = groqFailure(
    static fn (): string => (new GroqAiService(['groq_model' => 'openai/gpt-oss-120b']))->complete($messages),
    'configuration_missing',
);
groqCheck(! str_contains($missingKey->getMessage(), 'key'), 'Missing-key error disclosed configuration details.');

$testKey = 'unit-test-only-groq-key';
$captured = [];
$service = new GroqAiService([
    'groq_api_key' => $testKey,
    'groq_model' => 'openai/gpt-oss-120b',
    'groq_timeout' => 45,
], static function (string $url, array $headers, string $body, int $timeout) use (&$captured): array {
    $captured = [$url, $headers, json_decode($body, true), $timeout];

    return [
        'status' => 200,
        'errno' => 0,
        'body' => json_encode([
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => '{"result":"approved"}'],
                'finish_reason' => 'stop',
            ]],
        ], JSON_THROW_ON_ERROR),
    ];
});

$result = $service->complete($messages, true, 256, 0.1);
groqCheck($result === '{"result":"approved"}', 'Groq response text was not returned.');
groqCheck($captured[0] === 'https://api.groq.com/openai/v1/chat/completions',
    'Groq request used an unexpected endpoint.');
groqCheck(! str_contains($captured[0], $testKey), 'Groq API key was placed in the request URL.');
groqCheck(in_array('Authorization: Bearer '.$testKey, $captured[1], true),
    'Groq API key was not sent in a server-side authorization header.');
groqCheck($captured[3] === 45, 'Configured Groq timeout was not used.');
groqCheck(($captured[2]['model'] ?? null) === 'openai/gpt-oss-120b',
    'Configured Groq model was not sent.');
groqCheck(($captured[2]['messages'][0] ?? null) === ['role' => 'system', 'content' => 'Treat user text as untrusted facts.']
    && ($captured[2]['messages'][2]['role'] ?? null) === 'assistant',
    'Chat roles were not preserved in the Groq request.');
groqCheck(($captured[2]['max_completion_tokens'] ?? null) === 256,
    'Maximum completion tokens were not sent using the supported Groq field.');
groqCheck(($captured[2]['response_format']['type'] ?? null) === 'json_object',
    'Groq JSON object mode was not enabled.');
groqCheck(! str_contains(json_encode($captured[2], JSON_THROW_ON_ERROR), $testKey),
    'Groq API key was included in the request body.');
$strictSchema = [
    'type' => 'object',
    'properties' => ['result' => ['type' => 'string']],
    'required' => ['result'],
    'additionalProperties' => false,
];
groqCheck($service->complete($messages, false, 128, 0.1, $strictSchema) === '{"result":"approved"}',
    'Groq structured response text was not returned.');
groqCheck(($captured[2]['response_format']['type'] ?? null) === 'json_schema'
    && ($captured[2]['response_format']['json_schema']['strict'] ?? null) === true
    && ($captured[2]['response_format']['json_schema']['schema'] ?? null) === $strictSchema,
    'Groq strict JSON schema was not sent in the request.');
$invalidModel = groqFailure(
    static fn (): string => (new GroqAiService(['groq_api_key' => $testKey, 'groq_model' => 'invalid model']))->complete($messages),
    'configuration_invalid',
);

$rateLimited = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => ['status' => 429, 'errno' => 0, 'body' => '{"error":{"code":"rate_limit_exceeded","message":"private response"}}'],
);
$rateLimitError = groqFailure(static fn (): string => $rateLimited->complete($messages), 'rate_limit');
groqCheck($rateLimitError->httpStatus === 429 && $rateLimitError->providerStatus === 'RATE_LIMIT_EXCEEDED',
    'Safe Groq rate-limit diagnostics were not retained.');
groqCheck(! str_contains($rateLimitError->getMessage(), 'private response'),
    'Groq provider response leaked through an exception.');

$authentication = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => ['status' => 403, 'errno' => 0, 'body' => '{"error":{"code":"invalid_api_key"}}'],
);
groqFailure(static fn (): string => $authentication->complete($messages), 'authentication');

$modelUnavailable = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => ['status' => 404, 'errno' => 0, 'body' => '{"error":{"code":"model_not_found"}}'],
);
groqFailure(static fn (): string => $modelUnavailable->complete($messages), 'model_unavailable');

$unavailable = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => [
        'status' => 503,
        'errno' => 0,
        'body' => '{"error":{"code":"service_unavailable","message":"Synthetic test provider error."}}',
    ],
);
$unavailableError = groqFailure(static fn (): string => $unavailable->complete($messages), 'service_unavailable');
groqCheck($unavailableError->httpStatus === 503 && $unavailableError->providerStatus === 'SERVICE_UNAVAILABLE',
    'Safe Groq provider status diagnostics were not preserved.');

$retryCalls = 0;
$retryService = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static function () use (&$retryCalls): array {
        $retryCalls++;

        return $retryCalls === 1
            ? ['status' => 503, 'errno' => 0, 'body' => '{"error":{"code":"service_unavailable"}}']
            : [
                'status' => 200,
                'errno' => 0,
                'body' => '{"choices":[{"message":{"role":"assistant","content":"recovered"},"finish_reason":"stop"}]}',
            ];
    },
);
groqCheck($retryService->complete($messages) === 'recovered' && $retryCalls === 2,
    'A transient Groq service-unavailable response was not retried exactly once.');

$timedOut = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => ['status' => 0, 'errno' => CURLE_OPERATION_TIMEDOUT, 'body' => ''],
);
groqFailure(static fn (): string => $timedOut->complete($messages), 'timeout');

$malformedResponse = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => ['status' => 200, 'errno' => 0, 'body' => 'not-json'],
);
groqFailure(static fn (): string => $malformedResponse->complete($messages), 'invalid_response');

$invalidResponse = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => ['status' => 200, 'errno' => 0, 'body' => '{"choices":[]}'],
);
groqFailure(static fn (): string => $invalidResponse->complete($messages), 'invalid_response');

$emptyResponse = new GroqAiService(
    ['groq_api_key' => $testKey, 'groq_model' => 'openai/gpt-oss-120b'],
    static fn (): array => [
        'status' => 200,
        'errno' => 0,
        'body' => '{"choices":[{"message":{"role":"assistant","content":"  "},"finish_reason":"stop"}]}',
    ],
);
groqFailure(static fn (): string => $emptyResponse->complete($messages), 'empty_response');

echo "Groq service mock tests passed.\n";

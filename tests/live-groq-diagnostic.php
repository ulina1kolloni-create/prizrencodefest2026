<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/GroqAiService.php';

$settings = require dirname(__DIR__).'/config.php';
$groq = $settings['chatbot'];
if (! is_string($groq['groq_api_key'] ?? null) || trim($groq['groq_api_key']) === '') {
    echo "SKIPPED: Groq API key is not configured.\n";
    exit(0);
}

$model = is_string($groq['groq_model'] ?? null) ? $groq['groq_model'] : '';
echo 'Groq key configured (value hidden); model: '.$model."\n";

$handle = curl_init('https://api.groq.com/openai/v1/models');
curl_setopt_array($handle, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Authorization: Bearer '.$groq['groq_api_key'],
    ],
]);
$modelsBody = curl_exec($handle);
$modelsStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
curl_close($handle);

$available = false;
if (is_string($modelsBody)) {
    $modelsResponse = json_decode($modelsBody, true);
    if ($modelsStatus >= 200 && $modelsStatus < 300 && is_array($modelsResponse['data'] ?? null)) {
        foreach ($modelsResponse['data'] as $candidate) {
            if (($candidate['id'] ?? null) === $model) {
                $available = true;
                break;
            }
        }
        echo 'Groq model-list HTTP '.$modelsStatus.'; configured model available: '.($available ? 'yes' : 'no')."\n";
    } else {
        echo 'Groq model-list HTTP '.$modelsStatus."\n";
    }
} else {
    echo "Groq model-list request failed before receiving an HTTP response.\n";
}
if (! $available) {
    exit(1);
}

try {
    $service = new GroqAiService($groq);
    $result = $service->complete([
        ['role' => 'system', 'content' => 'Return only valid JSON with the field "status" set to "ok".'],
        ['role' => 'user', 'content' => 'This is a synthetic API connectivity check.'],
    ], true, 128, 0.1);
    if (! is_array(json_decode($result, true))) {
        echo "Groq returned a non-JSON text response.\n";
        exit(1);
    }
    echo "Groq chat-completion request succeeded (response content omitted).\n";
} catch (GroqAiException $exception) {
    $status = $exception->httpStatus === null ? '' : ' HTTP '.$exception->httpStatus;
    $providerStatus = $exception->providerStatus === null ? '' : ' '.$exception->providerStatus;
    echo 'Groq request failed: '.$exception->reason.$status.$providerStatus."\n";
    exit(1);
}

<?php

declare(strict_types=1);

final class GroqAiException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
        ?Throwable $previous = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $providerStatus = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

final class GroqAiService
{
    private const API_URL = 'https://api.groq.com/openai/v1/chat/completions';
    private const MAX_MESSAGES = 32;
    private const MAX_INPUT_LENGTH = 100000;

    private readonly string $apiKey;
    private readonly string $model;
    private readonly int $timeout;
    private readonly Closure $transport;

    public function __construct(array $config, ?Closure $transport = null)
    {
        $this->apiKey = is_string($config['groq_api_key'] ?? null) ? trim($config['groq_api_key']) : '';
        $this->model = is_string($config['groq_model'] ?? null) ? trim($config['groq_model']) : '';
        $this->timeout = max(1, min(180, (int) ($config['groq_timeout'] ?? 60)));
        $this->transport = $transport ?? $this->curlTransport(...);
        if (strpbrk($this->apiKey, "\r\n") !== false) {
            throw new GroqAiException('configuration_invalid', 'Groq API key configuration is invalid.');
        }
    }

    public function complete(
        array $messages,
        bool $json = false,
        int $maxOutputTokens = 1024,
        float $temperature = 0.2,
        ?array $jsonSchema = null,
    ): string
    {
        if ($this->apiKey === '') {
            throw new GroqAiException('configuration_missing', 'Groq API is not configured.');
        }
        if (preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,80}(?:\/[a-zA-Z0-9][a-zA-Z0-9._-]{0,80})?\z/', $this->model) !== 1) {
            throw new GroqAiException('configuration_invalid', 'Groq model configuration is invalid.');
        }
        if ($messages === [] || count($messages) > self::MAX_MESSAGES || $maxOutputTokens < 1 || $maxOutputTokens > 8192) {
            throw new GroqAiException('invalid_request', 'The Groq request is invalid.');
        }

        $contents = [];
        $totalLength = 0;
        foreach ($messages as $message) {
            if (! is_array($message)
                || ! in_array($message['role'] ?? null, ['system', 'user', 'assistant'], true)
                || ! is_string($message['content'] ?? null)
                || ! mb_check_encoding($message['content'], 'UTF-8')) {
                throw new GroqAiException('invalid_request', 'The Groq request is invalid.');
            }
            $content = trim($message['content']);
            if ($content === '') {
                continue;
            }
            $totalLength += mb_strlen($content, 'UTF-8');
            if ($totalLength > self::MAX_INPUT_LENGTH) {
                throw new GroqAiException('invalid_request', 'The Groq request is too large.');
            }
            $contents[] = ['role' => $message['role'], 'content' => $content];
        }
        if (! array_filter($contents, static fn (array $message): bool => $message['role'] !== 'system')) {
            throw new GroqAiException('invalid_request', 'The Groq request is invalid.');
        }

        $payload = [
            'model' => $this->model,
            'messages' => $contents,
            'temperature' => max(0, min(2, $temperature)),
            'max_completion_tokens' => $maxOutputTokens,
        ];
        if ($jsonSchema !== null) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'structured_response',
                    'strict' => true,
                    'schema' => $jsonSchema,
                ],
            ];
        } elseif ($json) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $decoded = $this->requestJson($payload);
        $choice = $decoded['choices'][0] ?? null;
        if (! is_array($choice)) {
            throw new GroqAiException('invalid_response', 'Groq returned an invalid response.');
        }
        $message = $choice['message'] ?? null;
        if (! is_array($message) || is_string($message['refusal'] ?? null)) {
            throw new GroqAiException('blocked', 'Groq could not return a response.');
        }
        $text = $message['content'] ?? null;
        if (! is_string($text)) {
            throw new GroqAiException('invalid_response', 'Groq returned an invalid response.');
        }
        if (trim($text) === '') {
            throw new GroqAiException('empty_response', 'Groq returned an empty response.');
        }

        return trim($text);
    }

    private function requestJson(array $payload): array
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new GroqAiException('invalid_request', 'The Groq request could not be encoded.', previous: $exception);
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer '.$this->apiKey,
        ];
        $response = ($this->transport)(self::API_URL, $headers, $body, $this->timeout);
        if ((int) ($response['status'] ?? 0) === 503 && (int) ($response['errno'] ?? 0) === 0) {
            usleep(500000);
            $response = ($this->transport)(self::API_URL, $headers, $body, $this->timeout);
        }
        $status = (int) ($response['status'] ?? 0);
        $errno = (int) ($response['errno'] ?? 0);
        $responseBody = $response['body'] ?? null;

        if ($errno !== 0 || $status < 200 || $status >= 300 || ! is_string($responseBody)) {
            throw $this->httpException($status, $errno, $this->providerStatus($responseBody));
        }

        $decoded = json_decode($responseBody, true);
        if (! is_array($decoded)) {
            throw new GroqAiException('invalid_response', 'Groq returned an invalid response.');
        }

        return $decoded;
    }

    private function providerStatus(mixed $responseBody): ?string
    {
        if (! is_string($responseBody)) {
            return null;
        }
        $failure = json_decode($responseBody, true);
        $status = is_array($failure)
            ? ($failure['error']['code'] ?? $failure['error']['type'] ?? null)
            : null;
        if (! is_string($status)) {
            return null;
        }
        $status = strtoupper($status);

        return preg_match('/\A[A-Z0-9_.-]{1,60}\z/', $status) === 1 ? $status : null;
    }

    private function curlTransport(string $url, array $headers, string $body, int $timeout): array
    {
        if (! function_exists('curl_init')) {
            throw new GroqAiException('transport_unavailable', 'The cURL extension is required for Groq.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new GroqAiException('transport_unavailable', 'The Groq request could not be initialized.');
        }
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $responseBody = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($handle);
        curl_close($handle);

        return [
            'status' => $status,
            'body' => is_string($responseBody) ? $responseBody : '',
            'errno' => $errno,
        ];
    }

    private function httpException(int $status, int $errno, ?string $providerStatus): GroqAiException
    {
        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            return new GroqAiException('timeout', 'Groq request timed out.', httpStatus: $status, providerStatus: $providerStatus);
        }
        if ($status === 401 || $status === 403) {
            return new GroqAiException('authentication', 'Groq API authentication failed.', httpStatus: $status, providerStatus: $providerStatus);
        }
        if ($status === 404) {
            return new GroqAiException('model_unavailable', 'The configured Groq model is unavailable.', httpStatus: $status, providerStatus: $providerStatus);
        }
        if ($status === 429) {
            return new GroqAiException('rate_limit', 'Groq rate limit or quota was reached.', httpStatus: $status, providerStatus: $providerStatus);
        }
        if ($status >= 500) {
            return new GroqAiException('service_unavailable', 'Groq is temporarily unavailable.', httpStatus: $status, providerStatus: $providerStatus);
        }

        return new GroqAiException(
            $status === 0 ? 'network' : 'request_failed',
            $status === 0 ? 'Groq could not be reached.' : 'Groq rejected the request.',
            httpStatus: $status,
            providerStatus: $providerStatus,
        );
    }
}

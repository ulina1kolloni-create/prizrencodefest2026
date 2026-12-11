<?php

$localConfigPath = __DIR__.'/config.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
if (! is_array($localConfig)) {
    throw new UnexpectedValueException('Local configuration must return an array.');
}
$localChatbot = $localConfig['chatbot'] ?? [];
if (! is_array($localChatbot)) {
    throw new UnexpectedValueException('Local chatbot configuration must be an array.');
}
$setting = static function (string $environment, string $key, string $default = '') use ($localChatbot): string {
    $value = getenv($environment);
    if ($value !== false && $value !== '') {
        return $value;
    }

    return is_string($localChatbot[$key] ?? null) ? $localChatbot[$key] : $default;
};
$groqApiKey = getenv('GROQ_API_KEY');
if ($groqApiKey === false || $groqApiKey === '') {
    $envFile = __DIR__.'/.env';
    if (is_file($envFile) && is_readable($envFile)) {
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('/^\s*GROQ_API_KEY\s*=\s*(.*?)\s*$/', $line, $match) === 1) {
                $groqApiKey = trim($match[1], " \t\n\r\0\x0B\"'");
                break;
            }
        }
    }
}

return [
    'database' => [
        'host' => getenv('COUNSEL_DB_HOST') !== false ? getenv('COUNSEL_DB_HOST') : '127.0.0.1',
        'port' => getenv('COUNSEL_DB_PORT') !== false ? getenv('COUNSEL_DB_PORT') : '3306',
        'name' => getenv('COUNSEL_DB_NAME') !== false ? getenv('COUNSEL_DB_NAME') : 'counsel_php',
        'username' => getenv('COUNSEL_DB_USERNAME') !== false ? getenv('COUNSEL_DB_USERNAME') : 'root',
        'password' => getenv('COUNSEL_DB_PASSWORD') !== false ? getenv('COUNSEL_DB_PASSWORD') : '',
    ],
    'mail' => [
        'username' => getenv('COUNSEL_MAIL_USERNAME') ?: '',
        'password' => getenv('COUNSEL_MAIL_PASSWORD') ?: '',
        'to' => getenv('COUNSEL_MAIL_TO') ?: '',
    ],
    'chatbot' => [
        'groq_api_key' => is_string($groqApiKey) ? trim($groqApiKey) : '',
        'groq_model' => $setting('GROQ_MODEL', 'groq_model', 'openai/gpt-oss-120b'),
        'groq_timeout' => (int) $setting('GROQ_TIMEOUT', 'groq_timeout', '90'),
    ],
];

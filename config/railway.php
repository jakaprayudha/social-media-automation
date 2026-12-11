<?php
declare(strict_types=1);

// Configuration for the Docker/Railway image. Every secret comes from Railway Variables; nothing sensitive lives here.
$env = static function (string $name, string $default = ''): string {
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
};

$domain = $env('RAILWAY_PUBLIC_DOMAIN');
$baseUrl = $env('APP_URL', $domain !== '' ? 'https://' . $domain : '');

return [
    'environment' => $env('APP_ENV', 'production'),
    'base_url' => $baseUrl,
    'app_key' => $env('APP_KEY'),
    'storage_path' => $env('STORAGE_PATH', '/data'),
    'session_idle_seconds' => (int) $env('SESSION_IDLE_SECONDS', '1800'),
    'session_lifetime_seconds' => (int) $env('SESSION_LIFETIME_SECONDS', '28800'),
    'reset_lifetime_seconds' => (int) $env('RESET_LIFETIME_SECONDS', '1800'),
    'ai' => [
        'provider' => 'gemini',
        'api_key' => $env('GEMINI_API_KEY'),
        'model' => $env('GEMINI_MODEL', 'gemini-3.8-flash'),
        'image_model' => $env('GEMINI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
        'timeout_seconds' => (int) $env('GEMINI_TIMEOUT_SECONDS', '60'),
    ],
    'mail' => [
        'transport' => 'smtp',
        'from_address' => $env('MAIL_FROM_ADDRESS'),
        'from_name' => $env('MAIL_FROM_NAME', 'Postora'),
        'host' => $env('MAIL_HOST'),
        'port' => (int) $env('MAIL_PORT', '587'),
        'encryption' => $env('MAIL_ENCRYPTION', 'starttls'),
        'username' => $env('MAIL_USERNAME'),
        'password' => $env('MAIL_PASSWORD'),
        'timeout_seconds' => (int) $env('MAIL_TIMEOUT_SECONDS', '15'),
        'dev_show_reset_link' => false,
    ],
];

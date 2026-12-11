<?php
declare(strict_types=1);

// Copy to local.php outside the public document root. Never commit local.php.
return [
    'environment' => 'production', // development, testing, production
    'base_url' => 'https://social.example.com',
    'app_key' => '', // Generate with: php bin/console.php key:generate
    'storage_path' => dirname(__DIR__) . '/var',
    'session_idle_seconds' => 1800,
    'session_lifetime_seconds' => 28800,
    'reset_lifetime_seconds' => 1800,
    'ai' => [
        'provider' => 'gemini',
        'api_key' => getenv('GEMINI_API_KEY') ?: '',
        'model' => getenv('GEMINI_MODEL') ?: 'gemini-3.8-flash',
        'timeout_seconds' => 60,
        'image_model' => 'gemini-2.5-flash-image',
    ],
    'mail' => [
        'transport' => 'smtp', // file is allowed only in development
        'from_address' => '',
        'from_name' => 'Postora',
        'host' => '',
        'port' => 587,
        'encryption' => 'starttls', // starttls or tls; no plaintext SMTP
        'username' => '',
        'password' => '',
        'timeout_seconds' => 15,
        // Development + file transport only: show the reset link on the forgot page instead of needing an inbox.
        'dev_show_reset_link' => false,
    ],
];

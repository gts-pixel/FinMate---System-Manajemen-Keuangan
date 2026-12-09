<?php

$getEnvValue = require __DIR__ . '/env.php';

return [
    'host' => $getEnvValue('SMTP_HOST', 'smtp.gmail.com'),
    'port' => $getEnvValue('SMTP_PORT', '587'),
    'username' => $getEnvValue('SMTP_USERNAME'),
    'password' => $getEnvValue('SMTP_PASSWORD'),
    'from_address' => $getEnvValue('SMTP_FROM_ADDRESS', $getEnvValue('SMTP_USERNAME')),
    'from_name' => $getEnvValue('SMTP_FROM_NAME', 'FinMate'),
    'app_base_url' => $getEnvValue('APP_BASE_URL'),
];

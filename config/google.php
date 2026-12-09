<?php

$getEnvValue = require __DIR__ . '/env.php';

return [
    'client_id'     => $getEnvValue('GOOGLE_CLIENT_ID'),
    'client_secret' => $getEnvValue('GOOGLE_CLIENT_SECRET'),
    'redirect_uri'  => $getEnvValue('GOOGLE_REDIRECT_URI'),
];

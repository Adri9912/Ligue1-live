<?php

$appUrl = rtrim((string) env('APP_URL', ''), '/');
$origin = '';
if ($appUrl !== '' && ($parts = parse_url($appUrl)) && ! empty($parts['scheme']) && ! empty($parts['host'])) {
    $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
}

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $origin !== '' ? [$origin] : [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];

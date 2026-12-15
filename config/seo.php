<?php

return [
    'canonical_host_redirect' => filter_var(env('CANONICAL_HOST_REDIRECT', false), FILTER_VALIDATE_BOOL),
    'google_site_verification' => trim((string) env('GOOGLE_SITE_VERIFICATION', '')),
];

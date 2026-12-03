<?php

/*
 * WebinaStudio licence issuer (P2-T2). Signing happens only on this server.
 * The private key lives in a 0600 file outside the web root and outside git;
 * it is never returned by any endpoint, command or log line.
 */
return [
    'enabled' => (bool) env('STUDIO_LICENSE_ISSUER_ENABLED', true),
    // JSON key file written by `php artisan studio-license:keygen` (mode 0600).
    'key_file' => env('STUDIO_LICENSE_SIGNING_KEY_FILE', storage_path('app/private/studio-license/ed25519-signing-key.json')),
    // Operator bearer token (WEBINA_LICENSE_API_TOKEN on the WebinaStudio side).
    // Either the env value or a 0600 file created by keygen --token.
    'api_token' => env('STUDIO_LICENSE_API_TOKEN', ''),
    'api_token_file' => env('STUDIO_LICENSE_API_TOKEN_FILE', storage_path('app/private/studio-license/api-token')),
    'default_term_days' => (int) env('STUDIO_LICENSE_DEFAULT_TERM_DAYS', 30),
    'max_term_days' => (int) env('STUDIO_LICENSE_MAX_TERM_DAYS', 400),
    'webhook_timeout' => (int) env('STUDIO_LICENSE_WEBHOOK_TIMEOUT', 5),
    'signed_prefix' => "WebinaStudio:license:v1\n",
];

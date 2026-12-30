<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
    'allowed_origins' => [env('FRONTEND_URL', 'http://localhost:3000')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'Idempotency-Key', 'X-Request-ID'],
    'exposed_headers' => ['Retry-After', 'Content-Disposition'],
    'max_age' => 0,
    // The API reads no cookies, so browsers need not send any.
    'supports_credentials' => false,
];

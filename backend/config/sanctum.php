<?php

/*
 * Bearer tokens only: the API never authenticates by cookie, so it needs no
 * CSRF protection and no list of "stateful" domains. See AUTHENTICATION_GUIDE.md.
 */
return [
    'stateful' => [],

    // Empty: do not fall back to a session guard when there is no bearer token.
    'guard' => [],

    // Minutes until a token stops working, counted from sign-in.
    'expiration' => (int) env('SANCTUM_EXPIRATION', 480) ?: 480,

    // Lets secret scanners recognize a leaked token.
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'nexora_'),
];

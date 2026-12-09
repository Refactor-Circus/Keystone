<?php

declare(strict_types=1);

/*
 * A package config file that follows the suite pattern, for
 * Testing\ConfigShape. The package's own sections come first.
 */
return [
    'tables' => ['widgets' => 'acme_widgets'],

    'routes' => [
        'enabled' => filter_var(env('ACME_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'acme',
        'middleware' => ['api', 'auth:api', 'throttle:api'],
    ],

    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('ACME_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/acme',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('ACME_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'acme',
        ],
    ],

    'authorization' => [
        'enabled' => filter_var(env('ACME_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'policies' => [],

    'audit' => [
        'enabled' => filter_var(env('ACME_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'cortex' => [
        'enabled' => filter_var(env('ACME_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'server' => 'acme',
        'tools' => null,
    ],
];

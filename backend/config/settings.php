<?php

declare(strict_types=1);

use Neucore\Application;
use Neucore\Container;

return [

    'env_var_defaults' => [
        'NEUCORE_USER_AGENT'                => NEUCORE_NAME . '/' . NEUCORE_VERSION
                                               . ' (https://github.com/tkhamez/neucore)',
        'NEUCORE_LOG_PATH'                  => Application::ROOT_DIR . '/var/logs',
        'NEUCORE_LOG_ROTATION'              => 'weekly',
        'NEUCORE_LOG_FORMAT'                => 'multiline',
        'NEUCORE_CACHE_DIR'                 => Application::ROOT_DIR . '/var/cache',
        'NEUCORE_SESSION_SECURE'            => '1',
        'NEUCORE_SESSION_SAME_SITE'         => 'Strict',
        'NEUCORE_ERROR_REPORTING'           => (string)(E_ALL & ~E_DEPRECATED),
        'NEUCORE_RATE_LIMIT_STORAGE'        => Container::STORAGE_APC,
        'NEUCORE_RATE_LIMIT_MAX'            => '0',
        'NEUCORE_RATE_LIMIT_TIME'           => '0',
        'NEUCORE_USE_MAIL_TOKEN_FOR_UNAUTHENTICATED_REQUESTS' => '0',
        'NEUCORE_TOKEN_ENCRYPTION_ENABLED'  => '1',
        'NEUCORE_ESI_HEADER_STORAGE'        => Container::STORAGE_DATABASE,
        'NEUCORE_TRUSTED_PROXIES'           => '',
        'NEUCORE_MEMCACHED_CONNECT_TIMEOUT' => '200',
        'NEUCORE_MEMCACHED_POLL_TIMEOUT'    => '500',
        'NEUCORE_HTTP_CONNECT_TIMEOUT'      => '5',
        'NEUCORE_HTTP_TIMEOUT'              => '30',
    ],

    'monolog' => [
        'path'     => '${NEUCORE_LOG_PATH}',
        'rotation' => '${NEUCORE_LOG_ROTATION}',
        'format'   => '${NEUCORE_LOG_FORMAT}',
    ],

    'doctrine' => [
        'meta' => [
            'entity_paths' => [
                Application::ROOT_DIR . '/src/Entity'
            ],
            'dev_mode' => false,
            'proxy_dir' =>  '${NEUCORE_CACHE_DIR}/proxies'
        ],
        'connection' => [
            'url' => '${NEUCORE_DATABASE_URL}'
        ],
        'driver_options' => [
            'mysql_ssl_ca'             => '${NEUCORE_MYSQL_SSL_CA}',
            'mysql_verify_server_cert' => '${NEUCORE_MYSQL_VERIFY_SERVER_CERT}',
        ],
    ],

    'memcached' => [
        'server' => '${NEUCORE_MEMCACHED_SERVER}',
        'connect_timeout' => '${NEUCORE_MEMCACHED_CONNECT_TIMEOUT}',
        'poll_timeout' => '${NEUCORE_MEMCACHED_POLL_TIMEOUT}',
    ],

    'error_reporting' => '${NEUCORE_ERROR_REPORTING}',

    'repository' => 'https://github.com/tkhamez/neucore',

    'CORS' => [
        'allow_origin' => '${NEUCORE_ALLOW_ORIGIN}',
    ],

    'allowed_hosts' => '${NEUCORE_ALLOWED_HOSTS}',

    'session' => [
        'secure'    => '${NEUCORE_SESSION_SECURE}',
        'same_site' => '${NEUCORE_SESSION_SAME_SITE}',
    ],

    'eve' => [
        'client_id'                => '${NEUCORE_EVE_CLIENT_ID}',
        'secret_key'               => '${NEUCORE_EVE_SECRET_KEY}',
        'token_encryption_key'     => '${NEUCORE_TOKEN_ENCRYPTION_KEY}',
        'token_encryption_enabled' => '${NEUCORE_TOKEN_ENCRYPTION_ENABLED}',
        'callback_url'             => '${NEUCORE_EVE_CALLBACK_URL}',
        'scopes'                   => '${NEUCORE_EVE_SCOPES}',
        'esi_host'                 => 'https://esi.evetech.net',
        'oauth_urls'               => [], // only used for tests
        'oauth_verify_signature'   => true,
        'use_mail_token_for_unauthenticated_requests' => '${NEUCORE_USE_MAIL_TOKEN_FOR_UNAUTHENTICATED_REQUESTS}',
        // The API client tkhamez/eve-api must use the same date.
        // Also make sure that all compatibility dates are included in GenerateEveApiFiles::API_VERSIONS.
        'esi_compatibility_date'   => '2026-11-19',
        'esi_header_storage'       => '${NEUCORE_ESI_HEADER_STORAGE}',
    ],

    'esi' => [
        'files' => [
            'esi_rate_limits'     => realpath(Application::ROOT_DIR . '/..') . '/backend/config/esi-rate-limits.php',
            'esi_paths_public'    => realpath(Application::ROOT_DIR . '/..') . '/backend/config/esi-paths-public.php',
            'esi_paths_http_get'  => realpath(Application::ROOT_DIR . '/..') . '/web/esi-paths-http-get.json',
            'esi_paths_http_post' => realpath(Application::ROOT_DIR . '/..') . '/web/esi-paths-http-post.json',
        ],
    ],

    'guzzle' => [
        'cache' => [
            'dir' => '${NEUCORE_CACHE_DIR}/http',
        ],
        'user_agent' => '${NEUCORE_USER_AGENT}',
        'connect_timeout' => '${NEUCORE_HTTP_CONNECT_TIMEOUT}',
        'timeout' => '${NEUCORE_HTTP_TIMEOUT}',
    ],

    'di' => [
        'cache_dir' => '${NEUCORE_CACHE_DIR}/di'
    ],

    'trusted_proxies' => '${NEUCORE_TRUSTED_PROXIES}',

    'rate_limit' => [
        'max' => '${NEUCORE_RATE_LIMIT_MAX}',
        'time' => '${NEUCORE_RATE_LIMIT_TIME}',
        'storage' => '${NEUCORE_RATE_LIMIT_STORAGE}',
    ],

    'plugins_install_dir' => '${NEUCORE_PLUGINS_INSTALL_DIR}',
];

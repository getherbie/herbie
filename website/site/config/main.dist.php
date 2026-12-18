<?php

$isProduction = isset($_SERVER['SERVER_NAME']) && ($_SERVER['SERVER_NAME'] === 'herbie.tebe.ch');

return [
    'language' => 'en',
    'locale' => 'en_EN',
    'theme' => 'default',
    'fileExtensions' => [
        'layouts' => 'twig',
    ],
    'urls' => [
        'origin' => $isProduction ? 'https://herbie.tebe.ch' : '',
    ],
    'pages' => [
        'timezone' => 'Europe/Zurich',
        'preview' => [
            'secret' => '<pages_preview_secret>',
            'ttl' => 3600,
        ],
    ],
    'enabledPlugins' => 'twig,imagine,markdown,search,contact,admin',
    'components' => [
        'dataRepository' => [
            'adapter' => 'json',
        ],
        'fileLogger' => [
            'level' => $isProduction ? 'error' : 'debug',
        ],
        'flatFilePagePersistence' => [
            'cache' => $isProduction,
        ],
        'pageRendererMiddleware' => [
            'cache' => $isProduction,
        ],
        'twigRenderer' => [
            'debug' => !$isProduction,
            'cache' => $isProduction,
        ],
        'urlManager' => [
            'niceUrls' => true,
            'rules' => [
                /*['blog/author/{author}', 'blog'],
                ['blog/category/{category}', 'blog'],
                ['blog/tag/{tag}', 'blog'],
                ['blog/{year}/{month}/{day}', 'blog', [
                    'year' => '[0-9]{4}',
                    'month' => '[0-9]{2}',
                    'day' => '[0-9]{2}'
                ]],
                ['blog/{year}/{month}', 'blog', [
                    'year' => '[0-9]{4}',
                    'month' => '[0-9]{2}'
                ]],
                ['blog/{year}', 'blog', [
                    'year' => '[0-9]{4}'
                ]]*/
            ],
        ],
    ],
    'plugins' => [
        // Admin-managed sections (users, pageFields, layouts, pageTypes,
        // contentTypes, dataSchemas, redirects, roles) live as JSON under
        // site/config/data/. The users file is generated from
        // users.dist.json at deployment (placeholder hash replacement).
        'contact' => [
            'recipient' => '<plugin_contact_recipient>',
            'copy' => [
                'enabled' => true,
            ],
            'csrf' => [
                'secret' => '<plugin_contact_csrf_secret>',
            ],
            'captcha' => [
                'secret' => '<plugin_contact_captcha_secret>',
            ],
            'smtp' => [
                'host' => '<plugin_contact_smtp_host>',
                'port' => 587,
                'auth' => true,
                'username' => '<plugin_contact_smtp_username>',
                'password' => '<plugin_contact_smtp_password>',
                'encryption' => 'tls',
            ],
        ],
        'search' => [
            'useCache' => $isProduction,
        ],
    ],
];

<?php

return [
    'language' => 'en',
    'theme' => 'default',
    'components' => [
        'urlManager' => ['niceUrls' => false],
    ],
    'pages' => [
        'timezone' => 'UTC',
        'preview' => [
            'secret' => 'test-secret',
            'ttl' => 3600,
        ],
    ],
];

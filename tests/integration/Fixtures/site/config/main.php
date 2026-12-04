<?php

return [
    'language' => 'de',
    'locale' => 'de_DE',
    'urls' => [
        'origin' => 'https://example.com',
    ],
    'components' => [
        'dataRepository' => [
            'adapter' => 'yaml',
        ],
        'twigRenderer' => [
            'debug' => true,
            'cache' => false,
        ],
    ],
    'enabledPlugins' => 'twig,dummy,imagine,markdown,textile',
];

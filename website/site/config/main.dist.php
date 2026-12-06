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
            'niceUrls' => $isProduction,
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
        'admin' => [
            'users' => ['admin' => '<plugin_admin_password_hash>'],
            // Generic page fields come from the admin plugin defaults.
            'fields' => [
                'image' => ['label' => 'Image', 'type' => 'mediaimage', 'group' => 'Media'],
            ],
            'layouts' => [
                'default.twig' => ['segments' => ['' => 'Content', 'sidebar' => 'Sidebar']],
                'doc.twig' => ['segments' => ['' => 'Content']],
            ],
            // Page types managed in the admin panel; entries override plugin defaults with the same value.
            'types' => [],
            // Content types managed in the admin panel; entries override plugin defaults with the same value.
            'contentTypes' => [],
            'data' => [
                'commands' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                ]],
                'events' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'order' => ['label' => 'Order', 'type' => 'text'],
                ]],
                'menu' => ['config' => [
                    'route' => ['label' => 'Route', 'type' => 'text'],
                    'label' => ['label' => 'Label', 'type' => 'text'],
                ]],
                'page_extensions' => ['config' => [
                    'extension' => [
                        'label' => 'Extension',
                        'type' => 'dropdownlist',
                        'items' => [
                            'htm' => 'HTM', 'html' => 'HTML', 'markdown' => 'Markdown', 'md' => 'Markdown (MD)',
                            'rss' => 'RSS', 'rst' => 'reStructuredText', 'textile' => 'Textile', 'txt' => 'Text', 'xml' => 'XML',
                        ],
                    ],
                    'formatter' => ['label' => 'Formatter', 'type' => 'text'],
                    'conversion' => ['label' => 'Conversion', 'type' => 'dropdownlist', 'items' => ['No' => 'No', 'Yes' => 'Yes']],
                ]],
                'plugins' => ['config' => [
                    'id' => ['label' => 'ID', 'type' => 'text'],
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'text'],
                    'author' => ['label' => 'Author', 'type' => 'text'],
                    'version' => ['label' => 'Version', 'type' => 'text'],
                    'composer' => ['label' => 'Composer', 'type' => 'text'],
                    'github' => ['label' => 'GitHub', 'type' => 'text'],
                    'packagist' => ['label' => 'Packagist', 'type' => 'text'],
                    'status' => ['label' => 'Status', 'type' => 'dropdownlist', 'items' => ['stable' => 'stable', 'beta' => 'beta', 'alpha' => 'alpha']],
                    'enabled' => ['label' => 'Enabled', 'type' => 'checkbox'],
                ]],
                'site_dir_basic' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                ]],
                'site_dir_extended' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                ]],
                'twig_filters' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'code' => ['label' => 'Code', 'type' => 'textarea'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'params' => [
                        'label' => 'Parameters',
                        'type' => 'matrix',
                        'config' => [
                            'name' => ['type' => 'text'],
                            'type' => ['type' => 'text'],
                            'desc' => ['type' => 'text'],
                            'default' => ['type' => 'text'],
                        ],
                    ],
                    'return' => ['label' => 'Return', 'type' => 'multitext'],
                ]],
                'twig_functions' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'code' => ['label' => 'Code', 'type' => 'textarea'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'params' => [
                        'label' => 'Parameters',
                        'type' => 'matrix',
                        'config' => [
                            'name' => ['type' => 'text'],
                            'type' => ['type' => 'text'],
                            'desc' => ['type' => 'text'],
                            'default' => ['type' => 'text'],
                        ],
                    ],
                    'return' => ['label' => 'Return', 'type' => 'multitext'],
                ]],
                'twig_tests' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'code' => ['label' => 'Code', 'type' => 'textarea'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'return' => ['label' => 'Return', 'type' => 'multitext'],
                ]],
                'vars_content' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'type' => ['label' => 'Type', 'type' => 'text'],
                ]],
                'vars_global' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'type' => ['label' => 'Type', 'type' => 'text'],
                ]],
                'vars_page' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'type' => ['label' => 'Type', 'type' => 'text'],
                    'default' => ['label' => 'Default', 'type' => 'yaml'],
                ]],
                'vars_site' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text'],
                    'desc' => ['label' => 'Description', 'type' => 'textarea'],
                    'type' => ['label' => 'Type', 'type' => 'text'],
                ]],
            ],
        ],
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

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
        'admin' => [
            'users' => ['admin' => '<plugin_admin_password_hash>'],
            // Generic page fields come from the admin plugin defaults.
            'pageFields' => [
                'image' => ['label' => 'Image', 'type' => 'mediaimage', 'group' => 'Media'],
            ],
            'layouts' => [
                'default.twig' => ['segments' => ['' => 'Content', 'sidebar' => 'Sidebar']],
                'doc.twig' => ['segments' => ['' => 'Content']],
            ],
            // Page types managed in the admin panel; entries override plugin defaults with the same value.
            'pageTypes' => [
                'page' => ['label' => 'Page', 'fields' => [
                    'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
                    'hidden', 'redirect', 'date', 'created', 'modified',
                    'format', 'keep_extension', 'content_type', 'twig', 'cached',
                    'tags', 'categories', 'authors', 'image',
                ]],
            ],
            // Content types managed in the admin panel; entries override plugin defaults with the same value.
            'contentTypes' => [],
            'dataSchemas' => [
                // Demo schema: one field per field type (Paket 1 types with constraints).
                'demo' => ['config' => [
                    'name' => ['label' => 'Name', 'type' => 'text', 'placeholder' => 'e.g. Spring campaign'],
                    'price' => ['label' => 'Price', 'type' => 'number', 'min' => 0, 'max' => 1000, 'step' => 0.5, 'placeholder' => '0.00'],
                    'discount' => ['label' => 'Discount (%)', 'type' => 'range', 'min' => 0, 'max' => 100, 'step' => 5, 'hint' => 'Percentage discount applied to the price'],
                    'email' => ['label' => 'Email', 'type' => 'email', 'placeholder' => 'name@example.com'],
                    'website' => ['label' => 'Website', 'type' => 'url', 'placeholder' => 'https://example.com'],
                    'phone' => ['label' => 'Phone', 'type' => 'tel', 'placeholder' => '+49 30 123456'],
                    'secret' => ['label' => 'Secret', 'type' => 'password', 'placeholder' => 'Demo password'],
                    'brand_color' => ['label' => 'Brand color', 'type' => 'color'],
                    'state' => [
                        'label' => 'State',
                        'type' => 'togglegroup',
                        'items' => ['active' => 'Active', 'inactive' => 'Inactive', 'archived' => 'Archived'],
                    ],
                    'code' => ['label' => 'Product code', 'type' => 'text', 'pattern' => '[A-Z]{2}-[0-9]{4}', 'placeholder' => 'AB-1234', 'hint' => 'Two uppercase letters, a dash and four digits'],
                    'description' => ['label' => 'Description', 'type' => 'textarea', 'placeholder' => 'Short description…'],
                    'published_on' => ['label' => 'Published on', 'type' => 'date'],
                    'starts_at' => ['label' => 'Starts at', 'type' => 'datetime'],
                    'enabled' => ['label' => 'Enabled', 'type' => 'checkbox'],
                    'priority' => ['label' => 'Priority', 'type' => 'dropdownlist', 'items' => ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High']],
                    'channel' => ['label' => 'Contact channel', 'type' => 'radiolist', 'items' => ['email' => 'Email', 'phone' => 'Phone', 'post' => 'Post']],
                    'features' => ['label' => 'Features', 'type' => 'checkboxlist', 'items' => ['comments' => 'Comments', 'sharing' => 'Sharing', 'analytics' => 'Analytics']],
                    'keywords' => ['label' => 'Keywords', 'type' => 'multitext'],
                    'links' => ['label' => 'Links', 'type' => 'matrix', 'config' => ['label' => ['type' => 'text'], 'url' => ['type' => 'url']]],
                    'metadata' => ['label' => 'Metadata (YAML)', 'type' => 'yaml', 'hint' => 'Free-form data as YAML, e.g. SEO flags or weights'],
                    'external_id' => ['label' => 'External ID', 'type' => 'label', 'hint' => 'Read-only value from an external system'],
                    'hero_image' => ['label' => 'Hero image', 'type' => 'mediaimage'],
                    'layout_ref' => ['label' => 'Page layout', 'type' => 'pagelayout'],
                    'page_kind' => ['label' => 'Page type', 'type' => 'pagetype'],
                    'mime_type' => ['label' => 'Content type', 'type' => 'contenttype'],
                    'file_format' => ['label' => 'Page format', 'type' => 'pageformat'],
                ]],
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

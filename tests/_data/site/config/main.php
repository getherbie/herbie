<?php

return [
    'language' => 'de',
    'locale' => 'de_DE',
    'theme' => 'default',
    'fileExtensions' => [
        'layouts' => 'twig',
    ],
    'pages' => [
        'preview' => [
            'secret' => 'test-preview-secret',
        ],
    ],
    'components' => [
        'fileCache' => null,
        'fileLogger' => null,
        'twigRenderer' => [
            'debug' => true,
        ],
        'urlManager' => [
            'niceUrls' => false,
        ],
    ],
    'enabledPlugins' => 'twig,markdown,rst,textile,imagine,dummy,admin',
    'plugins' => [
        'admin' => [
            // Cost 4 keeps the many per-test login checks fast; still a real password_hash() value.
            'users' => ['admin' => '$2y$04$76pBw.AG4DYlMumq99Wkd.FXbRHeRcbhfjMWFuWYQnZ6Flh8XgH8y'],
            'mail' => ['file' => '@site/runtime/reset-mail.eml'],
            'pageFields' => [
                'image' => ['label' => 'Image', 'type' => 'mediaimage', 'group' => 'Media'],
            ],
            'layouts' => [
                'default.twig' => ['segments' => ['' => 'Content']],
            ],
            'pageTypes' => [
                'page' => ['label' => 'Page', 'fields' => [
                    'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
                    'hidden', 'redirect', 'date', 'created', 'modified',
                    'format', 'keep_extension', 'content_type', 'twig', 'cached',
                    'tags', 'categories', 'authors', 'image',
                ]],
            ],
            'dataSchemas' => [
                'admin-acceptance' => ['config' => [
                    'title' => ['label' => 'Title', 'type' => 'text'],
                    'enabled' => ['label' => 'Enabled', 'type' => 'checkbox'],
                    'tags' => ['label' => 'Tags', 'type' => 'multitext'],
                    'params' => [
                        'label' => 'Parameters',
                        'type' => 'matrix',
                        'config' => [
                            'name' => ['type' => 'text'],
                            'value' => ['type' => 'text'],
                        ],
                    ],
                    'format' => [
                        'label' => 'Format',
                        'type' => 'dropdownlist',
                        'items' => ['markdown' => 'Markdown', 'raw' => 'Raw'],
                    ],
                    'radios' => [
                        'label' => 'Radios',
                        'type' => 'radiolist',
                        'items' => ['a' => 'A', 'b' => 'B'],
                    ],
                    'choices' => [
                        'label' => 'Choices',
                        'type' => 'checkboxlist',
                        'items' => ['a' => 'A', 'b' => 'B'],
                    ],
                    'extra' => ['label' => 'Extra', 'type' => 'yaml'],
                ]],
            ],
        ],
        'imagine' => [
            'collections' => [
                'bsp1' => [
                    'filters' => [
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp2' => [
                    'filters' => [
                        'crop' => [
                            'start' => [130, 250],
                            'size' => [520, 390],
                        ],
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp3' => [
                    'filters' => [
                        'grayscale' => null,
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp4' => [
                    'filters' => [
                        'colorize' => [
                            'color' => '#ff0000',
                        ],
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp5' => [
                    'filters' => [
                        'negative' => null,
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp6' => [
                    'filters' => [
                        'sharpen' => null,
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp7' => [
                    'filters' => [
                        'gamma' => [
                            'correction' => 0.3,
                        ],
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp8' => [
                    'filters' => [
                        'rotate' => [
                            'angle' => 90,
                        ],
                        'thumbnail' => [
                            'size' => [220, 165],
                            'mode' => 'outbound',
                        ],
                    ],
                ],
                'bsp9' => [
                    'filters' => [
                        'flipVertically' => null,
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp10' => [
                    'filters' => [
                        'flipHorizontally' => null,
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'bsp11' => [
                    'filters' => [
                        'resize' => [
                            'size' => [220, 165],
                        ],
                    ],
                ],
                'bsp12' => [
                    'filters' => [
                        'thumbnail' => [
                            'size' => [10, 10],
                            'mode' => 'inset',
                        ],
                        'upscale' => [
                            'min' => [165, 165],
                        ],
                    ],
                ],
                'bsp13' => [
                    'filters' => [
                        'relativeResize' => [
                            'method' => 'widen',
                            'parameter' => 200,
                        ],
                    ],
                ],
                'bsp14' => [
                    'filters' => [
                        'relativeResize' => [
                            'method' => 'heighten',
                            'parameter' => 150,
                        ],
                    ],
                ],
                'bsp15' => [
                    'filters' => [
                        'thumbnail' => [
                            'size' => [20, 20],
                            'mode' => 'inset',
                        ],
                        'relativeResize' => [
                            'method' => 'scale',
                            'parameter' => 10,
                        ],
                    ],
                ],
                'bsp16' => [
                    'filters' => [
                        'thumbnail' => [
                            'size' => [20, 20],
                            'mode' => 'inset',
                        ],
                        'relativeResize' => [
                            'method' => 'increase',
                            'parameter' => 135,
                        ],
                    ],
                ],
                'bsp17' => [
                    'filters' => [
                        'blur' => [
                            'sigma' => 1,
                        ],
                        'thumbnail' => [
                            'size' => [220, 220],
                            'mode' => 'inset',
                        ],
                    ],
                ],
            ],
        ],
    ],
];

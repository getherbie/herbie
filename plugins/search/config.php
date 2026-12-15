<?php

declare(strict_types=1);

return [
    'useCache' => true,
    'formTemplate' => null,
    'resultsTemplate' => null,
    // Shown on pages of every type in the admin page form.
    'commonFields' => ['no_search'],
    // Page fields contributed to the admin plugin while this plugin is enabled.
    'pageFields' => [
        'no_search' => [
            'label' => 'Exclude from search',
            'type' => 'checkbox',
            'group' => 'Visibility',
        ],
    ],
];

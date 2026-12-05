<?php

declare(strict_types=1);

return [
    'useCache' => true,
    'formTemplate' => null,
    'resultsTemplate' => null,
    // Page fields contributed to the admin plugin while this plugin is enabled.
    'pageFields' => [
        'no_search' => [
            'label' => 'Exclude from search',
            'type' => 'checkbox',
            'group' => 'Visibility',
        ],
    ],
];

<?php

declare(strict_types=1);

return [
    // Required: map of usernames to password_hash() values or to
    // ['password' => password_hash(...), 'language' => 'de|en|it|fr',
    //  'firstName' => ..., 'lastName' => ..., 'avatar' => ...,
    //  'role' => 'admin|editor']. Legacy credentials without a role are admins.
    // Admins can do everything; editors manage pages, media and data records.
    // avatar is a media path or an absolute http(s) URL.
    'credentials' => [],
    // Admin language (de/en/it/fr). Empty follows the site language.
    'language' => '',
    // Login lifetime in seconds.
    'sessionTimeout' => 1800,
    // Show an edit bar on frontend pages while logged in.
    'frontendBar' => true,
    // Show escaped raw values below the configured form fields.
    'showRawData' => false,
    // Generic front matter fields derived from Herbie core page properties.
    // Site-specific fields belong in site/config/main.php.
    'fields' => [
        'title' => ['label' => 'Title', 'type' => 'text', 'group' => 'General'],
        'menu_title' => ['label' => 'Menu title', 'type' => 'text', 'group' => 'General'],
        'date' => ['label' => 'Date', 'type' => 'date', 'group' => 'General'],
        'redirect' => ['label' => 'Redirect', 'type' => 'text', 'group' => 'General'],
        'excerpt' => ['label' => 'Excerpt', 'type' => 'textarea', 'group' => 'General'],
        'hidden' => ['label' => 'Hide in menus', 'type' => 'checkbox', 'group' => 'General'],
        'layout' => ['label' => 'Layout', 'type' => 'pagelayout', 'group' => 'Layout'],
        'type' => ['label' => 'Type', 'type' => 'pagetype', 'group' => 'Layout'],
        'format' => ['label' => 'Format', 'type' => 'pageformat', 'group' => 'Layout'],
        'keep_extension' => ['label' => 'Keep extension', 'type' => 'checkbox', 'group' => 'Layout'],
        'content_type' => ['label' => 'Content type', 'type' => 'contenttype', 'group' => 'Layout'],
        'tags' => ['label' => 'Tags', 'type' => 'multitext', 'group' => 'Tags'],
        'categories' => ['label' => 'Categories', 'type' => 'multitext', 'group' => 'Tags'],
        'authors' => ['label' => 'Authors', 'type' => 'multitext', 'group' => 'Tags'],
        'path' => ['label' => 'Path', 'type' => 'label', 'group' => 'Info'],
    ],
    // Generic fallback; concrete layout names and segments are site knowledge.
    'layouts' => [
        'default.twig' => ['segments' => ['' => 'Content']],
    ],
    // Built-in page types; site/config/main.php can add or override entries here.
    'types' => [
        'page' => ['label' => 'Page'],
        'navigation' => ['label' => 'Navigation'],
        'search' => ['label' => 'Search'],
        'rss' => ['label' => 'RSS'],
        'data' => ['label' => 'Data page'],
        'site' => ['label' => 'Site page'],
    ],
    // Built-in content types; site/config/main.php can add or override entries here.
    'contentTypes' => [
        'application/json' => ['label' => 'JSON'],
        'text/html' => ['label' => 'HTML'],
        'text/plain' => ['label' => 'Plain text'],
        'text/xml' => ['label' => 'XML'],
    ],
    // Site-specific record schemas, keyed by data file name without extension.
    'data' => [],
    // Comma separated list of uploadable file extensions.
    'mediaExtensions' => 'png,jpg,jpeg,gif,webp,svg,pdf,txt,md,zip',
    // Maximum upload size in bytes, 0 disables the limit.
    'mediaMaxSize' => 5242880,
];

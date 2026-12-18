<?php

declare(strict_types=1);

return [
    // Required: map of usernames to password_hash() values or to
    // ['password' => password_hash(...), 'language' => 'de|en|it|fr',
    //  'firstName' => ..., 'lastName' => ..., 'avatar' => ...,
    //  'role' => '<name from roles>', 'readOnly' => true|false]. Legacy users
    // without a role are admins. 'readOnly' (default false) rejects POST
    // requests for the account regardless of its role — forms the role
    // permits can be opened and filled, but saving is refused. For demo accounts
    // and for new users before they are enabled ("freischalten"); also
    // via the user form checkbox or `admin:create-user --read-only`.
    // The built-in admin/editor roles are defined in RoleService (code), not
    // here, because these defaults are cached by the plugin discovery and
    // stale copies would hide permission updates. Site configs can add or
    // override roles under 'plugins.admin.roles' and set 'defaultRole'.
    // Permission keys may be exact, "prefix.*" or "*" for unrestricted access.
    // "labelKey" uses a translated message, "label" is a literal fallback.
    // avatar is a media path or an absolute http(s) URL.
    'users' => [],
    // Admin language (de/en/it/fr). Empty follows the site language.
    'language' => '',
    // Login lifetime in seconds.
    'sessionTimeout' => 1800,
    // Failed logins per user name before the account is locked for
    // loginLockoutSeconds; 0 disables login throttling.
    'loginMaxAttempts' => 5,
    'loginLockoutSeconds' => 900,
    // Failed logins per client IP (across all user names) before logins from
    // that IP are locked for loginLockoutSeconds; 0 disables the IP layer.
    'loginIpMaxAttempts' => 30,
    // Password reset by email (public /admin/password/forgot). Configure
    // the sender and the SMTP transport below; accounts also need an
    // email address in their user profile. 'mail.file' writes the MIME
    // message to a file instead of sending (development, acceptance
    // tests). Without a reachable mail transport no reset mail is sent;
    // the admin:reset-password CLI command remains the fallback.
    'mail' => [
        'from' => '',
        'fromName' => '',
        'file' => '',
        'smtp' => [
            'host' => 'localhost',
            'port' => 587,
            'auth' => false,
            'username' => '',
            'password' => '',
            'encryption' => 'tls',
        ],
    ],
    // Reset link validity and per-identifier/IP request throttling.
    'passwordResetTtlSeconds' => 3600,
    'passwordResetMaxRequests' => 5,
    'passwordResetWindowSeconds' => 3600,
    // Show an edit bar on frontend pages while logged in.
    'frontendBar' => true,
    // Show escaped raw values below the configured form fields.
    'showRawData' => false,
    // Deleted pages, data files and media items are moved to the trash below
    // the site runtime directory instead of being unlinked; entries older
    // than this many days can be purged from the trash page via its
    // "purge expired" POST action (0 disables the expiry purge). Viewing
    // the trash list itself never deletes anything.
    'trashRetentionDays' => 30,
    // Overwrites keep this many backup versions per file (0 disables backups).
    'backupKeep' => 5,
    // Backup versions kept for overwritten media uploads.
    'mediaBackupKeep' => 2,
    // Page fields in one registry: the defaults below are the structural
    // core properties (marked as core fields in the admin: label/group/
    // enabled and — except title/layout/type — widget type editable, key
    // fixed, not deletable). Site-specific custom fields are added to this
    // same section; which fields a page shows is assigned on the page type
    // definitions below (their 'fields' lists cover the optional core
    // fields and the custom fields alike). The mandatory core fields
    // title/layout/type and plugin-declared common fields always show and
    // are never listed there. Any field can be hidden in all page forms
    // with 'enabled' => false (any field can be parked the same way,
    // without losing its type assignment). A stored value of an enabled
    // field always stays visible.
    'pageFields' => [
        'title' => ['label' => 'Title', 'type' => 'text', 'group' => 'General'],
        'menu_title' => ['label' => 'Menu title', 'type' => 'text', 'group' => 'General'],
        'excerpt' => ['label' => 'Excerpt', 'type' => 'textarea', 'group' => 'General'],
        'status' => [
            'label' => 'Status',
            'type' => 'togglegroup',
            'group' => 'Publishing',
            'items' => ['published' => 'Published', 'draft' => 'Draft'],
        ],
        'publish_at' => ['label' => 'Publish at', 'type' => 'datetime', 'group' => 'Publishing'],
        'unpublish_at' => ['label' => 'Unpublish at', 'type' => 'datetime', 'group' => 'Publishing'],
        'hidden' => ['label' => 'Hide in menus', 'type' => 'checkbox', 'group' => 'Visibility'],
        'redirect' => ['label' => 'Redirect', 'type' => 'text', 'group' => 'Visibility'],
        'date' => ['label' => 'Date', 'type' => 'date', 'group' => 'Info'],
        'created' => ['label' => 'Created', 'type' => 'datetime', 'group' => 'Info', 'hint' => 'Automatically set on creation. Change only to override.'],
        'modified' => ['label' => 'Modified', 'type' => 'datetime', 'group' => 'Info', 'hint' => 'Automatically set on save. Change only to override.'],
        'layout' => ['label' => 'Layout', 'type' => 'pagelayout', 'group' => 'Layout'],
        'type' => ['label' => 'Type', 'type' => 'pagetype', 'group' => 'Layout'],
        'format' => ['label' => 'Format', 'type' => 'pageformat', 'group' => 'Layout'],
        'keep_extension' => ['label' => 'Keep extension', 'type' => 'checkbox', 'group' => 'Layout'],
        'content_type' => ['label' => 'Content type', 'type' => 'contenttype', 'group' => 'Layout'],
        'twig' => ['label' => 'Twig', 'type' => 'checkbox', 'group' => 'Layout'],
        'cached' => ['label' => 'Cached', 'type' => 'checkbox', 'group' => 'Layout'],
        'tags' => ['label' => 'Tags', 'type' => 'multitext', 'group' => 'Tags'],
        'categories' => ['label' => 'Categories', 'type' => 'multitext', 'group' => 'Tags'],
        'authors' => ['label' => 'Authors', 'type' => 'multitext', 'group' => 'Tags'],
    ],
    // Page type used for pages without a 'type' value ('' = 'page' when
    // that type exists, otherwise the first configured page type).
    'defaultPageType' => 'page',
    // Generic fallback; concrete layout names and segments are site knowledge.
    'layouts' => [
        'default.twig' => ['segments' => ['' => 'Content']],
    ],
    // Built-in page types; site/config/data/page-types/ can add or override entries
    // here. A type lists the assignable field keys (optional core fields
    // and custom fields) under 'fields' that appear on pages of this type;
    // a site definition replaces the default definition wholesale. The
    // mandatory fields title/layout/type and plugin-declared common fields
    // always appear and are not listed (the layout stays a presentation
    // concern and is not part of field visibility).
    'pageTypes' => [
        'page' => ['label' => 'Page', 'fields' => [
            'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
            'hidden', 'redirect', 'date', 'created', 'modified',
            'format', 'keep_extension', 'content_type', 'twig', 'cached',
            'tags', 'categories', 'authors',
        ]],
    ],
    // Built-in content types; site/config/data/content-types.json can add or override entries here.
    'contentTypes' => [
        'application/json' => ['label' => 'JSON'],
        'text/html' => ['label' => 'HTML'],
        'text/plain' => ['label' => 'Plain text'],
        'text/xml' => ['label' => 'XML'],
    ],
    // Site-specific record schemas, keyed by data file name without extension.
    'dataSchemas' => [],
    // Comma separated list of uploadable file extensions.
    'mediaExtensions' => 'png,jpg,jpeg,gif,webp,avif,svg,pdf,txt,md,csv,zip,mp4,webm,mov,docx,xlsx,pptx,odt,ods',
    // Maximum upload size in bytes, 0 disables the limit.
    'mediaMaxSize' => 5242880,
];

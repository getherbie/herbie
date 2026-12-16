# Admin

The `admin` plugin adds a small web interface at `/admin` for managing pages,
data files and media, plus areas for users, schemas, tools and the trash. The
UI is available in German, English, Italian and French.

## Installation

The plugin is part of Herbie and needs no separate installation. It requires
one Composer package, which is used for password-reset mail; Herbie throws an
exception naming it if it is missing:

~~~bash
composer require phpmailer/phpmailer:^7.0
~~~

Enable the plugin in `site/config/main.php` and configure at least one user
with a `password_hash()` value. Plain-text passwords are rejected:

~~~php
<?php

return [
    'enabledPlugins' => 'twig,admin',
    'plugins' => [
        'admin' => [
            'users' => [
                'admin' => [
                    'password' => '<plugin_admin_password_hash>',
                    'role' => 'admin',
                ],
            ],
        ],
    ],
];
~~~

Replace `<plugin_admin_password_hash>` with the generated hash as described
in the next section (never store the plain-text password itself), then open
`/admin/login` (or `/index.php/admin/login` when `niceUrls` is disabled) and
sign in.

### Password hashes

Generate the hash with the same PHP version that serves the site and store
only the hash:

~~~bash
php -r "echo password_hash('YOUR-LONG-RANDOM-PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
~~~

Copy the complete output in single quotes (in double quotes PHP would read
`$2y` as a variable). Calling `password_hash()` in `main.php` also works, but
then the plain-text password stays in the file. When copying
`main.dist.php`, replace `<plugin_admin_password_hash>`; without a valid
hash the plugin refuses to start.

## Configuration

The plugin is configured under `plugins.admin` in `site/config/main.php`. The
operational settings and their defaults are:

- `users` (required): map of user names to password hashes; see *Users and roles* below.
- `roles`: named roles with `label` or `labelKey` and `permissions`; site entries add to or override the defaults.
- `defaultRole` (`editor`): role assigned to accounts created in the admin panel.
- `language`: default UI language (`de`, `en`, `it` or `fr`); a user record overrides it at login.
- `mail`: password-reset mail with `from`, an optional `file` to write the mail to instead of sending it, and `smtp` settings (`host`, `port`, `auth`, `username`, `password`, `encryption`).
- `frontendBar` (`true`): show a small edit bar on frontend pages while logged in; set `false` to hide it.
- `showRawData` (`false`): show escaped raw values below the configured form fields (the 2.x name `show_raw_data` is accepted as an alias).
- `mediaExtensions` / `mediaMaxSize` (5 MB): comma-separated whitelist of uploadable file extensions and the maximum upload size in bytes (`0` disables the limit); see `plugins/admin/config.php` for the defaults.
- `trashRetentionDays` (`30`): days deleted items stay in the trash before they can be purged (`0` disables the expiry purge).
- `backupKeep` (`5`) / `mediaBackupKeep` (`2`): backup versions kept per overwritten page or data file resp. media upload (`0` disables backups).

Operational settings not listed above (session timeout, login and
password-reset throttling) have defaults in `plugins/admin/config.php`
and rarely need adjustment.

The remaining settings, `pageFields`, `layouts`, `pageTypes`, `contentTypes` and
`dataSchemas`, define the form schemas and are covered under
[Field schemas](#field-schemas).

Never commit plain-text passwords; store only hashes and serve the site over
HTTPS (otherwise sessions and passwords travel in clear text). Repeated
failed logins lock the account (and IP) temporarily.

Users with an email address can request a reset link at
`/admin/password/forgot` (linked from the login page): valid for
`passwordResetTtlSeconds`, single-use, throttled per identifier and IP. A
successful reset changes the hash and ends the user's existing sessions;
without a reachable mail transport, `admin:reset-password` is the fallback.

## Users and roles

Each user record maps a user name to either a legacy scalar password hash
(the account then has the `admin` role) or an array with these keys:

- `password`: a hash created with `password_hash()` (see above)
- `language`: `de`, `en`, `it` or `fr`; applied when the user logs in
- `firstName`, `lastName`: names shown in the user menu and user list
- `avatar`: a path relative to the media directory or an absolute
  `http(s)` URL; falls back to an initials placeholder
- `email`: enables password-reset mail to this account; addresses must be
  unique across accounts
- `role`: exactly one role name from `roles` (see below)
- `readOnly`: see below

Users can change first/last name, avatar, language and password in their
profile (user name/role read-only); changes are written to
`site/config/main.php` and apply from the next request.

### Roles and permissions

Every account has exactly one role. The built-in defaults are defined by the
plugin and can be extended or overridden per site:

- `admin` has unrestricted access (`permissions` is `['*']`).
- `editor` manages pages (`pages.*`) and media (`media.*`), views data files
  and edits their records (`data.view`, `data.record.*`), and can restore
  trash entries for those areas (`trash.view`, `trash.update`). Purging the
  trash stays reserved to roles with `trash.delete`.

A permission is an exact key (`pages.create`), a namespace wildcard
(`pages.*`) or `*`; namespaces: `pages`, `media`, `data`, `dataschemas`,
`pagefields`, `fieldtypes`, `layouts`, `pagetypes`, `contenttypes`, `users`, `tools`, `trash`.
Access is checked server-side on every route (403 on denial; hidden menus
are only cosmetic). Panel-created accounts get `defaultRole` (`editor` by
default); legacy users without `role` remain admins; an unknown role is
rejected at startup.

To add a custom role, for example a read-only `reader`:

~~~php
<?php

return [
    'plugins' => [
        'admin' => [
            'roles' => [
                'reader' => [
                    'label' => 'Reader',
                    'permissions' => ['pages.view', 'data.view'],
                ],
            ],
        ],
    ],
];
~~~

`label` is shown as-is (or `labelKey` for a translated message). Site entries
merge with the defaults (a replaced `permissions` list replaces the whole
list). Grant `users.*` only to fully trusted roles: it allows assigning any
configured role, including `admin`.

### Read-only accounts

`readOnly` (default `false`) is independent of the role: the account can log
in and open/fill permitted forms, but every POST is rejected server-side
(403), including profile/password changes, and no reset mail is sent. For
demo accounts and users before enablement; set it in the user form or with
`admin:create-user --read-only`.

## Field schemas

Page and data forms are schema-driven. The plugin supplies generic defaults
and the core fields in `plugins/admin/config.php`; site-specific fields,
layout names and segments, page types and data-file schemas belong in
`site/config/main.php` under `plugins.admin.pageFields`, `plugins.admin.layouts`,
`plugins.admin.pageTypes`, `plugins.admin.contentTypes` and
`plugins.admin.dataSchemas`. For example:

~~~php
<?php

return [
    'plugins' => [
        'admin' => [
            'pageFields' => [
                'image' => ['label' => 'Image', 'type' => 'mediaimage', 'group' => 'Media'],
                'format' => ['items' => ['markdown' => 'Markdown', 'raw' => 'Raw']],
            ],
            'layouts' => [
                'default.twig' => ['segments' => ['' => 'Content']],
                'landing.twig' => ['segments' => ['' => 'Content', 'boxes' => 'Boxes']],
            ],
            'pageTypes' => [
                'recipe' => ['label' => 'Recipe', 'fields' => ['excerpt', 'image']],
            ],
            'dataSchemas' => [
                'menu' => ['config' => [
                    'route' => ['label' => 'Route', 'type' => 'text'],
                    'label' => ['label' => 'Label', 'type' => 'text'],
                ]],
            ],
        ],
    ],
];
~~~

The rules in brief:

- Page fields are keyed by front matter name and can be grouped with `group`.
  The structural core fields (title, layout, type, status, …) are marked
  entries in the same list: their label, group, enabled switch and —
  except for title/layout/type — widget type can be changed, but the key
  is fixed and they cannot be deleted. Which fields a page shows is
  assigned on the page type definitions (`pageTypes.<type>.fields`): the
  list holds the assignable field keys — the optional core fields and the
  custom fields alike — for that type, and a site definition replaces a
  plugin default definition wholesale. The mandatory core fields
  title/layout/type and plugin-declared common fields always stay enabled
  and shown and are never listed there; new fields are unassigned until
  added to a page type. Any field can also be hidden in all page forms
  with `'enabled' => false` (stored values are preserved, type assignments
  are kept). A stored value of an enabled field always stays visible.
  Pages without a `type` (or with a type that is no longer managed) use
  `defaultPageType`.
  Supported field types are `text`, `textarea`, `number`, `email`, `url`,
  `tel`, `password`, `color`, `range`, `date`, `datetime`, `checkbox`,
  `togglegroup`, `multitext`, `yaml`, `label`, `pagelayout`, `pagetype`,
  `contenttype`, `pageformat` and `mediaimage`; the **Field types**
  reference in the admin panel lists the constraints each type supports
  (such as `min`/`max`/`step` or `pattern`).
- Data record fields support the basic field types above (without `pagelayout`,
  `pagetype`, `contenttype`, `pageformat` and `mediaimage`) plus `dropdownlist`,
  `radiolist`, `checkboxlist` and `matrix`. They are configured per data file
  under `dataSchemas.<file name without extension>.config`.
- Selection fields (`pagelayout`, `pagetype`, `contenttype`, `pageformat`,
  `mediaimage`, data selection types) take their options from the configured
  `layouts`/`pageTypes`/`contentTypes`, the page formats, all `@media` images, or
  an explicit `items` list. Pages reference a layout by name without
  extension; its segments decide which editors the form shows.
- `pageTypes`/`contentTypes` populate the `type`/`content_type` dropdowns; a
  stored value no longer managed stays selectable until saved differently
  (old pages are not silently changed).
- Unconfigured front matter and record keys are kept unchanged when a form is
  saved. Data files without a schema stay editable as raw YAML or JSON.

The **Page fields**/**Layouts**/**Page types**/**Content types** overviews
merge plugin defaults with site entries (source badge per row: `Plugin`,
`Site` or overridden). Editing a plugin-only entry creates a site override
(they cannot be deleted; deleting an override restores the default;
site-only entries can be deleted). Layouts must reference a file in the
active theme (or its parent) with at least one segment; the list shows if
the file exists. The **Data schemas** overview lists every configured
schema and whether its data file exists.

## Using the admin area

The dashboard shows counts (pages/data/media), quick actions, recent
pages/data and system information; the pages/data/media lists support
`?q=` search. The areas are:

- **Pages**: tree view (direct children of the selected page, breadcrumb,
  child counts) plus flat “All pages”; hidden/redirect/draft/scheduled/
  expired pages are badged, not hidden. Create/edit/move/copy/delete
  including whole branches; new pages start as drafts (Publishing group:
  `status`, `publish_at`, `unpublish_at`); tree rows reorder via up/down
  buttons; moves can record a redirect in the central `redirects` map. The
  form preview button renders unsaved content, also for new pages; with
  `pages.preview.secret` configured, non-public pages get a preview link.
- **Data**: YAML/JSON files in `@site/data`, edited as typed records (whole
  list or per record) if configured, otherwise raw; saved normalized in their
  own format and reformattable from the list. A data file can be created for
  an existing data schema; renaming a data file belongs to the data schema
  form under Structure. Files whose format differs from the data
  adapter are marked and not loaded on the website.
- **Media**: `@media` folders, uploads (optionally replacing existing files),
  renaming, cut/copy/paste, thumbnails with lightbox, public URL copying,
  deletion including contents; deleting warns about referencing pages.
- **Structure** manages page fields, layouts, page types, content types
  and data schemas as described above, and lists the available field types
  read-only.
- **Users** manages the accounts from `plugins.admin.users`. The user name is
  read-only when editing, leaving the password empty keeps the stored hash,
  and the current or last remaining user cannot be deleted.
- **Tools** clears the system cache, the Twig cache, the image cache and the
  published web assets individually or all at once, and shows system
  information.
- **Trash** collects deleted pages/data/media instead of deleting outright:
  restore needs `trash.update` plus the area's delete permission, purging
  expired entries (after `trashRetentionDays`) needs `trash.delete`. Saves
  and media overwrites back up the previous file first (restorable from the
  forms); the page form also keeps a browser autosave draft and warns on
  leaving with unsaved changes.

While logged in, a frontend bar offers edit/logout; the UI language comes
from the user record at login and can be switched in the sidebar.

## Console commands

Once enabled:

- `admin:create-user`: creates a user in the config (password prompted if not
  given; options `--password`, `--role`, `--language`, `--email`,
  `--read-only`).
- `admin:reset-password`: resets a user’s password; use it when no mail
  transport is reachable.
- `admin:list-users`: lists the configured users.
- `admin:doctor`: checks the admin configuration (users, roles, directories)
  and reports whether the editor bundle is present.

## Editor bundle

The Milkdown editor is optional: without the built editor bundle, page
forms fall back to plain textareas. Building the bundle is described in
`AdminPlugin.md`.

## Security notes

- Every write request requires a session-bound CSRF token, and permissions
  are checked server-side on every route.
- Upload names are sanitized, uploads restricted by extension/size, and
  page/data/media paths cannot leave their base directories.
- Signed preview links (`pages.preview.*`, site-wide) always show saved
  content, never unsaved form values.
- Moving or deleting a page branch without the explicit branch option is
  rejected with HTTP 409.

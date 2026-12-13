# Admin

A small admin area for Herbie 3.x. It covers page, data and media management plus
two maintenance tools. The UI uses vendored Tabler CSS; the only PHP dependency is
PHPMailer (password-reset mail), there are no bundled JavaScript libraries and no dynamic controller dispatch:
one PSR-15 route middleware, explicit actions, native sessions and a CSRF token
on every write request. The vendored Tabler stylesheet and its MIT license are
in `assets/vendor/`. Folder and file type icons in `AdminPlugin::icon()` are
taken from Tabler Icons (MIT License; see the license comment there). The top
bar includes a light/dark switch; the choice is
stored in `localStorage` as `herbie-admin-theme` and applied before first paint.

Internal documentation (requirements, backlog, decisions, architecture)
lives in [`AdminPlugin.md`](AdminPlugin.md).

## Enable

Enable the system plugin in `site/config/main.php` and configure at least one
user with a `password_hash()` value. Plain-text passwords are rejected.

~~~php
<?php

return [
    'enabledPlugins' => 'twig,admin',
    'plugins' => [
        'admin' => [
            'users' => [
                'admin' => [
                    'password' => password_hash('a-long-random-password', PASSWORD_DEFAULT),
                    'language' => 'de',
                    'firstName' => 'Ada',
                    'lastName' => 'Lovelace',
                    'avatar' => 'avatars/ada.png',
                    'role' => 'admin',
                ],
            ],
        ],
    ],
];
~~~

Once enabled, the following CLI commands are available: `admin:create-user`
(creates a user, prompting for the password; `--password`, `--role`, `--language`
and `--email` options), `admin:reset-password`, `admin:list-users` and
`admin:doctor` (checks users, roles, config and directory writability).

### Password hashes

Generate the hash with the PHP binary that serves the site and store only the
hash:

~~~bash
php -r "echo password_hash('a-long-random-password', PASSWORD_DEFAULT), PHP_EOL;"
~~~

Copy the complete output (`$2y$…`, `$argon2id$…`, …) into the config and keep it
in single quotes; inside double quotes PHP would read `$2y` as a variable:

~~~php
'admin' => '$2y$12$…',
~~~

The legacy scalar form `'users' => ['admin' => '$2y$12$…']` grants the `admin`
role. To keep the password out of the shell history, pipe it from stdin:

~~~bash
# zsh
read -s "pw?Password: "; echo
# bash
read -rsp "Password: " pw; echo

printf '%s' "$pw" | php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'
unset pw
~~~

Putting `password_hash('…', PASSWORD_DEFAULT)` directly in the config also works,
but the plain-text password then stays in `main.php`. When you copy
`site/config/main.dist.php` to `site/config/main.php`, replace the
`<plugin_admin_password_hash>` placeholder; the plugin does not start without a
valid hash.

| Option | Default | Meaning |
|---|---|---|
| `users` | `[]` | Required map of user names to `password_hash()` values or to `['password' => …hash…, 'language' => 'de\|en\|it\|fr', 'firstName' => …, 'lastName' => …, 'avatar' => …, 'email' => '…@…', 'role' => 'admin\|editor', 'readOnly' => true\|false]`. `avatar` is a media path or an absolute `http(s)` URL. The legacy scalar hash remains valid and is an admin. An `email` address enables the password reset by mail (see below). `readOnly` (default `false`) makes the account read-only regardless of its role — the user can log in, inspect everything and open/fill the forms their role permits, but every POST (writing) request is rejected server-side (including profile/password changes and password-reset mails). Intended for public demo accounts and for new users before they are enabled; can be set in the user form or with `admin:create-user --read-only`. |
| `roles` | `admin`, `editor` | Map of role names to `['label' => '…', 'labelKey' => '…', 'permissions' => […]]`. Site config entries add to or override the defaults. See [Roles](#roles). |
| `defaultRole` | `editor` | Role assigned to accounts created in the admin panel. Must exist in `roles`, otherwise the first configured role is used. |
| `language` | site language | Default UI language: `de`, `en`, `it` or `fr`; a user record can override it at login, and the sidebar can change it per session. |
| `sessionTimeout` | `1800` | Idle timeout in seconds. |
| `loginMaxAttempts` | `5` | Failed login attempts per user name before the account is locked out; `0` disables login throttling. |
| `loginLockoutSeconds` | `900` | Seconds a user name stays locked after too many failed logins. |
| `loginIpMaxAttempts` | `30` | Failed logins per client IP (across all user names) before logins from that IP are locked; `0` disables the IP layer. |
| `mail` | `[]` | Password reset mail: `['from' => …, 'fromName' => …, 'file' => …, 'smtp' => ['host' => …, 'port' => 587, 'auth' => false, 'username' => …, 'password' => …, 'encryption' => 'tls']]`. `file` (path or `@site/…` alias) writes the MIME message to a file instead of sending — for development and tests. |
| `passwordResetTtlSeconds` / `passwordResetMaxRequests` / `passwordResetWindowSeconds` | `3600` / `5` / `3600` | Reset link validity and reset requests per identifier and IP within the window. |
| `frontendBar` | `true` | Show a small admin bar on frontend pages while logged in. |
| `showRawData` | `false` | Show escaped raw values below the configured form fields. The 2.x name `show_raw_data` is accepted as an alias. |
| `fields` | core page fields | Generic front matter fields; add site-specific ones per site. |
| `layouts` | `default.twig` | Generic fallback; layout names and segments are site config. |
| `types` | `page`, `navigation`, `search`, `rss`, `data`, `site` | Built-in page types; site config entries can add or override them. |
| `contentTypes` | `application/json`, `text/html`, `text/plain`, `text/xml` | Built-in content types; site config entries can add or override them. |
| `data` | `[]` | Site-specific record fields per data file name. |
| `mediaExtensions` | `png,jpg,jpeg,gif,webp,avif,svg,pdf,txt,md,csv,zip,mp4,webm,mov,docx,xlsx,pptx,odt,ods` | Comma separated upload whitelist. |
| `mediaMaxSize` | `5242880` | Maximum upload size in bytes; `0` disables the limit. PHP `post_max_size` must be at least this value times the number of files uploaded at once. |
| `trashRetentionDays` | `30` | Days deleted pages, data files and media items stay in the trash; afterwards the trash page offers “Purge expired entries” as a POST action (`trash.delete`). Viewing the list never purges; `0` disables the expiry purge. |
| `backupKeep` | `5` | Backup versions kept per overwritten page or data file; `0` disables backups. |
| `mediaBackupKeep` | `2` | Backup versions kept per overwritten media upload. |

Never commit real credentials; store only hashes and read them from the
environment in your site config. Deploy with HTTPS: sessions and passwords
otherwise travel in clear text.

After `loginMaxAttempts` failed logins a user name stays locked for
`loginLockoutSeconds`, and after `loginIpMaxAttempts` failed logins from one
client IP all logins from that IP are locked. The counters live in
`site/runtime/admin-login-throttle/attempts.json` (expired entries are
pruned whenever a failure is recorded). Delete that file to unlock everyone
early — server access required. The client IP is taken from
`X-Forwarded-For` when present, so only trust that header behind a proxy
that sets it.

Users with an email address in their profile can request a password reset
link at `/admin/password/forgot` (linked from the login page); the link
(`/admin/password/reset?token=…`) is valid for `passwordResetTtlSeconds`,
single-use, and throttled per identifier and IP. The form always shows the
same confirmation, so it reveals nothing about existing accounts. A
successful reset changes the stored hash, which also ends existing
sessions of that user. Mail is sent with PHPMailer (the admin plugin
requires `phpmailer/phpmailer` ^7.0, same as the contact plugin) using
the `mail` settings above; without a reachable transport the
`admin:reset-password` CLI command remains the fallback. For local
development the repository `compose.yml` provides a Mailpit service
(SMTP `127.0.0.1:1025`, UI http://127.0.0.1:8025) — point `mail.smtp`
at it to inspect reset mails instead of delivering them. Email
addresses must be unique across accounts; keeping an account's existing
address is always allowed, so legacy duplicates stay savable.

## Roles

Every account has exactly one role. The built-in roles are defined in
`RoleService` (code, not in the cached plugin `config.php` defaults) and can
be extended or overridden per site in `site/config/main.php`. The two defaults are:

- `admin` – unrestricted access (`permissions => ['*']`), including fields,
  layouts, types, content types, users, data schemas and tools.
- `editor` – pages, media and existing data records; it may change its own
  password, use the frontend edit bar and restore trash entries for the areas
  it manages (`trash.view`, `trash.update`; purging stays admin-only).

Permissions are grant keys. A key is either exact (`pages.create`), a namespace
wildcard (`pages.*`) or `*` for everything. Available namespaces are `pages`,
`media`, `data`, `fields`, `layouts`, `types`, `contenttypes`, `users`, `tools`
and `trash`. Access is checked server-side on every route, not only hidden in the
sidebar: a denied request returns HTTP 403.

Accounts created in the admin panel get `defaultRole` (`editor` by default);
legacy users without `role` remain admins. A user with an unknown
role is rejected at startup.

To add a read-only role in `site/config/main.php`:

~~~php
'admin' => [
    'roles' => [
        'reader' => [
            'label' => 'Reader',
            'permissions' => ['pages.view', 'data.view'],
        ],
    ],
    'users' => [
        'reader_user' => [
            'password' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => 'reader',
        ],
    ],
],
~~~

`label` is shown as-is. Alternatively `labelKey` names a translated message.
A role name may contain letters, digits, `_`, `-` and `.`. Site entries are
merged recursively with the defaults, so adding `reader` above keeps `admin`
and `editor`; overriding e.g. `roles.editor.permissions` replaces that list.
Use `label`/`labelKey` plus a real permission set – leaving `permissions` empty
means no access at all. Grant `users.*` only to fully trusted roles: it permits
assigning any configured role, including `admin`.

## Field schemas

Generic operational defaults and the core front matter fields live in
`config.php`. Site-specific fields, concrete layout names/segments and data
schemas belong in `site/config/main.php`. Plugin field definitions can stay
generic while the site supplies the options: `pagelayout` reads its options
from `layouts`, `pagetype` from `types`, `mediaimage` from `@media`, and any
field can override the plugin defaults with its own `items`. Page fields are
keyed by front matter name and can be grouped:
`text`, `textarea`, `number`, `email`, `url`, `tel`, `password`, `color`,
`range`, `date`, `datetime`, `checkbox`, `togglegroup`, `multitext`, `yaml`,
`label`, `pagelayout`, `pagetype`, `pageformat` and `mediaimage`. The `date` type renders the native
date picker and stores `YYYY-MM-DD`. Data files are lists of records; their fields are
configured under `data.<file name without extension>.config` and additionally
support `checkboxlist`, `radiolist`, `dropdownlist` and `matrix`. Each field
accepts `label`, `type`, `group`, `hint` and `placeholder`; selection fields use
`items`, matrix fields use `config`. The `number` and `range` types store
integers or floats and accept `min`, `max` and `step`; the text-like types
(`text`, `textarea`, `email`, `url`, `tel`, `password`) accept a `pattern`
that values must match completely. `togglegroup` is a single selection
rendered as toggle buttons (like `radiolist`, values validated against
`items`); `url` accepts absolute URLs and site-internal absolute paths
(`/contact`). The page `sort` value never becomes a visible form field: it
is managed through the reorder actions and materialized on save, and a
stored value is preserved as a hidden unconfigured value. All usable types
are listed readonly in the admin under Schema & Design → Data types,
including where each type can be used (page field, data field or both) and
which constraints it accepts (`pattern`, `min`/`max`/`step`, `items` or a
fixed source list).

Unconfigured front matter keys and record keys are kept as hidden values when a
form is saved. Data files without a configuration stay editable as raw YAML.
Selections and YAML values are validated before a file is written. Configured
schemas without a data file are listed on the data index; there you can edit
the schema, create an empty YAML file for it or remove the schema entry. Nothing
happens automatically.

~~~php
'plugins' => [
    'admin' => [
        'users' => [
            'admin' => ['password' => password_hash('secret', PASSWORD_DEFAULT), 'language' => 'de'],
        ],
        'fields' => [
            'image' => ['label' => 'Image', 'type' => 'mediaimage', 'group' => 'Media'],
            'format' => ['items' => ['markdown' => 'Markdown', 'raw' => 'Raw']],
        ],
        'layouts' => [
            'default.twig' => ['segments' => ['' => 'Content']],
            'landing.twig' => ['segments' => ['' => 'Content', 'boxes' => 'Boxes']],
        ],
        'types' => [
            'recipe' => ['label' => 'Recipe'],
        ],
        'data' => [
            'menu' => ['config' => [
                'route' => ['label' => 'Route', 'type' => 'text'],
                'label' => ['label' => 'Label', 'type' => 'text'],
            ]],
        ],
    ],
],
~~~

`layouts` also controls the segment editors of a page. Pages reference a
layout by name without extension (`default` for `default.twig`); segment
resolution accepts both forms. An empty segment key is
the default segment; segments found in a page but not in the layout remain
editable and are marked as not in the layout (not rendered by it). The `label` field type shows a read-only value, `yaml` accepts any
YAML value and `mediaimage` offers all images found in `@media` and its
folders in a thumbnail picker with a preview.
The managed overviews for **Page fields**, **Layouts**, **Types** and
**Content types** show the effective entries: plugin defaults from
`plugins/admin/config.php` merged with the site entries in
`site/config/main.php`. Each row carries a source badge (`Plugin`, `Site` or
`Überschrieben`) and the list can be filtered with `Alle`, `Nur Site`,
`Nur Überschreibungen` and `Nur Standard`. Plugin-only entries are not
deletable; editing one writes a site override, and deleting a site override
restores the plugin default. Site-only entries can be deleted normally. The
active filter survives create, edit and delete redirects.

The **Page fields** page uses this workflow for front matter fields. Keys must
start with a lowercase letter and may contain lowercase letters, digits and
underscores. They can be corrected while creating a field and are read-only
afterwards. Core fields such as `title` and `layout` come from the plugin: they
can be overridden, but not deleted. The edit form points out that an override
may affect existing front matter values.

The **Layouts** page uses the same workflow. A layout must reference an
existing file in the active theme (or its parent theme) and needs at least one
segment. The list also shows whether the layout file exists in the theme. The
empty segment key is the default segment; a posted form without it gets
`'' => 'Content'` added automatically. The layout file name is read-only when
editing, and the segment rows can be added and removed in the browser.

The **Types** page uses the workflow for `types`. Each entry has a lowercase
value and a label; the value is read-only when editing because it is stored in
page front matter. All effective entries populate the `type` dropdown in the
page form under `Layout`. A stored value that is no longer managed stays
selectable on that page until a different type is saved, so old pages are not
silently changed.

The **Content types** page manages `contentTypes` in the same way. Values are
lowercase MIME types such as `text/html`, and the value is read-only when
editing. All effective entries populate the `content_type` dropdown in the page
form under `Layout`; stored values that are no longer managed remain selectable
until the page is saved with another content type.

What the plugin does — the full feature description, the route table and
the scope/non-goals — lives in the internal overview:
[`AdminPlugin.md`](AdminPlugin.md).

One operational note: the Milkdown editor bundle is built on demand and is
not committed or part of Composer dist packages. Packaged installs must run
`composer admin:build-editor` (requires Node/npm), otherwise page forms
silently fall back to plain textareas; `admin:doctor` reports whether the
bundle is present.

## Security notes

- `plugins.admin.users` accepts only `password_hash()` values, either as a
  scalar hash (legacy) or as `['password' => …hash…, 'language' => 'de|en|it|fr']`;
  plain-text passwords are rejected when the plugin is initialized.
- Every POST requires a session-bound `_csrf` token.
- Page ids, data file names and media paths are restricted to simple path
  segments; traversal, absolute paths and unknown extensions are rejected.
- Page and data writes use temporary files plus `rename()` and invalidate the
  cache. Configured selections and YAML values are validated before a file is
  written.
- Uploaded file names are sanitized before they reach the media directory.
- Moving or deleting a page with subpages is rejected with HTTP 409.
- Preview links use signed, time-limited, site-wide tokens (`pages.preview.*`);
  the admin issues them only when a secret is configured, and they always show
  the saved page content, never unsaved form values.

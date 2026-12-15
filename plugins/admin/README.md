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

<table class="pure-table pure-table-horizontal">
    <thead>
        <tr>
            <th>Option</th>
            <th>Default</th>
            <th>Description</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><code>users</code></td>
            <td><code>[]</code></td>
            <td>Required. Map of user names to password hashes; see <em>Users and roles</em> below</td>
        </tr>
        <tr>
            <td><code>roles</code></td>
            <td><code>admin</code>, <code>editor</code></td>
            <td>Named roles with <code>label</code> or <code>labelKey</code> and <code>permissions</code>; site entries add to or override the defaults</td>
        </tr>
        <tr>
            <td><code>defaultRole</code></td>
            <td><code>editor</code></td>
            <td>Role assigned to accounts created in the admin panel</td>
        </tr>
        <tr>
            <td><code>language</code></td>
            <td>site language</td>
            <td>Default UI language (<code>de</code>, <code>en</code>, <code>it</code> or <code>fr</code>); a user record overrides it at login</td>
        </tr>
        <tr>
            <td><code>sessionTimeout</code></td>
            <td><code>1800</code></td>
            <td>Idle timeout of the admin session, in seconds</td>
        </tr>
        <tr>
            <td><code>loginMaxAttempts</code> / <code>loginLockoutSeconds</code> / <code>loginIpMaxAttempts</code></td>
            <td><code>5</code> / <code>900</code> / <code>30</code></td>
            <td>Failed logins per user name resp. per client IP (across all user names) before lockout for the lockout duration in seconds; <code>0</code> for an attempt limit disables it</td>
        </tr>
        <tr>
            <td><code>mail</code></td>
            <td><code>[]</code></td>
            <td>Password-reset mail: <code>from</code>, <code>fromName</code>, an optional <code>file</code> to write the mail to instead of sending it, and <code>smtp</code> settings (<code>host</code>, <code>port</code>, <code>auth</code>, <code>username</code>, <code>password</code>, <code>encryption</code>)</td>
        </tr>
        <tr>
            <td><code>passwordResetTtlSeconds</code> / <code>passwordResetMaxRequests</code> / <code>passwordResetWindowSeconds</code></td>
            <td><code>3600</code> / <code>5</code> / <code>3600</code></td>
            <td>Password-reset link validity in seconds, and reset requests per identifier and IP within the window; the form always confirms the same way, so it does not reveal existing accounts</td>
        </tr>
        <tr>
            <td><code>frontendBar</code></td>
            <td><code>true</code></td>
            <td>Show a small edit bar on frontend pages while logged in; set <code>false</code> to hide it</td>
        </tr>
        <tr>
            <td><code>showRawData</code></td>
            <td><code>false</code></td>
            <td>Show escaped raw values below the configured form fields (the 2.x name <code>show_raw_data</code> is accepted as an alias)</td>
        </tr>
        <tr>
            <td><code>mediaExtensions</code></td>
            <td>built-in list</td>
            <td>Comma-separated whitelist of uploadable file extensions; see <code>plugins/admin/config.php</code> for the default list</td>
        </tr>
        <tr>
            <td><code>mediaMaxSize</code></td>
            <td><code>5242880</code></td>
            <td>Maximum upload size in bytes; <code>0</code> disables the limit. PHP <code>post_max_size</code> must cover this value multiplied by the number of files uploaded at once</td>
        </tr>
        <tr>
            <td><code>trashRetentionDays</code></td>
            <td><code>30</code></td>
            <td>Days deleted items stay in the trash before they can be purged from the trash page; <code>0</code> disables the expiry purge</td>
        </tr>
        <tr>
            <td><code>backupKeep</code> / <code>mediaBackupKeep</code></td>
            <td><code>5</code> / <code>2</code></td>
            <td>Backup versions kept per overwritten page or data file (<code>backupKeep</code>; <code>0</code> disables backups) resp. media upload (<code>mediaBackupKeep</code>)</td>
        </tr>
    </tbody>
</table>

The remaining settings, `fields`, `layouts`, `pageTypes`, `contentTypes` and
`data`, define the form schemas and are covered under
[Field schemas](#field-schemas).

Never commit plain-text passwords; store only hashes and serve the site over
HTTPS (otherwise sessions and passwords travel in clear text). After the
configured failed logins, a user name or client IP stays locked for
`loginLockoutSeconds`; deleting the counters in
`site/runtime/admin-login-throttle/` unlocks everyone early (server access
required).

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
`fields`, `layouts`, `types`, `contenttypes`, `users`, `tools`, `trash`.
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
`site/config/main.php` under `plugins.admin.fields`, `plugins.admin.layouts`,
`plugins.admin.pageTypes`, `plugins.admin.contentTypes` and
`plugins.admin.data`. For example:

~~~php
<?php

return [
    'plugins' => [
        'admin' => [
            'fields' => [
                'image' => ['label' => 'Image', 'type' => 'mediaimage', 'group' => 'Media'],
                'format' => ['items' => ['markdown' => 'Markdown', 'raw' => 'Raw']],
            ],
            'layouts' => [
                'default.twig' => ['segments' => ['' => 'Content']],
                'landing.twig' => ['segments' => ['' => 'Content', 'boxes' => 'Boxes']],
            ],
            'pageTypes' => [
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
];
~~~

The rules in brief:

- Page fields are keyed by front matter name and can be grouped with `group`.
  The structural core fields (title, layout, type, status, …) are marked
  entries in the same list: their label, group, enabled switch and —
  except for title/layout/type — widget type can be changed, but the key
  is fixed and they cannot be deleted. Any
  field can be hidden in all page forms with `'enabled' => false`
  (stored values are preserved, type assignments are kept), which is how
  slim sites trim unused fields; the mandatory core fields
  title/layout/type always stay enabled.
  Which custom fields a page shows is assigned on the page type
  definitions (`pageTypes.<type>.fields`); new fields are unassigned
  until added to a page type there, and a stored value always stays
  visible. Pages without a `type` use `defaultPageType`.
  Supported types are `text`, `textarea`, `number`, `email`, `url`, `tel`,
  `password`, `color`, `range`, `date`, `datetime`, `checkbox`,
  `togglegroup`, `multitext`, `yaml`, `label`, `pagelayout`, `pagetype`,
  `contenttype`, `pageformat` and `mediaimage`. The `date` type stores
  `YYYY-MM-DD`; `number` and `range` accept `min`, `max` and `step`, and the
  text-like types accept a `pattern` that values must match completely.
- Data record fields support the basic types above (without `pagelayout`,
  `pagetype`, `contenttype`, `pageformat` and `mediaimage`) plus `dropdownlist`,
  `radiolist`, `checkboxlist` and `matrix`. They are configured per data file
  under `data.<file name without extension>.config`.
- Selection fields (`pagelayout`, `pagetype`, `contenttype`, `pageformat`,
  `mediaimage`, data selection types) take their options from the configured
  `layouts`/`pageTypes`/`contentTypes`, the page formats, all `@media` images, or
  an explicit `items` list. Pages reference a layout by name without
  extension; its segments decide which editors the form shows (empty key =
  default segment; segments not defined by the layout stay editable, marked
  as not rendered).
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
  buttons; moves can record a redirect in the central `redirects` map. With
  `pages.preview.secret`, non-public pages get a preview link; the form
  preview button renders unsaved content, also for new pages.
- **Data**: YAML/JSON files in `@site/data`, edited as typed records (whole
  list or per record) if configured, otherwise raw; saved normalized in their
  own format and reformattable from the list. A data file can be created for
  an existing data schema; renaming a data file belongs to the data schema
  form under Schema & Design. Files whose format differs from the data
  adapter are marked and not loaded on the website.
- **Media**: `@media` folders, uploads (optionally replacing existing files),
  renaming, cut/copy/paste, thumbnails with lightbox, public URL copying,
  deletion including contents; deleting warns about referencing pages.
- **Schema & Design** manages page fields, layouts, page types, content types
  and data schemas as described above, and lists the available form elements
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

The Milkdown editor bundle is not part of the Composer package: build it with
`composer admin:build-editor` in a checkout (Node/npm required) or from
`plugins/admin/assets-src/milkdown` in the installed package. Without it,
forms fall back to textareas.

## Security notes

- Every write request requires a session-bound CSRF token, and permissions
  are checked server-side on every route.
- Upload names are sanitized, uploads restricted by extension/size, and
  page/data/media paths cannot leave their base directories.
- Signed preview links (`pages.preview.*`, site-wide) always show saved
  content, never unsaved form values.
- Moving or deleting a page branch without the explicit branch option is
  rejected with HTTP 409.

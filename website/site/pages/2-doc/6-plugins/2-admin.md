---
title: Admin
layout: doc
---

# Admin

The `admin` plugin adds a small web interface at `/admin` for managing pages,
data files and media, plus areas for users, schemas, tools and the trash. It is
a system plugin, so enabling it only requires installing its one dependency,
`phpmailer/phpmailer` (used for password-reset mail), and configuring at least
one user. For the complete route table and operational details, see the
[admin plugin README](https://github.com/getherbie/herbie/tree/3.x/plugins/admin).

## Enable

Add `admin` to `enabledPlugins`, install `phpmailer/phpmailer` `^7.0` if it is
not present yet, and configure a first user in `site/config/main.php`:

~~~bash
$ composer require phpmailer/phpmailer:^7.0
~~~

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
                    'email' => 'ada@example.com',
                    'role' => 'admin',
                ],
            ],
        ],
    ],
];
~~~

Then open `/admin/login` (or `/index.php/admin/login` when `niceUrls` is
disabled) and sign in. Replace the example password with a long, random one.
Better still, store only the generated hash in the config, as described next.

### Password hashes

Generate the hash with the same PHP version that serves the site and store
only the hash:

~~~bash
php -r "echo password_hash('a-long-random-password', PASSWORD_DEFAULT), PHP_EOL;"
~~~

Copy the complete output into the config in single quotes; inside double
quotes PHP would interpret the `$2y` prefix of the hash as a variable. Calling
`password_hash()` directly in `main.php`, as in the example above, also works,
but then the plain-text password stays in the file. When copying
`site/config/main.dist.php` to `main.php`, replace the
`<plugin_admin_password_hash>` placeholder; without a valid hash the plugin
refuses to start. Plain-text passwords in `users` are rejected.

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
            <td><code>loginMaxAttempts</code></td>
            <td><code>5</code></td>
            <td>Failed logins per user name before the account is locked; <code>0</code> disables the limit</td>
        </tr>
        <tr>
            <td><code>loginLockoutSeconds</code></td>
            <td><code>900</code></td>
            <td>Duration of a login lockout, in seconds</td>
        </tr>
        <tr>
            <td><code>loginIpMaxAttempts</code></td>
            <td><code>30</code></td>
            <td>Failed logins per client IP (across all user names) before logins from that IP are locked; <code>0</code> disables this limit</td>
        </tr>
        <tr>
            <td><code>mail</code></td>
            <td><code>[]</code></td>
            <td>Password-reset mail: <code>from</code>, <code>fromName</code>, an optional <code>file</code> to write the mail to instead of sending it, and <code>smtp</code> settings (<code>host</code>, <code>port</code>, <code>auth</code>, <code>username</code>, <code>password</code>, <code>encryption</code>)</td>
        </tr>
        <tr>
            <td><code>passwordResetTtlSeconds</code></td>
            <td><code>3600</code></td>
            <td>Validity of a password-reset link, in seconds</td>
        </tr>
        <tr>
            <td><code>passwordResetMaxRequests</code> / <code>passwordResetWindowSeconds</code></td>
            <td><code>5</code> / <code>3600</code></td>
            <td>Reset requests per identifier and IP within the window; the form always confirms the same way, so it does not reveal existing accounts</td>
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
            <td><code>backupKeep</code></td>
            <td><code>5</code></td>
            <td>Backup versions kept per overwritten page or data file; <code>0</code> disables backups</td>
        </tr>
        <tr>
            <td><code>mediaBackupKeep</code></td>
            <td><code>2</code></td>
            <td>Backup versions kept per overwritten media upload</td>
        </tr>
    </tbody>
</table>

The remaining settings, `fields`, `layouts`, `types`, `contentTypes` and
`data`, define the form schemas and are covered in the next sections.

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

Logged-in users can change their first name, last name, avatar, language and
password in their profile; user name and role stay read-only. Changes are
written to `site/config/main.php` and take effect on the next request.

### Roles and permissions

Every account has exactly one role. The built-in defaults are defined by the
plugin and can be extended or overridden per site:

- `admin` has unrestricted access (`permissions` is `['*']`).
- `editor` manages pages (`pages.*`) and media (`media.*`), views data files
  and edits their records (`data.view`, `data.record.*`), and can restore
  trash entries for those areas (`trash.view`, `trash.update`). Purging the
  trash stays reserved to roles with `trash.delete`.

A permission is an exact key (for example `pages.create`), a namespace
wildcard (`pages.*`) or `*` for everything. The namespaces are `pages`,
`media`, `data`, `fields`, `layouts`, `types`, `contenttypes`, `users`,
`tools` and `trash`. Access is checked server-side on every route and denied
requests return HTTP 403; hiding menu entries is only cosmetic. Accounts
created in the admin panel get `defaultRole` (`editor` unless configured
otherwise); legacy users without a `role` remain admins, and a user with an
unknown role is rejected at startup.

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

`label` is shown as-is; alternatively, `labelKey` names a translated message.
Site entries are merged with the defaults, so adding a role keeps the built-in
ones, while replacing a role's `permissions` replaces its whole list. Grant
`users.*` only to fully trusted roles: it allows assigning any configured
role, including `admin`.

### Read-only accounts

`readOnly` (default `false`) is independent of the role. A read-only account
can log in and open and fill every form its role permits, but every writing
(POST) request is rejected server-side with HTTP 403, including profile and
password changes; no password-reset mail is sent to read-only accounts. This
is intended for public demo accounts and for new users before they are
enabled, and can be set in the user form or with
`admin:create-user --read-only`.

## Field schemas

Page and data forms are schema-driven. The plugin supplies generic defaults
and the core fields in `plugins/admin/config.php`; site-specific fields,
layout names and segments, page types and data-file schemas belong in
`site/config/main.php` under `plugins.admin.fields`, `plugins.admin.layouts`,
`plugins.admin.types`, `plugins.admin.contentTypes` and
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
];
~~~

The rules in brief:

- Page fields are keyed by front matter name and can be grouped with `group`.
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
  `mediaimage` and the data selection types) take their options from the
  configured `layouts`, `types`, `contentTypes`, the page formats, all images
  in `@media`, or an explicit `items` list on the field itself.
- `pagelayout` uses the configured `layouts`: pages reference a layout by name
  without file extension, and the layout's segments decide which content
  editors the page form shows. The empty segment key is the default segment.
  Segments stored in a page but not defined by its layout stay editable and
  are marked as not rendered by the layout.
- `types` and `contentTypes` populate the `type` and `content_type` dropdowns
  in the page form. A stored value that is no longer managed stays selectable
  on existing pages until it is saved with a different value, so old pages
  are not silently changed.
- Unconfigured front matter and record keys are kept unchanged when a form is
  saved. Data files without a schema stay editable as raw YAML or JSON.

The overviews for **Page fields**, **Layouts**, **Types** and **Content
types** in the admin panel merge the plugin defaults with the site entries
and show a source badge (`Plugin`, `Site` or overridden) per row. Editing a
plugin-only entry creates a site override; plugin-only entries cannot be
deleted, and deleting a site override restores the plugin default. Site-only
entries can be deleted. Layouts must reference a file in the active theme (or
its parent theme) and at least one segment; the list shows whether the file
exists.

## Using the admin area

The dashboard shows counts for pages, data files and media, quick actions,
the most recently edited pages and data files, and system information
(Herbie and PHP versions, active plugins, cache sizes and writable paths).
The pages, data and media lists can be filtered with a search form (`?q=`).
The areas are:

- **Pages** offers a tree view (direct children of the selected page, with
  breadcrumb, child counts and a flat “All pages” view) and manages hidden,
  redirect, draft, scheduled and expired pages with visible badges instead of
  hiding them. Pages can be created, edited, moved, copied and deleted —
  including whole branches; new pages start as drafts, and the Publishing
  group of the form edits `status`, `publish_at` and `unpublish_at`. Tree rows
  can be reordered with up/down buttons, which renumber the siblings’ `sort`
  values. Moving a page can optionally record a redirect from the old route
  in the central `redirects` map. When `pages.preview.secret` is configured
  (see [Configuration](doc/first-steps/configuration#publishing-and-preview)),
  non-public pages get a preview link; the form’s preview button instead
  renders the current, not yet saved content, also for new pages.
- **Data** lists the YAML and JSON files in `@site/data`. Configured files are
  edited as typed records — as a whole list or one record at a time — and
  other files as raw YAML or JSON. Files are saved normalized in their own
  format, can be renamed (a configured schema moves along) and reformatted
  from the list. Files whose format differs from the configured data
  repository adapter are marked in the list and are not loaded on the website.
- **Media** browses `@media` with folders, uploads (optionally replacing
  existing files), in-place renaming, cut/copy/paste for files and folders,
  image thumbnails with a lightbox preview, public URL copying and deletion
  of files and folders including their contents. Deleting a file warns about
  pages that reference it.
- **Schema & Design** manages page fields, layouts, types and content types
  as described above, and lists the available data types read-only.
- **Users** manages the accounts from `plugins.admin.users`. The user name is
  read-only when editing, leaving the password empty keeps the stored hash,
  and the current or last remaining user cannot be deleted.
- **Tools** clears the system cache, the Twig cache, the image cache and the
  published web assets individually or all at once, and shows system
  information.
- **Trash** collects deleted pages, data files and media items instead of
  deleting them outright. Entries can be restored by users with
  `trash.update` plus the matching delete permission for the area;
  permanently purging expired entries (after `trashRetentionDays`) stays
  reserved to roles with `trash.delete`. Saving a page or data file and
  overwriting a media upload first backs up the current file; the forms list
  the kept versions and can restore one. The page form also keeps a
  browser-local autosave draft and warns before leaving with unsaved changes.

While logged in, a small bar on frontend pages offers an edit link for the
current page and a logout button. The UI language (`de`, `en`, `it` or `fr`)
is initialized from the user record at login, kept in the session and can be
changed with the language selector in the sidebar.

## Console commands

Once the plugin is enabled, these commands are available:

<table class="pure-table pure-table-horizontal">
    <thead>
        <tr>
            <th>Command</th>
            <th>Description</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><code>admin:create-user</code></td>
            <td>Creates a user and writes it to the config; the password is prompted if not given, with options <code>--password</code>, <code>--role</code>, <code>--language</code>, <code>--email</code> and <code>--read-only</code></td>
        </tr>
        <tr>
            <td><code>admin:reset-password</code></td>
            <td>Resets a user’s password; use it when no mail transport is reachable</td>
        </tr>
        <tr>
            <td><code>admin:list-users</code></td>
            <td>Lists the configured users</td>
        </tr>
        <tr>
            <td><code>admin:doctor</code></td>
            <td>Checks the admin configuration (users, roles, directories) and reports whether the editor bundle is present</td>
        </tr>
    </tbody>
</table>

## Editor bundle

The page forms use the Milkdown editor, whose JavaScript bundle is built on
demand and is not part of the Composer package. In a repository checkout,
build it with `composer admin:build-editor` (requires Node/npm); packaged
installs build it from `plugins/admin/assets-src/milkdown` in the installed
package. Without the bundle, the forms fall back to plain textareas.

## Security notes

- Only `password_hash()` values are accepted in `users`; plain-text passwords
  are rejected when the plugin starts. Store real credentials outside the
  repository and serve the site over HTTPS.
- Every write request requires a session-bound CSRF token, and permissions
  are checked server-side on every route.
- Failed logins are throttled per user name and per client IP (see
  `loginMaxAttempts`, `loginLockoutSeconds` and `loginIpMaxAttempts` above).
- Uploaded file names are sanitized, uploads are restricted to the configured
  extensions and size, and page, data and media paths cannot leave their
  base directories.
- Signed preview links for non-public pages use the site-wide
  `pages.preview.*` tokens and always show the saved page content, never
  unsaved form values.

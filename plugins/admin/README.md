# Admin

A small admin area for Herbie 3.x. It covers page, data and media management plus
two maintenance tools. The UI uses vendored Tabler CSS, but there are no PHP
dependencies, no bundled JavaScript libraries and no dynamic controller dispatch:
one PSR-15 route middleware, explicit actions, native sessions and a CSRF token
on every write request. The vendored Tabler stylesheet and its MIT license are
in `assets/vendor/`. Folder and file type icons in `AdminPlugin::icon()` are
taken from Tabler Icons (MIT License; see the license comment there). The top
bar includes a light/dark switch; the choice is
stored in `localStorage` as `herbie-admin-theme` and applied before first paint.

Internal documentation (requirements, backlog, decisions, architecture)
lives in [`docs/`](docs/README.md).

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
(creates a user, prompting for the password; `--password`, `--role` and
`--language` options), `admin:reset-password`, `admin:list-users` and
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
| `users` | `[]` | Required map of user names to `password_hash()` values or to `['password' => …hash…, 'language' => 'de\|en\|it\|fr', 'firstName' => …, 'lastName' => …, 'avatar' => …, 'email' => '…@…', 'role' => 'admin\|editor']`. `avatar` is a media path or an absolute `http(s)` URL. The legacy scalar hash remains valid and is an admin. An `email` address enables the password reset by mail (see below). |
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
| `trashRetentionDays` | `30` | Days deleted pages, data files and media items stay in the trash before they are purged automatically; `0` disables the purge. |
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
stored value is preserved as a hidden unconfigured value.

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

## Routes

With `niceUrls` disabled, all routes are prefixed with `index.php`.

| Route | Purpose |
|---|---|
| `GET /admin/login` | Login form |
| `POST /admin/login` | Start session |
| `POST /admin/logout` | End session |
| `GET /admin/` | Dashboard |
| `GET/POST /admin/pages/new` | Create page |
| `GET/POST /admin/pages/edit?id=@page/...` | Edit page |
| `GET /admin/pages/move?id=@page/...` | Move/rename form |
| `POST /admin/pages/move` | Move or rename page |
| `POST /admin/pages/clipboard` | Cut a page for pasting (or clear the clipboard) |
| `POST /admin/pages/paste` | Paste a previously cut page into the viewed level |
| `POST /admin/pages/reorder` | Move a page up or down among its siblings |
| `POST /admin/pages/delete` | Delete page (with `withDescendants=1` including its branch) |
| `GET /admin/fields` | List generic page fields |
| `GET/POST /admin/fields/new` | Create a page field |
| `GET/POST /admin/fields/edit?key=...` | Edit a page field |
| `POST /admin/fields/delete` | Delete a page field |
| `GET /admin/layouts` | List configured layouts |
| `GET/POST /admin/layouts/new` | Add a layout |
| `GET/POST /admin/layouts/edit?file=...` | Edit a layout |
| `POST /admin/layouts/delete` | Delete a layout |
| `GET /admin/types` | List configured page types |
| `GET/POST /admin/types/new` | Add a page type |
| `GET/POST /admin/types/edit?value=...` | Edit a page type |
| `POST /admin/types/delete` | Delete a page type |
| `GET /admin/contenttypes` | List configured content types |
| `GET/POST /admin/contenttypes/new` | Add a content type |
| `GET/POST /admin/contenttypes/edit?value=...` | Edit a content type |
| `POST /admin/contenttypes/delete` | Delete a content type |
| `GET /admin/users` | List configured users |
| `GET/POST /admin/users/new` | Add a user |
| `GET/POST /admin/users/edit?user=...` | Edit a user |
| `POST /admin/users/delete` | Delete a user |
| `GET/POST /admin/data/new` | Create data file |
| `GET/POST /admin/data/edit?name=...` | Edit data file |
| `POST /admin/data/delete` | Delete data file |
| `GET /admin/media?dir=...` | Browse media folder |
| `POST /admin/media/folder` | Create folder |
| `POST /admin/media/upload` | Upload files |
| `POST /admin/media/delete` | Delete file or folder (to trash) |
| `GET /admin/media/references?dir=...&name=...` | List pages and data files referencing a media file or folder |
| `GET /admin/tools` | Cache and YAML tools |
| `GET /admin/trash` | Trash (deleted pages, data files and media) |
| `POST /admin/trash/restore` | Restore a trash entry |
| `POST /admin/trash/purge` | Delete a trash entry permanently |
| `POST /admin/trash/purge_all` | Empty the trash |
| `POST /admin/pages/restore_backup` | Restore a backed-up page version |
| `POST /admin/data/restore_backup` | Restore a backed-up data file version |

Successful writes answer with `303 See Other` (POST/Redirect/GET).

## Features

- **Dashboard**: counts for pages, data files and media, quick access to common
  actions, five recently edited pages/data files, and system information with
  Herbie/PHP version, active plugins, cache sizes and writable paths.
- **Pages**: tree view showing only direct children of the selected page and
  skipping a single homepage root, with clickable folder titles and child counts
  (`?view=tree&parent=<id>`), breadcrumb and "one level up", plus a flat
  "All pages" view. Orphaned pages,
  duplicate routes and hidden/redirect/custom-route pages are marked instead
  of being hidden. The default typed front matter fields are `title`,
  `menu_title`, `excerpt`, `status`, `publish_at`, `unpublish_at`, `hidden`,
  `redirect`, `date`, `created`, `layout`, `type`, `format`,
  `keep_extension`, `content_type`, `twig`, `cached`, `tags`, `categories`
  and `authors` (site-specific fields can be added in `main.php`), and
  layout-dependent segment
  editors are unchanged; changing the layout in the page form re-renders the
  segment editors server-side without saving (posted values are kept). In
  the tree view, pages move and copy like media items: cut or copy a page,
  navigate to the target level and paste it there, optionally under a new
  file or folder name; pasting a copy creates a draft and keeps the
  clipboard. Tree rows can also be reordered with up/down buttons, which
  update the siblings' explicit sort values sequentially (file names
  and routes stay unchanged; a legacy-derived hidden state is made
  explicit so visibility cannot flip; saving a page likewise materializes
  its effective sort value when it is not set yet). Moves can optionally
  record a redirect from the old route to the new one in the central
  `redirects` map (checkbox in the move form and paste bar; branches record
  every descendant whose route changes). Entries have no admin UI yet:
  manage them by editing the `redirects` section in `site/config/main.php`
  (real pages take precedence over map entries). The flat list has no current level
  to paste into, so it keeps
  the explicit forms instead: duplicate opens a prefilled new-page draft
  with a `-copy` file name, and move opens the move form (which shows the
  page's breadcrumb trail and, for branches, the descendant count, and
  returns to the flat list afterwards). Moving a page
  with descendants moves its whole folder (the index file name stays), and
  deleting such a page requires an explicit branch confirmation and
  trashes the entire folder. The homepage branch itself cannot be moved or
  deleted. New pages are
  created as drafts; draft, scheduled, expired and invalid-schedule pages carry
  badges and, when `pages.preview.secret` is configured, a preview link in the
  list and in the page form. The parent path is a combobox on creation and
  read-only afterwards.
- **List search**: the pages, media and data lists have a `?q=` search form.
  Pages match by title or route and are shown as a flat result list; resetting
  a page search returns to the tree folder or flat view it was started from.
  Media matches folder and file names in the current directory, data matches
  file names. An empty result keeps the search form with a reset link.
- **Managed config overviews**: Page fields, Layouts, Types and Content types
  list plugin defaults plus site entries with source badges and filters.
  Plugin entries can be overridden but not deleted; deleting a site override
  restores the default.
- **Page fields**: list, create and edit generic fields in dedicated views;
  delete them from the list. The definitions are written to
  `site/config/main.php` and apply to every page.
- **Layouts**: list, add, edit and remove the layouts in `plugins.admin.layouts`.
  The file must exist in the active theme or its parent, and at least one
  segment must be entered. The list shows the layout name (without extension)
  next to the file name, and the page form's layout dropdown uses the same
  names. An empty segment key is the default segment; it is
  added automatically when only named segments were entered.
- **Types**: list, add, edit and remove page types in `plugins.admin.types`.
  Each value is lowercase and read-only after creation; the label can be changed.
  A site entry may reuse a built-in value and override its default label. The
  values populate the `type` dropdown in the page form, and legacy values remain
  selectable until the page is saved with a new type.
- **Content types**: list, add, edit and remove MIME types in
  `plugins.admin.contentTypes`. They behave like page types: site entries may
  override built-in values, values are read-only after creation, and legacy
  values stay selectable until the page is saved with a new content type.
- **Users**: list, add, edit and remove accounts in `plugins.admin.users`, including role, first name, last name and avatar. The list and the sidebar user menu show a Tabler simple avatar or an initials placeholder.
  Each account stores a `password_hash()` value, a role and a UI language; the
  language is applied at login and can still be changed for the current session.
  The user name is read-only when editing, an empty password keeps the stored
  hash, and the signed-in, last remaining or last admin user cannot be deleted.
- **Data**: create, edit, rename and delete YAML and JSON files in `@site/data` as lists
  of typed records. Records can be added and removed in the browser; unconfigured
  files stay editable as raw YAML or JSON text. Files are normalized on save
  in their own format (`Yaml::dump()` or pretty-printed JSON). Empty files
  created for orphan schemas use the configured data repository adapter's
  format (JSON by default). Configured record lists can also be edited one
  record at a time (add, edit and delete per record) instead of in a single
  whole-file form; the mode can be switched per file in the UI
  (`mode=records` / `mode=all` links in both views). Files whose format
  differs from the configured data repository adapter are marked in the list
  and are not loaded on the website. Renaming keeps the file extension and
  moves a configured data schema to the new name.
- **Media**: browse folders, create folders, upload with extension and size
  whitelist (optionally replacing existing files), rename files and folders
  in place, cut, copy and paste files and folders, preview images in a
  lightbox, open and download files, copy public
  media URLs, list the pages and data files referencing a file or folder
  before deleting it, delete files and folders including their contents. Non-image
  files show file-type specific icons. Image thumbnails are generated
  server-side into the image cache when `imagine/imagine` is installed;
  otherwise the original image is used.
- **Tools**: clear the system cache, Twig cache, image cache or published web
  assets individually or all at once, reformat a single data file (YAML or
  JSON) or all data files at once, and inspect paths and PHP version.
- **Trash and backups**: deleting a page, a data file or a media item (file or
  folder) moves it to the trash in `site/runtime/admin-trash/` instead of
  unlinking it. Restoring a trash entry requires `trash.update` plus the
  matching delete permission (`pages.delete`, `media.delete` or
  `data.record.delete`); purging permanently stays behind `trash.delete`
  (admins only). Restored entries land under a `-2` suffix when the original
  path is taken again, and are purged automatically after
  `trashRetentionDays`. Saving a page or data file and overwriting a media
  upload first copy the current file to `site/runtime/admin-backups/`; the
  page and data forms list the kept versions (`backupKeep`, `mediaBackupKeep`)
  and can restore one — the current state is backed up again before a restore.
  The page form also keeps a browser-local autosave draft and warns before
  leaving with unsaved changes.
- **Session auth**: regenerated session id, idle timeout, per-session CSRF
  token, hashed passwords only. Logged-in users can edit their own profile
  (first name, last name, avatar, language and password) from the user menu;
  the user name and role stay read-only, and changes are written to
  `site/config/main.php`.
- **Frontend bar**: edit link and logout on rendered frontend pages while
  logged in; can be disabled with `frontendBar: false`.
- **i18n**: German, English, Italian and French messages in `messages/`; the
  language is persistent per session, initialized from the user record at login
  and switchable in the sidebar.
  The selector is a native `<select>` driven by `Languages::SUPPORTED`, so it stays
  usable with any number of languages; adding one needs a message file plus one
  registry entry.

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

## Scope

The plugin intentionally has no standalone image editor (no cropping, resizing or file manipulation); images are
inserted and referenced via the media library pickers. For Markdown segment pages it provides a Milkdown-based
WYSIWYG editor as progressive enhancement over the plain textarea (bundle built on demand, see
`assets-src/milkdown/README.md`); all other formats keep their plain textareas. The built bundle
(`assets/vendor/milkdown/`) is gitignored and not part of Composer dist packages: packaged installs must
build it explicitly (`composer admin:build-editor`, requires Node/npm) or the page forms silently fall
back to plain textareas — the `admin:doctor` command reports whether the bundle is present. The Milkdown editor deliberately
handles standard Markdown only — the sole Twig concession is displaying `{{ … }}`/`{% … %}` as editable chips that
round-trip verbatim; Twig is never evaluated or resolved in the editor (no `file_url()`/`page_url()` destination
previews, pickers insert plain paths). The 2.x admin panel branch served as a reference for
the field schema; the plugin itself is implemented against the 3.x core APIs.

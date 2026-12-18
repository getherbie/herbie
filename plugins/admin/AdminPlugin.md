# Herbie Admin Plugin

Complete and concise description of what the admin plugin does and how it
works: feature scope, architecture, key decisions, routes, configuration
pointers and open work. This single document replaces the former `docs/`
folder and the feature/route prose of [README.md](README.md); exhaustive
configuration tables remain there. Code and tests are the ultimate source
of truth.

Contents: 1 Purpose · 2 Feature map · 3 Pages · 4 Data and media ·
5 Fields and schemas · 6 Users, roles and security · 7 Architecture ·
8 Key mechanisms and decisions · 9 Routes · 10 Configuration and operations ·
11 Scope and non-goals · 12 Open work

## 1. Purpose and audience

A browser-based admin area for small Herbie websites: editors maintain pages,
data records and media without FTP or Git; developers set up theme, layouts,
field schemas and users once. Built for small company sites (start, services,
team records, news pages, contact by mail) — explicitly not for large
editorial teams with approval workflows, e-commerce, comments/community,
newsletters, large multilingual sites or image-heavy teams requiring ALT-text
workflows (see §11, §12).

## 2. Feature map

| Area | Features |
|---|---|
| Dashboard | Linked counts (pages/data/media/trash), attention items (drafts, scheduled, orphans, duplicate routes, expiring trash), five recent pages/data/media files, compact system summary (version, plugins, cache sizes) |
| Frontend bar | Edit link + logout on rendered pages while logged in (`frontendBar: false` disables) |
| Pages | Tree + flat views, breadcrumbs, badges (draft, scheduled, expired, invalid schedule, hidden, redirect, route override, orphan, duplicate route, start page), CRUD, layout segment editors, preview (saved + unsaved + new), scheduling, reordering, clipboard move/copy, duplicate, move, branch operations, trash |
| Data | YAML/JSON record lists: typed whole-file editor, per-record editor, raw fallback, create a data file from a schema, format-mismatch marking, reformat single or all files from the list |
| Data schemas | Definition and maintenance of data structures (fields per data name) under Structure, including renaming a schema together with its data file; orphaned schemas (without a data file) can be removed there |
| Media | Folders, upload (whitelist/size), rename (inline modal or page), clipboard cut/copy/paste, lightbox, thumbnails, references list, recursive delete to trash |
| Managed configuration | Page fields (core and custom), layouts, page types, content types and data schemas as managed lists (plugin defaults + site overrides, source badges, filters) |
| Users | Accounts with roles, profile page, CLI management, login throttling, password reset by email |
| Tools | Clear system/Twig/image/asset caches, system paths/info |
| Protection | Trash (30 days default) + restore with per-area rights, backups before overwrites, autosave draft + dirty warning, CSRF, idle timeout |

## 3. Pages

### 3.1 Views and search

- **Tree view** shows direct children of the selected folder (single homepage
  root skipped), with clickable folder titles, child counts, breadcrumb and
  "one level up". **Flat view** lists all pages in finder order. Orphans,
  duplicate routes and hidden/redirect/override pages are badged, never hidden.
- **Search** (`?q=`) matches title and route and always shows a flat result
  list; resetting returns to the view/folder the search started from.
- **List context** (search term, view, parent folder) is carried through every
  write round trip URL-based — never in the session: forms render it as hidden
  fields, controllers read it back through the `Responder::listParams()`
  whitelist (see §8) and redirects/links re-apply it. The page edit form uses
  the `returnView`/`returnParent`/`returnQuery` variant (same pattern as the
  move dialog) to avoid colliding with the form's own `parent` folder field.

### 3.2 Editing and preview

- Layout-dependent segment editors (empty segment key = default segment);
  changing the layout re-renders the segments server-side without saving.
- **Milkdown editor** (§8, decision 7): standard Markdown only, flavor/extension
  aware, over the textarea as progressive enhancement; Twig appears only as
  verbatim chips and is never evaluated; pickers insert plain paths (no
  `data:image` URIs); uploads only via pickers/media modal, never paste/drop.
  The bundle is built on demand (`composer admin:build-editor`) and not
  committed; other formats keep plain textareas.
- **Preview:** signed saved-content links (only when `pages.preview.secret`
  is configured) and a form preview of the current, unsaved state via the
  core `PreviewPayloadStore` — the saved file stays untouched. New pages
  preview through the virtual `new-page` route.
- Parent path is a combobox on creation, read-only afterwards. Unconfigured
  front-matter keys are preserved as hidden values. Autosave keeps a
  browser-local draft; leaving with unsaved changes warns.

### 3.3 Publishing, sorting and visibility

- New pages start as drafts; `publish_at`/`unpublish_at` schedule publication
  (states are badged in the list).
- **Sorting/visibility are transitional until 4.x (decision 1):** explicit
  front-matter `sort`/`hidden` wins; legacy fallback derives both from the
  numeric file/folder prefix (`hidden`: no prefix = hidden; folder segment
  for index files). Reordering writes sequential explicit sort values (1, 2, 3…)
  and makes legacy-derived `hidden` explicit; saving/copying materializes the
  effective `sort`. File names and routes never change for sorting.
- `sort` is **never** a visible form field — only reorder actions and save-time
  materialization; a stored value rides along as a hidden unconfigured value.

### 3.4 Moving, copying, deleting

- **Tree view (decision 4):** clipboard cut/copy/paste into the opened level,
  optional rename on paste; pasting a copy creates a draft and keeps the
  clipboard. **Flat view:** explicit forms — duplicate opens a prefilled
  new-page draft (`-copy` name), move opens the move form (breadcrumb,
  descendant count for branches, returns to the flat list).
- **Branches (decision 5):** moving a page with descendants renames the whole
  folder (index name retained); deleting trashes the whole folder (restore
  brings the branch back). Direct POSTs without the explicit branch flag stay
  rejected with 409; the homepage root cannot be moved or deleted.
- Moves can optionally record old → new routes (301) in the central
  `redirects` map — checkbox in move form and paste bar; branches record every
  descendant whose route changes (§8, decision 2).

## 4. Data and media

### 4.1 Data

- Files in `@site/data` (YAML or JSON) are record lists with typed forms.
- **Whole-file editor** (all records) and **per-record editor**
  (`mode=records` / `mode=all`, switchable per file); records can be added and
  removed in the browser.
- Unconfigured files stay editable as raw YAML/JSON. Saves normalize into the
  file's own format (`Yaml::dump()` or pretty JSON). Files whose format differs
  from the configured repository adapter are marked and not loaded on the website.
- Renaming keeps the extension and moves a configured schema along. Orphan
  schemas (configured, no file) can be edited, materialized as an empty file
  (adapter format) or removed. The data list reformats single files (row menu)
  or all files (split-button dropdown in the page header).

### 4.2 Media

- Folder browsing/creation, uploads with extension/size whitelist and optional
  overwrite (with backup), rename in place (modal or standalone page),
  cut/copy/paste via session clipboard, lightbox preview, open/download,
  copy public URL, recursive delete to trash, file-type icons.
- Image thumbnails are generated into the image cache when `imagine/imagine`
  is installed; otherwise the original is served.
- A references view lists the pages/data files referencing a file or folder.
  Deleting asks back with the reference count when the file or folder is
  still referenced.

## 5. Fields and schemas

Schemas live as JSON files under `site/config/data/` (plugin defaults in
`config.php` are merged underneath): page fields in `page-fields/<key>.json`,
record fields in `schemas/<file>.json` (loaded as
`plugins.admin.dataSchemas.<file>.config`). Managed overviews and their
workflows (defaults vs. site overrides, source badges, filters): [README.md](README.md),
Field schemas. Internally, `FieldService` dispatching (`values()` /
`displayValues()`) and the `element` macro (`templates/_fields.twig`) carry
every type; matrix columns recurse through the same conversion.

| Group | Types | Storage / validation |
|---|---|---|
| Text-like | `text`, `textarea`, `email`, `url`, `tel`, `password` | Strings; `email`/`url`/`tel` validated (url also accepts absolute paths like `/contact`); optional `pattern` (fully anchored) |
| Numeric | `number`, `range` | `int`/`float`, empty = `''`; optional `min`/`max`/`step` enforced server-side |
| Date/time | `date`, `datetime` | `YYYY-MM-DD` / `YYYY-MM-DDTHH:MM` |
| Boolean/choice | `checkbox`, `dropdownlist`, `radiolist`, `checkboxlist`, `togglegroup` | Bool / validated selection(s) against `items`; `togglegroup` = single selection as toggle buttons |
| Lists/structured | `multitext`, `matrix`, `yaml`, `label` | String lists; rows of typed columns; arbitrary YAML; read-only value |
| Page/media | `pagelayout`, `pagetype`, `contenttype`, `pageformat`, `mediaimage` | Option lists resolved from layouts/page types/content types/formats/media files |

- One unified field registry (`plugins.admin.pageFields`): the structural core
  properties are marked entries in the same list (fixed key, not deletable;
  label, group, enabled switch and — except for title/layout/type — widget
  type are editable). Field definitions only describe the field itself;
  which fields a page shows is assigned on the page type definitions
  (`pageTypes.<type>.fields`) — the single assignment source, covering the
  optional core fields and the custom fields alike — with new fields
  unassigned until added to a page type there. A site page type definition
  replaces a plugin default definition wholesale. Any field can be hidden
  in all page forms with `'enabled' => false` — stored values are preserved
  like unconfigured front matter, assignments are kept — except the
  mandatory fields `title`/`layout`/`type`, which steer the page form
  itself (required title, segments, scope), always stay enabled and shown,
  and are never part of an assignment. The layout is not part of field
  visibility: it stays a presentation concern (segment editors). A stored
  (non-empty) value keeps its field visible so it stays editable. Pages
  without a `type` (or with a type that is no longer managed) use
  `defaultPageType`.
  Changing the page type re-renders the form server-side (same preview
  mechanism as a layout change). All definition sources (plugin defaults,
  plugin `pageFields`/`commonFields` declarations and site config) pass
  through the same normalization in `FieldService` (plugin-declared common
  fields are system fields shown on every page type).
- Selections and YAML are validated before writing; invalid values produce
  field errors, never 500s. `color` normalizes to lowercase `#rrggbb`.
- Default page fields: `title`, `menu_title`, `excerpt`, `status`, `publish_at`,
  `unpublish_at`, `hidden`, `redirect`, `date`, `created`, `modified`, `layout`, `type`,
  `format`, `keep_extension`, `content_type`, `twig`, `cached`, `tags`,
  `categories`, `authors`. `status` uses `togglegroup` (published/draft);
  `redirect` stays `text` because stored values may be relative routes
  without leading slash (e.g. `doc/introduction`), which a `url` field would
  reject in browser and server alike.
- `date` remains a plain date field. `created` and `modified` are datetime
  fields (group Info) showing the effective timestamps; leaving them
  unchanged is not an override (the writer preserves `created` and stamps
  `modified` on save), changing them overrides the automatic values.
- `sort` is the one deliberate exception: excluded from page fields and
  rejected when creating one (§3.3).
- Demo: the website ships a `demo` schema + record (one field per type) under
  `/admin/data` to try every type; `hero_image` starts empty because no media
  files are committed.

## 6. Users, roles and security

- **Accounts:** `password_hash()` only (legacy scalar hash = admin); plain-text
  passwords are rejected at plugin init. User record: `password`, `email`
  (optional), `language`, `firstName`, `lastName`, `avatar` (media path or
  http(s) URL), `role`, `readOnly` (optional bool, default false). User
  names are read-only after creation.
- **Roles:** configurable map (`admin`, `editor` by default); permission keys
  are exact, `prefix.*` or `*`, checked server-side per route. The signed-in
  user, the last remaining user and the last admin cannot be deleted.
- **Read-only accounts** (`readOnly => true`, user-form checkbox or
  `admin:create-user --read-only`): orthogonal to the role. GET requests
  behave exactly as the role permits (forms open and can be filled); the
  central guard in `AdminPlugin::handle()` rejects every non-safe method
  (POST; login/logout/language exempt) with 403 before dispatch — every
  writing handler requires POST + CSRF, so no GET rendering can persist
  anything. Password-reset mails/consumption are refused for read-only
  accounts, and a read-only account does not count as a remaining
  `users.update` manager in the last-admin guards. Intended for public
  demo accounts and for new users before they are enabled.
- **Session auth:** regenerated session id on login, idle timeout
  (`sessionTimeout`), per-session CSRF token on every POST, HTTPS required.
- **Login throttling:** persistent per user name and per client IP
  (`site/runtime/admin-login-throttle/attempts.json`; delete the file to unlock
  early — server access required). Generic lockout messaging avoids revealing
  whether an account exists.
- **Password reset by email:** public `/admin/password/forgot` +
  `/admin/password/reset`; identifier is user name or email. Tokens are stored
  hashed with expiry (default 1 h) and atomically single use (matched and
  removed in one locked update; restored if saving the new password fails) under
  `site/runtime/admin-password-reset/`; requests are throttled per identifier
  and IP; the confirmation is always the same generic message. Mail goes via
  PHPMailer (`phpmailer/phpmailer` ^7.0 — the same requirement as the contact
  plugin) using `plugins.admin.mail` (SMTP or `mail.file` transport for
  development/tests). The login stores a password fingerprint in the session:
  a hash change (reset or profile change) ends other sessions, the acting
  session is refreshed. `admin:reset-password` CLI stays as fallback.
- **Unique emails:** an address may belong to only one account (case-insensitive,
  enforced in `DataSchemaService` for UI and CLI alike); keeping an account's
  existing address is always allowed, so legacy duplicates remain savable.
- **Profile:** signed-in users edit first name, last name, avatar, language
  and password (current password required to change it); user name and role
  stay read-only.
- **CLI:** `admin:create-user` (password prompted or `--password`; `--role`,
  `--language`, `--email`, `--read-only`), `admin:reset-password`, `admin:list-users`,
  `admin:doctor` (users, roles, config, directory writability, editor bundle).
- **Write safety:** path segments are restricted (traversal/absolute paths and
  unknown extensions rejected), page/data writes are atomic (temp file +
  rename + cache invalidation), upload file names are sanitized.

## 7. Architecture

| Area | Responsibility |
|---|---|
| `AdminPlugin` | Wiring of all services/controllers, central `ROUTES` table, permission gate, pre-auth routes (`login`, `language`, `password/forgot\|reset`) |
| Controllers (`pages/`, `media/`, `data/`, `dataschemas/`, `fields/`, `pagefields/`, `fieldtypes/`, `layouts/`, `pagetypes/`, `contenttypes/`, `users/`, `trash/`, `tools/`) | One controller per domain plus `AuthController`, `PasswordResetController`, `DashboardController`; managed lists share `ManagedControllerBase` |
| Services | `PageService`, `MediaService`, `DataService`, `DataSchemaService`, `FieldService`, `TrashService`, `RedirectsService`, `ManagedConfigService`, `MilkdownContext`, tools/layout/type services |
| Support (`support/`) | `Responder` (rendering, URLs, flashes, error mapping, `listParams()`), `Session`, `FrontendBar`, `IconRenderer`, `UploadLimits`, `Languages` |

- **Routing triples must stay in sync:** `AdminPlugin::ROUTES`,
  `Responder::urls()` and `RoleService::ROUTE_PERMISSIONS`. Tests pin
  ROUTES ↔ permissions (including handler actions via reflection) and URL-map
  completeness against every dispatched route.
- **Config writes** go through `JsonEntityStore`/`JsonSectionStore`
  (`plugins/admin/data/`): one JSON file per entity or section under
  `site/config/data/`, written atomically (temp file + rename) under a
  file lock, with a backup of the previous version under
  `site/runtime/admin-backups/config-data/` (last five versions, via
  `TrashService`). `users.json` holds credentials and is written `0600`;
  deployments generate it from the committed `users.dist.json`
  (placeholder hash replacement). Copies of the managed sections still
  present in `main.php` are ignored by the loader (the JSON files are
  the only source; no migration path — the plugin is new). The core
  assembles the sections with `SiteConfigDataLoader` (compiled cache in
  `runtime/cache/system/site-config.php`, bypassed in debug mode).
- Stack: one PSR-15 middleware, explicit controller actions (no dynamic
  dispatch), native sessions, vendored Tabler CSS (MIT), no bundled JS
  libraries. The only PHP dependency is PHPMailer for reset mail.
- i18n: de/en/it/fr message files; the language selector is a native select
  driven by `Languages::SUPPORTED`. Adding a language needs a message file
  plus one registry entry.

## 8. Key mechanisms and decisions

| # | Decision | Essence |
|---|---|---|
| 1 | Explicit `sort`/`hidden`, legacy fallback until 4.x | Explicit front matter wins; admin writes values explicitly (no renames); `sort` never a visible field; fallbacks removed in 4.x without migration command |
| 2 | Central redirect map instead of stub pages | Core middleware resolves the `redirects` config map before page resolution (real page wins, preview exempt, chains at runtime, cycles fall through, external targets allowed); admin records 301s opt-in on move/paste and collapses chains/shadow entries when writing |
| 3 | Preview via payload store | Form state is validated like a save and stored under a preview token; resolver substitutes it — saved file untouched; new pages use the virtual `new-page` route |
| 4 | UX split: tree = clipboard, flat = forms | Each view uses its natural target model; delete available in both (branch confirmation shows descendant count) |
| 5 | Branches as folders | Branch move = folder rename, branch delete = whole folder to trash; direct POSTs without branch flag stay 409; homepage root exempt |
| 6 | Prioritization | Lives in §12 (single source); no unconditional P0 items remain |
| 7 | Milkdown as progressive enhancement | Markdown segments only, flavor-aware; Twig only as verbatim chips, never evaluated; no `data:image` picker URLs, no editor paste/drop uploads (pickers/media modal only) |

Mechanism notes:

- **List context (§3.1)** is URL-based by design: `Responder::listParams()` reads
  a per-module whitelist (`CONTEXT_KEYS`) from hidden form fields or the URL;
  forms render it back from the `listParams` context array, redirects merge it.
  Deliberately not session state (per-tab correctness, no stale contexts).
- **Sorting** in the repository is depth-first by effective `sort`, then natural
  file name; orphans/cycles are appended safely.
- **Clipboards** (pages and media) are separate session clipboards, invisible
  across modules.
- **Trash and backups:** deletes move pages/data/media (incl. folders and whole
  branches) to `site/runtime/admin-trash/`; restore requires `trash.update`
  plus the matching delete permission, purging requires `trash.delete`;
  collisions land under a `-2` suffix, entries older than
  `trashRetentionDays` are deleted permanently via the
  `POST /admin/trash/purge_expired` action — viewing the trash list is a
  pure GET and never purges. Page/data saves and media overwrites first copy the
  current file to `site/runtime/admin-backups/` (keep counts `backupKeep` /
  `mediaBackupKeep`); restores back up the current state again. Saving a page
  without changes is a no-op: the file stays untouched and no backup is made.

## 9. Routes

With `niceUrls` disabled, all routes are prefixed with `index.php`.
Successful writes answer `303 See Other` (POST/Redirect/GET).

| Route | Purpose |
|---|---|
| `GET /admin/login` | Login form |
| `POST /admin/login` | Start session |
| `POST /admin/logout` | End session |
| `POST /admin/language` | Switch UI language |
| `GET /admin/` | Dashboard |
| `GET/POST /admin/password` | Own profile and password |
| `GET/POST /admin/password/forgot` | Request a password reset mail |
| `GET/POST /admin/password/reset` | Set a new password from the emailed token link |
| `GET /admin/pages` | Page list (tree/flat view, search) |
| `GET/POST /admin/pages/new` | Create page |
| `GET/POST /admin/pages/edit?id=@page/...` | Edit page |
| `GET /admin/pages/move?id=@page/...` | Move/rename form |
| `POST /admin/pages/move` | Move or rename page |
| `POST /admin/pages/clipboard` | Cut a page for pasting (or clear the clipboard) |
| `POST /admin/pages/paste` | Paste a previously cut page into the viewed level |
| `POST /admin/pages/reorder` | Move a page up or down among its siblings |
| `POST /admin/pages/delete` | Delete page (with `withDescendants=1` including its branch) |
| `POST /admin/pages/preview` | Preview the current form state (including unsaved changes) |
| `POST /admin/pages/restore_backup` | Restore a backed-up page version |
| `GET /admin/pagefields` | List generic page fields |
| `GET /admin/fieldtypes` | Readonly reference of usable field types (page/data, constraints) |
| `GET/POST /admin/pagefields/new` | Create a page field |
| `GET/POST /admin/pagefields/edit?key=...` | Edit a page field |
| `POST /admin/pagefields/delete` | Delete a page field |
| `GET /admin/layouts` | List configured layouts |
| `GET/POST /admin/layouts/new` | Add a layout |
| `GET/POST /admin/layouts/edit?file=...` | Edit a layout |
| `POST /admin/layouts/delete` | Delete a layout |
| `GET /admin/pagetypes` | List configured page types |
| `GET/POST /admin/pagetypes/new` | Add a page type |
| `GET/POST /admin/pagetypes/edit?value=...` | Edit a page type |
| `POST /admin/pagetypes/delete` | Delete a page type |
| `GET /admin/contenttypes` | List configured content types |
| `GET/POST /admin/contenttypes/new` | Add a content type |
| `GET/POST /admin/contenttypes/edit?value=...` | Edit a content type |
| `POST /admin/contenttypes/delete` | Delete a content type |
| `GET /admin/users` | List configured users |
| `GET/POST /admin/users/new` | Add a user |
| `GET/POST /admin/users/edit?user=...` | Edit a user |
| `POST /admin/users/delete` | Delete a user |
| `GET /admin/data` | List data files (search) |
| `GET/POST /admin/data/create_file` | Create a data file from an existing schema |
| `GET/POST /admin/data/edit?name=...` | Edit data file |
| `POST /admin/data/delete` | Delete data file |
| `POST /admin/data/reformat` | Reformat a data file (`name`), or all data files (`name=__all__`) |
| `GET/POST /admin/data/record_new` | Add a record |
| `GET/POST /admin/data/record_edit?name=...&index=...` | Edit a record |
| `POST /admin/data/record_delete` | Delete a record |
| `POST /admin/data/restore_backup` | Restore a backed-up data file version |
| `GET /admin/dataschemas` | List data schemas (with/without data file) |
| `GET/POST /admin/dataschemas/new` | Define a new data schema |
| `GET/POST /admin/dataschemas/edit?name=...` | Edit a data schema (renaming it also renames its data file) |
| `POST /admin/dataschemas/delete` | Remove an orphaned data schema |
| `GET /admin/media?dir=...` | Browse media folder |
| `POST /admin/media/folder` | Create folder |
| `POST /admin/media/upload` | Upload files |
| `GET/POST /admin/media/rename` | Rename a file or folder (modal or page) |
| `POST /admin/media/clipboard` | Cut, copy or clear the media clipboard |
| `POST /admin/media/paste` | Paste the clipboard into the current folder |
| `POST /admin/media/delete` | Delete file or folder (to trash) |
| `GET /admin/media/references?dir=...&name=...` | List pages and data files referencing a media file or folder |
| `GET /admin/tools` | Cache tools and system info |
| `POST /admin/tools/clear` | Clear caches (`target`: system, twig, images, assets or all) |
| `POST /admin/tools/cache` | Clear the system cache |
| `POST /admin/tools/twig_cache` | Clear the Twig cache |
| `GET /admin/trash` | Trash (deleted pages, data files and media) |
| `POST /admin/trash/restore` | Restore a trash entry |
| `POST /admin/trash/purge` | Delete a trash entry permanently |
| `POST /admin/trash/purge_expired` | Delete expired trash entries (older than `trashRetentionDays`) |
| `POST /admin/trash/purge_all` | Empty the trash |

## 10. Configuration and operations

Exhaustive configuration tables (users, roles, mail/reset limits,
session/throttle, page fields, layouts, page types, media and backup limits):
[README.md](README.md). Routes: §9 above.
Essentials:

- Enable the plugin and configure at least one `password_hash()` user; deploy
  with HTTPS. Never commit real credentials — hashes only, secrets from the
  environment.
- Password reset needs an SMTP transport in `plugins.admin.mail` (or
  `mail.file` for development/tests) and an email address on the account.
- Milkdown bundle is built on demand (`composer admin:build-editor`); without
  it page forms fall back to textareas and `admin:doctor` reports it.
- Local mail inspection: the repo `compose.yml` provides a Mailpit service
  (SMTP `127.0.0.1:1025`, UI http://127.0.0.1:8025; plain SMTP, no TLS/auth).
- Tests: `composer qa` = `qa:check` (lint, CS, Twig-CS, PHPStan, Deptrac) +
  `qa:test`, which runs the suites fastest-first — unit, integration, website,
  acceptance. Acceptance tests mutate the fixture site and restore its config
  per test (including removing generated `site/config/data/` JSON files);
  if a run was interrupted, reset the fixture
  (`git checkout -- tests/_data/site/config/main.php`, remove
  `tests/_data/site/config/data/`, clear runtime preview/throttle state)
  before judging failures.

## 11. Scope and non-goals

Out of scope for the MVP: image editor/crop/resize, Twig/template editor or
plugin/theme installer, a general settings surface, backup/export/import
buttons, inline editing on the frontend, approval workflows, e-commerce,
comments, newsletters and multi-site i18n content (see §12 for the prioritized
list of what may come later).

## 12. Open work

**P1**

1. **2FA (TOTP)** — reset-by-email exists and can serve as recovery channel.
2. **Bulk actions** in the page list (publish/hide; later delete/move).
3. **Persistent media metadata (ALT text)** per file — today set only per
   insertion in the editor picker, with no storage or reuse.
4. **Full-text/global search** — today title/route (pages) or file name in the
   current directory (media/data).
5. **Approval workflow / audit log** — today only draft/published + time window.

**P2:** contact-form inbox; field type packages 2/3 (`tags` chip UX,
`file`/`files`, `page`, `slug`; then `array`, `images`, `upload`);
copyright registry; redirect-map administration UI; menu builder; SEO default
fields; content i18n/hreflang; drag-and-drop reordering and collapsible menu
groups; image editor; Twig/template editor + installer; general settings UI;
backup/export/import; trash entry preview/detail page; frontend inline editing.

**Open audit findings:** three move/copy concepts and terminology across
modules; native `confirm()` dialogs everywhere (no unified modal component);
duplicated route derivation
(`PageService::expectedRoute` mirrors core
logic); no concurrent-edit protection (last save wins); reorder rewrites all
siblings; only index pages can be parents (undiscoverable for non-index
branches); per-module clipboards invisible to each other; orphan actions
without level context;
no first-run setup UI (first user via CLI only); no internal link integrity for
page routes; no search-index administration; README/website-docs duplication
drift; CHANGELOG unreleased section format.

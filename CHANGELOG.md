# Change Log
All notable changes to this project will be documented in this file.

## [Unreleased]

### Added
- Admin theme: falls back to the system color scheme (`prefers-color-scheme`) when no valid `herbie-admin-theme` value is stored or storage is unavailable, instead of always starting light; a stored toggle choice still wins.
- Website head: `page.excerpt` now feeds meta/`og:description` (site-wide fallback; all documentation pages gained a one-sentence excerpt), plus canonical/`og:url`, complete OG tags (`og:title`, `og:type`, `og:site_name`, `twitter:card`), an Atom feed link, and schema.org JSON-LD (`WebSite`/`Organization` on the start page, `TechArticle` + `BreadcrumbList` on documentation pages, none on error pages).

### Changed
- Performance: `PageFactory::newPageTree()` builds the page tree in linear instead of quadratic time (measured ~52× faster for 1,000 pages, same tree order), and page lists read only the front matter of a page file instead of the whole body.
- Website: search/error pages get `noindex, follow`; the sitemap lists only indexable pages (hidden/`no_search` excluded).
- Website documentation: `~~~` fences throughout the page properties page; contents/search pages renamed «Markdown Syntax»/«Search Page» (unique titles).

### Fixed
- `UrlManager::createAbsoluteUrl()`: drops the query/fragment inherited from the request host when `urls.origin` is unset, keeping canonicals clean.

## [3.7.1] - 2026-12-19

### Fixed
- `Application::version()` derives the version from Composer's runtime metadata instead of the removed `Application::VERSION_SEMVER` constant, which reported `3.6.0` in the 3.7.0 release.

## [3.7.0] - 2026-12-19

### Added
- Admin page types: the `fields` list of a page type now assigns the optional core fields (such as `excerpt`, `tags` or `status`) together with the custom fields — previously core fields showed on every page type and could only be hidden globally with `'enabled' => false`. The mandatory fields `title`/`layout`/`type` and plugin-declared common fields (e.g. the search plugin's `no_search`) still always show and are never listed; a stored value still keeps its field visible, and pages without a managed `type` use the default page type's assignment. The page type form shows the assignable core and custom fields as one checklist (new types start with all optional core fields pre-selected), and the field list shows where each field is used.
- Admin list tables (pages, page fields, page types, layouts, content types, data schemas, data files and records, users, media, trash, backups and the field-type reference) render as stacked cards below the md breakpoint instead of squeezed, sideways-scrolling tables: each row shows its primary cell first, then the labelled values, with the row actions as the footer. The pages list keeps its tree depth indentation in tree view only. Page headers likewise stack the breadcrumb above the actions on small screens instead of squeezing them into one row.

### Changed
- **Breaking (admin plugin, config storage):** the admin-managed sections of `site/config/main.php` (`.users`, `.roles`, `.pageFields`, `.layouts`, `.pageTypes`, `.contentTypes`, `.dataSchemas` and the root `redirects` map) now live as JSON files under `site/config/data/` (`users.json`, `roles.json`, `layouts.json`, `content-types.json`, `redirects.json`, `page-fields/<key>.json`, `page-types/<value>.json`, `schemas/<name>.json`) and are assembled into the same `plugins.admin.*` config keys by `SiteConfigDataLoader` (compiled cache in `runtime/cache/system/site-config.php`, bypassed in debug mode). The admin panel writes those JSON files (atomically, with backups under `runtime/admin-backups/config-data/`) and `PhpConfigEditor` is removed; `site/config/main.php` stays the slim bootstrap config for core settings, environment-dependent values and secrets. Copies of those sections still present in `main.php` are ignored — the JSON files are the only source (the admin plugin is new, so no migration path is provided; `admin:doctor` warns about ignored sections). Because `users.json` holds credentials, it is written `0600` and stays out of version control: the committed `users.dist.json` is the template, and deployments copy it and replace the placeholder hashes (CI does this from the configured secrets). `admin:create-user` gained a `--password-hash` option for provisioning.
- **Breaking (admin plugin):** page type definitions are atomic now — a site definition under `plugins.admin.pageTypes` replaces the plugin default definition for that type wholesale instead of merging into it — and `plugins.admin.pageTypes.<type>.fields` is the complete list of assignable fields shown for the type. Update site configs: add the desired optional core fields to each type's `fields` list (the shipped `page` default lists them all). The admin UI writes the new shape.
- **Breaking (admin plugin):** the 2.x config alias `plugins.admin.show_raw_data` is no longer accepted; use `plugins.admin.showRawData`.

### Fixed
- Admin `admin:doctor`: fixed the Milkdown bundle path (was one directory too deep).
- Admin data schemas: selection and nested matrix columns are now rejected (could never hold a value).
- Admin password reset: links now use `urls.origin` (request host as fallback); `admin:doctor` warns when unset.
- Admin media: copy refuses top-level symlinks instead of following them out of the media root.

## [3.6.0] - 2026-12-15

### Added
- Admin page fields: field definitions only describe the field itself; which custom fields a page shows is assigned on the page type definitions (`plugins.admin.pageTypes.<type>.fields`) — the single assignment source — with new fields unassigned until added to a page type and plugin-declared common fields (e.g. the search plugin's `no_search`) treated as system fields shown on every page type. The structural core fields are marked entries in the same unified `plugins.admin.pageFields` registry (fixed key, not deletable, no page-type assignment; label, group, enabled and — except title/layout/type — widget type are editable), and any field (core or custom) can be hidden in all page forms with `'enabled' => false` (stored values are preserved, type assignments are kept), which is how slim sites trim unused fields; the mandatory fields `title`/`layout`/`type` always stay enabled. A stored value always stays visible so it remains editable, pages without a `type` use `plugins.admin.defaultPageType`, and changing the page type re-renders the form like a layout change. The field list shows where each field is used, and all definition sources pass through one normalization in `FieldService`.

- Admin data schemas are now managed under Structure (`/admin/dataschemas`): defining and editing data structures is admin work, while Content > Data only maintains data files and records (including creating a file from an existing schema).

### Changed
- **Breaking (admin plugin, routes/permissions):** the data schema actions moved from `/admin/data/new`, `/admin/data/edit_orphan`, `/admin/data/remove_orphan` and `/admin/data/create_empty` to `/admin/dataschemas` (new/edit/delete) and `/admin/data/create_file`; the permission keys `data.schema.*` are replaced by `dataschemas.*` (creating a data file from a schema now requires `data.record.create`). Renaming a data file/schema likewise moved from `/admin/data/rename` (content area) into the data schema edit form, because the file name is the identifier templates and code refer to — editors can no longer rename data files.
- **Breaking (admin plugin):** the page type definitions move from `plugins.admin.types` to `plugins.admin.pageTypes` (matching `contentTypes`). Rename the key in `site/config/main.php`; the admin UI writes the new key.
- **Breaking (admin plugin, routes/permissions):** the page type actions moved from `/admin/types` to `/admin/pagetypes`, and the permission keys `types.*` are replaced by `pagetypes.*` (matching the `plugins.admin.pageTypes` config key). Custom roles using the old keys must be updated in `site/config/main.php`.
- **Breaking (admin plugin, routes/permissions/config):** the page field actions moved from `/admin/fields` to `/admin/pagefields`, the permission keys `fields.*` are replaced by `pagefields.*`, and the config key `plugins.admin.fields` is renamed to `plugins.admin.pageFields`. Update the key and custom roles in `site/config/main.php`; the admin UI writes the new key.
- **Breaking (admin plugin, routes/permissions):** the field type reference moved from `/admin/fields/types` to `/admin/fieldtypes` and now requires the `fieldtypes.view` permission instead of `fields.view`. Custom roles must be granted `fieldtypes.view` to keep access.
- **Breaking (admin plugin):** the data schema definitions move from `plugins.admin.data` to `plugins.admin.dataSchemas` (matching the `/admin/dataschemas` section). Rename the key in `site/config/main.php`; the admin UI writes the new key.
- **Breaking (admin plugin):** the shipped page type defaults are trimmed to `page` only. Define further types (e.g. `navigation`, `search`, `rss`) in `site/config/main.php` under `plugins.admin.pageTypes`.
- Admin interface branding: now presents as **Herbie CMS** (previously Herbie Admin), with the full version shown next to the logo and the current user's role in the user chip.

### Fixed
- Admin data schemas: renaming a schema whose data file cannot be moved now rolls the schema entry back, keeping `main.php` and the data file consistent.
- Admin data schemas: the `dataschemasHint` hint text was missing in all UI languages (the raw translation key was shown).

## [3.5.0] - 2026-12-13

### Added
- PSR-20 Clock support: `herbie\SystemClock` implements `Psr\Clock\ClockInterface`, the container registers the PSR-20 interface (injectable by plugins), and `psr/clock ^1.0` is a new dependency.
- A custom PSR-20 clock can be passed to `herbie\Application` as fourth constructor argument (like cache and logger); without one, `herbie\SystemClock` is used with the `pages.timezone` config as before.
- A custom PSR-7 server request can be passed to `herbie\Application` as fifth constructor argument (`serverRequest:`), built with the HTTP implementation of your choice (for example `\Laminas\Diactoros\ServerRequestFactory::fromGlobals()`). Without one, Herbie creates the request from the PHP globals using an installed PSR-17 implementation as before; that built-in creation is deprecated since 3.5.0 and will be removed in 4.0.
- The PSR-17 factories used by Herbie (response, server request and stream) can be passed to `herbie\Application` (`responseFactory:`, `serverRequestFactory:`, `streamFactory:`); without them, Herbie discovers an installed implementation (Diactoros, Guzzle, Nyholm or Slim) as before.
- New system plugin `admin`: session login with idle timeout, per-session CSRF tokens and `password_hash()` credentials (plain text rejected), tree-aware page list with breadcrumbs, page create/edit/move/delete, schema-driven editors with typed front matter fields, layout segments and data records, media management, cache and YAML tools, a frontend edit bar and English/German messages. Configure it under `plugins.admin.*` in `site/config/main.php`.
- Admin `pages` view: media-style folder navigation (`?view=tree&parent=<id>`) with breadcrumb and a flat "All pages" fallback. Orphaned pages, duplicate routes and hidden/redirect/custom-route pages are marked; move and delete checks follow the full descendant chain.
- Admin roles `admin` and `editor`: every account has a role, admins keep unrestricted access and editors manage pages, media and existing data records. Design/configuration, user, tool and data-schema areas are denied server-side and hidden in the UI; legacy users without `role` stay admins.
- Configurable admin roles and permissions: `plugins.admin.roles` defines named roles with `label`/`labelKey` and permission keys (exact, `namespace.*` or `*`); site config extends or overrides the defaults. `plugins.admin.defaultRole` sets the role for newly created accounts (`editor`). All admin routes are guarded by permission keys with server-side 403 responses.
- Read-only admin accounts (`'readOnly' => true` in a user record, the user-form checkbox, or `admin:create-user --read-only`): the user can log in and open/fill every form their role permits, but every POST (writing) request is rejected with 403 server-side — for public demo accounts and for new users before they are enabled. Password-reset mails are not sent to read-only accounts. The trash expiry purge is now the explicit POST action `trash/purge_expired` instead of an automatic side effect of viewing the trash list (GET), so listing the trash never deletes anything.
- Plugins can declare page fields for the admin plugin with `pageFields` in their `config.php`. The admin plugin merges the fields of all enabled plugins; entries in `plugins.admin.fields` still take precedence. The search plugin contributes `no_search` this way.
- Admin profile page: logged-in users can change their first name, last name, avatar, language and password. The user name and role stay read-only; the changes are stored in `site/config/main.php`.
- Admin data: JSON data files (`.json`) can be created, listed and edited like YAML files; configured records are saved back in the file's own format (pretty-printed JSON), and empty files created for orphan schemas use the configured data repository adapter's format.
- Admin data: record-level editing: configured record lists can be edited one record at a time (add, edit or delete a single record) instead of in a single whole-file form; the mode can be switched per file in the UI.
- Admin CLI commands `admin:reset-password`, `admin:list-users` and `admin:doctor` complement `admin:create-user` for password recovery, user overviews and configuration checks.
- Admin list search: the pages, media and data lists can be filtered with a `?q=` search form (pages by title or route, media and data files by name in the current directory); the empty-result state keeps the search form with a reset link, and for pages the reset returns to the tree folder or flat view the search was started from.
- Admin data: data files can be renamed from the list (extension is kept; a configured data schema moves to the new name).
- Admin tools: the Cache & assets card now uses one target select instead of separate buttons, and the tool buttons are smaller (`btn-sm`).
- Admin publishing: the admin creates new pages as drafts by default and marks draft, scheduled, expired and invalid-schedule pages in the page list.
- Admin preview links: the admin links to the preview from the page list and the page form when a secret is configured.
- Admin page form: title fields on top, publishing and visibility in a sidebar, content segments grouped by the selected layout (shown by layout name, without file extension; changing the layout re-renders the segment editors server-side without saving; segments not defined by the layout are marked as not rendered), a sticky save bar, and a parent-path combobox that is read-only when editing an existing page.
- Admin safety net: deleting pages, data files and media items moves them to a trash (`site/runtime/admin-trash/`, purged after `plugins.admin.trashRetentionDays`, default 30 days) from where they can be restored (with `trash.update` plus the matching delete permission; editors included by default) or deleted permanently (admins only); restores of taken paths use a `-2` suffix. Saving pages and data files and overwriting media uploads first back up the current file (`site/runtime/admin-backups/`, kept `plugins.admin.backupKeep` resp. `mediaBackupKeep` versions); the page and data forms list the versions and can restore one in the browser.
- Admin page form autosave: the form keeps a browser-local draft with a restore banner and warns before leaving with unsaved changes, so a closed tab or an expired session no longer loses typed content.
- Admin pages: tree-view rows can be reordered with up/down buttons; the siblings' explicit `sort` front matter values are renumbered sequentially (file names and routes stay unchanged, a legacy-derived hidden state is made explicit, and saving a page materializes its effective sort value when absent).
- Admin page preview: the page form preview shows the current unsaved content, including for new pages (which preview under a virtual route without creating a file); creating a page now persists all posted segments.
- Admin move redirects: moving or renaming pages (move form or clipboard paste) can optionally record redirects from the old routes to the new ones in the central `redirects` map.
- Admin pages: pages can be duplicated from the list into a prefilled draft with a `-copy` file name. Moving and deleting whole branches is supported (the branch folder moves or is trashed as one; direct requests without the explicit branch flag stay refused). In the tree view pages move and copy media-style via cut/copy/paste into the viewed level (copy creates a draft and keeps the clipboard); the flat list keeps the explicit move form (with breadcrumb trail, descendant count and return to the flat list) and the prefilled duplicate draft, because it has no current level to paste into.
- Central route redirects: the new `redirects` setting maps routes without a page to a target route/URL (optionally with a status code); chains are resolved to their final target and preview requests are never redirected.
- `herbie\FlatFilePageWriter` stamps the `created` and `modified` front matter timestamps (ISO 8601 in the PSR-20 clock's timezone; the container passes the registered clock): provided parseable values override, otherwise `created` is preserved or backfilled from the file time and `modified` is stamped on every write. Updates without content changes leave the file untouched. The read-side fallbacks in `FlatFilePagePersistence` are unchanged.

### Fixed
- `render_exception()` now escapes the exception message, file path and trace with `htmlspecialchars()` instead of printing them raw (XSS / information leak in the production error output).
- Casting a root `herbie\PageTree` to string no longer crashes on its missing menu item, and `PageList::getPageTrail()` now caches one trail per requested route instead of returning the first trail for every route; `PageList::addItem()` invalidates the cached page tree and trails. `PageTree::getMenuItem()` is now typed `?Page`, and the `PageList` iterator generics were corrected from `int` to the route-string keys the list actually uses.
- The JSON data repository now validates its directory like the YAML repository: both throw a `SystemException` on first `load()`/`loadAll()` when the data directory does not exist or is not readable, instead of the JSON repository silently skipping the check (constructing the repository during container wiring no longer fails requests that never load data).
- `HERBIE_DEBUG` is now parsed as a boolean (`filter_var(..., FILTER_VALIDATE_BOOLEAN)`), so `HERBIE_DEBUG=false` no longer enables debug mode by being a truthy string.
- `herbie\Container::get()` now throws the new `herbie\ContainerNotFoundException`, which implements PSR-11's `NotFoundExceptionInterface` (previously a `Psr\Log\InvalidArgumentException` was thrown, which neither PSR-11 exception interface covers); `has()` now also reports stored `null` values as present.
- `herbie\FileCache` now applies PSR-16 TTL semantics: `has()` returns `false` for expired entries, and `set()` with a zero or negative TTL removes the item and returns `true` instead of storing it as never expiring.
- `di_constructor_params_from_container()` keeps constructor argument positions aligned: untyped, union-typed, builtin and non-whitelisted parameters now receive their declared default value (or `null`) as a placeholder instead of being skipped (which shifted all following arguments) or crashing on union types.
- Preview pages built by `herbie\PreviewPayloadStore` are now created through `herbie\PageFactory`, so they carry the slug generator and configured timezone like regular pages (slug-dependent helpers on preview pages previously threw `BadMethodCallException`); write failures while storing a preview now throw instead of returning a token for a payload that was never written.
- The preview token tag is now 16 hex characters (64 bit) instead of 4 (16 bit); already issued preview tokens stop validating and expire within one TTL window.
- Preview tokens now carry a per-token random nonce (`expires.nonce.tag`), so two previews of the same route created within the same second no longer overwrite each other's payload; nonce-less legacy tokens remain valid until they expire.
- Admin password-reset tokens are now consumed atomically: matching and removing the token happen in one locked state update, so concurrent requests with the same token cannot both change the password. If saving the new password fails after claiming, the token is restored for a retry with the same link.
- `herbie\FileLogger` uses `Psr\Log\LoggerTrait` and validates log levels in `log()` itself, throwing `Psr\Log\InvalidArgumentException` for unknown levels as PSR-3 requires.
- `herbie\Assets` keeps its counter, sort state and published-files list per instance instead of in static properties, so separate instances (and long-running workers) no longer share stale state.
- `herbie\PageList::shuffle()` uses a Fisher-Yates permutation instead of a coin-flip `uksort()` comparator, which did not define a valid order.
- `herbie\TwigStringLoader` now treats namespaced Markdown files (e.g. `@plugin/markdown/README.md`) as template references instead of string templates, so Twig's `source()` (and `include()`) resolve them through the filesystem loaders instead of returning the literal name. Plain string templates ending in `.md` remain unchanged.

### Changed
- **Breaking (admin plugin, routes/permissions):** reformatting data files moved from the Tools page to the Data module (`POST /admin/data/reformat` instead of `POST /admin/tools/reformat`; single files via the row menu, all files via the page header). The route now requires `data.record.update` instead of `tools.reformat`, so editors who may write data records can reformat, too.
- **Breaking (admin plugin):** the config key `plugins.admin.credentials` is now `plugins.admin.users`, matching the `users` routes and permissions. `UserService::credential()` is now `UserService::user()`; `DataSchemaService::saveCredential()` is now `savePasswordHash()`. Existing site configs must rename the key.
- Admin default roles (`admin`/`editor`, incl. the editor's new `trash.view`/`trash.update` rights) are now defined in `RoleService` code instead of the plugin `config.php` defaults, and the plugin discovery cache fingerprint now includes each plugin's `config.php` — permission updates therefore apply without manually clearing the cached plugin defaults. Site-configured roles in `plugins.admin.roles` still override the defaults per role.
- **Breaking:** `psr/log` raised from `^1.1` to `^3.0`. Custom logger implementations must use the PSR-3 v3 signatures (`string|\Stringable $message`, `: void` return types); `herbie\FileLogger` is updated accordingly.
- **Breaking:** `psr/http-message` raised from `^1.0` to `^2.0`. Custom PSR-7 message and stream implementations must use the v2 signatures; `herbie\FileRangeStream` already complies, and the supported discovery implementations (Diactoros, Guzzle, Nyholm, Slim) all support v2.
- **Breaking:** Symfony components (`console`, `finder`, `yaml`, `process`) raised from `^6.4` to `^7.4` (requires PHP >= 8.2). Custom console commands must use the `#[AsCommand]` attribute to define name and description; the `$defaultName`/`$defaultDescription` properties are no longer read.
- Admin page form: `created` and the new `modified` field are datetime fields showing the effective timestamps (hints explain the automatic values; unchanged values are not overrides, changed ones override). Saving a page without changes creates no backup and does not touch the file. Invalid date/datetime values now render as field errors (400) instead of an unhandled exception.

## [3.4.0] - 2026-12-05

### Added
- Plugin templates in the `plugin` Twig namespace can be overridden by the active theme. Place overrides under `themes/<theme>/plugins/...`, mirroring the `@plugin/...` path (for example `themes/mytheme/plugins/contact/templates/form.twig` overrides `@plugin/contact/templates/form.twig`). The lookup order is active theme, `themeParent`, then the default plugin directory.
- Page publishing workflow: pages can be drafts (`status: draft`) or published (the default when `status` is missing), with optional `publish_at`/`unpublish_at` windows evaluated in `pages.timezone`. Invalid timestamps fail closed, so the page stays unpublished; a page is only public when all its ancestors are public at the same time, and `hidden` remains a navigation-only flag.
- Signed preview URLs for non-public pages: appending `?preview=<token>` renders a draft, scheduled or expired page without cache and with `no-store`, `noindex` and `no-referrer` headers. Tokens are derived from `pages.preview.secret` with a lifetime of `pages.preview.ttl` seconds (default 3600) and are site-wide while valid; no token is valid without a secret. The `preview-url` console command prints such a URL.

### Changed
- Data repositories load and parse data files lazily and cache the parsed result per request; page lists now parse only front matter instead of full page segments. **Breaking:** `FlatFilePagePersistence::findAll()` no longer returns a `segments` key (use `findById()` for segments), and `YamlDataRepository::scanDir()` was removed.
- Page file scans, the filtered page list, page tree data and site data are memoized per request, and the search cache is tokenized per page (file mtime) instead of by the newest page globally, so editing one page no longer invalidates all search results. The website template config now enables the Twig cache in production.
- The built-in output templates moved from `templates/snippets/` to `templates/`. The Twig functions `image()`, `file_link()`, `link_file()`, `link_download()`, `mail_link()`, `link_mail()`, `menu_breadcrumb()`, `menu_list()` and `menu_pager()` default to `@template/...`, and `herbie_info()` uses `@template/herbie_info.twig`. The Twig namespace `snippet` and the Herbie alias `@snippet` still point to `templates/` as deprecated aliases; `@template` is now also a Herbie alias.

### Deprecated
- The Twig function `snippet()` is deprecated since 3.3.0 and will be removed in 4.0: use Twig's `include_only()` instead. Both render without the current context. The Twig namespace `snippet` and the Herbie alias `@snippet` are deprecated as well; use `@template` instead.

### Documentation
- The Twig reference describes the `template` parameter as a Twig template instead of an "aliased path" and uses `@template/...` in defaults and examples. The cheatsheet documents reusable templates with `include_only()` instead of `snippet()`. The website's `site/snippets/` directory is now `site/partials/`.

## [3.3.0] - 2026-11-28

### Added
- Twig functions `page_url()`, `page_link()`, `file_link()` and `mail_link()` follow the `<object>_<result>` naming scheme. `page_url(route, absolute: true)` replaces `url_abs()`. `page_link()` and `file_link()` accept `absolute: true` for the configured origin; `file_link()` additionally accepts `download: true`, which appends `?download` for media files.
- Twig functions `css_render()` and `js_render()` output the registered assets and pair with `css_add()` / `js_add()`.
- Twig function `file_url()` accepts `absolute: true`. `UrlManager::createAbsoluteWebUrl()` creates the absolute URL of a file below the web root.
- Config option `urls.origin` sets a fixed origin for absolute URLs in `page_url()`, `page_link()`, `file_url()`, `file_link()` and `sitemap.xml`. If empty, the current request is still used.
- Contact plugin: `contact_form()` is the new name of `contact()`.
- The integration suite renders all Twig examples from the documentation and checks that their string literals use single quotes; examples that cannot run in the test site are marked with `~~~twig no-test`.
- The integration suite checks the Twig reference data against the functions, filters and tests registered in the test site.
- The integration suite checks the syntax of PHP, YAML, JSON and Bash examples in the documentation; `no-test` now applies to any code fence.

### Deprecated
- The Twig functions `url_rel()`, `url_abs()`, `link_page()`, `link_file()`, `link_download()` and `link_mail()` are deprecated since 3.3.0 and will be removed in 4.0. They still behave as before. `link_download()` keeps adding `/media/` itself; replace it with `file_link('/media/x.pdf', 'Label', download: true)`. `image()`, `file_url()` and `imagine()` keep their names.
- The Twig functions `css_out()` and `js_out()` are deprecated since 3.3.0 and will be removed in 4.0: use `css_render()` and `js_render()`. They still behave as before.
- Contact plugin: `contact()` is deprecated since 3.3.0 and will be removed in 4.0: use `contact_form()`. The `csrf_token()` Twig function is deprecated as well and will be removed in 4.0; `contact_form()` passes the token to its template as the `csrf_token` variable.

### Documentation
- Updated the Twig function reference, the images-and-files, cheatsheet, Markdown and special-pages guides to the new function names. The Imagine plugin keeps `imagine()` and `|imagine`.
- Updated the Contact README, the contact page and the plugin templates to the new function names.
- Corrected required parameters and defaults in the Twig function reference data. The reference tables now label required parameters as `[required]` and show empty defaults as `''`. String defaults and code examples consistently use single quotes.

### Fixed
- `QueryBuilder::order()` now sorts items implementing `ArrayAccess`, such as `Page` objects from `site.page_list`.
- Imagine plugin: `imagine()` and `|imagine` now resolve paths exactly like `file_url()`: paths below the media route (`/media/...` or `media/...`) are read from `@media`, every other path from the web root. Media images get cache files below `media/`, web-root images below `web/` in the cache directory, so files with the same path cannot collide. Paths with `..` are rejected; repeated slashes and backslashes are normalized. **Behavior change:** bare paths such as `portrait.jpg` used to refer to `@media` and now refer to the web root; use `/media/portrait.jpg` or `media/portrait.jpg` for media files.
- `urls.origin` must be a scheme and host without path, query, fragment or userinfo; a port is allowed. Invalid values are rejected instead of producing malformed absolute URLs.

## [3.2.1] - 2026-11-25

### Fixed
- `file_url()` takes the named argument `download: true` instead of an options array (`{download: true}`), like other Twig functions.
- `Application::VERSION_SEMVER` reported `3.1.0` in the 3.2.0 release.
- `MediaMiddleware` sends `Cache-Control: max-age=86400` instead of `public, max-age=86400`. Shared caches no longer store media files that are requested with an `Authorization` header, e.g. files protected by `HttpBasicAuthMiddleware`.

## [3.2.0] - 2026-11-25

### Added
- Markdown plugin: `plugins.markdown.extensions` adds CommonMark extension classes on top of the selected flavor; extension options can be passed through `plugins.markdown.commonmark`.
- `MediaMiddleware` serves `@media` under the public media URL `urls.media` (by default `/media/...`) on every SAPI. Types a browser can display are sent inline, everything else as attachment; `?download` forces a download. Hidden files, PHP files and SVG/HTML inline delivery are blocked. `Content-Length` and `X-Content-Type-Options: nosniff` are sent. A single HTTP byte range is supported (`206 Partial Content`, `416` if it cannot be satisfied, `Accept-Ranges: bytes`), so seeking in video and audio works; several ranges in one request are answered with the whole file; `If-Range` is honored. `HEAD` requests get the headers without a body. Files are sent with `ETag`, `Last-Modified` and `Cache-Control: public, max-age=86400`; conditional requests (`If-None-Match`, `If-Modified-Since`) are answered with `304 Not Modified`.
- Twig function `file_url()` returns the public URL of a file: paths below `/media/` are served by Herbie, every other path is relative to the web root. The option `download` appends `?download`.
- `herbie\FileRangeStream` is a read-only PSR-7 stream for a byte range of a file.
- `UrlManager::createWebUrl()` creates the URL of a file below the web root. It never contains the script name.
- Imagine plugin: `imagine()` and `|imagine` accept the public media URL (`/media/photo.jpg`) in addition to a path relative to `@media`.
- Responses are emitted in chunks of 1 MB and flushed after each chunk, so large media files are streamed instead of being loaded into PHP memory. This applies to all responses, not only to files.

### Changed
- `DownloadMiddleware` is replaced by `MediaMiddleware`. **Breaking:** `components.downloadMiddleware.route` and `components.downloadMiddleware.storagePath` are removed; files are always served from `@media` under `urls.media`. Files are sent as attachment only for non-displayable types or with `?download` (the former middleware sent no `Content-Disposition`). Unknown file types are now delivered as `application/octet-stream` attachment instead of failing.
- `link_download()` creates `/media/...?download` URLs. `link_file()` and `image()` resolve paths through `file_url()` and add the base URL, so `link_file("a.pdf")` renders `href="/a.pdf"`.
- `web/media/` is no longer shipped. Files in an existing `web/media/` are still delivered by the web server and take precedence over `site/media`.

### Deprecated
- The route `/download/...` redirects (301) to `/media/...?download` and will be removed in 4.0. In the code it is marked with `@deprecated` in `MediaMiddleware` and its test.
- The markdown flavor `markdown-extra` is deprecated and logs a warning; it still works for compatibility. Use `commonmark` or `gfm` instead.

### Fixed
- Imagine plugin: `plugins.imagine.cachePath` is a web-relative path below `@web`. Generated images are written there independent of the current working directory, and the generated URLs use the same path. Invalid values (absolute paths, `..` above the web root) throw an `InvalidArgumentException`.
- Pagination: `Pagination` and `QueryBuilder::paginate()` read the current page from the `page` query parameter automatically. `Pagination` and `QueryBuilder::paginate()` accept an optional `$page` argument to override it.
- `handle_internal_webserver_assets()` now passes requests for files that are missing below the web root to the application, so media files below `site/media` are reachable under the CLI server. A missing asset such as a `.css` file now returns the application's 404 page instead of an empty 404 response. Paths outside the web root are handled by the application as well, which checks them itself.

## [3.1.0] - 2026-11-22

### Added
- `herbie\Cache` adds `remember()` for versioned PSR-16 entries. Rendered pages, page lists and search use page-file mtimes (`Finder::pagesModified()`, `herbie_pages_modified`); markdown edits apply on the next request.
- `herbie\CacheInvalidArgumentException` implements `Psr\SimpleCache\InvalidArgumentException`.

### Changed
- `Application::getCache()` returns `herbie\Cache`, still PSR-16 compatible.
- `psr/simple-cache` raised from `^1.0` to `^3.0`; custom PSR-16 implementations need typed signatures.
- `FileCache` stores serialized data in `<key>` files instead of `md5(key).cache` JSON; old entries are ignored and `clear()` removes all files in the cache directory.
- CD publishes only from `refs/heads/3.x`; `3.x-develop` no longer triggers a release.

### Fixed
- Page-list cache keys include `@page`, avoiding poisoning by absolute paths.
- `FileCache`/`NullCache` validate strict PSR-16 keys (`[A-Za-z0-9_.]`, 1–64, excluding `.`/`..`); `FileCache` writes via temp file + `rename()`.
- `setMultiple()`/`deleteMultiple()` return `false` if any operation fails.
- `FileCache` overwrites existing entries on Windows via `unlink()` before `rename()`.

### Deprecated
- Injecting `Psr\SimpleCache\CacheInterface` still resolves to `herbie\Cache` but is deprecated; inject `herbie\Cache` instead.

### Documentation
- Added Website Starter demo links and a third hero CTA with theme styles.

## [3.0.1] - 2026-11-20

### Fixed
- The page tree now preserves the order of the page list when a section's index page has a higher number prefix than its siblings.

### Documentation
- Extending is split into focused pages with seven plugin examples, including Video Embeds. Special Pages now shows complete examples for `sitemap.xml`, `atom.xml` and `robots.txt`.

## [3.0.0] - 2026-11-20

### Added
- Static architecture analysis with Deptrac (`deptrac.php`, `composer qa:check:deptrac`), which is part of `composer qa`. It ensures that the core does not depend on plugins and that plugins only use the public extension API.
- New `spaceless` Twig filter. It replaces the Twig filter of the same name that is deprecated since Twig 3.12 and keeps the output of existing templates unchanged.
- Code style checks with php-cs-fixer (PER-CS 3.0, replaces phpcs/PSR-12) and Twig-CS-Fixer, and a PHP lint script. All three run first in `composer qa` and in CI.
- Composer scripts are grouped under a `qa:*` prefix. `composer qa` runs everything, `qa:check:*` the static checks, `qa:test:*` the Codeception suites and `qa:fix:*` the fixable code-style rules.
- Theme conventions: templates, `@theme` assets and icons are resolved from the active theme with one parent theme as fallback, configured with `themeParent` (default: `default`). Theme assets are published under `/assets/themes/<theme>/`.
- New Twig function `html_attributes()` that serializes and escapes HTML attributes. Attributes with `null` or `false` values are omitted, `true` renders a boolean attribute, and names are escaped. `link_file`, `link_page`, `link_download`, `image`, `menu_breadcrumb` and `menu_pager` render their HTML with Twig snippets (`templates/snippets/`) and accept a `template` parameter for custom overrides.
- The contact form is protected by a signed double-submit CSRF token (stateless, no server session), a self-hosted ALTCHA proof-of-work, configurable honeypot fields, form-age checks and a per-IP rate limit. A sender copy can be enabled with `plugins.contact.copy.enabled`. The secrets `plugins.contact.csrf.secret` and `plugins.contact.captcha.secret` are required, the form fails to render if they are empty or still a placeholder. Mail is sent with PHPMailer, SMTP settings are under `plugins.contact.smtp`.
- The search plugin renders results from the rendered page content, highlights the search terms, requires all terms to match and supports an exact phrase search (`?exact=1`). Pages with `no_search: true` are excluded. Results are cached with `plugins.search.useCache`.
- Markdown fenced code blocks are protected from segment and HTML block parsing.

### Changed
- **Breaking:** Minimum PHP version raised from 8.0 to 8.3. Supported versions: 8.3, 8.4, 8.5, 8.6.
- Version bumped to 3.0.0 (new major line).
- **Breaking:** `psr/container` raised from `^1.1` to `^2.0` (PSR-11 2.0). `herbie\Container::get()` now declares the return type `mixed`. Plugins that implement `Psr\Container\ContainerInterface` themselves must add `mixed` as the return type of `get()`, and plugins that require `psr/container ^1.x` must widen their constraint.
- **Breaking:** All plugins (system, Composer, local) are activated with one list, `enabledPlugins`; `enabledSysPlugins` is removed. Plugins load in list order instead of system, Composer, local; `CORE` stays first, `LOCAL_EXT`, `APP_EXT` and `SYS_INFO` last. On duplicate Twig functions, filters or tests the last plugin wins. If a name exists in several sources, local beats Composer beats system. Unknown names and incomplete plugin configs are logged as warnings.
- **Breaking:** Plugins are marked with `#[herbie\Plugin('name')]` and found by scanning the PHP files in the plugin directory (one level deep, via tokenizer). `config.php` is optional and only returns defaults; `apiVersion`, `pluginName`, `pluginClass` and `pluginPath` are removed from it, each plugin entry gets `pluginFile`. Local plugins are loaded by Herbie, no `require_once` needed. Outside debug mode the discovery is cached in `site/runtime/cache/system/plugins.php`, renewed when plugins change and cleared by `clear-files`. New classes: `herbie\Plugin`, `herbie\PluginDiscovery`.
- **Breaking:** The packages of the plugins `imagine`, `markdown`, `rst` and `textile` are optional (`imagine/imagine` moves to `suggest`). For each enabled plugin install `imagine/imagine`, `league/commonmark`, `doctrine/rst-parser` or `netcarver/textile`. Plugins declare needs with `#[Plugin('markdown', requires: ['league/commonmark' => '^2.10'])]`; a missing or wrong package throws an exception that names what to install, instead of logging an error and returning the text unchanged. New requirement: `composer/semver`.
- **Breaking:** The global functions `herbie\load_plugin_config()`, `herbie\load_plugin_configs()` and `herbie\load_composer_plugin_configs()` are removed, `herbie\PluginDiscovery` replaces them.
- **Breaking:** `simplecontact` and `simplesearch` are now system plugins named `contact` and `search` (`herbie\plugins\contact\ContactPlugin`, `herbie\plugins\search\SearchPlugin`). Remove `getherbie/plugin-simplecontact` and `-simplesearch` from `composer.json`. The new names apply to `enabledPlugins`, config (`plugins.contact.*`, `plugins.search.*`), Twig functions (`contact()`, `search_form()`, `search_results()`), translation categories and CSS classes (`.contact*`, `.plugin-search-*`). The `config` wrapper is gone (`plugins.simplecontact.config.recipient` is now `plugins.contact.recipient`, likewise `template` and the search settings `formTemplate`, `resultsTemplate`, `useCache`). Template defaults are `@plugin/contact/templates` and `@plugin/search/templates`, not `@vendor/getherbie/plugin-simple*/templates`.
- **Breaking:** The plugin `rest` is renamed to `rst`, this applies to the name in `enabledPlugins`, the config (`plugins.rst.*`), the Twig filter and function `rst`, the class `herbie\plugins\rst\RstPlugin` and the page format. `page.format` is now `rst` instead of `rest`. Files with the extension `.rst` are recognized as before.
- **Breaking:** The suffix `Sys` is removed from the class names of the system plugins: `DummyPlugin`, `ImaginePlugin`, `MarkdownPlugin`, `TextilePlugin` (before `…SysPlugin`). The namespace `herbie\sysplugins` is renamed to `herbie\plugins` and the alias `@sysplugin` to `@plugin` (the Twig namespace `sysplugin` to `plugin`).
- **Breaking:** Abstract plugin base classes get the prefix `Abstract`: `herbie\Plugin` is now `herbie\AbstractPlugin` (plugins must `extend AbstractPlugin`) and `herbie\sysplugins\ParserPlugin` is now `herbie\plugins\AbstractParserPlugin`. The name `herbie\Plugin` is now the attribute that marks a plugin.
- **Breaking:** The markdown plugin uses `league/commonmark` instead of `erusev/parsedown` / `erusev/parsedown-extra`. The new option `plugins.markdown.flavor` selects the markdown dialect: `commonmark` (default), `gfm` or `markdown-extra`. An unknown value falls back to `commonmark`. Options for the CommonMark environment are passed with `plugins.markdown.commonmark`.
- **Breaking:** `Alias::get()` resolves only a leading alias and only as a whole segment. An unknown alias throws an `InvalidArgumentException` instead of being returned unchanged; previously `strtr()` replaced every occurrence anywhere in the string, so `@siteother/x` resolved to the path of `@site`. Paths without a leading alias are still returned unchanged. The Twig tests `path_readable` and `path_writable` share this method, so they raise an exception for an unknown alias instead of evaluating to `false`.
- PSR-17 factory selection in `ContainerBuilder` deduplicated via `preferredPsr17Package()`.
- Page files are sorted naturally instead of lexicographically: `2-foo.md`, `9-foo.md`, `10-foo.md` (before: `10-foo.md`, `2-foo.md`, `9-foo.md`). Number prefixes no longer need to be zero-padded.
- `UTF8_BOM` constant is now defined at file scope in `FlatFilePagePersistence`.
- **Breaking:** Twig renames. The filter `format_size` is now `format_bytes`, the function `link_media` is now `link_download`, and the tests `file_readable` and `file_writable` are now `path_readable` and `path_writable`.
- **Breaking:** Twig parameter changes. `link_file` and `link_download` take `attribs` before `info`. The parameters `delim`, `pos` and `info` are now `delimiter`, `position` and `show_info`, `menu_pager` takes `prefix` instead of `limit`, and the parameter `iterator` of `query` is now `data`. The `link_mail` template fallback is removed, errors are handled like in the other link functions.
- **Breaking:** The framework's CSS classes and tokens are prefixed with `herbie-` and `--herbie-`. Theme tokens (for example `--surface`) and vendor tokens (`--altcha-*`) stay unchanged. Custom CSS that targets the old names must be adapted.
- **Breaking:** An empty `theme` value is rejected with an error when the config is loaded. Before, templates, assets, icons and `css_classes()` interpreted it differently.
- **Breaking:** The contact field `antispam` is replaced by honeypot fields, see `plugins.contact.honeypots`.
- **Breaking:** The `test` option of the imagine plugin is replaced by the per-collection flag `cache` (default: `true`).
- The search plugin option `plugins.search.usePageCache` (previously unused) is replaced by `plugins.search.useCache`.
- The code uses PHP 8.3 features: readonly classes, constructor property promotion, typed class constants, `#[Override]`, `#[SensitiveParameter]` and `json_validate()`.
- `Page` gets the `SlugGenerator` from `PageFactory` instead of a static property. Static caches in `Application`, `FlatFilePagePersistence` and the data repositories are now instance state or removed.
- Dependencies upgraded: Twig 3.6 to 3.30, PHPStan 2, Slim, Imagine, Laminas, nyholm and netcarver packages. The default Docker image uses PHP 8.3. macOS tests in CI run only on release tags and on manual dispatch.

### Documentation
- The Twig pages no longer list Twig's built-in filters, functions, tags and tests. They link to the official Twig documentation and document only Herbie's own additions.
- The Contents chapter was revised: examples use the default layout extension, special pages set `layout: ""` and `content_type`, the page variable reference exists only once, and the Markdown page no longer duplicates the CommonMark option reference.
- The Layouts page now documents `.twig` layout files, the layout extension configured with `fileExtensions.layouts`, and rendering segments with `content.<id>|raw` instead of the outdated `content()` function.
- The remaining layout examples in the Contents chapter, the First Steps chapter and the cheat sheet follow the same conventions.
- The Indepth chapter now matches the implementation: route middleware regular expressions are not anchored automatically, query builder examples use the hash format for numeric values, the removed `visible` filter is no longer listed, `twigify` is documented, and the event descriptions are corrected.
- The cheat sheet uses the query builder's `order()` method instead of the non-existent `sortBy()`. The Indepth page files use the same `1-index.md` naming as the other chapters.
- The parameter of the Twig functions `url_abs` and `url_rel` is marked as required. It was documented with an empty default, but `UrlManager::createUrl()` has never resolved an empty route to the current route. The `TODO` in `createUrl()` promised exactly that, so it is replaced by a description of what the method does.
- The Plugins page lists the optional Composer package of each system plugin and distinguishes system, Composer and local plugins. The list no longer shows author and version and links Contact and Search to GitHub, with plain links left-aligned below the description.
- The icons in the plugin buttons inherit the text color, so they match the label in the light and the dark theme.
- The documentation website was redesigned (hero, dark mode, mobile navigation, logo, favicon) and highlights Twig and Apache examples. The Recipes section and the System Info page were removed, the Themes and layouts, Middlewares, Extending, Markdown and Search pages were revised.

### Removed
- `herbie\plugins\markdown\HerbieParsedownExtra`, the PHP 8.3 compatibility workaround for ParsedownExtra.
- **Breaking:** The unused global functions `herbie\path_normalize()`, `herbie\defined_constants()` and `herbie\time_format()`. `time_format()` was an exact duplicate of `date_format()`, use that instead.
- **Breaking:** The global functions `herbie\defined_classes()`, `herbie\defined_functions()` and `herbie\get_callable_name()`. They were only used by `SystemInfoPlugin` and are now private methods of that class.

### Fixed
- Local plugins are discovered in `site/extend/plugins` again. `paths.plugins` points to Herbie's own plugin directory since 3.0 and was also used as the local plugin directory, so system plugins were discovered twice and local plugins were ignored. Local plugins now use the new setting `paths.localPlugins`, whose default is `SITE_PATH/extend/plugins`. An overridden `paths.plugins` is respected when the system plugins are relocated.
- Raw HTML blocks in markdown pages are kept intact again. CommonMark ends an HTML block at the first empty line, so such blocks are protected before parsing. Indented code samples that contain HTML stay code blocks, as before.
- The error handler answered with an HTML error page for every request, including routes that serve XML such as a feed or a sitemap, so the client received a document with the wrong root element. Such routes now receive an XML error document. In all other cases the `Content-Type` header now describes the body that is actually sent. **Breaking:** `ErrorHandlerMiddleware` requires a `PageRepositoryInterface` and a `UrlManager` in the constructor.
- `UrlManager::parseRequest()` now caches the parsed request when a route rule matches.
- Cache directory is created with mode 0755 instead of 0644.
- Website tests create `site/config/main.php` from `main.dist.php` on startup so they run without a committed config.
- `site.created` returns the latest page creation date as documented. The defaults of the site variables `charset` and `locale` are corrected.
- `PageList::shuffle()` keeps the routes of the pages, and `Pagination` accepts an empty list and any iterable.
- The query builder supports array values in the hash format (OR conditions), applies `offset` after filtering, does not change the configured limit in terminal methods, and `count()` works without a prior `all()`.
- A middleware chain without an end throws a `LogicException` with a readable message instead of a `TypeError`.
- A `Finder` without configured extensions returns no files instead of every file in the page directory.
- Search results include hidden pages unless they are marked with `no_search`.
- Assets are republished when the source is newer than the copy, so edited stylesheets show up on the next request.
- The script URL is detected on the PHP 8.3 CLI server for paths such as `/atom.xml`.
- `YamlDataRepository` no longer shares its scanned files with other repositories, a `JsonDataRepository` could return YAML files.
- The frontmatter regex is non-greedy, and the markdown format is detected for `.md` files.
- The contact form no longer uses the removed `FILTER_SANITIZE_STRING`, sends plain text mail that keeps line breaks, redirects after submitting and throws an exception if the contact page is configured with `cached: true`.
- The `strftime()`-based time formatting was replaced with `date()`.

### Security
- `FileCache` restricts deserialization to scalar/array values (`allowed_classes => false`).
- `handle_internal_webserver_assets()` prevents path traversal outside the base directory.
- `FlatFilePagePersistence::findById()` restricts access to the page root.
- Contact SMTP credentials are kept out of version control: `site/config/main.dist.php` is the tracked template, `main.php` is gitignored and filled via CI secrets.
- Contact form: mail header injection is prevented, see Added for CSRF and bot protection.

## [2.2.0] - 2025-05-23

### Added
- New `twigify` Twig filter to render a string with Twig
- New `twigify` Twig function to render a string with Twig

## [2.1.0] - 2025-04-13

### Added
- Support for PHP 8.3
- Support for Docker and Docker Compose

### Fixed
- Failed WebsiteCest

## [2.0.0] - 2023-01-02

See https://github.com/getherbie/herbie/issues/82.

## [1.1.0] - 2018-10-27
- Remove Composer minimum-stability
- Bump php version requirement to 5.6
- Fix phpcs code issues

## [1.0.1] - 2016-09-24
### Added
- CHANGELOG.md
- Throw Exception if plugins path not exist
- Moved config, messages, plugins and system folders to src folder

## [1.0.0] - 2016-03-25
- Release of Version 1.0.0

## [0.x] - 2014-11-11 to 2016-03-10

The releases `v0.5.0`, `v0.5.1`, `v0.6.0`, `v0.6.1`, `v0.7.0`, `v0.8.0`, `v0.8.1`, `v0.8.2`, `v0.8.3`, `v0.8.4`, `v0.8.5` and `v0.8.6` predate this changelog, which was introduced with 1.0.1. See the [Git tags](https://github.com/getherbie/herbie/tags) for their history.

---

`Added` for new features.  
`Changed` for changes in existing functionality.  
`Deprecated` for once-stable features removed in upcoming releases.  
`Removed` for deprecated features removed in this release.  
`Fixed` for any bug fixes.  
`Security` to invite users to upgrade in case of vulnerabilities.

---

The format is based on [Keep a Changelog](http://keepachangelog.com/) 
and this project adheres to [Semantic Versioning](http://semver.org/).

[Unreleased]: https://github.com/getherbie/herbie/compare/v3.7.1...HEAD
[3.7.1]: https://github.com/getherbie/herbie/compare/v3.7.0...v3.7.1
[3.7.0]: https://github.com/getherbie/herbie/compare/v3.6.0...v3.7.0
[3.6.0]: https://github.com/getherbie/herbie/compare/v3.5.0...v3.6.0
[3.5.0]: https://github.com/getherbie/herbie/compare/v3.4.0...v3.5.0
[3.4.0]: https://github.com/getherbie/herbie/compare/v3.3.0...v3.4.0
[3.3.0]: https://github.com/getherbie/herbie/compare/v3.2.1...v3.3.0
[3.2.1]: https://github.com/getherbie/herbie/compare/v3.2.0...v3.2.1
[3.2.0]: https://github.com/getherbie/herbie/compare/v3.1.0...v3.2.0
[3.1.0]: https://github.com/getherbie/herbie/compare/v3.0.0...v3.1.0
[3.0.1]: https://github.com/getherbie/herbie/compare/v3.0.0...v3.0.1
[3.0.0]: https://github.com/getherbie/herbie/compare/v2.2.0...v3.0.0
[2.2.0]: https://github.com/getherbie/herbie/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/getherbie/herbie/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/getherbie/herbie/compare/v1.1.0...v2.0.0
[1.1.0]: https://github.com/getherbie/herbie/compare/v1.0.1...v1.1.0
[1.0.1]: https://github.com/getherbie/herbie/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/getherbie/herbie/compare/v0.5.0...v1.0.0
[0.x]: https://github.com/getherbie/herbie/tags

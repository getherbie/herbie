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
- Admin page types: the `fields` list now also assigns optional core fields (`excerpt`, `tags`, `status`, …); mandatory `title`/`layout`/`type` and plugin common fields (e.g. `no_search`) always show and are never listed, stored values keep their field visible, and pages without a managed `type` use the default page type's assignment; the form shows core + custom fields as one checklist (new types pre-select all optional core fields) and the field list shows where each field is used.
- Admin lists: all list tables render as stacked cards below the md breakpoint (primary cell first, then labelled values, actions as footer; pages keep tree indentation in tree view only), and page headers stack the breadcrumb above the actions on small screens.

### Changed
- **Breaking (admin, config storage):** admin-managed `main.php` sections (`.users`, `.roles`, `.pageFields`, `.layouts`, `.pageTypes`, `.contentTypes`, `.dataSchemas`, `redirects`) now live as JSON under `site/config/data/` (`users.json`, `roles.json`, `layouts.json`, `content-types.json`, `redirects.json`, `page-fields/<key>.json`, `page-types/<value>.json`, `schemas/<name>.json`), assembled by `SiteConfigDataLoader` into the same `plugins.admin.*` keys (compiled cache in `runtime/cache/system/site-config.php`, bypassed in debug); remaining copies in `main.php` are ignored (`admin:doctor` warns, no migration path — the admin plugin is new), `PhpConfigEditor` is removed, the panel writes atomically with backups under `runtime/admin-backups/config-data/`, `users.json` is `0600`/gitignored (template `users.dist.json`, deployments fill hashes from secrets), and `admin:create-user` gained `--password-hash`.
- **Breaking (admin):** page type definitions are atomic — a site definition replaces the plugin default wholesale; `plugins.admin.pageTypes.<type>.fields` is the complete assignable-fields list (add desired core fields; the shipped `page` default lists them all); the admin UI writes the new shape.
- **Breaking (admin):** alias `plugins.admin.show_raw_data` removed; use `plugins.admin.showRawData`.

### Fixed
- Admin `admin:doctor`: Milkdown bundle path fixed (was one directory too deep).
- Admin data schemas: selection and nested matrix columns are now rejected (could never hold a value).
- Admin password reset: links use `urls.origin` (request host fallback); `admin:doctor` warns when unset.
- Admin media: copy refuses top-level symlinks instead of following them out of the media root.

## [3.6.0] - 2026-12-15

### Added
- Admin page fields: definitions describe only the field; assignment happens via `plugins.admin.pageTypes.<type>.fields` (new fields unassigned, plugin common fields like `no_search` are system fields always shown); core fields are fixed entries in the unified `plugins.admin.pageFields` registry (not deletable, no assignment; label/group/enabled and — except `title`/`layout`/`type` — widget type editable); any field can be hidden with `'enabled' => false` (values and assignments kept), mandatory fields always stay enabled, stored values stay visible, pages without `type` use `plugins.admin.defaultPageType`, type changes re-render like layout changes, the field list shows usage, and all sources pass through `FieldService` normalization.
- Admin data schemas live under Structure (`/admin/dataschemas`) for defining/editing schemas; Content > Data maintains data files and records only (including creating a file from a schema).

### Changed
- **Breaking (admin, routes/permissions):** data schema actions moved from `/admin/data/new|edit_orphan|remove_orphan|create_empty` to `/admin/dataschemas` (new/edit/delete) + `/admin/data/create_file`, permission keys `data.schema.*` → `dataschemas.*` (creating a data file now requires `data.record.create`); data file/schema renaming (`/admin/data/rename`) moved into the schema form (file name is the identifier) — editors can no longer rename data files.
- **Breaking (admin):** page type definitions moved `plugins.admin.types` → `plugins.admin.pageTypes`; rename the key in `site/config/main.php` (admin UI writes the new key).
- **Breaking (admin, routes/permissions):** page type actions `/admin/types` → `/admin/pagetypes`, permission keys `types.*` → `pagetypes.*`; custom roles must be updated in `site/config/main.php`.
- **Breaking (admin, routes/permissions/config):** page field actions `/admin/fields` → `/admin/pagefields`, keys `fields.*` → `pagefields.*`, config `plugins.admin.fields` → `plugins.admin.pageFields`; update site config and custom roles (admin UI writes the new key).
- **Breaking (admin, routes/permissions):** field type reference `/admin/fields/types` → `/admin/fieldtypes`, now requires `fieldtypes.view` instead of `fields.view`; grant it to custom roles.
- **Breaking (admin):** data schema definitions moved `plugins.admin.data` → `plugins.admin.dataSchemas`; rename the key in `site/config/main.php` (admin UI writes the new key).
- **Breaking (admin):** shipped page type defaults trimmed to `page` only; define further types (e.g. `navigation`, `search`, `rss`) under `plugins.admin.pageTypes`.
- Admin branding: presents as **Herbie CMS** (previously Herbie Admin), with full version next to the logo and the current user's role in the user chip.

### Fixed
- Admin data schemas: renaming rolls the schema entry back when its data file cannot be moved, keeping `main.php` and the data file consistent.
- Admin data schemas: missing `dataschemasHint` text added in all UI languages (raw key was shown).

## [3.5.0] - 2026-12-13

### Added
- PSR-20 Clock: `herbie\SystemClock` implements `Psr\Clock\ClockInterface`, the container registers it (injectable by plugins), `psr/clock ^1.0` is a new dependency, and a custom clock can be passed to `herbie\Application` as fourth argument (default: `SystemClock` with `pages.timezone`).
- Custom PSR-7 request as fifth `Application` argument (`serverRequest:`, built with the HTTP implementation of your choice, e.g. `\Laminas\Diactoros\ServerRequestFactory::fromGlobals()`); without one, globals creation via an installed PSR-17 implementation is used and deprecated since 3.5.0 (removal in 4.0). The PSR-17 factories (response, server request, stream) can likewise be passed (`responseFactory:`, `serverRequestFactory:`, `streamFactory:`), with discovery (Diactoros, Guzzle, Nyholm, Slim) as before.
- New system plugin `admin`: session login (idle timeout, per-session CSRF, `password_hash()` credentials), tree-aware page list, page create/edit/move/delete, schema-driven editors, layout segments and data records, media management, cache/YAML tools, frontend edit bar, English/German messages; configure under `plugins.admin.*`.
- Admin `pages` view: media-style folder navigation (`?view=tree&parent=<id>`) with flat fallback; orphaned/duplicate/hidden/redirect/custom-route pages marked; move/delete checks follow the descendant chain.
- Admin roles `admin`/`editor`: every account has a role; admins unrestricted, editors manage pages, media and existing data records; design/user/tool/schema areas denied server-side (403) and hidden in the UI; legacy users without `role` stay admins.
- Configurable admin roles/permissions: `plugins.admin.roles` defines named roles (`label`/`labelKey`, exact/`namespace.*`/`*` keys; site config extends/overrides), `plugins.admin.defaultRole` sets the new-account default (`editor`); all routes guarded by permission keys.
- Read-only admin accounts (`'readOnly' => true`, user-form checkbox or `admin:create-user --read-only`): login and forms allowed, every POST rejected with 403 server-side, no password-reset mails; trash expiry purge is now the explicit POST action `trash/purge_expired` (listing trash never deletes).
- Plugins can declare admin page fields via `pageFields` in `config.php` (merged from all enabled plugins; `plugins.admin.fields` takes precedence; search contributes `no_search`).
- Admin profile page: first/last name, avatar, language and password changeable (user name and role read-only).
- Admin data: JSON data files (`.json`) creatable/listable/editable like YAML (saved back in the file's own pretty-printed format; orphan-schema files use the configured adapter's format); record-level editing (add/edit/delete single records, switchable per file); data files renamable from the list (extension kept, schema moves along).
- Admin CLI: `admin:reset-password`, `admin:list-users`, `admin:doctor` complement `admin:create-user`.
- Admin list search: pages/media/data filterable via `?q=` (pages by title/route, files by name in current directory); empty state keeps the form with reset link (pages reset to the folder/flat view the search started from).
- Admin tools: Cache & assets uses one target select; tool buttons smaller (`btn-sm`).
- Admin publishing: new pages are drafts by default; draft/scheduled/expired/invalid-schedule pages marked in the list.
- Admin preview links: linked from list and form when a secret is configured.
- Admin page form: title on top, publishing/visibility sidebar, segments grouped by layout (by name, layout changes re-render server-side without saving, undefined segments marked), sticky save bar, read-only parent-path combobox when editing.
- Admin safety net: deletes move pages/data/media to trash (`site/runtime/admin-trash/`, purged after `plugins.admin.trashRetentionDays`, default 30; restore needs `trash.update` + delete permission, permanent delete admins only, restored taken paths get `-2` suffix); saves/uploads first back up the current file (`site/runtime/admin-backups/`, kept `plugins.admin.backupKeep`/`plugins.admin.mediaBackupKeep` versions, restorable in the browser).
- Admin page form autosave: browser-local draft with restore banner and leave warning.
- Admin pages: tree rows reorderable via up/down buttons (siblings' explicit `sort` renumbered, file names/routes unchanged, legacy hidden state made explicit, effective `sort` materialized on save); preview shows unsaved content (new pages via virtual route, no file created; creating persists all segments); duplication into a prefilled `-copy` draft; branch move/delete (folder moves/trashed as one, direct requests without branch flag refused); tree view cut/copy/paste media-style (copy drafts, keeps clipboard), flat list keeps move form + duplicate draft.
- Admin move redirects: page moves/renames (form or clipboard paste) can optionally record redirects in the central `redirects` map.
- Central route redirects: the `redirects` setting maps pageless routes to a target route/URL (optional status code); chains resolve to the final target, preview requests are never redirected.
- `herbie\FlatFilePageWriter` stamps `created`/`modified` (ISO 8601, PSR-20 clock timezone; parseable values override, else `created` preserved/backfilled from file time, `modified` on every write); unchanged writes leave the file untouched; read-side fallbacks unchanged.

### Changed
- **Breaking (admin, routes/permissions):** data file reformatting moved Tools → Data module (`POST /admin/data/reformat` instead of `POST /admin/tools/reformat`), now requires `data.record.update` instead of `tools.reformat` (single files via row menu, all via page header).
- **Breaking (admin):** config key `plugins.admin.credentials` → `plugins.admin.users`; `UserService::credential()` → `user()`, `DataSchemaService::saveCredential()` → `savePasswordHash()`; rename the key in existing configs.
- **Breaking:** `psr/log` `^1.1` → `^3.0` (custom loggers need PSR-3 v3 signatures: `string|\Stringable $message`, `: void`); `psr/http-message` `^1.0` → `^2.0` (custom PSR-7 implementations need v2 signatures; `FileRangeStream` and Diactoros/Guzzle/Nyholm/Slim comply); Symfony components (`console`, `finder`, `yaml`, `process`) `^6.4` → `^7.4` (PHP ≥ 8.2; custom commands must use `#[AsCommand]`, `$defaultName`/`$defaultDescription` no longer read).
- Admin default roles now defined in `RoleService` code (incl. editor `trash.view`/`trash.update`) instead of plugin `config.php` defaults, and the plugin discovery cache fingerprint includes each plugin's `config.php` (permission updates apply without clearing the cache); site roles in `plugins.admin.roles` still override per role.
- Admin page form: `created`/`modified` are datetime fields with the effective timestamps (unchanged = no override, changed = override; no-change saves create no backup and don't touch the file; invalid dates render as field errors, 400).

### Fixed
- `render_exception()` escapes message, file path and trace with `htmlspecialchars()` (XSS/leak in production error output).
- Casting a root `herbie\PageTree` to string no longer crashes on its missing menu item; `PageList::getPageTrail()` caches per route (not first-trail-for-all) and `addItem()` invalidates tree/trails; `PageTree::getMenuItem(): ?Page` typed, iterator generics corrected to route-string keys.
- JSON data repository validates its directory like the YAML one (`SystemException` on first load when missing/unreadable instead of silently skipping; container wiring no longer fails unused requests).
- `HERBIE_DEBUG` parsed as boolean (`FILTER_VALIDATE_BOOLEAN`); `false` no longer enables debug as a truthy string.
- `herbie\Container::get()` throws `herbie\ContainerNotFoundException` (PSR-11 `NotFoundExceptionInterface`) instead of a plain `Psr\Log` exception; `has()` reports stored `null` as present.
- `herbie\FileCache` follows PSR-16 TTL: `has()` is `false` for expired entries, zero/negative TTL in `set()` removes the item and returns `true`.
- `di_constructor_params_from_container()` keeps argument positions aligned (untyped/union/builtin/non-whitelisted params get their default or `null` placeholder instead of shifting arguments or crashing).
- Preview pages (via `herbie\PreviewPayloadStore`/`herbie\PageFactory`, slug generator + timezone like regular pages; slug helpers previously threw `BadMethodCallException`); write failures while storing now throw instead of returning an unwritten token.
- Preview token tag now 16 hex chars (64 bit) instead of 4 (issued tokens stop validating within one TTL); per-token nonce (`expires.nonce.tag`) prevents same-second overwrites (nonce-less legacy tokens still valid until expiry).
- Admin password-reset tokens consumed atomically (locked match+remove; restored for retry if saving the new password fails).
- `herbie\FileLogger` uses `Psr\Log\LoggerTrait` and validates levels in `log()` (`Psr\Log\InvalidArgumentException` for unknown levels, per PSR-3).
- `herbie\Assets` keeps counter/sort/published list per instance instead of statics (no stale shared state).
- `herbie\PageList::shuffle()` uses Fisher-Yates instead of a coin-flip `uksort()` comparator.
- `herbie\TwigStringLoader` treats namespaced Markdown files (`@plugin/markdown/README.md`) as template references (Twig `source()`/`include()` resolve via filesystem loaders); plain `.md` string templates unchanged.

## [3.4.0] - 2026-12-05

### Added
- Plugin templates (`plugin` Twig namespace) overridable by the active theme under `themes/<theme>/plugins/...` mirroring `@plugin/...` (e.g. `themes/mytheme/plugins/contact/templates/form.twig` overrides `@plugin/contact/templates/form.twig`); lookup order: active theme, `themeParent`, plugin directory.
- Page publishing workflow: draft/published `status` (published by default), optional `publish_at`/`unpublish_at` windows in `pages.timezone`; invalid timestamps fail closed, ancestors must be public too, `hidden` stays navigation-only.
- Signed preview URLs (`?preview=<token>`) for non-public pages: rendered without cache with `no-store`/`noindex`/`no-referrer`; tokens from `pages.preview.secret` (`pages.preview.ttl`, default 3600), site-wide while valid, none without a secret; `preview-url` command prints one.

### Changed
- Data repositories load/parse lazily with per-request cache; page lists parse front matter only. **Breaking:** `FlatFilePagePersistence::findAll()` no longer returns a `segments` key (use `findById()`), `YamlDataRepository::scanDir()` removed.
- Page file scans, filtered page list, page tree and site data memoized per request; search cache tokenized per page (file mtime) instead of newest page globally (edits no longer invalidate all results); website template config enables the Twig cache in production.
- Built-in output templates moved `templates/snippets/` → `templates/`: `image()`, `file_link()`, `link_file()`, `link_download()`, `mail_link()`, `link_mail()`, `menu_breadcrumb()`, `menu_list()`, `menu_pager()` default to `@template/...`, `herbie_info()` uses `@template/herbie_info.twig`; namespace `snippet` and alias `@snippet` remain as deprecated aliases, `@template` is a new alias.
- Docs: Twig reference uses `@template/...` defaults/examples and describes `template` as a Twig template; cheatsheet documents `include_only()` instead of `snippet()`; website `site/snippets/` → `site/partials/`.

### Deprecated
- Twig `snippet()` (since 3.3.0, removal in 4.0): use `include_only()`; namespace `snippet` and alias `@snippet` deprecated as well, use `@template`.

## [3.3.0] - 2026-11-28

### Added
- Twig functions `page_url()`, `page_link()`, `file_link()`, `mail_link()` follow `<object>_<result>` naming: `page_url(route, absolute: true)` replaces `url_abs()`; `page_link()`/`file_link()` accept `absolute: true`, `file_link()` also `download: true` (appends `?download` for media files).
- `css_render()`/`js_render()` output registered assets (pairing `css_add()`/`js_add()`); `file_url()` accepts `absolute: true`; `UrlManager::createAbsoluteWebUrl()` builds absolute web-root file URLs.
- Config `urls.origin` sets a fixed origin for absolute URLs in `page_url()`, `page_link()`, `file_url()`, `file_link()` and `sitemap.xml` (empty: current request).
- Contact plugin: `contact_form()` is the new name of `contact()`.
- Tests: integration suite renders all documentation Twig examples (checking single-quoted string literals; unrunnable ones marked `~~~twig no-test`), checks the Twig reference against registered functions/filters/tests, and checks PHP/YAML/JSON/Bash example syntax (`no-test` for any fence).

### Changed
- Docs: Twig reference, images-and-files, cheatsheet, Markdown and special-pages guides updated to the new function names (Imagine keeps `imagine()`/`|imagine`); Contact README/page/templates updated likewise; reference data marks required params `[required]`, shows empty defaults as `''`, uses single quotes consistently.

### Deprecated
- Twig `url_rel()`, `url_abs()`, `link_page()`, `link_file()`, `link_download()`, `link_mail()` since 3.3.0 (removal in 4.0; `link_download()` kept adding `/media/` itself — use `file_link('/media/x.pdf', 'Label', download: true)`); `image()`, `file_url()`, `imagine()` keep their names.
- Twig `css_out()`/`js_out()` since 3.3.0 (removal in 4.0): use `css_render()`/`js_render()`.
- Contact `contact()` since 3.3.0: use `contact_form()` (passes the CSRF token as `csrf_token` variable; `csrf_token()` function deprecated too, removal in 4.0).

### Fixed
- `QueryBuilder::order()` sorts `ArrayAccess` items (e.g. `Page` from `site.page_list`).
- Imagine `imagine()`/`|imagine` resolve paths like `file_url()` (`/media/...`/`media/...` from `@media`, everything else from web root; cache below `media/`/`web/` in the cache dir, `..` rejected, slashes normalized). **Behavior change:** bare paths like `portrait.jpg` (previously `@media`) now refer to the web root — use `/media/portrait.jpg`.
- `urls.origin` must be scheme+host without path/query/fragment/userinfo (port allowed); invalid values are rejected.

## [3.2.1] - 2026-11-25

### Fixed
- `file_url()` takes named argument `download: true` instead of an options array (`{download: true}`), like other Twig functions.
- `Application::VERSION_SEMVER` reported `3.1.0` in the 3.2.0 release.
- `MediaMiddleware` sends `Cache-Control: max-age=86400` instead of `public, max-age=86400` (shared caches no longer store authorized media, e.g. behind `HttpBasicAuthMiddleware`).

## [3.2.0] - 2026-11-25

### Added
- Markdown plugin: `plugins.markdown.extensions` adds CommonMark extension classes on top of the flavor; options via `plugins.markdown.commonmark`.
- `MediaMiddleware` serves `@media` under `urls.media` (default `/media/...`) on every SAPI: displayable types inline, others as attachment (`?download` forces download), hidden/PHP/SVG-HTML inline blocked, `Content-Length` + `nosniff`; single byte range (`206`/`416`/`Accept-Ranges`, `If-Range`, multi-range answered whole, seeking works), `HEAD` without body, `ETag`/`Last-Modified`/`Cache-Control: public, max-age=86400` with `304` on conditional requests (`If-None-Match`/`If-Modified-Since`).
- Twig `file_url()` returns the public file URL (`/media/` served by Herbie, else web-root-relative; `download` appends `?download`); `UrlManager::createWebUrl()` builds web-root URLs (never contains the script name); `herbie\FileRangeStream` is a read-only PSR-7 byte-range stream.
- Imagine `imagine()`/`|imagine` accept the public media URL (`/media/photo.jpg`) in addition to `@media`-relative paths.
- Responses are emitted in 1 MB flushed chunks (large media streamed, not loaded into memory; applies to all responses).

### Changed
- `DownloadMiddleware` replaced by `MediaMiddleware`. **Breaking:** `components.downloadMiddleware.route`/`storagePath` removed (always `@media` under `urls.media`); attachment only for non-displayable types or `?download` (previously no `Content-Disposition`); unknown types delivered as `application/octet-stream` instead of failing.
- `link_download()` creates `/media/...?download` URLs; `link_file()`/`image()` resolve via `file_url()` + base URL (`link_file("a.pdf")` → `href="/a.pdf"`).
- `web/media/` no longer shipped; existing files there are still delivered by the web server and take precedence over `site/media`.

### Deprecated
- Route `/download/...` redirects (301) to `/media/...?download` (removal in 4.0; marked `@deprecated` in `MediaMiddleware` + test).
- Markdown flavor `markdown-extra` deprecated (logs a warning, still works); use `commonmark`/`gfm`.

### Fixed
- Imagine `plugins.imagine.cachePath` is a web-relative path below `@web` (cwd-independent, URLs match); invalid values (absolute, `..` above root) throw `InvalidArgumentException`.
- `Pagination`/`QueryBuilder::paginate()` read the current page from the `page` query parameter automatically (optional `$page` argument overrides).
- `handle_internal_webserver_assets()` passes missing web-root files to the application (media below `site/media` reachable under CLI server; missing assets get the app 404 page); paths outside the web root are handled by the application.

## [3.1.0] - 2026-11-22

### Added
- `herbie\Cache::remember()` for versioned PSR-16 entries; rendered pages, page lists and search use page-file mtimes (`Finder::pagesModified()`, `herbie_pages_modified`) — markdown edits apply next request. `herbie\CacheInvalidArgumentException` implements `Psr\SimpleCache\InvalidArgumentException` (PSR-16).

### Changed
- `Application::getCache()` returns `herbie\Cache` (still PSR-16 compatible); `psr/simple-cache` `^1.0` → `^3.0` (custom implementations need typed signatures).
- `FileCache` stores serialized data in `<key>` files instead of `md5(key).cache` JSON (old entries ignored, `clear()` removes all files in the cache dir).
- CD publishes only from `refs/heads/3.x`; `3.x-develop` no longer triggers a release. Docs: Website Starter demo links and a third hero CTA with theme styles.

### Deprecated
- Injecting `Psr\SimpleCache\CacheInterface` still resolves to `herbie\Cache` but is deprecated; inject `herbie\Cache` instead.

### Fixed
- Page-list cache keys include `@page` (no poisoning by absolute paths).
- `FileCache`/`NullCache` validate strict PSR-16 keys (`[A-Za-z0-9_.]`, 1–64, excluding `.`/`..`); `FileCache` writes via temp file + `rename()` (Windows overwrite via `unlink()` first).
- `setMultiple()`/`deleteMultiple()` return `false` if any operation fails.

## [3.0.1] - 2026-11-20

### Changed
- Docs: Extending split into focused pages with seven plugin examples (incl. Video Embeds); Special Pages shows complete `sitemap.xml`, `atom.xml` and `robots.txt` examples.

### Fixed
- Page tree preserves page-list order when a section's index page has a higher number prefix than its siblings.

## [3.0.0] - 2026-11-20

### Added
- Deptrac static architecture analysis (`deptrac.php`, `composer qa:check:deptrac`, part of `composer qa`): core must not depend on plugins, plugins only use the public extension API.
- New `spaceless` Twig filter (replaces Twig's deprecated-since-3.12 filter, output unchanged).
- Code style checks via php-cs-fixer (PER-CS 3.0, replacing phpcs/PSR-12) and Twig-CS-Fixer plus a PHP lint script — all first in `composer qa` and CI. Composer scripts grouped under `qa:*` (`qa` = everything, `qa:check:*` static checks, `qa:test:*` Codeception suites, `qa:fix:*` fixable rules).
- Theme conventions: templates, `@theme` assets and icons resolve from the active theme with one parent (`themeParent`, default `default`); theme assets published under `/assets/themes/<theme>/`.
- Twig `html_attributes()` serializes/escapes attributes (`null`/`false` omitted, `true` boolean, names escaped); `link_file`, `link_page`, `link_download`, `image`, `menu_breadcrumb`, `menu_pager` render via Twig snippets (`templates/snippets/`) with a `template` parameter for overrides.
- Contact form: signed double-submit CSRF token (stateless), self-hosted ALTCHA proof-of-work, honeypot fields, form-age checks, per-IP rate limit, optional sender copy (`plugins.contact.copy.enabled`); secrets `plugins.contact.csrf.secret`/`captcha.secret` required (form fails on empty/placeholder), mail via PHPMailer (`plugins.contact.smtp`).
- Search plugin: results from rendered content, term highlighting, all-terms matching, exact phrase search (`?exact=1`), `no_search: true` excluded, caching via `plugins.search.useCache`.
- Markdown fenced code blocks protected from segment and HTML block parsing.

### Changed
- **Breaking:** minimum PHP 8.3 (supported: 8.3, 8.4, 8.5, 8.6).
- **Breaking:** `psr/container` `^1.1` → `^2.0`; `herbie\Container::get(): mixed` — plugins implementing `ContainerInterface` must add `mixed`, `^1.x` constraints must be widened.
- **Breaking:** all plugins activated via one `enabledPlugins` list (`enabledSysPlugins` removed), loaded in list order instead of system/Composer/local (`CORE` first, `LOCAL_EXT`/`APP_EXT`/`SYS_INFO` last); last plugin wins on duplicate Twig functions/filters/tests, local > Composer > system on duplicate names; unknown names/incomplete configs logged as warnings.
- **Breaking:** plugins marked with `#[herbie\Plugin('name')]`, discovered by scanning the plugin directory (one level, tokenizer); `config.php` optional (defaults only), `apiVersion`/`pluginName`/`pluginClass`/`pluginPath` removed, entries get `pluginFile`; local plugins loaded by Herbie (no `require_once`), discovery cached in `site/runtime/cache/system/plugins.php` outside debug (renewed on change, cleared by `clear-files`); new classes `herbie\Plugin`, `herbie\PluginDiscovery`.
- **Breaking:** plugin packages optional (`imagine/imagine` → `suggest`): install `imagine/imagine`, `league/commonmark`, `doctrine/rst-parser` or `netcarver/textile` per enabled plugin; needs declared via `#[Plugin('markdown', requires: ['league/commonmark' => '^2.10'])]` — missing/wrong packages throw an exception naming the install instead of logging and rendering unchanged; new requirement `composer/semver`.
- **Breaking:** global `herbie\load_plugin_config()`/`load_plugin_configs()`/`load_composer_plugin_configs()` removed (use `PluginDiscovery`).
- **Breaking:** `simplecontact`/`simplesearch` are now system plugins `contact`/`search` (`herbie\plugins\contact\ContactPlugin`, `herbie\plugins\search\SearchPlugin`) — remove `getherbie/plugin-simplecontact`/`-simplesearch` from `composer.json`; renamed everywhere (`enabledPlugins`, `plugins.contact.*`/`search.*` config without `config` wrapper — old `plugins.simplecontact.config.recipient` is now `plugins.contact.recipient`, likewise `template` and the search settings `formTemplate`, `resultsTemplate`, `useCache` — Twig `contact()`/`search_form()`/`search_results()`, translation categories, `.contact*`/`.plugin-search-*` classes); template defaults `@plugin/contact/templates`/`@plugin/search/templates` instead of `@vendor/getherbie/plugin-simple*/templates`.
- **Breaking:** plugin `rest` renamed `rst` (`enabledPlugins`, `plugins.rst.*`, Twig filter/function `rst`, `herbie\plugins\rst\RstPlugin`, `page.format: rst`); `.rst` files recognized as before.
- **Breaking:** `Sys` suffix removed from system plugin classes (`DummyPlugin`, `ImaginePlugin`, `MarkdownPlugin`, `TextilePlugin`), namespace `herbie\sysplugins` → `herbie\plugins`, alias `@sysplugin` → `@plugin` (Twig namespace `sysplugin` → `plugin`).
- **Breaking:** abstract bases prefixed `Abstract` (`herbie\Plugin` → `herbie\AbstractPlugin`, plugins must `extend AbstractPlugin`; `ParserPlugin` → `herbie\plugins\AbstractParserPlugin`); `herbie\Plugin` is now the marking attribute.
- **Breaking:** markdown plugin uses `league/commonmark` instead of `erusev/parsedown`(-extra); `plugins.markdown.flavor` selects `commonmark` (default)/`gfm`/`markdown-extra` (unknown falls back to `commonmark`), options via `plugins.markdown.commonmark`.
- **Breaking:** `Alias::get()` resolves only a leading alias as a whole segment (unknown alias throws `InvalidArgumentException` instead of `strtr()` replacement — `@siteother/x` no longer resolves via `@site`; no leading alias unchanged); Twig `path_readable`/`path_writable` share this (throw instead of `false` for unknown aliases).
- Page files sorted naturally (`2-foo`, `9-foo`, `10-foo`; number prefixes need no zero-padding); `UTF8_BOM` now defined at file scope in `FlatFilePagePersistence`; PSR-17 factory selection in `ContainerBuilder` deduplicated via `preferredPsr17Package()`.
- **Breaking:** Twig renames — filter `format_size` → `format_bytes`, function `link_media` → `link_download`, tests `file_readable`/`file_writable` → `path_readable`/`path_writable`.
- **Breaking:** Twig parameter changes — `link_file`/`link_download` take `attribs` before `info`; `delim`/`pos`/`info` → `delimiter`/`position`/`show_info`; `menu_pager` `prefix` instead of `limit`; `query` parameter `iterator` → `data`; `link_mail` template fallback removed (errors like other link functions).
- **Breaking:** framework CSS classes/tokens prefixed `herbie-`/`--herbie-` (theme tokens like `--surface` and vendor `--altcha-*` unchanged) — adapt custom CSS targeting old names.
- **Breaking:** empty `theme` config value rejected with an error (previously interpreted inconsistently).
- **Breaking:** contact field `antispam` replaced by honeypots (`plugins.contact.honeypots`); imagine plugin option `test` replaced by per-collection `cache` flag (default `true`).
- Search option `plugins.search.usePageCache` (previously unused) replaced by `plugins.search.useCache`.
- Code uses PHP 8.3 features (readonly classes, promotion, typed constants, `#[Override]`, `#[SensitiveParameter]`, `json_validate()`); `Page` gets `SlugGenerator` from `PageFactory` instead of a static; static caches in `Application`, `FlatFilePagePersistence` and data repositories are instance state or removed.
- Dependencies upgraded (Twig 3.6 → 3.30, PHPStan 2, Slim, Imagine, Laminas, Nyholm, netcarver); default Docker image PHP 8.3; macOS CI tests only on release tags/manual dispatch.
- Docs: Twig pages link to official Twig docs instead of listing built-ins (only Herbie additions documented); Contents chapter revised (default layout extension in examples, special pages `layout: ""` + `content_type`, page variable reference once, no duplicated CommonMark options); Layouts page documents `.twig` layouts, `fileExtensions.layouts` and `content.<id>|raw`; remaining layout examples follow the same conventions; Indepth matches implementation (middleware regexes not auto-anchored, hash format for numeric query values, removed `visible` filter unlisted, `twigify` documented, event descriptions corrected); cheatsheet uses `order()` instead of `sortBy()`, Indepth files named `1-index.md` like other chapters; `url_abs`/`url_rel` parameter marked required (empty route never resolved to current route); Plugins page lists each system plugin's optional Composer package, distinguishes system/Composer/local, drops author/version (Contact/Search link to GitHub, left-aligned plain links); plugin button icons inherit the text color (match label in light/dark); documentation website redesigned (hero, dark mode, mobile navigation, logo, favicon; Twig/Apache examples highlighted; Recipes and System Info sections/pages removed; Themes, Middlewares, Extending, Markdown, Search pages revised).

### Removed
- `herbie\plugins\markdown\HerbieParsedownExtra` (PHP 8.3 ParsedownExtra workaround).
- **Breaking:** unused globals `herbie\path_normalize()`, `herbie\defined_constants()`, `herbie\time_format()` (exact duplicate of `date_format()`, use that); `herbie\defined_classes()`, `herbie\defined_functions()`, `herbie\get_callable_name()` (only used by `SystemInfoPlugin`, now private there).

### Fixed
- Local plugins discovered in `site/extend/plugins` again (new `paths.localPlugins`, default `SITE_PATH/extend/plugins`); overridden `paths.plugins` respected for relocated system plugins (previously `paths.plugins` doubled as local dir, so system plugins were found twice and local ones ignored).
- Raw HTML blocks in markdown kept intact (protected before parsing; indented HTML samples stay code blocks).
- Error handler returns an XML error document for XML routes (feed/sitemap instead of an HTML error page with the wrong root element); `Content-Type` describes the actual body. **Breaking:** `ErrorHandlerMiddleware` constructor now requires `PageRepositoryInterface` + `UrlManager`.
- `UrlManager::parseRequest()` caches the parsed request when a route rule matches.
- Cache directory created with mode 0755 instead of 0644.
- Website tests create `site/config/main.php` from `main.dist.php` on startup (no committed config needed).
- `site.created` returns the latest page creation date as documented; `charset`/`locale` site-variable defaults corrected.
- `PageList::shuffle()` keeps page routes; `Pagination` accepts an empty list and any iterable.
- Query builder: array values in hash format (OR conditions), `offset` applied after filtering, terminal methods don't change the configured limit, `count()` works without prior `all()`.
- Middleware chain without an end throws a readable `LogicException` instead of a `TypeError`.
- `Finder` without configured extensions returns no files instead of every file in the page directory.
- Search results include hidden pages unless marked `no_search`.
- Assets republished when the source is newer than the copy (edits show on next request).
- Script URL detected on the PHP 8.3 CLI server for paths like `/atom.xml`.
- `YamlDataRepository` no longer shares scanned files with other repositories (a `JsonDataRepository` could return YAML files).
- Frontmatter regex non-greedy; markdown format detected for `.md` files.
- Contact form no longer uses removed `FILTER_SANITIZE_STRING`, sends plain-text mail keeping line breaks, redirects after submit, throws when the contact page is `cached: true`.
- `strftime()`-based time formatting replaced with `date()`.

### Security
- `FileCache` restricts deserialization to scalars/arrays (`allowed_classes => false`).
- `handle_internal_webserver_assets()` prevents path traversal outside the base directory; `FlatFilePagePersistence::findById()` restricts access to the page root.
- Contact SMTP credentials kept out of version control (`main.dist.php` tracked template, gitignored `main.php` filled via CI secrets); contact form prevents mail header injection (see Added for CSRF/bot protection).

## [2.2.0] - 2025-05-23

### Added
- New `twigify` Twig filter and function to render a string with Twig.

## [2.1.0] - 2025-04-13

### Added
- Support for PHP 8.3; support for Docker and Docker Compose.

### Fixed
- Failed WebsiteCest.

## [2.0.0] - 2023-01-02

See https://github.com/getherbie/herbie/issues/82.

## [1.1.0] - 2018-10-27
- Remove Composer minimum-stability.
- Bump php version requirement to 5.6.
- Fix phpcs code issues.

## [1.0.1] - 2016-09-24
### Added
- CHANGELOG.md.
- Throw Exception if plugins path not exist.
- Moved config, messages, plugins and system folders to src folder.

## [1.0.0] - 2016-03-25
- Release of Version 1.0.0.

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

# Herbie Twig Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md). Code and tests are the source of truth.

## Architecture

- `TwigPlugin` (final) registers no Twig functions/filters itself. Its only
  registration is a `TwigInitializedEvent` listener (in the plugin class)
  that adds one `TwigExtension` to the environment, passing the environment
  itself into the extension (needed by functions that render other templates,
  e.g. `snippet()`/`twigify()`).
- Constructor dependencies (injected): `Alias`, `Assets`, `Config`,
  `PageRepositoryInterface`, `SlugGenerator`, `Translator`, `UrlManager`,
  `PageVisibility`.
- Files: `TwigPlugin.php`, `TwigExtension.php` (all registrations and
  implementations), `PageTreeIterator.php`, `PageTreeFilterIterator.php`,
  `PageTreeHtmlRenderer.php`, `PageTreeTextRenderer.php` (menu rendering).
- Environment creation and template loaders live in core
  (`system/TwigRenderer.php`), not in this plugin. There is no `config.php`;
  settings are read from the global config (`urls.web`, `urls.media`,
  `theme`/`themeParent`).

## Registrations (`TwigExtension`)

- Filters: `format_bytes`, `slugify`, `spaceless` (`pre_escape html`,
  `is_safe html`), `twigify` (`is_safe html`).
- Tests: `path_readable`, `path_writable` (via `Alias::get()`, so unknown
  aliases throw instead of returning false).
- Functions, by group:
  - Assets: `css_add`/`js_add` (register into `Assets` groups),
    `css_render`/`js_render` (output; deprecated aliases `css_out`/`js_out`
    since 3.3.0), `css_classes` (theme CSS class prefix).
  - Links/URLs/files: `page_url` (deprecated `url_rel`/`url_abs`),
    `page_link` (deprecated `link_page`), `file_link` (deprecated
    `link_file`; `download: true` replaces deprecated `link_download`),
    `mail_link` (deprecated `link_mail`), `file_url`, `image`.
  - Menus/pages: `menu_tree`, `menu_breadcrumb`, `menu_list`, `menu_pager`,
    `menu_sitemap`, `menu_ascii_tree`, `page_title`, `query` (returns the
    core `QueryBuilder`).
  - Misc: `html_attributes` (escaped attribute serialization), `translate`,
    `twigify`, `snippet` (deprecated since 3.3.0, use `include_only()`).
- Deprecated aliases are removed in 4.0. When adding/renaming a registration,
  update the website reference data (`website/site/data/twig_*.json`) in the
  same change — the integration suite checks it against the registered names.

## Key mechanisms

- Menus: `menu_*` functions build on `PageTreeIterator` (page list → tree)
  filtered by `PageTreeFilterIterator`, rendered by `PageTreeHtmlRenderer`
  (nested HTML) or `PageTreeTextRenderer` (ASCII tree). Visibility and
  `hidden` semantics come from core `PageVisibility`/page data, taken from
  the injected page repository.
- URL/file functions resolve aliases via `Alias` and the configured
  `urls.media`/`urls.web`; media paths go through the same resolution as
  `file_url()` (shared `mediaRoute()`/`mediaRelativePath()`/`filePath()`
  helpers).
- `snippet()`/`twigify()` render through the injected `Environment`
  (`renderTemplate()`/`renderString()`); `snippet()` passes only the
  explicitly given context.

## Scope and tests

- Scope: Herbie's own Twig extensions only. Twig itself, loaders and the
  environment are core (`TwigRenderer`); Twig built-ins are not documented
  in the website reference.
- Tests: `tests/integration/Plugins/TwigPlus/` (extension smoke tests),
  `tests/integration/Plugins/TwigCore/`, `tests/unit/TwigRendererTest.php`
  (core renderer).

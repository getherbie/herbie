# Herbie Imagine Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md) (installation, collections, usage). Code and tests are
the source of truth.

## Architecture

- One class, `ImaginePlugin`, registered as
  `#[Plugin('imagine', requires: [imagine/imagine ^1.3])]` with a Twig filter
  (`imagineFilter()`, returns the image URL) and a Twig function
  (`imagineFunction()`, returns an `img` element, `is_safe html`).
- Dependencies: `Alias` (for `@media`/`@web`) and Config. The Imagine library
  is used as `new Imagine()` (library default driver).
- Files: `ImaginePlugin.php`, `config.php` (the `default` collection).

## Path resolution

- `resolveSource()` normalizes backslashes and duplicate slashes, rejects an
  empty path and any `..` segment with `InvalidArgumentException`.
- The media route (`urls.media` relative to `urls.web`) is stripped: paths
  below it resolve under `@media` with cache key `media/<relative>`; all
  other paths resolve under `@web` with cache key `web/<path>`. The distinct
  cache keys keep same-named files in both roots apart.
- `cachePath` is normalized in the constructor (`normalizeCacheUrlPath()`):
  must be a web-relative path; empty, absolute, drive-letter and
  traversal-above-root values throw `InvalidArgumentException` at plugin
  construction. The filesystem target is `@web/<cachePath>`, the URL prefix
  is the normalized path below `urls.web`.

## Filter pipeline and cache

- `sanitizeFilterName()`: an unconfigured collection name falls back to
  `default`.
- `applyFilterSet()`: reads `plugins.imagine.collections.<set>`; if `cache`
  is enabled (default `true`) and the cache file exists, it is returned
  **without any source-mtime check** — changed source images stay stale until
  the image cache is cleared (e.g. admin Tools). With `cache: false` the
  image is regenerated and overwritten on every call.
- Filters are dispatched by naming convention: for each `filters` key,
  `apply` + ucfirst(key) + `Filter` is called if the method exists; unknown
  filter names are silently ignored. Available: `resize`, `thumbnail`,
  `crop`, `grayscale`, `negative`, `sharpen`, `blur`, `gamma`, `colorize`,
  `rotate`, `flipHorizontally`, `flipVertically`, `upscale`,
  `relativeResize`. Most default to a 120×120 box (resize/thumbnail) when no
  `size` is given.
- `quality` from the collection config is passed to Imagine's `save()`.
  Cache directories are created recursively (0755). Cache file name:
  `<filename>-<collection>.<ext>` in the source's subdirectory.

## Output behavior

- Missing source file: both filter and function return a transparent 1×1
  PNG data URI instead of throwing; the function adds the
  `imagine--file-not-found` class.
- `imagineFunction()` adds `imagine--filter-<collection>` and (unless the
  caller set them) `width`/`height` from `getimagesize()` of the generated
  file, and `alt=""`. Attribute values are inserted unescaped
  (`buildHtmlAttributes()`), i.e. templates must pass trusted values.
- Defaults in `config.php`: the `default` collection is a 360×240 outbound
  thumbnail with `cache: true`; site config merges over it per key.

## Scope and tests

- Scope: raster image resizing/effects only; no remote files (paths are
  always local below `@media`/`@web`), no regeneration on source change.
- Tests: `tests/unit/ImaginePluginTest.php`,
  `tests/acceptance/ImaginePluginCest.php`.

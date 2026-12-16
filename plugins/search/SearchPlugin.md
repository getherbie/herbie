# Herbie Search Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md). Code and tests are the source of truth.

## Architecture

- One class, `SearchPlugin` (final). Dependencies are constructor-injected
  (Herbie `Cache`, Config, EventManager, page repository, PSR-7 request,
  TwigRenderer, UrlManager, PageVisibility).
- Registration: `#[Plugin('search')]` (no dependencies), two Twig functions,
  both `is_safe html`: `search_form()` → `form()`,
  `search_results()` → `results()`.
- Files: `SearchPlugin.php`, `config.php`, `templates/form.twig`,
  `templates/results.twig`, `messages/{de,en}.php` (category `search`).
- `config.php` also contributes the `no_search` page field (`pageFields`),
  declared as a common field (`commonFields`) so it appears on pages of
  every type; the admin plugin merges both while this plugin is enabled,
  and `plugins.admin.pageFields` still overrides the field definition.

## Flow

1. `form()` renders the form template with `route` (current parsed route),
   `query` and `exact` from the request query parameters.
2. `results()` reads `query`/`exact`, runs `search()`, renders the results
   template with `query`, `results`, `submitted` (always `true`), `exact`.
3. Template names come from `plugins.search.formTemplate` /
   `resultsTemplate`; a `null`/missing value falls back to the built-in
   `@plugin/search/templates/*.twig` via `getTemplatePath()` (Config default
   callbacks).

## Search algorithm

- Terms: query split on whitespace (`preg_split /\s+/u`); empty → no results.
- Iteration: `PageVisibility->filter(pageRepository->findAll())` — only
  public pages (drafts/scheduled/expired excluded by core visibility;
  `hidden` pages are included). Skipped: empty title, `no_search` property,
  search pages (below). At most 100 results, in repository order, no ranking.
- Matching (`match()`): exact mode — the full query must occur as a
  contiguous phrase (`mb_stripos`, UTF-8) in title or content; default mode —
  every term must occur somewhere in title or content (AND across both parts,
  substring matching, no stemming).
- `isExactSearch()`: `exact` query parameter wins (boolean filter) over the
  (absent) config default `false`.

## Indexing and cache

- `loadPageData()` returns `[title, plainText]`. Plain text comes from
  `extractSearchText()`: each segment is rendered through
  `RenderSegmentEvent` (so Twig and format parsers run), then `<script>` /
  `<style>` blocks are removed including content, remaining tags are replaced
  with spaces and stripped.
- Cache: `search_md5(route)`, token = page file mtime (fallback: modified
  timestamp), TTL 24 h (`CACHE_TTL`), can be disabled with
  `plugins.search.useCache`. Only the extracted text is cached, so editing
  one page invalidates only its own entry; search-page detection and
  `no_search` are re-checked per request.

## Key decisions

- **Recursion guard:** `isSearchPage()` skips any page whose segments contain
  `search_results`/`search_form` (case-insensitive substring) and the page
  currently being rendered (route comparison). Indexing the search page
  would re-enter `results()` while rendering it.
- **Snippets:** `buildSnippet()` normalizes whitespace on the plain text,
  anchors at the first term (exact mode: the whole phrase), takes −50/+200
  characters trimmed to word boundaries, strips a trailing URL query string,
  and highlights matches with `<mark>`. Highlighted terms are escaped with
  `htmlspecialchars(ENT_QUOTES | ENT_SUBSTITUTE)`; the snippet itself is
  tag-free plain text by construction.
- **No ranking:** results are the first 100 matches in page-list order.

## Scope and tests

- Scope: substring search over rendered content; no full-text index, no
  relevance scoring, no stemming, no search over unpublished pages.
- Tests: `tests/unit/SearchPluginTest.php`; website acceptance covers the
  search page of the test site.

# Search

The `search` plugin adds a simple search to a Herbie website: a search form
and a results list that searches the rendered page content, highlights the
search terms and caches the results.

## Installation

The plugin is part of Herbie, has no dependencies and needs no separate
installation. Enable it in `site/config/main.php` (keep the names of any other
plugins you already use):

~~~php
return [
    'enabledPlugins' => 'search',
];
~~~

## Configuration

The plugin is configured under `plugins.search`. These are the defaults:

~~~php
return [
    'plugins' => [
        'search' => [
            'formTemplate' => null,
            'resultsTemplate' => null,
            'useCache' => true,
        ],
    ],
];
~~~

- `formTemplate` and `resultsTemplate` are aliased paths to custom Twig
  templates for the form and the results; `null` uses the built-in templates.
- `useCache` enables the internal search cache.

## Usage

Create a search page that renders the form and the results with the
`search_form()` and `search_results()` Twig functions. The search page itself
must not be cached and should be excluded from the index:

~~~markdown
---
title: Search
cached: false
hidden: true
no_search: true
---

# Search

{{ search_form() }}

{{ search_results() }}
~~~

Behavior:

- **Multi-term queries:** all search terms must match (AND logic).
- **Exact search:** append `?exact=1` to the URL or use the checkbox in the
  search form. The full query must then appear as a contiguous phrase.
- **Excluded pages:** pages with `no_search: true` are not indexed. While
  this plugin is enabled, the property appears as a checkbox in the admin
  page editor.
- **Hidden pages:** pages with `hidden: true` are hidden from menus but are
  still included in search results unless `no_search: true` is set.
- **Cache:** results are cached per page, so editing one page does not
  invalidate all search results.

## More information

A live demo can be viewed at <https://herbie.tebe.ch/search>.

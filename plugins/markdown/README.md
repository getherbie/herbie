# Markdown

The `markdown` plugin parses Markdown page content with the
[league/commonmark](https://commonmark.thephpleague.com) library. Pages with
the `.md` or `.markdown` file extension use it automatically.

## Installation

The plugin is part of Herbie and needs no separate installation, but it
requires the parser package:

~~~bash
composer require league/commonmark:^2.10
~~~

Then enable it in `site/config/main.php` (keep the names of any other plugins
you already use):

~~~php
return [
    'enabledPlugins' => 'markdown',
];
~~~

## Configuration

The plugin is configured under `plugins.markdown`. These are the defaults:

~~~php
return [
    'plugins' => [
        'markdown' => [
            'enableTwigFilter' => true,
            'enableTwigFunction' => true,
            'flavor' => 'commonmark',
            'extensions' => [],
            'commonmark' => [
                'html_input' => 'allow',
                'allow_unsafe_links' => true,
            ],
        ],
    ],
];
~~~

- `flavor` selects the set of CommonMark extensions:
  - `commonmark` (default) implements the specification only.
  - `gfm` additionally provides GitHub Flavored Markdown: autolinks, tables,
    strikethrough, task lists and filtered raw HTML.
  An unknown value falls back to `commonmark`.
- `extensions` enables additional extension classes on top of the selected
  flavor. Each class must implement
  `League\CommonMark\Extension\ExtensionInterface` and be instantiable without
  constructor arguments; duplicates are ignored. Many extensions shipped with
  `league/commonmark` can be used without an additional Composer package.
  Extensions that require custom programmatic setup cannot be added through
  configuration alone. For example, to enable typographic quotes, dashes and
  ellipses:

~~~php
return [
    'plugins' => [
        'markdown' => [
            'extensions' => [
                \League\CommonMark\Extension\SmartPunct\SmartPunctExtension::class,
            ],
            'commonmark' => [
                'smartpunct' => [
                    'double_quote_opener' => '“',
                    'double_quote_closer' => '”',
                    'single_quote_opener' => '‘',
                    'single_quote_closer' => '’',
                ],
            ],
        ],
    ],
];
~~~

- `commonmark` holds options for the parser environment. Every option of
  `league/commonmark` can be used here and is passed to the parser as it is;
  see the
  [CommonMark configuration reference](https://commonmark.thephpleague.com/2.x/configuration/).
  A misspelled option name is silently ignored, while an invalid value throws
  an exception.
- `enableTwigFilter` and `enableTwigFunction` register the Twig filter and
  function described under Usage.

## Usage

In addition, a Twig filter and function are available:

~~~twig
{{ '# Title'|markdown }}
~~~

~~~twig
{{ markdown('# Title') }}
~~~

## More information

The Herbie documentation explains the flavors, the supported constructs per
flavor, the parser options, raw HTML handling and the Twig/Markdown
processing order in detail:
[Markdown](https://herbie.tebe.ch/doc/contents/markdown).

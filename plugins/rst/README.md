# reStructuredText

The `rst` plugin parses reStructuredText page content with the
[doctrine/rst-parser](https://packagist.org/packages/doctrine/rst-parser)
package.

## Installation

The plugin is part of Herbie and needs no separate installation, but it
requires the parser package:

~~~bash
composer require doctrine/rst-parser:^0.5.2
~~~

Then enable it in `site/config/main.php` (keep the names of any other plugins
you already use):

~~~php
return [
    'enabledPlugins' => 'rst',
];
~~~

## Configuration

The plugin is configured under `plugins.rst`. These are the defaults:

~~~php
return [
    'plugins' => [
        'rst' => [
            'enableTwigFilter' => true,
            'enableTwigFunction' => true,
        ],
    ],
];
~~~

`enableTwigFilter` and `enableTwigFunction` register the Twig filter and
function described under Usage.

## Usage

Content is parsed when the plugin is enabled and a page’s format is `rst`
(the parser registers that format for `.rst` files).

~~~twig
{{ 'My reStructuredText formatted content'|rst }}
~~~

~~~twig
{{ rst('My reStructuredText formatted content') }}
~~~

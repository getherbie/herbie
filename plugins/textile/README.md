# Textile

The `textile` plugin parses Textile page content with the
[netcarver/textile](https://packagist.org/packages/netcarver/textile) package.

## Installation

The plugin is part of Herbie and needs no separate installation, but it
requires the parser package:

~~~bash
composer require netcarver/textile:^4.0
~~~

Then enable it in `site/config/main.php` (keep the names of any other plugins
you already use):

~~~php
return [
    'enabledPlugins' => 'textile',
];
~~~

## Configuration

The plugin is configured under `plugins.textile`. These are the defaults:

~~~php
return [
    'plugins' => [
        'textile' => [
            'enableTwigFilter' => true,
            'enableTwigFunction' => true,
        ],
    ],
];
~~~

`enableTwigFilter` and `enableTwigFunction` register the Twig filter and
function described under Usage.

## Usage

Content is parsed when the plugin is enabled and a page’s format is `textile`
(the parser registers that format for `.textile` files).

~~~twig
{{ 'My Textile formatted content'|textile }}
~~~

~~~twig
{{ textile('My Textile formatted content') }}
~~~

# Twig

The `twig` plugin provides Herbie’s Twig functions, filters and tests for
templates and page content.

## Installation

The plugin is part of Herbie, has no dependencies and needs no separate
installation. Enable it in `site/config/main.php` (keep the names of any other
plugins you already use):

~~~php
return [
    'enabledPlugins' => 'twig',
];
~~~

## Configuration

The plugin has no configuration options.

## Usage

After enabling the plugin, its functions, filters and tests are available in
templates and in Twig processed page content, alongside the functions and
filters of other enabled plugins. The complete lists are in the Herbie
documentation:

- [Twig functions](https://herbie.tebe.ch/doc/indepth/twig-functions)
- [Twig filters](https://herbie.tebe.ch/doc/indepth/twig-filters)
- [Twig tests](https://herbie.tebe.ch/doc/indepth/twig-tests)

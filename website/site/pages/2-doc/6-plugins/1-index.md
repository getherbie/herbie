---
title: Plugins
excerpt: 'The nine system plugins, how to enable them and which Composer packages they need.'
layout: doc
---

# Plugins

Herbie comes with nine system plugins in its `plugins` directory. Plugins can
also be provided by Composer packages or placed in the local
`site/extend/plugins` directory. This page explains how to enable plugins and
which dependencies the system plugins need. For writing your own plugin, see
[Extending](doc/extending).

## Enabling plugins

All plugins, regardless of their source, are activated with the
`enabledPlugins` setting in `site/config/main.php`. It holds a comma-separated
list of plugin names:

~~~php
<?php
return [
    'enabledPlugins' => 'twig,markdown,contact,search',
];
~~~

The plugins are loaded in the order of the list. If two plugins define the same
Twig function, filter or test, the plugin listed last wins. If a plugin name
exists as a system, Composer and local plugin, the local plugin takes
precedence over the Composer plugin, and the Composer plugin over the system
plugin. A name that matches no plugin is logged as a warning. If a plugin
requires a Composer package that is missing or has the wrong version, Herbie
throws an exception naming the package to install.

Plugin settings are configured under `plugins.<name>` in the same file, for
example `plugins.markdown.flavor` for the markdown plugin.

### Plugin sources

- **System plugins** ship with Herbie in the `plugins` directory. Enabling one
  only requires adding its name to `enabledPlugins` and, where needed,
  installing its dependencies (see below).
- **Composer plugins** are installed as regular Composer packages and then
  enabled by their plugin name:

~~~bash
$ composer require myvendor/myplugin
~~~

- **Local plugins** live in a directory under `site/extend/plugins`. No
  installation is needed; place the plugin directory there and enable it by
  name. See [Plugin class](doc/extending/plugin-class) for how a plugin class
  is written.

## System plugin dependencies

System plugins need no separate installation, but some of them use external
libraries that are not part of Herbie. Install the library of each plugin you
enable:

- `admin` needs `phpmailer/phpmailer` `^7.0`
- `contact` needs `phpmailer/phpmailer` `^7.0` and `altcha-org/altcha` `^2.4`
- `imagine` needs `imagine/imagine` `^1.3`
- `markdown` needs `league/commonmark` `^2.10`
- `rst` needs `doctrine/rst-parser` `^0.5.2`
- `textile` needs `netcarver/textile` `^4.0`

The system plugins `dummy`, `search` and `twig` have no further dependencies.
These packages are not installed automatically with Herbie. For example,
install the library of the markdown plugin with:

~~~bash
$ composer require league/commonmark:^2.10
~~~

## Available plugins

The Twig functions and filters provided by system plugins are listed in the
[Twig functions](doc/indepth/twig-functions#plugin-functions) and
[Twig filters](doc/indepth/twig-filters#plugin-filters) references.

{{ include_only('@site/partials/plugins.twig') }}

If you have published a useful plugin for Herbie, [let us know](/development).
Thanks in advance for your support!

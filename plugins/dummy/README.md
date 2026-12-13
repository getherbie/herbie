# Dummy

The `dummy` plugin is a development aid: it demonstrates how Herbie can be
extended and registers an example of each extension point — a console
command, event listeners, application and route middlewares, and a Twig
filter, function, test and global. Its log output shows when each hook runs.

Do not enable it on a production website.

## Installation

The plugin is part of Herbie, has no dependencies and needs no separate
installation. Enable it in `site/config/main.php` for local experiments (keep
the names of any other plugins you already use):

~~~php
return [
    'enabledPlugins' => 'dummy',
];
~~~

## Configuration

The plugin has no configuration options.

## More information

For writing real plugins, see the Extending chapter of the Herbie
documentation, especially
[Plugin class](https://herbie.tebe.ch/doc/extending/plugin-class) and the
[example plugins](https://herbie.tebe.ch/doc/extending/examples).

# Imagine

The `imagine` plugin integrates the [Imagine](https://imagine.readthedocs.io/en/stable/)
library into Herbie. It generates resized copies of images and applies
predefined filters and effects to them, exposed through a Twig function and
filter.

## Installation

The plugin is part of Herbie and needs no separate installation, but it
requires the Imagine package:

~~~bash
composer require imagine/imagine:^1.3
~~~

Then enable it in `site/config/main.php` (keep the names of any other plugins
you already use):

~~~php
return [
    'enabledPlugins' => 'imagine',
];
~~~

## Configuration

The plugin is configured under `plugins.imagine`. These are the defaults,
including the always-available `default` collection:

~~~php
return [
    'plugins' => [
        'imagine' => [
            'cachePath' => 'cache/imagine',
            'collections' => [
                'default' => [
                    'cache' => true,
                    'filters' => [
                        'thumbnail' => [
                            'size' => [360, 240],
                            'mode' => 'outbound',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
~~~

- `cachePath` is a web-relative path below `@web`. Generated image files are
  stored there independent of the current working directory, and the generated
  URLs use the same path (the default writes to `web/cache/imagine` and
  serves from `/cache/imagine/...`). Absolute paths and `..` above the web
  root are rejected.
- `collections` defines the filter sets that can be applied to images. Each
  collection contains one or more filters and supports these options:
  - `filters` (array): the filters to apply
  - `quality` (int, optional): quality value passed to Imagine when saving
    the image
  - `cache` (bool, optional): cache the generated image and reuse it on
    subsequent requests (default: `true`)

For example, two collections for scaling and cropping:

~~~php
return [
    'plugins' => [
        'imagine' => [
            'collections' => [
                'resize' => [
                    'filters' => [
                        'thumbnail' => [
                            'size' => [280, 280],
                            'mode' => 'inset',
                        ],
                    ],
                ],
                'crop' => [
                    'filters' => [
                        'crop' => [
                            'start' => [0, 0],
                            'size' => [560, 560],
                        ],
                    ],
                ],
            ],
        ],
    ],
];
~~~

## Usage

Paths are resolved like `file_url()`: paths below the media route (`/media/...`
or `media/...`) are read from `@media`; every other path is relative to the
web root. Paths with `..` are rejected.

The Twig filter returns the URL of the generated image:

~~~twig
<img class="resize" src="{{ '/media/portrait.jpg'|imagine('resize') }}" alt="Portrait">
~~~

The Twig function returns a complete `img` element; the third argument holds
additional HTML attributes:

~~~twig
{{ imagine('/media/portrait.jpg', 'crop', {class: 'crop', alt: 'Portrait'}) }}
~~~

Both take the image `path` and an optional `collection` name (default:
`default`).

## More information

The Herbie documentation describes how image paths, caching and URLs work:
[Images, files and downloads](https://herbie.tebe.ch/doc/contents/images-and-files).

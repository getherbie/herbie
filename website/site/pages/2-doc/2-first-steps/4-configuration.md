---
title: Configuration
excerpt: 'How the configuration file works, its default values and the most important settings.'
layout: doc
---

# Configuration

Herbie uses a configuration file to hold settings.
These default configurations are defined in the [config/defaults.php](https://github.com/getherbie/herbie/blob/3.x/config/defaults.php) file.

The following variables are available in the configuration file as PHP constants as constant strings:

~~~text
APP_PATH
SITE_PATH
WEB_PATH
WEB_URL
~~~

These constant strings are parsed at runtime.

## Absolute URLs

The Twig helpers `page_url()`, `page_link()`, `file_url()` and `file_link()` create absolute URLs with `absolute: true`. By default they use the scheme and host of the current request. In contexts without a request host (for example CLI), set `urls.origin` to `scheme://host` without a path; otherwise absolute URL generation fails with an error:

~~~php
<?php

return [
    'urls' => [
        'origin' => 'https://example.com',
    ],
];
~~~

Leave the value empty to keep the request-based behavior. The configured origin is also used by the special pages `sitemap.xml`, `robots.txt` and `atom.xml`, which render their URLs with `page_url(absolute: true)`.

## Publishing and preview

Pages can be saved as drafts or scheduled with `publish_at`/`unpublish_at`. The time values are interpreted in the configured site timezone. Preview URLs are signed, time-limited links that show the saved page even if it is not public.

A preview token is not bound to a single page or route: while it is valid, it grants access to every non-public page of the site. Treat the generated link like a temporary password and keep the secret private.

The token is intentionally lightweight (short HMAC, no per-page binding, no one-time use). It is meant for editorial preview links, not as a high-security protection mechanism. Keep the TTL short and rotate the secret to invalidate issued links.

The admin panel shows preview links for non-public pages in the page list and the page form, but only when `pages.preview.secret` is set; without a secret it shows no preview link. The links always show the saved page content, not unsaved form values.

~~~php
<?php

return [
    'pages' => [
        'timezone' => 'Europe/Zurich',
        'preview' => [
            // Required for preview-url and ?preview=... links.
            'secret' => 'long-random-secret',
            'ttl' => 3600,
        ],
    ],
];
~~~

Generate a preview link with the console command:

~~~bash
php vendor/bin/herbie preview-url my/page --absolute
~~~

## Redirects

Routes that no longer have a page can be redirected centrally via the
`redirects` setting in `site/config/data/redirects.json`. Keys are routes
(without leading slash); values are either a target route/URL (status 302)
or a `[target, status]` pair:

~~~json
{
    "old-page": ["new-page", 301],
    "legacy": "https://example.com/legacy"
}
~~~

Redirects only apply when no page exists at the requested route, chains
are resolved to their final target, and preview requests are never
redirected.

## Override settings

All default settings can be overridden in a separate configuration file.
This file must be located at `site/config/main.php`.

If only `site/config/main.dist.php` is present (the shipped template with placeholders), copy it to `site/config/main.php` and fill in your own values.

If Herbie finds a file with valid values, the default settings will be overwritten with them.

## Admin-managed data files

Data managed through the admin panel — users, roles, page fields, layouts,
page types, content types, data schemas and redirects — is stored as JSON
files under `site/config/data/` and loaded as the corresponding
`plugins.admin.*` (or `redirects`) configuration values:

~~~text
site/config/data/
├── users.json            # plugins.admin.users (credentials, 0600, keep out of git)
├── users.dist.json       # template for users.json (placeholder hash replacement)
├── roles.json            # plugins.admin.roles
├── layouts.json          # plugins.admin.layouts
├── content-types.json    # plugins.admin.contentTypes
├── redirects.json        # redirects
├── page-fields/<key>.json
├── page-types/<value>.json
└── schemas/<name>.json   # schema for the data file <name>.*
~~~

String values may contain `${env:NAME}` or `${env:NAME:-default}` tokens,
which are substituted from the environment at load time. Copies of these
sections still present in an existing `main.php` are ignored — the JSON
files are the only source (`admin:doctor` warns about ignored sections).

## Example

For a project, nice readable URLs and Twig debugging should be enabled.

For this purpose a file `site/config/main.php` is created with the following content:

~~~php
<?php

return [
    'components' => [
        'twigRenderer' => [
            'debug' => true
        ],
        'urlManager' => [
            'niceUrls' => true,
        ]
    ]
];
~~~

This overrides the desired settings.

## Dot notation

All configuration values can be accessed via a function with support for dot notation.

The following function calls:

{% verbatim %}
~~~twig
{{ site.config.as_string('charset') }}
{{ site.config.as_string('fileExtensions.pages') }}
{{ site.config.as_bool('plugins.CORE.enableTwigInLayoutFilter') }}
~~~
{% endverbatim %}

Return the following values:

~~~text
Charset = {{ site.config.as_string('charset') }}
Page extensions = {{ site.config.as_string('fileExtensions.pages') }}
Enable twig = {{ site.config.as_bool('plugins.CORE.enableTwigInLayoutFilter') }}
~~~

The getters with a `get` prefix, such as `get_as_string`, work the same way.

---
title: Page Properties
excerpt: 'The page properties block (front matter): predefined and custom variables, publishing and previews.'
layout: doc
---

# Page Properties

Any file with a supported extension that contains a page properties block, also known as front matter, is considered a valid page by Herbie.
The page properties block must be at the beginning of the file.
There must be valid YAML between two lines of three hyphens.
This sounds a bit complicated, but it is quite simple.
Here is an example for a page properties block:

~~~yaml
---
title: Get started with your own website
layout: default
---
~~~

Predefined variables or custom variables can be used as page properties.
These variables are available in all layout and content files as page variables.

## Predefined variables

There are some predefined and reserved variables that are used by the system.
These can be assigned a value in the page properties block of a page.
See [Variables](doc/contents/variables#page-variables) for the complete reference.

## Custom variables

Any custom variable in the page properties block that is not predefined will be automatically recognized by Herbie and made available in the layout files and page content.
The property names `data` and `segments` are reserved and cannot be used.
For example, if you declare a variable `class`, you can retrieve it in the layout file and use it to set a CSS class.

In the page properties you declare the value of the variable:

~~~yaml
---
title: Welcome to my website!
class: home
---
~~~

In the page content itself, you can access these variables as follows:

{% verbatim %}
~~~twig
{{ page.title }}
{{ page.class }}
~~~
{% endverbatim %}

And in layout files you output the variables the same:

{% verbatim %}
~~~html
<!DOCTYPE HTML>
<html>
<head>
    <title>{{ page.title }}</title>
</head>
<body class="{{ page.class }}">
    ...
</body>
</html>
~~~
{% endverbatim %}

This allows page variables to be used and enriched with additional custom variables of your choice.

## Publishing

Pages are public by default. To control visibility, use the publishing properties:

~~~yaml
---
title: My page
status: draft          # draft | published (default)
publish_at: 2026-12-31 10:00
unpublish_at: 2027-01-31 18:00
---
~~~

- `status: draft` hides the page from the public site.
- `publish_at` makes a published page public from that time on.
- `unpublish_at` hides a published page from that time on.
- Date/time values without an explicit offset are interpreted in `pages.timezone`.
- `hidden` only controls navigation elements like menus, sitemap or breadcrumb. It does not publish or unpublish a page.
- `sort` optionally orders a page among its siblings in page lists and menus (integer, ascending; without a value the numeric file/folder prefix is used as a legacy fallback, then the file name).
- Invalid `publish_at`/`unpublish_at` values fail closed: the page stays unpublished.
- If a parent page is not public, its child pages are not public either.
- In the admin panel, new pages start as drafts. For non-public pages the admin offers a preview link in the page list and the page form when `pages.preview.secret` is configured (see [Configuration](doc/first-steps/configuration#publishing-and-preview)).

For draft or scheduled pages, generate a signed preview URL:

~~~bash
php vendor/bin/herbie preview-url my/page --absolute
~~~

The preview link shows the saved page content and sends no-store/noindex/no-referrer headers.

A preview token is not bound to the route it was generated for. While the token is valid, it can be used to preview any non-public page of the site, so share preview links only with people who may see all unpublished content.


---
title: Structure of a Page
excerpt: 'The structure of a page: page properties, named content segments and how layouts render them.'
layout: doc
---

# Structure of a Page

In the previous chapters it was explained that a page corresponds to a text file in the page directory.
In the simplest case, a text file looks something like this:

```yaml
---
title: A simple page
---

The content about the simple page.
```

Herbie creates a page title and adds the text to the default content segment below the page properties.

## Named content segments

Unfortunately, most websites are not that simple.
Usually they are based on multi-column layouts that you want to fill independently.
This can be achieved with Herbie by using named content segments.
A named content segment is defined by three hyphens, a space, the segment ID, a space and another three hyphens, for example:

~~~text
--- sidebar ---
~~~

The following text is then assigned to the content segment with ID sidebar.
Let's look at a slightly more complicated example:

```yaml
---
title: A page with content segments
---

Content is assigned to the default segment.

--- left ---

Content is assigned to the left segment.

--- right ---

Content is assigned to the right segment.
```


With this simple rule you can fill content of a page into several containers and address them within the layout.
In this way, more complex layouts can be handled even with simple text files.

## Render content segments in layout

In layout files content segments are rendered using a global `content` variable.

{% verbatim %}
```twig
{{ content.default|raw }}
```
{% endverbatim %}

The `content` variable expects the segment ID as the key name.
The `raw` filter prevents Twig from escaping the rendered HTML.
If no segment was specified in the page file, the default name must be used.

{% verbatim %}
```html
<body>
    <div class="segment-default">
        {{ content.default|raw }}
    </div>
    <div class="segment-left">
        {{ content.left|raw }}
    </div>
    <div class="segment-right">
        {{ content.right|raw }}
    </div>
</body>
```
{% endverbatim %}

An illustrative example can also be found in the [default layout of this website on GitHub](https://github.com/getherbie/herbie/blob/3.x/website/site/themes/default/default.twig).
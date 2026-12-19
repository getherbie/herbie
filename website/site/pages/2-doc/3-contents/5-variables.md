---
title: Variables
excerpt: 'The page, site and content variables Herbie generates and provides in the templating system.'
layout: doc
---

# Variables

Herbie crawls certain directories of the website and processes text files that contain a page properties block. 
For each of these files, different data is generated and made available in the templating system.

To avoid polluting the global namespace, this data is wrapped in three objects. 
These objects can be accessed in the layout and content files using normal Twig variables.

Here are some examples:

{% verbatim %}
~~~twig
{{ content.default|raw }}
{{ page.title }}
{{ page.layout }}
{{ site.language }}
{{ site.route }}
~~~
{% endverbatim %}

More details on these variables are provided below.

## Global variables

{{ include_only('@site/partials/variables.twig', {type:'vars_global'}) }}

## Content variables

{{ include_only('@site/partials/variables.twig', {type:'vars_content'}) }}

## Page variables

Page variables are defined in the [page properties block](doc/contents/page-properties).
{{ include_only('@site/partials/variables.twig', {type:'vars_page'}) }}

## Site variables

{{ include_only('@site/partials/variables.twig',{type:'vars_site'}) }}

---
title: Twig Globals
excerpt: 'The global Twig variables page, site and content.'
layout: doc
---

# Twig Globals

Herbie provides three global variables in Twig layouts. `page` and `site` are also available in content files; `content` is layout-only.

## Global variables

{{ include_only('@site/partials/variables.twig', {type:'vars_global', typeFirst:true}) }}

Details on the properties of these objects are documented under [Variables](doc/contents/variables).

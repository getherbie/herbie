---
title: Twig Tests
excerpt: 'The Twig tests Herbie provides for boolean checks in layouts and content files.'
layout: doc
---

# Twig Tests

Herbie is using Twig Tests for evaluating boolean conditions in layout and content files.
In addition to the built-in tests of Twig, the following tests are available.

{{ include_only('@site/partials/twig_features.twig', {type:'twig_tests'}) }}

## Built-in Tests

In addition to the tests mentioned above, Twig's built-in tests are of course also available.
Please note that some of the tests may require the installation of additional Composer packages.
See the [official Twig documentation](https://twig.symfony.com/doc/3.x/tests/index.html) for the complete list and examples.

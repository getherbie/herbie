---
title: Homepage
hero:
  eyebrow: Flat-file CMS
  title: Websites built from text files.
  subtitle: Herbie is a blazing fast, lightweight, and highly customizable CMS running on PHP, Twig, Markdown, and YAML. No database required — and with the new admin interface, you can edit everything comfortably in the browser.
  primary_label: Get started
  primary_route: doc/first-steps/quickstart
  demo_label: View demos
  demo_url: https://demo.herbie.tebe.ch/
  demos:
    - label: Photo Gallery
      url: https://demo.herbie.tebe.ch/?site=gallery
    - label: Hut Guide
      url: https://demo.herbie.tebe.ch/?site=huetten
    - label: Cookbook
      url: https://demo.herbie.tebe.ch/?site=cookbook
    - label: Star Atlas
      url: https://demo.herbie.tebe.ch/?site=stars
  tertiary_label: View on GitHub
  tertiary_url: https://github.com/getherbie/herbie
  badges:
    - alt: Packagist downloads
      url: https://packagist.org/packages/getherbie/herbie
      image: https://img.shields.io/packagist/dt/getherbie/herbie.svg
    - alt: GitHub release
      url: https://github.com/getherbie/herbie/releases
      image: https://img.shields.io/github/release/getherbie/herbie/all.svg
    - alt: License BSD 3-Clause
      url: https://github.com/getherbie/herbie/blob/3.x/LICENCE.md
      image: https://img.shields.io/badge/License-BSD%203--Clause-blue.svg
    - alt: PHP from Packagist
      url: https://packagist.org/packages/getherbie/herbie
      image: https://img.shields.io/packagist/php-v/getherbie/herbie.svg
---

<div class="admin-highlight">
    <h2>Edit your site in the browser</h2>
    <p>The optional admin plugin adds a complete web interface at <code>/admin</code> — so you can maintain your finished site without FTP or Git:</p>
    <div class="admin-gallery" data-gallery aria-roledescription="carousel" aria-label="Admin interface screenshots">
        <div class="admin-gallery-main">
            <img class="admin-shot admin-gallery-slide is-active" src="/media/admin/dashboard.png" alt="Admin dashboard with counts for pages, data, media and trash" data-caption="Dashboard: pages, data, media and trash at a glance.">
            <img class="admin-shot admin-gallery-slide" src="/media/admin/pages.png" alt="Admin pages list in tree view with search and status indicators" data-caption="Pages in tree view, with search and status indicators.">
            <img class="admin-shot admin-gallery-slide" src="/media/admin/edit.png" alt="Page editor with general fields, content editor and publishing sidebar" data-caption="Page editor with publishing sidebar.">
            <img class="admin-shot admin-gallery-slide" src="/media/admin/data.png" alt="Admin data files list with a JSON data file" data-caption="Data files, edited as typed records.">
            <img class="admin-shot admin-gallery-slide" src="/media/admin/media.png" alt="Media library with folders, uploads and previews" data-caption="Media library with folders and previews.">
            <img class="admin-shot admin-gallery-slide" src="/media/admin/pagefields.png" alt="Page fields overview with plugin defaults and site overrides" data-caption="Page fields from the plugin and your site.">
            <img class="admin-shot admin-gallery-slide" src="/media/admin/users.png" alt="Users list with roles" data-caption="Users and their roles.">
            <button type="button" class="admin-gallery-prev" aria-label="Previous screenshot">&#8249;</button>
            <button type="button" class="admin-gallery-next" aria-label="Next screenshot">&#8250;</button>
        </div>
        <p class="admin-gallery-caption">Dashboard: pages, data, media and trash at a glance.</p>
    </div>
</div>

<div class="feature-grid">
    <div class="feature-card">
        <h3>{{ icon('folder2-open', 20, 20) }} Everything stays a file</h3>
        <p>The admin edits the same text and data files your site runs on — Git-versioned, portable to any PHP host, no database lock-in.</p>
    </div>
    <div class="feature-card">
        <h3>{{ icon('tags', 20, 20) }} Forms fitted to your content</h3>
        <p>Field, layout and data schemas from your config become tailored editors — records stay plain YAML/JSON files.</p>
    </div>
    <div class="feature-card">
        <h3>{{ icon('people-fill', 20, 20) }} Publish when you're ready</h3>
        <p>New pages start as drafts, publication windows can be scheduled, and signed preview links show unfinished work only to people you share them with.</p>
    </div>
    <div class="feature-card">
        <h3>{{ icon('archive', 20, 20) }} Nothing gets lost</h3>
        <p>Mistakes are recoverable: deletions go to the trash, overwrites are backed up, and drafts autosave in your browser.</p>
    </div>
</div>

## What Herbie Is Built On

Herbie relies on battle-tested libraries:

* [Markdown](https://www.markdownguide.org), [reStructuredText](https://docutils.sourceforge.io/rst.html), and [Textile](https://textile-lang.com) for page content formatting
* [Twig](https://twig.symfony.com) as the template engine for layouts and core extensibility
* [YAML](http://www.yaml.org) and [JSON](https://www.json.org) for structured data
* [Composer](https://getcomposer.org) and [Packagist](https://packagist.org) for dependency and plugin management

Its plugin system makes Herbie highly extensible, with built-in support for:

* Application and route middlewares
* Event listeners
* Custom Twig filters, functions, tests, and globals
* Console commands

Herbie follows the PHP-FIG standards:

* [PSR-3](https://www.php-fig.org/psr/psr-3/) Logger Interface
* [PSR-4](https://www.php-fig.org/psr/psr-4/) Autoloading Standard
* [PSR-7](https://www.php-fig.org/psr/psr-7/) HTTP Message Interface
* [PSR-11](https://www.php-fig.org/psr/psr-11/) Container Interface
* [PSR-14](https://www.php-fig.org/psr/psr-14/) Event Dispatcher
* [PSR-15](https://www.php-fig.org/psr/psr-15/) HTTP Handlers
* [PSR-16](https://www.php-fig.org/psr/psr-16/) Simple Cache
* [PSR-17](https://www.php-fig.org/psr/psr-17/) HTTP Factories
* [PSR-20](https://www.php-fig.org/psr/psr-20/) Clock
* [PER-CS 3.0](https://www.php-fig.org/per/coding-style/) Coding Style

Quality is ensured through:

* Unit, integration, and acceptance testing with [Codeception](https://codeception.com)
* Static analysis with [PHPStan](https://phpstan.org)
* Automated code style enforcement with [PHP-CS-Fixer](https://github.com/FriendsOfPHP/PHP-CS-Fixer)

## Supported PHP Versions

8.3 / 8.4 / 8.5 / 8.6

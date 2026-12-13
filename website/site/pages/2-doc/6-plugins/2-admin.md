---
title: Admin
layout: doc
---

# Admin

The `admin` plugin is a system plugin with a small web interface for
managing pages, data files and media. It has no Composer dependencies.

## Configuration

Enable the plugin in `site/config/main.php` and set at least one user:

~~~php
<?php

return [
    'enabledPlugins' => 'twig,admin',
    'plugins' => [
        'admin' => [
            'users' => [
                'admin' => [
                    'password' => password_hash('a-long-random-password', PASSWORD_DEFAULT),
                    'language' => 'de',
                    'firstName' => 'Ada',
                    'lastName' => 'Lovelace',
                    'avatar' => 'avatars/ada.png',
                    'role' => 'admin',
                ],
            ],
        ],
    ],
];
~~~

`users` maps user names to hashes created with `password_hash()`, either
directly or as `['password' => …hash…, 'language' => 'de|en|it|fr', 'firstName' => …,
'lastName' => …, 'avatar' => …, 'role' => …, 'readOnly' => true|false]`; plain-text passwords
are rejected. Every user has exactly one role. Roles are configurable in
`plugins.admin.roles` (site entries add to or override the defaults). Each role
has a `label` (or a translated `labelKey`) and a list of `permissions`; a
permission is an exact key (`pages.create`), a namespace wildcard (`pages.*`)
or `*` for everything. Namespaces are `pages`, `media`, `data`, `fields`,
`layouts`, `types`, `contenttypes`, `users`, `tools` and `trash`. The defaults are
`admin` (`['*']`) with unrestricted access and `editor` with page, media and
data-record rights plus restoring trash entries for those areas. Access is checked server-side on every route (HTTP 403 on
denial), not only hidden in the sidebar. `defaultRole` (`editor`) is assigned
to accounts created in the admin panel; legacy users without `role`
remain admins. The optional `readOnly` flag (default `false`) is orthogonal
to the role: a read-only account can log in and open/fill every form its
role permits, but every POST (writing) request is rejected server-side —
intended for public demo accounts and for new users before they are
enabled. It can be set in the user form or with
`admin:create-user --read-only`, and no password-reset mail is sent to
read-only accounts. A stored language is applied when that user logs in. `avatar` accepts a path relative to
the media directory or an absolute `http(s)`
URL; the user list and the sidebar user menu render it as a Tabler simple avatar
and fall back to an initials placeholder.
`sessionTimeout` (default `1800` seconds),
`frontendBar` (default `true`), `showRawData` (default `false`; the 2.x name
`show_raw_data` is accepted as an alias), `mediaExtensions` and `mediaMaxSize`
are optional. PHP `post_max_size` must cover `mediaMaxSize` multiplied by
the number of files uploaded at once, otherwise PHP rejects the upload before
it reaches the application. `language` selects the UI language (`de`, `en`, `it` or `fr`);
when empty, the site language is used. Store real credentials outside the
repository and use HTTPS.
Logged-in users can edit their own profile in the user menu: first name, last
name, avatar, language and password. The user name and role stay read-only.
Changes, including a new password hash, are written to `site/config/main.php`
and take effect on the next request.

### Password hashes

Generate the hash with the same PHP version that serves the site and store only
the hash:

~~~bash
php -r "echo password_hash('a-long-random-password', PASSWORD_DEFAULT), PHP_EOL;"
~~~

Use single quotes in the config, otherwise PHP interprets the `$2y` prefix of
the hash as a variable. The `password_hash(...)` call inside the config also
works, but it keeps the plain-text password in `main.php`. When copying
`main.dist.php` to `main.php`, replace the `<plugin_admin_password_hash>`
placeholder; without a valid hash the plugin refuses to start.

Page and data forms are schema-driven. `plugins/admin/config.php` holds
generic defaults and the core front matter fields; `site/config/main.php` adds
site-specific fields, concrete layout names/segments, page type options and
record schemas for data files. A plugin field can stay generic while the site
supplies its options: `pagelayout` uses the configured `layouts`, `pagetype`
uses `types`, `mediaimage` offers all images in `@media` including its
folders in a thumbnail picker, and any field can override the defaults
with `items`. Field types are
`text`, `textarea`, `date`, `checkbox`, `checkboxlist`, `radiolist`,
`dropdownlist`, `multitext`, `matrix`, `yaml`, `label`, `pagelayout`,
`pagetype`, `contenttype`, `pageformat` and `mediaimage`. The `date` type uses the native date picker and
stores `YYYY-MM-DD`. Unconfigured keys are kept unchanged and data
files without a configuration remain raw YAML editors. Schema entries without
a data file are listed on the data page; there you can edit the schema, create
an empty YAML file for it or remove the entry. Site-specific page fields can be
added, edited and removed on the Page fields page; they are written to
`site/config/main.php` and appear in every page form. The Page fields, Layouts,
Types and Content types overviews all show plugin defaults from
`plugins/admin/config.php` merged with site entries. Each row has a source
badge, and the list can be filtered by all entries, site entries, overrides or
defaults. Plugin-only entries can be overridden but not deleted; deleting a site
override restores the plugin default. Layouts must have a file in the active
theme (or its parent) and at least one segment; the list also shows whether the
file exists. An empty segment key is the default segment and is added
automatically when only named segments were entered. Page types have a lowercase
value and a label, and the effective values populate the `type` dropdown in the
page form. A stored value that is no longer managed stays selectable until the
page is saved with another type, so old pages are not silently changed. Content
types follow the same workflow and populate the `content_type` dropdown.

## Using the admin area

Open `/admin/login` (or `/index.php/admin/login` when `niceUrls` is disabled)
and sign in. The dashboard shows counts for pages, data files and media, quick
actions for a new page, media, cache clearing, the trash (admins only) and the profile, the five most
recently edited pages or data files, and system information (Herbie/PHP version,
active plugins, cache sizes and writable paths). It links to these areas:

- **Pages** offers a tree view that shows only direct children of the selected
  page and skips a single homepage root, with clickable folder titles and child
  counts, breadcrumb and "one level up", and a flat "All pages" view. Orphaned
  pages, duplicate routes and hidden/redirect/custom-route pages are marked
  instead of being hidden. You can create, edit, move/rename and delete pages.
  Front matter fields are rendered according to their configured types, and the
  layout decides which content segments are edited; changing the layout in the
  form re-renders the segment editors server-side (entered values are kept,
  nothing is saved yet). New pages start as drafts;
  `status`, `publish_at` and `unpublish_at` are edited in the Publishing group
  of the page form. The list marks draft, scheduled, expired and
  invalid-schedule pages and, like the page form, offers a preview link for
  them when `pages.preview.secret` is configured (see
  [Configuration](doc/first-steps/configuration#publishing-and-preview));
  without a secret no preview link is shown. The page form's preview button
  shows the current, not yet saved form content — also for new pages, which
  preview under a virtual route without creating a file. The parent path is
  chosen from a combobox when creating a page and is read-only afterwards.
  In the tree view, pages are moved and copied media-style: cut or copy a
  page, navigate to the target level and paste it there, optionally under a
  new name; pasting a copy creates a draft and keeps the clipboard. Rows in
  the tree view can be reordered with up/down buttons, which update the
  siblings' explicit sort values sequentially (file names and routes stay
  unchanged; a legacy-derived hidden state is made explicit so visibility
  cannot flip, and saving a page materializes its effective sort value
  when absent). Moves can optionally record a redirect from the old route
  to the new one in the central `redirects` map (checkbox in the move form
  and paste bar). The flat
  list has no current level to paste into, so it keeps the explicit forms
  instead: duplicating opens a prefilled new-page draft, and the move form
  (which shows the page's breadcrumb trail and, for branches, the
  descendant count) also renames leaf pages and returns to the flat list
  afterwards.
- **List search**: the pages, media and data lists can be filtered with a
  search form (`?q=`). Pages match by title or route and are shown as a flat
  result list; resetting a page search returns to the tree folder or flat
  view it was started from. Media matches folder and file names in the
  current directory, data matches file names. When nothing matches, the
  empty state keeps the search form with a reset link.
- **Page fields**, **Layouts**, **Types** and **Content types** list plugin
  defaults together with site entries. Source badges distinguish `Plugin`,
  `Site` and overridden rows, and filters show all entries, site entries,
  overrides or defaults. Editing a plugin-only entry creates a site override;
  deleting an override restores the default. Site-only entries can be deleted.
  The active filter is kept when moving between the list and the forms.
- **Page fields** apply to every page form. Core fields such as `title` and
  `layout` stay in `plugins/admin/config.php` and can only be overridden; the
  edit form warns when an override may affect existing front matter. The key of
  a site field is editable on creation and read-only afterwards.
- **Layouts** need a file in the active theme and at least one segment; the list
  also marks a missing theme file. It shows the file name and, next to it, the
  layout name without the file extension (the value stored in a page's
  `layout` property); the edit form shows the same name below the file field.
  An empty segment key denotes the default content and is shown as `default`.
  The file name is read-only when editing.
- **Types** have a lowercase, read-only value and a label. The effective values
  populate the `type` dropdown in the page form, and legacy values remain
  selectable until the page is saved with a different type.
- **Content types** are MIME types with the same workflow. They populate the
  `content_type` dropdown, and legacy values stay selectable until the page is
  saved with a different content type.
- **Users** manages accounts from `site/config/main.php`. Each user has a
  password hash and a language; the user name is read-only on edit, leaving the
  password empty keeps the stored hash, and the current or last user cannot be
  deleted. Logged-in users edit their own first name, last name, avatar,
  language and password from the user menu; the user name and role stay
  read-only.
- **Data** lists YAML and JSON files from `@site/data`. Configured files are
  edited as lists of typed records with add/remove controls, or one record at a
  time (the mode can be switched per file in the UI); other files use a raw
  YAML or JSON textarea. Files are normalized on save in their own format
  and can be reformatted from the list — one file via its row menu or all
  files via the split-button dropdown in the page header. Files can be renamed from the list (the extension is kept, and a configured
  data schema moves to the new name). Files whose format differs from the
  configured data repository adapter are marked in the list and are not
  loaded on the website.
- **Media** browses `@media`, creates folders, uploads files (optionally
  replacing existing files), renames files
  and folders in place, cuts, copies and pastes files and folders, shows
  cached image thumbnails with a lightbox preview and file-type-specific
  icons for other files, opens and downloads files, copies public media
  URLs and deletes files and folders including their contents. Extensions and
  file size are configurable.
- **Tools** clears the system cache, Twig cache, image cache or published web
  assets individually or all at once and shows system information.
- **Trash and versions**: deleting a page, data file or medium moves it to the
  trash instead of deleting it outright; entries can be restored by users with
  `trash.update` plus the matching delete permission, while permanently
  purging stays admin-only (kept for `trashRetentionDays`, default 30 days, under
  `site/runtime/admin-trash/`). Saving a page or data file and overwriting a
  media upload first backs up the current file under
  `site/runtime/admin-backups/`; the page and data forms list the kept
  versions and can restore one in the browser. The page form additionally
  keeps an autosave draft in the browser and warns before leaving with
  unsaved changes.

Pages with descendants can be moved or deleted as a whole branch (the branch
folder moves or is trashed as one); direct requests without the explicit
branch flag are refused, and the homepage branch itself cannot be moved or
deleted. All write actions require a CSRF token, and successful writes
redirect back to the corresponding list (page deletions return to the tree
level or flat view they were started from).

While logged in, a small bar on frontend pages offers an edit link for the
current page and a logout button. Set `frontendBar` to `false` to hide it.
Messages are available in German, English, Italian and French; the choice is
initialized from the user record at login, kept in the session and can be
changed with the language selector in the sidebar. The selector uses a native dropdown and is generated
from the supported-language registry, so it also works well with more than ten
languages.

## Implementation notes

The plugin registers one PSR-15 route middleware on `^admin(/|$)` and one
listener on `LayoutRenderedEvent`. Page writes use the core
`PageWriterInterface`, which serializes front matter with `Yaml::dump()` and
invalidates the page cache. See `plugins/admin/README.md` for the full
route table and security notes.

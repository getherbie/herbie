# Milkdown editor bundle

Builds the Milkdown/Crepe editor used as progressive enhancement for the
page content textareas in the admin panel. It is only enabled for Markdown
pages (`md`/`markdown`); all other page formats keep their plain textareas
so their native syntax is never rewritten as Markdown. The bundle contains
both Milkdown presets (CommonMark and GFM); the admin plugin selects between
them from the site's `plugins.markdown` flavor/extensions configuration so
the editor dialect matches the website rendering. `editor.js` mirrors the
Crepe builder wiring with the preset made selectable (upstream Crepe
hardcodes CommonMark + GFM). Run `node preset-test.mjs` after building to
verify both presets round-trip as expected. The build output
(`milkdown.min.js` / `milkdown.min.css`) is intentionally not committed; it
is built on demand into `plugins/admin/assets/vendor/milkdown/`
(gitignored). Without the bundle, the admin page forms simply keep their
plain textareas (`admin:doctor` reports the missing bundle).

Scope: the editor deals with standard Markdown only. The sole Twig
concession is that expressions (`{{ … }}` / `{% … %}`) are tokenized as
opaque atoms (`twig.js`) so Markdown punctuation inside them is never
interpreted or escaped; they round-trip verbatim, render as code-like
chips and can be edited through a small inline popover. `<br>` tags are
the HTML concession: the `html` node schema renders them as real line
breaks but serializes the authored tag back verbatim, so hand-written
breaks (including a `<br>` at the end of a line or paragraph) survive
editing, preview and saving unchanged. Twig is never
evaluated or resolved in the editor — in particular there are no
destination previews for `file_url()`/`page_url()`: use plain paths in
link/image destinations (the admin pickers insert plain media/route
paths, `/media/…` and `/<route>`) or edit such lines in source mode.

Building requires Node.js. From this directory:

```sh
npm ci
npm run build
```

or, from the repository root, `composer admin:build-editor`, which runs the
same steps and removes `node_modules/` afterwards.

## Image editing

Images (inline and block) are edited through one custom popover
(`ImageEditorView` in `editor.js`) while an image is selected or the cursor
sits next to an inline image: Alt, Title, URL, Replace, Delete, OK and
Cancel. Emptying the URL field and confirming — or clicking Delete —
deletes the image. Crepe's own
block-image controls (operation icon, resize handle, caption input and
link importer) are hidden in `admin.css`; the popover is the single
editing surface. Replace (via the popover button or the overlay button
shown on hover over images at least 64px wide) and the TopBar image
button open the admin image
picker (`herbie:editor-image-replace-request` /
`herbie:editor-image-request` events carrying the editor container as
`source`); the picker selection or upload is applied via
`insertImage()`/`replaceImage()`. The picker is two-step: source tabs
(media library, external URL, upload) on the left only select and
preview, Alt/Title sit next to the preview on the right, and the footer
button confirms (a double-click on a thumbnail confirms directly).
Opening it for a replace switches the modal title, prefills the
Alt/Title fields with the current image's values and starts from the
current image (preview plus library selection or prefilled URL tab,
where applicable); confirming replaces
the whole image (src, alt and title — an emptied alt falls back to the
new file name, and a reset button sets the alt from the selected file
name). Paste/drop file upload into the editor is intentionally
disabled (the uploader returns no nodes, so no `blob:` URLs either);
uploads happen through the pickers only.

Note on "Caption" vs. Title: Markdown has no image caption. Both the
inline image title and the Crepe block caption serialize to the Markdown
title (`![alt](src "title")`), which websites render as the `title`
attribute — there is no `<figcaption>`. The popover therefore labels the
field "Title" for both kinds.

## API

The bundle exposes
`window.HerbieMilkdown.create(root, initial, onChange, flavor)` returning
`{ getMarkdown, setMarkdown, insertImage, replaceImage, insertLink,
closePopovers, destroy }`. It is initialized from `admin.js` and mirrored
back into the hidden textarea, which remains the form field (and the no-JS
fallback). `insertImage(src, alt, title)` inserts a new image at the
selection; `replaceImage(pos, src, alt, caption)` replaces the whole
image at `pos` (src, alt and title/caption from the new image).

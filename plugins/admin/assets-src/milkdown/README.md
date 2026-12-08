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

Building requires Node.js. From this directory:

```sh
npm ci
npm run build
```

or, from the repository root, `composer admin:build-editor`, which runs the
same steps and removes `node_modules/` afterwards.

Notes:

- The LaTeX and AI features stay disabled; the KaTeX library and its CSS
  are aliased to stubs (`katex-stub.js` / `empty.css`) so no KaTeX assets
  are bundled. The TopBar feature is enabled and renders a persistent
  toolbar above the editor.
- The bundle exposes `window.HerbieMilkdown.create(root, initial, onChange)`
  returning `{ getMarkdown, setMarkdown, destroy }`. It is initialized from
  `admin.js` and mirrored back into the hidden textarea, which remains the
  form field (and the no-JS fallback).

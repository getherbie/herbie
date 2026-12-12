import { createEditor } from './editor.js';

import '@milkdown/crepe/theme/common/style.css';
import '@milkdown/crepe/theme/classic.css';

// The LaTeX feature stays disabled at runtime and its KaTeX library/CSS are
// aliased to stubs in the build (see package.json), so no KaTeX assets are
// bundled. The AI feature is not enabled either.
function normalizeHardBreaks(markdown) {
  // Show <br> tags as real line breaks instead of literal text; they are
  // serialized back as Markdown hard breaks (two trailing spaces), which
  // render identically on the website.
  return markdown.replace(/<br\s*\/?>/gi, '  \n');
}

// flavor is resolved server-side from the site's Markdown configuration:
// 'gfm' when the website renders the GFM constructs, 'commonmark'
// otherwise. Missing/unknown values default to 'gfm' to preserve the
// previous Crepe behavior for direct API consumers.
async function create(root, initial, onChange, flavor) {
  const editor = await createEditor(
    root,
    normalizeHardBreaks(initial),
    flavor === 'commonmark' ? 'commonmark' : 'gfm',
    onChange,
  );

  return {
    getMarkdown: () => editor.getMarkdown(),
    setMarkdown: (markdown) => editor.setMarkdown(normalizeHardBreaks(markdown)),
    insertImage: (src, alt, caption) => editor.insertImage(src, alt, caption),
    replaceImage: (pos, src, alt, caption) => editor.replaceImage?.(pos, src, alt, caption),
    closePopovers: () => editor.closePopovers?.(),
    insertLink: (href, text, title) => editor.insertLink(href, text, title),
    replaceLink: (from, to, href, text, title) => editor.replaceLink?.(from, to, href, text, title),
    destroy: () => editor.destroy(),
  };
}

window.HerbieMilkdown = { create };

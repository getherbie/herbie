import { createEditor } from './editor.js';

import '@milkdown/crepe/theme/common/style.css';
import '@milkdown/crepe/theme/classic.css';

// The LaTeX feature stays disabled at runtime and its KaTeX library/CSS are
// aliased to stubs in the build (see package.json), so no KaTeX assets are
// bundled. The AI feature is not enabled either. <br> tags need no source
// rewriting here: the html node schema in editor.js renders them as real
// line breaks and serializes the authored tag back verbatim.

// flavor is resolved server-side from the site's Markdown configuration:
// 'gfm' when the website renders the GFM constructs, 'commonmark'
// otherwise. Missing/unknown values default to 'gfm' to preserve the
// previous Crepe behavior for direct API consumers.
async function create(root, initial, onChange, flavor) {
  const editor = await createEditor(
    root,
    initial,
    flavor === 'commonmark' ? 'commonmark' : 'gfm',
    onChange,
  );

  return {
    getMarkdown: () => editor.getMarkdown(),
    setMarkdown: (markdown) => editor.setMarkdown(markdown),
    insertImage: (src, alt, caption) => editor.insertImage(src, alt, caption),
    replaceImage: (pos, src, alt, caption) => editor.replaceImage?.(pos, src, alt, caption),
    closePopovers: () => editor.closePopovers?.(),
    insertLink: (href, text, title) => editor.insertLink(href, text, title),
    replaceLink: (from, to, href, text, title) => editor.replaceLink?.(from, to, href, text, title),
    destroy: () => editor.destroy(),
  };
}

window.HerbieMilkdown = { create };

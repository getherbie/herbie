// Roundtrip checks for both Markdown presets (commonmark and gfm).
// Requires a built bundle (`npm run build`) and jsdom (devDependency):
//   npm ci && npm run build && node preset-test.mjs
import { JSDOM } from 'jsdom';

const dom = new JSDOM('<!DOCTYPE html><body></body>', {
  url: 'http://localhost/',
  pretendToBeVisual: true,
});
global.window = dom.window;
global.document = dom.window.document;
global.HTMLElement = dom.window.HTMLElement;
global.Element = dom.window.Element;
global.Node = dom.window.Node;
global.MutationObserver = dom.window.MutationObserver;
global.SVGElement = dom.window.SVGElement;
global.ResizeObserver =
  dom.window.ResizeObserver ??
  class {
    observe() {}
    unobserve() {}
    disconnect() {}
  };
global.getComputedStyle = dom.window.getComputedStyle;
global.requestAnimationFrame = dom.window.requestAnimationFrame;
global.cancelAnimationFrame = dom.window.cancelAnimationFrame;

await import('../../assets/vendor/milkdown/milkdown.min.js');

const markdown = `# Title

Text with ~~struck~~ and www.example.com bare url.

| A | B |
|---|---|
| 1 | 2 |

- [ ] task unchecked
- [x] task checked

Footnote here.[^1]

[^1]: The note.

Normal **bold** link [x](https://example.com).
`;

let failures = 0;
function check(name, condition) {
  console.log(`${condition ? 'ok' : 'FAIL'} - ${name}`);
  if (!condition) failures += 1;
}

const results = {};
for (const flavor of ['commonmark', 'gfm']) {
  const container = document.createElement('div');
  document.body.appendChild(container);
  const editor = await window.HerbieMilkdown.create(
    container,
    markdown,
    () => {},
    flavor,
  );
  const struck = [...container.querySelectorAll('s, del')].some((el) =>
    el.textContent.includes('struck'),
  );
  results[flavor] = {
    mounted: !!container.querySelector('.ProseMirror'),
    topBarItems: container.querySelectorAll('.top-bar-item').length,
    hasTable: !!container.querySelector('table'),
    hasStrikethrough: struck,
    markdown: editor.getMarkdown(),
  };
  editor.setMarkdown('# Changed\n');
  results[flavor].afterSet = editor.getMarkdown();
  // The TopBar re-renders on every transaction; in commonmark mode its
  // format probe used to throw on the missing strike_through mark and
  // render empty after the first click/edit.
  await new Promise((resolve) => setTimeout(resolve, 50));
  results[flavor].topBarItemsAfterSet =
    container.querySelectorAll('.top-bar-item').length;
  editor.destroy();
  container.remove();
}

const commonmark = results.commonmark;
const gfm = results.gfm;

check('commonmark editor mounts', commonmark.mounted);
check('gfm editor mounts', gfm.mounted);
check('commonmark: no table element', !commonmark.hasTable);
check(
  'commonmark: strikethrough stays literal text (mark registered only for the top-bar probe)',
  !commonmark.hasStrikethrough && commonmark.markdown.includes('~~struck~~'),
);
check(
  'commonmark: task list stays literal text',
  commonmark.markdown.includes('\\[ ]'),
);
check(
  'commonmark: footnote stays literal text',
  commonmark.markdown.includes('\\[^1]'),
);
check('gfm: table element present', gfm.hasTable);
check('gfm: strikethrough element present', gfm.hasStrikethrough);
check(
  'gfm: task list round-trips',
  gfm.markdown.includes('\n- [ ] task unchecked'),
);
check(
  'gfm: footnote round-trips',
  gfm.markdown.includes('[^1]: The note.'),
);
check(
  'gfm: bare url autolinked',
  gfm.markdown.includes('[www.example.com](http://www.example.com)'),
);
check(
  'commonmark top-bar has fewer items than gfm (strikethrough, task list, table)',
  gfm.topBarItems === commonmark.topBarItems + 3,
);
check(
  'setMarkdown works in both presets',
  commonmark.afterSet.includes('# Changed') && gfm.afterSet.includes('# Changed'),
);
check(
  'top-bar survives transactions in both presets',
  commonmark.topBarItemsAfterSet > 0 && gfm.topBarItemsAfterSet > 0,
);

if (failures > 0) {
  console.error(`${failures} preset check(s) failed.`);
  process.exitCode = 1;
} else {
  console.log('All preset checks passed.');
}

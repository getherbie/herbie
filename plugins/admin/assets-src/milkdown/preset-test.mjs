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
global.IntersectionObserver =
  dom.window.IntersectionObserver ??
  class {
    observe() {}
    unobserve() {}
    disconnect() {}
  };
if (!dom.window.Range.prototype.getBoundingClientRect) {
  dom.window.Range.prototype.getBoundingClientRect = () => ({
    x: 0, y: 0, width: 0, height: 0, top: 0, right: 0, bottom: 0, left: 0,
    toJSON() { return this; },
  });
}
if (!dom.window.Range.prototype.getClientRects) {
  dom.window.Range.prototype.getClientRects = () => ({
    length: 0,
    item: () => null,
    [Symbol.iterator]: function* () {},
  });
}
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

{
  const container = document.createElement('div');
  document.body.appendChild(container);
  const editor = await window.HerbieMilkdown.create(
    container,
    'Text\n',
    () => {},
    'commonmark',
  );
  editor.insertImage('/media/team.jpg', 'Team');
  check(
    'insertImage inserts a markdown image',
    editor.getMarkdown().includes('![Team](/media/team.jpg)'),
  );
  check(
    'insertImage mid-text inserts an inline image',
    container.querySelectorAll('.milkdown-image-inline').length === 1 &&
      // Inline serialization stays in the same paragraph (no blank
      // line before/after the image as a block insertion would add).
      !editor.getMarkdown().includes('![Team](/media/team.jpg)\n\n'),
  );
  editor.insertLink('/contact', 'Contact');
  check(
    'insertLink inserts a markdown link',
    editor.getMarkdown().includes('[Contact](/contact)'),
  );
  editor.destroy();
  container.remove();

  const blockContainer = document.createElement('div');
  document.body.appendChild(blockContainer);
  const blockEditor = await window.HerbieMilkdown.create(
    blockContainer,
    '',
    () => {},
    'commonmark',
  );
  blockEditor.insertImage('/media/team.jpg', 'Team', 'My caption');
  check(
    'insertImage on an empty line inserts a block image',
    blockContainer.querySelectorAll('.milkdown-image-block').length === 1 &&
      blockEditor.getMarkdown().includes('![Team](/media/team.jpg'),
  );
  check(
    'insertImage block caption round-trips',
    blockEditor.getMarkdown().includes('My caption'),
  );
  blockEditor.destroy();
  blockContainer.remove();
}

// Twig expressions must round-trip verbatim as opaque atoms in both
// presets: Markdown punctuation inside them is never interpreted or
// escaped, and Twig inside code fences stays code.
const twigCases = [
  '{{ search_form() }}',
  '{{ a * b }}',
  '{{ a[0] }}',
  "{{ 'a ~ b' }}",
  "{{ foo('*x*') }}",
  '{{ _emphasis_ }}',
  '{% if a < b %}yes{% endif %}',
  "Text {{ page_link('contact', 'Go') }} and **bold** end.",
  "{{ {'a': {'b': 2}} }}",
  "{{ '}}' }}",
  '{% set x = {"k": "%}"} %}',
];

for (const flavor of ['commonmark', 'gfm']) {
  for (const input of twigCases) {
    const container = document.createElement('div');
    document.body.appendChild(container);
    const editor = await window.HerbieMilkdown.create(
      container,
      input,
      () => {},
      flavor,
    );
    const output = editor.getMarkdown().trim();
    const chips = container.querySelectorAll(
      'span[data-type="twig_expression"]',
    ).length;
    check(
      `${flavor}: twig round-trips verbatim: ${input}`,
      output === input,
    );
    check(
      `${flavor}: twig rendered as atom(s): ${input}`,
      chips >= 1,
    );
    editor.destroy();
    container.remove();
  }

  const fenceInput = '```twig\n{{ not_an_atom }}\n```\n';
  const container = document.createElement('div');
  document.body.appendChild(container);
  const editor = await window.HerbieMilkdown.create(
    container,
    fenceInput,
    () => {},
    flavor,
  );
  check(
    `${flavor}: twig in code fence stays code (no atom)`,
    container.querySelectorAll('span[data-type="twig_expression"]').length ===
      0 && editor.getMarkdown().includes('{{ not_an_atom }}'),
  );
  editor.destroy();
  container.remove();
}



// Interaction checks in jsdom: image popover/overlay and the Twig atom
// editor popover open on mouse events. jsdom has no layout, so rects and
// elementFromPoint are stubbed deterministically for this section only.
{
  global.HTMLInputElement = dom.window.HTMLInputElement;
  global.HTMLTextAreaElement = dom.window.HTMLTextAreaElement;
  global.MouseEvent = dom.window.MouseEvent;
  global.KeyboardEvent = dom.window.KeyboardEvent;
  global.Event = dom.window.Event;
  global.CustomEvent = dom.window.CustomEvent;
  const fakeRect = (width = 200, height = 100) => ({
    x: 0, y: 0, left: 0, top: 0, right: width, bottom: height,
    width, height, toJSON() { return {}; },
  });
  dom.window.Range.prototype.getBoundingClientRect = fakeRect;
  dom.window.Range.prototype.getClientRects = () => [fakeRect()];
  let pointTarget = null;
  dom.window.document.elementFromPoint = () =>
    pointTarget || document.querySelector('.ProseMirror');

  const container = document.createElement('div');
  document.body.appendChild(container);
  const editor = await window.HerbieMilkdown.create(
    container,
    "Text ![Team](/media/tulpen.jpg \"T\") after. {{ a * b }}\n",
    () => {},
    'commonmark',
  );
  const pm = container.querySelector('.ProseMirror');
  pm.getBoundingClientRect = () => ({
    x: 0, y: 0, left: 0, top: 0, right: 400, bottom: 400,
    width: 400, height: 400, toJSON() { return {}; },
  });
  const mouse = (type) =>
    new dom.window.MouseEvent(type, { bubbles: true, cancelable: true, button: 0 });

  const img = container.querySelector('.milkdown-image-inline img');
  pointTarget = img;
  img.dispatchEvent(mouse('mousedown'));
  check(
    'image mousedown opens image popover with alt',
    document.querySelector('.milkdown-image-editor input')?.value === 'Team',
  );

  img.getBoundingClientRect = () => fakeRect(200, 100);
  img.dispatchEvent(mouse('mousemove'));
  const overlay = document.querySelector('.milkdown-image-overlay');
  check(
    'overlay shown on hover over wide image',
    !!overlay && overlay.style.display !== 'none',
  );

  img.getBoundingClientRect = () => fakeRect(40, 40);
  img.dispatchEvent(mouse('mousemove'));
  check(
    'overlay hidden on hover over narrow image',
    overlay.style.display === 'none',
  );

  const chip = container.querySelector('span[data-type="twig_expression"]');
  pointTarget = chip;
  chip.dispatchEvent(mouse('mousedown'));
  chip.dispatchEvent(mouse('mouseup'));
  chip.dispatchEvent(mouse('click'));
  check(
    'twig chip click opens twig editor with source',
    document.querySelector('.twig-expression-editor textarea')?.value ===
      '{{ a * b }}',
  );

  editor.destroy();
  container.remove();
}

if (failures > 0) {
  console.error(`${failures} preset check(s) failed.`);
  process.exitCode = 1;
} else {
  console.log('All preset checks passed.');
}

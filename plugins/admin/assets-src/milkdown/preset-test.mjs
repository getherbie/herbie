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
  editor.insertLink('/contact', 'Contact', 'Der Titel');
  check(
    'insertLink inserts a markdown link with title',
    editor.getMarkdown().includes('[Contact](/contact "Der Titel")'),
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

  // A selection spanning several blocks cannot be replaced inline or
  // by a block node; inserting must collapse it instead of throwing.
  const crossContainer = document.createElement('div');
  document.body.appendChild(crossContainer);
  const crossEditor = await window.HerbieMilkdown.create(
    crossContainer,
    'First paragraph.\n\nSecond paragraph.\n',
    () => {},
    'commonmark',
  );
  const proseMirror = crossContainer.querySelector('.ProseMirror');
  proseMirror.focus();
  window.getSelection().selectAllChildren(proseMirror);
  document.dispatchEvent(new window.Event('selectionchange'));
  await new Promise((resolve) => setTimeout(resolve, 50));
  let threw = false;
  try {
    crossEditor.insertImage('/media/cross.jpg', 'Cross');
  } catch {
    threw = true;
  }
  check('insertImage with cross-block selection does not throw', !threw);
  check(
    'insertImage with cross-block selection inserts the image',
    crossEditor.getMarkdown().includes('![Cross](/media/cross.jpg)'),
  );
  crossEditor.destroy();
  crossContainer.remove();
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

// <br> tags must round-trip verbatim in every position (mid-line,
// before a soft line ending, doubled, at the end of a paragraph) and
// render as real breaks, never as literal text or paragraph breaks.
const brCases = [
  'Line one<br>Line two',
  'Line one<br>\nLine two',
  'Line one<br/>\nLine two',
  'Line one<br />Line two',
  'Line one<BR>Line two',
  'Line one<br class="x">Line two',
  'Line one <br>\nLine two',
  'Line one<br><br>Line two',
  'Line one<br>\n\nNext para',
  '- one<br>\n  two\n- three',
  'Use `a<br>b` here',
  "{{ 'a<br>b' }}",
  '```\na<br>\nb\n```',
];

for (const flavor of ['commonmark', 'gfm']) {
  for (const input of brCases) {
    const container = document.createElement('div');
    document.body.appendChild(container);
    const editor = await window.HerbieMilkdown.create(
      container,
      input,
      () => {},
      flavor,
    );
    check(
      `${flavor}: br round-trips verbatim: ${JSON.stringify(input)}`,
      editor.getMarkdown().trim() === input.trim(),
    );
    editor.destroy();
    container.remove();
  }
}

{
  const container = document.createElement('div');
  document.body.appendChild(container);
  const editor = await window.HerbieMilkdown.create(
    container,
    "## Contact address\n\nThomas Breuss<br>\nBirsweg 5<br>\nCH-4203 Grellingen<br>\n\nPhone: +41 79 332 67 81<br>\nEmail: {{ page_link('contact', 'Use the contact form') }}\n",
    () => {},
    'commonmark',
  );
  const proseMirror = container.querySelector('.ProseMirror');
  check(
    'imprint: br tags render as break elements, not literal text',
    container.querySelectorAll('br[data-type="html"]').length === 4 &&
      !proseMirror.textContent.includes('<br>'),
  );
  check(
    'imprint: br lines stay within their paragraphs',
    proseMirror.querySelectorAll('p').length === 2,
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
    "Text ![Team](/media/tulpen.jpg \"T\") after. {{ a * b }} [Link](https://example.com \"Titel\")\n",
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
  check(
    'image popover field order is Alt, URL, Title',
    [...document.querySelectorAll('.milkdown-image-editor input')]
      .map((el) => el.getAttribute('aria-label'))
      .join(',') === 'Alt,URL,Title',
  );
  await new Promise((resolve) => setTimeout(resolve, 20));
  check(
    'image popover autofocuses Alt with cursor at end',
    document.activeElement?.getAttribute('aria-label') === 'Alt' &&
      document.activeElement.selectionStart ===
        document.activeElement.value.length,
  );

  // Escape dismisses (suppressing reopen); Enter on the still-selected
  // image does not reopen it either — Enter stays a normal paragraph
  // break (the Milkdown/PM default), popovers open on click only.
  document
    .querySelector('.milkdown-image-editor input')
    .dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
  const afterEscape = !document.querySelector('.milkdown-image-editor');
  pm.dispatchEvent(
    new dom.window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }),
  );
  check(
    'Enter does not reopen image popover after Escape',
    afterEscape && !document.querySelector('.milkdown-image-editor'),
  );

  // Reopen via click for the Tab checks below (Escape closed it above).
  // Re-query the element: the Enter transaction may have replaced it.
  const reopenImg = container.querySelector('.milkdown-image-inline img');
  pointTarget = reopenImg;
  reopenImg?.dispatchEvent(mouse('mousedown'));

  // Tab cycles within the popover with per-field selection rules:
  // URL gets select-all, prose fields (Title here) cursor-at-end.
  await new Promise((resolve) => setTimeout(resolve, 20));
  const tabKey = (shiftKey = false) =>
    new dom.window.KeyboardEvent('keydown', { key: 'Tab', shiftKey, bubbles: true, cancelable: true });
  document.querySelector('.milkdown-image-editor input[aria-label="Alt"]').focus();
  document.querySelector('.milkdown-image-editor input[aria-label="Alt"]')
    .dispatchEvent(tabKey());
  check(
    'Tab from Alt moves to URL with all selected',
    document.activeElement?.getAttribute('aria-label') === 'URL' &&
      document.activeElement.selectionStart === 0 &&
      document.activeElement.selectionEnd === document.activeElement.value.length,
  );
  document.activeElement.dispatchEvent(tabKey());
  check(
    'Tab from URL moves to Title with cursor at end',
    document.activeElement?.getAttribute('aria-label') === 'Title' &&
      document.activeElement.selectionStart === document.activeElement.value.length,
  );
  document.activeElement.dispatchEvent(tabKey(true));
  check(
    'Shift-Tab from Title moves back to URL with all selected',
    document.activeElement?.getAttribute('aria-label') === 'URL' &&
      document.activeElement.selectionStart === 0,
  );

  reopenImg.getBoundingClientRect = () => fakeRect(200, 100);
  reopenImg.dispatchEvent(mouse('mousemove'));
  const overlay = document.querySelector('.milkdown-image-overlay');
  check(
    'overlay shown on hover over wide image',
    !!overlay && overlay.style.display !== 'none',
  );

  reopenImg.getBoundingClientRect = () => fakeRect(40, 40);
  reopenImg.dispatchEvent(mouse('mousemove'));
  check(
    'overlay hidden on hover over narrow image',
    overlay.style.display === 'none',
  );

  // Simple deletion: the Delete button removes the image outright
  // (keyboard deletion works too, since opening the popover no longer
  // steals focus from the editor).
  const imageDeleteButton = document.querySelector(
    '.milkdown-image-editor button[aria-label="Delete"]',
  );
  imageDeleteButton?.dispatchEvent(mouse('click'));
  check(
    'Delete button deletes the image',
    !!imageDeleteButton &&
      !container.querySelector('.milkdown-image-inline img') &&
      !editor.getMarkdown().includes('![Team]'),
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

  const anchor = container.querySelector('.ProseMirror a');
  pointTarget = anchor;
  anchor.dispatchEvent(mouse('mousedown'));
  check(
    'link mousedown opens link popover with href',
    document.querySelector('.milkdown-link-editor input[aria-label="URL"]')?.value ===
      'https://example.com' &&
      document.querySelector('.milkdown-link-editor input[aria-label="Link text"]')?.value ===
        'Link' &&
      document.querySelector('.milkdown-link-editor input[aria-label="Title"]')?.value === 'Titel',
  );
  check(
    'link popover field order is Link text, URL, Title',
    [...document.querySelectorAll('.milkdown-link-editor input')]
      .map((el) => el.getAttribute('aria-label'))
      .join(',') === 'Link text,URL,Title',
  );
  await new Promise((resolve) => setTimeout(resolve, 20));
  check(
    'link popover autofocuses Link text with cursor at end',
    document.activeElement?.getAttribute('aria-label') === 'Link text' &&
      document.activeElement.selectionStart ===
        document.activeElement.value.length,
  );

  // Same simple deletion for links: the Delete button removes the
  // link but keeps its text.
  const linkDeleteButton = document.querySelector(
    '.milkdown-link-editor button[aria-label="Delete"]',
  );
  linkDeleteButton?.dispatchEvent(mouse('click'));
  check(
    'Delete button removes link, keeping text',
    !!linkDeleteButton &&
      !container.querySelector('.ProseMirror a') &&
      editor.getMarkdown().includes('Link'),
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

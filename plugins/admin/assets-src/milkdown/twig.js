// Twig expressions as opaque inline atoms.
//
// Herbie renders Twig inside page segments before Markdown, so segments
// may contain {{ … }} and {% … %} mixed with prose. Without protection the
// Markdown parser interprets Markdown punctuation *inside* such an
// expression ({{ a * b }} becomes {{ a \* b }}, {{ foo('*x*') }} renders
// its argument in italics), corrupting the Twig source on save. This
// module tokenizes Twig delimiters at the Micromark level (before any
// emphasis parsing), stores each expression as a leaf atom node holding
// the original source, and serializes it back verbatim.
import { Plugin, PluginKey, NodeSelection } from '@milkdown/kit/prose/state';
import { $nodeSchema, $prose, $remark } from '@milkdown/kit/utils';
import { editorCtx } from '@milkdown/kit/core';

const TWIG_ID = 'twig_expression';

const CODE_OPEN_BRACE = 123; // {
const CODE_CLOSE_BRACE = 125; // }
const CODE_PERCENT = 37; // %
const CODE_SINGLE_QUOTE = 39; // '
const CODE_DOUBLE_QUOTE = 34; // "
const CODE_BACKSLASH = 92; // \

function tokenizeTwigText(effects, ok, nok) {
  let kind = '';
  let braceDepth = 0;
  let quote = null;
  let escaped = false;
  return start;

  function start(code) {
    if (code !== CODE_OPEN_BRACE) return nok(code);
    effects.enter('twigText');
    effects.enter('data');
    effects.consume(code);
    return openSecond;
  }

  function openSecond(code) {
    if (code !== CODE_OPEN_BRACE && code !== CODE_PERCENT) return nok(code);
    kind = code === CODE_OPEN_BRACE ? '{{' : '{%';
    effects.consume(code);
    return data;
  }

  function data(code) {
    if (code === null) return nok(code);

    if (quote !== null) {
      effects.consume(code);
      if (escaped) {
        escaped = false;
      } else if (code === CODE_BACKSLASH) {
        escaped = true;
      } else if (code === quote) {
        quote = null;
      }
      return data;
    }

    if (code === CODE_SINGLE_QUOTE || code === CODE_DOUBLE_QUOTE) {
      quote = code;
      effects.consume(code);
      return data;
    }

    if (code === CODE_OPEN_BRACE) {
      braceDepth += 1;
      effects.consume(code);
      return data;
    }

    if (code === CODE_CLOSE_BRACE) {
      if (braceDepth > 0) {
        braceDepth -= 1;
        effects.consume(code);
        return data;
      }
      if (kind === '{{') {
        effects.consume(code);
        return closeBrace;
      }
      // A stray } inside a {% … %} tag is plain data.
      effects.consume(code);
      return data;
    }

    if (kind === '{%' && code === CODE_PERCENT && braceDepth === 0) {
      effects.consume(code);
      return closePercent;
    }

    effects.consume(code);
    return data;
  }

  function closeBrace(code) {
    if (code !== CODE_CLOSE_BRACE) return data(code);
    effects.consume(code);
    return finish(code);
  }

  function closePercent(code) {
    if (code !== CODE_CLOSE_BRACE) return data(code);
    effects.consume(code);
    return finish(code);
  }

  function finish(code) {
    effects.exit('data');
    effects.exit('twigText');
    return ok(code);
  }
}

function previousTwig(code) {
  // A preceding backslash escapes the brace unless it is itself escaped.
  return (
    code !== CODE_BACKSLASH ||
    this.events[this.events.length - 1]?.[1]?.type === 'characterEscape'
  );
}

const twigSyntaxExtension = {
  text: {
    [CODE_OPEN_BRACE]: {
      name: 'twigText',
      tokenize: tokenizeTwigText,
      previous: previousTwig,
    },
  },
};

function twigFromMarkdown() {
  return {
    enter: {
      twigText(token) {
        this.enter({ type: 'twigExpression', value: '' }, token);
        this.buffer();
      },
    },
    exit: {
      twigText(token) {
        const data = this.resume();
        const node = this.stack[this.stack.length - 1];
        this.exit(token);
        node.value = data;
      },
    },
  };
}

export const remarkTwigPlugin = $remark('remarkTwig', () => function () {
  const data = this.data();
  data.micromarkExtensions ??= [];
  data.micromarkExtensions.push(twigSyntaxExtension);
  data.fromMarkdownExtensions ??= [];
  data.fromMarkdownExtensions.push(twigFromMarkdown());
  data.toMarkdownExtensions ??= [];
  data.toMarkdownExtensions.push({
    handlers: {
      twigExpression: (node) => node.value,
    },
  });
  return () => undefined;
});

// Inline editor for the atom's source, shown while the atom is selected
// (a click selects it). Applies via setNodeMarkup so the serializer writes
// exactly the entered text. Escape/cancel suppresses reopening until the
// atom is clicked again.
class TwigExpressionEditorView {
  constructor(view) {
    this.view = view;
    this.dom = null;
    this.pos = null;
    this.suppressedPos = null;
    this.input = null;
  }

  open(pos, source) {
    const dom = document.createElement('div');
    dom.className = 'twig-expression-editor';

    // A textarea (soft wrap) instead of a single-line input: long
    // expressions stay readable and editable instead of scrolling
    // horizontally in a narrow field. Enter confirms, Shift+Enter
    // inserts a real newline into the source.
    const input = document.createElement('textarea');
    input.value = source;
    input.wrap = 'soft';
    input.rows = Math.min(6, Math.max(1, Math.ceil(source.length / 52)));
    input.setAttribute('aria-label', 'Twig');
    // The expression is one atomic value: select all on every focus
    // entry (initial focus and Tab navigation alike).
    input.addEventListener('focusin', () => input.select());

    const confirm = document.createElement('button');
    confirm.type = 'button';
    confirm.textContent = '✓';
    confirm.setAttribute('aria-label', 'OK');

    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.textContent = '✗';
    cancel.setAttribute('aria-label', 'Cancel');

    const apply = () => {
      const value = input.value.trim();
      const node = this.view.state.doc.nodeAt(pos);
      this.suppressedPos = pos;
      this.close();
      if (node?.type.name === TWIG_ID) {
        // Confirming with an empty field deletes the expression.
        const tr = value
          ? this.view.state.tr.setNodeMarkup(pos, undefined, {
              source: value,
            })
          : this.view.state.tr.delete(pos, pos + node.nodeSize);
        this.view.dispatch(tr);
      }
      this.view.focus();
    };
    const dismiss = () => {
      this.suppressedPos = pos;
      this.close();
      this.view.focus();
    };

    confirm.addEventListener('click', apply);
    cancel.addEventListener('click', dismiss);
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        apply();
      } else if (event.key === 'Escape') {
        event.preventDefault();
        dismiss();
      }
    });

    dom.append(input, confirm, cancel);
    document.body.append(dom);
    this.dom = dom;
    this.pos = pos;
    this.input = input;
    // Size the textarea to the actual field width so long expressions
    // wrap into a reasonable number of visible rows.
    const charsPerLine = Math.max(20, Math.floor(input.clientWidth / 8.4));
    input.rows = Math.min(8, Math.max(1, Math.ceil(source.length / charsPerLine)));
    this.reposition();
    this.repositionOnScroll = () => this.reposition();
    window.addEventListener('scroll', this.repositionOnScroll, true);
    window.addEventListener('resize', this.repositionOnScroll);
    // Like the image popover: a mousedown outside the popover/editor,
    // a window blur or a hidden tab closes this popover instead of
    // letting it linger over unrelated UI (e.g. above the image picker).
    this.closeOnOutside = (event) => {
      const target = event.target;
      if (
        target instanceof Node &&
        (this.dom?.contains(target) || this.view.dom.contains(target))
      ) {
        return;
      }
      this.close();
    };
    document.addEventListener('mousedown', this.closeOnOutside, true);
    this.closeOnBlur = () => this.close();
    window.addEventListener('blur', this.closeOnBlur);
    this.closeOnVisibility = () => {
      if (document.hidden) this.close();
    };
    document.addEventListener('visibilitychange', this.closeOnVisibility);
    input.focus();
    input.select();
  }

  close() {
    if (this.closeOnOutside) {
      document.removeEventListener('mousedown', this.closeOnOutside, true);
      this.closeOnOutside = null;
    }
    if (this.closeOnBlur) {
      window.removeEventListener('blur', this.closeOnBlur);
      this.closeOnBlur = null;
    }
    if (this.closeOnVisibility) {
      document.removeEventListener('visibilitychange', this.closeOnVisibility);
      this.closeOnVisibility = null;
    }
    if (this.repositionOnScroll) {
      window.removeEventListener('scroll', this.repositionOnScroll, true);
      window.removeEventListener('resize', this.repositionOnScroll);
      this.repositionOnScroll = null;
    }
    this.dom?.remove();
    this.dom = null;
    this.pos = null;
    this.input = null;
  }

  // The editor's visible area: its own box intersected with the
  // window, minus the sticky form action bar, which overlays the
  // bottom of the viewport while scrolling (mirrors editor.js).
  visibleEditorRect() {
    const raw = this.view.dom.getBoundingClientRect();
    let bottom = Math.min(raw.bottom, window.innerHeight);
    const sticky = document.querySelector('.admin-actions-sticky');
    if (sticky) {
      const sr = sticky.getBoundingClientRect();
      if (sr.bottom > 0 && sr.top < bottom && sr.left < raw.right && sr.right > raw.left) {
        bottom = Math.max(raw.top, sr.top);
      }
    }
    return {
      top: Math.max(raw.top, 0),
      bottom,
      left: Math.max(raw.left, 0),
      right: Math.min(raw.right, window.innerWidth),
    };
  }

  // Keep the popover inside the editor's visible area: below the atom
  // if it fits there, else above it, else clamped into the area
  // (overlapping the text) — hidden only while the atom is completely
  // outside the visible editor area. Re-run on scroll/resize.
  reposition() {
    if (!this.dom || this.pos === null) return;
    try {
      const domNode = this.view.nodeDOM(this.pos);
      const rect = domNode instanceof Element ? domNode.getBoundingClientRect() : null;
      const coords = rect
        ? { top: rect.top, bottom: rect.bottom, left: rect.left, right: rect.right }
        : this.view.coordsAtPos(this.pos);
      const editorRect = this.visibleEditorRect();
      if (
        coords.bottom <= editorRect.top ||
        coords.top >= editorRect.bottom ||
        coords.right <= editorRect.left ||
        coords.left >= editorRect.right
      ) {
        this.dom.style.display = 'none';
        return;
      }
      this.dom.style.display = '';
      // Never wider than the editor itself (a popover wider than the
      // editor would always protrude on one side); then re-size the
      // textarea rows to the resulting field width.
      this.dom.style.maxWidth = `${Math.max(200, editorRect.right - editorRect.left - 16)}px`;
      if (this.input) {
        const charsPerLine = Math.max(20, Math.floor(this.input.clientWidth / 8.4));
        this.input.rows = Math.min(8, Math.max(1, Math.ceil(this.input.value.length / charsPerLine)));
      }
      this.dom.style.left = `${Math.max(editorRect.left + 8, Math.min(coords.left, editorRect.right - this.dom.offsetWidth - 8))}px`;
      const below = coords.bottom + 8;
      if (below + this.dom.offsetHeight <= editorRect.bottom) {
        this.dom.style.top = `${below}px`;
      } else {
        const above = coords.top - this.dom.offsetHeight - 8;
        this.dom.style.top = `${
          above >= editorRect.top
            ? above
            : Math.max(editorRect.top + 8, editorRect.bottom - this.dom.offsetHeight - 8)
        }px`;
      }
      const popRect = this.dom.getBoundingClientRect();
      if (popRect.height > editorRect.bottom - editorRect.top - 16) {
        this.dom.style.display = 'none';
        return;
      }
      if (popRect.bottom > editorRect.bottom) {
        this.dom.style.top = `${editorRect.bottom - popRect.height - 8}px`;
      }
      if (popRect.top < editorRect.top) {
        this.dom.style.top = `${editorRect.top + 8}px`;
      }
      if (popRect.right > editorRect.right) {
        this.dom.style.left = `${Math.max(editorRect.left + 8, editorRect.right - popRect.width - 8)}px`;
      }
      if (popRect.left < editorRect.left) {
        this.dom.style.left = `${editorRect.left + 8}px`;
      }
    } catch {
      this.dom.style.display = 'none';
    }
  }

  update(view) {
    const selection = view.state.selection;
    const isAtom =
      selection instanceof NodeSelection &&
      selection.node.type.name === TWIG_ID;
    if (!isAtom) {
      this.suppressedPos = null;
      this.close();
      return;
    }
    if (selection.from === this.pos || selection.from === this.suppressedPos) {
      return;
    }
    this.close();
    this.open(selection.from, selection.node.attrs.source);
  }

  handleClick(view, pos) {
    const node = view.state.doc.nodeAt(pos);
    if (node?.type.name === TWIG_ID) {
      this.suppressedPos = null;
      this.pos = null;
    }
    return false;
  }

  destroy() {
    this.close();
  }
}

const twigExpressionViews = new WeakMap();

export function closeTwigExpressionPopovers(editor) {
  try {
    twigExpressionViews.get(editor)?.close();
  } catch {
    // Best-effort only.
  }
}

export const twigExpressionEditorPlugin = $prose((ctx) => {
  let editorView = null;
  return new Plugin({
    key: new PluginKey('twig-expression-editor'),
    view: (view) => {
      editorView = new TwigExpressionEditorView(view);
      try {
        twigExpressionViews.set(ctx.get(editorCtx), editorView);
      } catch {
        // Closing via the editor API is best-effort only.
      }
      return editorView;
    },
    props: {
      handleClick: (view, pos) => {
        editorView?.handleClick(view, pos);
        return false;
      },
    },
  });
});

export const twigExpressionSchema = $nodeSchema(TWIG_ID, () => ({
  group: 'inline',
  inline: true,
  atom: true,
  selectable: true,
  draggable: false,
  attrs: {
    source: { default: '', validate: 'string' },
  },
  parseDOM: [
    {
      tag: `span[data-type="${TWIG_ID}"]`,
      getAttrs: (dom) => ({
        source: dom.dataset.value ?? dom.textContent ?? '',
      }),
    },
  ],
  toDOM: (node) => {
    const dom = document.createElement('span');
    dom.dataset.type = TWIG_ID;
    dom.dataset.value = node.attrs.source;
    dom.className = 'twig-expression';
    dom.textContent = node.attrs.source;
    // Long sources are visually truncated by CSS; the full text stays
    // available via the tooltip (and untruncated in the editor popover).
    dom.title = node.attrs.source;
    return dom;
  },
  parseMarkdown: {
    match: (node) => node.type === 'twigExpression',
    runner: (state, node, type) => {
      state.addNode(type, { source: node.value });
    },
  },
  toMarkdown: {
    match: (node) => node.type.name === TWIG_ID,
    runner: (state, node) => {
      if (node.attrs.source) {
        state.addNode('twigExpression', undefined, node.attrs.source);
      }
    },
  },
}));

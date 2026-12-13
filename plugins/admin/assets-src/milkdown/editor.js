// Milkdown editor composition with a selectable preset.
//
// Upstream Crepe hardcodes both presets in its builder
// (Editor.make() … .use(commonmark) … .use(gfm)) and its config only
// toggles features, so the dialect cannot be chosen per site. This module
// mirrors the Crepe builder wiring (plugins, indent/upload configs and the
// enabled feature set) but applies the GFM preset only when the site's
// Markdown flavor includes it, so the editor never offers constructs the
// website would render as plain text. Based on @milkdown/crepe 7.24.0
// (MIT licensed, see assets/vendor/milkdown/LICENSE).
import { languages } from '@codemirror/language-data';
import { oneDark } from '@codemirror/theme-one-dark';
import { codeMirror } from '@milkdown/crepe/feature/code-mirror';
import { cursor } from '@milkdown/crepe/feature/cursor';
import { imageBlock } from '@milkdown/crepe/feature/image-block';
import { listItem } from '@milkdown/crepe/feature/list-item';
import { placeholder } from '@milkdown/crepe/feature/placeholder';
import { table } from '@milkdown/crepe/feature/table';
import { topBar } from '@milkdown/crepe/feature/top-bar';
import { createSlice } from '@milkdown/kit/ctx';
import {
  Editor,
  defaultValueCtx,
  editorCtx,
  editorViewCtx,
  editorViewOptionsCtx,
  preserveSourceCtx,
  rootCtx,
} from '@milkdown/kit/core';
import { clipboard } from '@milkdown/kit/plugin/clipboard';
import { history } from '@milkdown/kit/plugin/history';
import { indent, indentConfig } from '@milkdown/kit/plugin/indent';
import { listener, listenerCtx } from '@milkdown/kit/plugin/listener';
import { trailing } from '@milkdown/kit/plugin/trailing';
import { Plugin, PluginKey, NodeSelection } from '@milkdown/kit/prose/state';
import { Decoration } from '@milkdown/kit/prose/view';
import { upload, uploadConfig } from '@milkdown/kit/plugin/upload';
import { commonmark } from '@milkdown/kit/preset/commonmark';
import { gfm, strikethroughSchema } from '@milkdown/kit/preset/gfm';
import { getMarkdown, replaceAll, $prose, $nodeSchema } from '@milkdown/kit/utils';

import {
  remarkTwigPlugin,
  twigExpressionEditorPlugin,
  twigExpressionSchema,
  closeTwigExpressionPopovers,
} from './twig.js';

const FeaturesCtx = createSlice([], 'FeaturesCtx');
const CrepeCtx = createSlice({}, 'CrepeCtx');

// The TopBar always builds GFM items (strikethrough, task list); without
// the GFM preset their commands are not registered, so drop those items
// plus the table insert item (the table feature itself stays unloaded).
function withoutGfmItems(builder) {
  for (const key of ['formatting', 'list', 'insert']) {
    const group = builder.getGroup(key).group;
    group.items = group.items.filter(
      (item) => !['strikethrough', 'task-list', 'table'].includes(item.key),
    );
  }
}

// Images have no unified editing UI in Crepe (inline: no editor at all;
// block: caption/resize only, no alt or replace). Show one editor popover
// for both kinds while an image is selected (or the cursor sits next to
// an inline image): alt text, title, URL, replace via the admin image
// picker, and delete via an emptied URL field. There is no caption in
// Markdown: both the inline title and the block caption serialize to
// the Markdown title, which websites render as the title attribute.
class ImageEditorView {
  constructor(view, config = {}) {
    this.view = view;
    this.config = config;
    this.dom = null;
    this.pos = null;
    this.suppressedPos = null;
    // Hover overlay: one persistent button per editor, shown while the
    // mouse is over an image (see handleMouseMove); clicking it opens
    // the picker for that image directly, without selecting it first.
    this.hoverPos = null;
    this.overlay = document.createElement('button');
    this.overlay.type = 'button';
    this.overlay.className = 'milkdown-image-overlay';
    this.overlay.textContent = '↻';
    this.overlay.title = 'Replace';
    this.overlay.setAttribute('aria-label', 'Replace');
    this.overlay.style.display = 'none';
    this.overlay.addEventListener('click', () => {
      if (this.hoverPos === null) return;
      const node = this.view.state.doc.nodeAt(this.hoverPos);
      if (!node || (node.type.name !== 'image' && node.type.name !== 'image-block')) return;
      const pos = this.hoverPos;
      const kind = node.type.name === 'image-block' ? 'block' : 'inline';
      this.hideOverlay();
      this.requestReplace(pos, node.attrs, kind);
    });
    this.overlay.addEventListener('mouseleave', (event) => {
      const to = event.relatedTarget;
      if (to instanceof Element && to.closest('.milkdown-image-inline, .milkdown-image-block')) return;
      this.hideOverlay();
    });
    this.repositionOverlay = () => this.positionOverlay();
    // Any scroll, window blur or leaving the document ends the hover —
    // the overlay must never linger over unrelated page content.
    this.hideOverlayOnLeave = () => this.hideOverlay();
    window.addEventListener('scroll', this.hideOverlayOnLeave, true);
    window.addEventListener('resize', this.repositionOverlay);
    window.addEventListener('blur', this.hideOverlayOnLeave);
    document.addEventListener('mouseleave', this.hideOverlayOnLeave);
    document.body.append(this.overlay);
    this.openOnNextUpdate = false;
    // Arm the popover for the selection transaction a real click on
    // an image produces, even if our handleMouseDown prop is shadowed
    // by an earlier plugin and never runs.
    this.armOpenOnImageClick = (event) => {
      const target = event.target;
      if (
        target instanceof Element &&
        this.view.dom.contains(target) &&
        target.closest('.milkdown-image-inline, .milkdown-image-block')
      ) {
        this.suppressedPos = null;
        this.openOnNextUpdate = true;
      }
    };
    document.addEventListener('mousedown', this.armOpenOnImageClick, true);
  }

  open(pos, attrs, kind) {
    this.openOnNextUpdate = false;
    if (this.dom) this.close();
    const dom = document.createElement('div');
    dom.className = 'milkdown-image-editor';
    this.reposition = () => {
      if (!this.dom || this.pos === null) return;
      try {
        // Measure the rendered <img> box rather than coordsAtPos: for
        // block images the latter returns the start position's line
        // box, not the image box (which matters when partially
        // scrolled out of the editor viewport).
        const domNode = this.view.nodeDOM(this.pos);
        const imgEl =
          domNode instanceof Element
            ? domNode.tagName === 'IMG'
              ? domNode
              : domNode.querySelector('img')
            : null;
        const rect = (imgEl || domNode)?.getBoundingClientRect();
        const coords = rect
          ? { top: rect.top, bottom: rect.bottom, left: rect.left, right: rect.right }
          : this.view.coordsAtPos(this.pos);
        // The popover must stay inside the editor's visible area: hide
        // it only while the image is completely outside that area, and
        // clamp it into the editor otherwise (overlapping the image if
        // neither below nor above it has room inside the editor, e.g.
        // while the image is partially scrolled out of the viewport).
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
        this.dom.style.left = `${Math.max(
          editorRect.left + 8,
          Math.min(coords.left, editorRect.right - this.dom.offsetWidth - 8),
        )}px`;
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
        // Final guard against measurement timing (offsetHeight taken
        // before layout settles): re-measure the rendered popover and
        // shift it fully inside the visible editor area, or hide it
        // when the visible area is too short to contain it at all.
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
    };

    const altInput = document.createElement('input');
    altInput.type = 'text';
    altInput.value = attrs.alt ?? '';
    altInput.setAttribute('aria-label', 'Alt');
    altInput.placeholder = 'Alt';

    const captionInput = document.createElement('input');
    captionInput.type = 'text';
    captionInput.value =
      kind === 'block' ? (attrs.caption ?? '') : (attrs.title ?? '');
    captionInput.setAttribute('aria-label', 'Title');
    captionInput.placeholder = 'Title';

    const srcInput = document.createElement('input');
    srcInput.type = 'text';
    srcInput.value = attrs.src ?? '';
    srcInput.setAttribute('aria-label', 'URL');
    srcInput.placeholder = 'URL';

    // Focus handling per value type, on every focus entry (initial
    // focus and Tab navigation alike): prose fields (Alt/Title) get
    // the cursor at the end instead of a full selection, so typing
    // appends; the URL is atomic and gets selected for replacement.
    const focusToEnd = (input) => () =>
      input.setSelectionRange(input.value.length, input.value.length);
    altInput.addEventListener('focusin', focusToEnd(altInput));
    captionInput.addEventListener('focusin', focusToEnd(captionInput));
    srcInput.addEventListener('focusin', () => srcInput.select());

    const replace = document.createElement('button');
    replace.type = 'button';
    replace.textContent = '↻';
    replace.title = 'Replace';
    replace.setAttribute('aria-label', 'Replace');

    const deleteButton = document.createElement('button');
    deleteButton.type = 'button';
    deleteButton.innerHTML =
      '<svg style="display:block" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>';
    deleteButton.title = 'Delete';
    deleteButton.setAttribute('aria-label', 'Delete');

    const confirm = document.createElement('button');
    confirm.type = 'button';
    confirm.textContent = '✓';
    confirm.setAttribute('aria-label', 'OK');

    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.textContent = '✗';
    cancel.setAttribute('aria-label', 'Cancel');

    const apply = () => {
      const node = this.view.state.doc.nodeAt(pos);
      const src = srcInput.value.trim();
      this.suppressedPos = pos;
      this.close();
      if (!node) return;
      const tr = src
        ? this.view.state.tr.setNodeMarkup(
            pos,
            undefined,
            node.type.name === 'image-block'
              ? { alt: altInput.value, caption: captionInput.value, src }
              : { alt: altInput.value, title: captionInput.value, src },
          )
        : this.view.state.tr.delete(pos, pos + node.nodeSize);
      this.view.dispatch(tr);
      this.view.focus();
    };
    const dismiss = () => {
      this.suppressedPos = pos;
      this.close();
      this.view.focus();
    };

    confirm.addEventListener('click', apply);
    cancel.addEventListener('click', dismiss);
    deleteButton.addEventListener('click', () => {
      srcInput.value = '';
      apply();
    });
    // Replace goes through the admin image picker (media library or
    // upload there), not a file dialog here: the admin listens for this
    // event, opens its picker modal for this editor's container, and
    // applies the chosen image to this position via replaceImage().
    replace.addEventListener('click', () => {
      this.requestReplace(pos, attrs, kind);
    });
    for (const input of [altInput, captionInput, srcInput]) {
      input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
          event.preventDefault();
          apply();
        } else if (event.key === 'Escape') {
          event.preventDefault();
          dismiss();
        }
      });
    }

    const row = document.createElement('div');
    row.className = 'milkdown-image-editor-row';
    row.append(replace, deleteButton, cancel, confirm);
    dom.append(altInput, srcInput, captionInput, row);
    // Custom Tab cycling within the popover so the per-field focus
    // selection rules (prose: cursor at end, URL: select all) hold for
    // keyboard navigation too, not just on open. At the ends, Tab
    // falls through to the default focus move out of the popover.
    dom.addEventListener('keydown', (event) => {
      if (event.key !== 'Tab') return;
      const focusables = [...dom.querySelectorAll('input, button')];
      const index = focusables.indexOf(document.activeElement);
      if (index === -1) return;
      const next = event.shiftKey ? focusables[index - 1] : focusables[index + 1];
      if (!next) return;
      event.preventDefault();
      next.focus();
      if (next instanceof HTMLInputElement) {
        if (next.getAttribute('aria-label') === 'URL') next.select();
        else next.setSelectionRange(next.value.length, next.value.length);
      }
    });
    document.body.append(dom);
    this.dom = dom;
    this.pos = pos;
    this.reposition();
    window.addEventListener('scroll', this.reposition, true);
    window.addEventListener('resize', this.reposition);
    // The popover belongs to the editor: a mousedown anywhere else, a
    // window blur or a hidden tab closes it instead of letting it
    // linger over unrelated page content.
    this.closeOnOutside = (event) => {
      const target = event.target;
      if (
        target instanceof Node &&
        (this.dom?.contains(target) ||
          this.overlay?.contains(target) ||
          this.view.dom.contains(target))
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
    // Autofocus is fine again now that the popover has an explicit
    // Delete button: simple deletion no longer depends on the editor
    // keeping keyboard focus. Defer past the mousedown default action;
    // the focusin handlers position the cursor/select the value.
    window.setTimeout(() => {
      this.dom?.querySelector('input[aria-label="Alt"]')?.focus();
    }, 0);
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
    if (this.reposition) {
      window.removeEventListener('scroll', this.reposition, true);
      window.removeEventListener('resize', this.reposition);
    }
    this.dom?.remove();
    this.dom = null;
    this.pos = null;
  }

  update(view) {
    const armOpen = this.openOnNextUpdate;
    this.openOnNextUpdate = false;
    // The editor container is hidden in source mode; never show (or keep)
    // the popover while it is hidden.
    if (view.dom.closest('[hidden]')) {
      this.close();
      this.hideOverlay();
      return;
    }
    const target = this.resolveTarget(view.state.selection);
    if (!target) {
      this.suppressedPos = null;
      this.close();
      return;
    }
    if (target.pos === this.pos || target.pos === this.suppressedPos) {
      return;
    }
    // Selection moved without an explicit click (e.g. arrow-key
    // navigation): close, but do not pop open. Only an armed click
    // (armOpenOnImageClick) or Enter on the selected image opens it.
    this.close();
    if (armOpen) {
      this.open(target.pos, target.node.attrs, target.kind);
    }
  }

  resolveTarget(selection) {
    if (selection instanceof NodeSelection) {
      if (selection.node.type.name === 'image') {
        return { pos: selection.from, node: selection.node, kind: 'inline' };
      }
      if (selection.node.type.name === 'image-block') {
        return { pos: selection.from, node: selection.node, kind: 'block' };
      }
      return null;
    }
    // A real mouse click on an inline image often lands the cursor right
    // before/after it instead of selecting the atom (notably when the
    // image is broken or tiny), so treat the neighboring cursor as a
    // selection of that image, too. Freshly inserted images are exempt
    // via suppressAt() in insertImage.
    if (!selection.empty) return null;
    const after = selection.$from.nodeAfter;
    if (after?.type.name === 'image') {
      return { pos: selection.$from.pos, node: after, kind: 'inline' };
    }
    const before = selection.$from.nodeBefore;
    if (before?.type.name === 'image') {
      return {
        pos: selection.$from.pos - before.nodeSize,
        node: before,
        kind: 'inline',
      };
    }
    return null;
  }

  suppressAt(pos) {
    this.suppressedPos = pos;
    this.close();
  }

  closePopovers() {
    const target = this.resolveTarget(this.view.state.selection);
    if (target) {
      this.suppressedPos = target.pos;
    }
    this.close();
    this.hideOverlay();
  }

  // Open the admin picker in replace mode for this image, starting
  // from its current values. Shared by the popover's Replace button
  // and the overlay button on the image.
  requestReplace(pos, attrs, kind) {
    const source =
      this.config.root || this.view.dom.closest('[data-milkdown-editor]');
    this.suppressedPos = pos;
    this.close();
    this.hideOverlay();
    window.dispatchEvent(
      new CustomEvent('herbie:editor-image-replace-request', {
        detail: {
          source,
          pos,
          src: attrs.src ?? '',
          alt: attrs.alt ?? '',
          title: kind === 'block' ? (attrs.caption ?? '') : (attrs.title ?? ''),
        },
      }),
    );
  }

  handleClick(view, pos) {
    const node = view.state.doc.nodeAt(pos);
    if (node?.type.name === 'image' || node?.type.name === 'image-block') {
      this.suppressedPos = null;
      this.pos = null;
    }
    return false;
  }

  // Real mouse clicks on images do not reliably produce a NodeSelection
  // (the click often just places the cursor next to the atom, and the
  // draggable image span can turn it into a drag). Select the clicked
  // image explicitly so the editor popover always opens.
  handleMouseDown(view, event) {
    const target = event.target;
    if (!(target instanceof Element)) return false;
    const imageEl = target.closest('.milkdown-image-inline, .milkdown-image-block');
    if (!imageEl) return false;
    let pos;
    try {
      pos = view.posAtDOM(imageEl);
    } catch {
      return false;
    }
    const node = view.state.doc.nodeAt(pos);
    if (node?.type.name !== 'image' && node?.type.name !== 'image-block') {
      return false;
    }
    this.suppressedPos = null;
    this.pos = null;
    view.dispatch(
      view.state.tr.setSelection(NodeSelection.create(view.state.doc, pos)),
    );
    this.close();
    this.open(pos, node.attrs, node.type.name === 'image-block' ? 'block' : 'inline');
    return true;
  }

  // The editor's visible area: its own box intersected with the
  // window, minus the sticky form action bar (.admin-actions-sticky),
  // which overlays the bottom of the viewport while scrolling — the
  // editor continues behind it, but that part is not visible.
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

  // Hover overlay: shown while the mouse is over an image at least
  // 64px wide; clicking it opens the picker for that image directly
  // (no prior selection/popover needed). Small images/icons stay
  // uncovered and use the popover path instead.
  handleMouseMove(view, event) {
    const target = event.target;
    const imageEl =
      target instanceof Element
        ? target.closest('.milkdown-image-inline, .milkdown-image-block')
        : null;
    if (!imageEl) {
      this.hideOverlay();
      return false;
    }
    let pos;
    try {
      pos = view.posAtDOM(imageEl);
    } catch {
      this.hideOverlay();
      return false;
    }
    const node = view.state.doc.nodeAt(pos);
    if (!node || (node.type.name !== 'image' && node.type.name !== 'image-block')) {
      this.hideOverlay();
      return false;
    }
    this.hoverPos = pos;
    this.positionOverlay();
    return false;
  }

  handleMouseOut(view, event) {
    // Moving from the image onto the overlay button (outside the
    // editor DOM) keeps it shown so it stays clickable.
    if (event.relatedTarget === this.overlay) return false;
    const from =
      event.target instanceof Element
        ? event.target.closest('.milkdown-image-inline, .milkdown-image-block')
        : null;
    const to =
      event.relatedTarget instanceof Element
        ? event.relatedTarget.closest('.milkdown-image-inline, .milkdown-image-block')
        : null;
    if (from && from !== to) this.hideOverlay();
    return false;
  }

  hideOverlay() {
    this.hoverPos = null;
    if (this.overlay) this.overlay.style.display = 'none';
  }

  positionOverlay() {
    if (!this.overlay || this.hoverPos === null) return;
    try {
      const domNode = this.view.nodeDOM(this.hoverPos);
      const img =
        domNode instanceof Element
          ? domNode.tagName === 'IMG'
            ? domNode
            : domNode.querySelector('img')
          : null;
      const rect = (img || domNode)?.getBoundingClientRect();
      const editorRect = this.visibleEditorRect();
      // The overlay sits on the image's corner clamped into the
      // editor's visible area: hide it only while the image is
      // completely outside that area (partially scrolled-out images
      // keep a reachable button at the editor's edge).
      if (
        !rect ||
        rect.width < 64 ||
        rect.bottom <= editorRect.top ||
        rect.top >= editorRect.bottom ||
        rect.right <= editorRect.left ||
        rect.left >= editorRect.right
      ) {
        this.overlay.style.display = 'none';
        return;
      }
      this.overlay.style.display = '';
      // Fully inside the image corner (32px button, 8px inset): a
      // button centered on the corner would hang half outside the
      // image and be hard to hit with the mouse.
      this.overlay.style.left = `${Math.max(editorRect.left, Math.min(rect.right - 40, editorRect.right - 40))}px`;
      this.overlay.style.top = `${Math.max(editorRect.top, Math.min(rect.top + 8, editorRect.bottom - 40))}px`;
    } catch {
      this.overlay.style.display = 'none';
    }
  }

  handleMouseLeave(view, event) {
    if (event.relatedTarget === this.overlay) return false;
    this.hideOverlay();
    return false;
  }

  destroy() {
    document.removeEventListener('mousedown', this.armOpenOnImageClick, true);
    this.close();
    window.removeEventListener('scroll', this.hideOverlayOnLeave, true);
    window.removeEventListener('resize', this.repositionOverlay);
    window.removeEventListener('blur', this.hideOverlayOnLeave);
    document.removeEventListener('mouseleave', this.hideOverlayOnLeave);
    this.overlay?.remove();
    this.overlay = null;
  }
}

const imageEditorViews = new WeakMap();

const imageEditorPlugin = $prose((ctx) => {
  let editorView = null;
  let config = { root: null };
  try {
    config = { root: ctx.get(rootCtx) || null };
  } catch {
    // The popover falls back to locating the editor container in the DOM.
  }
  return new Plugin({
    key: new PluginKey('milkdown-image-editor'),
    view: (view) => {
      editorView = new ImageEditorView(view, config);
      try {
        imageEditorViews.set(ctx.get(editorCtx), editorView);
      } catch {
        // Suppression via insertImage is best-effort only.
      }
      return editorView;
    },
    props: {
      handleClick: (view, pos) => {
        editorView?.handleClick(view, pos);
        return false;
      },
      handleDOMEvents: {
        mousedown: (view, event) => editorView?.handleMouseDown(view, event) ?? false,
        mousemove: (view, event) => editorView?.handleMouseMove(view, event) ?? false,
        mouseout: (view, event) => editorView?.handleMouseOut(view, event) ?? false,
        mouseleave: (view, event) => editorView?.handleMouseLeave(view, event) ?? false,
      },
    },
  });
});

// Link editor popover, mirroring the image popover: shown while the
// cursor is inside a link or the link is clicked. Link text, URL and
// title are editable inline, the choose button opens the admin link
// picker in edit mode, and confirming an empty URL removes the link
// (the text stays). Crepe's built-in link tooltip is disabled in favor
// of this unified handling.
class LinkEditorView {
  constructor(view, config = {}) {
    this.view = view;
    this.config = config;
    this.dom = null;
    this.range = null; // {from, to}
    this.suppressedFrom = null;
    this.openOnNextUpdate = false;
    // An explicit click on a link re-arms the popover: PM's own
    // mousedown handling (which sets the selection that update()
    // reacts to) runs before our handleMouseDown prop ever sees the
    // event, so clear the post-confirm suppression here, in capture
    // phase, before that selection transaction.
    this.clearSuppressionOnLinkClick = (event) => {
      const target = event.target;
      if (
        target instanceof Element &&
        this.view.dom.contains(target) &&
        target.closest('a')
      ) {
        this.suppressedFrom = null;
        this.openOnNextUpdate = true;
      }
    };
    document.addEventListener('mousedown', this.clearSuppressionOnLinkClick, true);
  }

  rangeAt(pos) {
    const doc = this.view.state.doc;
    // At a link boundary $pos.marks() yields only marks common to both
    // sides (i.e. none), so also probe the neighboring positions.
    for (const candidate of [pos, pos + 1, pos - 1]) {
      if (candidate < 0 || candidate > doc.content.size) continue;
      const $pos = doc.resolve(candidate);
      const mark = $pos.marks().find((m) => m.type.name === 'link');
      if (!mark) continue;
      let from = candidate;
      let to = candidate;
      doc.descendants((node, nodePos) => {
        if (!node.isText || !node.marks.some((m) => m.eq(mark))) return;
        const start = nodePos;
        const end = nodePos + node.text.length;
        if (end >= from && start <= to) {
          from = Math.min(from, start);
          to = Math.max(to, end);
        }
      });
      return {
        from,
        to,
        mark,
        text: doc.textBetween(from, to),
      };
    }
    return null;
  }

  open(range) {
    this.openOnNextUpdate = false;
    if (this.dom) this.close();
    const dom = document.createElement('div');
    dom.className = 'milkdown-link-editor';
    this.range = range;

    const textInput = document.createElement('input');
    textInput.type = 'text';
    textInput.value = range.text;
    textInput.setAttribute('aria-label', 'Link text');
    textInput.placeholder = 'Link text';

    const urlInput = document.createElement('input');
    urlInput.type = 'text';
    urlInput.value = range.mark.attrs.href ?? '';
    urlInput.setAttribute('aria-label', 'URL');
    urlInput.placeholder = 'URL';

    const titleInput = document.createElement('input');
    titleInput.type = 'text';
    titleInput.value = range.mark.attrs.title ?? '';
    titleInput.setAttribute('aria-label', 'Title');
    titleInput.placeholder = 'Title';

    // Focus handling per value type on every focus entry (initial
    // focus and Tab navigation alike): prose fields (link text/title)
    // get the cursor at the end, the atomic URL gets selected.
    const focusLinkToEnd = (input) => () =>
      input.setSelectionRange(input.value.length, input.value.length);
    textInput.addEventListener('focusin', focusLinkToEnd(textInput));
    titleInput.addEventListener('focusin', focusLinkToEnd(titleInput));
    urlInput.addEventListener('focusin', () => urlInput.select());

    const choose = document.createElement('button');
    choose.type = 'button';
    choose.textContent = '↻';
    choose.title = 'Choose target';
    choose.setAttribute('aria-label', 'Choose target');

    const deleteButton = document.createElement('button');
    deleteButton.type = 'button';
    deleteButton.innerHTML =
      '<svg style="display:block" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>';
    deleteButton.title = 'Delete';
    deleteButton.setAttribute('aria-label', 'Delete');

    const confirm = document.createElement('button');
    confirm.type = 'button';
    confirm.textContent = '✓';
    confirm.setAttribute('aria-label', 'OK');

    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.textContent = '✗';
    cancel.setAttribute('aria-label', 'Cancel');

    const apply = () => {
      const href = urlInput.value.trim();
      const text = textInput.value.trim();
      const title = titleInput.value.trim();
      const { from, to } = this.range;
      this.suppressedFrom = from;
      this.close();
      const { state } = this.view;
      const linkType = state.schema.marks.link;
      let tr;
      if (!href) {
        tr = state.tr.removeMark(from, to, linkType);
      } else if (text) {
        const mark = linkType.create({ href, title: title || null });
        tr = state.tr.replaceWith(from, to, state.schema.text(text, [mark]));
      } else {
        const mark = range.mark;
        tr = state.tr.addMark(
          from,
          to,
          linkType.create({ href, title: title || mark.attrs.title || null }),
        );
      }
      this.view.dispatch(tr);
      this.view.focus();
    };
    const dismiss = () => {
      this.suppressedFrom = this.range.from;
      this.close();
      this.view.focus();
    };

    confirm.addEventListener('click', apply);
    cancel.addEventListener('click', dismiss);
    deleteButton.addEventListener('click', () => {
      urlInput.value = '';
      apply();
    });
    choose.addEventListener('click', () => {
      this.requestEdit(
        urlInput.value.trim(),
        titleInput.value.trim(),
        textInput.value.trim() || range.text,
      );
    });
    for (const input of [textInput, urlInput, titleInput]) {
      input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
          event.preventDefault();
          apply();
        } else if (event.key === 'Escape') {
          event.preventDefault();
          dismiss();
        }
      });
    }

    const row = document.createElement('div');
    row.className = 'milkdown-link-editor-row';
    row.append(choose, deleteButton, cancel, confirm);
    dom.append(textInput, urlInput, titleInput, row);
    // Custom Tab cycling within the popover so the per-field focus
    // selection rules (prose: cursor at end, URL: select all) hold for
    // keyboard navigation too, not just on open. At the ends, Tab
    // falls through to the default focus move out of the popover.
    dom.addEventListener('keydown', (event) => {
      if (event.key !== 'Tab') return;
      const focusables = [...dom.querySelectorAll('input, button')];
      const index = focusables.indexOf(document.activeElement);
      if (index === -1) return;
      const next = event.shiftKey ? focusables[index - 1] : focusables[index + 1];
      if (!next) return;
      event.preventDefault();
      next.focus();
      if (next instanceof HTMLInputElement) {
        if (next.getAttribute('aria-label') === 'URL') next.select();
        else next.setSelectionRange(next.value.length, next.value.length);
      }
    });
    document.body.append(dom);
    this.dom = dom;
    this.reposition();
    this.repositionOnScroll = () => this.reposition();
    window.addEventListener('scroll', this.repositionOnScroll, true);
    window.addEventListener('resize', this.repositionOnScroll);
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
    // Autofocus like the image popover (deletion via the Delete button
    // does not depend on editor focus); focusin handlers position the
    // cursor/select the value.
    window.setTimeout(() => {
      this.dom?.querySelector('input[aria-label="Link text"]')?.focus();
    }, 0);
  }

  requestEdit(href, title, text) {
    const range = this.range;
    if (!range) return;
    const source =
      this.config.root || this.view.dom.closest('[data-milkdown-editor]');
    this.suppressedFrom = range.from;
    this.close();
    window.dispatchEvent(
      new CustomEvent('herbie:editor-link-edit-request', {
        detail: {
          source,
          from: range.from,
          to: range.to,
          href,
          title,
          text,
        },
      }),
    );
  }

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

  reposition() {
    if (!this.dom || !this.range) return;
    try {
      const start = this.view.coordsAtPos(this.range.from);
      const end = this.view.coordsAtPos(this.range.to);
      const coords = {
        top: start.top,
        bottom: end.bottom,
        left: start.left,
        right: end.right,
      };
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
      this.dom.style.maxWidth = `${Math.max(200, editorRect.right - editorRect.left - 16)}px`;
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
    this.range = null;
  }

  closePopovers() {
    const range = this.range || this.rangeAt(this.view.state.selection.$from.pos);
    if (range) {
      this.suppressedFrom = range.from;
    }
    this.close();
  }

  update(view) {
    const armOpen = this.openOnNextUpdate;
    this.openOnNextUpdate = false;
    if (view.dom.closest('[hidden]')) {
      this.close();
      return;
    }
    if (view.state.selection instanceof NodeSelection) {
      this.suppressedFrom = null;
      this.close();
      return;
    }
    const range = this.rangeAt(view.state.selection.$from.pos);
    if (!range) {
      this.suppressedFrom = null;
      this.close();
      return;
    }
    if (
      (this.range && range.from === this.range.from && range.to === this.range.to) ||
      range.from === this.suppressedFrom
    ) {
      return;
    }
    // Selection moved without an explicit click (e.g. arrow-key
    // navigation): close, but do not pop open — the popover opens on
    // click (armed in the constructor) or Enter inside the link.
    this.close();
    if (armOpen) {
      this.open(range);
    }
  }

  handleMouseDown(view, event) {
    const target = event.target;
    if (!(target instanceof Element)) return false;
    const linkEl = target.closest('a');
    if (!linkEl || !view.dom.contains(linkEl)) return false;
    let pos;
    try {
      pos = view.posAtDOM(linkEl);
    } catch {
      return false;
    }
    const range = this.rangeAt(pos);
    if (!range) return false;
    this.suppressedFrom = null;
    this.open(range);
    return true;
  }

  destroy() {
    document.removeEventListener('mousedown', this.clearSuppressionOnLinkClick, true);
    this.close();
  }
}

const linkEditorViews = new WeakMap();

function closeLinkPopovers(editor) {
  try {
    linkEditorViews.get(editor)?.closePopovers();
  } catch {
    // Best-effort only.
  }
}

const linkEditorPlugin = $prose((ctx) => {
  let editorView = null;
  let config = { root: null };
  try {
    config = { root: ctx.get(rootCtx) || null };
  } catch {
    // The popover falls back to locating the editor container in the DOM.
  }
  return new Plugin({
    key: new PluginKey('milkdown-link-editor'),
    view: (view) => {
      editorView = new LinkEditorView(view, config);
      try {
        linkEditorViews.set(ctx.get(editorCtx), editorView);
      } catch {
        // Closing via the editor API is best-effort only.
      }
      return editorView;
    },
    props: {
      handleMouseDown: (view, event) => editorView?.handleMouseDown(view, event) ?? false,
    },
  });
});

// <br> tags are raw HTML to the Markdown parser, and Milkdown's html
// node shows the tag source as literal text in the editor. Render
// <br...> as a real line break instead, while the serializer still
// emits the stored tag source verbatim. Authored breaks therefore
// round-trip unchanged in every position (mid-line, before a soft
// line ending as in "line<br>\nnext", doubled, or at the end of a
// paragraph), unlike a Markdown hard break which cannot represent
// the latter two. Code spans/fences and Twig expressions never
// produce html nodes, so a literal <br> there stays untouched.
const BR_TAG_PATTERN = /^<br(?:\s[^>]*)?\/?>$/i;
const htmlSchema = $nodeSchema('html', () => ({
  atom: true,
  group: 'inline',
  inline: true,
  attrs: { value: { default: '', validate: 'string' } },
  toDOM: (node) => {
    const attr = {
      'data-value': node.attrs.value,
      'data-type': 'html',
    };
    if (BR_TAG_PATTERN.test(node.attrs.value.trim())) {
      return ['br', attr];
    }
    return ['span', attr, node.attrs.value];
  },
  parseDOM: [
    // The priority beats the hardbreak node's plain `br` rule so a
    // copied <br> atom pastes back as the authored tag.
    {
      tag: 'br[data-type="html"]',
      priority: 60,
      getAttrs: (dom) => ({ value: dom.dataset.value ?? '<br>' }),
    },
    {
      tag: 'span[data-type="html"]',
      getAttrs: (dom) => ({ value: dom.dataset.value ?? '' }),
    },
  ],
  parseMarkdown: {
    match: ({ type }) => Boolean(type === 'html'),
    runner: (state, node, type) => {
      state.addNode(type, { value: node.value });
    },
  },
  toMarkdown: {
    match: (node) => node.type.name === 'html',
    runner: (state, node) => {
      state.addNode('html', undefined, node.attrs.value);
    },
  },
}));

export async function createEditor(root, initial, flavor, onChange) {
  const preset = flavor === 'gfm' ? 'gfm' : 'commonmark';

  const editor = Editor.make()
    .config((ctx) => {
      ctx.inject(CrepeCtx, {});
      ctx.inject(FeaturesCtx, []);
    })
    .config((ctx) => {
      ctx.set(rootCtx, root);
      ctx.set(defaultValueCtx, initial);
      ctx.set(preserveSourceCtx, false);
      ctx.set(editorViewOptionsCtx, {
        editable: () => true,
      });
      ctx.update(indentConfig.key, (value) => ({
        ...value,
        size: 4,
      }));
      ctx.update(uploadConfig.key, (prev) => ({
        ...prev,
        // Paste/drop file upload is intentionally disabled: uploads
        // only happen through the pickers, where selection preview,
        // validation feedback and confirmation live. Returning no
        // nodes also prevents Crepe's default blob: URLs.
        uploader: async () => [],
        // No visible placeholder either: the default widget would flash
        // "Upload in progress..." although nothing is uploaded.
        uploadWidgetFactory: (pos, spec) => {
          const widgetDOM = document.createElement('span');
          widgetDOM.style.display = 'none';
          return Decoration.widget(pos, widgetDOM, spec);
        },
      }));
    })
    .use(commonmark)
    .use(remarkTwigPlugin)
    .use(listener)
    .use(history)
    .use(indent)
    .use(trailing)
    .use(clipboard)
    .use(upload);

  if (preset === 'gfm') {
    editor.use(gfm);
  } else {
    // The TopBar's format probe (getGfmFormat) looks up the
    // strike_through mark on every render after the first transaction;
    // without it in the schema the TopBar throws and renders empty.
    // Register just that mark (parser/serializer included, no command):
    // ~~text~~ then round-trips as source, but no toolbar button offers it.
    editor.use(strikethroughSchema);
  }

  editor.use(htmlSchema);
  editor.use(twigExpressionSchema);
  editor.use(twigExpressionEditorPlugin);

  editor.use(imageEditorPlugin);
  editor.use(linkEditorPlugin);

  // Feature set mirroring Crepe's defaults with our entry toggles applied
  // (TopBar on; Toolbar, BlockEdit, Latex and AI off). The CodeMirror
  // theme/languages mirror Crepe's applyConfig defaults.
  codeMirror(editor, { theme: oneDark, languages: [...languages] });
  listItem(editor);
  imageBlock(editor);
  cursor(editor);
  placeholder(editor);
  if (preset === 'gfm') {
    table(editor);
  }
  // The editor's own image/link buttons open the admin pickers (media
  // library, page list) instead of Crepe's upload/link placeholders, so
  // inserted references always use Herbie media/page paths. The admin
  // listens for these events and checks `detail.source` against its
  // editor container, so multiple editors on one page stay separate.
  topBar(editor, {
    buildTopBar: (builder) => {
      if (preset !== 'gfm') {
        withoutGfmItems(builder);
      }
      for (const item of builder.getGroup('insert').group.items) {
        if (item.key === 'image') {
          item.onRun = () => {
            window.dispatchEvent(
              new CustomEvent('herbie:editor-image-request', {
                detail: { source: root },
              }),
            );
          };
        }
        if (item.key === 'link') {
          item.onRun = () => {
            window.dispatchEvent(
              new CustomEvent('herbie:editor-insert-link', {
                detail: { source: root },
              }),
            );
          };
        }
      }
    },
  });

  await editor.create();

  editor.action((ctx) => {
    ctx.get(listenerCtx).markdownUpdated((_ctx, markdown) => {
      onChange(markdown);
    });
  });

  return {
    getMarkdown: () => editor.action(getMarkdown()),
    setMarkdown: (markdown) => editor.action(replaceAll(markdown)),
    insertImage: (src, alt, caption) =>
      editor.action((ctx) => {
        const view = ctx.get(editorViewCtx);
        const { state } = view;
        const parent = state.selection.$from.parent;
        const blockNode = state.schema.nodes['image-block'];
        const createInline = () =>
          state.schema.nodes.image.create({
            src,
            alt: alt ?? '',
            title: caption ?? '',
          });
        const insertInline = () => {
          view.dispatch(view.state.tr.replaceSelectionWith(createInline()));
        };
        const createBlock = () =>
          blockNode.create({
            src,
            alt: alt ?? '',
            caption: caption ?? '',
          });
        const suppressInserted = () => {
          const ev = imageEditorViews.get(editor);
          if (!ev) return;
          const sel = view.state.selection;
          let pos = null;
          if (sel instanceof NodeSelection) {
            pos = sel.from;
          } else {
            const after = sel.$from.nodeAfter;
            const before = sel.$from.nodeBefore;
            if (after?.type.name.startsWith('image')) {
              pos = sel.$from.pos;
            } else if (before?.type.name.startsWith('image')) {
              pos = sel.$from.pos - before.nodeSize;
            }
          }
          if (pos !== null) ev.suppressAt(pos);
        };
        try {
          if (!blockNode) {
            insertInline();
          } else if (
            state.selection.empty &&
            parent.type.name === 'paragraph' &&
            parent.content.size === 0
          ) {
            // On an empty line, insert a block image on its own line.
            const tr = state.tr.replaceWith(
              state.selection.$from.before(),
              state.selection.$from.after(),
              createBlock(),
            );
            view.dispatch(tr);
          } else if (parent.inlineContent) {
            // Cursor in a text-bearing block (paragraph, heading, list
            // item, ...): insert inline so the image stays in the text
            // flow. Fall back to a block image if the inline insertion
            // does not fit (e.g. a selection spanning several blocks).
            try {
              insertInline();
            } catch {
              view.dispatch(view.state.tr.replaceSelectionWith(createBlock()));
            }
          } else {
            try {
              view.dispatch(view.state.tr.replaceSelectionWith(createBlock()));
            } catch {
              insertInline();
            }
          }
        } catch {
          // Cross-block selection (or any other range the primary
          // strategies cannot replace): collapse to the selection
          // start and insert the inline image there. Never throw into
          // the picker flow.
          try {
            const pos = state.selection.from;
            view.dispatch(
              state.tr
                .delete(state.selection.from, state.selection.to)
                .insert(pos, createInline()),
            );
          } catch {
            // Give up silently rather than break the picker.
          }
        }
        // The picker already confirmed the insertion; do not reopen the
        // freshly inserted image's editor popover right away.
        suppressInserted();
        view.focus();
      }),
    // Replace the whole image at pos (chosen in the admin picker via
    // the popover's Replace button): src, alt and title/caption all
    // come from the new image, like a fresh insertion at that position.
    replaceImage: (pos, src, alt, caption) =>
      editor.action((ctx) => {
        const view = ctx.get(editorViewCtx);
        const node = view.state.doc.nodeAt(pos);
        if (
          !node ||
          (node.type.name !== 'image' && node.type.name !== 'image-block')
        ) {
          return;
        }
        const attrs =
          node.type.name === 'image-block'
            ? { ...node.attrs, src, alt: alt ?? '', caption: caption ?? '' }
            : { ...node.attrs, src, alt: alt ?? '', title: caption ?? '' };
        view.dispatch(view.state.tr.setNodeMarkup(pos, undefined, attrs));
        imageEditorViews.get(editor)?.suppressAt(pos);
        view.focus();
      }),
    closePopovers: () => {
      imageEditorViews.get(editor)?.closePopovers();
      closeTwigExpressionPopovers(editor);
      closeLinkPopovers(editor);
    },
    replaceLink: (from, to, href, text, title) =>
      editor.action((ctx) => {
        const view = ctx.get(editorViewCtx);
        const { state } = view;
        const linkType = state.schema.marks.link;
        const mark = linkType.create({ href, title: title || null });
        let tr;
        if (!href) {
          tr = state.tr.removeMark(from, to, linkType);
        } else if (text) {
          tr = state.tr.replaceWith(from, to, state.schema.text(text, [mark]));
        } else {
          tr = state.tr.addMark(from, to, mark);
        }
        view.dispatch(tr);
        view.focus();
      }),
    insertLink: (href, text, title) =>
      editor.action((ctx) => {
        const view = ctx.get(editorViewCtx);
        const { state } = view;
        const linkMark = state.schema.marks.link.create({ href, title: title || null });
        let tr = null;
        if (!state.selection.empty) {
          tr = state.tr.addMark(state.selection.from, state.selection.to, linkMark);
        } else if (text) {
          // Insert first, then mark the inserted range in the same
          // transaction (replaceSelectionWith would drop the marks).
          tr = state.tr.insertText(text);
          tr = tr.addMark(
            state.selection.from,
            state.selection.from + text.length,
            linkMark,
          );
        }
        if (tr) {
          view.dispatch(tr);
          view.focus();
        }
      }),
    destroy: () => editor.destroy(),
  };
}

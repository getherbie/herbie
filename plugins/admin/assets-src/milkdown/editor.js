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
import { linkTooltip } from '@milkdown/crepe/feature/link-tooltip';
import { listItem } from '@milkdown/crepe/feature/list-item';
import { placeholder } from '@milkdown/crepe/feature/placeholder';
import { table } from '@milkdown/crepe/feature/table';
import { topBar } from '@milkdown/crepe/feature/top-bar';
import { imageBlockConfig } from '@milkdown/kit/component/image-block';
import { createSlice } from '@milkdown/kit/ctx';
import {
  Editor,
  defaultValueCtx,
  editorViewOptionsCtx,
  preserveSourceCtx,
  rootCtx,
} from '@milkdown/kit/core';
import { clipboard } from '@milkdown/kit/plugin/clipboard';
import { history } from '@milkdown/kit/plugin/history';
import { indent, indentConfig } from '@milkdown/kit/plugin/indent';
import { listener, listenerCtx } from '@milkdown/kit/plugin/listener';
import { trailing } from '@milkdown/kit/plugin/trailing';
import { upload, uploadConfig } from '@milkdown/kit/plugin/upload';
import { commonmark } from '@milkdown/kit/preset/commonmark';
import { gfm, strikethroughSchema } from '@milkdown/kit/preset/gfm';
import { getMarkdown, replaceAll } from '@milkdown/kit/utils';

const FeaturesCtx = createSlice([], 'FeaturesCtx');
const CrepeCtx = createSlice({}, 'CrepeCtx');

function useCrepeFeatures(ctx) {
  return ctx.use('FeaturesCtx');
}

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
        uploader: async (files, schema, ctx) => {
          const features = useCrepeFeatures(ctx).get();
          const hasImageBlock = features.includes('image-block');
          const nodeType = hasImageBlock
            ? schema.nodes['image-block']
            : schema.nodes['image'];
          if (!nodeType) return [];

          const onUpload = hasImageBlock
            ? ctx.get(imageBlockConfig.key).onUpload
            : undefined;

          const images = [];
          for (let i = 0; i < files.length; i++) {
            const file = files.item(i);
            if (file && file.type.includes('image')) images.push(file);
          }

          const nodes = await Promise.all(
            images.map(async (file) => {
              const src = onUpload
                ? await onUpload(file)
                : URL.createObjectURL(file);
              return nodeType.createAndFill({ src });
            }),
          );

          return nodes;
        },
      }));
    })
    .use(commonmark)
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

  // Feature set mirroring Crepe's defaults with our entry toggles applied
  // (TopBar on; Toolbar, BlockEdit, Latex and AI off). The CodeMirror
  // theme/languages mirror Crepe's applyConfig defaults.
  codeMirror(editor, { theme: oneDark, languages: [...languages] });
  listItem(editor);
  linkTooltip(editor);
  imageBlock(editor);
  cursor(editor);
  placeholder(editor);
  if (preset === 'gfm') {
    table(editor);
  }
  topBar(
    editor,
    preset === 'gfm' ? undefined : { buildTopBar: withoutGfmItems },
  );

  await editor.create();

  editor.action((ctx) => {
    ctx.get(listenerCtx).markdownUpdated((_ctx, markdown) => {
      onChange(markdown);
    });
  });

  return {
    getMarkdown: () => editor.action(getMarkdown()),
    setMarkdown: (markdown) => editor.action(replaceAll(markdown)),
    destroy: () => editor.destroy(),
  };
}

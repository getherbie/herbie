# Herbie Markdown Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md); exhaustive syntax/parser reference in the website
documentation (Markdown page). Code and tests are the source of truth.

## Architecture

- `MarkdownPlugin` extends `AbstractParserPlugin`
  (`plugins/AbstractParserPlugin.php`): formats `markdown`/`md`, Twig name
  `markdown`. The base class registers the `RenderSegmentEvent` listener
  (converts only segments whose page format matches) and the Twig
  filter/function `markdown` (each gated by `enableTwigFilter` /
  `enableTwigFunction`, both `is_safe html`).
- Registration: `#[Plugin('markdown', requires: [league/commonmark ^2.10])]`.
- Files: `MarkdownPlugin.php`, `RawHtmlProtector.php`, `config.php`.
- Failure contract (base class): `parseSafely()` catches any `Throwable`,
  logs an error and returns the original text unchanged — a broken segment
  renders as source text instead of failing the request.

## Converter construction

- Lazy singleton per plugin instance: `Environment` from
  `plugins.markdown.commonmark` options + `CommonMarkCoreExtension` + flavor
  extensions + configured `extensions`, deduplicated. The
  `MarkdownConverter` is cached in a property after first use.
- Environment options are passed through as-is, except a boolean
  `html_input` (possible from YAML configs) is coerced to `allow`/`strip`.
  Unknown option names are ignored by CommonMark; invalid values throw when
  the converter is first built (caught by `parseSafely()` on render).
- Flavors (`FLAVORS` map): `commonmark` (core only), `gfm`
  (`GithubFlavoredMarkdownExtension`), `markdown-extra` (Attributes,
  DescriptionList, Footnote, Strikethrough, Table, TaskList). Unknown flavor
  falls back to `commonmark`. `markdown-extra` is deprecated: it logs a
  warning per `getExtensionClasses()` call and is kept for 3.0-era configs.
- `extensions` are validated eagerly in the constructor
  (`assertValidExtensions()`): each entry must be a string naming an existing,
  instantiable class implementing `ExtensionInterface` with no required
  constructor arguments, otherwise `InvalidArgumentException` at plugin
  construction (startup), not at render time. Extensions needing programmatic
  setup are therefore not supported.

## Raw HTML protection

CommonMark ends an HTML block at the first empty line, which corrupts
multi-paragraph raw HTML in pages. `RawHtmlProtector` therefore runs before
conversion:

1. `protect()` replaces complete HTML blocks (tags from `HTML_BLOCK_TAGS`)
   and literal blocks (`pre`, `script`, `style`, `textarea`, tracked to their
   closing tag) with private-use-area placeholders
   (`\uE000<index>\uE001`). Indented code blocks are not protected.
2. The protected text goes through CommonMark unchanged by the HTML inside.
3. `restore()` substitutes the original HTML back into the output;
   `parse()` trims the result.

## Scope and tests

- Scope: Markdown → HTML for page segments and the Twig filter/function.
  No output sanitizing beyond the configured `html_input` /
  `allow_unsafe_links` options — raw HTML stays raw by design.
- Tests: `tests/unit/MarkdownPluginTest.php`,
  `tests/integration/Plugins/MarkdownPluginTest.php` (fixtures in
  `tests/integration/Fixtures/markdown*`).

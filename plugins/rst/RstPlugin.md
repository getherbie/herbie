# Herbie Rst Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md). Code and tests are the source of truth.

## Architecture

- `RstPlugin` (final) extends `AbstractParserPlugin`
  (`plugins/AbstractParserPlugin.php`): formats `['rst']`, Twig name `rst`.
- Registration: `#[Plugin('rst', requires: [doctrine/rst-parser ^0.5.2])]`.
- The base class registers the `RenderSegmentEvent` listener (converts only
  segments whose page format is `rst`) and the Twig filter/function `rst`
  (gated by `enableTwigFilter`/`enableTwigFunction`, both `is_safe html`).
- `parseSafely()` (base class): any `Throwable` from the parser is logged as
  an error and the original text is returned unchanged.

## Conversion

- `parse()` creates a new `Doctrine\RST\Parser` on every call and returns
  `->parse($text)->render()`. No parser instance, environment or directive
  configuration is retained between calls; defaults are the library's.
- No `RawHtmlProtector`-equivalent: raw HTML handling is whatever
  doctrine/rst-parser does by default.

## Configuration and scope

- `config.php` contains only the two enable flags
  (`enableTwigFilter`, `enableTwigFunction`, both default `true`, read by
  the base class). There are no parser options.
- Scope: format conversion only.
- Tests: no dedicated `RstPlugin` test file exists.

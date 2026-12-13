# Herbie Textile Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md). Code and tests are the source of truth.

## Architecture

- `TextilePlugin` (final) extends `AbstractParserPlugin`
  (`plugins/AbstractParserPlugin.php`): formats `['textile']`, Twig name
  `textile`.
- Registration: `#[Plugin('textile', requires: [netcarver/textile ^4.0])]`.
- The base class registers the `RenderSegmentEvent` listener (converts only
  segments whose page format is `textile`) and the Twig filter/function
  `textile` (gated by `enableTwigFilter`/`enableTwigFunction`, both
  `is_safe html`).
- `parseSafely()` (base class): any `Throwable` from the parser is logged as
  an error and the original text is returned unchanged.

## Conversion

- `parse()` creates a new `Netcarver\Textile\Parser` on every call and
  returns `->parse($text)` (HTML string). No parser state is retained
  between calls.

## Configuration and scope

- `config.php` contains only the two enable flags
  (`enableTwigFilter`, `enableTwigFunction`, both default `true`, read by
  the base class). There are no parser options.
- Scope: format conversion only.
- Tests: `tests/integration/Plugins/TextilePluginTest.php`.

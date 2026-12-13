# Herbie Dummy Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md). Code and tests are the source of truth.

## Purpose

Executable example for the plugin API and fixture for plugin-system tests.
Never enable on a production site: the middlewares modify response bodies.

## Architecture and registrations

`DummyPlugin` (final, constructor: `LoggerInterface`) demonstrates every
registration method of `AbstractPlugin`:

- Console: `DummyCommand` (`#[AsCommand(name: 'dummy')]`, static output).
- Events: listeners for `ContentRenderedEvent`, `LayoutRenderedEvent`,
  `PluginsInitializedEvent`, `RenderLayoutEvent`, `RenderSegmentEvent`,
  `ResponseEmittedEvent`, `ResponseGeneratedEvent`,
  `TranslatorInitializedEvent` and two `TwigInitializedEvent` handlers.
  Most handlers only write a debug log; `RenderLayout`/`RenderSegment` wrap
  their output via `wrapHtmlBlock()`; the second `TwigInitialized` handler
  adds a `dummy_dynamic` filter directly to the environment.
- Application middleware: calls `$next->handle()`, then (if the body is
  writable) inserts a marked block before `</body>` and rewrites the body.
- Route middlewares: registered for `download/dummy.pdf` and `plugins/dummy`;
  same body-marking behavior as the application middleware.
- Twig: filter `dummy` (appends "Dummy Filter"), function `dummy` (appends
  " Dummy Function"), test `dummy` (non-empty string), global `dummy`
  (the plugin instance itself).

## Files and tests

- Files: `DummyPlugin.php`, `DummyCommand.php`,
  `messages/{de,en}.php`. No `config.php`, no templates.
- Tests: `tests/integration/Plugins/DummyPluginTest.php`,
  `tests/acceptance/DummyPluginCest.php`.

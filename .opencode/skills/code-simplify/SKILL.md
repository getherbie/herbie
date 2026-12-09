---
name: Code Simplify
description: Behavior-preserving simplification of existing code. Use when asked to clean up, refactor, deduplicate, or reduce complexity without changing behavior, public APIs, or existing tests.
---

# Code Simplify

Goal: simpler code, identical behavior. Existing tests are the specification.

## Guardrails (non-negotiable)

- Never modify, delete, or weaken existing tests (assertions, fixtures, snapshots).
- Never change: public APIs/signatures, return values, error types/messages,
  persisted formats, URLs/routes, i18n keys, CSS classes/IDs that templates
  or tests address.
- No drive-by changes outside the agreed scope. One module/package per run.
- Commit or push only on the user's explicit instruction. Stage explicit
  paths, never `git add -A`; respect repo exclusion lists (untracked
  local/test files stay out).

## Workflow

0. **Agree completion criteria first.** With the user, fix before touching
   code: the method-length threshold (and what counts toward it — e.g.
   logic-bearing methods only, constructor wiring and pure data tables
   exempt), the duplication scope, and the required verification suites.
   The final verdict is measured against these criteria, never against
   a threshold invented afterwards.
1. **Baseline.** Record the tree state as-is (a clean tree is not required;
   distinguish pre-existing changes from yours). Run the targeted tests
   for the scope and record the exact counts (tests + assertions). If red
   before you touch anything: stop and report — do not "fix" tests to go
   green. (Repo-specific fixture cleanup: see Repo notes.)
2. **Inventory — measured, not eyeballed.** Count method lengths (e.g. a
   small script measuring lines from each `function` to the next) and
   repeated lines/blocks (counts per identical line) in scope. Keep an
   inventory ledger: every hotspot ends as either *simplified* or
   *deliberately skipped + reason*. Pick the smallest coherent slice.
   Re-measure at the end; "no hotspots remain" must be a measurement,
   not an assertion.
3. **Pin behavior first.** With existing coverage, the baseline counts
   from step 1 are the pin. Without coverage, either propose new
   characterization tests *before* refactoring (new tests only, never
   edits to existing ones; get approval if behavior is ambiguous), or —
   where tests are impractical (e.g. browser-only JS) — pin behavior
   with reproducible manual/browser characterization: drive the same
   steps before and after, record the observable results, and treat any
   mismatch like a failing test.
4. **Refactor in small steps**, each verifiable on its own:
   guard clauses over nesting, extract helpers, deduplicate, remove
   provably dead code (grep templates/JS/config for dynamic references
   before deleting), rename locals for clarity.
   - Large literal/data moves: extract mechanically (script), never
     retype long literals; verify byte-identical content afterwards
     (trimmed-sequence comparison and/or a runtime check).
   - Never insert a helper between a docblock and its function.
   - Match the codebase idiom for new declarations (e.g. typed class
     constants where the file already uses them).
   - Relocating a data table counts as simplification only when it also
     removes duplication or repeated work — not as threshold cosmetics.
5. **After each step:** rerun the targeted tests and compare counts to
   the baseline, not just green/red. On failure: revert that step (not
   the test) and try a smaller step or stop.
6. **Finish:** full relevant suite + static analysis (see Repo notes).
   Re-run the step-2 measurement and judge the end state against the
   criteria from step 0. Review the diff scope (`git status`,
   `git diff --name-only`): only intended files, no test diffs unless
   explicitly approved, exclusions untouched. Summarize: what was
   simplified, method-length/duplication before→after, test results,
   remaining ledger items, and whether committed.

## Stop conditions

- A test only passes after changing it → stop; report which assertion
  appears to encode implementation detail instead of behavior.
- Simplification needs an API/behavior change → stop; propose it as a
  separate, explicitly approved change.
- Dead-code removal where usage can't be proven → keep, and list it
  as a candidate instead of deleting.
- The agreed criteria cannot be met without a behavior/API change →
  stop and report against the criteria instead of redefining them.

## Repo notes (Herbie)

- Filtered acceptance runs leak fixture state: before judging results,
  reset with `git checkout -- tests/_data/site/config/main.php` and
  `rm -rf tests/_data/site/runtime/admin-login-throttle
  tests/_data/site/runtime/cache/twig/*`.
- Standard verification sets:
  `vendor/bin/codecept run unit`,
  `vendor/bin/codecept run acceptance AdminCest`,
  `vendor/bin/phpstan analyse --memory-limit=256M --error-format=raw`,
  `timeout 240 node plugins/admin/assets-src/milkdown/preset-test.mjs`
  (expect exit 0, 80 `ok` lines), `node --check plugins/admin/assets/admin.js`.
- Manual browser checks: built-in server in `tests/_data/web`
  (`php -d opcache.enable=0 -S 127.0.0.1:9383 index.php`); delete any
  temporary fixture pages/uploads under `tests/_data/site/` afterwards.
- The Milkdown editor bundle is gitignored and built on demand
  (`composer admin:build-editor`); preset tests run against the sources.

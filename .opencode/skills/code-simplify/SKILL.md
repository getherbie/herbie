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

## Workflow

1. **Baseline:** confirm a clean tree; run the relevant tests
   (targeted suite for the scope) and record them green. If red before
   you touch anything: stop and report — do not "fix" tests to go green.
2. **Inventory:** list complexity hotspots in scope (long methods, deep
   nesting, duplication, dead code). Pick the smallest coherent slice.
3. **Pin behavior first:** if a hotspot lacks coverage, propose adding
   characterization tests *before* refactoring — new tests only, never
   edits to existing ones. Get approval if behavior is ambiguous.
4. **Refactor in small steps**, each verifiable on its own:
   guard clauses over nesting, extract helpers, deduplicate, remove
   provably dead code (grep templates/JS/config for dynamic references
   before deleting), rename locals for clarity.
5. **After each step:** rerun the targeted tests. On failure: revert
   that step (not the test) and try a smaller step or stop.
6. **Finish:** full relevant suite + static analysis (phpstan/lint as
   configured in the repo). Summarize: what was simplified, lines/
   complexity before→after, test results, deliberately untouched areas.

## Stop conditions

- A test only passes after changing it → stop; report which assertion
  appears to encode implementation detail instead of behavior.
- Simplification needs an API/behavior change → stop; propose it as a
  separate, explicitly approved change.
- Dead-code removal where usage can't be proven → keep, and list it
  as a candidate instead of deleting.

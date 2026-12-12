# Admin-Plugin-Dokumentation

Interne Dokumentation des Herbie-Admin-Plugins. Diese Dateien ersetzen die
frühere konsolidierte `BACKLOG.md` im Repo-Root.

| Datei | Inhalt |
|---|---|
| [REQUIREMENTS.md](REQUIREMENTS.md) | Ziele, Zielgruppe, funktionale Anforderungen, Scope-Abgrenzung |
| [BACKLOG.md](BACKLOG.md) | Offene Punkte (P0/P1/P2), Audit-Befunde als Arbeitsliste |
| [DECISIONS.md](DECISIONS.md) | Getroffene Architektur-/Produktentscheidungen (ADR-Lite) |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Modulstruktur, Routing/Permissions, Kernmechanismen (Vorschau, Redirects, Sortierung, Clipboard) |

## Status

- Branch `3.x-adminpanel`, HEAD `b91e3b9c` (+ Merge von `3.x` mit Core-Redirects).
- MVP-Kern ist committed und getestet (Unit/Acceptance/Integration/Website,
  PHPStan, CS-Fixer, Deptrac zuletzt grün).
- Es gibt **keine unbedingten P0-Punkte** mehr. Der einzige verbliebene
  P0-Rest aus dem ursprünglichen Findings-Katalog (Auto-Redirects) ist
  umgesetzt. Details: siehe [BACKLOG.md](BACKLOG.md) und [DECISIONS.md](DECISIONS.md).
- Release-Ziel ist **4.x** zusammen mit der Sort/Hidden-Umstellung
  (Legacy-Fallbacks werden erst in 4.x gestrichen).

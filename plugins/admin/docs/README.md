# Admin-Plugin-Dokumentation

Interne Dokumentation des Herbie-Admin-Plugins. Jede Datei hat genau eine
Zuständigkeit — Inhalte werden nicht doppelt gepflegt:

| Datei | Inhalt |
|---|---|
| [REQUIREMENTS.md](REQUIREMENTS.md) | Ziele, Zielgruppe, Redaktionsaufgaben (Ist-Stand), Scope/Nicht-Ziele |
| [BACKLOG.md](BACKLOG.md) | Nur offene Punkte (P0/P1/P2) und offene Audit-Befunde |
| [DECISIONS.md](DECISIONS.md) | Getroffene Architektur-/Produktentscheidungen (ADR-Lite): das *Warum* |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Modulstruktur, Routing/Permissions, Kernmechanismen: das *Wie* |

Feature- und Config-Referenz ist die [plugin-eigene README.md](../README.md) —
diese Dateien enthalten nur, was dort nicht hingehört (Ziele, Offenes,
Entscheidungen, Mechanismen). Erledigtes steht in den Commits.

Release-Ziel des Plugins ist **4.x** zusammen mit der Sort/Hidden-Umstellung
(ADR-0001). P0: keine offenen Punkte (s. [BACKLOG.md](BACKLOG.md)).

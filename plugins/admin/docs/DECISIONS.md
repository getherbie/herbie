# Entscheidungen (ADR-Lite)

Kompakte Entscheidungsprotokolle: Kontext → Entscheidung → Konsequenzen.
Status ist jeweils `angenommen`, sofern nicht anders vermerkt.

---

## ADR-0001: Explizites `sort`/`hidden` mit Legacy-Fallback, Release in 4.x

**Kontext:** Zahlenpräfixe steuern in Herbie gleichzeitig Sortierposition,
Sichtbarkeit (Default) und Routenbildung. Beim automatisierten Umsortieren
kippte die Sichtbarkeit prfixloser Seiten, sobald sie eine Nummer bekamen.

**Entscheidung:** Explizite Frontmatter-Werte (`sort`, `hidden`) gewinnen
immer; ohne sie gilt der bisherige Präfix-Fallback (Bestand unverändert).
Der Admin schreibt `sort`/`hidden` beim Speichern, Kopieren und Reorder
explizit und sortiert nur noch über Frontmatter — keine Datei-Renames mehr.
`sort` wird dabei nie als sichtbares/editierbares Formularfeld angeboten
(nur Reorder-Aktionen + Materialisierung beim Speichern); ein vorhandener
Wert bleibt als versteckter unkonfigurierter Wert erhalten und eine
`sort`-Felddefinition wird aus den Seitenformularen ausgeschlossen.
Release zusammen mit dem Admin-Plugin in 4.x; Fallbacks werden erst dort
gestrichen, ohne Migrationskommando (kleiner Bestand).

**Konsequenzen:** Sortieren ist transaktional ungefährlich (keine
Temp-Renames mehr); Sichtbarkeit kann durch Umbenennen nicht kippen.
Bis 4.x bleibt die Präfix-Semantik als Fallback wirksam. Der Umbau ist ein
Breaking Change und an den 4.x-Schnitt gebunden.

## ADR-0002: Zentrale Redirect-Map statt Stub-Seiten

**Kontext:** Redirects existierten nur als Frontmatter pro Seite. Nach einem
Move liefen alte Routen ins 404; Stub-Seiten wären als normale Seiten in
Listen/Suche aufgetaucht und hätten Kettenpflege gebraucht.

**Entscheidung:** Zentrale `redirects`-Map in der Site-Config, ausgewertet
von einer Core-Middleware vor der Seitenauflösung (echte Seite gewinnt,
Preview ausgenommen, Ketten zur Laufzeit aufgelöst). Der Admin schreibt
Einträge opt-in beim Move/Paste (301), kollabiert Ketten beim Schreiben und
entfernt durch Wiederbelegung überholte Einträge.

**Konsequenzen:** Keine Stub-Dateien, keine Listen-Verschmutzung, eine
pflegbare Map. Preis: Core-Mechanismus + Config-Schreibpfad; eine
Verwaltungsoberfläche für die Map fehlt (P2).

## ADR-0003: Vorschau über Payload-Store statt gespeicherter Datei

**Kontext:** Die bestehende Vorschau (signierte Links aus #186, 2026-12-04)
zeigte nur den Speicherstand — „erst prüfen, dann speichern“ war unmöglich.

**Entscheidung:** Neu: Der aktuelle Formularstand wird wie beim Speichern
validiert und als Payload unter einem Preview-Token abgelegt; der Resolver
ersetzt die Seite bei gültigem Token. Neue Seiten (noch ohne Route)
previewen über die virtuelle Route `new-page`.

**Konsequenzen:** Vorschau ist immer aktuell, ohne Draft-Datei auf der
Platte. Token bleibt generisch (nicht inhaltsgebunden) — bekannte
Eigenschaft des Preview-Systems.

## ADR-0004: UX-Split Baum (Clipboard) vs. Liste (Formulare)

**Kontext:** Seiten hatten ein eigenes Move-Formular, Media ein
Session-Clipboard — zwei Konzepte für dieselbe Operation, und in der
Listenansicht kein definierbares Paste-Ziel.

**Entscheidung:** Baumansicht = media-artiges Cut/Copy/Paste in das
geöffnete Level; Listenansicht = explizite Duplizieren-/Move-Formulare;
Löschen ist in beiden Ansichten verfügbar (mit Nachkommen-Anzahl im
Bestätigungstext bei Zweigen).

**Konsequenzen:** Jede Ansicht nutzt ihr natürliches Zielmodell
(sichtbares Level vs. explizite Auswahl). Der Preis ist begriffliche
Vielfalt („Kopieren“ vs. „Seite duplizieren“).

## ADR-0005: Zweige als Ordner bewegen/löschen

**Kontext:** Die 409-Sperre für Seiten mit Nachkommen machte Umstrukturieren
ganzer Bereiche unmöglich (Einzeldatei-Ebene des Writers).

**Entscheidung:** Branch-Move = Ordner-Rename (relative Pfade bleiben),
Branch-Löschen = gesamter Ordner in den Papierkorb mit Restore;
ohne explizites Branch-Flag bleibt die Sperre für Direkt-Requests,
die Startseiten-Wurzel ist ausgenommen.

**Konsequenzen:** Umstrukturieren mit Nachkommen ist in einem Schritt
möglich; alle Routen des Zweigs ändern sich (Redirects: ADR-0002).

## ADR-0006: Priorisierung (bewusst)

- **P0:** keine unbedingten Punkte mehr (Stand 2026-12-11).
- **P1:** 2FA, Bulk-Aktionen, persistente
  Medien-Metadaten (ALT), Volltextsuche, Freigabe/Audit.
  (Feldtypen Paket 1 und Passwort-Reset per Mail am 2026-12-12 umgesetzt.)
- **P2:** Kontakt-Postfach, Feldtypen Pakete 2/3, Copyright-Registry,
  Redirect-Übersicht, Menü-Builder, SEO-Defaults, Content-i18n,
  Drag & Drop, Bildeditor, Template-Editor/Installer, Settings-UI,
  Export/Import, Inline-Editing.

## ADR-0007: Milkdown-Editor nur als Progressive Enhancement für Markdown

**Kontext:** Seiteninhalte werden in mehreren Formaten (Markdown, Twig,
Text u. a.) gepflegt; ein WYSIWYG-Editor darf die Auslieferungs-Semantik
der Formate nicht verändern. Der Milkdown-Editor wurde am 2026-12-09
integriert (#189, Flavor-Presets, Picker, Twig-Chips).

**Entscheidung:** Milkdown (Crepe) ersetzt die Textarea nur für
Markdown-Segmente (`md`/`markdown`, Dialekt nach
`plugins.markdown.flavor`/Extensions). Twig-Ausdrücke erscheinen im Editor
ausschließlich als unveränderliche Chips und werden nie ausgewertet oder
aufgelöst. Keine `data:image`-URIs in Picker-URLs; Paste/Drop-Uploads in
den Editor bleiben deaktiviert (Uploads nur über Picker/Media-Modal);
der Editor arbeitet als Progressive Enhancement über der Textarea.

**Konsequenzen:** Das gerenderte Ergebnis des Editors entspricht der
gespeicherten Markdown-Quelle; Twig-Inhalte bleiben reine Textareas ohne
Toolbar. Die Milkdown-Build-Quellen liegen im Repo (`assets-src/milkdown`),
das Bundle wird bei Bedarf gebaut und ist nicht eingecheckt.

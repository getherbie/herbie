# Backlog – Admin-Plugin (offene Punkte)

**P0** = vor erstem echten Kundenprojekt/Golige nötig ·
**P1** = wichtiger Komfort/Schutz im laufenden Betrieb ·
**P2** = bewusst später/optional.

Nur offene Punkte. Erledigtes steht in den Commits bzw. — soweit
entscheidungsrelevant — in [DECISIONS.md](DECISIONS.md) und
[ARCHITECTURE.md](ARCHITECTURE.md).

## P0

Keine offenen Punkte. (Der letzte P0-Rest, Auto-Redirects, ist
umgesetzt — s. ADR-0002 in [DECISIONS.md](DECISIONS.md).)

## P1

1. **2FA (TOTP)** — Passwort-Reset per E-Mail ist umgesetzt (s.
   [ARCHITECTURE.md](ARCHITECTURE.md), Sicherheit); 2FA kann auf
   demselben Identitätskanal aufsetzen.
2. **Bulk-Aktionen** in der Seitenliste (Publish/Hide; perspektivisch
   Delete/Move).
3. **Persistente Medien-Metadaten (ALT-Text)** pro Datei — Alt/Caption wird
   heute nur pro Einfügen im Editor-Picker gesetzt; kein Speicher, keine
   Wiederverwendung im Picker, keine API für Themes.
   *Entscheidung 2026-12-11: zurückgestuft aus P0.*
4. **Volltext-/Globalsuche** — Suche heute nur Titel/Route (Seiten) bzw.
   Dateiname im aktuellen Verzeichnis (Medien/Daten).
5. **Freigabe-Workflow / Änderungsprotokoll** — Status nur
   Entwurf/Publiziert + Zeitfenster; keine Vier-Augen-Freigabe,
   Benachrichtigung oder Audit-Historie.
   *Entscheidung 2026-12-11: P1.*

## P2

1. **Kontaktformular-Postfach** im Admin (Mail bleibt der Kanal;
   *Entscheidung 2026-12-11: P2*).
2. **Feldtypen Pakete 2/3** (s. Abschnitt „Feldtypen“ unten).
3. **Copyright-Registry** für Medien.
4. **Redirect-Übersicht** als eigene Verwaltungsoberfläche (die zentrale
   Map funktioniert, ist aber nur per Config editierbar).
5. **Menü-Builder** (Navigation heute: Baum + `menu_title`/`hidden` + Reihenfolge).
6. **SEO-Standardfelder als Default** (Meta-Titel/-Description/OG fehlen;
   per verwalteten Fields nachrüstbar).
7. **Content-i18n/Hreflang** (Inhalte heute als getrennte Strukturen je Sprache).
8. **Drag & Drop** zum Umsortieren (Buttons erfüllen den Zweck),
   **klappbare Menügruppen** (Kosmetik, umgesetzt und dann revertiert).
9. **Bildeditor/Crop-Resize**, **Twig-/Template-Editor + Installer**,
   **allgemeine Settings-Oberfläche**, **Backup-/Export-/Import-Button**,
   **Inline-Bearbeitung im Frontend**.

## Audit-Befunde (offen, Gesamtreview 2026-12-11)

### Inkonsistenzen

- Drei Verschiebe-/Kopierkonzepte je Modul (Seiten-Baum per Clipboard,
  Seiten-Liste per Formulare, Media per Clipboard + Rename-Modal/-Seite,
  Daten nur Rename). Begriffe „Kopieren“ / „Seite duplizieren“ / „URL kopieren“.
- Kontext-Erhalt nach Schreiben uneinheitlich: Seiten erhalten
  Ansicht/Level/Suche, Media nur Verzeichnis, Managed-Listen nur Filter.
- Fehlerdarstellung zweigeteilt: Inline-Fehler in Formularen vs.
  generische Fehlerseite (400) bei Move/Clipboard/Delete.
- Bestätigungen überall natives `confirm()` (12+ Stellen), keine
  einheitliche Modal-Komponente; nur Zweig-Löschung nennt die Anzahl.
- Config-Schreiben (`main.php`) ohne Backup-Kopie (s. ARCHITECTURE,
  Schutzmechanismen).
- Medien-Löschen aus der Liste ohne Verwendungsprüfung (Referenzseite nötig).

### Unklar / fragil

- Routen-Ableitung dupliziert (`PageService::expectedRoute` spiegelt die
  Core-Logik) — Drift-Risiko bei Core-Änderungen.
- Kein Schutz vor gleichzeitigem Editieren (Last-Save-Wins, kein Locking).
- Reorder schreibt alle Geschwister neu (Frontmatter-Churn je Klick).
- Nur Index-Seiten können Eltern sein — für Nicht-Index-Zweige nicht
  offensichtlich.
- Session-Clipboards sind modulgetrennt unsichtbar (Media ≠ Seiten).
- `PhpConfigEditor` ist textbasiert fragil bei exotischer Config-Formatierung.
- Waisen-Aktionen ohne Level-Kontext in der Baumansicht.

### Fehlende MVP-Erwartungen

- Keine Ersteinrichtung im Admin (Erst-User nur per CLI).
- Keine interne Link-Integrität für Seiten-Routen (nur Medien-Referenzen).
- Keine Suchindex-Verwaltung im Admin (Tools: nur Cache/Reformat).
- README und Website-Doku beschreiben Features doppelt — Drift-Gefahr bei
  jeder Änderung (doppelte Pflege nötig).
- CHANGELOG-Unreleased ist lang und einzeilig — neue Admin-Punkte gehen
  dort leicht unter.

---

## Feldtypen-Erweiterung

**Prinzipien:** rein additiv, Speicherformate bestehender Typen unverändert,
kein Umbau des Dispatchings; Erweiterungen in `FieldService`
(`PAGE_TYPES`, `values()`, `displayValues()`, Defaults) und im
`element`-Makro (`templates/_fields.twig`); jeder Typ mit Unit-Tests, im
Feld-Editor automatisch angeboten. Stärken behalten: `matrix`, `yaml`,
`label`.

**Paket 1 umgesetzt (2026-12-12):** `number`, `email`, `url`, `tel`,
`password`, `color`, `range`, `togglegroup` als Seiten- und Datenfeldtypen
inkl. `min`/`max`/`step` und `pattern` (Details: README, „Field schemas“).
Default-Seitenfeld `status` nutzt `togglegroup`; `redirect` bleibt bewusst
`text` (relative Routen ohne Slash); `sort` nie sichtbar (ADR-0001).
Demo dazu: Schema `demo` in der Website (`main.dist.php` +
`site/data/demo.json`), ein Record mit Werten für alle Typen.

- **Paket 2:** `tags` (Chip-UX, Speicherformat wie `multitext`),
  `file`/`files`, `page` (Seitenreferenz), `slug` (aus Quellfeld generiert).
- **Paket 3:** `array` (Key-Value-Listen), `images` (Multi-Select),
  `upload` (direkt aus dem Feld).
- `duration`: abgelehnt (Nische).

**Akzeptanzkriterien je Typ:** Bestandsspeicherformate unverändert; im
Feld-Editor auswählbar; rendert in Seiten-/Datenformularen; Roundtrip
Anzeige → Post → Wert; ungültige Werte erzeugen Feldfehler statt 500er;
keine Änderung an `PAGE_GROUPS`, bestehenden i18n-Keys oder
Routen-/Permission-Struktur.

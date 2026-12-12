# Backlog – Admin-Plugin (offene Punkte)

**P0** = vor erstem echten Kundenprojekt/Golive nötig ·
**P1** = wichtiger Komfort/Schutz im laufenden Betrieb ·
**P2** = bewusst später/optional.

## P0

Keine unbedingten Punkte offen. (Auto-Redirects wurden am 2026-12-11
zunächst auf P1 herabgestuft, dann wieder als P0 geführt und umgesetzt —
s. [DECISIONS.md](DECISIONS.md) ADR-0002.)

## P1

1. **2FA (TOTP)** — Login-Throttling existiert; Passwort-Reset per E-Mail
   wurde umgesetzt (2026-12-12: User-E-Mail-Feld, gehashter Einweg-Token
   mit Ablauf in `site/runtime/admin-password-reset/`, Versand per
   PHPMailer ^7.0 wie im Contact-Plugin, Session-Fingerprint macht
   fremde Sessions nach Reset ungültig; CLI `admin:reset-password`
   bleibt Fallback). 2FA kann auf demselben Identitätskanal aufsetzen.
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

## Audit-Befunde (Gesamtreview 2026-12-11)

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
- `hidden` ist im Formular editierbar; `sort` ist bewusst nie ein sichtbares
  Feld (nur Reorder + Materialisierung, s. ADR-0001).
- Redirects zweigeteilt sichtbar: Frontmatter-Redirects haben Listen-Badges,
  die zentrale Map ist in der UI unsichtbar.
- Config-Schreiben (`main.php`) ohne Backup-Kopie — Asymmetrie zu
  Trash/Backups für Inhalte.
- Medien-Löschen aus der Liste ohne Verwendungsprüfung (Referenzseite nötig).

### Unklar / fragil

- Drei parallele Routenlisten (`ROUTES`, `Responder::urls()`,
  `ROUTE_PERMISSIONS`) — nur das Paar ROUTES↔Permissions ist getestet.
- Routen-Ableitung dupliziert (`PageService::expectedRoute` spiegelt die
  Core-Logik) — Drift-Risiko bei Core-Änderungen.
- Kein Schutz vor gleichzeitigem Editieren (Last-Save-Wins, kein Locking).
- Reorder schreibt alle Geschwister neu (Frontmatter-Churn je Klick).
- Redirect-Eintrag entsteht erst nach erfolgreichem Move; Kettenlogik
  existiert doppelt (Admin kollabiert beim Schreiben, Middleware löst zur
  Laufzeit auf).
- Preview-Token nicht inhalts-/routen-gebunden (dokumentiert).
- Nur Index-Seiten können Eltern sein — für Nicht-Index-Zweige nicht
  offensichtlich.
- Session-Clipboards sind modulgetrennt unsichtbar (Media ≠ Seiten).
- `PhpConfigEditor` ist textbasiert fragil bei exotischer Config-Formatierung.
- Waisen-Aktionen ohne Level-Kontext in der Baumansicht.

### Fehlende MVP-Erwartungen

- Keine Ersteinrichtung im Admin (Erst-User nur per CLI).
- Keine interne Link-Integrität für Seiten-Routen (nur Medien-Referenzen).
- Keine ALT-Text-Pflicht/-Qualitätsprüfung in Pickern.
- Keine Suchindex-Verwaltung im Admin (Tools: nur Cache/Reformat).
- Kein herunterladbares Backup / Site-Export.
- Kein Schutz vor versehentlichem Überschreiben in der SnackBar der
  Config-Dateien (s. o.).

### Doku-Lücken

- Routentabelle in der `README.md` um `POST /admin/pages/reorder` ergänzen.
- README und Website-Doku beschreiben Features doppelt — Drift-Gefahr bei
  jeder Änderung (doppelte Pflege nötig).
- `sort` ist als Eigenschaft dokumentiert (Seiten-Eigenschaften +
  Visibility-and-Sorting); die Vorrangregeln explizit-vs-Fallback stehen
  verstreut (diese Doku + ARCHITECTURE.md ist die kanonische Stelle).
- Standardfeld-Keys (`authors`, `categories`, `excerpt`, `status`, `tags`)
  kommen in der README wörtlich nicht vor.
- Redirect-Map-Verwaltung undokumentiert (Einträge löschen/kollabieren nur
  per Hand-Edit der `main.php`; Vorrang echter Seiten nicht dokumentiert).
- CHANGELOG-Unreleased ist lang und einzeilig — neue Admin-Punkte gehen
  dort leicht unter.

---

## Feldtypen-Erweiterung (Plan)

**Prinzipien:** rein additiv, Speicherformate bestehender Typen unverändert,
kein Umbau des Dispatchings; Erweiterungen in `FieldService` (`PAGE_TYPES`,
`values()`, `displayValues()`, Defaults) und im `element`-Makro
(`templates/_fields.twig`); jeder Typ mit Unit-Tests, im Feld-Editor
automatisch angeboten.

**Ist-Zustand:** `text`, `textarea`, `date`, `datetime`, `checkbox`,
`multitext`, `yaml`, `label`, `pagelayout`, `pagetype`, `contenttype`,
`pageformat`, `mediaimage` (implizit gerendert: `dropdownlist`, `radiolist`,
`checkboxlist`, `matrix`).

**Paket 1 umgesetzt (2026-12-12):** `number`, `email`, `url`, `tel`,
`password`, `color`, `range`, `togglegroup` als Seiten- und Datenfeldtypen —
inkl. `min`/`max`/`step` (number/range, Server-validiert), `pattern`
(Text-Typen, komplett verankert) und Editor-Eingaben in beiden
Feld-Editoren. `number`/`range` speichern int/float (leer = `''`),
`url` akzeptiert absolute URLs und absolute Pfade (`/…`), `togglegroup`
ist eine Einzelauswahl als Toggle-Buttons (Radio-Semantik, `items`).
`sort` bleibt davon ausgenommen: nie ein sichtbares Seitenfeld
(s. ADR-0001).

**Default-Seitenfelder (geprüft 2026-12-12):** `status` nutzt jetzt
`togglegroup` statt `dropdownlist` (gleiche `items`/Speicherform).
`redirect` bleibt bewusst `text`: Bestandswerte sind auch relative Routen
ohne Slash (z. B. `doc/introduction`) — ein `url`-Feld würde diese im
Browser (type=url) und serverseitig blockieren. Alle übrigen Defaults
haben keinen geeigneteren neuen Typ. Die Website enthält ein Demo-Schema
`demo` (`website/site/data/demo.json`, Schema in `main.dist.php`) mit je
einem Feld pro Typ (Paket 1 + Bestandstypen; `hero_image` ohne Vorauswahl)
zum Ausprobieren unter `/admin/data` — ein vollständiger Record mit Werten für alle Typen.

| Formwork-Typ | Herbie-Status | Bewertung |
|---|---|---|
| Text, Textarea, Checkbox, Select, Date/Datetime | vorhanden | — |
| Markdown | Segment-Editor | kein Feldtyp nötig |
| Template | ≈ `pagelayout` | vorhanden |
| Image | ≈ `mediaimage` | Mehrfachauswahl fehlt → Paket 3 |
| Color, Email, URL/Tel, Password, Number, Range, Togglegroup | vorhanden | **Paket 1 umgesetzt** |
| Tags | ≈ `multitext` ohne Chip-UX | Paket 2 |
| File/Files, Page, Slug | fehlt | Paket 2 |
| Array, Images (multi), Upload | fehlt | Paket 3 |
| Duration | fehlt | abgelehnt (Nische) |

**Schema-Erweiterung (umgesetzt):** optionale Props `min`/`max`/`step`
(number/range) und `pattern` (Text-Typen); Felder ohne diese Props
verhalten sich wie heute.
Stärken behalten: `matrix`, `yaml`, `label`.

- **Paket 1 (erledigt):** `color`, `email`/`url`/`tel`/`password`
  (Input-Varianten), `number`/`range`, `togglegroup`.
- **Paket 2:** `tags` (Chip-UX, Speicherformat wie `multitext`),
  `file`/`files`, `page` (Seitenreferenz), `slug` (aus Quellfeld generiert).
- **Paket 3:** `array` (Key-Value-Listen), `images` (Multi-Select),
  `upload` (direkt aus dem Feld).

**Akzeptanzkriterien je Typ:** Bestandsspeicherformate unverändert; im
Feld-Editor auswählbar; rendert in Seiten-/Datenformularen; Roundtrip
Anzeige → Post → Wert; ungültige Werte erzeugen Feldfehler statt 500er;
keine Änderung an `PAGE_GROUPS`, bestehenden i18n-Keys oder
Routen-/Permission-Struktur.

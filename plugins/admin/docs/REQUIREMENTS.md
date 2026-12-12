# Requirements – Herbie Admin-Plugin (MVP)

## Ziel & Zielgruppe

Das Admin-Plugin soll einer Redaktion einer **kleinen Website** ermöglichen,
Inhalte, Medien und strukturierte Daten vollständig über den Browser zu
pflegen — ohne FTP oder Git. Entwickler richten einmalig Theme, Layouts,
Feldschemata und Benutzer ein; die Redaktion arbeitet laufend damit
(Seiten/Medien/Daten pflegen, Entwürfe, Vorschau, Terminierung).

Geeignet für: kleine Firmenwebsite (Start, Leistungen, Team über
Daten-Records, News als Seiten, Kontakt per Mail).
Bewusst nicht Ziel (MVP): große Redaktionen mit Freigabeprozess,
E-Commerce, Kommentare/Community, Newsletter, mehrsprachige Großsites,
bildlastige Redaktionen mit ALT-Text-Pflicht.

## Redaktionsaufgaben (Ist-Stand)

| Aufgabe | Stand |
|---|---|
| Neue Seite anlegen (inkl. Unterordner) | ✅ startet als Entwurf |
| Text/Bilder/Bereiche bearbeiten | ✅ Milkdown-Editor für Markdown (Toolbar, Bild-/Link-Picker), andere Formate als Textarea |
| Vorschau vor Publikation | ✅ auch ungespeicherte Änderungen, inkl. neuer Seiten |
| Publikation terminieren | ✅ `publish_at`/`unpublish_at` |
| Bilder hochladen, Ordner ordnen | ✅ Whitelist/Limits; Medien-Metadaten offen (P1) |
| Navigation/Menü pflegen | ⚠️ über Baum + `menu_title`/`hidden`/Sortierung; kein Menü-Builder |
| Team/Events/Listen pflegen | ✅ über Daten-Records |
| Seite verschieben/umbenennen | ✅ inkl. ganzer Baumzweige, Clipboard (Baum) bzw. Formular (Liste) |
| Gelöschtes wiederherstellen | ✅ Papierkorb (30 Tage) + Backup-Restore |
| Serienseite kopieren | ✅ Duplizieren (Formular) / Kopieren (Clipboard) |
| Kontaktanfragen im Admin lesen | ❌ nur per E-Mail (P2) |
| Mehrsprachige Website pflegen | ⚠️ nur als getrennte Strukturen (P2) |

## Funktionale Anforderungen (erfüllt)

- **Seiten:** Baum- + Listenansicht, CRUD, Move (inkl. Zweigen), Copy/Cut/Paste
  (Baumansicht), Duplizieren, Suche (Titel/Route), Badges für
  Entwurf/Terminiert/Verwaist/Dubletten/Redirects; Sortierung über explizites
  `sort` (Fallback: Zahlenpräfix).
- **Publishing:** Draft-Default, `publish_at`/`unpublish_at`, signierte
  Preview-Links (gespeichert) und Formular-Vorschau (ungespeichert),
  Sichtbarkeit inkl. Vorfahren.
- **Daten:** YAML + JSON, typisierte Formulare, Record-Einzeleditor,
  Rename mit Schema-Nachführung, Format-Mismatch-Warnung, Reformat-Tool.
- **Medien:** Ordner, Upload (Whitelist/Größe, Überschreiben mit Backup),
  Rename/Cut/Copy/Paste (Session-Clipboard), Thumbnails/Lightbox,
  Verwendungsnachweis (`media/references`), rekursives Löschen in den Trash.
- **Struktur-Config:** Page Fields, Layouts, Types, Content Types und
  Daten-Schemata als verwaltete Listen (Plugin-Defaults + Site-Overrides).
- **Benutzer/Rollen:** `password_hash()`-Credentials, Rollen
  `admin`/`editor` (konfigurierbar, serverseitig geprüft), Profilseite,
  CLI (`admin:create-user`, `admin:reset-password`, `admin:list-users`,
  `admin:doctor`), Login-Throttling (Username + IP, persistent).
- **Schutz:** Papierkorb + Backups für Seiten/Daten/Medien, Autosave +
  Dirty-Warnung im Seitenformular, CSRF pro Session, Idle-Timeout.
- **Komfort:** Dashboard mit Recent-Items, Frontend-Edit-Bar, Cache-Tools,
  Listensuche, Admin-UI in DE/EN/IT/FR, Milkdown-Editor (Progressive
  Enhancement, nur Markdown-Segmente).

## Nicht-Ziele (MVP)

Kein Bildeditor/Crop, kein Twig-/Template-Editor, kein Plugin-/Theme-Installer,
keine allgemeine Settings-Oberfläche, kein Export/Import, keine
Inline-Bearbeitung im Frontend. (Details und Priorisierung: [BACKLOG.md](BACKLOG.md).)

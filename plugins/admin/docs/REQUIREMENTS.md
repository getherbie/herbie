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
| Navigation/Menü pflegen | ⚠️ über Baum + `menu_title`/`hidden`/Sortierung (kein Menü-Builder, P2) |
| Team/Events/Listen pflegen | ✅ über Daten-Records |
| Seite verschieben/umbenennen | ✅ inkl. ganzer Baumzweige, Clipboard (Baum) bzw. Formular (Liste) |
| Gelöschtes wiederherstellen | ✅ Papierkorb (30 Tage) + Backup-Restore |
| Serienseite kopieren | ✅ Duplizieren (Formular) / Kopieren (Clipboard) |
| Kontaktanfragen im Admin lesen | ❌ nur per E-Mail (P2) |
| Mehrsprachige Website pflegen | ⚠️ nur als getrennte Strukturen (P2) |

## Querschnitt (erfüllt)

- **Benutzer/Rollen:** `password_hash()`-Credentials, konfigurierbare Rollen
  (`admin`/`editor`), Profilseite, CLI (`admin:create-user`,
  `admin:reset-password`, `admin:list-users`, `admin:doctor`),
  Login-Throttling (Username + IP, persistent), Passwort-Reset per Mail,
  eindeutige E-Mail-Adressen pro Account.
- **Struktur-Config:** Page Fields, Layouts, Types, Content Types und
  Daten-Schemata als verwaltete Listen (Plugin-Defaults + Site-Overrides).
- **Schutz:** Papierkorb + Backups für Seiten/Daten/Medien, Autosave +
  Dirty-Warnung im Seitenformular, CSRF pro Session, Idle-Timeout.

Feature- und Config-Details: [README.md](../README.md). Mechanismen:
[ARCHITECTURE.md](ARCHITECTURE.md).

## Nicht-Ziele (MVP)

Kein Bildeditor/Crop, kein Twig-/Template-Editor, kein Plugin-/Theme-Installer,
keine allgemeine Settings-Oberfläche, kein Export/Import, keine
Inline-Bearbeitung im Frontend. (Details und Priorisierung: [BACKLOG.md](BACKLOG.md).)

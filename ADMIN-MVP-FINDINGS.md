# Admin-MVP – Findings & Lückenanalyse

**Datum:** 2026-12-07
**Branch:** `3.x-adminpanel` (HEAD `36f3b43c`, 85 Commits vor `3.x`)
**Gegenstand:** System-Plugin `admin` in `plugins/admin/`
**Methode:** Code-Prüfung (Routen, Services, Templates) gegen den Bedarf einer Redaktion einer kleinen Website; QA-Lauf am 2026-12-07 komplett grün (Lint/CS/PHPStan/Deptrac, Unit 895, Integration 120, Acceptance 55, Website 53).

---

## 1. Kurzfazit

**Der MVP-Kern ist erreicht.** Inhalte, Medien und strukturierte Daten lassen sich vollständig über den Browser pflegen – ohne FTP oder Git. Ein Projekt kann damit umgesetzt werden.

**Einschränkung:** Für eine Produktiv-Redaktion ohne Entwicklerbetreuung fehlen noch Schutzmechanismen, vor allem gegen Datenverlust. Kein eigenständiger Bildeditor (Crop/Resize) ist bewusst gesetzt; für Markdown-Seiten gibt es einen Milkdown-WYSIWYG-Editor als Progressive Enhancement (siehe `plugins/admin/README.md`, Abschnitt „Scope", und `plugins/admin/assets-src/milkdown/README.md`).

---

## 2. Ist-Stand: was vorhanden ist

| Bereich | Stand |
|---|---|
| Seiten | Baum- + Listenansicht, CRUD, Move, Suche (Titel/Route), Badges für Draft/Terminiert/Verwaist/Dubletten |
| Publishing | Draft-Default für neue Seiten, `publish_at`/`unpublish_at`, signierte Preview-Links, Sichtbarkeit inkl. Vorfahren |
| Daten | YAML + JSON, typisierte Formulare, Record-Einzeleditor, Rename, Format-Mismatch-Warnung, Reformat-Tool |
| Medien | Ordner anlegen, Upload (Whitelist/Grösse, Überschreiben), Rename/Cut/Copy/Paste, Thumbnails/Lightbox, rekursives Löschen |
| Struktur-Config | Page Fields, Layouts, Types, Content Types als verwaltete Listen (Plugin-Defaults + Site-Overrides, Admin-only), Daten-Schemata |
| Benutzer | `password_hash()`-Credentials, Rollen `admin`/`editor` (konfigurierbar, serverseitig geprüft), Profilseite, CLI `admin:create-user`, `admin:reset-password`, `admin:list-users`, `admin:doctor` |
| Komfort | Dashboard mit Recent-Items, Frontend-Edit-Bar, Cache-/Twig-/Bild-Cache-Tools, Listensuche, Admin-UI in DE/EN/IT/FR |

Relevante Permissions-Defaults (siehe `plugins/admin/config.php`):

- `admin`: `*` (uneingeschränkt)
- `editor`: `pages.*`, `media.*`, `data.view`, `data.record.*` — darf weder neue Daten-Schemata/Dateien noch Felder/Layouts/Typen anlegen, wohl aber bestehende Records pflegen.

---

## 3. Kann damit ein Projekt umgesetzt werden?

**Ja, mit klarer Arbeitsteilung:**

1. **Entwickler (einmalig):** Starter-Theme installieren, Twig-Layouts anlegen, Page Fields und Daten-Schemata in `site/config/main.php` definieren (Beispiel: `website/site/config/main.dist.php`), Benutzer anlegen, Plugins aktivieren (`twig,markdown,imagine,search,contact,admin`).
2. **Redaktion (laufend):** Seiten/Medien/Daten pflegen, als Entwurf speichern, per Preview-Link teilen, terminieren oder publizieren.
3. **Grenze:** Markdown-Grundkenntnisse bleiben nötig. Für Markdown-Seiten gibt es einen Milkdown-WYSIWYG-Editor mit Toolbar sowie Link-/Bild-Pickern (Progressive Enhancement über der Textarea in `plugins/admin/templates/pages/form.twig`); andere Formate bleiben reine Textareas ohne Toolbar oder Einfügehilfen. Eine Live-Vorschau gibt es weiterhin nicht.

**Geeignet für:** kleine Firmenwebsite (Start, Leistungen, Team über Daten-Records, News als Seiten, Kontakt per Mail).

**Nicht ohne Workarounds geeignet für:** grosse Redaktionen mit Freigabeprozess, E-Commerce, Kommentare/Community, Newsletter, mehrsprachige Grosssites, bildlastige Redaktionen mit ALT-Text-Pflicht.

---

## 4. Findings

Priorität: **P0** = vor erstem echten Kundenprojekt/Golive, **P1** = wichtiger Komfort im laufenden Betrieb, **P2** = bewusst nicht im MVP / später.

### P0 – vor Golive mit fremder Redaktion

#### P0-1 Kein Schutz vor Datenverlust

> **Status 2026-12-07: umgesetzt (Variante Hybrid).** Löschen verschiebt Seiten/Datendateien/Medien in den Papierkorb (`site/runtime/admin-trash/`, 30 Tage Retention, Restore über `/admin/trash` auch für Editoren mit der jeweiligen Bereichs-Berechtigung; endgültiges Löschen bleibt admin-only); Überschreiben sichert vorher unter `site/runtime/admin-backups/` (Keep 5, Medien 2) mit Restore-UI in den Seiten-/Datenformularen; das Seitenformular hat Autosave localStorage + Dirty-Warnung. Details im Proposal/Chat, Tests: `AdminTrashServiceTest`, `testPageBackupRestoreAndTrashRestore`.

- Kein Papierkorb, keine Versionierung, kein Undo. Löschen von Seiten, Datendateien und Medien (inkl. Ordnerinhalten) ist sofort endgültig.
- Kein Autosave und keine „ungespeicherte Änderungen"-Warnung im Seitenformular (`admin.js` kennt nur Theme- und Toast-Persistenz). Bei Session-Timeout (Default `sessionTimeout = 1800`) geht Eingetipptes verloren.
- Backup bleibt implizit Git/Filesystem – im Admin nicht sichtbar und nicht wiederherstellbar.

**Belege:** `PageService::delete()`, `MediaService::delete()`, `DataService::delete()`; kein `beforeunload`/Formular-`localStorage` in `assets/admin.js`.

#### P0-2 Vorschau nur nach dem Speichern

- Der Preview-Link (`?preview=<token>`) rendert immer den gespeicherten Stand, nie das aktuelle Formular (so auch in den Security Notes im README dokumentiert).
- Workflow „erst prüfen, dann speichern" ist nicht möglich; die Redaktion muss immer erst speichern (ggf. als Draft publizieren).

**Belege:** `AdminPlugin::pagePreviewUrl()` baut die URL aus Route + Token; der Formular-Preview im Page-Formular verweist auf den gespeicherten Inhalt.

#### P0-3 Keine Medien-Metadaten (ALT-Text, Caption, Copyright)

> **Status 2026-12-07: teilweise umgesetzt (Verwendungsnachweis).** `MediaService::references()` findet Seiten- und Datendateien, die ein Medium (Pfad oder Dateiname) enthalten; die Referenzseite im Medienmanager (`media/references`) listet sie mit Links in die Editoren und enthält das Löschformular. Metadaten (ALT-Text/Caption/Copyright als Sidecar- oder Registry-Einträge) bleiben offen.

- Es gibt keine Felder für ALT-Text, Bildunterschrift oder Rechtnachweis; das `mediaimage`-Feld ist ein reiner Picker (`FieldService::PAGE_TYPES['mediaimage']`), ohne Upload unterwegs und ohne Metadaten.
- Kein Verwendungsnachweis („wird dieses Bild irgendwo benutzt?") – Löschen erfolgt ohne Referenzenprüfung.
- Für Barrierefreiheit und SEO ist das eine echte Lücke.

#### P0-4 Login ohne Bremse

> **Status 2026-12-07: umgesetzt (Login-Throttling).** Nach `loginMaxAttempts` (Default 5) Fehlversuchen wird der Username für `loginLockoutSeconds` (Default 900) gesperrt — persistenter Zähler unter `site/runtime/admin-login-throttle/` (Einträge pro Username/IP gehasht in `attempts.json`), Reset bei erfolgreichem Login, Sperre wird durch weitere Versuche nicht verlängert; das Login-Formular zeigt bei gesperrtem Username eine neutrale Sperr-Meldung (auch für unbekannte Usernames, daher kein Enumeration-Leck). Eine zusätzliche IP-Schicht (`loginIpMaxAttempts`, Default 30) sperrt nach vielen Fehlversuchen von einer IP über verschiedene Usernames hinweg; abgelaufene Einträge werden beim Schreiben bereinigt. Offen bleiben 2FA und Passwort-Reset per Mail (nur CLI). Tests: `AdminSessionTest` (Sperre/Ablauf/Reset/Isolation pro Username/Deaktivierung).

- `Session::login()` prüft nur `password_verify()` – kein Versuchszähler, kein Throttling/Lockout, kein 2FA.
- Kein „Passwort vergessen" per Mail; Reset nur per CLI (`admin:reset-password`) mit Serverzugriff.
- Vorhanden und gut: HttpOnly-/SameSite-Cookie, CSRF-Token pro Session, Idle-Timeout, Session-Regeneration. HTTPS ist Pflicht (steht in der Doku) und muss im Hosting sichergestellt werden.

**Belege:** `plugins/admin/Session.php` (Methoden `login()`, `start()`, `checkTimeout()`).

#### P0-5 Umstrukturieren ist sperrig, Move ohne Redirect

- Seiten mit Nachkommen lassen sich weder verschieben noch löschen (HTTP 409) – ganze Baumzweige umhängen geht nicht.
- Move/Umbenennen ändert die Route **ohne automatischen Redirect**; das `redirect`-FrontMatter-Feld muss manuell gepflegt werden → Linkbruch-/SEO-Risiko. Kein Redirect-Manager.
- Die Menüreihenfolge hängt an Datei-Präfixen (`1-…`, `2-…`, `10-…`, natürliche Sortierung) – für Redaktionen kryptisch; kein Drag-&-Drop-Reorder, kein Sortierfeld per Default.

**Belege:** `AdminPlugin::pageMove()`/`pageDelete()` (`hasDescendants`-Check → 409), `PageService::move()` delegiert an den Writer ohne Redirect-Anlage.

#### P0-6 Upload-Whitelist per Default zu eng

> **Status 2026-12-07: umgesetzt.** Der Default enthält jetzt zusätzlich AVIF/CSV, Video (MP4/WebM/MOV) und Office (DOCX/XLSX/PPTX/ODT/ODS); die `MediaMiddleware` liefert WebM/MOV inline mit korrektem MIME-Typ, Office-Dateien weiterhin als Download. Tests: `AdminConfigTest`, `AdminMediaServiceTest::testUploadAcceptsVideoAndOfficeFilesWithPluginDefaults`, `MediaMiddlewareTest::testWebmAndMovAreServedInlineAsVideo`.
>
> **Ergänzung 2026-12-09:** Der wirksame Upload-Limit (Minimum aus `mediaMaxSize`, `upload_max_filesize` und `post_max_size`) wird im Medien-Upload-Modal und in den Picker-Upload-Tabs angezeigt (pro Datei, im Medien-Modal zusätzlich gesamt). Uploads laufen im Medien-Modal wie in den Pickern per Fetch mit Inline-Fehlern; Paste/Drop direkt in den Milkdown-Editor ist deaktiviert (Upload nur über Picker/Modal).

- `mediaExtensions` Default: `png,jpg,jpeg,gif,webp,avif,svg,pdf,txt,md,csv,zip,mp4,webm,mov,docx,xlsx,pptx,odt,ods`.
- Für weitere Formate muss die Whitelist per Config erweitert werden (`plugins/admin/config.php`).

### P1 – wichtiger Komfort im laufenden Betrieb

- **Suche nur oberflächlich:** Seiten nach Titel/Route, Medien/Daten nur nach Dateiname im aktuellen Verzeichnis. Keine Volltextsuche über Inhalte, keine Globalsuche.
- **Keine Massenoperationen:** Kein Bulk-Publish/Hide/Delete/Move in der Seitenliste.
- **Kein „Seite duplizieren":** `PageService` kennt `create/update/move/delete`, aber kein Clone – Serientypen (Team, Events) sind mühsam anzulegen.
- **Kein Freigabe-Workflow:** Status kennt nur Entwurf/Publiziert plus Zeitfenster (`config.php`: `status`, `publish_at`, `unpublish_at`). Wer `pages.*` hat, publiziert direkt; kein Vier-Augen-Prinzip, keine Benachrichtigung, kein Änderungsprotokoll (nur Anzeige „zuletzt bearbeitet“ im Dashboard).
- **Kontaktformular ohne Postfach:** Das Contact-Plugin sendet nur E-Mails; Eingänge lassen sich im Admin weder sehen noch searchen.
- **Menüführung implizit:** Navigation entsteht aus Baumstruktur + `menu_title`/`hidden` + Dateinamenreihenfolge oder einer manuellen Menu-Datendatei – kein Menü-Builder.
- **Mehrsprachige Inhalte nicht vorgesehen:** Die Admin-Oberfläche kann DE/EN/IT/FR, Inhalte müssen aber als getrennte Seitenstrukturen je Sprache gepflegt werden (keine Content-i18n-Unterstützung, kein Hreflang-Helfer).
- **SEO nur als Baukasten:** Per Default enthält das Feldschema `excerpt`, Tags/Kategorien/Autoren, aber keine Meta-Titel-/Description-/OG-Felder. Diese müssen als Site-Felder nachgerüstet werden (über die verwaltete Fields-Liste möglich).
- **Begrenzter Feldkatalog:** `text`, `textarea`, `date`, `datetime`, `checkbox`, `multitext`, `yaml`, `label`, `pagelayout`, `pagetype`, `contenttype`, `pageformat`, `mediaimage` (plus Daten-Typen `dropdownlist`, `checkboxlist`, `radiolist`, `matrix`). Kein dedizierter Seiten-/Link-Picker in Datenfeldern — im Markdown-Editor gibt es einen Link-Picker (Seiten/Medien) und Rich-Text über Milkdown.

### P2 – bewusst nicht im MVP / später

- Kein eigenständiger Bildeditor/Crop (expliziter Scope im README); WYSIWYG gibt es nur als Milkdown-Editor für Markdown-Segmente.
- Kein Twig-/Template-Editor, kein Plugin-/Theme-Installer.
- Keine allgemeine Settings-Oberfläche (Site-Name, Sprache, URLs, Theme-Wechsel bleiben `main.php`/Deploy-Sache).
- Kein Backup-/Export-/Import-Knopf im Admin (Umweg über Git/Filesystem).
- Keine Inline-Bearbeitung im Frontend – nur die Edit-Bar mit Link ins Admin.

---

## 5. Checkliste: Redaktionsaufgaben einer kleinen Website

| Aufgabe | Geht? | Hinweis |
|---|---|---|
| Neue Seite anlegen (inkl. Unterordner) | ✅ | Startet als Entwurf |
| Text/Bilder/Bereiche bearbeiten | ✅ | Milkdown-Editor für Markdown (Toolbar, Bild-/Link-Picker), Segmente je Layout, Fullscreen-Button; andere Formate als Textarea |
| Vorschau vor Publikation | ✅ (eingeschränkt) | Nur nach Speichern (P0-2) |
| Publikation terminieren (von/bis) | ✅ | `publish_at`/`unpublish_at` |
| Bilder hochladen, Ordner ordnen | ✅ | Whitelist beachten (P0-6), kein ALT-Text (P0-3) |
| Navigation/Menü pflegen | ⚠️ | Über Baum + `menu_title`/`hidden`/Dateireihenfolge (P0-5, P1) |
| Team/Events/Listen pflegen | ✅ | Über Daten-Records (Einzel- oder Gesamteditor) |
| Seite verschieben/umbenennen | ⚠️ | Nur ohne Nachkommen, ohne Auto-Redirect (P0-5) |
| Versehentlich Gelöschtes wiederherstellen | ❌ | Kein Papierkorb/Undo (P0-1) |
| Serienseite kopieren | ❌ | Kein Duplizieren (P1) |
| Kontaktanfragen im Admin lesen | ❌ | Nur per Mail (P1) |
| Mehrsprachige Website pflegen | ⚠️ | Nur als getrennte Strukturen (P1) |

---

## 6. Empfohlene Reihenfolge der nächsten Schritte

- [x] **P0-1** Papierkorb + Backup-Kopien vor Delete/Update (umgesetzt 2026-12-07)
- [x] **P0-1** Autosave (localStorage) + Dirty-Warnung im Seitenformular (umgesetzt 2026-12-07)
- [ ] **P0-2** „Speichern & Vorschau" als expliziter Workflow oder Draft-Vorschau für ungespeicherte Änderungen
- [x] **P0-4** Login-Throttling (persistenter Zähler pro Username) + Doku-Hinweis zu HTTPS/Proxy (umgesetzt 2026-12-07)
- [ ] **P0-3** ALT-Text/Caption als optionale Medien-Metadaten
- [ ] **P0-5** Auto-Redirect bei Move (opt-in) und/oder Redirect-Übersicht
- [ ] **P1** Seite duplizieren
- [ ] **P1** Bulk-Aktionen in der Seitenliste (Publish/Hide)
- [x] **P0-6** Upload-Whitelist um gängige Formate erweitern (Video/Office; umgesetzt 2026-12-07 im Plugin-Default)

---

## 7. Anhang: geprüfte Quellen

- `plugins/admin/AdminPlugin.php` (Routing/Aktionen), `RoleService.php` (`ROUTE_PERMISSIONS`), `Session.php`, `PageService.php`, `MediaService.php`, `DataService.php`, `FieldService.php`, `ToolsService.php`
- `plugins/admin/config.php` (User/Rollen/Felder/Upload-Defaults), `templates/pages/form.twig`, `templates/_menu.twig`, `assets/admin.js`
- `plugins/admin/README.md`, `website/site/pages/2-doc/6-plugins/2-admin.md`, `website/site/config/main.dist.php` (Projekt-Setup-Beispiel)
- QA-Lauf 2026-12-07: `composer qa:check:*` und alle Codeception-Suites grün.

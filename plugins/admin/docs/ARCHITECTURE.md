# Architektur – Admin-Plugin

## Modulstruktur

Die Modul-Aufteilung entstand am 2026-12-10 aus dem früheren Monolithen
(`AdminPlugin`, `7bd4114d`); `IconRenderer`/`UploadLimits` wurden am
2026-12-09 extrahiert (`a53fe96c`), `Responder`/`FrontendBar` folgten
unmittelbar danach.

- `AdminPlugin` — Verdrahtung aller Services/Controller, zentrale
  `ROUTES`-Konstante (`[Controller::class, method]`-Tupel), Permission-Gate.
- Controller je Domäne in `pages/`, `media/`, `data/`, `fields/`,
  `layouts/`, `types/`, `contenttypes/`, `users/`, `trash/`, `tools/`
  (inkl. `AuthController` für Login/Logout/Sprache und `DashboardController`).
- Services/Helfer in `support/` (`Responder`, `FrontendBar`, `IconRenderer`,
  `UploadLimits`, `MilkdownContext`, `RedirectsService`, `Languages`,
  `ImageCachePath`, `ManagedConfigService`, `ManagedControllerBase`).
- Gemeinsame Basis für verwaltete Listen (Fields/Layouts/Types/ContentTypes)
  in `ManagedControllerBase` + `ManagedConfigService`. Eigene
  Config-Schreiblogik für Daten-Schemata in `data/PhpConfigEditor.php`
  (textbasiert, erhält den Rest der `main.php` bytegenau).

## Routing & Permissions

Drei parallele Listen müssen synchron bleiben: `AdminPlugin::ROUTES`,
`Responder::urls()` (Template-URLs) und `RoleService::ROUTE_PERMISSIONS`.
Der Route-Permission-Test koppelt ROUTES ↔ Permissions (inkl. Handler-Aktionen
per Reflection); die URL-Liste ist ungetestet. Dashboard/Passwort/Login
sind vor der Route-Tabelle sonderbehandelt.

## Kernmechanismen

### Vorschau (P0-2)
Ausgangspunkt waren die signierten Preview-Links aus #186 (2026-12-04),
die nur den gespeicherten Stand zeigten. Das Seitenformular POSTet den aktuellen Stand an `pages/preview`
(CSRF + `pages.update`). Serverseitig wird der Stand exakt wie beim
Speichern geparst/validiert; die Nutzlast (Frontmatter + Segmente, inkl.
`format` aus der Dateiendung) landet per Core-`PreviewPayloadStore` unter
einem Preview-Token (`runtime/preview/<hash(token|route)>.json`, TTL-bereinigt).
Der `PageResolverMiddleware` ersetzt die gespeicherte Seite bei gültigem
Token durch die Payload — die Datei bleibt unberührt. Für **neue** Seiten
gibt es noch keine Route: Sie previewen über die virtuelle Route
`new-page` (kein Vorhersagen der künftigen Route). Voraussetzung:
`pages.preview.secret` konfiguriert, sonst kein Button. Der Token ist
generisch (Ablauf + HMAC, nicht inhaltsgebunden).

### Zentrale Redirects (Core + Admin)
Core: `$settings['redirects']` in der Site-Config (Route ⇒ Ziel/Status) +
`RedirectMiddleware` vor dem Resolver: echte Seite gewinnt, Preview wird
ausgenommen, Ketten werden zur Laufzeit aufgelöst, Zyklen fallen durch,
externe Ziele unverändert. Admin: `RedirectsService` schreibt die Map in
die `main.php` (Opt-in beim Move/Paste, Status 301, Ketten-Kollabierung und
Shadow-Entfernung beim Schreiben). Seiten mit `route`-Override ändern ihre
Route beim Move nicht und bekommen keinen Eintrag.

### Sortierung & Sichtbarkeit (transitional)
- Effektives `sort`: explizites Frontmatter-`sort` gewinnt; sonst Legacy-
  Fallback aus dem Zahlenpräfix (**Ordner**-Segment bei Index-Dateien,
  sonst Dateiname); sonst `null` (ans Ende der Geschwistergruppe).
- Effektives `hidden`: explizites Frontmatter gewinnt; sonst Legacy-Fallback
  „kein Zahlenpräfix am Dateinamen = versteckt“ (für Index-Dateien gilt der
  Index-Dateiname, nicht der Ordner).
- `FlatFilePageRepository::findAll()` ordnet hierarchisch (DFS:
  Geschwister nach effektivem `sort`, dann natürlicher Dateiname;
  Waisen ans Ende) — für Bestandsdateien identisch zur früheren
  Finder-Reihenfolge.
- Admin schreibt explizit: Reorder nummeriert Geschwister sequentiell
  (1, 2, 3 …) nur als Frontmatter `sort`; Speichern/Kopieren materialisiert
  fehlendes `sort` aus dem effektiven Wert und macht abgeleitete
  `hidden`-Zustände explizit. **Keine Datei-Renames** mehr für Sortierung.
  `sort` ist nie ein sichtbares Formularfeld: `FieldService::fields()`
  schließt einen `sort`-Key aus und `pageField()` lehnt ihn ab; ein
  vorhandener Wert läuft nur als versteckter unkonfigurierter Wert mit.
- Release-Schnitt: Fallbacks werden in 4.x gestrichen (dann gilt
  `hidden` fehlt ⇒ sichtbar, `sort` fehlt ⇒ ungeordnet). Kein
  Migrationskommando (bewusste Entscheidung).

### Verschieben/Kopieren (UX-Modell)
- **Baumansicht:** media-ähnlich per Session-Clipboard (Ausschneiden/Kopieren
  in der Zeile, Paste-Leiste, Ziel = geöffnetes Level, Umbenennen beim
  Einfügen). Zweige bewegen/kopieren ihr ganzes Verzeichnis; die
  Index-Datei bleibt unverändert im Ordner.
- **Listenansicht:** explizite Formulare (Duplizieren mit `-copy`-Vorschlag,
  Move mit Breadcrumb, Nachkommen-Anzahl und Rückleitung in die Listenansicht),
  weil es kein aktuelles Level gibt. Löschen ist in beiden Ansichten
  verfügbar (Zweig-Bestätigung mit Nachkommen-Anzahl); die Startseite ist
  als Wurzel nicht verschieb-/löschbar.
- Direkte POSTs ohne explizites Branch-Flag bleiben bei Nachkommen mit
  409 verweigert (Trash-/Move-Schutz kernelsseitig).

### Schutzmechanismen
Trash (Seiten/Daten/Medien, 30 Tage, Restore mit Bereichsrecht, Purge
admin-only) und Backups vor Überschreiben (Keep-Werte konfigurierbar);
`main.php`-Änderungen durch den Admin (Schemata, User, Redirects) laufen
**ohne** Backup-Kopie — Asymmetrie, die beim Ausbau der Config-Schreibpfade
zu beachten ist.

## Sicherheit (Ist-Zustand)

Session-Login mit Idle-Timeout und Regeneration, CSRF pro Session,
`password_hash()`-Credentials, persistentes Login-Throttling
(Username + IP). HTTPS ist Pflicht und muss im Hosting sichergestellt sein.
Passwort-Reset per E-Mail: öffentliche Routen `password/forgot` +
`password/reset`, Token nur gehasht mit Ablauf/Einmalnutzung in
`site/runtime/admin-password-reset/tokens.json`, Throttling pro
Identifier/IP, Versand per PHPMailer (^7.0, `mail`-Config; `mail.file`
schreibt die MIME-Nachricht statt zu senden — für Entwicklung/Tests).
Der Login speichert einen Passwort-Fingerprint in der Session; ein
Hash-Wechsel (Reset/Profil) beendet fremde Sessions. Es gibt kein 2FA —
siehe [BACKLOG.md](BACKLOG.md).

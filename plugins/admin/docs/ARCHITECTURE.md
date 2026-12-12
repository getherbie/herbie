# Architektur – Admin-Plugin

## Modulstruktur

Die Modulstruktur im Überblick:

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
per Reflection) und prüft die Vollständigkeit der URL-Liste gegenüber allen
dispatchten Routen. Öffentlich vor dem Login-Gate behandelt werden nur
`login`, `language` und `password/forgot|reset`; Dashboard und Profil-Passwort
laufen dahinter. Listen-Kontext (Suche, Ansicht, Ordner) wird nicht in der
Session gehalten, sondern URL-basiert über `Responder::listParams()`-
Whitelists je Modul (`CONTEXT_KEYS` in den Controllern) durch
Schreib-Roundtrips getragen: Formulare führen ihn als Hidden-Felder mit,
Redirects und Rücksprung-Links übernehmen ihn aus der Whitelist.

## Kernmechanismen

### Vorschau (P0-2)
Das Seitenformular POSTet den aktuellen Stand an `pages/preview`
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
- Release-Schnitt: Fallbacks werden in 4.x gestrichen (s. ADR-0001).

### Verschieben/Kopieren (UX-Modell)
- **Baumansicht:** Session-Clipboard (Ausschneiden/Kopieren in der Zeile,
  Paste-Leiste, Ziel = geöffnetes Level, Umbenennen beim Einfügen). Zweige
  bewegen/kopieren ihr ganzes Verzeichnis; die Index-Datei bleibt im Ordner.
- **Listenansicht:** explizite Formulare (Duplizieren mit `-copy`-Vorschlag,
  Move mit Breadcrumb, Nachkommen-Anzahl und Rückleitung). Löschen ist in
  beiden Ansichten verfügbar; die Startseite ist als Wurzel nicht
  verschieb-/löschbar.
- Direkte POSTs ohne explizites Branch-Flag bleiben bei Nachkommen mit
  409 verweigert (Trash-/Move-Schutz serverseitig).

### Schutzmechanismen
Trash (Seiten/Daten/Medien, 30 Tage, Restore mit Bereichsrecht, Purge
admin-only) und Backups vor Überschreiben (Keep-Werte konfigurierbar);
`main.php`-Änderungen durch den Admin (Schemata, User, Redirects) laufen
**ohne** Backup-Kopie — offen, s. BACKLOG.md.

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

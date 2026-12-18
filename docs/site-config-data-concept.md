# Konzept: Datenverwaltung aus `site/config/main.php` in einzelne JSON-Dateien

Status: Umgesetzt **ohne Migrationspfad** (das Admin-Plugin ist erst wenige Tage live, es gibt keine Bestandsnutzung): JSON unter `site/config/data/` ist die einzige Quelle der verwalteten Abschnitte, Kopien in `main.php` werden ignoriert. Fallback-, Seeding- und Migrations-Passagen unten sind entsprechend überholt. **Users liegen in `users.json`** (0600, gitignored); die committete `users.dist.json` ist die Vorlage, aus der Deployments `users.json` erzeugen und die Platzhalter-Hashes ersetzen.
Geltungsbereich: Core (`system/`, `config/`) und System-Plugin `admin`
 (`plugins/admin/`), Site-Konfiguration unter `site/config/`

> Hinweis zur Schreibweise: Dieses Dokument verwendet durchgehend Schweizer
> Standarddeutsch (`ss` statt Eszett), wie in `AGENTS.md` festgelegt.

## 0. Kurzfassung und Empfehlung

Die heute in `site/config/main.php` liegenden, durch die Admin-Oberfläche
verwalteten Daten (Datenschemata, Page Fields, Page Types, Content Types,
Layouts, Benutzerkonten, Rollen sowie die zentrale Redirect-Map) werden aus
der PHP-Datei herausgelöst und als einzelne, maschinenlesbare JSON-Dateien
unter `site/config/data/` verwaltet. `site/config/main.php` bleibt als
schlanke Bootstrap-Konfiguration bestehen (Core-Schlüssel,
umgebungsabhängige Werte, Secrets).

| Entscheid | Empfehlung | Kernbegründung |
|---|---|---|
| Dateiformat (Quelle) | **JSON** (pretty, 4 Spaces, unescaped Unicode/Slashes) | Parse ca. 35–38× schneller als Symfony-YAML (gemessen, §3); typstabil ohne implizite YAML-Konvertierungen; keine Aliase/Tags; eindeutige Schlüssel-Abbildung |
| Laufzeit-Performance | **JSON direkt parsen** (Debug) + **kompilierter PHP-Cache** (Produktion) | Einmaliger Dateizugriff via Opcode-Cache wie heute; JSON-Parsing ist ohnehin < 0.1 ms pro Request (§8) |
| Granularität | **Hybrid**: Entity-Dateien für Schemata/PageFields/PageTypes, Section-Dateien für Users/ContentTypes/Layouts/Redirects/Rollen | Schlüssel-Sicherheit, Schreibmuster und Entitätsanzahl entscheiden je Datenart (§4) |
| `main.php` | **Bleibt** als schlanke Bootstrap-Datei (Bedingungen `$isProduction`, Secrets, Core-Schlüssel) | JSON kann keine Bedingungen/Ausdrücke abbilden (§5) |
| Schreibpfad Admin | Neue JSON-Stores ersetzen `PhpConfigEditor` | Kein textbasiertes Bracket-Scannen mehr, keine `require`-Ausführung von Config-Ausschnitten, atomares Schreiben pro Datei (§7) |
| Migration | CLI `admin:migrate-config` mit Dry-Run, Roundtrip-Verifikation, Backup | Bestehende Sites: `flatten()`-Gleichheit vor/nach als Abnahmekriterium (§10) |
| Abwärtskompatibilität | Loader liest JSON **und** (präzedenzbehaftet) alte `main.php`-Abschnitte bis 4.0 | Inkrementelle Migration pro Site, Rollback-fähig (§6, §10) |

Nicht-Ziel: Umbau der Plugin-Defaults (`plugins/*/config.php`,
`config/defaults.php`) und der Datensatz-Dateien (`site/data/*.json|*.yml`).
Beide bleiben, wie sie sind (§2.3).

---

## 1. Ist-Zustand

### 1.1 Inhalt von `website/site/config/main.php` (Referenz-Site)

Die Datei ist eine PHP-Datei mit `return [ ... ]`, enthält eine Variable
`$isProduction` (aus `$_SERVER['SERVER_NAME']`) und 294 Zeilen. Alle
Schlüssel werden in Anhang A klassifiziert. Grob:

- **Core/Bootstrap**: `language`, `locale`, `theme`, `fileExtensions`,
  `urls.origin`, `enabledPlugins`, `components.*`, `pages.*`.
- **Admin-verwaltet**: `redirects`, `plugins.admin.users`, `.pageFields`,
  `.layouts`, `.pageTypes`, `.contentTypes`, `.dataSchemas`.
- **Plugin-Konfiguration mit Secrets**: `plugins.admin.mail`,
  `plugins.contact.*` (SMTP, CSRF/Captcha-Secrets), `pages.preview.secret`.

Die Datei ist in Produktion gitignoriert (`/website/site/config/*.php` in
`.gitignore`, Ausnahme `*.dist.php`), weil sie Secrets enthält. Dadurch
werden auch die nicht-geheimen Schemata faktisch nicht versioniert und
laufen bei Deployments nur über das Kopieren der ganzen Site mit.

### 1.2 Lesepfad (Runtime)

`system/ContainerBuilder.php` baut `Config` bei jedem Request:

1. `config/defaults.php` via `load_php_config()` (mit Pfad-Prozessor:
   `APP_PATH`, `SITE_PATH`, `WEB_PATH`, `WEB_URL` werden rekursiv in
   String-Werten ersetzt).
2. `site/config/main.php` via `load_php_config()` (falls vorhanden,
   sonst `[]`), gleicher Prozessor.
3. Plugin-Configs via `PluginDiscovery` (Ergebnis wird ausserhalb des
   Debug-Modus als PHP-Cache unter `runtime/cache/system/plugins.php`
   zwischengespeichert, Fingerprint über Plugin-Quellen inkl.
   `config.php`-Hashes).
4. Zusammenführung:
   `$userConfig['plugins'] = array_replace_recursive($pluginConfigs, $userConfig['plugins'])`,
   danach `array_replace_recursive($defaultConfig, $userConfig)`.

Konsumenten der verwalteten Abschnitte aus diesem (Eager-)Snapshot:

- `AdminPlugin`: Benutzer für `Session` (`plugins.admin.users`;
  **einmalig beim Plugin-Init**, kein Nachlesen), Rollen
  (`plugins.admin.roles`, `defaultRole`), `FieldService` (PageFields,
  Layouts, DataSchemas, PageTypes aus `ManagedConfigService`, ContentTypes
  aus `Config`), Mail/Reset-Einstellungen.
- `ManagedConfigService` erhält Site-Einträge dagegen **frisch aus der
  Datei** (`DataSchemaService::sectionEntries()`), nicht aus `Config` —
  heute existieren also zwei leicht divergierende Lesewege (Snapshot vs.
  Neu-Lesen). Das Konzept vereinheitlicht das (§6.4).
- Core-Middleware `RedirectMiddleware` liest `redirects` aus `Config`.

### 1.3 Schreibpfad (Admin)

Einziger Schreiber ist `plugins/admin/data/PhpConfigEditor.php`
(textbasiert, 406 Zeilen) mit zwei Konsumenten:

| Klasse | Geschriebene Abschnitte |
|---|---|
| `DataSchemaService` | `plugins.admin.users` (save/update/remove/Passwort-Hash), `.pageFields`, `.layouts`, `.pageTypes`, `.contentTypes`, `.dataSchemas` (save/update/rename/remove) |
| `RedirectsService` | Root-Schlüssel `redirects` (Rewrite der ganzen Map inkl. Ketten-Kollaps) |

Darüber hängen alle Controller (`PageFieldsController`,
`LayoutsController`, `PageTypesController`, `ContentTypesController`,
`UserController`, `DataschemasController`) und die CLI-Befehle
(`admin:create-user`, `admin:reset-password`, `admin:list-users`,
`admin:doctor` via `AdminCommandTrait`).

Verhalten des Editors heute:

- Findet Array-Abschnitte per Regex + Klammer-Tiefen-Scan
  (überspringt Strings/Kommentare), ersetzt/fügt ein/entfernt Einträge,
  rendert Werte mit `var_export`, lässt den Rest der Datei byte-genau.
- Beim Lesen eines Abschnitts (`sectionEntries`, `schemaFor`,
  `RedirectsService::entries`) wird der Literal-Ausschnitt in eine
  Temp-Datei geschrieben und per `require` ausgeführt (Code-Ausführung
  des Ausschnitts in jedem Lesevorgang, OpCache-Problem umgangen).
- Schreiben: Backup der Vorgängerversion (letzte 5) nach
  `site/runtime/admin-backups/config/`, Temp-Datei im selben Verzeichnis,
  `rename`, Rechte erhalten, `opcache_invalidate`.
- Bekannte Schwächen (dokumentiert in `AdminPlugin.md` §12): fragil bei
  exotischer Formatierung (z. B. `array()`-Syntax, verschachtelte
  Strings mit Klammern in Randfällen, Bedingungs-Ausdrücke in verwalteten
  Abschnitten brechen das Modell), kein Schutz vor konkurrierenden
  Schreibvorgängen (Last-Save-Wins), Ein-Schreibvorgang berührt immer die
  ganze Datei (Git-Konflikte, Backup-Rauschen).

### 1.4 Umgebungslogik und Secrets in der Referenz-Datei

- `$isProduction`-Ternaries (8 Stellen): `urls.origin`,
  `components.fileLogger.level`, `components.flatFilePagePersistence.cache`,
  `components.pageRendererMiddleware.cache`, `components.twigRenderer.debug`
  (und `.cache` in `main.dist.php`), `plugins.search.useCache`.
- Platzhalter-Secrets in der versionierten Vorlage `main.dist.php`,
  die CI per `sed` ersetzt und dann nach `main.php` kopiert
  (`.github/workflows/cicd.yml`): Admin-Passwort-Hash, Contact
  SMTP-Host/Benutzer/Passwort/Empfänger, CSRF-/Captcha-Secret,
  Preview-Secret. Lokal erzeugt `tests/website.suite.yml` die Datei
  analog aus der Vorlage.

### 1.5 Tests und Fixtures heute

- Unit: `AdminDataSchemaServiceTest` (Temp-Site mit `config/main.php`,
  Assertions u. a. auf Erhalt der `$isProduction`-Zeile und Byte-Stabilität
  unberührter Teile), `AdminRedirectsServiceTest`,
  `AdminPasswordResetServiceTest`, `AdminCommandsTest`,
  `AdminConfigTest` (prüft `main.dist.php`).
- Acceptance: `AdminCest` mutiert die Fixture-Site und stellt
  `main.php` pro Test wieder her; Assertions lesen `require main.php`.
- 11 Fixture-Sites mit eigenen `config/main.php`/`main.php` (Integration),
  minimal (Sprache, Komponenten, `enabledPlugins`).
- `composer.json` führt `symfony/yaml ^7.4` bereits als Core-Abhängigkeit
  (für Datensatz-Dateien und Front Matter), `ext-json` ist Pflicht.

---

## 2. Ziele, Nicht-Ziele, Prinzipien

### 2.1 Ziele

1. **Eine Entität = eine Wahrheit.** Jeder verwaltete Eintrag (Schema,
   Page Field, Page Type …) hat genau eine Quelle; kein
   Read-Modify-Write der Gesamtdatei mehr.
2. **Keine Code-Ausführung für Daten.** Verwaltete Daten werden geparst,
   nicht inkludiert. (`main.php` bleibt vertrauenswürdiger Code des
   Deployer-Entwicklers/Site-Betreibers; neu ist nur, dass die
   Admin-Schreibpfade keine PHP-Datei mehr anfassen.)
3. **Atomar und sicher schreiben**: Temp-Datei im Zielverzeichnis +
   `rename`, Backup der Vorgängerversion, definierte Rechte, Locking bei
   Read-Modify-Write auf Section-Dateien.
4. **Git-freundlich**: Schema-Dateien sind versionierbar (keine Secrets),
   Diffs pro Entität, Merge-Konflikte nur noch innerhalb einer Entität
   bzw. kleinen Section-Datei.
5. **Leistung**: Auf Frontend-Requests kein spürbarer Zusatzaufwand;
   Admin-Listen mit vielen Datendateien werden schneller (Schema pro
   Datei statt `require` des Gesamtabschnitts, §8).
6. **Klare Fehlerbilder**: Kaputte oder fehlende Dateien erzeugen
   lokalisierte Meldungen (Dateipfad), `admin:doctor` meldet alles.
7. **Inkrementelle Migration** bestehender Sites ohne Downtime und mit
   Verifikation (`flatten()`-Gleichheit).

### 2.2 Prinzipien

- **Trennung nach Schreibeigentum**: Was die Admin-UI schreibt, gehört in
  JSON-Dateien. Was nur Entwickler-Deployer pflegen
  (Bootstrap, Secrets, Umgebungslogik), bleibt in PHP.
- **Bestehende Validierung bleibt**: `FieldService`-Normalisierung,
  `UserService::user()`, `RoleService::normalize()`,
  `PageTypeService`, `ContentTypeService`, `LayoutService` und die
  Controller-Prüfungen ändern sich nicht. Die Stores führen nur
  strukturelle Prüfungen (Parse, Top-Level-Typ, Schlüssel-Regex) aus.
  Keine zweite, strengere Validierungsebene im Loader.
- **Identische `Config`-Form**: Die Laufzeit baut weiterhin dieselbe
  verschachtelte Array-Struktur (`plugins.admin.dataSchemas.<name>.config`
  usw.). Alle bestehenden Konsumenten (Twig `config.…`, Plugins,
  `FieldService`) bleiben unverändert funktionsfähig.
- **Ein Format, kein Format-Mix pro Datenart**: Anders als bei
  Datensatz-Dateien (dort erlaubt der DataRepository-Adapter JSON oder
  YAML) gibt es für die verwalteten Config-Daten genau ein Quellformat.
  Format-Verhandlung pro Datei (`mismatchedFiles`-Problem der
  Datensatz-Seite) entsteht nicht erst.

### 2.3 Nicht-Ziele

- Kein Wechsel der Plugin-Defaults (`plugins/*/config.php`,
  `config/defaults.php`): Diese sind Code der Paket-Autoren, werden von
  `PluginDiscovery` bereits gecacht und von `ManagedConfigService` per
  Site-Datei überschrieben. Ein JSON-Wechsel dort wäre ein Breaking
  Change für alle Plugin-Autoren ohne Nutzen.
- Kein Wechsel der Datensatz-Dateien `site/data/*` (Adapter JSON/YAML
  bleibt). Schemata beschreiben sie nur noch per Datei-Nachbarschaft im
  Config-Bereich (§4).
- Keine generelle Settings-Oberfläche im Admin (weiterhin nur die
  bestehenden Module). Keine DB/SQlite-Einführung.
- Keine Änderung von Routen, Berechtigungen (`RoleService::
  ROUTE_PERMISSIONS`), CSRF- oder Readonly-Verhalten.
- Keine Umwandlung der Core-Schlüssel (`language`, `theme`,
  `components.*` …) in JSON in diesem Schritt (§5 begründet die Ausnahme;
  ein späterer Schritt ist möglich, s. §15).

---

## 3. Entscheid: JSON statt YAML (mit Messung)

### 3.1 Messung (lokal reproduziert)

Methode: PHP 8.6 CLI (Homebrew), `opcache.enable_cli=1`, Symfony YAML 7.4.
Daten: reale Arrays aus `website/site/config/main.php`. Je Format 300
Parsings nach Warmup; JSON/Yaml aus String, PHP via `require` der
`var_export`-Datei. Skript-Ergebnisse:

| Datensatz | Grösse JSON pretty | YAML | PHP-Export | Parse-only JSON | Parse-only YAML | Verhältnis | Inkl. IO JSON | YAML | PHP-`require` |
|---|---|---|---|---|---|---|---|---|---|
| Gesamte `main.php` | 22.540 B | 10.808 B | 19.532 B | 0,035 ms | 1,334 ms | **38×** | 0,065 ms | 1,402 ms | 0,094 ms |
| `plugins.admin.dataSchemas` | 12.510 B | 6.139 B | 11.724 B | 0,025 ms | 0,870 ms | **35×** | 0,040 ms | 0,888 ms | 0,067 ms |
| `plugins.admin` gesamt | 16.135 B | 7.865 B | 14.641 B | 0,029 ms | 1,040 ms | **36×** | 0,045 ms | 1,059 ms | 0,077 ms |
| Defaults (pageFields+pageTypes) | 3.595 B | 2.003 B | 3.451 B | 0,007 ms | 0,259 ms | **36×** | 0,022 ms | 0,276 ms | 0,029 ms |

Einordnung und Caveats:

- Absolute Werte sind auf heutigen Site-Grössen klein. Der Unterschied
  (ca. 1,3 ms pro Voll-Parse) ist allein kein überzeugendes Argument —
  entscheidend ist, dass JSON-Parsing im C-Modul (`ext-json`) läuft,
  YAML dagegen ein PHP-Parser mit Tokenizer/Parser-Zustandsmaschine ist.
  Das Verhältnis bleibt auch auf PHP 8.3/FPM in dieser Grössenordnung,
  wächst aber unbedingt mit der Datenmenge und der Parse-Frequenz.
- `require` der PHP-Datei ist mit OpCache ähnlich schnell wie JSON —
  deshalb ist «PHP als Quellformat» aus Performance-Sicht nicht zu
  schlagen, scheitert aber an Schreibsicherheit und Modell (§3.3).
- Kompaktes JSON (7.612 B) ist kleiner als YAML, aber für Menschen und
  Git-Diffs ungeeignet; die Pretty-Variante ist der Massstab.

### 3.2 Semantische Sicherheit (der eigentliche Entscheid)

Gemessen am selben Setup:

- **Typtreue**: JSON (`true`, `0.5`, `"2026-01-01"`) ist explizit.
  Handschriftliches YAML konvertiert still: `e: 2026-01-01` wurde zu
  `int 1767225600` (Timestamp!), `c: true` zu `bool`, `f: 1.0` zu
  `float(1)`. Symfony **Dumper** quoted diese Fälle korrekt
  (`'on': 'on'`, `'2026-01-01'`), also sind maschinengeschriebene
  YAML-Dateien roundtrip-stabil (im Test: Gesamtkonfig `===`). Das
  Risiko liegt in Hand-Edits — und genau die sollen die Dateien
  unterstützen. Betroffene echte Werte in dieser Konfig:
  `pattern: '[A-Z]{2}-[0-9]{4}'` (YAML-Flow-Zeichen, muss gequoted sein),
  Passwort-Hashes (`$2y$10$…`, führendes Sonderzeichen),
  Datum-ähnliche Defaults, Schlüssel `''` (leeres Segment),
  `text/html`, `default.twig`, bool-artige Options-Schlüssel (`on`,
  `yes`, `true` als Items eines Auswahlfelds sind legitime Feldwerte).
- **Alias-Angriffsfläche**: YAML-Aliase (`&x`/`*x`) werden vom Parser
  expandiert (`billion laughs`-Muster) — im Test bestätigt.
  Symfony weist Custom-Tags (`!!php/object`) zu Recht ab, aber schon die
  Alias-Expansion ist ein vermeidbares Risiko bei hand-/fremdeditierten
  Dateien. JSON hat keine Aliase, keine Tags; Tiefen- und
  Fehlerverhalten sind trivial begrenzbar (`JSON_THROW_ON_ERROR`,
  Depth 512).
- **Schlüssel-Abbildung**: Leere Strings, `/`, `.` in Schlüsseln sind in
  JSON unproblematisch. In YAML erfordern sie teilweise Quoting;
  Dumper/Parser einigen sich zwar, die Fehlertexte bei Hand-Edits
  (fehlendes Quote, Einrückung!) sind dafür umso kryptischer.
  **Einrückungs-Sensitivität** ist der häufigste Hand-Edit-Fehler in
  YAML; JSON-Fehler (fehlendes Komma/Klammer) sind lokaler und von
  Editoren sofort sichtbar.
- **Kommentare**: Der einzige echte YAML-Vorteil. In verwalteten Dateien
  ist er entbehrlich: Die Dateien werden primär von der Admin-UI
  geschrieben; Dokumentation der Feldtypen existiert in der
  Feldtypen-Referenz (`/admin/fieldtypes`) und in README/Abschnitt 12
  dieses Dokuments. Ein `_comment`-Schlüssel in JSON würde mit
  Field-Normalisierung kollidieren (ein Feld könnte so heissen) und wird
  deshalb **nicht** eingeführt. JSONC/Trailing-Kommas werden verworfen:
  `json_decode` kann sie nicht, ein Vorparser wäre eigene
  Fehlerfläche.
- **Konsistenz im Projekt**: `DataService::encode()` schreibt
  Datensatz-JSON bereits mit `JSON_PRETTY_PRINT |
  JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`. Dieselben Flags für
  Config-Dateien halten das Verhalten einheitlich (plus
  `JSON_PRESERVE_ZERO_FRACTION`, §7.3).

### 3.3 Verworfene Formate

| Alternative | Verworfene Begründung |
|---|---|
| YAML als Quelle | 35–38× langsamerer Parse; stille Typ-Konvertierungen bei Hand-Edits (Datum→Timestamp gemessen); Alias-Expansion; Einrückungsfehler. Vorteile (Kommentare, Kürze) wiegen das nicht auf, weil Schreibpfad volatil ist. |
| PHP-Array-Dateien pro Entität (`return [...]`) | Schnellster Parse mit OpCache, Kommentare möglich — aber: Parsing = Code-Ausführung, Schreibpfad bräuchte weiterhin `var_export`-Renderung (sicher machbar), aber jede Hand-Edit-Datei ist ausführbarer Code einer niedrigeren Vertrauensstufe als `main.php`. Als **kompilierter Cache** (§8) jedoch ideal. |
| Eine `config.json` für alles | Behebt `PhpConfigEditor`, behält aber Monolith-Nachteile (jeder Schreibvorgang schreibt alles, Git-Konflikte über alle Bereiche). Nur der minimale Fallback, falls Entity-Granularität scheitert (§15). |
| SQLite/DB | Betriebsaufwand, Backup-/Git-Modell des Flat-File-CMS bricht, keine Diffbarkeit. |

**Folgeentscheid**: JSON ist das **Quellformat** der verwalteten Daten.
Die Laufzeit darf daraus einen kompilierten PHP-Cache erzeugen (§8);
das Quellformat bleibt davon unberührt austauschbar geprüft.

---

## 4. Zielstruktur und Granularität

### 4.1 Verzeichnis

```
site/config/
  main.php                  # schlank: Bootstrap/Core + Secrets (§5)
  main.dist.php             # versionierte Vorlage (ohne Secrets, Platzhalter)
  data/                     # NEU: verwaltete Daten (JSON)
    schemas/
      demo.json             # -> plugins.admin.dataSchemas.demo.config
      menu.json
      …
    page-fields/
      image.json            # -> plugins.admin.pageFields.image
      teaser_text.json
    page-types/
      page.json             # -> plugins.admin.pageTypes.page
      event.json
    layouts.json            # -> plugins.admin.layouts (Section-Datei)
    content-types.json      # -> plugins.admin.contentTypes (Section-Datei)
    users.json              # -> plugins.admin.users (Section-Datei, 0600, gitignored)
    users.dist.json         # Vorlage für users.json (Platzhalter-Hashes)
    roles.json              # -> plugins.admin.roles (Section-Datei)
    redirects.json          # -> redirects (Section-Datei)
```

Begründung des Namens `data/`: Pfad-Konvention des Projekts ist englisch
(`paths.data` = `SITE_PATH/data`). Die Verwechslung mit Datensatz-Dateien
ist durch die Präfixe geklärt: `site/data/<name>.json` sind
**Datensätze**, `site/config/data/schemas/<name>.json` ist das **Schema**
dazu. Alternative `managed/` wäre gleichwertig; `data/` ist kürzer und
passt zu `DataSchemaService`/`DataService`-Terminologie.

Der Pfad ist fixiert (`@site/config/data/`, analog zu den heute fixierten
Runtime-Pfaden in `PhpConfigEditor`/`TrashService`). Kein neuer
Konfigurations-Schlüssel in v1 (YAGNI); eine spätere
`paths.configData`-Option ist kompatibel nachrüstbar.

### 4.2 Granularitäts-Regel und Zuordnung pro Datenart

Entity-Datei, wenn **alle** drei Kriterien erfüllt sind:
(a) der Schlüssel ist per bestehender Validierung dateisystem-sicher,
(b) die Schreiboperationen sind pro Entität (create/update/delete/rename
einer Entität), (c) die Anzahl kann wachsen (Schemata) oder Entfernen
einer Site-Ausprägung (= Datei löschen) soll die Default-Wirkung
wiederherstellen.

| Datenart | Ziel | Granularität | Schlüssel-Sicherheit / Begründung |
|---|---|---|---|
| `dataSchemas.<name>.config` | `data/schemas/<name>.json` | Entity | Name per Regex `^[a-z0-9][a-z0-9_-]*$` erzwungen (Controller + `DataService::isValidName`). 1:1 zum Datensatz `<name>`. `schemaFor()` lädt genau eine Datei. Umbenennen = `rename()` der Datei. |
| `pageFields.<key>` | `data/page-fields/<key>.json` | Entity | Key-Regex `^[a-z][a-z0-9_]*$` (Service + Form). Nur Site-Einträge liegen als Dateien; Core-Defaults kommen aus Plugin-Config. Löschen der Datei eines Core-Keys stellt den Plugin-Default wieder her (heutige Semantik von `removeSectionEntry`). |
| `pageTypes.<value>` | `data/page-types/<value>.json` | Entity | Value-Regex `^[a-z][a-z0-9_-]*$` (`PageTypeService`). Definition ist atomar (ersetzt Default ganz) — Datei = Definition. |
| `layouts.<file>` | `data/layouts.json` | **Section** | Schlüssel sind Layout-Dateinamen (`default.twig`, Regex aus `LayoutService`: `[A-Za-z0-9_-]+\.<ext>`). Zwar als Dateiname nutzbar (`default.twig.json`), aber: wenige Einträge, Operationen sind Listenpflege, und das Layout gehört konzeptionell zum Theme. Eine Section-Datei vermeidet Doppelpunkt-Verwechslung mit den echten Theme-Dateien. Segmente mit leerem Schlüssel (`''`) sind in JSON unproblematisch. |
| `contentTypes.<mime>` | `data/content-types.json` | **Section** | MIME-Schlüssel enthalten `/` (Regex `^[a-z][a-z0-9!#$&^_.+-]*/…$`). Jeder Dateiname bräuchte eine reversible Kodierung (z. B. `%2F`) mit Kollisions- und Sortier-Nachteilen. Wenige Einträge, Listenoperationen. |
| `users.<name>` | `data/users.json` | **Section** | Credentials: Datei ist 0600 und gitignored; die committete `users.dist.json` dient als Vorlage, Deployments ersetzen die Platzhalter-Hashes. Section statt Entity, weil Hashes und Profile gemeinsam pro Konto geschrieben werden und Login den Gesamtbestand braucht. |
| `roles.<name>` | `data/roles.json` | **Section** | Rollennamen-Regex wie Benutzer (`RoleService::normalize`); wenige Einträge; wird nur beim Boot gelesen. |
| `redirects` | `data/redirects.json` | **Section** | Schlüssel sind Routen mit `/` (dateifeindlich); `RedirectsService` kollabiert Ketten und schreibt die ganze Map — ein atomarer Rewrite ist die korrekte Operation. Nutzerprofil: `RedirectMiddleware` liest die Map pro Request komplett. |

### 4.3 Dateiinhalte im Einzelnen

Alle Dateien: UTF-8, Schluss-Newline, Pretty-Print. Beispiele aus der
Referenz-Site (verkürzt):

**`data/schemas/demo.json`** — Inhalt ist exakt der bisherige
`config`-Wert (Feld-Map), ohne `{"config": …}`-Wrapper. Der Loader setzt
den Wrapper für die `Config`-Form wieder zu (§6). Umbenennen eines
Schemas ändert nur den Dateinamen, nie den Inhalt.

```json
{
    "name": { "label": "Name", "type": "text", "placeholder": "e.g. Spring campaign" },
    "price": { "label": "Price", "type": "number", "min": 0, "max": 1000, "step": 0.5 },
    "state": {
        "label": "State",
        "type": "togglegroup",
        "items": { "active": "Active", "inactive": "Inactive", "archived": "Archived" }
    },
    "links": { "label": "Links", "type": "matrix", "config": { "label": { "type": "text" }, "url": { "type": "url" } } }
}
```

**`data/page-fields/image.json`** — die Definition direkt:

```json
{ "label": "Image", "type": "mediaimage", "group": "Media" }
```

**`data/page-types/page.json`** — Definition inkl. `fields`-Liste
(listeninterne Reihenfolge bleibt erhalten):

```json
{
    "label": "Page",
    "fields": ["menu_title", "excerpt", "status", "image"]
}
```

**`data/layouts.json`** — Map Layout-Datei → Segmente:

```json
{
    "default.twig": { "segments": { "": "Content", "sidebar": "Sidebar" } },
    "doc.twig": { "segments": { "": "Content" } }
}
```

**`data/content-types.json`** — Map MIME → Label:

```json
{ "application/pdf": { "label": "PDF" } }
```

**`data/users.json`** — Map Benutzer → Profil (kanonisch Vollform;
Legacy-Skalar `"admin": "$2y$…"` bleibt lesbar, wird beim Schreiben
der betroffenen Entität zur Vollform normalisiert):

```json
{
    "admin": {
        "password": "$2y$10$…",
        "language": "de",
        "firstName": "Thomas",
        "lastName": "Breuss",
        "avatar": "",
        "email": "me+admin@tebe.ch",
        "role": "admin",
        "readOnly": false
    }
}
```

**`data/roles.json`** — reine Rollen-Map (Form wie heute
`plugins.admin.roles`); `defaultRole` bleibt Skalar in `main.php`
(analog zu anderen Admin-Skalaren wie `sessionTimeout`).

**`data/redirects.json`** — Map Route → Ziel (String) oder
`[Ziel, Status]` (Array) exakt wie heute:

```json
{
    "doc/plugins/assets/screenshots/dashboard.png": "media/admin/dashboard.png",
    "old/page": ["new/page", 301]
}
```

**Leere Abschnitte**: Entity-Verzeichnisse ohne Dateien = leerer
Abschnitt (heute `[]` in `main.php`). Section-Dateien werden nur
angelegt, wenn es Einträge gibt; eine leere Section-Datei enthält `{}`.
PHP-`[]` ist nach `json_decode(..., true)` von `{}` nicht unterscheidbar —
semantisch identisch, kein Sonderfall nötig (ausser der Encoder muss für
Maps `{}` statt `[]` schreiben, §7.3).

### 4.4 Ordnungsregeln

- **Entity-Schlüssel**: Reihenfolge in der assemblierten `Config` =
  lexikographisch nach Dateiname (Byte-Sortierung, `SORT_STRING`).
  Das ist eine sichtbare Änderung gegenüber der Einfüge-Reihenfolge in
  `main.php`, aber deterministisch auf allen Systemen und für alle
  betroffenen Listen (Schemata, Page Fields, Page Types) unkritisch —
  die Admin-Listen sortieren heute bereits (`ksort` in
  `DataschemasController`, Gruppen-/Listenbildung in `FieldService`).
- **Innerhalb einer Datei** bleibt die PHP-Array-Reihenfolge erhalten
  (`json_decode` mit `true` bewahrt die Reihenfolge; Encoder behält
  sie). Insbesondere `fields`-Listen in Page Types, `items`-Maps,
  Segmente.
- **Section-Dateien**: Reihenfolge = Dateireihenfolge (Encoder schreibt
  die PHP-Reihenfolge). Beim einmaligen Migrieren wird die
  `main.php`-Reihenfolge übernommen.

---

## 5. Was in `main.php` bleibt (Bootstrap) und Warum

JSON kann keine Ausdrücke abbilden. In der Referenz-Datei steckt
Logik in Kern-Schlüsseln (s. o.). Deshalb:

- **`main.php` (schlank, PHP) behält**: `language`, `locale`, `charset`,
  `theme`, `themeParent`, `paths.*`, `urls.*` (inkl. `$isProduction`-
  Bedingung), `fileExtensions.*`, `enabledPlugins`, `components.*`,
  `pages.timezone`, alle `plugins.admin.*`-Skalare (`language`,
  `sessionTimeout`, Login-/Reset-Limits, `frontendBar`, `showRawData`,
  `trashRetentionDays`, `backupKeep`, `media*`, `defaultRole`,
  `mail.*`), `plugins.contact.*`, `plugins.search.*`, sowie alle
  Secrets (`pages.preview.secret`, Contact-CSRF/Captcha/SMTP,
  Admin-Mail-SMTP-Passwort).
- **Entfernt werden** (nur wenn JSON-Quelle existiert, §6.3):
  `redirects`, `plugins.admin.users`, `.pageFields`, `.layouts`,
  `.pageTypes`, `.contentTypes`, `.dataSchemas`, `.roles`.

Damit schrumpft die Referenz-`main.php` von 294 auf ca. 80 Zeilen,
behält aber die erprobten Umschalter wie `$isProduction`. Die Bedingung
`$_SERVER['SERVER_NAME']` bleibt unverändert (CLI-Kontext: nicht
gesetzt → Dev-Verhalten, heutiges Verhalten). Optional dokumentiert
eine Konstante/`HERBIE_ENV`, ändert aber nichts am Modell.

**Umgebungs-Platzhalter in JSON** (einheitlich für alle String-Werte,
nach dem Parsen angewandt): `${env:NAME}` und `${env:NAME:-default}`
(z. B. `"origin": "${env:ORIGIN:-}"`, wenn ein JSON-Wert je umgebungs-
abhängig sein müsste). Bewusst nur String-Ersetzung innerhalb von
Strings, keine Typ-Konvertierung: bool/int-Umgebungsdaten gehören in
`main.php` (PHP kann casten) oder in den kompilierten Cache-Schritt.
Das ersetzt **nicht** `$isProduction`-Bedingungen in Kern-Schlüsseln,
die bleiben PHP.

**Secrets-Regel**: Kein Secret in versionierten Entity-Dateien.
Passwort-Hashes in `users.json` sind das einzige Credential-Material in
`data/` und ausschliesslich über `0600` und `.gitignore` geschützt
(§9). Alle anderen Secrets bleiben in der gitignorierten `main.php`
bzw. werden per CI/`sed` aus `main.dist.php` injiziert wie heute —
die Deploy-Pipeline für Secrets ändert sich für diese Schlüssel nicht.

---

## 6. Loader und Config-Assemblierung (Lesepfad)

### 6.1 Neue Verantwortlichkeiten (Core)

Vorgeschlagene Klassen (flache `system/`-Dateien mit `herbie`-Namespace
wie bestehend, Deptrac-konform, s. §11.1):

| Klasse | Aufgabe |
|---|---|
| `herbie\JsonConfigFile` (oder `system/JsonConfigFile.php`) | JSON lesen (`JSON_THROW_ON_ERROR`, BOM-tolerant), kanonisch schreiben (Flags §7.3), Prozessor-Anwendung (Pfad-Platzhalter + Env-Tokens auf String-Werte rekursiv). Wird in die Deptrac-Extension-API aufgenommen, damit das Admin-Plugin sie nutzen darf. |
| `herbie\SiteConfigDataLoader` | Assembliert die verwalteten Abschnitte aus `site/config/data/` und Legacy-`main.php` zu den Arrays für `Config` (§6.2, §6.3), inkl. Kompilier-Cache (§8.2). |

`ContainerBuilder` ruft den Loader im bestehenden `Config`-Closure
auf; die übrige Zusammenführung (Defaults → Plugin → User) und der
Pfad-Prozessor für PHP-Quellen bleiben unverändert.

### 6.2 Ladealgorithmus (in Reihenfolge)

1. Defaults (`config/defaults.php`) wie heute.
2. **Site-Daten (JSON)** laden (falls `site/config/data/` existiert):
   Entity-Verzeichnisse einscannen, Section-Dateien lesen,
   Env-Tokens + Pfad-Platzhalter auf Werte anwenden.
3. **Slim-`main.php`** laden (falls vorhanden) wie heute.
4. Präzedenz pro verwaltetem Abschnitt (§6.3) anwenden: JSON-Quelle
   schlägt den `main.php`-Teilabschnitt für diesen Abschnitt.
5. Plugin-Configs und Merge wie heute (`PluginDiscovery`-Cache
   unverändert); danach ist die `Config` identisch geformt wie bisher.

Ergebnis ist bitgenau die heutige Struktur: z. B.
`plugins.admin.dataSchemas.<name> = ['config' => <Dateiinhalt>]`,
`redirects` bleibt Root-Schlüssel.

### 6.3 Präzedenz und Legacy-Union (Übergangsregel bis 4.0)

Gültig ab Einführung und bis zur Entfernung in 4.0 (§10, Phase 4):

- JSON-Quelle existiert für einen Abschnitt (Entity-Verzeichnis mit
  ≥ 1 gültigen Datei **oder** Section-Datei vorhanden) ⇒
  Abschnitt kommt vollständig aus JSON; ein gleichnamiger
  `main.php`-Teilabschnitt wird ignoriert und im `admin:doctor` als
  „shadowed“ gewarnt (mit Zeilenhinweis auf Aufräumen).
- Keine JSON-Quelle ⇒ `main.php`-Teilabschnitt gilt unverändert
  (installierte Bestands-Sites ohne Migration funktionieren weiter).
- **Beim ersten Admin-Schreibvorgang** auf einen Abschnitt wird der
  gesamte (aus Legacy gelesene) Abschnitt einmalig nach JSON
  übernommen (Seed-on-Write, §7.4), bevor die Änderung angewendet wird.
  Danach gilt Regel 1. Dadurch kann kein bereits gelöschter Eintrag aus
  `main.php` „auferstehen“ (Tombstone-Problem wird vermieden).

### 6.4 Vereinheitlichung der Lesewege

- `ManagedConfigService` (defaults vs. site) bekommt Site-Einträge
  künftig aus den Stores (§7), nicht mehr per `sectionEntries()`
  (kein `require` mehr).
- `FieldService` und `Session` werden in Phase 1 weiterhin aus dem
  `Config`-Snapshot gespeist (Verhaltens-Parität). In Phase 2/3 darf
  `FieldService` optional auf Store-Lookups (`schemaFor` pro
  Datendatei) umgestellt werden — die APIs existieren bereits; das ist
  eine interne Optimierung ohne Verhaltensänderung (§8.3).
- Der Loader ist die **einzige** Stelle, die JSON-Dateien für `Config`
  liest. Stores sind für Admin-Schreib-/Detail-Lesezugriffe zuständig;
  beide teilen `JsonConfigFile` (kein dritter Parser-Pfad).

### 6.5 Fehlerfälle beim Laden (Matrix)

| Fall | Verhalten (Produktion) | Debug (`Application::isDebug()`) | Doctor |
|---|---|---|---|
| Verzeichnis/Datei fehlt | Leerer Abschnitt (wie heute fehlende `main.php`-Abschnitte: `sectionEntries` liefert `[]`) | dto. | OK (Hinweis nur bei `users` leer) |
| Datei leer/nur Whitespace | Leerer Abschnitt | dto. | WARN |
| UTF-8-BOM | Wird gestrippt, normal gelesen | dto. | — |
| Ungültiges JSON (Syntax) | Abschnitt = `[]` (Frontend bleibt erreichbar), Fehler wird geloggt (`error_log`, da Logger aus Config-Prozess noch nicht verfügbar ist) | **Exception sichtbar** mit Dateipfad + JSON-Fehlerposition | ERROR mit Datei und Meldung |
| Top-Level ist Liste/Skalar statt Objekt (Maps) | Wie Syntaxfehler behandelt | Exception | ERROR |
| Entity-Datei mit ungültigem Dateinamen (Regex-Verstoss, Grossschreibung, versteckte Dateien, Temp-Dateien `.*`, `*.lock`, Unterverzeichnisse) | Wird ignoriert (nicht geladen) | dto. | WARN mit Dateiname |
| Doppelte JSON-Schlüssel in einer Datei | `json_decode` gewinnt „letzter Wert“ (PHP-Verhalten, nicht unterdrückbar ohne eigenen Parser). Schreiben durch die UI verhindert Duplikate konstruktionsbedingt. | dto. | WARN nur falls ein optionaler Lint-Lauf sie erkennt (nicht in v1 erzwungen) |
| Benutzer-Datei unlesbar / falsch beschaffen | `users` = `[]` → niemand kann sich einloggen (fail-closed); Nutzer-Validierung (`UserService::user`) filtert ungültige Einzelprofile wie heute | Exception sichtbar | ERROR |
| Datei überproportional (Richtwert > 1 MB pro Datei) | Wird gelesen (kein stilles Abschneiden) | dto. | WARN (Grössenhinweis) |

Wichtig: Fehler in Schemata/Registries dürfen die öffentliche Site
nicht lahmlegen (sie werden nur im Admin gebraucht). Nur ungültige
Benutzer-Rollen-Konfiguration bleibt — wie heute über
`RoleService::normalize()` — ein harter Fehler (Konfigurationsfehler
des Betreibers, kein Dateiformat-Fehler).

### 6.6 Kompatibilität der Array-Formen (Gleichheit vor/nach)

Folgende Formen müssen nach der Migration **exakt** (inkl. Typen:
int/float-`step`, bool-`enabled`, Leere-Maps) reproduziert werden,
abgesichert per Golden-Test (§10 Phase 0):

- Scala-User: `'admin' => '$2y$…'` (String) bleibt String in der
  assemblierten Config bis zu einer UI-Aktualisierung der Entität
  (Normalisierung erst in `UserService::user()`).
- `layouts`: `''`-Segment-Schlüssel, `default.twig`-Schlüssel.
- Auswahl-Maps (`items`), Matrix-`config`, `fields`-Listen.
- `redirects`-Werte als String **und** als `[target, status]`-Array
  (Writer erhält Unbekanntes unverändert, §7.2).

---

## 7. Stores und Schreibpfad (Admin)

### 7.1 Neue Klassen im Admin-Plugin

In `plugins/admin/data/` (Namespace `herbie\plugins\admin\data`):

| Klasse | Verantwortung |
|---|---|
| `JsonEntityStore` | Verzeichnis-basiert: `all(): array<string,mixed>`, `get(key)`, `exists(key)`, `put(key, value)` (create-only oder update), `remove(key)`, `rename(old,new)`. Schlüssel-Regex pro Instanz (Schemata/PageFields/PageTypes). Dateiname = Schlüssel + `.json`. |
| `JsonSectionStore` | Datei-basiert (Map): `all()`, `get`, `put`, `replace`, `remove`, mit File-Locking für Read-Modify-Write (§7.5). Für `users`, `layouts`, `content-types`, `roles`, `redirects`. |
| `JsonFileWriter` | Gemeinsame Primitive: kanonisches Encodieren, Backup vorheriger Version (§7.6), atomares Schreiben (Temp im selben Verzeichnis + `rename` + Rechte), `rename`, `unlink` nach Backup. |

`DataSchemaService` und `RedirectsService` behalten ihre öffentlichen
APIs; nur ihre Internas wechseln von `PhpConfigEditor` auf die Stores.
Controller, CLI-Befehle und Templates bleiben (ausser Texten, §11.3)
unangetastet. `PhpConfigEditor` wird nach Abschluss der Übergangsphase
entfernt (§10 Phase 4); bis dahin dient er nur dem Migrationsbefehl
(§10.2) und wird als `@deprecated` markiert.

### 7.2 Abbildung: bestehende Methode → Store-Operation

| Bestehende Operation | Neuetintern |
|---|---|
| `sectionEntries('users'|'pageFields'|…)` (lesen) | `EntityStore::all()` bzw. `SectionStore::all()`; bei fehlender JSON-Quelle Legacy-Union (§6.3) |
| `saveUser/updateUser/removeUser/savePasswordHash` | `SectionStore(users)`: Lesen aller (für E-Mail-Eindeutigkeit + Letzter-Admin-Prüfung im Controller/Service unverändert), Schreiben der Map; bei Passwort-Hash nur Hash-Feld ersetzen, Rest der Map unverändert zurückschreiben (inkl. unbekannter Felder eines Profils — bisher via `replaceEntry` erhalten, jetzt via Map-Roundtrip erhalten) |
| `savePageField/updatePageField` | `EntityStore(page-fields)::put` (Existenzprüfung = Datei-/Schlüssel-Existenz) |
| `removePageField` (inkl. Referenz-Aufräumen in PageTypes) | EntityStore-`remove` **nach** dem Aktualisieren aller referenzierenden Page-Type-Dateien (§7.4) |
| `saveLayout/updateLayout/removeLayout` | `SectionStore(layouts)` |
| `savePageType/updatePageType/removePageType` | `EntityStore(page-types)` |
| `saveContentType/updateContentType/removeContentType` | `SectionStore(content-types)` |
| `save(schema)` | `EntityStore(schemas)::put(name, schema)` — Dateiinhalt ist die Feld-Map (§4.3) |
| `update(schema)` | `EntityStore(schemas)::replace(name, schema)` (existieren erforderlich) |
| `schemaFor(file)` | `EntityStore(schemas)::get(basename ohne Ext)` — **eine** Datei statt Abschnitts-Scan + `require` |
| `renameSchema(old,new)` | `EntityStore(schemas)::rename` (atomares `rename` der Schema-Datei) — die aufrufende Controller-Logik inkl. Rollback beim Datendatei-`rename` bleibt unverändert (§7.4) |
| `remove(schema)` | `EntityStore(schemas)::remove` (Backup + Unlink) |
| `schemas()` | `EntityStore(schemas)::all()` als `name => ['config' => …]` (für bestehende Konsumenten) |
| `orphans(fileNames)` | Entity-Schlüssel minus Datendatei-Basnames (heute per Regex+Scan; jetzt: Verzeichnisliste minus Datenliste, mit bestehender Namens-Regex gefiltert) |
| `RedirectsService::record(pairs)` | `SectionStore(redirects)`: Map lesen, Ketten-Kollaps unverändert, ganze Map atomar zurückschreiben; Bestandswerte (String/Tuple) bleiben durch Roundtrip erhalten |

### 7.3 Kanonisches Encoding

- `json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES |
  JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)`.
  `JSON_PRESERVE_ZERO_FRACTION` erhält `float`-Typen von z. B.
  `step: 1.0` (ohne Flag würde daraus `1` — `int`).
- Alle Maps werden als JSON-Objekte geschrieben: Leere Map ⇒ `{}`,
  nicht `[]` (Sonderfall im Writer: wenn der PHP-Wert als Map-Argument
  markiert ist und leer ist). Listen bleiben JSON-Arrays.
- Schluss-Newline. Kein BOM beim Schreiben.
- Reihenfolge der Schlüssel im Wert bleibt die PHP-Reihenfolge; die
  Stores/Service-Schicht konstruiert Werte in der heute üblichen
  Reihenfolge (`label`, `type`, `group`, `placeholder`, `hint`,
  Constraints, `items`/`config`), damit Diffs minimal bleiben.

### 7.4 Mehr-Dateien-Operationen und Reihenfolge

1. **Page Field entfernen**: Zuerst alle referenzierenden
   Page-Type-Dateien aktualisieren (Feld-Referenz entfernen, atomar pro
   Datei), **dann** die Field-Datei löschen. Scheitert ein Schritt,
   bleibt bestenfalls eine verwaiste Referenz — die
   `FieldService`-Normalisierung verwirft sie wie heute. (Heute:
   umgekehrte Reihenfolge mit gleichem Endzustand bei Fehlern.)
2. **Schema umbenennen** (Controller-Logik unverändert):
   Schema-Datei-`rename` zuerst (schlägt fehl, bevor die Datendatei
   bewegt wird); bewegt sich die Datendatei danach nicht, Schema-Datei
   zurückbenennen. Die heutigen Rollback-Zweige bleiben 1:1.
3. **Seed-on-Write bei Legacy-Union** (§6.3): Erster Schreibzugriff auf
   einen Abschnitt persistiert den vollständigen, aus `main.php`
   geladenen Abschnitt nach JSON (Entity-Dateien einzeln / Section-Datei
   einmalig), bevor die eigentliche Änderung läuft. Der `main.php`-
   Teilabschnitt wird danach ignoriert (Doctor-Warnung „shadowed“).
   Fehlschlägt das Seeding, wird nichts geändert (Fehlermeldung wie
   heute `siteConfigWriteFailed`).
4. **Benutzer/E-Mail**: Eindeutigkeitsprüfung und Letzter-Admin-Schutz
   laufen wie heute auf der gelesenen Gesamtmenge; das Schreiben der
   Section-Datei erfolgt unter Lock (§7.5) als ein atomarer Vorgang.

### 7.5 Concurrency und Locking

- PHP-FPM: ein Request pro Prozess; gleichzeitige Admin-Saves sind der
  dokumentierte Last-Save-Wins-Fall (bestehender Open Point). Neu ist
  nur, dass pro **Datei** nie ein halber Zustand sichtbar wird (Temp +
  `rename` im selben Dateisystem).
- **EntityStore `put` (create)** muss „existiert nicht“ atomar
  prüfen: exklusives Erstellen der Temp-Datei + `file_exists`-Prüfung
  unmittelbar vor `rename` ist nicht race-frei. Lösung: pro Entität
  ein Lockfile (`<key>.json.lock`) mit `flock(LOCK_EX)` um
  Prüfen+Schreiben (Blockieren ist zulässig; Lock wird bei Prozessende
  automatisch freigegeben). Gleiches Lockfile-Muster für
  SectionStores (ein Lockfile pro Section-Datei), nötig für
  Read-Modify-Write (Users-E-Mail, Redirects-Kollaps).
- Lockfiles werden per `.gitignore` ausgeschlossen (`*.lock` in
  `site/config/data/`) und vom Loader ignoriert (§6.5).
- Ohne Lock-Verfügbarkeit (FS ohne `flock`): Verhalten wie heute
  (unlocked RMW) statt Fehler — `flock` ist Best-Effort; wo es
  fehlschlägt, wird ohne Lock weitergemacht (dokumentiert).

### 7.6 Backups und Löschen

- Vor jedem Überschreiben/Löschen einer verwalteten Datei: Kopie der
  Vorgängerversion nach `site/runtime/admin-backups/config-data/…`
  (strukturiert wie `TrashService::backup($source, $group, $relative,
  $by, $keep)` mit `backupKeep` aus der Admin-Konfig, Default 5).
  `TrashService` wird wiederverwendet statt die
  `PhpConfigEditor`-Backup-Sonderlogik zu kopieren.
- Löschen einer Entity-Datei = Backup + `unlink` (kein Trash-Eintrag,
  da Schema-Einträge heute auch kommentarlos entfernt werden; Wieder-
  herstellen erfolgt per Backup-Kopie — im Doctor und in der Doku
  dokumentiert, keine neue Restore-Oberfläche in v1).
- Erstellen einer neuen Datei: kein Backup (nichts zu sichern),
  Verzeichnisse werden bei Bedarf angelegt (0755; `users.json` 0600).

### 7.7 Rechte

- Entity-/Section-Dateien: `0644` (oder Rechte der Vorgängerdatei
  erhalten, wie `PhpConfigEditor::writeFile`).
- `users.json`: `0600`, beim Erstellen wie beim Überschreiben.
- Verzeichnisse: `0755`. Der Web-Server-Benutzer muss `site/config/data/`
  lesen und schreiben können (Doctor prüft, §12).

---

## 8. Performance-Design

### 8.1 Ausgangslage pro Request

Heute inkludiert jeder Request `defaults.php`,
`main.php` und den `PluginDiscovery`-Cache (PHP, OpCache). Die
verwalteten Abschnitte kosten dort praktisch nur Array-Allokation.
 Neu darf der Lesepfad nicht schlechter werden: JSON-Parse der
Gesamtmenge liegt bei 0,03–0,04 ms (gemessen, §3.1) — vernachlässigbar,
aber Dateizugriffe (open/stat pro Datei) und ein allfälliger
Admin-freier Frontend-Request ohne Bedarf an Schemata sind die
eigentlichen Kosten.

### 8.2 Kompilierter Cache (Produktion)

Empfohlen wie bei `PluginDiscovery`:

- Assemblierte verwaltete Daten (alle Abschnitte als ein Array) werden
  nach `site/runtime/cache/system/site-config.php` als
  `<?php return …var_export…` kompiliert (Verzeichnis existiert über
  den `fileCache`-Pfad-Konvention bereits).
- Fingerprint: Liste aus Relativpfad + `mtime` + `size` jeder
  Quelldatei (inkl. `main.php` für Legacy-Abschnitte), im Cache mit
  abgelegt. Pro Request: Verzeichnis-Stat + Vergleich (billig,
  besonders bei 10–20 Dateien); bei Gleichheit `include` (OpCache),
  sonst neu assemblieren und Cache atomar ersetzen.
- **Debug-Modus** (`HERBIE_DEBUG`/`Application::isDebug()`): Cache
  wird umgangen (direktes JSON-Parse wie bei `PluginDiscovery` mit
  `null`-Cachepfad). Lokale Hand-Edits sind sofort wirksam.
- Schreibpfade der Stores invalidieren, indem sie die Cache-Datei
  löschen (nächster Request baut neu) oder den Fingerprint fortschreiben.
  Löschen ist simpler und race-sicher.
- Cache-Schreibfehler (Runtime nicht schreibbar): Direkt-Parse +
  einmaliges `error_log`; Site bleibt funktionsfähig.
- `Tools → Clear system cache` löscht den Cache mit (bestehende
  Aktion erweitern); Deploy-Doku vermerkt Cache-Leerung bei
  config-Only-Deploys ohne Dateizeit-Änderung (seltene Kollision
  `mtime`+`size` gleich — Fingerprint enthält zusätzlich `sha1`
  der kleinsten kritischen Datei `users.json`? Entscheid: **Nein**,
  Hash erfordert Lesen aller Dateien und hebt den Stat-Vorteil auf;
  stattdessen Deploy-Hinweis + Tools-Clear, analog zum heutigen
  Plugin-Cache-Verhalten).

### 8.3 Weitere Performance-Effekte

- **Admin-Datenliste**: `DataController` fragt pro Datendatei
  `schemaFor()` ab. Heute: pro Aufruf Abschnitts-Scan + Temp-`require`
  der **gesamten** `dataSchemas`. Künftig: eine Entity-Datei pro
  Datendatei (Parsen < 0,01 ms). Bei 50 Datendateien ist das der
  Unterschied zwischen 50 Vollparses und 50 Einzeldateien — der
  grösste Gewinn des Umbaus.
- **Admin-Listen** (PageFields/PageTypes): einmaliges
  Verzeichnis-Scan + Parsen der Site-Entity-Dateien (klein).
- **Frontend ohne Admin-Plugin**: Loader darf in Phase 2 die
  Admin-Abschnitte überspringen, wenn `admin` nicht in
  `enabledPlugins` steht (Bootstrap-Schlüssel werden zuerst aus
  `main.php` gelesen). In Phase 1 wird alles geladen (Parität; Kosten
  < 0,1 ms). Überspringen ändert `Config` für Theme-Zugriffe auf
  `plugins.admin.…` zu Default-Leerwerten — als Phase-2-Entscheid
  gesondert zu begründen/abzunehmen.
- **Redirects**: unverändert Eager-Read pro Request aus `Config`.

### 8.4 Akzeptanzmessung

- Vorher/Nachher-Benchmark der Referenz-Site (Script §3.1 wiederholen,
  zusätzlich PHP 8.3/FPM mit OpCache an/aus): Voll-Request-`Config`-
  Aufbau darf sich um höchstens 0,2 ms verschlechtern (Debug:
  JSON-Direktparse; Prod: Cache-`include`).
- Nicht in CI als harte Schwelle (Flaky), aber als einmaliger
  Migrations-Nachweis im PR dokumentieren.

---

## 9. Sicherheit

| Aspekt | Festlegung |
|---|---|
| Keine Code-Ausführung | Entity-/Section-Dateien werden ausschliesslich `json_decode` gelesen. Die heutigen Temp-`require`-Wege (`sectionEntries`, `schemaFor`, `entries`) entfallen mit den Stores. |
| `main.php` bleibt Code | Unverändert vertrauenswürdig (Betreiber). Neu: Admin-Schreibzugriffe erreichen sie nicht mehr — ein kompromittierter Editor-Account mit `dataschemas.*` kann keinen PHP-Code mehr schreiben. |
| Pfad-Traversal | Dateiname wird ausschliesslich aus bereits validierten Schlüsseln gebaut (Regexes §4.2). Stores validieren den Schlüssel **vor** jedem Pfadbau erneut (Defense-in-Depth, gleiche Regex wie die Services). ContentTypes/Routen ohne Dateisystem-Sicherheit kommen nie in Pfade (Section-Dateien). |
| Rechte | `users.json` 0600; übrige Dateien 0644; Verzeichnisse 0755. `site/` liegt ausserhalb des Web-Roots (`website/web/`) wie bisher — öffentlich erreichbar darf `config/` nie sein; Doctor prüft die Lage nicht (Systemvoraussetzung bleibt). |
| Secrets | Nur Passwort-Hashes in `users.json` (gitignored, 0600). Alle übrigen Secrets verbleiben in `main.php`/Env (§5). CI injiziert weiterhin nur schlanke `main.dist.php` (§10.3) plus einen neuen Schritt für `users.json`. |
| YAML-Risiken entfallen | Keine Alias-Expansion, keine Tags, kein Einrückungs-Parsing (§3.2). |
| CSRF/Berechtigungen | Unverändert: Jeder Store-Zugriff läuft über bestehende POST+CSRF-Controller bzw. CLI. Readonly-Accounts werden wie heute bereits im `AdminPlugin::handle()` vor Dispatch abgewiesen. |
| Git-Leck | `.gitignore`: `site/config/data/users.json` und `site/config/data/*.lock`. Zusätzliche `site/config/data/.gitignore` nicht nötig, wenn Root-`.gitignore` die Pfade abdeckt (für `website/`-Site im Repo); für fremde Sites liefert die Migrationshilfe ein Fragment bzw. die Doku listet die Zeilen (§10.3). Schemata sind bewusst commitbar. |

---

## 10. Migration bestehender Sites

### 10.1 Grundsatz

Die `Config` ist vor und nach der Migration **identisch** (`flatten()`-
Vergleich inkl. Typen, ausgenommen die dokumentierte Legacy-Skalar-
Normalisierung bei späterer UI-Aktualisierung, §6.6). Keine stillen
Änderungen an Werten; Änderungen nur an Ablageort und Reihenfolge der
Entity-Schlüssel (§4.4, die in allen betroffenen Listen folgenlos ist).

### 10.2 Befehl `admin:migrate-config` (Admin-Plugin, Console)

Verhalten:

1. **Snapshot**: Aktuell assemblierte `Config` laden (Loader), als
   Referenz behalten.
2. **Extraktion**: Pro verwaltetem Abschnitt die Werte aus dem
   Snapshot übernehmen. **Prüfung auf Nicht-Literale**: Der
   Migrationspfad arbeitet auf dem bereits ausgewerteten Array — im
   CLI-Kontext wäre `$isProduction` bereits zu `false` aufgelöst.
   Deshalb darf er nur Abschnitte migrieren, nachweislich frei von
   Ausdrücken. Nachweis per Token-Scan des Abschnitts-Literals in der
   Quelldatei (Wiederverwendung des Listen-Scanners aus
   `PhpConfigEditor`; erlaubt: Arrays, Strings, Zahlen, `true/false/null`;
   verboten: Variablen, Funktionsaufrufe, `::`, Ternaries ausserhalb von
   Strings). Fundstellen → Abschnitt wird übersprungen und im Bericht
   als „manuell zu migrieren“ aufgelistet.
3. **Schreiben**: Entity-Dateien einzeln (Inhalt = Wert, für Schemata
   ohne Wrapper), Section-Dateien als Map. Atomar wie §7, mit Backup
   in `site/runtime/admin-backups/config-migration-<Zeitstempel>/`
   inkl. Kopie der alten `main.php`.
4. **Verifikation**: Neu assemblierte `Config` (mit JSON, ohne die noch
   vorhandene `main.php`-Abschnitte — Loader-Präzedenz §6.3) per
   `flatten()` gegen den Snapshot vergleichen; bei Abweichung Abbruch
   mit Diff-Schlüsseln (JSON-Dateien bleiben liegen, `main.php`
   unverändert — Rollback = Verzeichnis löschen, §10.4).
5. **`--strip-main` (optional, erst nach erfolgreicher Verifikation)**:
   Verwaltete Abschnitte textuell aus `main.php` entfernen (Wieder-
   einsatz von `PhpConfigEditor::removeEntry` auf den drei Ebenen),
   sodass `$isProduction`, Kommentare und alle anderen Schlüssel
   byte-genau erhalten bleiben. Ergebnis ist die schlanke `main.php`
   (§5). Ohne `--strip-main` bleibt `main.php` unangetastet (JSON
   schattet ab, Doctor warnt) — der empfohlene, umkehrbare
   Zwischenschritt für Produktivsysteme.
6. **Dry-Run ist Default**: Ohne `--write` nur Bericht (geplante
   Dateien, übersprungene Abschnitte, Snapshot-Grösse). `--force`
   überschreibt vorhandene JSON-Dateien (vorher Backup).

Für den Befehl wird `PhpConfigEditor` vorläufig behalten und intern
markiert; er wird mit Phase 4 (§10.5) entfernt, sobald die duale
Leseunterstützung endet.

### 10.3 CI-/Deploy-Anpassungen

- `main.dist.php` wird schlank (§5): Platzhalter für
  Admin-Passwort-Hash **entfällt**; übrige Platzhalter (Preview-Secret,
  Contact-Secrets/SMTP) bleiben unverändert (sed-Schritte in
  `.github/workflows/cicd.yml` und `tests/website.suite.yml`
  unverändert für `main.php`).
- Neuer CI-Schritt: `users.json` aus dem Secret-Hash erzeugen, z. B.
  per CLI (neue Option `--password-hash` für `admin:create-user`, damit
  kein Klartext durch Prozesslisten geht) oder per `php -r` mit
  `json_encode`. Datei mit `0600` schreiben. Fehlendes Secret ⇒ wie
  heute Fallback: Zufallspasswort-Hash (bestehendes Verhalten im
  Publish-Job wird übernommen).
- `.gitignore`: `website/site/config/data/users.json`,
  `website/site/config/data/*.lock` (plus Doku für Fremd-Sites).
- Smoke-Test im Publish-Job unverändert; zusätzlich sollte der
  gebaute Site-Config-Cache (§8.2) im Deploy-Verzeichnis nicht
  mitkopiert werden (Runtime ist bereits ausgeschlossen).

### 10.4 Rollback

- Vor `--strip-main`: `site/config/data/` löschen ⇒ Loader fällt auf
  `main.php` zurück (§6.3). Ein-Schritt-Rollback.
- Nach `--strip-main`: Alte `main.php` aus dem Migrations-Backup
  (`runtime/admin-backups/config-migration-…/`) zurückkopieren und
  `site/config/data/` löschen. Script gibt den Backup-Pfad aus.
- Kompilierter Cache wird per Fingerprint ohnehin neu gebaut (§8.2).

### 10.5 Phasenplan mit Ausstiegskriterien

| Phase | Inhalt | Ausstiegskriterium |
|---|---|---|
| **0 — Baseline** | Golden-Test: `flatten()` der Referenz- und Fixture-Sites einfrieren; Benchmark-Script (§3.1) ablegen | Test läuft gegen heutigen Code grün |
| **1 — Loader (dual-read)** | `JsonConfigFile`, `SiteConfigDataLoader`, Präzedenz §6.3, Fehler-Matrix §6.5; Stores noch nicht im Schreibpfad. `Config` unverändert | Alle bestehenden Tests grün; Golden-Test mit JSON-Fixture-Site grün |
| **2 — Stores** | `JsonEntityStore`/`JsonSectionStore`/`JsonFileWriter`; `DataSchemaService`/`RedirectsService` intern umstellen; Seed-on-Write; Doctor/Messages; Unit-Tests neu | Admin-Acceptance grün (auf JSON-Assertions umgestellt); `PhpConfigEditor` nur noch Migrationspfad |
| **3 — Migration + Templates** | `admin:migrate-config`; schlanke `main.dist.php`; CI/`website.suite.yml`; Referenz-Site migrieren; Doku/CHANGELOG | CI + Website-Suite grün; migrierte Referenz-Site besteht Golden-Test |
| **4 — (4.0) Aufräumen** | Legacy-Abschnitte in `main.php` nicht mehr gelesen (Doctor-Fehler statt Warnung); `PhpConfigEditor` und duale Präzedenz entfernt; Kompilier-Cache bleibt | Breaking-Change im Changelog; Major-Version |

Jede Phase ist eigenständig releasbar (minor). Phase 4 ist ein
Major-Bump — die lange duale Übergangszeit ist bewusst in Kauf
genommen, um Bestands-Sites nicht zu brechen.

---

## 11. Code- und Dokumentänderungen im Einzelnen

### 11.1 Core

| Datei | Änderung |
|---|---|
| `system/JsonConfigFile.php` (**neu**) | Lesen/Schreiben (§7.3), Prozessor (Pfad-Platzhalter wie heute in `ContainerBuilder` + Env-Tokens §5). |
| `system/SiteConfigDataLoader.php` (**neu**) | Laden aller `data/`-Quellen, Legacy-Union/Präzedenz, Kompilier-Cache (§8.2). |
| `system/ContainerBuilder.php` | `Config`-Closure: nach `main.php` den Loader einbeziehen; Merge-Reihenfolge wie heute, Loader-Ergebnis als User-Teilabschnitte. |
| `system/functions.php` | `load_php_config` bleibt; optional `load_json_config()` als dünner Wrapper auf `JsonConfigFile` (falls Konsumenten es brauchen — bevorzugt Klassenweg). |
| `config/defaults.php` | Unverändert. |
| `composer.json` | Keine neue Abhängigkeit (`symfony/yaml` bleibt für Datensätze). |
| `deptrac.php` | `JsonConfigFile` (und ggf. Loader) in die Extension-API-Regex aufnehmen, damit Plugins sie nutzen dürfen; sonst Deptrac-Fehler im Admin-Schreibpfad. |

### 11.2 Admin-Plugin

| Datei | Änderung |
|---|---|
| `plugins/admin/data/DataSchemaService.php` | Internas auf Stores (§7.2); öffentliche API gleich. `sectionEntries` entfällt. |
| `plugins/admin/support/RedirectsService.php` | `SectionStore(redirects)` statt Editor; Kettenlogik unverändert. |
| `plugins/admin/data/JsonEntityStore.php` (**neu**), `JsonSectionStore.php` (**neu**), `JsonFileWriter.php` (**neu**) | §7.1–7.7. |
| `plugins/admin/data/PhpConfigEditor.php` | Bis Phase 4 nur noch für `admin:migrate-config --strip-main` + `findArray`-Tokenprüfung; `@deprecated`. Danach löschen. |
| `plugins/admin/tools/DoctorCommand.php` | Prüft neu: `config/data/` schreibbar (statt `main.php` schreibbar), `users.json` vorhanden/lesbar/Rechte-Hinweis, ungültige JSON-Dateien (ERROR), ignorierte Dateinamen (WARN), „shadowed“-Abschnitte in `main.php` (WARN), Kompilier-Cache-Status (INFO). Meldung „Site config is writable“ entfällt/ersetzt. |
| `plugins/admin/users/CreateUserCommand.php`, `ResetPasswordCommand.php`, `ListUsersCommand.php` | Hilfetexte auf `site/config/data/users.json`; neue Option `--password-hash` am Create-Befehl (CI, §10.3). |
| `plugins/admin/AdminPlugin.php` | Verdrahtung der Stores (Alias `@site/config/data/`); `ManagedConfigService` aus Stores gespeist; `FieldService`/`Session` in Phase 1 weiter aus `Config` (§6.4). |
| `plugins/admin/messages/{en,de,it,fr}.php` | Texte mit `site/config/main.php` ablösen (Inventar §11.4); neue Schlüssel für JSON-Fehler (z. B. `dataFileNotFound`, `dataFileWriteFailed`, `dataFileInvalid`); alte Schlüssel entfernen oder als Aliase behalten, falls Templates sie noch referenzieren — per Grep verifiziert. Schweizer Deutsch in `de.php` (`ss`). |
| `plugins/admin/README.md`, `plugins/admin/AdminPlugin.md` | Konfiguration aus PHP-Beispielen zu JSON-Dateien; §7 (Config writes) und Open Point „PhpConfigEditor fragility“ in §12 streichen/ersetzen. |

### 11.3 Templates

Reine Textstellen („… werden in site/config/main.php gespeichert“) in
den Hinweistexten der Module (PageFields, Layouts, PageTypes,
ContentTypes, DataSchemas, Users) durch Ablageort-neutralen Text oder
den neuen Pfad ersetzen. Keine Logikänderung in Twig.

### 11.4 Nachrichten-Inventar (Ist)

Schlüssel mit `main.php`-Bezug (je Sprache gleich): `contentTypesHint`,
`defineDataHint`, `dataschemasHint`, `layoutsHint`, `pageFieldsHint`,
`siteConfigNotFound`, `siteConfigSectionMissing`, `siteConfigWriteFailed`,
`typesHint`, `usersHint`, `fieldOverrideHint`, `typeOverrideHint`,
`contentTypeOverrideHint`, `layoutOverrideHint`. Empfehlung:
`siteConfig*`-Schlüssel durch `dataConfig*`/`dataFile*` ersetzen und
Texte pfadneutral formulieren („Die Definitionen werden in
`site/config/data/…` gespeichert.“), da der Ablageort je Abschnitt
anders ist (§4.1).

### 11.5 Tests

| Suite | Anpassung |
|---|---|
| Unit `AdminDataSchemaServiceTest`, `AdminRedirectsServiceTest`, `AdminPasswordResetServiceTest`, `AdminCommandsTest` | Temp-Site mit `config/data/*.json` statt manipulierter `main.php`; Assertions auf JSON-Inhalte (`JsonConfigFile`-Decode) statt `require`; Erhaltungs-Assertions („Rest der Datei byte-genau“, `$isProduction`-Zeile) ersetzt durch „andere Dateien unverändert“ (Hash-Vergleich der Nachbar-Entitys). |
| Unit **neu**: `JsonEntityStore`/`JsonSectionStore` | CRUD, Duplikat-Verhalten, Rename, Löschen mit Backup, korrupte Datei, Legacy-Seed-on-Write, Lock-Verhalten (funktional), Rechte (`users.json` 0600). |
| Unit **neu**: `SiteConfigDataLoader` | Präzedenz §6.3, fehlende/korrupte Dateien je Modus (§6.5), Env-Tokens, Kompilier-Cache (Hit/Miss/Debug-Bypass/Invalidierung nach Store-Write). |
| Unit **neu**: Golden-Test (Phase 0) | `Config::flatten()`-Gleichheit für Fixture-Sites vor/nach; bleibt als Regressionsschutz für Phase 4. |
| Unit **neu**: `MigrateConfigCommand` | Fixture `main.php` → JSON → `flatten()` gleich; Nicht-Literale werden übersprungen und gemeldet; `--strip-main` erhält `$isProduction`-Zeile; Rollback-Pfad. |
| `AdminConfigTest` | Erwartete Schlüssel der schlanken `main.dist.php`. |
| Acceptance `AdminCest` | Setup/Teardown stellt `config/data/` wieder her (`git checkout` der Fixture); Assertions lesen über Loader/Stores statt `require main.php`; Rollen-Fixtures (heute: Eintrag in geladenes Config-Array von `main.php`) auf `roles.json` umstellen. |
| Integration | Bestehende Fixtures ohne `data/` bleiben gültig (Loader-Toleranz); eine neue Fixture-Site **mit** `config/data/` beweist den JSON-Pfad end-to-end (Schemata-Anzeige oder Redirect). |
| Website/CI | `tests/website.suite.yml` und `cicd.yml`: schlanke Vorlage, `users.json`-Generierung (§10.3). |

### 11.6 Dokumentation ausserhalb des Plugins

- `website/site/pages/2-doc/2-first-steps/4-configuration.md`:
  schlanke `main.php` + `config/data/` erklären (mit JSON-Beispielen).
- `website/site/pages/2-doc/2-first-steps/5-directory.md`:
  Verzeichnisbaum um `config/data/` ergänzen.
- `website/site/pages/2-doc/8-cheatsheet/1-index.md`: Zeilen zu
  Defaults/`main.php`/Plugin-Optionen präzisieren.
- `website/site/pages/2-doc/6-plugins/10-twig.md` (Admin-Doku) und
  Plugin-READMEs („Enable in `site/config/main.php`“ bleibt für
  `enabledPlugins` korrekt, ggf. ergänzt um Verweis auf `data/`).
- `CHANGELOG.md`: Unreleased-Abschnitt mit Breaking-Hinweis (Ablageort
  der verwalteten Daten; duale Lesbarkeit bis 4.0; Migrationsbefehl).

---

## 12. Fehlerbehandlung im Betrieb (Zusammenführung)

| Situation | Nutzererleben (Admin) | Frontend |
|---|---|---|
| JSON-Datei des Moduls kaputt (z. B. `schemas/demo.json`) | Liste zeigt das Schema nicht bzw. Formular meldet `dataFileInvalid` mit Dateiname; Speichern anderer Entitäten möglich | Unberührt (Abschnitt leer, falls kein kompilierter Cache) |
| `users.json` kaputt/fehlt | Login unmöglich (fail-closed); Doctor ERROR; Werkzeug `admin:doctor` (CLI) führt zur Reparatur | Öffentliche Seiten laufen weiter; `/admin/*` Login schlägt fehl |
| `redirects.json` kaputt | Redirects inaktiv (Seiten erreichbar); Doctor ERROR | Seiten erreichbar, keine Weiterleitungen |
| `roles.json` mit ungültiger Rolle | Wie heute: harter Konfigurationsfehler (`RoleService::normalize` wirft) — hier gewollt: kaputte Rechtekonfiguration darf nicht still auf Defaults zurückfallen (*fail-closed*), Doctor meldet die Datei | Admin nicht nutzbar |
| Schreibrechte fehlen | Speichern meldet `dataConfigWriteFailed` mit Pfad; Doctor ERROR | — |
| „Shadowed“-Abschnitt in `main.php` | Doctor WARN; Admin schreibt ausschliesslich JSON; alte Werte sind wirkungslos (müssen migriert/entfernt werden) | — |
| Lock-Timeout/Konflikt | Zweiter Save wartet kurz (`flock` blockiert) bzw. Last-Save-Wins pro Entität | — |

Protokollierung: Loader-Fehler im Produktivbetrieb per `error_log`
(Dateipfad + Meldung), **niemals** mit Dateiinhalten (Secrets in
`users.json`!). `admin:doctor` ist das Diagnosewerkzeug.

---

## 13. Offene Punkte und Entscheidungen des Betreibers

Mit Empfehlung (Entscheid blockiert Phase 1):

1. **Format** — JSON (empfohlen, §3) oder YAML als Quelle mit
   Kompilier-Cache zur Laufzeit. Bei YAML müssten §6.5 (Auto-Konvertierungen
   handgeschriebener Daten) und §3.2-Risiken als akzeptiert dokumentiert
   werden.
2. **Granularität** — Hybrid (§4.2, empfohlen) oder strikt pro Entität
   (dann zusätzlich: Encoding für ContentTypes, per-User-Dateien mit
   Case-Kollisionsschutz) oder strikt pro Section (einfachste Stores,
   schwächste Diffs). Empfehlung: Hybrid.
3. **Rollen nach JSON?** — `roles.json` als Section-Datei (empfohlen
   für Vollständigkeit) oder Rollen verbleiben als Ausnahme in
   `main.php` (kein UI-Schreibpfad). Keine funktionale Änderung; nur
   Ablageort und Migrationsumfang.
4. **Benutzer pro Datei?** — Section-Datei `users.json` (empfohlen,
   §4.2) oder Entity-Dateien mit zusätzlicher Case-Normalisierung
   (Benutzernamen dann faktisch klein erzwungen — Breaking-Verhalten
   für gemischte Schreibweise).
5. **Kompilier-Cache** — ab Phase 1 (empfohlen, spiegelt
   `PluginDiscovery`) oder erst nach Messung in Phase 2/3.
6. **Übergangsdauer der Dual-Lesbarkeit** — bis 4.0 (empfohlen) oder
   kürzer/länger. Kürzer erhöht Migrationsdruck; länger hält
   `PhpConfigEditor`-Altlast im Migrationsbefehl.
7. **Verzeichnisname** — `site/config/data/` (empfohlen) vs.
   `site/config/managed/`. Reine Namensentscheidung, vor Phase 1 zu
   fixieren (Pfad taucht in Doku, Doctor und `.gitignore` auf).

---

## 14. Risiken und Gegenmassnahmen

| Risiko | Gegenmassnahme |
|---|---|
| Hand-Edit mit Syntaxfehler im JSON | Klare `JsonException`-Meldung mit Pfad; Doctor listet alle ungültigen Dateien; Admin-Module degradieren pro Abschnitt statt Totalausfall (§6.5); Debug zeigt den Fehler sofort. |
| Stille Typverfälschung durch Hand-Edits | In JSON nicht existent (keine implizite Konvertierung); Services normalisieren weiterhin tolerant (z. B. `1`/`'1'`-Rollen). Optional: JSON-Schema-Dateien pro Datenart als Editor-Hilfe (reine Doku, kein Laufzeit-Check in v1). |
| Merge-Konflikte in Section-Dateien (`users`, `redirects`) | Akzeptiert und klein gehalten; Entity-Dateien minimieren den Regelfall. Für `users.json` ist Versionskontrolle ohnehin ausgeschlossen (gitignored). |
| Case-insensitive Dateisysteme | Nur strikte Lowercase-Regex-Schlüssel werden Entity-Dateien; loader ignoriert nicht-konforme Dateinamen mit Doctor-Warnung. |
| Stale Kompilier-Cache bei Deploy ohne mtime-Änderung | Fingerprint (mtime+size) + Tool „Clear system cache“ + Debug-Bypass; Deploy-Doku (§8.2). |
| Versehentliches Committen von `users.json` | `.gitignore`, `0600`, Doctor-Hinweis in der Doku. Kein Secret ausser Hashes in `data/`. |
| Verlust bei fehlerhaftem Löschen | Backup vor jeder Änderung/Löschung (§7.6); Migrations-Backups mit Zeitstempel. |
| Sehr grosse Sites (tausende Entitäten) | Entity-Scan ist O(n) mit kleinen Dateien; Kompilier-Cache verhindert Parse-Kosten pro Request; Admin-Listen paginieren nicht (heutiges Verhalten). Erst bei > 10³ Entitäten wäre Lazy-Loading ein Thema (Phase-2-Option §8.3). |
| Windows-Pfade | Alle Pfade über `Alias` (`@site/...`) bauen, keine zusammengesetzten String-Pfade mit `/` hardcodieren (bestehende Konvention). |

---

## 15. Alternativen im Überblick (Entscheidungsrecap)

1. **Status quo belassen** (nur `PhpConfigEditor` härten): verworfen —
   die Fragilität ist strukturell (Text-Level + `require` zum Lesen),
   nicht punktuell behebbar.
2. **Eine `config.json`** für alle verwalteten Abschnitte: verworfen als
   Zielbild (Monolith-Konflikte bleiben), aber als kleinster Schritt
   technisch möglich, falls Entity-Granularität verworfen wird (§13.2).
3. **YAML-Quellen mit PHP-Kompilier-Cache**: tragbar, aber §3.2 spricht
   dagegen (Hand-Edit-Typen, Aliase). Der Kompilier-Cache bleibt mit
   JSON als Quelle gleichermassen verfügbar.
4. **Nur lesendes JSON + weiterhin `main.php` schreiben** (Dual-Write):
   verworfen — zwei Wahrheiten synchron zu halten erzeugt exakt die
   Divergenz, die heute zwischen `Config`-Snapshot und
   `sectionEntries()` existiert.
5. **Core-Schlüssel (`language`, `components` …) sofort mit umstellen**:
   in v1 verworfen (§5, Bedingungslogik). Mit Env-Platzhaltern (§5)
   als Folgeschritt denkbar, sobald ein Bedarf entsteht.

---

## Anhang A: Vollständiges Schlüssel-Inventar der Referenz-`main.php`

Disposition je Schlüssel (`website/site/config/main.php` /, wo abweichend,
`main.dist.php`):

| Schlüssel | Disposition |
|---|---|
| `language`, `locale`, `theme` | `main.php` (Bootstrap) |
| `fileExtensions.layouts` | `main.php` |
| `urls.origin` (bedingt `$isProduction`) | `main.php` |
| `redirects` | **`data/redirects.json`** |
| `enabledPlugins` | `main.php` |
| `components.dataRepository.adapter` | `main.php` |
| `components.fileLogger.level` (bedingt) | `main.php` |
| `components.flatFilePagePersistence.cache` (bedingt) | `main.php` |
| `components.pageRendererMiddleware.cache` (bedingt) | `main.php` |
| `components.twigRenderer.debug` (bedingt, negiert) | `main.php` |
| `components.twigRenderer.cache` (nur dist, bedingt) | `main.php` |
| `components.urlManager.niceUrls`, `.rules` | `main.php` (Regeln als PHP-Array; JSON-Alternative möglich, aber Entwickler-Konfig ohne UI-Schreiber) |
| `pages.timezone` | `main.php` |
| `pages.preview.secret`, `.ttl` | `main.php` (Secret in gitignorierter Datei) |
| `plugins.admin.users` | **`data/users.json`** |
| `plugins.admin.pageFields` | **`data/page-fields/<key>.json`** |
| `plugins.admin.layouts` | **`data/layouts.json`** |
| `plugins.admin.pageTypes` | **`data/page-types/<value>.json`** |
| `plugins.admin.contentTypes` | **`data/content-types.json`** |
| `plugins.admin.dataSchemas` | **`data/schemas/<name>.json`** |
| `plugins.admin.roles` (in Referenz-Site nicht gesetzt, unterstützt) | **`data/roles.json`** |
| `plugins.admin.defaultRole` | `main.php` (Skalar; §4.3) |
| `plugins.admin.language`, `.sessionTimeout`, `.login*`, `.passwordReset*`, `.frontendBar`, `.showRawData`, `.trashRetentionDays`, `.backupKeep`, `.media*` | `main.php` (Entwickler-Skalare, keine UI-Schreiber ausser Profil-Sprache, die in `users.json` gehört — Profilsprache ist Feld des Benutzers, nicht dieser Skalar) |
| `plugins.admin.mail` (inkl. SMTP-Passwort) | `main.php` (Secret; Passwort-Reset-Flow liest aus `Config` wie heute) |
| `plugins.contact.*` (Empfänger, CSRF/Captcha-Secrets, SMTP) | `main.php` (Plugin-Konfig mit Secrets; kein Admin-Schreibpfad) |
| `plugins.search.useCache` (bedingt) | `main.php` |

Plugin-Defaults (`plugins/admin/config.php` u. a.) und `config/defaults.php`
bleiben PHP (§2.3); die Zusammenführung defaults/site verläuft wie heute
über `ManagedConfigService` (Site-Eintrag überschreibt/ergänzt Default
ganz/pro Schlüssel je Abschnitt wie bisher).

## Anhang B: Messprotokoll Kurzform

- Umgebung: PHP 8.6.0 CLI (Homebrew, macOS), OpCode-Cache CLI aktiv.
- Datenquellen: `website/site/config/main.php` (live),
  `plugins/admin/config.php` (Defaults-Teilmenge).
- Encoder: `json_encode` pretty (4 Spaces, unescaped slashes/unicode),
  `Symfony\Component\Yaml\Yaml::dump($data, 100, 2)`,
  `var_export` für PHP-Variante.
- Roundtrip: JSON und YAML reproduzieren den PHP-Wert strikt (`===`)
  für die Gesamtkonfig und alle Teilabschnitte; YAML-Handbeispiele
  zeigen die Konvertierungen in §3.2 (`2026-01-01` → `1767225600`),
  Alias-Expansion aktiv, `!!php/object` wird von Symfony abgelehnt.
- Zahlen: Tabelle in §3.1. Vor Phase-1-Abschluss auf PHP 8.3/FPM
  (Produktionsnah, OpCache an/aus) zu wiederholen (§8.4).

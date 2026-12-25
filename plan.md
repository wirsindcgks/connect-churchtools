# ChurchTools Events – Projektstand

WordPress-Plugin, das Kalender-Events aus der ChurchTools API synchronisiert, lokal speichert, nach einstellbarer Frist wieder löscht und per Shortcode/Gutenberg-Block/WPBakery-Element anzeigt.

Was gilt und warum, steht in [`docs/ENTSCHEIDUNGEN.md`](docs/ENTSCHEIDUNGEN.md); neue Entscheidungen kommen dorthin.

## Rahmendaten

- **Aktueller Stand (2026-12-25)**: Version **2.10.0** veröffentlicht (Release-PR, Minor aus #100 bis #110: Barrierefreiheit, dazu PHPUnit 12, PHPStan Stufe 8, `bin/set-version.php` und die Aufteilung dieser Datei – Details in [`2.10.md`](docs/archiv/2.10.md); DB unverändert 1.14.0). **Live seit 2026-12-25** (Nutzer: „Prod aktualisiert“). `composer test` grün (1313 Tests), Browsertests grün (29), Integrationstests auf SQLite, MariaDB und MySQL (21). ChurchTools 3.140.2 geprüft, nichts Neues. Davor: Version **2.9.1** veröffentlicht (Release-PR, Patch aus #98: Instanzname, Key an seiner Instanz, CI gegen MariaDB und MySQL – Details unter „Instanzname, echte Datenbank und Kleinigkeiten“ in [`2.7-bis-2.9.md`](docs/archiv/2.7-bis-2.9.md); DB unverändert 1.14.0). **Live seit 2026-12-24** (Nutzer: „Prod aktualisiert“). `composer test` grün (1258 Tests), Integrationstests auf SQLite, MariaDB und MySQL (21), Browsertests grün (8). ChurchTools 3.140.2 geprüft, nichts Neues. Die Gesamtanalyse zu 2.8.1 mit Stand je Befund liegt in [`docs/analyse.md`](docs/analyse.md). *Hier stehen nur die aktuelle und die vorige Version (seit 2026-12-24), Älteres im Changelog und in der Git-Geschichte.*
- **Lizenz**: GPL-2.0-or-later
- **Ziel-Instanz für Tests**: das ChurchTools-**Testsystem** (seit 2026-10-07; dort darf angelegt werden, „TEST“ im Titel, hinterher löschen). Die produktive Instanz der Gemeinde nur lesend und nur nach Rückfrage. Ihr Name steht hier nicht, das Repository ist öffentlich.
- **PHP**: 8.3+, **WordPress**: 6.6+ (seit 2.0.0)
- **Architektur**: Namespace `ChurchToolsPlugin\`, PSR-4 via Composer, eigene DB-Tabelle `wp_ctp_events` (kein Custom Post Type)
- **Verteilung**: öffentliches Repository [github.com/wirsindcgks/connect-churchtools](https://github.com/wirsindcgks/connect-churchtools), Updates über GitHub-Releases und `update.json` (siehe [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md), „Release“). **Keine WordPress.org-Veröffentlichung** (Entscheidung 2026-08-15). Lokal pusht dieses Repo über einen repo-lokalen Credential-Helper als `cgksmedia`.
- **Altes Repository** `cgksmedia/churchtools-plugin`: seit dem Umzug am 2026-09-27 archiviert, Git dort von GitHub gesperrt. **Nie löschen**: Installationen bis 1.36.1 lesen ihre `update.json` von dort. Lokal liegt es als Remote `alt`.

## Konventionen

- **Admin-UI**: Jedes neue Feature-Thema bekommt einen eigenen Reiter mit eigenem Settings-Slug und eigenem `<form>`, statt Felder in einen bestehenden zu mischen. Wichtig für `sanitizeSettings()`: Fehlende Schlüssel im `$_POST` heißen „unverändert lassen“.
- **Changelog**: Nennenswerte Änderungen stehen in `CHANGELOG.md` (Keep a Changelog), **ohne „Unreleased“**, weil der Reiter „Updates“ die Datei liest. Der Eintrag entsteht erst beim Versionssprung, bis dahin steht der Arbeitsstand hier. Der Tag `vX.Y.Z` löst `.github/workflows/release.yml` aus und damit das Update bei bestehenden Installationen. Ablauf: `CLAUDE.md`, „Release“.
- **Abhängigkeiten im Blick** (seit 2026-12-02): Dependabot allein reicht nicht – neue Advisories erreichen ihn mit Verzug, und Alerts für Dev-Abhängigkeiten verwirft GitHub teils selbst (`auto_dismissed`). Am 2026-12-02 meldete `npm audit` 29 betroffene Pakete, Dependabot 7 Alerts. Deshalb läuft montags `.github/workflows/audit.yml`: `node bin/npm-audit.mjs` (npm audit nur gegen die Lockdatei, mit Ausnahmeliste `.github/audit-allowlist.txt`) und `composer audit --locked`. Ein roter Lauf kommt per Mail an das Konto, das den Zeitplan zuletzt geändert hat; von Hand über *Actions → Audit → Run workflow* oder lokal `node bin/npm-audit.mjs`. Bewusst nicht in `ci.yml`, sonst macht eine neue Advisory fremde PRs rot. **Wenn er rot ist:**
  1. Eigener Zweig `fix/…`, PR wie üblich. Zuerst `npm update <paket>` für jedes betroffene Paket – innerhalb der erlaubten Bereiche, nie `npm audit fix` (hebt den halben Lockfile) und nie `--force` (schlägt Rückschritte von `@wordpress/scripts` vor).
  2. Hält ein Elternpaket die Version fest: Linter oder Elternpaket innerhalb seines Bereichs auf eine Version heben, die die Lücke selbst nicht mehr hat. Erst dann ein Override – **am Elternpaket** (`"sockjs": { "uuid": … }`), nie global, und **ohne Versions-Schlüssel** wie `"eslint@^10"`: npm vergleicht den mit dem angeforderten Bereich, nicht mit der installierten Version, und traf so über Peer-Abhängigkeiten auch eslint 9 (2026-12-02). Danach den Lockfile aus dem Stand vor dem Versuch neu aufbauen, weil npm Reste verworfener Overrides stehen lässt.
  3. Prüfen: `npm run build` byte-gleich, Ausgabe von `wp-scripts lint-js`, `lint-style` und `lint-md-docs` gleich wie vorher, `npm ls --all` ohne neue `invalid`.
  4. Geht es nur mit einem Hauptversionssprung und der Strang läuft hier nie (z. B. e2e-Werkzeuge): GHSA mit Begründung und Datum in `.github/audit-allowlist.txt`. Meldet der Lauf eine Ausnahme als erledigt, die Zeile entfernen.

## Offene Punkte

*Zusammengestellt am 2026-12-25 aus allen Abschnitten und am Code geprüft.*

**Wartet auf den Nutzer**

- [ ] **Login-Token ohne Admin-Rechte:** im Testsystem mit einem Benutzer mit wenigen Rechten nachsehen, ob „Mein Profil“ den Abschnitt „Login-Token“ zeigt (die Bilder in der Anleitung stammen von einem Admin-Konto). Wenn nicht: nötiges Recht in `docs/EINRICHTUNG.md`, Schritt 1, nennen.
- [ ] **Pflicht-Checks:** `browser` und `integration-db` ins Ruleset für `main`, wenn sie einige Wochen stabil gelaufen sind. Verlangt sind dort heute `lint`, `test`, `analyse`, `integration` und `build`.
- [ ] **Issue-Formulare ansehen** unter *Issues → New issue*; die Darstellung hat noch niemand geprüft.
- [ ] **Fork-Ideen:** Antwort in Issue #72 steht aus, siehe unten.

**Fertig, wartet auf das nächste Release**

- [x] **N4 – Weg zum Login-Token** (= B3 in `docs/analyse.md`), umgesetzt 2026-12-25: Schritte mit zwei Bildern in `docs/EINRICHTUNG.md`, Hinweis mit Link im Reiter *Verbindung*, FAQ in `readme.txt`. Die Bilder stammen vom Testsystem und sind anonymisiert.

**Technik, bei Gelegenheit**

- [ ] **Spalte `raw_data` entfernen** und **Bildgrößen für Gruppen und Beiträge:** geplant, siehe „`raw_data` und Bildgrößen“ unten (R1, R2).
- [ ] **C6 – Große Klassen teilen:** `SettingsPage` (2197 Zeilen), `SyncEngine` (1545), `DesignTab` (1137). Reiter und Inline-Skript sind seit 1.39.0 herausgelöst (5.1 im Archiv, dort noch als offen angekreuzt).
- [ ] **PHPCS 4,** sobald WPCS es erlaubt.
- [ ] **npm-Overrides entfernen,** sobald `@wordpress/scripts` die Versionen selbst mitbringt.
- [ ] **WPBakery systematisch durchgehen:** alle Felder im echten Builder setzen und im Frontend prüfen. Lokal nicht möglich, das Plugin ist kostenpflichtig.
- [ ] **Brücke gelegentlich prüfen:** ob Git am alten Repository wieder frei ist – `curl -s 'https://github.com/cgksmedia/churchtools-plugin.git/info/refs?service=git-upload-pack' | head -1` meldet sonst „is disabled“. Zuletzt geprüft 2026-12-25: weiter gesperrt. Wenn frei: entarchivieren, `update.json` mit `download_url` auf das aktuelle ZIP im neuen Repo nach `alt` pushen, wieder archivieren.

**Zurückgestellt, mit Bedingung**

- **Signierte Updates:** wenn nachweislich Dritte das Plugin einsetzen.
- **Admin-Ausnahme im Ruleset für `main` streichen:** nur auf ausdrücklichen Wunsch des Nutzers.
- **Sicherheits-PRs gruppieren** (`applies-to: security-updates` in `dependabot.yml`): wenn einzelne PRs je Warnung stören.
- **Freie Plätze öfter abfragen** (eigener Cron alle 15 Minuten): wenn der Stand aus dem Termin-Abgleich nicht mehr genügt.
- **Beiträge je Gruppe eigens abrufen:** wenn die 30 neuesten Beiträge nicht mehr reichen.
- **Farbe der Kategorie an den Knöpfen des Gruppenfinders:** wenn es jemand wünscht; ChurchTools liefert sie, der Finder zeigt sie nicht.
- **Protokoll als Datei exportieren:** wenn andere Gemeinden Unterstützung brauchen.
- **Weitere Felder der Detailansicht ausblendbar machen:** wenn es jemand braucht.
- **Anmeldeformular auf der Website:** nur nach eigener Grillrunde (Personendaten, Schreibrechte, Spamschutz).

## `raw_data` und Bildgrößen (geplant und freigegeben 2026-12-25)

Zwei kleine Aufräumarbeiten, zwei PRs. Besucher sehen keinen Unterschied. Kommt als Patch 2.10.1, zusammen mit dem Hinweis zum Login-Token (N4).

**Vorab geprüft (2026-12-25, am Code und an einer Kopie der Wegwerf-Installation mit WordPress 7.2 und SQLite):**

- `raw_data` liest nur noch eine Stelle: `EventRepository::unchangedSince()` vergleicht damit, ob sich ein Termin geändert hat. Ändert jemand in ChurchTools etwas, das die Website gar nicht zeigt, gilt der Termin
  heute trotzdem als geändert, und Abo (`LAST-MODIFIED`, `SEQUENCE`) und Sitemap (`lastmod`) melden das weiter. Ohne die Spalte zählt nur noch, was gespeichert und angezeigt wird.
- Der erste Abgleich nach dem Update hält dadurch **nicht** alle Termine für geändert: Der Vergleich verliert eine Spalte, die übrigen Werte bleiben gleich.
- `dbDelta()` entfernt keine Spalten, es braucht ein eigenes `ALTER TABLE … DROP COLUMN`. Unter SQLite geht das: 24 Zeilen, Inhalt und Indizes unverändert. MariaDB und MySQL prüft die CI.
- **Rückweg:** Eine ältere Plugin-Version legt die Spalte über `dbDelta()` leer wieder an (nachgestellt). Ihr erster Abgleich füllt sie und meldet dabei einmal alle kommenden Termine als geändert.
- Bilder von Gruppen und Beiträgen haben eigene Merker (`_ctp_group_source_image_url`, `_ctp_post_source_image_url`), die Abfrage kennt nur den der Termine. **Heute fehlt dadurch nichts:** Der Import schreibt den
  Größen-Vermerk für alle drei, seit es Gruppenbilder gibt. Die Lücke wirkt erst, wenn `CardImage::SIZES_VERSION` steigt. Mit allen drei Merkern findet dieselbe Abfrage alle drei Bilder.

**Aufgaben**

- [x] **R1 – Spalte `raw_data` entfernen** (Opus, weil Schema). *Umgesetzt 2026-12-25.* `DB_VERSION` 1.15.0.
  - `Db\Installer`: Spalte aus dem `CREATE TABLE`; neue private Methode `dropRawDataColumnIfPresent()` neben `dropLegacyUniqueKeyIfPresent()`, aufgerufen in `createTables()`, damit sie auch beim Aktivieren läuft. Erst
    `SHOW COLUMNS … LIKE`, dann `ALTER TABLE %i DROP COLUMN %i`. `stripPersonReferencesFromRawData()` entfällt: Mit der Spalte verschwinden auch die Verweise.
  - Scheitert das Entfernen, etwa ohne `ALTER`-Recht, läuft das Plugin weiter; die Spalte darf leer sein und wird nicht mehr beschrieben. Ein Eintrag im Protokoll genügt.
  - `Db\EventRepository`: `raw_data` aus `upsert()` und `contentValues()`; Kommentar an `LIST_COLUMNS` anpassen. Die vier `SELECT *` bleiben.
  - `Sync\SyncEngine`: `raw_data` aus `mapOccurrence()`. Damit entfallen `withoutDeprecated()`, `hasPath()`, `withoutTags()`, `withoutSignupGroup()` und `Markdown::withoutMentionLinksIn()`.
    `withoutPersonReferences()` samt `PERSON_REFERENCE_KEYS` zieht nach `Log` um, dem einzigen verbleibenden Nutzer; **der Schutz im Protokoll bleibt unverändert.**
  - Tests: die reinen `raw_data`-Tests in `SyncEngineTest` und `MarkdownTest` entfallen. Was darin **Spalten** prüft (Aliase lassen Spalten unberührt, Erwähnungen in der Beschreibung, Tags, Anmeldegruppe), bleibt. `tests/Support/SqliteWpdb.php`
    und die Testdaten ohne die Spalte. Neu in `tests-integration`, statt `testTheUpgradeStripsPersonReferencesFromStoredRows()`: alte Tabelle mit Spalte und einer Zeile, danach `maybeUpgrade()` – Spalte weg, Zeile, Bild und
    `updated_at` unverändert, zweiter Aufruf ohne Fehler. Neu in `SyncEngineTest`: Was die Website nicht zeigt, ergibt dieselbe Zeile, also bleibt `updated_at` stehen.
  - Doku: `docs/ARCHITECTURE.md` (Zeilen zu `Markdown` und `SyncEngine`), `docs/ENTSCHEIDUNGEN.md` (Satz zu veralteten Feldern; neu: „Die Rohantwort wird nicht gespeichert“), `docs/analyse.md`.
    Changelog: Zeile für Entwickler, denn `event-detail.php` bekam `raw_data` bisher noch in `$event`. Es war nie dokumentiert und steht nicht in `docs/COMPATIBILITY.md`.
- [x] **R2 – Bildgrößen auch für Gruppen und Beiträge** (Sonnet, `umsetzer`). *Umgesetzt 2026-12-25.*
  - `EventRepository::attachmentIdsMissingSizes()` bekommt die Liste der Merker als Parameter: `SELECT DISTINCT`, `src.meta_key IN (…)` mit Platzhaltern, `ORDER BY src.post_id`. `ImageSizeBackfill::run()` übergibt alle drei; für den der Termine
    kommt eine Konstante `SyncEngine::IMAGE_META_KEY` wie in `GroupSync` und `PostSync`, die auch die festen Zeichenketten im Code ersetzt. Die zehn Bilder je Lauf gelten für alle zusammen.
  - Kommentare in `ImageSizeBackfill` und am Repository nachziehen. `SIZES_VERSION` bleibt `1`, es wird also nichts neu berechnet.
  - Test in `tests-integration/EventRepositoryTest.php`: je ein Bild mit jedem Merker wird gefunden, eins mit aktuellem Vermerk und ein fremdes aus der Mediathek nicht; die Obergrenze gilt.

**Nicht Teil der Runde**

- **Standardbilder der Kalender:** Sie kommen aus der Mediathek des Nutzers, und fremde Dateien rechnet das Plugin nicht neu. Wurde so ein Bild vor der Installation des Plugins hochgeladen, fehlen ihm die beiden Zusatzgrößen; es wird dann etwas größer geladen als nötig.
- **Alte Dateien beim Entfernen einer Größe:** Fällt später eine Größe aus `CardImage::SIZES` weg, bleiben ihre Dateien liegen. Das ist erst dann zu lösen.

**Reihenfolge:** R1, dann R2; beide sind unabhängig.

**Fertig, wenn:** `grep raw_data` in `includes/` nur noch das Entfernen der Spalte findet, je PR `composer lint`, `analyse`, `test`, `npm run lint`, die Browsertests und alle CI-Jobs (auch MariaDB und MySQL) grün sind und der `pruefer` durch ist.
Den Zeitpunkt des Releases bestimmt der Nutzer.

## Ideen aus dem Fork `ev-kbg/connect-churchtools` (Sichtung 2026-12-08)

**Stand: Erlaubnis beim Autor angefragt (2026-12-08, Issue #72), noch nichts übernommen.** Der Fork zweigt bei 1.38.0 ab (2026-10-07) und
hat bis 2026-11-29 die Releases `1.38.0-kbg.1` bis `.25` (30 Commits, ein Autor: GitHub `@jannes-it`, Commits
nicht mit dem Konto verknüpft; Issues und Diskussionen im Fork abgeschaltet, Kontakt daher per Issue bei uns). Ihm fehlen unsere 54 Commits ab 1.38.1, er holt Updates aus dem eigenen
Repository. GPL-2.0 wie wir – rechtlich dürften wir übernehmen, wir fragen aus Anstand trotzdem. Cherry-Picks gehen wegen
2.0 nicht: **neu bauen**, nach „drei Wege, ein Verhalten“ (der Fork ergänzt Block und WPBakery nur teilweise), mit
`Co-authored-by: jannes-it <87732187+jannes-it@users.noreply.github.com>` im umsetzenden Commit.

**Bei uns schon anders gelöst** – nicht übernehmen:
- Markdown in Beschreibungen per Regex (kbg.5–13) – bei uns seit 2.0.1 aus der Formatierung von ChurchTools.
- Tag-Filter je Kalender `tags="Kalender:Tag|Tag;12:Tag"` (kbg.15) – unser `tags` (2.3.0) hat eine andere, zugesagte Syntax.
- Änderungsdatum nicht bei jedem Abgleich (kbg.19) – bei uns seit 2.0.1.
- Avada-Titel und Flex-Breite (kbg.16/17), Eventfinder ohne Zeitraum (kbg.10) – zu speziell für die Seite des Forks.

**Kandidaten, nach Nutzen geordnet:**
1. **Vollständiger Host als Instanz** (kbg.1). Manche Instanzen antworten unter `<name>.church.tools` mit 302 auf einen
   anderen Host (z. B. `*.krz.tools`); wegen `'redirection' => 0` scheitern dann Verbindungstest und Abgleich ganz.
   Der Fork nimmt jeden Host mit Punkt – **bei uns Allowlist** (`*.church.tools`, `*.krz.tools`, ggf. weitere nach
   Messung), damit der Key keinen beliebigen Host erreicht. Vorher an einer solchen Instanz messen.
2. *(erledigt mit 2.7.1 und 2.8.0, siehe „Shortcodes überall“ im Archiv)* **Shortcodes außerhalb von `post_content`** (kbg.23): Widget, Theme-Vorlage, Page-Builder-Code-Block – damals ohne CSS
   und Popup (bewusste Lücke, `Frontend/Assets::currentRequestUsesShortcode()`). Fork: beim Rendern nachladen, Schutz
   gegen doppelte Skript-Initialisierung, gemeinsame Handles für Block und Shortcode.
3. **Bilddownload-Timeout** (kbg.23): 60 s statt WP-Standard, damit ein Lauf nicht länger als die Sync-Sperre läuft.
   *Erledigt mit 2.8.4: Zeitlimit je Bild, siehe „Browsertests und Zeitlimit für Bilder“ im Archiv.*
4. **Ort bei Gruppen** aus `information.groupPlaces` (kbg.3/4), **Google-Maps-Link** am Ort in Termin- und Gruppen-Popup
   (kbg.11). Datenschutz: Link führt zu Google erst beim Klick – im Text sagen.
5. **Link-Feld des Termins** als Knopf „Weitere Informationen“ (kbg.6–8, 14) – nutzen wir bisher nicht. Am 2026-09-01 verworfen, seit 2026-12-25 wieder offen.
6. **Schalter:** `show_calendar_name="0"` (kbg.10/12), Gruppenknopf „In … ansehen“ abschaltbar (kbg.2),
   `[ctp_groups]` ohne `homepage` = alle aktiven Homepages (kbg.5; heute prüfen, was wir tun), Farbe je Homepage im
   Gruppenfinder (kbg.25). Neue Attribute in `docs/COMPATIBILITY.md`.
7. **Terminseiten je Kalender abschaltbar, eigene Gruppenseiten** `/churchtools-gruppe/…/` mit Gruppen-Sitemap
   (kbg.18/19) – größer, eigene Planung.
8. **iFrame-Seiten** `/churchtools-embed/…/` ohne Theme, mit Resizer und `frame-ancestors` (kbg.24) – größtes Stück,
   eigene Sicherheitsprüfung (CSP, Clickjacking, `postMessage`-Herkunft im Resizer).

**Reihenfolge, wenn er zustimmt:** 1 als kleines Release zuerst, 4–6 gesammelt, 7 und 8 nur nach eigener Planung.

## Wegweiser ins Archiv

Kommentare im Code und ältere Texte nennen oft nur `plan.md` und ein Kürzel. Hier steht, wo es heute liegt.

| Datei | Inhalt |
| --- | --- |
| [`2026-08-grundlagen.md`](docs/archiv/2026-08-grundlagen.md) | „Was bereits funktioniert“, lokale Testumgebung, behobene Bugs („bug log“), alle ToDos unter „Funktional“: Design-Presets und Prototyp-Runden, Detailansicht, Übersicht („Welcome/Status-Seite“), Teilen, Kalenderdatei (`.ics`) |
| [`2026-09-ausbau-und-review.md`](docs/archiv/2026-09-ausbau-und-review.md) | Grillrunde 2026-09-01, API-Durchgang (Schritt 1–5), Sicherheits- und Datenschutz-Review (Phase 0–5), hervorgehobene Gruppen, Umzug des Repositorys, alter Wortlaut der Rahmendaten |
| [`2.0-bis-2.6.md`](docs/archiv/2.0-bis-2.6.md) | „Weg zu 2.0.0“, Gruppenfinder, Umsetzungsplan 2.0.0 (Phase A–F), Grillrunde 2.1, Anmeldung, Tags, Beiträge, Monatsansicht, Dienste im Termintitel |
| [`2.7-bis-2.9.md`](docs/archiv/2.7-bis-2.9.md) | Verbinden, „Shortcodes überall“, Korrekturen aus der Gesamtanalyse, Browsertests, Linter, Checkliste, Instanzname, Runde T5–T7 |
| [`2.10.md`](docs/archiv/2.10.md) | Barrierefreiheit (Messung, Z1–Z4), Aufteilung von `plan.md` (P1–P2) |

| Kürzel | Datei |
| --- | --- |
| G1–G5 (Gruppen) | `2026-09-ausbau-und-review.md` |
| 0.1–5.5 mit Punkt (Schritte des Reviews) | `2026-09-ausbau-und-review.md` |
| 2.0.1 und 2.1 bis 2.6 (Versionen), z. B. „2.1 – Anmeldung am Termin“, „2.5“ | `2.0-bis-2.6.md` |
| A1–F2 (Phasen von 2.0.0), Q1–Q17 (Grillrunde 2.1) | `2.0-bis-2.6.md` |
| V1–V5 (Verbinden), S1–S2, K1–K5, N1–N4 | `2.7-bis-2.9.md` |
| B1–B4 (Browsertests), L1–L4, E1–E2 (Checkliste), V1–V4 (Instanzname), W1–W4 | `2.7-bis-2.9.md` |
| Z1–Z4 (Barrierefreiheit), P1–P2 (Aufteilung von `plan.md`) | `2.10.md` |
| B…, C…, T… (Befunde der Gesamtanalyse) | [`docs/analyse.md`](docs/analyse.md) |

Zwei Abschnitte, auf die Kommentare noch zeigen, gab es schon vor dem Aufteilen nicht mehr: „Infrastruktur“ (jetzt „Verteilung“ oben) und „Zusätzlich zur Kalenderfarbe“.

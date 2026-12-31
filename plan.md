# ChurchTools Events – Projektstand

WordPress-Plugin, das Kalender-Events aus der ChurchTools API synchronisiert, lokal speichert, nach einstellbarer Frist wieder löscht und per Shortcode/Gutenberg-Block/WPBakery-Element anzeigt.

Was gilt und warum, steht in [`docs/ENTSCHEIDUNGEN.md`](docs/ENTSCHEIDUNGEN.md); neue Entscheidungen kommen dorthin.

## Rahmendaten

- **Aktueller Stand (2026-12-25)**: Version **2.10.1** veröffentlicht (Release-PR, Patch aus #113 bis #116: Weg zum Login-Token, Spalte `raw_data` entfernt, Bildgrößen auch für Gruppen und Beiträge – Details in [`2.10.md`](docs/archiv/2.10.md); DB 1.15.0). **Live seit 2026-12-25** (Nutzer: „Prod aktualisiert“). `composer test` grün (1307 Tests), Browsertests grün (29), Integrationstests auf SQLite, MariaDB und MySQL (23). ChurchTools 3.140.2 geprüft, nichts Neues. Davor: Version **2.10.0** veröffentlicht (Release-PR, Minor aus #100 bis #110: Barrierefreiheit, dazu PHPUnit 12, PHPStan Stufe 8, `bin/set-version.php` und die Aufteilung dieser Datei – Details in [`2.10.md`](docs/archiv/2.10.md); DB unverändert 1.14.0). **Live seit 2026-12-25** (Nutzer: „Prod aktualisiert“). `composer test` grün (1313 Tests), Browsertests grün (29), Integrationstests auf SQLite, MariaDB und MySQL (21). ChurchTools 3.140.2 geprüft, nichts Neues. Die Gesamtanalyse zu 2.8.1 mit Stand je Befund liegt in [`docs/analyse.md`](docs/analyse.md). *Hier stehen nur die aktuelle und die vorige Version (seit 2026-12-24), Älteres im Changelog und in der Git-Geschichte.*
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
- [ ] **Fork-Ideen:** zugesagt am 2026-12-30 (Issue #72), Umsetzung läuft seit 2026-12-31, siehe unten. Offen beim Nutzer: Antwort im Issue samt Testbitte
  für `krz.tools`, Reihenfolge und Umfang der eigenen Seiten (Punkt 4).

**Technik, bei Gelegenheit**

- [ ] **C6 – Große Klassen teilen:** `SettingsPage` (2205 Zeilen), `SyncEngine` (1414), `DesignTab` (1137). Reiter und Inline-Skript sind seit 1.39.0 herausgelöst (5.1 im Archiv, dort noch als offen angekreuzt).
- [ ] **PHPCS 4,** sobald WPCS es erlaubt.
- [ ] **npm-Overrides entfernen,** sobald `@wordpress/scripts` die Versionen selbst mitbringt.
- [ ] **WPBakery systematisch durchgehen:** alle Felder im echten Builder setzen und im Frontend prüfen. Lokal nicht möglich, das Plugin ist kostenpflichtig.
- [ ] **Brücke gelegentlich prüfen:** ob Git am alten Repository wieder frei ist – `curl -s 'https://github.com/cgksmedia/churchtools-plugin.git/info/refs?service=git-upload-pack' | head -1` meldet sonst „is disabled“. Zuletzt geprüft 2026-12-25: weiter gesperrt. Wenn frei: entarchivieren, `update.json` mit `download_url` auf das aktuelle ZIP im neuen Repo nach `alt` pushen, wieder archivieren.

**Zurückgestellt, mit Bedingung**

- **Signierte Updates:** wenn nachweislich Dritte das Plugin einsetzen.
- **Admin-Ausnahme im Ruleset für `main` streichen:** nur auf ausdrücklichen Wunsch des Nutzers.
- **Sicherheits-PRs gruppieren** (`applies-to: security-updates` in `dependabot.yml`): wenn einzelne PRs je Warnung stören.
- **Freie Plätze öfter abfragen** (eigener Cron alle 15 Minuten): wenn der Stand aus dem Termin-Abgleich nicht mehr genügt.
- **Beiträge je Gruppe eigens abrufen:** wenn die neuesten Beiträge (ab #123 bis zu 100) nicht mehr reichen.
- **Farbe der Kategorie an den Knöpfen des Gruppenfinders:** wenn es jemand wünscht; ChurchTools liefert sie, der Finder zeigt sie nicht.
- **Protokoll als Datei exportieren:** wenn andere Gemeinden Unterstützung brauchen.
- **Weitere Felder der Detailansicht ausblendbar machen:** wenn es jemand braucht.
- **Anmeldeformular auf der Website:** nur nach eigener Grillrunde (Personendaten, Schreibrechte, Spamschutz).

## Ideen aus dem Fork `ev-kbg/connect-churchtools` (Sichtung 2026-12-08, ergänzt 2026-12-28)

**Stand: `@jannes-it` ist einverstanden (Issue #72, 2026-12-30) und testet gern mit seiner `krz.tools`-Instanz.** Angefragt am 2026-12-08,
nachgefragt am 2026-12-28. Auftrag des Nutzers vom 2026-12-31: eigenständig umsetzen. Der Fork ist seit `kbg.26` unverändert (geprüft 2026-12-31).

- **Punkt 3, weiterleitende Instanzen:** gebaut 2026-12-31. Gemessen: `<name>.church.tools/api/info` antwortet mit 302 auf `<name>.krz.tools`,
  dahinter ein gewöhnliches ChurchTools 3.140.2. **Offen, nur mit so einer Instanz zu klären:** ob Bildadressen und `instance.siteUrl` der
  Beiträge den Host unter `krz.tools` nennen – `PostSync` verwirft Bilder und Beiträge von anderen Hosts.
- **Punkt 1, Beiträge:** gebaut 2026-12-31, PR #123. `limit` nimmt ChurchTools bis 200 an (gemessen).
- **Punkt 2, kleine Ergänzungen:** gebaut 2026-12-31, PR #121 (Link am Termin, Kartenlink) und #122 (Treffpunkt, Knopf, alle Homepages).
  Treffpunkte ab Werk aus und dann auch nicht gespeichert. **Noch offen:** Kartenlink am Treffpunkt der Gruppe
  (`MapLink::forAddress()`, sobald #121 und #122 in `main` sind); Kalendername je Einbindung abschaltbar. Beides sowie Link und
  Treffpunkt noch nicht mit echten Daten geprüft: Im Testsystem trägt kein Termin einen Link und keine Gruppe einen Treffpunkt.

Gesichtet bis `1.38.0-kbg.26` (2026-12-23). Der Fork zweigt bei 1.38.0 ab, ein Autor: GitHub `@jannes-it`; Issues und Diskussionen
sind dort abgeschaltet, Kontakt daher per Issue bei uns. GPL-2.0 wie wir – rechtlich dürften wir übernehmen, wir fragen aus
Anstand trotzdem. **Ideen übernehmen, Code nicht:** neu bauen, nach „drei Wege, ein Verhalten“, mit
`Co-authored-by: jannes-it <87732187+jannes-it@users.noreply.github.com>` im umsetzenden Commit. Neue Attribute in
`docs/COMPATIBILITY.md`; was bestehende Seiten sichtbar ändern würde, ist zuerst aus.

**Passt zu unserem Konzept** – vorgesehene Reihenfolge (Punkt 3 vorgezogen, weil es nun jemanden zum Testen gibt):

1. **Beiträge ausbauen** (kbg.26): Finder nach Gruppe, weitere Beiträge nachladen, Zahl der vorgehaltenen Beiträge einstellbar
   (heute fest 30, im Fork 1 bis 100). Benennung nach dem Gegenstück bei Terminen und Gruppen. Steht nicht in der Liste von Issue #72.
2. **Kleine Ergänzungen, gesammelt:**
   - Link-Feld des Termins als Knopf „Weitere Informationen“ (kbg.6–8, 14). Am 2026-09-01 verworfen, seit 2026-12-25 wieder offen.
   - Treffpunkt der Gruppe aus `information.groupPlaces` (kbg.3/4). Vorher klären, welche Adressen öffentlich sein dürfen
     (Hauskreise treffen sich oft privat).
   - Google-Maps-Link am Ort in Termin- und Gruppen-Popup (kbg.11). Der Link führt erst beim Klick zu Google – im Text sagen.
   - Kalendername (kbg.10/12) und Gruppenknopf „In … ansehen“ (kbg.2) abschaltbar.
   - `[ctp_groups]` ohne `homepage` zeigt alle angehakten Homepages (kbg.5). Heute klappt das nur, wenn genau eine angehakt ist;
     bei mehreren löst `GroupSettings::resolveHomepageId()` nichts auf.
3. **Weiterleitende Instanzen** (kbg.1): Manche Instanzen antworten unter `<name>.church.tools` mit 302 auf einen anderen Host
   (z. B. `*.krz.tools`); wegen `'redirection' => 0` scheitern dann Verbindungstest und Abgleich ganz. Der Fork nimmt jeden
   Host mit Punkt – **bei uns Allowlist** (`Settings::INSTANCE_DOMAINS`: `church.tools`, `krz.tools`), damit der Key keinen
   beliebigen Host erreicht.
4. **Eigene Seiten für Gruppen und Beiträge** (kbg.18/19, kbg.26), samt Sitemap; dazu Terminseiten je Kalender abschaltbar.
   Größer, nur nach eigener Planung und für beide zusammen.

**Passt nicht** – nicht übernehmen:

- **Beiträge interner Gruppen** (kbg.26): Der Fork prüft nur noch die Sichtbarkeit des Beitrags, nicht mehr die der Gruppe. Bei uns
  bleibt es bei öffentlichen Gruppen (`docs/ENTSCHEIDUNGEN.md`).
- **iFrame-Seiten** `/churchtools-embed/…/` (kbg.24): viel Aufwand, eigene Angriffsfläche (Clickjacking, `postMessage`), bisher kein Bedarf.
- **Alias und Farbe je Gruppe, Farbe je Homepage** (kbg.25/26): erst, wenn es jemand wünscht.
- **Markdown in Beschreibungen per Regex** (kbg.5–13): bei uns seit 2.0.1 aus der Formatierung von ChurchTools.
- **Tag-Filter je Kalender** `tags="Kalender:Tag|Tag;12:Tag"` (kbg.15): unser `tags` (2.3.0) hat eine andere, zugesagte Syntax.
- **Avada-Titel und Flex-Breite** (kbg.16/17), **Eventfinder ohne Zeitraum** (kbg.10): zu speziell für die Seite des Forks.

**Bei uns schon gelöst:** Shortcodes außerhalb von `post_content` (kbg.23; 2.7.1 und 2.8.0), Zeitlimit für den Bilddownload
(kbg.23; 2.8.4), Änderungsdatum nicht bei jedem Abgleich (kbg.19; 2.0.1).

## Wegweiser ins Archiv

Kommentare im Code und ältere Texte nennen oft nur `plan.md` und ein Kürzel. Hier steht, wo es heute liegt.

| Datei | Inhalt |
| --- | --- |
| [`2026-08-grundlagen.md`](docs/archiv/2026-08-grundlagen.md) | „Was bereits funktioniert“, lokale Testumgebung, behobene Bugs („bug log“), alle ToDos unter „Funktional“: Design-Presets und Prototyp-Runden, Detailansicht, Übersicht („Welcome/Status-Seite“), Teilen, Kalenderdatei (`.ics`) |
| [`2026-09-ausbau-und-review.md`](docs/archiv/2026-09-ausbau-und-review.md) | Grillrunde 2026-09-01, API-Durchgang (Schritt 1–5), Sicherheits- und Datenschutz-Review (Phase 0–5), hervorgehobene Gruppen, Umzug des Repositorys, alter Wortlaut der Rahmendaten |
| [`2.0-bis-2.6.md`](docs/archiv/2.0-bis-2.6.md) | „Weg zu 2.0.0“, Gruppenfinder, Umsetzungsplan 2.0.0 (Phase A–F), Grillrunde 2.1, Anmeldung, Tags, Beiträge, Monatsansicht, Dienste im Termintitel |
| [`2.7-bis-2.9.md`](docs/archiv/2.7-bis-2.9.md) | Verbinden, „Shortcodes überall“, Korrekturen aus der Gesamtanalyse, Browsertests, Linter, Checkliste, Instanzname, Runde T5–T7 |
| [`2.10.md`](docs/archiv/2.10.md) | Barrierefreiheit (Messung, Z1–Z4), Aufteilung von `plan.md` (P1–P2), `raw_data` und Bildgrößen (R1–R2), Weg zum Login-Token (N4, umgesetzt) |

| Kürzel | Datei |
| --- | --- |
| G1–G5 (Gruppen) | `2026-09-ausbau-und-review.md` |
| 0.1–5.5 mit Punkt (Schritte des Reviews) | `2026-09-ausbau-und-review.md` |
| 2.0.1 und 2.1 bis 2.6 (Versionen), z. B. „2.1 – Anmeldung am Termin“, „2.5“ | `2.0-bis-2.6.md` |
| A1–F2 (Phasen von 2.0.0), Q1–Q17 (Grillrunde 2.1) | `2.0-bis-2.6.md` |
| V1–V5 (Verbinden), S1–S2, K1–K5, N1–N4 | `2.7-bis-2.9.md` |
| B1–B4 (Browsertests), L1–L4, E1–E2 (Checkliste), V1–V4 (Instanzname), W1–W4 | `2.7-bis-2.9.md` |
| Z1–Z4 (Barrierefreiheit), P1–P2 (Aufteilung von `plan.md`), R1–R2 (`raw_data`, Bildgrößen) | `2.10.md` |
| B…, C…, T… (Befunde der Gesamtanalyse) | [`docs/analyse.md`](docs/analyse.md) |

Zwei Abschnitte, auf die Kommentare noch zeigen, gab es schon vor dem Aufteilen nicht mehr: „Infrastruktur“ (jetzt „Verteilung“ oben) und „Zusätzlich zur Kalenderfarbe“.

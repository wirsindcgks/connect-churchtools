# ChurchTools Events – Projektstand

WordPress-Plugin, das Kalender-Events aus der ChurchTools API synchronisiert, lokal speichert, nach einstellbarer Frist wieder löscht und per Shortcode/Gutenberg-Block/WPBakery-Element anzeigt.

Was gilt und warum, steht in [`docs/ENTSCHEIDUNGEN.md`](docs/ENTSCHEIDUNGEN.md); neue Entscheidungen kommen dorthin.

## Rahmendaten

- **Aktueller Stand (2026-12-31)**: Version **2.12.0** veröffentlicht (Release-PR, Minor aus #131 und #133 bis #135: eigene Seiten für Gruppen und Beiträge samt Sitemaps – Details in [`2.12.md`](docs/archiv/2.12.md); DB 1.16.0). **Live seit 2026-12-31** (Nutzer: „Unser Prod ist aktualisiert“). `composer test` grün (1475 Tests), Browsertests grün (43), Integrationstests auf SQLite, MariaDB und MySQL. ChurchTools 3.140.2 geprüft, nichts Neues. Davor: Version **2.11.1** veröffentlicht (Release-PR, Patch aus #132: spitze Klammern im Seitentitel der Terminseite, Sicherheitskorrektur; DB 1.16.0). `composer test` grün (1404 Tests). ChurchTools 3.140.2 geprüft, nichts Neues. Die Gesamtanalyse zu 2.8.1 mit Stand je Befund liegt in [`docs/analyse.md`](docs/analyse.md). *Hier stehen nur die aktuelle und die vorige Version (seit 2026-12-24), Älteres im Changelog und in der Git-Geschichte.*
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

## Laufend: Neues Aussehen für das Backend

*Entwurf und Fragerunde am 2027-01-01. Anlass: Das Backend wirkt altmodisch. Vorbild ist die Ruhe von shadcn/ui, umgesetzt mit eigenem CSS:
kein React, keine neue Abhängigkeit. Zwei PRs nacheinander, erst Optik, dann Aufbau.*

**Entschieden vom Nutzer (2027-01-01):**

- **Reiter als graue Umschaltleiste,** ohne Linien, der aktive als weiße Fläche. Ersetzt „klassische Buttons ohne die neuen Styles“ vom
  2026-09-11; „keine Linien“ gilt weiter.
- **Hauptknöpfe, Schalter und Auswahl in der Farbe aus dem WordPress-Profil,** nicht im Violett des Plugins.
- **Kennzahlen nur, wo sie helfen:** Übersicht, Listen, Synchronisation.
- **So wenig Text wie möglich: höchstens ein Satz je Einstellung,** und nur, wo Überschrift und Beschriftung nicht reichen. Kein „Mehr dazu“,
  Erklärungen stehen in `docs/`. Hinweise zu Datenschutz und Datenverlust bleiben sichtbar, ebenfalls in einem Satz. *(verschärft am 2027-01-02)*

### PR 1: Optik

`assets/css/admin.css` und die Kopfzeile in `SettingsPage::renderPage()`. Felder, Namen und Speichern bleiben unverändert.

- Überschriften in normaler Schreibung, Felder und Knöpfe einheitlich gerundet, Blau nur für die Hauptaktion.
- Kennzahlen als eine geteilte Karte, Werte auf einer Linie, auch wenn eine Beschriftung umbricht.
- Tabellen mit feinen Zeilen statt Streifen. Links bleiben als Links erkennbar.
- Häkchen als Schalter, im HTML weiter `input type="checkbox"`. Auswahllisten (Kalender, Tags, Räume, Homepages) eigens ansehen.
- Speicherleiste schwebt nur bei ungespeicherten Änderungen, der Knopf bleibt immer erreichbar.
- Farbe: `--ctp-admin-accent` wird `var(--wp-admin-theme-color, #2271b1)`. WordPress 6.6 setzt die Variable im Backend noch nicht (nachgesehen
  am 2027-01-01), dort gilt das Standardblau. Hauptknöpfe färbt WordPress selbst, in jeder Version passend zum Profil.
- Das Symbol vor dem Seitentitel entfällt. „Tags“ bekommt die Speicherleiste, die alle anderen Reiter schon haben.
- Neuer Browsertest `tests-browser/admin.spec.js`: jeder Reiter bei vier Breiten ohne Überlauf, dazu Kontrast mit axe.
- `tests/Admin/SettingsPageTest.php` hält das alte Aussehen der Reiter fest (ab Zeile 388) und wird auf die neue Leiste umgestellt, nicht gelöscht.

*Nachtrag nach der Rückmeldung des Nutzers (2027-01-02): Schalter zu weit weg vom Namen, Kalenderraster zu dicht, insgesamt zusammengestückelt.*

- Räume und Tags als Liste statt Tabelle: Schalter und Name direkt nebeneinander, die ganze Zeile klickbar, auf breiten Seiten mehrspaltig.
  Homepages bleiben eine Tabelle, mit schmaler Schalterspalte.
- Kalenderkacheln entzerrt: höchstens drei je Reihe über die volle Breite, Kopf, Einstellungen und Shortcode als getrennte Abschnitte,
  „Zurücksetzen“ nur bei abweichender Farbe, das Hex-Feld zeigt auch bei Farbnamen aus ChurchTools einen Hex-Wert.
- Ein Hauptknopf je Seite: Wo gespeichert wird, sind „… laden“ und „Änderungen übernehmen“ Nebenknöpfe.

**Fertig, wenn** alle 20 Reiter bei 1440, 1024, 782 und 390 px ohne Überlauf sind, Tastaturfokus sichtbar ist, Text 4,5:1 und Bedienelemente 3:1
Kontrast haben, erzwungene Farben und reduzierte Bewegung funktionieren und zwei Farbschemata geprüft sind.

### PR 2: Aufbau

*Ziel (Rückmeldung vom 2027-01-02): Die Seiten sollen nicht mehr nach nacheinander angebauten Funktionen aussehen. Jede folgt demselben Bauplan:
ein Satz, worum es geht; der Inhalt; eine Karte je Thema; Hinweise direkt bei dem, was sie erklären; Stand und Nachladen immer an
derselben Stelle.*

*Begonnen am 2027-01-02 auf `feature/backend-aufbau`, gestapelt auf PR 1 (#147). Nach dessen Squash-Merge neu auf `main` setzen.*

**Bauplan einer Seite, von oben nach unten:**

1. Kopf: nur der Titel.
2. Reiter, darunter Kennzahlen, wo sie helfen. Dann Warnungen.
3. Ein gemeinsamer Rahmen (`.ctp-frame`) in voller Seitenbreite, auf jeder Seite gleich (Nutzer, 2027-01-02). Darin ein Abschnitt je Thema,
   durch Linien getrennt: Überschrift, höchstens ein Satz, darunter der Knopf („… laden“, „Jetzt synchronisieren“) mit seinem Stand, dann der
   Inhalt. Ein- und Auswahl als Kacheln, der Schalter direkt neben dem Namen. Schalter überall wie bei den Kalendern: eingeschaltet weiß
   ohne farbigen Rand, ausgeschaltet zurückgenommen (Nutzer, 2027-01-02). Der farbige Ring steht nur an der Auswahl „eine aus mehreren“.
   Rechts im selben Rahmen eine abgeteilte Spalte mit Vorschau, wo man einer Einstellung die Wirkung ansieht: Räume, Tags, Design. (Entwurf „A + C“, vom Nutzer gewählt am
   2027-01-02. Verworfen: Aktion im Seitenkopf, schlichte Liste auf voller Breite, zwei Spalten mit Überschrift links.)
4. Speicherleiste als Karte auf den Kanten des Rahmens, auch unter der Vorschau, immer am unteren Fensterrand, der einzige Hauptknopf auf Seiten zum
   Einstellen. Mit offenen Änderungen tönt sie sich leicht gelb, bis gespeichert oder alles wieder wie vorher ist (Nutzer, 2027-01-02). Seiten ohne Vorschau behalten die volle Breite, auch die Leiste.
5. Breite (Nutzer, 2027-01-02): Die Seite wächst mit dem Fenster bis 1760 px, die Vorschau von 340 auf 440 px, Kacheln stehen je nach Platz
   zu zweit oder zu dritt. Felder auf Einstellungsseiten stehen ab genügend Platz in zwei Spalten statt in einer langen Spalte mit Leere
   rechts. Lesetext bleibt auf Lesemaß.

**Stand 2027-01-02: umgesetzt und geprüft,** alle Reiter nach diesem Bauplan. Dazu Icons rechts in den Kacheln (Tür, Etikett in der Farbe des
Tags, Kalender in der Kalenderfarbe, Haus), die Übersicht dreispaltig, Knöpfe „Nach oben“ und „Nach unten“ im Design-Tab, und die Rückfrage,
bevor ein Knopf die Seite mit offenen Änderungen neu lädt. Höchstens ein Satz je Einstellung hält `tests/Admin/ShortTextTest.php` fest, den
Rahmen `tests-browser/admin.spec.js`. `docs/screenshots/` zeigt kein Backend, dort war nichts zu erneuern.

Bekannte Grenzen: Die Raumvorschau bietet höchstens sechs Räume als Buchung an. Ab 13 Tags sind die Kacheln kompakt, ohne Icon und damit
ohne Tag-Farbe.

## Offene Punkte

*Zusammengestellt am 2026-12-25 aus allen Abschnitten und am Code geprüft.*

**Wartet auf den Nutzer**

- [ ] **Login-Token ohne Admin-Rechte:** im Testsystem mit einem Benutzer mit wenigen Rechten nachsehen, ob „Mein Profil“ den Abschnitt „Login-Token“ zeigt (die Bilder in der Anleitung stammen von einem Admin-Konto). Wenn nicht: nötiges Recht in `docs/EINRICHTUNG.md`, Schritt 1, nennen.
- [ ] **Pflicht-Checks:** `browser` und `integration-db` ins Ruleset für `main`, wenn sie einige Wochen stabil gelaufen sind. Verlangt sind dort heute `lint`, `test`, `analyse`, `integration` und `build`.
- [ ] **Issue-Formulare ansehen** unter *Issues → New issue*; die Darstellung hat noch niemand geprüft.
- [ ] **Antwort von Jannes in Issue #72,** zweimal gefragt am 2026-12-31: Test an seiner `krz.tools`-Instanz (ob die Verbindung klappt und ob
  Bilder und Beiträge ankommen, `PostSync` verwirft andere Hosts als den der Instanz) und, seit dem Hinweis auf 2.12.0 am
  selben Tag, ob ihm an den eigenen Seiten etwas fehlt.
- [ ] **Eigene Seiten auf einer echten Website prüfen** (2.12.0): Vorschau beim Teilen in einem Messenger, Sperre für Suchmaschinen mit installiertem
  Yoast oder Rank Math, Elternseite mit Seitenbaukasten, `click` im echten WPBakery-Builder, Sitemaps in der Search Console.

**Technik, bei Gelegenheit**

- [ ] **Link am Termin und Treffpunkt der Gruppe mit echten Daten prüfen** (2.11.0): Im Testsystem trägt kein Termin einen Link und keine Gruppe einen Treffpunkt.
- [ ] **Kalendername je Einbindung abschaltbar** (Idee aus dem Fork, kbg.10/12); auf der Kachel geht es schon über *Design*.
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
- **Beiträge je Gruppe eigens abrufen:** wenn die neuesten Beiträge (seit 2.11.0 bis zu 100) nicht mehr reichen.
- **Farbe der Kategorie an den Knöpfen des Gruppenfinders:** wenn es jemand wünscht; ChurchTools liefert sie, der Finder zeigt sie nicht.
- **Protokoll als Datei exportieren:** wenn andere Gemeinden Unterstützung brauchen.
- **Weitere Felder der Detailansicht ausblendbar machen:** wenn es jemand braucht.
- **Anmeldeformular auf der Website:** nur nach eigener Grillrunde (Personendaten, Schreibrechte, Spamschutz).

## Ideen aus dem Fork `ev-kbg/connect-churchtools`

Gesichtet bis `1.38.0-kbg.26` (2026-12-23), Autor GitHub `@jannes-it`, einverstanden seit 2026-12-30 (Issue #72). Punkt 1 bis 3 sind mit 2.11.0
erschienen ([`2.11.md`](docs/archiv/2.11.md)), eigene Seiten für Gruppen und Beiträge mit 2.12.0 ([`2.12.md`](docs/archiv/2.12.md)). **Ideen übernehmen, Code nicht;** im umsetzenden Commit
`Co-authored-by: jannes-it <87732187+jannes-it@users.noreply.github.com>`, die Organisation `ev-kbg` nur im Text (GitHub kennt nur Benutzer als
Co-Autoren).

**Noch offen:**

- **Terminseiten je Kalender abschaltbar** (kbg.18): eigener kleiner Punkt, erst, wenn es jemand wünscht.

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
| [`2.11.md`](docs/archiv/2.11.md) | Ideen aus dem Fork: Beiträge ausbauen, Link und Karte am Termin, Treffpunkt der Gruppen, weiterleitende Instanzen (`krz.tools`) |
| [`2.12.md`](docs/archiv/2.12.md) | Eigene Seiten für Gruppen und Beiträge samt Sitemaps (Stücke A–D) |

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

# ChurchTools Events – Projektstand

WordPress-Plugin, das Kalender-Events aus der ChurchTools API synchronisiert, lokal speichert, nach einstellbarer Frist wieder löscht und per Shortcode/Gutenberg-Block/WPBakery-Element anzeigt.

Was gilt und warum, steht in [`docs/ENTSCHEIDUNGEN.md`](docs/ENTSCHEIDUNGEN.md); neue Entscheidungen kommen dorthin.

## Rahmendaten

- **Aktueller Stand (2026-12-31)**: Version **2.11.1** veröffentlicht (Release-PR, Patch aus #132: spitze Klammern im Seitentitel der Terminseite, Sicherheitskorrektur; DB 1.16.0). `composer test` grün (1404 Tests). ChurchTools 3.140.2 geprüft, nichts Neues. Davor: Version **2.11.0** veröffentlicht (Release-PR, Minor aus #120 bis #124: Ideen aus dem Fork von `@jannes-it` – Details in [`2.11.md`](docs/archiv/2.11.md); DB 1.16.0). **Live seit 2026-12-31** (Nutzer: „Prod ist aktualisiert“). `composer test` grün (1403 Tests), Browsertests grün (32), Integrationstests auf SQLite, MariaDB und MySQL. ChurchTools 3.140.2 geprüft, nichts Neues. Die Gesamtanalyse zu 2.8.1 mit Stand je Befund liegt in [`docs/analyse.md`](docs/analyse.md). *Hier stehen nur die aktuelle und die vorige Version (seit 2026-12-24), Älteres im Changelog und in der Git-Geschichte.*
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
- [ ] **Antwort von Jannes in Issue #72,** zweimal gefragt am 2026-12-31: Test von 2.11.0 an seiner `krz.tools`-Instanz (ob die Verbindung klappt und ob
  Bilder und Beiträge ankommen, `PostSync` verwirft andere Hosts als den der Instanz) und wofür er die eigenen Seiten nutzt (hilft, hält aber nichts auf), siehe
  „Eigene Seiten für Gruppen und Beiträge“.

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
erschienen ([`2.11.md`](docs/archiv/2.11.md)). **Ideen übernehmen, Code nicht;** im umsetzenden Commit
`Co-authored-by: jannes-it <87732187+jannes-it@users.noreply.github.com>`, die Organisation `ev-kbg` nur im Text (GitHub kennt nur Benutzer als
Co-Autoren).

**Noch offen:**

- **Eigene Seiten für Gruppen und Beiträge** (kbg.18/19, kbg.26), samt Sitemap: geplant, siehe nächster Abschnitt.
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

## Eigene Seiten für Gruppen und Beiträge

*Geplant am 2026-12-31, am selben Tag nach einem Blick auf eine Website mit dem Fork geändert: **zuerst die Gruppen,** Beiträge zurückgestellt.
Auftrag des Nutzers vom 2026-12-31: **alle vier Stücke planen und bauen,** also auch die Beiträge. Ein PR je Stück, aufeinander aufbauend; gemergt wird
erst nach seinem OK. Die Antwort von Jannes (Issue #72) kann den Plan noch verfeinern.*

**Zweck:** Gruppen und Beiträge bekommen wie Termine eine eigene Adresse, zum Verschicken mit eigener Vorschau und auf Wunsch für Suchmaschinen. Die
eigene Gemeinde braucht das gerade nicht; Jannes hat es in seinem Fork gebaut, also kann es auch anderen fehlen *(Nutzer, 2026-12-31)*.
**Nicht dabei:** interne Gruppen, Anmeldeformular, Terminseiten je Kalender, ein Direktlink zum Popup.

**Riskanteste Annahmen**

- *Jemand braucht die Seiten wirklich.* Für Gruppen **gemessen** (2026-12-31, öffentliche Website mit Fork `kbg.25`): 22 Gruppenseiten, für
  Suchmaschinen offen, in eigener Sitemap. Die Kacheln öffnen dort das Popup, und auf den 24 normalen Seiten führt sonst kein Link zu ihnen; der Zweck
  ist also wohl die Auffindbarkeit (**vermutet**). Meist rund 20 Zeichen Text, 21 von 22 nennen einen Ort, überwiegend öffentliche Gebäude. Für Beiträge
  **vermutet:** Ihre Seiten kamen erst mit `kbg.26`, und auf den 24 Seiten steht keine Beitragsliste.
- *Beiträge bleiben lange genug gespeichert.* Das Plugin hält nur die neuesten 30 (höchstens 100); fällt einer heraus, ist seine Seite weg.
  **Gemessen** an einer Gemeinde: elf Beiträge in gut zwei Jahren (2026-09), dort reicht es. Für aktivere Gemeinden **vermutet.**
- *Die Technik mit Elternseite trägt auch für Gruppen und Beiträge.* Bei den Terminen im Einsatz (`EventDetailPage`), für die anderen **vermutet;**
  das klärt Stück A.

**Entscheidungen**

- Ab Werk aus, ein Klick öffnet weiter das Popup, weil ein Update keine bestehende Seite ändert. *(Nutzer, 2026-12-31)*
- Seiten tragen `noindex`, bis der Betreiber sie freigibt, je ein Schalter für Gruppen und Beiträge: Gruppennamen nennen oft Personen, viele Texte sind
  sehr kurz, und Beiträge richten sich meist an die eigene Gruppe. *(Nutzer, 2026-12-31)*
- Reihenfolge: Gruppen samt Sitemap, dann Beiträge. *(Nutzer, 2026-12-31)*
- Adresse `/<elternseite>/<name>-<id>/` mit der ID aus ChurchTools. So bleibt sie nach einer Umbenennung gültig; ein alter Name leitet mit 301 weiter.
  *(Nutzer, 2026-12-31)*
- Gruppen und Beiträge brauchen je eine eigene Elternseite, eine andere als die der Termine. Ohne sie gibt es keine Seiten; eine Notlösung wie
  `/churchtools-termin/<id>/` kommt nicht dazu, weil sie auf Block-Themes nicht ins Theme passt. Der Pfad der gewählten Seite bestimmt die Adresse,
  am Feld steht ein Beispiel; ein freies Textfeld für den Pfad gibt es nicht. *(Nutzer, 2026-12-31)*
- Bedienung wie bei den Terminen: Einstellung und Attribut `click` (`default`, `popup`, `page`, `none`) in Shortcode, Block und WPBakery. *(Nutzer, 2026-12-31)*
- Treffpunkte stehen auf der Seite, wenn `show_places` an ist: Der Schalter ist ab Werk aus, wer ihn einschaltet, will sie zeigen. An der Freigabe für
  Suchmaschinen steht der Hinweis, dass sie dann auch dort zu finden sind. *(Nutzer, 2026-12-31)*
- In die Sitemap kommen freigegebene Gruppen mit Beschreibung, Zeit oder Ort; ganz leere Seiten nicht. *(Nutzer, 2026-12-31)*
- Eine Seite gibt es nur, solange die Gruppe auf einer angehakten Homepage steht bzw. der Beitrag öffentlich, gespeichert und nicht abgelaufen ist, sonst 404.
  *(Nutzer, 2026-12-31)*
- Die folgenden Punkte fielen beim Bauplan, *Vorschlag, noch nicht bestätigt*:
  - Mit gewählter Elternseite gibt es die Seiten auch beim Klickverhalten „Popup“: Der Verweis der Kachel führt dann dorthin statt nach ChurchTools
    (neuer Tab, ohne JavaScript). „Eigene Seite“ ohne Elternseite verhält sich wie „Popup“.
  - `noindex` auf drei Wegen: `wp_robots` (nach Yoast), `rank_math/frontend/robots` und der Kopf `X-Robots-Tag`, der von keinem SEO-Plugin abhängt.
  - Die Einstellungen stehen in einem eigenen Reiter „Eigene Seiten“ je Bereich.
  - Die Neuigkeiten einer Gruppe stehen nicht auf einer für Suchmaschinen freigegebenen Gruppenseite, solange Beiträge selbst nicht freigegeben sind.
  - Eine echte Unterseite der Elternseite geht vor, wenn ihr Pfad nur zufällig auf eine Nummer endet.
  - Ein Beitrag ohne Titel heißt auf seiner Seite „Beitrag“; die Kachel bleibt, wie sie ist.
  - Beitrags-Sitemap ohne Änderungsdatum, weil das Plugin nur das der Veröffentlichung kennt.

**A. Technik der Terminseite für alle drei** – hängt ab von: –

- Dateien: `Frontend/EventDetailPage.php`, `Frontend/DetailSeo.php`, neue gemeinsame Klasse, `tests/Frontend/`
- Fertig, wenn:
  - [x] Adressen, Titel, Canonical und Weiterleitungen der Terminseiten sind unverändert; die bestehenden Tests laufen ohne Anpassung ihrer Erwartungen.
  - [x] Echte Unterseiten einer Elternseite bleiben erreichbar (Test).
- Nur echt prüfbar: Terminseite auf einer Website mit Seitenbaukasten

**B. Gruppenseiten** – hängt ab von: A

- Dateien: `Groups/GroupSettings.php`, `Frontend/GroupListRenderer.php`, neue Seitenklasse, Vorlagen `group-*`, Block, WPBakery, `docs/GRUPPEN.md`,
  `docs/COMPATIBILITY.md`
- Fertig, wenn:
  - [x] Ohne Einstellung ist die Ausgabe von `[ctp_groups]` unverändert (Test).
  - [x] Umbenannte Gruppe: Die alte Adresse leitet auf die neue weiter. Nicht mehr freigegebene Gruppe: 404 (Test).
  - [x] Die Seite trägt `noindex`, bis sie freigegeben ist (Test). Yoast und Rank Math nur über ihre Filter geprüft, nicht installiert.
  - [x] Einen Treffpunkt nennt sie nur mit `show_places` (Test).
  - [x] Dieselbe Elternseite zweimal zu wählen, wird mit einer Meldung abgelehnt (Test).
- Nur echt prüfbar: Vorschau beim Teilen in einem Messenger

**C. Sitemap der Gruppen** – hängt ab von: B

- Dateien: `Frontend/EventSitemap.php`, neue Klasse für die Gruppen, `docs/COMPATIBILITY.md`
- Fertig, wenn:
  - [x] Nur freigegebene Gruppen mit Beschreibung, Zeit oder Ort stehen darin, der Ort zählt nur mit `show_places` (Test).
  - [x] Ohne Freigabe ist die Datei leer und fehlt in der `robots.txt` (Test).
  - [x] Sie nennt kein Änderungsdatum, weil das Plugin für Gruppen keins kennt.
- Nur echt prüfbar: Einlesen in der Search Console

**D. Beitragsseiten** – hängt ab von: C

- Dateien: `Posts/PostSettings.php`, `Frontend/PostListRenderer.php`, neue Seitenklasse, Vorlagen `post-*`, Block, WPBakery, `docs/BEITRAEGE.md`,
  `docs/COMPATIBILITY.md`
- Fertig, wenn:
  - [x] Ohne Einstellung ist die Ausgabe von `[ctp_posts]` unverändert (Test).
  - [x] Ein abgelaufener oder herausgefallener Beitrag und ein ausgeschalteter Abgleich ergeben 404 (Test).
  - [x] Die Seite trägt `noindex`, bis sie freigegeben ist (Test), und nennt keinen Verfasser.
  - [x] Freigegebene Beiträge stehen in einer eigenen Sitemap (Test).
  - [x] An der Zahl der vorgehaltenen Beiträge steht, dass ältere Seiten verschwinden.
- Nur echt prüfbar: Vorschau beim Teilen in einem Messenger

**Offen:** Die Vorschläge aus dem Bauplan bestätigt der Nutzer mit den PRs.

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

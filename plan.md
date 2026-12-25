# ChurchTools Events – Projektstand

WordPress-Plugin, das Kalender-Events aus der ChurchTools API synchronisiert, lokal speichert, nach einstellbarer Frist wieder löscht und per Shortcode/Gutenberg-Block/WPBakery-Element anzeigt.

Was gilt und warum, steht in [`docs/ENTSCHEIDUNGEN.md`](docs/ENTSCHEIDUNGEN.md); neue Entscheidungen kommen dorthin.

## Rahmendaten

- **Aktueller Stand (2026-12-24)**: Version **2.9.1** veröffentlicht (Release-PR, Patch aus #98: Instanzname, Key an seiner Instanz, CI gegen MariaDB und MySQL – Details unter „Instanzname, echte Datenbank und Kleinigkeiten“; DB unverändert 1.14.0). **Live seit 2026-12-24** (Nutzer: „Prod aktualisiert“). `composer test` grün (1258 Tests), Integrationstests auf SQLite, MariaDB und MySQL (21), Browsertests grün (8). ChurchTools 3.140.2 geprüft, nichts Neues. Offen: N4 (Weg zum Login-Token). Davor: Version **2.9.0** veröffentlicht (Release-PR, Minor aus #96: Checkliste zur Einrichtung, verständliche Fehlermeldungen – Details unter „Checkliste und Fehlermeldungen“; DB unverändert 1.14.0). **Live seit 2026-12-24** (Nutzer: „Prod aktualisiert“). `composer test` grün (1212 Tests), Browsertests grün (8). ChurchTools 3.140.2 geprüft, nichts Neues. Offen: N4 (Weg zum Login-Token). Die Gesamtanalyse zu 2.8.1 mit Stand je Befund liegt in [`docs/analyse.md`](docs/analyse.md). *Hier stehen nur die aktuelle und die vorige Version (seit 2026-12-24), Älteres im Changelog und in der Git-Geschichte.*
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

- [ ] **N4 – Weg zum Login-Token** (= B3 in `docs/analyse.md`). Zuerst klären: der genaue Klickweg in der aktuellen ChurchTools-Oberfläche und welches Recht er braucht (Bildschirmfoto vom Testsystem). Danach `docs/EINRICHTUNG.md`, Schritt 1 als nummerierter Weg mit Bild ohne echte Namen und ohne sichtbares Token; im Reiter *Verbindung* (`SettingsPage::renderApiKeyField()`) ein Satz mit Link dorthin; `readme.txt` (FAQ) und `.pot` nachziehen. *Fertig, wenn* jemand ohne Vorwissen damit bis „Verbindung testen“ kommt.
- [ ] **Pflicht-Checks:** `browser` und `integration-db` ins Ruleset für `main`, wenn sie einige Wochen stabil gelaufen sind. Verlangt sind dort heute `lint`, `test`, `analyse`, `integration` und `build`.
- [ ] **Issue-Formulare ansehen** unter *Issues → New issue*; die Darstellung hat noch niemand geprüft.
- [ ] **Fork-Ideen:** Antwort in Issue #72 steht aus, siehe unten.

**Technik, bei Gelegenheit**

- [ ] **Spalte `raw_data` entfernen.** Sie wird geschrieben, aber nirgends angezeigt; braucht eine neue `DB_VERSION`.
- [ ] **C6 – Große Klassen teilen:** `SettingsPage` (2197 Zeilen), `SyncEngine` (1545), `DesignTab` (1137). Reiter und Inline-Skript sind seit 1.39.0 herausgelöst (5.1 im Archiv, dort noch als offen angekreuzt).
- [ ] **`ImageSizeBackfill` kennt nur Terminbilder.** Hebt jemand `CardImage::SIZES_VERSION` an, bekommen Bilder von Gruppen und Beiträgen die neuen Größen nicht.
- [ ] **Barrierefreiheit:** Z1–Z4 fertig, wartet auf das Release 2.10.0 (mit Satz in der Upgrade Notice, siehe unten); danach ins Archiv.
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

## Barrierefreiheit (gemessen, geplant und freigegeben 2026-12-25)

Maßstab ist WCAG 2.2, Stufe AA, für alles, was Besucher sehen. Kommt als eine Minor, 2.10.0, ohne Schema und ohne neue Option.

**Gemessen** in einer Wegwerf-Installation (WordPress 7.2, Twenty Twenty-Five, erfundene Daten samt hellgelbem Kalender `#f5c518`): alle acht Ansichten bei 1440 und
390 px, die vier Vorlagen, Popups und Terminseite mit axe-core 4.14; dazu Tastatur, Ansagen, 320 px Breite, 200 % Schrift und größere Textabstände mit einem eigenen Skript.

| Befund | Wo | WCAG |
| --- | --- | --- |
| **Helle Kalenderfarben sind als Schrift nicht lesbar.** Gelb 1,5:1, Orange 2,5:1, Rot 3,5:1 statt 4,5:1. Auch der Fokusrahmen nimmt die Farbe: Gelb 1,6:1 statt 3:1. | Kalenderetikett, „Ganztägig“, Plätze, Tag `basic`, Knopf im Eventfinder | 1.4.3, 1.4.11 |
| **Knapp zu wenig Kontrast** schon in der Vorgabe: Plätze an Gruppen 4,24:1, Tags `amber` und `lime` 4,39:1. | Gruppen, Tags | 1.4.3 |
| **Vergangene Termine** im laufenden Monat stehen mit 55 % Deckkraft (aus dem CSS gelesen, nicht gemessen). | Monatsansicht | 1.4.3 |
| **Das Popup hat keinen Namen.** Ein Vorleseprogramm sagt nur „Dialog“. | alle Popups | 4.1.2 |
| **„Weitere Termine laden“ verliert den Fokus.** Der Knopf wird gesperrt, der Fokus fällt auf den Seitenanfang; wer mit der Tastatur arbeitet, beginnt von vorn. | Liste, Kacheln | 2.4.3 |
| **Filter, Suche und Nachladen bleiben stumm.** Weder die neue Anzahl noch „Keine Termine gefunden“ wird angesagt. | Werkzeugleiste, Eventfinder | 4.1.3 |
| **Fokus im Import-Menü unsichtbar:** weißer Rahmen auf weißem Grund. | Popup, Terminseite | 2.4.7 |
| **Zeilen der Liste sind keine Listeneinträge,** obwohl der Behälter eine Liste ist. | Liste, „Nächster Termin“ | 1.3.1 |
| **Einträge im Monatsraster sind 18 px hoch** statt 24 px, wenn sie keine Uhrzeit tragen. | Monatsansicht | 2.5.8 |

**In Ordnung:** Reihenfolge und Fokus beim Tabben, Popup mit Enter und Escape samt Rückkehr zum Auslöser, Fokus auf den Monatsnamen nach dem Blättern, kein seitliches Scrollen bei
320 px, 200 % Schrift und größeren Textabständen, erzwungene Farben, reduzierte Bewegung.

**Nicht gemessen:** WPBakery, das Backend, andere Vorleseprogramme als VoiceOver. Dunkle Themes kamen mit Z2 und Z3 dazu, VoiceOver mit Z4. Die Überschriften springen von h1 auf h3; das ist kein Verstoß und bleibt, weil die passende Stufe von der
Seite abhängt.

**Entschieden (Nutzer, 2026-12-25): Schrift in Kalenderfarbe nach a)**

- **a) Nur dunkler, wo es nötig ist.** Farben mit genug Kontrast bleiben unverändert, die übrigen werden für Schrift und Fokusrahmen so weit abgedunkelt, bis 4,5:1 erreicht ist:
  Gelb wird `#896e0d`, Orange `#a35918`, Rot `#c3302d`. Hintergrund, Rand und Farbstreifen behalten die echte Farbe.
- *Verworfen:* b) Schrift immer in der Textfarbe der Website, Kalenderfarbe nur noch als Fläche und Rand. Einfacher, ändert aber jede Seite.
- a) ändert bestehende Seiten ebenfalls sichtbar, wo die Farbe zu hell ist. Das ist eine bewusste Ausnahme von „Ein Update ändert keine bestehende Seite“ und bekommt einen Satz in der Upgrade Notice.

**Pakete,** je ein PR; Z1 und Z3 der Umsetzer, Z2 bleibt bei Opus:

- [x] **Z1 – Tastatur und Ansagen** (2026-12-25; dabei behoben: Wer während des Nachladens filterte, bekam ungefilterte
  Termine angehängt. Die Monatszahl kommt als `count` vom Endpunkt).
  - `openDetailModal()` setzt `aria-labelledby` auf den Titel im Popup (Termine bekommen dort eine ID, Gruppen und Beiträge haben sie) und nimmt es ohne Titel wieder weg.
  - Nachladen: `aria-disabled` plus Sperre im Skript statt `disabled`; danach Fokus auf den ersten neuen Termin. Bei einem Fehler bleibt er auf dem Knopf.
  - Eine immer vorhandene, unsichtbare Zeile mit `role="status"` je Einbindung: „12 Termine“, „Keine Termine gefunden“, „8 weitere Termine geladen“; ebenso bei Gruppen. Texte übersetzbar
    aus PHP, bei der Suche erst nach der Tipppause. Die sichtbare Meldung bleibt, bei Gruppen ohne ihr bisheriges `role="status"`, sonst käme sie doppelt.
  - Import-Menü: Fokusrahmen in der Buttonfarbe `--ctp-color-button-strong`.
  - `role="listitem"` an den Zeilen in `event-list-items.php` und `event-upcoming.php`; dort steigt `@version` auf 2.10.0.
  - *Tests:* Browsertests für Dialogname, Fokus nach dem Nachladen (auch am Ende der Liste und bei einem Fehler) und die Ansagen; PHP-Tests für Rollen und Texte. Gegenprobe: Jeder scheitert ohne die Änderung.
- [x] **Z2 – Farben und Größen** (2026-12-25). Abweichend: eigene Klasse `Frontend\AccentColor`, gerechnet gegen 18 % (so stark tönt „Warm“), Gelb wird `#876c0d`. Fünf Tag-Farben statt zwei.
  Dazu gekommen: Schrift auf gewählten hellen Kalenderknöpfen, Randtage im Monat, „Anmelden“ bei ausgebuchten Terminen, dunkle Themes (Knöpfe auf dem Grund statt auf Weiß, hellere Tags).
  Die Hauptfarbe eines Themes wird nicht nachgerechnet, weil Themes `--ctp-accent` selbst setzen dürfen.
  - Neu in `CardDesign`: eine reine Funktion, die zu Farbe und Grund die lesbare Schriftfarbe liefert, gerechnet gegen die dunkelste Tönung (14 %). Grund ist die Grundfarbe des Themes, sonst Weiß;
    auf dunklem Grund wird aufgehellt.
  - Ausgabe als `--ctp-accent-text` neben `--ctp-accent`, im CSS mit Rückfall auf `--ctp-accent`: Eigene Vorlagenkopien sehen aus wie bisher. Die Variable wird nicht zugesagt.
  - Tags `amber` und `lime` etwas dunkler, vergangene Termine über die gedämpfte Farbe statt über Deckkraft, Einträge im Monatsraster mindestens 24 px hoch.
  - Setzt eine überschreibbare Vorlage `--ctp-accent` selbst, steigt ihre `@version`. Vorher prüfen, ob sich das an einer Stelle im Renderer lösen lässt.
  - *Tests:* Tabelle aus Farben und Gründen mit gerechnetem Kontrast, unveränderte Ausgabe bei ausreichendem Kontrast. Vorher-nachher-Bilder bei 390, 1440 und 1920 px.
- [x] **Z3 – Absichern und beschreiben** (2026-12-25; dazu eine dunkle Palette im Testtheme).
  - `axe-core` als eigene Dev-Abhängigkeit (liegt über andere Pakete schon im Lockfile). Ein Browsertest prüft alle Ansichten und je ein Popup auf Verstöße gegen A und AA; `seed.php` bekommt dafür Tags,
    Anmeldung, einen hellen Kalender und Beiträge.
  - `docs/GUT-ZU-WISSEN.md` und `readme.txt`: was geprüft ist und was von Theme und Inhalten abhängt, ohne Zusage einer Konformität. `docs/ARCHITECTURE.md` und „Offene Punkte“ nachziehen.
- [x] **Z4 – Einmal mit VoiceOver durchgehen** (Nutzer, 2026-12-25, Safari auf dem Mac, erfundene Daten): elf Schritte durch Liste, Suche, Nachladen, Popup, Monat und Gruppenfinder, ohne Befund.

**Reihenfolge:** Z1, Z2, Z3, Z4. Z3 kommt nach Z2, weil der Test sonst rot wäre.

**Fertig, wenn:** axe in allen gemessenen Ansichten keinen Verstoß gegen A oder AA meldet, die Handproben oben bestehen, je PR alle Prüfungen und CI-Jobs grün sind und der `pruefer` durch ist.
Den Zeitpunkt des Releases bestimmt der Nutzer.

## `plan.md` aufteilen (geplant und freigegeben 2026-12-25)

Der offene Rest von Analysebefund T1. Zwei PRs, nur Dokumentation, kein Release. Beides bleibt bei Opus.

**Vorab gemessen (2026-12-25):**

- 450 KB, 1590 Zeilen, davon 60 länger als 1000 Zeichen. Seit dem 1. Dezember haben 68 von 74 Commits die Datei geändert.
- Nur rund 20 KB sind aktuell: Stand, Rahmendaten, Konventionen, die Fork-Ideen und das laufende Vorhaben. Der Rest ist erledigt. **Acht Kästchen sind noch offen,** davon sind zwei
  überholt (Hauptversionen der Composer-Pakete: bis auf PHPCS 4 erledigt; Download-Zähler: kein Handlungsbedarf) und eins ist zurückgestellt (signierte Updates).
- „Was bereits funktioniert“ ist veraltet (nennt sieben Reiter und zwei CI-Jobs). `docs/ARCHITECTURE.md` beschreibt dasselbe aktuell.
- Rund 20 Kommentare im Code verweisen auf `plan.md`, oft nur mit Kürzel („G3“, „2.5“), drei davon in Vorlagen. `docs/` ist nicht im ZIP, und kein Test liest `plan.md`.

**Danach gibt es:**

| Datei | Inhalt | Größe |
| --- | --- | --- |
| `plan.md` | Stand, Rahmendaten, Konventionen, offene Punkte, laufendes Vorhaben, Wegweiser ins Archiv | höchstens 25 KB |
| `docs/ENTSCHEIDUNGEN.md` | Was gilt und warum, je Entscheidung ein bis drei Sätze mit Datum und Verweis ins Archiv | höchstens 25 KB |
| `docs/archiv/` | Alles Erledigte im Wortlaut, vier Dateien, vorhandene Einträge werden nicht mehr geändert | rund 430 KB |

- [x] **P1 – Erledigtes ins Archiv, im Wortlaut.** *Umgesetzt 2026-12-25.*
  - Vier Dateien, Überschriften unverändert: `2026-08-grundlagen.md` („Was bereits funktioniert“ bis „Funktional“), `2026-09-ausbau-und-review.md` („Weiterentwicklung nach 1.9.0“ bis
    „Gruppen: einzelne hervorheben“, dazu der Umzug des Repositorys), `2.0-bis-2.6.md`, `2.7-bis-2.9.md` (bis einschließlich der Runde T5 bis T7). Jede beginnt mit zwei Sätzen: Archiv, Stand von damals, Aktuelles steht
    in `plan.md`.
  - `plan.md` bekommt oben „Offene Punkte“: Kästchen, die noch gelten, und was in erledigten Abschnitten als offen oder zurückgestellt steht (rund 30 Stellen, jede einzeln gegen den heutigen Code
    prüfen; Erledigtes nicht übernehmen). Unten der Wegweiser: Kürzel wie G1–G4, N4, 5.1, „2.5“ und ihre Archivdatei.
  - **Kommentare im Code bleiben,** wie sie sind: Der Wegweiser löst sie auf, und Vorlagen müssten sonst ihre `@version` heben.
  - `CLAUDE.md`: Verweise auf „Konventionen“ und „Review vom 2026-09-14“ prüfen. Neue Regel: Ein erledigtes Vorhaben zieht mit dem Release, das es ausliefert, ins Archiv um.
  - Per Skript verschieben, nicht abtippen. **Fertig, wenn** jede Zeile des alten Stands in genau einer Datei steht (maschinell verglichen, bewusste Änderungen als Liste), alle relativen Links stimmen und
    `composer test` grün ist.
- [x] **P2 – `docs/ENTSCHEIDUNGEN.md`.** *Umgesetzt 2026-12-25.*
  - Aus dem Archiv ziehen, was heute noch bindet, nach Themen: Datenhaltung, ChurchTools-API und Token, Datenschutz, Darstellung, Backend, Kompatibilität, Verteilung und Updates, Werkzeuge. Dazu „Bewusst nicht“
    (z. B. WordPress.org, Custom Post Types, anonymer Betrieb, signierte Updates).
  - Jeder Eintrag wird am heutigen Code geprüft. Überholtes bleibt im Archiv. Was schon in `CLAUDE.md`, `ARCHITECTURE.md` oder `COMPATIBILITY.md` steht, wird verlinkt statt wiederholt.
  - Unsichere Einträge kommen als Liste zum Nutzer, statt geraten zu werden.
  - `CLAUDE.md` und die Beschreibung am Anfang von `plan.md`: Neue Entscheidungen kommen künftig dorthin. `docs/analyse.md`: T1 auf erledigt.

**Verworfen:** nur löschen und auf die Git-Geschichte verweisen (Suchen im Projekt und die Verweise im Code liefen ins Leere); ein Archiv je Version (über 40 Dateien); beides in einem PR (Verschieben und
Umschreiben wären in der Durchsicht nicht zu trennen).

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

| Kürzel | Datei |
| --- | --- |
| G1–G5 (Gruppen) | `2026-09-ausbau-und-review.md` |
| 0.1–5.5 mit Punkt (Schritte des Reviews) | `2026-09-ausbau-und-review.md` |
| 2.0.1 und 2.1 bis 2.6 (Versionen), z. B. „2.1 – Anmeldung am Termin“, „2.5“ | `2.0-bis-2.6.md` |
| A1–F2 (Phasen von 2.0.0), Q1–Q17 (Grillrunde 2.1) | `2.0-bis-2.6.md` |
| V1–V5 (Verbinden), S1–S2, K1–K5, N1–N4 | `2.7-bis-2.9.md` |
| B1–B4 (Browsertests), L1–L4, E1–E2 (Checkliste), V1–V4 (Instanzname), W1–W4 | `2.7-bis-2.9.md` |
| B…, C…, T… (Befunde der Gesamtanalyse) | [`docs/analyse.md`](docs/analyse.md) |

Zwei Abschnitte, auf die Kommentare noch zeigen, gab es schon vor dem Aufteilen nicht mehr: „Infrastruktur“ (jetzt „Verteilung“ oben) und „Zusätzlich zur Kalenderfarbe“.

# Analyse von Connect ChurchTools

Geprüft am 2026-12-23: Version 2.8.1, Commit `dfc53ea`. Gegenstand waren Code, Bedienung, Toolset und Funktionsumfang. Stand der Umsetzung: Version 2.9.1.

> **So ist der Bericht zu lesen:** Die Befunde beschreiben Version 2.8.1. Was seither behoben ist, steht in der folgenden Übersicht und an der jeweiligen Überschrift. Links auf Code führen zum geprüften Commit, damit die Zeilennummern stimmen.

## Stand der Umsetzung

| Befund | Stand |
| --- | --- |
| C1 Gleiche Adresse für gleichnamige Termine | behoben in 2.8.2 |
| C2 Endpunkt füllt `wp_options` | behoben in 2.8.2 |
| C3 Abo zeigt abgewählte Kalender | behoben in 2.8.2. Eine unbekannte Kalenderangabe zeigt weiter alle *aktiven* Kalender, damit bestehende Abos nicht leer laufen. |
| C4 Raumangaben verschwinden bei Fehlern | behoben in 2.8.2. Die Störung steht weiterhin nur im Protokoll, nicht in der Übersicht. |
| C5 Tests für Nachladen und Browser | behoben in 2.8.4 |
| C6 Sehr große Klassen | offen |
| C7 Unbemerkte Datenbankfehler | behoben in 2.8.3 |
| C8 Kleinere Punkte im Code | behoben in 2.9.1. Berichtigt: `EventFormatter::dateRange()` bleibt, weil kopierte Vorlagen in Themes es aufrufen. |
| B1 Führung nach dem Verbinden | behoben in 2.9.0. Einbindungen in Widgets und Theme-Vorlagen erkennt die Checkliste nicht. |
| B2 Sofortlauf bei neuer Kalenderauswahl | behoben in 2.8.2 |
| B3 Weg zum Login-Token | umgesetzt 2026-12-25, noch ohne Release |
| B4 Installation ohne `vendor/` | behoben in 2.8.3 |
| B5 Eigene Domains | behoben in 2.9.1: Andere Adressen werden abgelehnt und gemeldet, nicht unterstützt. |
| B6 Technische Fehlermeldungen | behoben in 2.9.0 |
| T1 Widersprüche in `plan.md` | behoben am 2026-12-25: Erledigtes in `docs/archiv/`, Entscheidungen in `docs/ENTSCHEIDUNGEN.md` |
| T2 CI mit MySQL und Mindestversion | behoben in 2.9.1 |
| T3 npm-Meldungen | behoben in 2.8.3 |
| T4 Linter und Verkleinerung | behoben in 2.8.5. `frontend.js` ist weiterhin eine einzige Datei. |
| T5 Release-Aufwand | behoben am 2026-12-24: `bin/set-version.php` setzt alle Versionsstellen. `update.json` zeigt weiterhin rund eine Minute auf ein noch fehlendes ZIP, bewusst so belassen. |
| T6 Veraltete Werkzeuge | behoben am 2026-12-24: PHPUnit 12.5, PHPStan 2.4 auf Stufe 8, „Tested up to: 7.2“. PHPCS bleibt auf 3.13, bis WPCS die 4 erlaubt. |
| T7 Kleinere Punkte im Toolset | `CLAUDE.md` im ZIP behoben in 2.8.3, `playwright` in 2.8.4, `make-pot` am 2026-12-24 durch WP-CLI ersetzt |
| Zeitlimit für den Bildimport (3.4) | behoben in 2.8.4 |

**Belegstufen:** *Nachgestellt* = in einer Wegwerf-Installation (WordPress 7.2, SQLite, gespielte ChurchTools-Antworten) ausgeführt. *Am Code belegt* = gelesen, nicht ausgeführt. *Vermutet* = plausibel, aber nicht bewiesen; steht gesammelt am Ende der Befunde.

**Aufwand:** S = kleine, örtliche Änderung; M = mehrere Dateien samt Tests; L = eigenes Vorhaben.

## 1. Gesamturteil (zu Version 2.8.1)

Das Plugin ist in gutem Zustand und für seinen Zweck ungewöhnlich sorgfältig gebaut. Eine kritische Lücke wurde nicht gefunden. SQL, Ausgaben, Rechteprüfung und Umgang mit dem API-Key sind solide. Drei Befunde sind hoch: Gleichnamige Termine am selben Tag teilen sich eine Adresse, ein öffentlicher Endpunkt kann die Datenbank aufblähen, und das Kalender-Abo gibt abgewählte Kalender bis zum nächsten Abgleich weiter aus. Alle drei lassen sich ohne Umbau beheben. Die Grundarchitektur sollte bleiben, ein Umstieg auf Custom Post Types lohnt nicht. Neue Nutzer kommen durch die Einrichtung, werden aber zwischen „verbunden“ und „erster Termin sichtbar“ zu wenig geführt. Das Toolset ist stark bei der Lieferkette, testet aber weder MySQL noch die zugesagte Mindestversion von WordPress. Die größte Last für die Pflege sind sehr große Dateien, ein 407 KB großer Plan mit widersprüchlichen Angaben und die hohe Zahl an Releases. Als Nächstes zählen Korrekturen und Vereinfachung mehr als neue Funktionen.

## 2. Die fünf wichtigsten Befunde

| | Befund | Schwere | Aufwand |
| --- | --- | --- | --- |
| **C1** | Der 9-Uhr- und der 11-Uhr-Gottesdienst haben dieselbe Adresse. Seite, Teilen-Link und Kalender-Import des späteren zeigen den früheren. | hoch | M |
| **C2** | Ein öffentlicher Endpunkt legt für jede Anfragevariante einen eigenen Cache-Eintrag in `wp_options` an. | hoch | S–M |
| **C3** | Das Kalender-Abo liefert Termine eines abgewählten Kalenders weiter aus, bis zum nächsten Abgleich. | hoch | S |
| **C4** | Scheitert nur der Abruf der Raumbuchungen, verschwinden alle Raumangaben von der Website. | mittel | S–M |
| **T1** | `plan.md` enthält überholte Angaben zu Testsystem und Mindestversionen. | mittel | S |

## 3. Befunde

### 3.1 Code

#### C1 – Gleichnamige Termine am selben Tag teilen eine Adresse · hoch · Aufwand M · behoben in 2.8.2

- **Beleg (nachgestellt):** [EventSlug.php:23–37](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventSlug.php#L23) bildet die Adresse aus Titel und Datum. [`findBySlug()`](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventDetailPage.php#L541) liefert den ersten Treffer. Termine um 9 und 11 Uhr erhielten beide `/termine/gottesdienst-26-12-2026/`, und beide führten auf 9 Uhr. In der Sitemap standen 100 Einträge mit nur 50 verschiedenen Adressen. Der Import von dieser Adresse enthält nur den früheren Termin.
- **Auswirkung:** Besucher speichern oder teilen die falsche Uhrzeit. Das betrifft Seiten mit gesetzter Elternseite, also die in der Anleitung beschriebene Einrichtung. Auch das Popup ist betroffen, weil sein Import dieselbe Adresse nutzt ([EventIcs.php:75](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventIcs.php#L75)).
- **Einordnung:** Der Code nennt das eine „bewusste Grenze“ für einen „seltenen Fall“. Bei zwei Gottesdiensten am Sonntag ist es der wöchentliche Normalfall.
- **Lösung:** Nur bei einer Kollision die Uhrzeit anhängen (`gottesdienst-26-12-2026-1100`). Der früheste Termin behält die bisherige Adresse, damit alte Links gelten. Bei gleicher Uhrzeit zusätzlich die ID anhängen. Die Form in [COMPATIBILITY.md](COMPATIBILITY.md) ergänzen. Zu klären: Fällt der frühere Termin weg, darf die Adresse des späteren nicht wechseln.

#### C2 – Öffentlicher Endpunkt füllt `wp_options` · hoch · Aufwand S–M · behoben in 2.8.2

- **Beleg (nachgestellt):** [EventsEndpoint.php:60](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventsEndpoint.php#L60) nimmt ohne Anmeldung `limit` bis 500, `offset` bis 5000, `months` und freie Suchtexte an. Jede Kombination bekommt einen eigenen Eintrag ([EventQueryCache.php:255](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventQueryCache.php#L255)). Schon wenige hundert Varianten ergaben im Versuch einen zweistelligen Megabyte-Betrag.
- **Auswirkung:** Der Cache kann unbegrenzt wachsen. Abgelaufene Einträge räumt WordPress nur beim Zugriff oder beim täglichen Aufräumen weg. Mit einem externen Objekt-Cache liegt die Last dort statt in der Datenbank.
- **Verstärker:** Jede Zeile bringt `raw_data` mit, weil die Abfragen `SELECT *` nutzen ([EventRepository.php:437](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Db/EventRepository.php#L437)). Im Betrieb liest das Plugin diese Spalte nirgends, nur eine alte Migration ([Installer.php:528](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Db/Installer.php#L528)).
- **Lösung:** Nur die benötigten Spalten laden. Suchen nicht zwischenspeichern. `limit` und `offset` nur in Werten zulassen, die das Plugin selbst erzeugt, sonst nicht zwischenspeichern.

#### C3 – Kalender-Abo zeigt abgewählte Kalender · hoch · Aufwand S · behoben in 2.8.2

- **Beleg (nachgestellt):** Ohne Auswahl gibt [`requestedCalendars()`](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventFeed.php#L191) eine leere Liste zurück, und [Zeile 166](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventFeed.php#L166) liest damit alle gespeicherten Termine. Nach dem Abwählen eines Kalenders standen dessen 50 Termine weiter in `/churchtools-termine.ics`, ebenso bei `?kalender=gibtsnicht`. Liste und Nachlade-Endpunkt zeigten null.
- **Auswirkung:** Wer einen internen Kalender versehentlich aktiviert und wieder abwählt, hält ihn für entfernt. Die Termine bleiben öffentlich abrufbar, je nach Intervall bis zu einer Woche, und Kalenderprogramme haben sie dann schon geholt. Die Adresse antwortet auch bei ausgeschaltetem Abo-Knopf. Das widerspricht [readme.txt:211](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/readme.txt#L211) („verschwinden sofort von der Website“).
- **Lösung:** Eine leere Auswahl auf die aktiven Kalender auflösen, eine unbekannte auf „nichts“. Der Test [EventFeedTest.php:124](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/tests/Frontend/EventFeedTest.php#L124) hält das heutige Verhalten fest und muss sich ändern. Zusätzlich B2 umsetzen.

#### C4 – Fehler beim Raumabruf löscht alle Raumangaben · mittel · Aufwand S–M · behoben in 2.8.2

- **Beleg (nachgestellt):** [`lookUpRooms()`](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/SyncEngine.php#L578) fängt jeden Fehler ab und liefert eine leere Zuordnung. [`withRoom()`](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/SyncEngine.php#L1332) lässt den Ort dann leer, und das Speichern überschreibt den alten Wert. Nach einem HTTP 500 sank die Zahl der Termine mit Ort von 100 auf 0. Der Abgleich galt als fehlerfrei, nur das Protokoll enthielt eine Warnung.
- **Auswirkung:** Besucher sehen keinen Ort, bis ein Abruf wieder gelingt. Der Kommentar in Zeile 608 behauptet das Gegenteil.
- **Lösung:** Bei einem Fehler die gespeicherten Raumangaben behalten und die Störung in der Übersicht zeigen. Denselben „letzten guten Stand“ für Dienste im Titel nutzen: Dort fällt der Titel bei einem Ausfall des Feeds auf die Grundform zurück ([SyncEngine.php:800](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/SyncEngine.php#L800)).

#### C5 – Lücken bei kritischen Tests · mittel · Aufwand M · behoben in 2.8.4

- **Beleg:** Die 1133 PHP-Tests erwähnen `EventPager` nicht, obwohl er das Nachladen steuert ([EventPager.php:46](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventPager.php#L46)). Für das 1697 Zeilen lange [frontend.js](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/assets/js/frontend.js) gibt es einen einzigen Test (`bin/frontend-once.test.mjs`).
- **Auswirkung:** Fehler bei Popup, Filter oder Nachladen fallen erst im Browser auf. Das doppelte Laden aus 2.7.0 war so ein Fall.
- **Lösung:** Einheitentests für `EventPager`, dazu wenige Browsertests: Popup, Filter, Nachladen, Monat blättern. C1 bis C4 bekommen je einen Test.

#### C6 – Sehr große Klassen und parallele Logik · mittel · Aufwand L

- **Beleg:** [SettingsPage.php](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Admin/SettingsPage.php) hat 2055 Zeilen und 80 Änderungen, davon 29 in Korrektur-Commits. `SyncEngine` hat 1449 Zeilen, `EventRepository` 1240, `frontend.css` 3763. `GroupSync` und `PostSync` samt Reitern und Störungsmeldungen laufen in weiten Teilen parallel.
- **Auswirkung:** Die riskantesten Dateien sind zugleich die unübersichtlichsten. Korrekturen müssen mehrfach erfolgen.
- **Lösung:** Schrittweise und nur bei ohnehin anstehender Arbeit teilen. Zuerst AJAX-Aktionen und Sanitizer aus `SettingsPage`, dann Bildimport und Nebenabrufe aus `SyncEngine`.

#### C7 – Datenbankfehler beim Speichern bleiben unbemerkt · mittel · Aufwand S · behoben in 2.8.3

- **Beleg (am Code):** [`upsert()`](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Db/EventRepository.php#L36) wertet das Ergebnis von `$wpdb->query()` in den Zeilen 42 und 96 nicht aus.
- **Auswirkung:** Ein Abgleich kann Erfolg melden, obwohl Termine fehlen.
- **Lösung:** Rückgabewert prüfen, Fehler zählen und als Störung melden.

#### C8 – Kleinere Punkte · niedrig · Aufwand je S · behoben in 2.9.1

| Beleg | Auswirkung | Lösung |
| --- | --- | --- |
| [CalendarList.php:79](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/CalendarList.php#L79) schreibt nach einem API-Aufruf alle Einstellungen zurück, die davor gelesen wurden. | Gleichzeitig gespeicherte Eingaben können verloren gehen. | Einstellungen direkt vor dem Schreiben neu lesen. |
| `EventFormatter::dateRange()` ([Zeile 25](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Frontend/EventFormatter.php#L25)) und `deleteByEventId()` ([Zeile 1083](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Db/EventRepository.php#L1083)) werden nirgends aufgerufen. `searchUpcoming()` ([Zeile 893](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Db/EventRepository.php#L893)) und `RunLock::isHeld()` ([Zeile 119](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/RunLock.php#L119)) nutzen nur Tests. | Toter Code wird mitgepflegt. | Die ersten beiden löschen. `searchUpcoming()` löschen und seine Tests auf die echte Abfrage umstellen. |
| [uninstall.php](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/uninstall.php) löscht `ctp_tags_fetched` nicht (definiert in [TagList.php:28](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/TagList.php#L28)). | Eine Option bleibt nach der Deinstallation zurück. | Option ergänzen und die Liste der Optionen nur einmal führen. |
| [SettingsPage.php:616](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Admin/SettingsPage.php#L616) begrenzt den Zeitraum nur nach unten. | Ein Tippfehler löst sehr große Abrufe aus. | Obergrenze setzen, zum Beispiel 730 Tage. |

### 3.2 Bedienung

Durchgespielt wurden: Installation ohne Verbindung, verbunden ohne Kalender, erste Auswahl, Abgleich, Liste, Terminseite, Import und Abo.

#### B1 – Nach dem Verbinden fehlt die Führung · mittel · Aufwand M · behoben in 2.9.0

- **Beleg:** Ohne Verbindung weist die Übersicht gut auf den nächsten Schritt hin. Verbunden, aber ohne aktiven Kalender meldet die Störungsprüfung nichts (nachgestellt). „Jetzt synchronisieren“ antwortet als Erfolg: „Kein Kalender ist aktiv – die gespeicherten Termine wurden entfernt.“ ([SettingsPage.php:2007](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Admin/SettingsPage.php#L2007))
- **Auswirkung:** Neue Nutzer lesen eine Löschmeldung, obwohl nur ein Haken fehlt.
- **Lösung:** Eine Checkliste in der Übersicht: verbunden, Kalender gewählt, abgeglichen, eingebunden. Wenn nichts gelöscht wurde: „Noch kein Kalender aktiv“ mit Link zur Auswahl.

#### B2 – Neue Kalenderauswahl startet keinen Abgleich · mittel · Aufwand S · behoben in 2.8.2

- **Beleg (nachgestellt):** Nach dem Aktivieren und Abwählen eines Kalenders blieb der nächste Lauf beim regulären Termin in 3000 Sekunden. [Installer.php:75](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Db/Installer.php#L75) plant einen Sofortlauf nur bei Räumen und Diensten im Titel. Beim allerersten Speichern kann er als Nebenwirkung trotzdem starten.
- **Auswirkung:** Neue Termine erscheinen scheinbar nicht. Abgewählte bleiben in der Datenbank und wegen C3 im Abo.
- **Lösung:** Bei geänderter Auswahl einen Sofortlauf planen, wie bei Gruppen und Beiträgen.

#### B3 – Der Weg zum Login-Token fehlt · mittel · Aufwand S · umgesetzt 2026-12-25

- **Beleg:** [EINRICHTUNG.md:21](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/docs/EINRICHTUNG.md?plain=1#L21) und der Reiter *Verbindung* verlangen ein Login-Token, erklären aber nicht, wo man es in ChurchTools findet.
- **Auswirkung:** Das ist die schwierigste Stelle der Einrichtung, und gerade dort endet die Anleitung.
- **Lösung:** Schritte mit Bild ergänzen und aus dem Reiter verlinken. Den Weg vorher am Testsystem nachsehen.

#### B4 – Falsche Installation endet im schweren Fehler · mittel · Aufwand S · behoben in 2.8.3

- **Beleg (nachgestellt):** Ohne `vendor/` bricht WordPress mit `Class "ChurchToolsPlugin\Plugin" not found` ab ([churchtools-plugin.php:49](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/churchtools-plugin.php#L49)).
- **Auswirkung:** Wer „Source code (zip)“ lädt, legt die Website lahm. Die Anleitung warnt davor, der Code fängt es nicht ab.
- **Lösung:** Fehlt der Autoloader, nur einen Hinweis im Backend zeigen und nicht starten.

#### B5 – Eigene Domains werden still verfälscht · niedrig · Aufwand S · behoben in 2.9.1

- **Beleg (am Code):** [`sanitizeInstance()`](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Admin/SettingsPage.php#L760) entfernt Punkte. Aus `example.org` wird `exampleorg`.
- **Auswirkung:** Der Verbindungstest scheitert an einer Adresse, die niemand eingegeben hat.
- **Lösung:** Andere Hosts mit klarer Meldung ablehnen. Eine Unterstützung weiterer Hosts nur über eine feste Liste, wie in `plan.md` vorgesehen.

#### B6 – Technische Fehlermeldungen · niedrig · Aufwand S · behoben in 2.9.0

- **Beleg:** [Client.php:394](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Api/Client.php#L394) erzeugt „ChurchTools API error 401: …“.
- **Auswirkung:** Die Meldung ist englisch und sagt nicht, was zu tun ist.
- **Lösung:** Für 401, 403, 404, 429 und 5xx je einen deutschen Satz mit nächstem Schritt. Den Originaltext nur ins Protokoll.

### 3.3 Toolset

#### T1 – Plan widerspricht der Wirklichkeit · mittel · Aufwand S (Korrektur), M (Aufteilung) · teilweise behoben in 2.8.2

- **Beleg:** [plan.md:32](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/plan.md?plain=1#L32) beschreibt das Testziel überholt; spätere Abschnitte nennen das inzwischen vorhandene Testsystem. Die Zeile darunter nennt PHP 8.1 und WordPress 6.4, zugesagt sind 8.3 und 6.6. Die Datei ist 407 KB groß und wurde in 187 von 301 Commits geändert.
- **Auswirkung:** `CLAUDE.md` erklärt diesen Plan zum maßgeblichen Dokument. Wer sich danach richtet, arbeitet mit falschen Annahmen.
- **Lösung:** Beide Zeilen sofort berichtigen. Danach aufteilen: kurzer Stand mit offenen Punkten, Entscheidungen, Archiv.

#### T2 – CI prüft nicht die zugesagten Umgebungen · mittel · Aufwand M · behoben in 2.9.1

- **Beleg:** [ci.yml](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/.github/workflows/ci.yml) nutzt nur PHP 8.3 und das jeweils neueste WordPress mit SQLite. MySQL oder MariaDB, WordPress 6.6 und PHP 8.4/8.5 fehlen.
- **Auswirkung:** Fehler in echten Datenbanken oder der Mindestversion erreichen Nutzer. `plan.md` beschreibt bereits Unterschiede zwischen SQLite und MySQL.
- **Lösung:** Zwei Integrationsläufe: WordPress 6.6 mit PHP 8.3 und MariaDB, neuestes WordPress mit neuestem PHP und MySQL. Versionen festschreiben.

#### T3 – Sicherheitsprüfung für npm ist rot · mittel · Aufwand S · behoben in 2.8.3

- **Beleg:** `node bin/npm-audit.mjs` endete mit Ausgang 1: sechs Meldungen zu `domutils`, zwei davon hoch. `composer audit` war sauber.
- **Auswirkung:** Betroffen ist nur das Bauwerkzeug, nicht das ausgelieferte Plugin. Der wöchentliche Lauf dürfte aber scheitern und echte neue Meldungen verdecken.
- **Lösung (berichtigt):** Ein Update von `@wordpress/scripts` hilft nicht, auch 37.3 und 38.0.1 bringen die betroffene Version mit. Ein gezielter Override auf `domutils` 4.1.2 behebt die Meldungen; der Build läuft damit. Die überholte Ausnahme `GHSA-c6wh-w8c3-cv3g` in [audit-allowlist.txt:13](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/.github/audit-allowlist.txt#L13) entfernen.

#### T4 – JavaScript und CSS ohne Linter · mittel · Aufwand S–M · behoben in 2.8.5

- **Beleg:** Die CI prüft PHP mit PHPCS und PHPStan, `assets/js` und `assets/css` aber nicht. Der Bestand umfasst 57 KB und 138 KB, unverkleinert ausgeliefert (gepackt 18 KB und 42 KB).
- **Auswirkung:** Fehler und toter Code bleiben unbemerkt, Seiten laden mehr als nötig.
- **Lösung:** Die Linter aus `@wordpress/scripts` einschalten. Danach die Dateien durch den vorhandenen Build verkleinern, die Quellen bleiben lesbar.

#### T5 – Release-Aufwand und -Takt · mittel · Aufwand M · behoben am 2026-12-24

- **Beleg:** 301 Commits in rund vier Monaten, vier Releases allein am 2026-12-23. Die Version steht in Plugin-Kopf, Konstante, `readme.txt`, `CHANGELOG.md`, `.pot`, `update.json` und `plan.md`. Zwischen Merge und fertigem Release zeigt `update.json` auf ein noch fehlendes ZIP.
- **Auswirkung:** Viel Handarbeit je Version und ein kurzes Fenster, in dem Updates fehlschlagen.
- **Lösung:** Ein Skript setzt alle Versionsstellen. Kleine Änderungen bündeln, Korrekturen weiter sofort. Langfristig `update.json` erst nach dem Hochladen des ZIP veröffentlichen.

#### T6 – Veraltete Werkzeuge · niedrig · Aufwand M · behoben am 2026-12-24

- **Beleg:** PHPUnit 9.6 (aktuell 12.5), PHPCS 3.13 (4.0), PHPStan 2.3.7 (2.4.1). PHPStan läuft auf Stufe 5, auf Stufe 8 kämen 305 Meldungen. [readme.txt:5](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/readme.txt#L5) nennt „Tested up to: 7.1“, obwohl die Integrationstests schon auf 7.2 bestehen.
- **Auswirkung:** Der Rückstand wächst. Nutzer von WordPress 7.2 sehen den Hinweis „nicht getestet“.
- **Lösung:** „Tested up to“ nach einem Sichttest anheben. Werkzeuge in eigenen PRs, PHPStan stufenweise.

#### T7 – Kleinere Punkte · niedrig · Aufwand je S · behoben am 2026-12-24

| Beleg | Auswirkung | Lösung |
| --- | --- | --- |
| [release-excludes.txt](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/.github/release-excludes.txt) nennt `CLAUDE.md` nicht, aber `Start.txt`, das nicht mehr existiert. | Die interne Arbeitsanweisung landet im ausgelieferten ZIP. | `CLAUDE.md` ausschließen, alten Eintrag entfernen. |
| [bin/demo-screenshots.js:18](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/bin/demo-screenshots.js#L18) braucht `playwright`, das in `package.json` fehlt. | Das Skript läuft auf einem frischen Klon nicht. | Zusammen mit den Browsertests aufnehmen (C5). |
| `bin/make-pot.php` ist ein Eigenbau. | Zusätzlicher Pflegeaufwand. | Gegen `wp i18n make-pot` vergleichen und bei gleicher Ausgabe ersetzen. |

### 3.4 Vermutungen

- **Bildimport kann den Abgleich blockieren (mittel, S; behoben in 2.8.4).** [SyncEngine.php:1124](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/SyncEngine.php#L1124) lädt Bilder nacheinander ohne eigenes Zeitlimit, WordPress erlaubt 300 Sekunden je Bild. Die Sperre gilt nach 15 Minuten als verwaist ([RunLock.php:31](https://github.com/wirsindcgks/connect-churchtools/blob/dfc53ea1941a53f211b87fc10dd8cbd1c859836a/includes/Sync/RunLock.php#L31)). Bei langsamen Bildern könnte ein zweiter Lauf parallel starten oder PHP ohne gespeicherten Fehler abbrechen. Vorschlag: 30 bis 60 Sekunden je Bild und eine Obergrenze je Lauf.
- **Wirkung von C2 auf MySQL.** Gemessen wurde mit SQLite. Die Datenmenge dürfte ähnlich sein, die Antwortzeiten nicht.

### 3.5 Funktionsumfang

**Vorhanden**

| Bereich | Umfang | Bewertung |
| --- | --- | --- |
| Termine | Liste, Kacheln, nächster Termin, Monat; Filter, Suche, Tags, Nachladen | Kern des Plugins, vollständig. Behalten. |
| Termindetails | Popup, eigene Seite, Anmeldung mit Plätzen, Teilen, Import, Abo | Stark. C1 und C3 sind behoben. |
| Räume und Dienste | Raum als Ort, Dienste im Titel | Räume sind nützlich. Dienste im Titel hängen an einem Feed neben der API und sind anfällig. Behalten, nicht ausbauen. |
| Gruppen | Homepages, Finder, hervorgehobene Gruppen, freie Plätze | Guter Mehrwert. Behalten. |
| Beiträge | Kacheln, Anzeige im Gruppen-Popup | Schlank. Erst bei Nachfrage ausbauen. |
| Einbindung | Shortcode, drei Blöcke, WPBakery, Vorlagen | Shortcode und Blöcke behalten. WPBakery kostet 980 Zeilen Integration: pflegen, solange es im Einsatz ist. |
| Gestaltung | Vorgaben, Reihenfolge, Farben, Vorschau, eigene Vorlagen | Reichhaltig. Keine weiteren Schalter ohne konkreten Bedarf. |
| Betrieb | Protokoll, Website-Zustand, WP-CLI, Updates, Datenschutztext | Überdurchschnittlich. Behalten. |

**Mögliche Erweiterungen**

| Idee | Nutzen | Aufwand | Empfehlung |
| --- | --- | --- | --- |
| Einrichtungs-Checkliste (B1) | hoch | M | umgesetzt in 2.9.0 |
| Hinweis bei dauerhaft gestörtem Abgleich, per E-Mail und abschaltbar | hoch | S–M | als Nächstes |
| Weitere ChurchTools-Hosts über feste Liste | hoch für Betroffene | S–M | nach Messung an einer solchen Instanz |
| Link-Feld des Termins als Knopf | mittel | S | später; 2026-09-01 verworfen, weil das Feld ungenutzt war |
| Einzelner Termin oder Serie als Einbindung | mittel | M | später, passt zu Aktionsseiten |
| Ort der Gruppe und Kartenlink | mittel | S–M | später; der Link lädt erst beim Klick |
| Englische Oberfläche | mittel | M | wenn internationale Nutzer nachfragen |
| Suche in der Monatsansicht, Wochenansicht | gering | M | nur auf Nachfrage |
| Anmeldeformular direkt auf der Website | hoch, aber heikel | L | vorerst nicht: Personendaten, Schreibrechte, Spamschutz |
| Einbettung als iFrame auf fremden Seiten | gering | L | nicht bauen, solange niemand fragt |

Mehrere Ideen stammen aus einem Fork und stehen schon in `plan.md`. Dort wartet die Übernahme auf eine Antwort.

### 3.6 Grundsatzentscheidungen

| Entscheidung | Heute anders? | Lohnt der Umstieg? |
| --- | --- | --- |
| Eigene Tabelle statt Custom Post Type | Nein. Termine sind eine Kopie, Zeiträume lassen sich so schnell abfragen. | Nein. |
| Rohantwort in `raw_data` speichern | Ja, weglassen. | Ja. Seit 2.8.2 wird die Spalte nicht mehr mitgeladen, entfernt ist sie seit 2026-12-25 (kommt mit 2.10.1). |
| Adresse aus dem Titel ableiten | Ja, eine gespeicherte, eindeutige Adresse. | Vorerst reicht der Zusatz aus C1 (umgesetzt). |
| Eine Datei je JavaScript und CSS | Ja, Module mit Build. | Ja, schrittweise mit T4. |
| Eigene AJAX-Adresse statt REST | Ja, REST. | Nein, kein Nutzen für Besucher. |
| Updates über GitHub statt WordPress.org | Bei breiter Nutzung eher WordPress.org. | Heute nein. Neu prüfen, wenn fremde Installationen zunehmen. |
| Drei Einbindungswege | Heute nur Block und Shortcode. | Kein Rückbau, das bräche die Zusage bis 3.0. |

## 4. Was gut ist und bleiben soll

- **Sicherheit:** SQL durchgehend vorbereitet, Ausgaben maskiert, Admin-Aktionen mit Nonce und Rechteprüfung.
- **API-Key:** verschlüsselt gespeichert und nie an fremde Hosts weitergeleitet.
- **Datensparsamkeit:** Nur benannte Felder werden übernommen, keine Personendaten auf Vorrat.
- **Schutz vor leeren Antworten:** Termine und Gruppen verschwinden nicht nach einer einzelnen leeren Antwort. Für Raumangaben gilt das seit 2.8.2 ebenso (C4).
- **Eine Ausgabe für drei Einbindungswege** und eine schriftliche Kompatibilitätszusage.
- **Ohne JavaScript nutzbar:** Termine sind echte Links. In der geprüften Liste hatten alle Bilder ein Alt-Attribut, und keine ID war doppelt.
- **Lieferkette:** Actions auf Commits festgelegt, kleine Rechte, Herkunftsnachweis für das ZIP.
- **Schnelle Prüfungen:** 1133 Tests in unter einer Sekunde, dazu Linter und statische Analyse ohne Fehler.
- **Kurze, klare Nutzerdokumentation** und eine übersichtliche Verwaltung.

## 5. Maßnahmenplan

**Erledigt**

- 2.8.2: C1, C2, C3, C4, B2 und die falschen Zeilen aus T1.
- 2.8.3: C7, B4, T3 und `CLAUDE.md` im ZIP (T7).
- 2.8.4: C5, Zeitlimit für Bilder und `playwright` als Abhängigkeit (T7).
- 2.8.5: T4.
- 2.9.0: B1 und B6.
- 2.9.1: B5, C8 und T2.
- 2026-12-24, ohne eigenes Release: T5, T6 und der Rest von T7.
- 2026-12-25, wartet auf das nächste Release: B3 und das Entfernen der Spalte `raw_data`.

**Später**

1. C6: große Klassen bei Gelegenheit teilen.
2. Ausgewählte Funktionen aus Abschnitt 3.5.

**Bewusst nicht**

- Umstieg auf Custom Post Types oder REST.
- WPBakery vor Version 3.0 entfernen.
- Anmeldeformular mit Personendaten in WordPress.
- Große Neuschreibung oder PHPStan sofort auf höchster Stufe.
- Signierte Updates, solange kaum fremde Installationen bekannt sind; diese Entscheidung steht schon in `plan.md`.

## 6. Nicht geprüft

Das gilt für die Analyse von 2.8.1. Seit 2.8.4 prüfen Browsertests in der CI unter anderem Popup, Filter und Nachladen.

- **Echte Systeme:** keine Zugriffe auf ChurchTools, die Live-Seite oder die bestehende lokale Testumgebung. Alle ChurchTools-Antworten waren gespielt.
- **MySQL und MariaDB:** nur SQLite.
- **WordPress 6.6 und PHP 8.3/8.4:** lokal lief WordPress 7.2 mit PHP 8.5.
- **WPBakery:** nicht installiert, nur Code gelesen.
- **Browser:** Backend und Terminliste nur als Bildschirmfoto in Chrome. Popup, Tastaturbedienung, Safari, Firefox und Vorleseprogramme nicht durchgespielt.
- **Verbreitete Themes, SEO- und Cache-Plugins:** nicht getestet.
- **Bildimport und Laufzeit mit großen Datenmengen:** nicht gemessen.
- **GitHub-Einstellungen und echte CI-Läufe:** nur die Dateien im Repository.
- **Zugangsdaten:** Die Suche nach gängigen Mustern in der Git-Historie fand nichts. Eine Prüfung mit einem Spezialwerkzeug fand nicht statt.

### Ausgeführte Prüfungen (Version 2.8.1)

| Prüfung | Ergebnis |
| --- | --- |
| PHPUnit | 1133 Tests bestanden |
| Integrationstests | 13 bestanden (WordPress 7.2, SQLite) |
| PHPCS, PHPStan Stufe 5 | ohne Fehler |
| Node-Tests | 7 bestanden |
| Block-Build (in einer Kopie) | erfolgreich |
| `composer audit` | sauber |
| `bin/npm-audit.mjs` | rot, siehe T3 |

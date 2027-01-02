# Architektur

Dieses Dokument richtet sich an Entwickler. Wer das Plugin einrichten und
benutzen will, ist in der [README](../README.md) und der von dort verlinkten
[Anleitung](EINRICHTUNG.md) richtig, die vollständige
Optionsreferenz steht in [readme.txt](../readme.txt).

Anforderungen: WordPress ≥ 6.6, PHP ≥ 8.3.

## Datenhaltung

Eine eigene Tabelle `{prefix}ctp_events` statt eines Custom Post Type: die Daten sind eine Kopie eines externen Systems, werden nie in WordPress redaktionell bearbeitet und nach Ablauf wieder gelöscht – der CPT-Overhead (Revisionen, Meta-Tabelle, Autosaves, Editor-UI) hätte dafür keinen Gegenwert. Der Preis dafür: die Detailseite ist eine virtuelle Rewrite-Route ohne echten `WP_Post` (siehe `Frontend\EventDetailPage`).

Dieser Preis ist höher als er aussieht, und zwar auf Block-Themes. Die Route rendert auf `template_redirect` und beendet den Request dort – der Template-Loader läuft nie. In ihm sitzt aber `locate_block_template()`, und die Funktion hängt nebenbei das `<meta name="viewport">` an `wp_head` (seit WordPress 5.8) und lädt die Block-Vorlage des Themes. Beides fehlt dieser Seite deshalb: Das Viewport-Tag setzt `EventDetailPage::maybeRenderViewportMetaTag()` seit 1.4.0 selbst nach, Kopf- und Fußbereich kommen von `get_header()`/`get_footer()` – auf einem Block-Theme also aus `wp-includes/theme-compat/`, nicht aus dem Theme.

Seit 1.5.0 gibt es deshalb einen zweiten Weg, und er ist der empfohlene: Ist im Design-Tab eine **Elternseite** gesetzt (`detail_page_id`), liegen die Termine unter deren Adresse (`/termine/gottesdienst-06-09-2026/`) und werden zum *Inhalt* dieser Seite – `the_content` wird ausgetauscht, der Titel-Block unterdrückt, sonst rendert WordPress eine ganz gewöhnliche Seite. Damit ist der Absatz oben gegenstandslos: Es gibt einen echten `WP_Post`, der Template-Loader läuft, das Theme liefert Vorlage, Kopf- und Fußbereich und Viewport-Tag selbst. Die Architekturentscheidung „kein CPT" bleibt davon unberührt – der Termin bekommt keinen eigenen Beitrag, er leiht sich einen vorhandenen.

Der Slug ist eine Ableitung, keine Spalte: `sanitize_title(title)` plus Startdatum, bei gleichnamigen Terminen am selben Tag ab dem zweiten dazu die Uhrzeit und notfalls die `ct_event_id` (siehe `Frontend\EventSlug::suffixes()`). Rückwärts wird er über `EventRepository::findOnDate()` plus einen Vergleich in PHP aufgelöst – aus `sanitize_title()` führt kein Weg zurück, den SQL nachbilden könnte. Die alten `/churchtools-termin/<id>/`-Adressen antworten mit 301 auf die neue.

Eindeutig ist eine Zeile über `(ct_event_id, start_date)` – eine Terminserie („jeden Montag") liefert je Vorkommnis eine eigene Zeile mit derselben `ct_event_id`.

Die **Gruppen** (seit dem Reiter „Gruppen") liegen nicht in einer Tabelle, sondern in Optionen ohne Autoload: `ctp_group_settings` (Homepage-Auswahl, Intervall), `ctp_groups` (Gruppen je Homepage) und `ctp_group_images` (Gruppe → Anhang). Eine Homepage hat an der Referenzinstanz höchstens zwölf Gruppen, und es gibt weder Zeitfenster noch Paging, für die sich eine Tabelle lohnen würde. Ihre Bilder tragen den Merker `_ctp_group_source_image_url` statt `_ctp_source_image_url` – unter dem Merker der Terminbilder hielte `EventRepository::orphanedAttachmentIds()` sie für verwaist und löschte sie beim nächsten Termin-Sync.

Die **Beiträge** liegen ebenso in Optionen ohne Autoload: `ctp_post_settings` (Schalter, Intervall, Anzahl), `ctp_posts` (die neuesten Beiträge öffentlicher Gruppen, ab Werk 30, höchstens 100) und `ctp_post_images` (Bildadresse → Anhang – nach Adresse, weil ein Beitrag mehrere Bilder trägt). Ihre Bilder tragen den Merker `_ctp_post_source_image_url`, aus demselben Grund wie die Gruppenbilder.

Das Schema wird über `dbDelta()` gepflegt; `Db\Installer::DB_VERSION` löst das Upgrade beim nächsten Seitenaufruf aus, eine Reaktivierung ist nicht nötig.

Eine dritte Tabelle, `{prefix}ctp_log`, ist kein Datenbestand wie die beiden oben, sondern Betriebsspur: Sie hält fest, ob Migrationen, Synchronisation und Bild-Importe wirklich gelungen sind (siehe `Log`), und wird deshalb auch bei „Daten beim Deinstallieren behalten“ gelöscht.

## Klassen

| Klasse | Aufgabe |
| --- | --- |
| `Admin\SettingsPage` | Backend in fünf Bereichen, jeder eine eigene Unterseite im WordPress-Menü (`areas()`, `AREA_TABS`): Übersicht; Events (Terminliste, Kalender, Räume, Synchronisation, Einbinden); Gruppen (Gruppenliste, Homepages, Synchronisation, Einbinden – gerendert von `Admin\GroupsTab`, in derselben Reihenfolge wie bei den Events); Beiträge (Beitragsliste, Synchronisation, Einbinden – gerendert von `Admin\PostsTab`); Einstellungen (Verbindung, Design, Updates, Protokoll). Adressen immer über `tabUrl()`. Seit 1.39.0 hält `SettingsPage` nur noch den Rahmen (Menü, Reiterreihe, Statuszeile, Felder, gemeinsame Bausteine wie `renderStatStrip()`); die Reiter rendern eigene Klassen: `OverviewTab`, `EventsTab`, `CalendarsTab`, `RoomsTab`, `EmbedTab`, `DesignTab` (samt `registerFields()` und beiden Vorschauen), `UpdatesTab`, `LogTab`. Das Skript aller Bereiche steht in `assets/js/admin.js` (Nonces und Beschriftungen über `wp_localize_script()` als `ctpAdmin`), das der Design-Vorschau in `assets/js/admin-design.js`. |
| `Admin\SettingsSanitizer` / `ConnectionInput` / `SettingsAjax` | Seit 2.14 aus `SettingsPage` herausgelöst. `SettingsSanitizer::sanitize()` prüft alles, was in `ctp_settings` geht (Allowlist, fehlender Schlüssel heißt „unverändert lassen“). `ConnectionInput` hält Instanz und API-Key als Paar zusammen: Der gespeicherte Key geht nur an die gespeicherte Instanz (`effective()` beim Testen, `toStore()` beim Speichern). `SettingsAjax` trägt die sechs Admin-Aktionen, jede mit Nonce und `manage_options`. |
| `Admin\TemplateVersions` / `TemplateVersionNotice` | Jede überschreibbare Vorlage trägt im Kopf `@version x.y.z` (seit 1.39.0). Eine Kopie im Theme mit kleinerer oder ohne Angabe meldet ein Hinweis auf den Seiten des Plugins. Wer eine Vorlage so ändert, dass Kopien nachziehen sollten, hebt die Zeile auf die kommende Version an. |
| `Settings` | Die Option `ctp_settings`: Vorgaben, Lesen, Basis-Adresse, aktive Kalender. `writeUnsanitized()` schreibt frisch aus ChurchTools geholte Listen und Migrationen am Formular-Sanitizer vorbei, ohne dass der Aufrufer die Admin-Klasse kennen muss. |
| `Sync\CalendarList` / `ResourceList` / `ChurchAddress` | Abruf und Abgleich von Kalenderliste, Raumliste und Gemeindeanschrift – für die Knöpfe im Backend und für jeden Sync-Lauf, mit dem Schutz gegen leere Antworten. |
| `Api\Client` | REST-Client für die ChurchTools API (`Authorization: Login <token>`). Jeder Aufruf mit Key, ohne Key keiner; Weiterleitungen abgeschaltet (WordPress gäbe den Header sonst an den neuen Host weiter). |
| `Api\InstanceProbe` | Prüfung beim Verlassen des Adressfelds (`ctp_check_instance`): Antwortet dort ein ChurchTools? Fragt `/api/info` ohne Key und ohne Weiterleitungen, nur bei Hosts aus `Settings::INSTANCE_DOMAINS`. |
| `Security\ApiKey` | Woher der Key kommt: Konstante oder Umgebungsvariable `CTP_API_KEY` vor dem verschlüsselten Wert in `ctp_settings`; `isUsable()`, `decryptionFailed()`, `isOutdatedFormat()` (Key aus der Verschlüsselung vor 1.27.0, seit 2.0.0 nicht mehr lesbar – Meldung „neu eintragen“). |
| `Security\Crypto` | libsodium `crypto_secretbox`, Schlüssel per HKDF aus `AUTH_KEY` mit eigenem Kontext; nur die Form `ctp2:`; die alte AES-CBC-Form (`ctp1:`, ohne Präfix) liest es seit 2.0.0 nicht mehr. |
| `Sync\Markdown` | Markdown aus dem Editor von ChurchTools (Termin- und Gruppenbeschreibungen, Beiträge) als HTML: beim Abgleich ein Aufruf von `POST /markdown/convert` für alle Texte, gespeichert wird das HTML. Erwähnungen werden vorher zum Titel, Text mit HTML bleibt unverändert, ein Fehler lässt den Text stehen und hält den Abgleich nicht an. |
| `Sync\RunLock` | Atomare Sperre über `INSERT IGNORE` auf `wp_options` (nicht `add_option()`, das mit `ON DUPLICATE KEY UPDATE` schreibt), damit Termin-, Gruppen- und Beitrags-Abgleich nie doppelt laufen; Übernahme nach 15 Minuten, Freigabe nur mit eigenem Token. |
| `Sync\SyncEngine` | Per WP-Cron (`ctp_run_sync`) getriggerter Sync unter der Sperre `events`. Fängt eigene Exceptions ab und persistiert sie, damit ein unbeaufsichtigter Cron-Lauf nie fatalt. Gespeichert werden nur die Spalten, die das Plugin braucht, nicht die Antwort von ChurchTools (seit DB 1.15.0). |
| `Sync\OccurrenceMapper` / `ImageImport` | Seit 2.14 aus `SyncEngine` herausgelöst. `OccurrenceMapper::map()` macht aus einem Vorkommnis der API eine Zeile für `wp_ctp_events`, nur benannte Felder. `ImageImport` lädt Bilder in die Mediathek, für Termine, Gruppen und Beiträge. |
| `Groups\GroupSync` / `GroupSettings` | Per WP-Cron (`ctp_run_group_sync`, eigenes Intervall, nur geplant, solange eine Homepage aktiv ist) übernommener Abgleich der Gruppen-Homepages, mit API-Key und unter der Sperre `groups`. Welche Gruppen erscheinen, entscheidet die Homepage in ChurchTools; `normalizeGroup()` übernimmt nur benannte Felder, keine Leiter und keine Angaben über den API-Benutzer. `GroupSettings` ist eine eigene Option mit eigenem Sanitizer, siehe dort. |
| `Posts\PostSync` / `PostSettings` | Per WP-Cron (`ctp_run_post_sync`, eigenes Intervall, nur geplant, solange der Schalter an ist) übernommener Abgleich der Beiträge, mit API-Key und unter der Sperre `posts`. Nur Beiträge öffentlicher Gruppen, die für alle sichtbar sind, die die Gruppe sehen: als Filter im Abruf (`Client::getPublicPosts()`) und noch einmal an jedem Beitrag (`normalizePost()`), weil der Key mehr sieht als ein Besucher. Keine Verfasser, Kommentare oder Reaktionen. Ausgeschaltet zeigt `visiblePosts()` sofort nichts mehr, der nächste Lauf räumt Beiträge und Bilder ab. |
| `Admin\ConnectionCheck` | Zeilen unter „Verbindung testen": was der Key sieht, nur Anzahlen, nichts gespeichert. Beiträge nur, wenn ihr Abgleich an ist. |
| `Admin\SiteHealth` | Test und Bericht unter Werkzeuge → Website-Zustand, aus den Befunden von `SyncHealthNotice`, ohne Abruf bei ChurchTools. Der Bericht nennt weder Instanz noch Key noch Fehlertexte, weil er in Foren landet. |
| `Blocks\BlockPatterns` | Vorlagen für ganze Seiten im Block-Editor, zusammengesetzt aus den drei Blöcken. |
| `Cli\Command` | `wp churchtools sync` und `status`. |
| `Admin\PrivacyPolicy` | Textvorschlag für die Datenschutzerklärung über `wp_add_privacy_policy_content()`. |
| `Admin\GroupsTab` | Reiter „Gruppenliste", „Homepages", „Synchronisation" und „Einbinden" im Bereich Gruppen sowie das Gruppen-Panel der Übersicht – eigene Klasse statt weiterer Methoden in `SettingsPage`. Aufgebaut wie das Gegenstück bei den Events und über dieselben Bausteine gerendert (`renderSyncHead()`, `renderIntervalSelect()`, `renderOverviewRows()`, `renderQuicklinks()`, `lastSyncTone()`); `SyncHealthNotice::groupProblem()` meldet nach denselben Regeln wie `problem()`. Wer an einer Seite etwas ändert, zieht die andere mit. |
| `Frontend\GroupListRenderer` | Kachelraster der Gruppen (`[ctp_groups]`, `Blocks\GroupListBlock`, WPBakery), mit denselben Klassen und Design-Einstellungen wie die Terminkacheln (`EventListRenderer::designArgs()`). |
| `Admin\PostsTab` / `Frontend\PostListRenderer` | Bereich „Beiträge" (Beitragsliste, Synchronisation mit dem Schalter, Einbinden) und die Kacheln dazu (`[ctp_posts]`, `Blocks\PostListBlock`, WPBakery) – aufgebaut wie die Gruppen, mit denselben Klassen, ohne Auswahl-Reiter. |
| `Sync\RetentionCleanup` | Per WP-Cron (`ctp_run_retention_cleanup`) löscht abgelaufene Events nach konfigurierbarer Frist. |
| `Db\Installer` | Schema via `dbDelta()`, Cron-Zeitpläne (inkl. Umplanung bei Intervall-Wechsel). |
| `Db\EventRepository` | Sämtliche SQL-Zugriffe, inkl. der gefilterten Abfragen für die Admin-Events-Übersicht. |
| `Log` / `Db\LogRepository` | Protokoll für das, was sonst still bleibt (Fehler, Warnungen, eine Zusammenfassung je Lauf) - eigene Tabelle `wp_ctp_log`, drei Stufen, vier Bereiche. `Log` kennt die Datenschutzregeln (keine Personenverweise, kein Key, keine Adresse mit Abfrageteil) und feuert den Hook `ctp_log`; `LogRepository` kennt nur das SQL. Aufgeräumt täglich mit `Sync\RetentionCleanup` (30 Tage oder 1000 Einträge). |
| `Frontend\EventListRenderer` | Zentrale Rendering-Logik; wählt je nach `layout` eines von vier theme-überschreibbaren Templates. |
| `Frontend\EventWindow` / `EventPager` | Monatsfenster-Paging: welcher Zeitraum eine „Seite" ist und wie „Weitere Termine laden" weiterschaltet. |
| `Frontend\EventQueryCache` | Transient-Cache vor den Lese-Queries, invalidiert per Versionszähler nach jedem Sync. |
| `Frontend\EventSchema` | Strukturierte Daten (schema.org/Event als JSON-LD) neben dem Markup – eine `ItemList` je Ansicht, ein `Event` auf der Terminseite. |
| `Frontend\HostedPage` | Einzelansicht unter einer Elternseite, ohne Wissen über den Inhalt: Rewrite-Regel, Rückgabe echter Unterseiten an WordPress, Austausch von Inhalt und Überschrift, Canonical. Eine Instanz je Art; die Terminseite (`Frontend\EventDetailPage`), die Gruppen- und die Beitragsseite nutzen sie. |
| `Frontend\GroupDetailPage` / `DetailSlug` | Die eigene Seite je Gruppe (`/<elternseite>/<name>-<id>/`, seit 2.12): nur Gruppen angehakter Homepages, alter Name per 301, ab Werk `noindex`; Markup aus `GroupListRenderer::renderDetail()` und der Vorlage `group-page.php`. |
| `Frontend\PostDetailPage` | Die eigene Seite je Beitrag (seit 2.12): nur sichtbare, gespeicherte Beiträge, alter Titel per 301, ab Werk `noindex`; Markup aus `PostListRenderer::renderDetail()` und der Vorlage `post-page.php`. |
| `Frontend\DetailSeo` | Titel, Kurzbeschreibung, Vorschaubild, Canonical und auf Wunsch `noindex` einer solchen Seite – selbst geschrieben oder, wo Yoast/Rank Math im Haus sind, in deren Filter gereicht. |
| `Frontend\EventSitemap` | Eigene XML-Sitemap der Termine unter `/churchtools-termine-sitemap.xml`, angekündigt in der robots.txt. |
| `Frontend\DetailSitemaps` | Sitemaps der eigenen Seiten (`/churchtools-gruppen-sitemap.xml`, `/churchtools-beitraege-sitemap.xml`, seit 2.12), nur nach Freigabe für Suchmaschinen. |
| `Frontend\EventsEndpoint` | Öffentlicher, lesender AJAX-Endpunkt hinter dem Nachladen-Button (bewusst ohne Nonce, siehe Klassen-Docblock). |
| `Frontend\CardDesign` / `DetailDesign` | Übersetzen die Design-Tab-Einstellungen in CSS-Custom-Properties bzw. eine Feld-Reihenfolge. |
| `Frontend\AccentColor` | Macht aus einer Kalenderfarbe eine lesbare Schriftfarbe (4,5:1 auf ihrer stärksten Tönung) und liest den Grund aus der Palettenfarbe `base`. Wer in `frontend.css` stärker als 18 % tönt, zieht den Wert dort mit. |
| `Update\GitHubUpdateChecker` | Bindet `yahnis-elsts/plugin-update-checker` an die GitHub Releases dieses Repos. |

## Ein Renderer, drei Einbindungen

Shortcode, Gutenberg-Block und WPBakery-Element rufen alle `EventListRenderer::render()` mit demselben Argument-Array auf – neue Optionen müssen deshalb an drei Stellen durchgereicht werden (`Frontend\Shortcode`, `Blocks\EventListBlock`, `Integrations\WpBakeryIntegration`) und in `readme.txt` dokumentiert werden.

```
[ctp_events calendar="1,Gottesdienste" layout="grid" columns="3" finder="1" search="1"]
```

## Theme-Overrides

`yourtheme/churchtools-plugin/event-{list|grid|upcoming|month|detail}.php`, für die Gruppen `group-grid.php`, `group-featured.php` und `group-page.php` (der Button nach ChurchTools liegt in `partials/group-cta.php`), für die Beiträge `post-grid.php`, `post-featured.php` und `post-page.php` (das Popup in `partials/post-detail.php`). Die Zeile `@version` im Kopf jeder Vorlage sagt, mit welcher Plugin-Version sie zuletzt nachgezogen werden musste (siehe `Admin\TemplateVersions`). Die einzelnen Zeilen/Karten liegen in `partials/` und werden vom Nachlade-Endpunkt separat gerendert – ein eigenes Layout-Template sollte diese Partials weiterhin einbinden oder `paging="0"` setzen. Für die Monatsansicht gilt dasselbe mit `partials/event-month-grid.php`, das der Endpunkt beim Blättern und Filtern neu ausliefert.

## Auffindbarkeit

Drei Entscheidungen, die sich aus „kein Custom Post Type" ergeben und deshalb hier stehen:

**Der Klickauslöser ist immer ein `<a href>`** (`Frontend\ClickTrigger`), auch in der Voreinstellung „Popup". Ein `<button>` hat kein Ziel, dem ein Crawler folgen könnte, und der vorgerenderte Detailinhalt daneben steht in einem `<template>` – dessen Inhalt rendert kein Browser und liest keine Suchmaschine. Den Dialog macht `assets/js/frontend.js` daraus, erkennbar an `data-ctp-modal`; Modifier-Klicks bleiben dem Browser überlassen.

**Die strukturierten Daten hängen am Renderer, nicht am Template** (`EventListRenderer::render()`/`renderDetail()`): Jedes Layout-Template ist theme-überschreibbar, eine Kopie hätte den Block sonst still verloren. Nachgeladene Seiten bekommen keinen – sie entstehen erst nach einem Klick.

**Die Sitemap ist eine eigene Datei und kein Anbieter für `wp-sitemap.xml`.** Yoast und Rank Math schalten die WordPress-Sitemap ab; ein dort eingehängter Anbieter läge ausgerechnet auf den Seiten still, die am meisten Wert auf Auffindbarkeit legen. Ihre Rewrite-Regel hängt auf `init` mit Priorität 9, also vor `EventDetailPage::registerRewriteRule()`, das den Regelsatz bei Bedarf schreibt (`REWRITE_VERSION`). Die eigenen Seiten haben je Art eine weitere Datei (`Frontend\DetailSitemaps`, gleiche Hooks). Sie ist leer und fehlt in der robots.txt, bis die Seiten für Suchmaschinen freigegeben sind; bei Gruppen stehen darin nur Seiten mit Beschreibung, Zeit oder Treffpunkt, ohne Änderungsdatum.

**Markup und Skript müssen zusammenpassen, und das ist keine Selbstverständlichkeit.** Der Popup-Auslöser ist ein `<a href>`, den `frontend.js` an `data-ctp-modal` erkennt – laufen die beiden auseinander, führt der Klick zur Terminseite statt in den Dialog (neues Markup, altes Skript) oder tut gar nichts (altes Markup, neues Skript). Genau das passiert, wenn ein Optimierungs-Plugin `assets/js/frontend.js` in eine zusammengefasste Datei packt: Der Cache-Bruch über `?ver=CTP_VERSION` entfällt dann, und der Name der zusammengefassten Datei bleibt bei W3 Total Cache auch nach einer Änderung gleich (auf der Referenzinstanz beobachtet, 2026-09-04, mit `max-age` von einem Jahr). Die Ausnahme für diese Datei steht als Empfehlung im FAQ-Teil der readme.txt; wer das Frontend-JS ändert, sollte den Fall im Kopf behalten.

**Blöcke und Shortcodes nutzen denselben Handle** (`Frontend\Assets::registerHandles()`, die `block.json` nennen ihn statt der Datei): Unter eigenem Namen je Blockart lief `frontend.js` auf einer Seite mit mehreren Arten mehrfach, und „Weitere Termine laden“ hängte die Termine doppelt an. Die drei Listen-Renderer reihen Stylesheet und Skript beim Rendern selbst ein (`Assets::enqueue()`), damit auch Text-Widgets und `do_shortcode()` in Theme-Vorlagen Gestaltung und Popup haben; `maybeEnqueue()` prüft den Seiteninhalt nur vorab, damit das CSS im Kopf steht.

**SEO-Plugins** setzen Titel und Canonical selbst. Für Yoast (`wpseo_*`) und Rank Math (`rank_math/*`) reicht `DetailSeo` den Termin in deren Filter; die Registrierung kostet nichts, wenn das Plugin fehlt, weil der Hook dann nie ausgelöst wird. Andere SEO-Plugins werden nur *erkannt* (an ihren Konstanten), damit die eigenen Kopfzeilen nicht doppelt danebenstehen.

## Bewusste Grenzen

- **Eine ChurchTools-Instanz pro WordPress-Installation** (entschieden 2026-08-18). Kalender-IDs sind nur pro Instanz eindeutig; Mehrfach-Instanzen würden Schema, Settings und jede Shortcode-Option betreffen. Einstiegspunkt für eine spätere Änderung wäre `SettingsPage::OPTION_KEY` plus eine Instanz-Spalte in `ctp_events`.
- **Multisite ungetestet.** Die Tabelle hängt am Site-Präfix, eine netzwerkweite Aktivierung legt sie nicht für bestehende Sites an.
- **Keine REST-API, keine visuellen Regressionstests.** Die Barrierefreiheit prüft dagegen ein Browsertest mit axe-core (`tests-browser/accessibility.spec.js`).
- **SEO-Plugin-Verträglichkeit nur für Yoast und Rank Math.** Für SEOPress, AIOSEO und The SEO Framework bleiben Titel und Canonical einer Terminseite die der Elternseite; strukturierte Daten und Sitemap sind davon unberührt. Einstiegspunkt für eine Erweiterung ist `DetailSeo::register()`.
- **Der API-Key ist an `AUTH_KEY` gebunden** und überlebt einen Salt-Wechsel nicht – das ist Absicht (die Datenbank allein reicht nicht zum Entschlüsseln), wird erkannt und im Backend gemeldet.

## Entwicklung

```bash
composer install
composer lint     # PHPCS (PSR-12 + WordPress-Security/DB/I18n-Sniffs)
composer test     # PHPUnit

npm install
npm run lint           # ESLint und Stylelint (einzeln: lint:js, lint:css)
npm run build          # kompiliert alle drei Gutenberg-Blöcke
npm run start          # Watch-Modus für den Termin-Block
npm run start:groups   # Watch-Modus für den Gruppen-Block
npm run start:posts    # Watch-Modus für den Beitrags-Block
```

### Integrationstests

`tests-integration/` prüft gegen ein echtes WordPress, was die Nachbauten der Unit-Tests nicht zeigen. Die Installation ist eine Wegwerf-Installation: `bin/integration-setup.sh` löscht das Ziel und legt sie neu an.

```bash
bin/integration-setup.sh /pfad/zum/wegwerf-verzeichnis
CTP_WP_DIR=/pfad/zum/wegwerf-verzeichnis composer test:integration
```

| Variable | Wirkung |
|---|---|
| `CTP_WP_VERSION` | WordPress-Version, Standard ist die neueste |
| `CTP_DB_HOST` | MySQL oder MariaDB statt SQLite, Schreibweise wie `DB_HOST` (`host:port` oder `localhost:/pfad/zum/socket`) |
| `CTP_DB_NAME`, `CTP_DB_USER`, `CTP_DB_PASSWORD` | dazu die Datenbank; sie muss vorhanden und leer sein, sonst bricht das Skript ab |

In der CI läuft die Suite als Job `integration` mit SQLite und als Job `integration-db` mit WordPress 6.6 auf MariaDB 10.11 und WordPress 7.2 auf MySQL 8.4.

### Browsertests

`tests-browser/` prüft die Abläufe von `assets/js/frontend.js` mit Playwright in Chromium: Nachladen, Filter, Suche, Popup, Monatsansicht, zwei Listen auf einer Seite, Fehler des Endpunkts und den Gruppenfinder. Sie laufen gegen eine Wegwerf-Installation mit SQLite, ohne API-Key, ohne WP-Cron und ohne Abrufe nach außen; `seed.php` füllt sie mit erfundenen Daten und bricht in jeder anderen Installation ab. Den PHP-Server startet Playwright selbst.

```bash
CTP_WP_URL=http://127.0.0.1:8897 bin/integration-setup.sh /pfad/zum/wegwerf-verzeichnis   # löscht das Ziel
npx playwright install chromium                                                          # einmalig
CTP_WP_DIR=/pfad/zum/wegwerf-verzeichnis npm run test:browser
```

`accessibility.spec.js` lässt `axe-core` über jede Ansicht und die Popups laufen, bei 1280 und 390 px sowie bei 1280 px mit dunkler Palette (`?ctp_dunkel=1` im Testtheme), dazu die Terminseite, und erwartet keinen Verstoß gegen WCAG 2.2 A und AA. Was axe nicht entscheiden kann (`incomplete`, etwa Schrift über einem Bild), fällt nicht auf. Geprüft wird nur, was in `.ctp-events` steht. Ein Vorleseprogramm ersetzt das nicht.

`CTP_CHROMIUM` zeigt bei Bedarf auf einen schon vorhandenen Chromium. In der CI läuft das als Job `browser`, ohne Wiederholung bei Fehlern.

Für lokale Tests: Plugin-Ordner nach `wp-content/plugins/churchtools-plugin` verlinken/kopieren und aktivieren.

`vendor/` und `blocks/*/build/` sind bewusst nicht eingecheckt – ein reiner Source-Checkout ist deshalb nicht lauffähig. Der Release-Workflow (`.github/workflows/release.yml`) baut beides, verkleinert `assets/js` und `assets/css` in der Kopie (`bin/minify-assets.mjs`, gleiche Dateinamen) und hängt ein installierbares ZIP an das GitHub-Release.

## Screenshots fürs README

```bash
php bin/demo-screenshots.php   # baut docs/.demo/demo.html, demo-popup.html, die zwei Teilen-Seiten und das Anmelde-Popup
node bin/demo-screenshots.js   # macht daraus die PNGs in docs/screenshots/
```

Die Demo-Seiten entstehen **ohne WordPress**: Das PHP-Skript lädt denselben Stub-Bootstrap wie die Tests, baut erfundene Termine und bindet die Layout-Templates direkt ein. Das ist Absicht — aus einer echten Installation könnten Namen, Orte und Fotos einer Gemeinde in die Bilder geraten, und um eine einzelne Ansicht zu zeigen, müsste man dort globale Design-Einstellungen umstellen und hinterher zurücksetzen. Die Platzhalterbilder liegen als abstrakte Verläufe unter `docs/demo-assets/`.

Nach einer Design-Änderung im Frontend beide Schritte neu laufen lassen, sonst zeigt das README einen alten Stand — die Bilder altern still, gemerkt hat es zuletzt erst der nächste Lauf (der Eventfinder trug im README noch die Überschrift „Du suchst …", die im Plugin längst „Welche Angebote sprechen dich an?" heißt). Das Skript kennt außerdem die Argumente, die die Templates lesen: Kommt ein neuer `$args`-Schlüssel dazu, muss `ctp_demo_args()` ihn mitbringen, sonst bricht der Lauf ab. `docs/` ist von der Auslieferung ausgenommen (`.github/release-excludes.txt`), die Bilder landen also nicht im Update-Paket.

## Doku gehört zur Änderung

Was Anwender sehen, ist erst fertig, wenn es auch dort steht, wo Anwender nachsehen. Vier Stellen, jede mit eigenem Publikum:

| Stelle | Wer liest sie |
| --- | --- |
| `README.md` | Wer das Repo besucht, bevor er das Plugin installiert – nur der Überblick mit den Bildern aus `docs/screenshots/`, kurz halten |
| `docs/EINRICHTUNG.md`, `TERMINE.md`, `GRUPPEN.md`, `BEITRAEGE.md`, `GUT-ZU-WISSEN.md` | Wer nach dem Überblick tiefer einsteigt: die ausführliche Anwenderdoku, von der README verlinkt |
| `readme.txt` | Dieselben Leute im WordPress-Backend unter *Plugins → Details*, plus die vollständige Referenz aller Optionen. Dorthin kommt sie nicht von allein: `bin/make-update-json.php` schreibt ihre Abschnitte in `update.json`, WordPress zeigt eine `readme.txt` nur bei Plugins von wordpress.org an (seit 1.17.3, davor stand im Detailfenster nur der Changelog) |
| `CHANGELOG.md` | Wer wissen will, was ein Update ändert |
| Beschriftungen und Hilfetexte im Backend | Wer die Einstellung gerade vor sich hat |

Danach die Gegenprobe: Steht eine im Plugin sichtbare Beschriftung wörtlich in einer der Dateien, ändert sich mit ihr auch die Doku – und zeigt ein Screenshot die geänderte Ansicht, gehört ein neuer Lauf von `bin/demo-screenshots.*` dazu. Der Changelog-Eintrag allein reicht nicht: Er beschreibt die Änderung, nicht den Zustand, und wer eine Option nachschlägt, liest den Abschnitt darüber.

## Release

1. Erst die Texte schreiben: den Abschnitt `## [X.Y.Z] - JJJJ-MM-TT` oben in `CHANGELOG.md` und `= X.Y.Z =` unter `== Changelog ==` in `readme.txt`; dazu die Doku-Gegenprobe oben – README, `readme.txt` und Screenshots auf dem Stand der Version, die gleich hinausgeht.
2. `php bin/set-version.php X.Y.Z` setzt die Version in `churchtools-plugin.php` und `readme.txt` und erzeugt die Übersetzungsvorlage (`bin/make-pot.sh`) und `update.json` (`bin/make-update-json.php`) neu. Fehlt ein Text, ändert es nichts.
3. `composer test && composer lint` – `tests/Release/VersionConsistencyTest.php` prüft, dass alle Versionsangaben übereinstimmen.
4. Tag `vX.Y.Z` pushen – der Release-Workflow baut und veröffentlicht das ZIP.

Der Workflow hat zwei Jobs: `build` mit reinen Leserechten (Composer, npm, ZIP) und `publish` mit Schreibrecht, der kein Paket installiert, sondern das ZIP mit einem signierten Herkunftsnachweis versieht und mit `gh` veröffentlicht. Alle Actions stehen auf Commit-SHAs; Dependabot (`.github/dependabot.yml`) hält sie aktuell. Ein ZIP lässt sich prüfen mit:

```bash
gh attestation verify churchtools-plugin-vX.Y.Z.zip -R wirsindcgks/connect-churchtools
```

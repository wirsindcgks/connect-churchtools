=== Connect ChurchTools ===
Contributors: wirsindcgks
Tags: churchtools, calendar, events, sync
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 2.14.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Termine, Gruppen und Beiträge aus ChurchTools auf der eigenen WordPress-Website – einmal in ChurchTools gepflegt, auf der Website von selbst aktuell.

== Description ==

Connect ChurchTools ist ein unabhängiges Projekt und steht in keiner Verbindung zur ChurchTools Innovations GmbH, der Herstellerin von ChurchTools. ChurchTools ist eine Marke der ChurchTools Innovations GmbH.

Das Plugin gleicht ausgewählte Kalender, Gruppen-Homepages und auf Wunsch die Beiträge öffentlicher Gruppen regelmäßig ab und zeigt sie in fertig gestalteten Ansichten. Das Aussehen stellt man im Backend mit Live-Vorschau ein, ohne CSS.

* **Termine**: als Liste, Raster, „Nächster Termin“ oder Monat, mit Eventfinder, Suche und Tags. Serien kommen als einzelne Termine an, abgesagte verschwinden, vergangene räumen sich samt Bildern weg.
* **Termindetails**: als Popup oder eigene Seite, mit Anmeldung und freien Plätzen, auf Wunsch zum Teilen, als Kalenderdatei oder Abo.
* **Gruppen statt iframe**: mit Treffzeit, freien Plätzen und Gruppenfinder, auf Wunsch mit eigener Seite je Gruppe.
* **Beiträge als Neuigkeiten**: mit ganzem Text und Bildern im Popup oder auf einer eigenen Seite, auf Wunsch auch im Popup der Gruppe. Ab Werk aus.
* **Drei Wege zum Einbinden**: Gutenberg-Block, WPBakery-Element oder Shortcode, dazu fertige Vorlagen für den Block-Editor.
* **Gut für Suchmaschinen**: eigene Adresse je Termin, auf Wunsch auch je Gruppe und Beitrag, strukturierte Daten, Sitemaps; verträglich mit Yoast SEO und Rank Math.
* **Datensparsam**: Besucher laden nichts von ChurchTools oder Drittanbietern. Für die Datenschutzerklärung liegt ein Textvorschlag bereit.
* **Sicher angebunden**: Der API-Key liegt verschlüsselt in der Datenbank oder als Konstante `CTP_API_KEY` in `wp-config.php`.

*Verwendung* beschreibt jede Option, *FAQ* und *Datenschutz* beantworten häufige Fragen. Anleitung mit Bildern: https://github.com/wirsindcgks/connect-churchtools

== Installation ==

1. Unter https://github.com/wirsindcgks/connect-churchtools/releases/latest die Datei `churchtools-plugin-vX.Y.Z.zip` herunterladen – nicht „Source code (zip)“, darin fehlen die gebauten Bestandteile.
2. Unter Plugins → Installieren → Plugin hochladen installieren und aktivieren. Im Menü erscheint „ChurchTools“.
3. Einstellungen → Verbindung: Instanz-Namen (`musterkirche` für https://musterkirche.church.tools, bei Instanzen unter krz.tools die ganze Adresse `musterkirche.krz.tools`) und API-Key eintragen, dann „Verbindung testen“.
4. Termine → Kalender: „Kalender laden“ und die gewünschten anhaken, optional mit Farbe und Standardbild.
5. Übersicht: einmal „Jetzt synchronisieren“. Danach läuft der Abgleich von selbst.
6. Den Block „Termine (ChurchTools)“, das WPBakery-Element oder einen Shortcode einfügen. Fertige Beispiele stehen je Bereich unter „Einbinden“.

Die Übersicht zeigt diese Schritte als Checkliste, bis alles erledigt ist oder du sie ausblendest.

Neue Versionen meldet das Plugin selbst.

== Verwendung ==

Shortcode, Gutenberg-Block und WPBakery-Element bieten dieselben Optionen. Fertige Shortcodes mit den eigenen Kalendern, Gruppen und Beiträgen stehen im Backend unter „Einbinden“.

Seit 2.8 funktionieren die Shortcodes mit Gestaltung und Popup auch in Text-Widgets, in der Fußzeile und in Theme-Vorlagen, dort per `echo do_shortcode('[ctp_events layout="upcoming" limit="3"]');`.

= Termine: Shortcode =

`[ctp_events calendar="1,Gottesdienste" layout="grid" columns="3"]`

* `calendar` – Kalender-IDs und/oder -Namen, kommagetrennt (siehe Termine → Kalender). Leer = alle aktiven.
* `tags` – nur Termine mit mindestens einem dieser Tags, Namen und/oder IDs, z. B. `tags="Familie,Draußen"`. Es zählen nur Tags, die unter „Termine → Tags“ angehakt sind; trifft keiner, bleibt die Liste leer.
* `layout` – `list` (Standard), `grid`, `upcoming` oder `month`.
* `limit` – Obergrenze, Standard `0` = unbegrenzt. Bei `list`/`grid` nur ein Deckel je Nachlade-Schritt (die Menge bestimmt `months`), bei `upcoming` die Gesamtzahl samt großer Kachel (`0` = 10), bei `month` ohne Wirkung.
* `columns` – nur `grid`: höchstens so viele Spalten, 2–6 (Standard 3). Eine Kachel ist mindestens 240px breit; drei brauchen rund 790px, viele Themes geben dem Inhalt nur 650px. Abhilfe: siehe „Gutenberg-Block“.
* `click` – `default` (Standard, wie unter „Einstellungen → Design“), `popup`, `page` oder `none`.
* `filter` – `1` zeigt das Kalender-Dropdown, sobald das Ergebnis mindestens zwei Kalender enthält. Nicht bei `upcoming`.
* `finder` – `1` zeigt den Eventfinder und ersetzt `filter`. Nicht bei `upcoming`; bei `month` ohne Zeitraum-Knöpfe. Der frühere Name `eventfinder` gilt weiter.
* `search` – `1` zeigt das Suchfeld (Titel, Untertitel, Ort), mit `finder` darin. Nur `list`/`grid`.
* `month_dividers` – `1` gruppiert nach Monaten. Nur `list`/`grid`.
* `months` – Zeitraum pro Seite in Monaten, 1–24. Standard `0` = Einstellung unter „Einstellungen → Design“, Bereich „Listen“ (ab Werk 2). Nur `list`/`grid`.
* `paging` – `0` blendet „Weitere Termine laden“ aus (Standard `1`). Nur `list`/`grid`.
* `calendar_name` – `0` blendet den Kalendernamen an den Terminen dieser Einbindung aus. Standard `1` = wie unter „Einstellungen → Design“. Nicht bei `month`.

= Termine: Ansichten =

**Liste** – Zeilen mit Datum, Titel, Untertitel, Uhrzeit und Ort, der Kalendername rechts, auf schmalen Bildschirmen unter dem Text.

**Raster** – Kacheln mit Bild, Datum, Kalendername und kurzem Auszug; ohne Bild steht eine Fläche in der Kalenderfarbe.

**Nächster Termin** – eine große Kachel, darunter die folgenden Termine in Kurzform.

**Monat** – der laufende Monat als Kalenderraster; der Wochenbeginn folgt „Einstellungen → Allgemein → Woche beginnt am“.

* Blättern mit ‹ › und „Heute“, auch ohne JavaScript (`?ctp_month=JJJJ-MM`): nicht vor den laufenden Monat, nach vorn, solange Termine folgen, höchstens 24 Monate.
* Vergangene Tage sind ausgegraut und zeigen, was die Aufbewahrungsfrist noch gespeichert hält.
* Mehrtägige Termine stehen an jedem ihrer Tage, ab dem zweiten gestrichelt als „Fortsetzung“.
* Breit zeigt jeder Tag höchstens drei Termine, dann „+N weitere“; das und die Tageszahl öffnen den Tagesbereich unter dem Raster. Unter 600px stehen Punkte je Termin, der Tagesbereich zeigt den gewählten Tag.

= Termine: Filtern und Nachladen =

Liste und Raster zeigen zuerst den laufenden und den nächsten Monat. „Weitere Termine laden“ hängt den nächsten Zeitraum an, solange Termine folgen; Zeiträume ohne Termine werden übersprungen. Filter, Suche und Eventfinder durchsuchen den ganzen synchronisierten Zeitraum und funktionieren auch hinter einem Seiten-Cache.

Der Eventfinder fragt „Welche Angebote sprechen dich an?“ und zeigt Knöpfe je Kalender, für angehakte Tags und für „Diese Woche“, „Dieses Wochenende“ und „Diesen Monat“. Findet ein Zeitraum nichts, stehen darunter bis zu drei der Termine, die danach kommen.

= Laufende Termine =

Ein Termin, der gerade stattfindet, trägt in Liste, Raster, „Nächster Termin“ und Detailansicht ein Kennzeichen neben dem Namen, ganztägige und mehrtägige an jedem ihrer Tage. Das Wort steht unter „Einstellungen → Design“, Bereich „Stil“, bei „Laufende Termine“ (ab Werk „Jetzt“); ein leeres Feld schaltet es ab. Ob ein Termin läuft, entscheidet der Browser – so stimmt es auch auf Seiten aus einem Cache. Ohne JavaScript erscheint es nicht.

= Gutenberg-Block =

„Termine (ChurchTools)“, „Gruppen (ChurchTools)“ und „Beiträge (ChurchTools)“ einfügen; alle Optionen stehen in der Seitenleiste. Für mehr Spalten den Block in der Werkzeugleiste auf „Weite Breite“ oder „Volle Breite“ stellen, sofern das Theme das anbietet. Einen Shortcode-Block dafür in einen Gruppe-Block mit weiter Breite legen.

Fertige Seiten bietet der Editor unter Vorlagen → ChurchTools (seit 2.7): Startseite mit nächstem Termin, Gruppen und Neuigkeiten, Terminseite und Gruppenseite.

= WPBakery-Element =

Dieselben drei Namen in der Kategorie „ChurchTools“. Kalendernamen aus einem Shortcode werden erkannt und beim Speichern als IDs geschrieben; ein Name ohne passenden Kalender bleibt als „nicht gefunden“ stehen.

= Gruppen =

Unter Gruppen → Homepages die „Homepages laden“, die gewünschten aktivieren und speichern; der erste Abgleich startet von selbst. Welche Gruppen, Bilder und Filter erscheinen, entscheidet die Homepage in ChurchTools.

`[ctp_groups homepage="Kleingruppen" finder="1" search="1"]`
`[ctp_groups groups="514,269" layout="featured"]`

* `homepage` – Name oder ID der Homepage. Leer = alle aktiven Homepages, jede Gruppe einmal (seit 2.11).
* `groups` – einzelne Gruppen nach ID, in dieser Reihenfolge, statt `homepage`. Die IDs stehen unter Gruppen → Gruppenliste; wählbar sind nur Gruppen aktiver Homepages. Fällt eine dort heraus, verschwindet sie von der Seite, der Block zeigt sie als „nicht mehr verfügbar“.
* `source` – `homepage` oder `groups`: welche Angabe gilt. Leer = `groups`, sobald Gruppen angegeben sind. Das WPBakery-Element setzt es selbst.
* `layout` – `grid` (Standard) oder `featured` (je Gruppe eine große Kachel, Bild neben dem Auszug).
* `columns` – wie bei den Terminen. Nur `grid`.
* `finder` – `1` zeigt Knöpfe für Kategorie, Wochentag und Zielgruppe. Nur `grid`.
* `search` – `1` zeigt das Suchfeld (Name, Kategorie, Wochentag, Zielgruppe, Beschreibung). Nur `grid`.
* `click` – `default` (Standard, wie unter Gruppen → Eigene Seiten), `popup`, `page` oder `none` (seit 2.12).

Ein Klick auf die Kachel öffnet die Gruppe im Popup mit dem ganzen Text oder, unter Gruppen → Eigene Seiten eingestellt, auf einer eigenen Seite je Gruppe (ab Werk nicht für Suchmaschinen freigegeben; freigegeben stehen sie in `/churchtools-gruppen-sitemap.xml`); nach ChurchTools führt nur der Button „In ChurchTools ansehen“. Unter Gruppen → Synchronisation lässt er sich auf das Popup beschränken oder ausblenden; dort lässt sich auch der Treffpunkt der Gruppen übernehmen und anzeigen (ab Werk aus, öffentlich sichtbar). Hat die Gruppe eine Höchstzahl, stehen die freien Plätze dabei. Ein Knopf im Gruppenfinder erscheint nur, wenn er die Liste eingrenzt; Gruppen für „Jeder“ und solche ohne Zielgruppe passen zu jeder gewählten Zielgruppe.

Das „Sync-Intervall“ steht unter Gruppen → Synchronisation (Standard: täglich). Beim Deaktivieren einer Homepage entfernt der nächste Lauf ihre Gruppen samt Bildern.

= Beiträge =

Ab Werk aus: Unter Beiträge → Synchronisation „Beiträge öffentlicher Gruppen aus ChurchTools übernehmen“ anhaken und speichern. Vorher fragt das Plugin ChurchTools nicht nach Beiträgen.

`[ctp_posts groups="31,44" columns="2" limit="4"]`
`[ctp_posts layout="featured" limit="1"]`
`[ctp_posts finder="1" search="1" paging="1"]`

* `groups` – nur Beiträge dieser Gruppen, nach ID (siehe Beiträge → Beitragsliste). Leer = alle öffentlichen Gruppen.
* `limit` – wie viele, die neuesten zuerst (Standard 6). `0` = alle gespeicherten. Wie viele gespeichert werden, stellt Beiträge → Synchronisation ein (1–100, ab Werk 30).
* `layout` – `grid` (Standard) oder `featured` (je Beitrag eine große Kachel, Bild daneben).
* `columns` – wie bei den Terminen. Nur `grid`.
* `finder` – `1` zeigt Knöpfe für die Gruppen, ab zwei Gruppen. Nur `grid`.
* `search` – `1` zeigt ein Suchfeld für Titel, Gruppe und Text. Nur `grid`.
* `paging` – `1` zeigt den Button „Weitere Beiträge anzeigen“, je Klick so viele wie `limit`. Nur `grid`.
* `click` – `default` (Standard, wie unter Beiträge → Eigene Seiten), `popup`, `page` oder `none` (seit 2.12).

Übernommen werden nur Beiträge aus öffentlichen Gruppen, die für alle sichtbar sind, die die Gruppe sehen – mit Titel, Text, Veröffentlichungs- und Ablaufdatum, Gruppe und bis zu vier Bildern. Beiträge nur für Mitglieder, abgelaufene, gesperrte und aus anderen Instanzen eingebundene Beiträge bleiben draußen, auch wenn der API-Key sie sehen darf.

Ein Klick öffnet den ganzen Beitrag im Popup oder, unter Beiträge → Eigene Seiten eingestellt, auf einer eigenen Seite je Beitrag (ab Werk nicht für Suchmaschinen freigegeben; freigegeben stehen sie in `/churchtools-beitraege-sitemap.xml`). Seiten gibt es nur für gespeicherte Beiträge; ältere verschwinden. Einen Button nach ChurchTools gibt es nicht, weil ein Beitrag dort keine öffentliche Seite hat. Mit „Neueste Beiträge im Gruppen-Popup zeigen“ (ab Werk aus) stehen bis zu drei Beiträge auch im Popup ihrer Gruppe.

Das „Sync-Intervall“ ist ab Werk stündlich. Abgelaufene Beiträge verschwinden sofort. Wer den Abgleich ausschaltet, entfernt mit dem nächsten Lauf Beiträge und Bilder.

= Adresse der Terminseite =

Für das Klickverhalten „Eigene Seite“ unter „Einstellungen → Design“, Bereich „Detailansicht“, bei „Adresse der Terminseite“ eine bestehende Seite wählen, meist die mit der Terminliste:

* Die Adresse wird lesbar: `/termine/gottesdienst-06-09-2026/` statt `/churchtools-termin/4021/`. Mehrere gleichnamige Termine am selben Tag unterscheidet die Uhrzeit. Bisherige Adressen leiten dauerhaft (301) weiter.
* Der Termin erscheint als Inhalt dieser Seite, mit Vorlage, Kopf- und Fußbereich des Theme. Auf Block-Themes fehlt die Vorlage sonst. Die Seite selbst behält ihren Inhalt.

Voraussetzung sind Permalinks (Einstellungen → Permalinks, alles außer „Einfach“).

= Knöpfe am Termin =

Alle Knöpfe schaltet und platziert man unter „Einstellungen → Design“, Bereich „Detailansicht“, bei „Aufbau der Detailansicht“. Im Popup passen zwei bis drei nebeneinander. Keiner lädt ein Skript von Drittanbietern oder ein Zählpixel.

**Anmelden** (ab Werk an) erscheint bei Terminen mit Anmeldung und führt auf die Anmeldeseite in ChurchTools; die Website speichert keine Anmeldungen. Daneben stehen die freien Plätze („Noch 3 Plätze frei“); ausgebucht ohne Warteliste ist der Knopf ausgegraut. **Die Anmeldegruppe muss in ChurchTools sichtbar geschaltet sein** – ChurchTools legt sie unveröffentlicht an und meldet dem Plugin bis dahin keine Anmeldung. Bei geschlossener Anmeldung erscheint nichts. Mit „Auch in Liste und Kacheln anzeigen“ (ab Werk aus) steht der Knopf auch dort und in „Nächster Termin“.

**Weitere Informationen** (ab Werk aus) führt zur Adresse aus dem Feld „Link“ des Termins. Interne ChurchTools-Seiten entfallen, weil Besucher dort nur die Anmeldung sähen. **Kartenlink** (ab Werk aus): „Auf Google Maps ansehen“ hinter dem Ort eines Termins und dem Treffpunkt einer Gruppe, wenn Straße oder Koordinaten bekannt sind; eingebettet wird keine Karte.

**Teilen** (ab Werk aus) öffnet auf dem Telefon das Teilen-Menü. Am Rechner kopiert er die Adresse und meldet „Link kopiert“; ohne HTTPS zeigt er sie zum Markieren. In Messengern erscheint der Termin mit eigenem Titel und Bild.

**Importieren** (ab Werk aus) legt den Termin als Kalenderdatei (.ics) ab, mit Titel, Zeit, Ort, Beschreibung, Kalendername und Bild, dazu Anschrift und Koordinaten, wo ChurchTools sie kennt. Bei einer Serie fragt er „Nur dieser Termin“ oder „Alle N Termine“ (alle künftigen synchronisierten). Spätere Änderungen erreichen die Datei nicht; erneutes Herunterladen aktualisiert den Eintrag.

**Abonnieren** (ab Werk aus) trägt alle künftigen Termine des Kalenders dauerhaft ein, Verschiebungen und Absagen kommen von selbst an. Der Feed liegt unter `/churchtools-termine.ics`, je Kalender mit `?kalender=Gottesdienst`, und enthält genau das, was auch auf der Website steht. iPhone, Mac, Outlook und Thunderbird öffnen ihn direkt; bei Android und Google Kalender die Adresse kopieren und „Per URL hinzufügen“ wählen.

= Eigenes Design =

Eine Vorlage aus `includes/Frontend/templates/` des Plugins nach `wp-content/themes/euer-theme/churchtools-plugin/` kopieren und dort bearbeiten; die Kopie übersteht Updates. Überschreibbar sind `event-list.php`, `event-grid.php`, `event-upcoming.php`, `event-month.php`, `event-detail.php`, `group-grid.php`, `group-featured.php`, `post-grid.php` und `post-featured.php`.

* Liste und Raster binden `partials/event-list-items.php` bzw. `partials/event-grid-items.php` ein, der Monat `partials/event-month-grid.php`. Nachgeladenes nutzt dieses Markup; wer es ersetzt, setzt `paging="0"`.
* Jede Vorlage trägt im Kopf `@version`. Ist die Kopie älter oder fehlt die Zeile, nennt das Backend die Datei: mit dem Original abgleichen und die Zeile anheben.
* Akzentfarbe, Eckenradius und Flächenfarbe folgen den Globalen Stilen des Theme (`theme.json`).

= Für Administratoren und Entwickler =

* `wp churchtools sync` gleicht alles ab, `wp churchtools sync termine` (oder `gruppen`, `beitraege`) nur einen Bereich, `wp churchtools status` zeigt den Zustand. Bei einem Fehler endet der Befehl mit Ausgang 1 (seit 2.7).
* Die Aktion `ctp_synced` feuert nach jedem Abgleich mit neuen Daten und nennt den Bereich (`events`, `groups`, `posts`), etwa um den Seiten-Cache zu leeren (seit 2.7).
* Die Aktion `ctp_log` feuert bei jedem Protokolleintrag.

== Frequently Asked Questions ==

= Gehört Connect ChurchTools zu ChurchTools? =

Nein, es ist ein unabhängiges Projekt. Fragen und Fehler gehören ins Repository auf GitHub, nicht an den ChurchTools-Support.

= Was hat sich mit Version 2.0 geändert? =

Neuer Name „Connect ChurchTools“, Mindestversionen PHP 8.3 und WordPress 6.6. Einstellungen, Einbindungen und Adressen blieben erhalten. Entfallen sind Übergangswege: Ein API-Key aus einer Version vor 1.27.0 ist neu einzutragen (das Backend meldet es), die Räume-Einstellung aus 1.12 neu zu wählen, alte Backend-Adressen leiten nicht mehr weiter.

Seitdem ändern sich Shortcodes, Blöcke, Vorlagen, CSS-Klassen und Adressen nur mit einer neuen Hauptversion. Einzelheiten: `docs/COMPATIBILITY.md` im Repository.

= Wo finde ich den API-Key? =

In ChurchTools mit dem Benutzer für die Website anmelden, oben rechts auf das Profilbild klicken, „Mein Profil“ wählen und ganz unten „Login-Token anzeigen“. Das Token unter „Einstellungen → Verbindung“ als API-Key einfügen. Mit Bildern: https://github.com/wirsindcgks/connect-churchtools/blob/main/docs/EINRICHTUNG.md#1-verbindung-herstellen

= Welche Rechte braucht der API-Key? =

Nur Leserechte auf die gewünschten Kalender und, falls Räume angezeigt werden, „Ressource sehen“ für diese Räume. „Verbindung testen“ zeigt, was der Key sieht. Der Key ist ein Login-Token, läuft nicht ab und darf alles, was seine Person darf – deshalb am besten einen eigenen ChurchTools-Benutzer nur für die Website anlegen. Ihn nicht in Gruppen aufnehmen: Als Mitglied sähe er auch interne Beiträge. Das Plugin filtert sie heraus, aber was der Key nicht sieht, kann nicht durchrutschen.

= Wie weit im Voraus werden Termine synchronisiert? =

365 Tage, einstellbar unter Termine → Synchronisation. Verkleinert man den Zeitraum, entfernt der nächste Abgleich die Termine dahinter.

= Wie zuverlässig läuft der Abgleich? =

WP-Cron läuft nur, wenn jemand die Website aufruft; auf ruhigen Seiten wird aus „stündlich“ auch mal eine Nacht. Verlässlich wird es mit `DISABLE_WP_CRON` in `wp-config.php` und einem System-Cronjob:

`*/15 * * * * curl -s https://eure-domain.de/wp-cron.php >/dev/null 2>&1`

Fällig ist trotzdem nur, was das Intervall vorsieht. „Jetzt synchronisieren“ startet jederzeit sofort.

= Woran merke ich, dass der Abgleich nicht mehr läuft? =

Das Backend zeigt einen Hinweis, wenn ein Lauf scheitert, der Zeitplan fehlt oder der letzte Erfolg länger zurückliegt als das dreifache Intervall, mindestens 24 Stunden. Einen fehlenden Zeitplan legt der nächste Aufruf des Backends neu an. Derselbe Befund steht unter Werkzeuge → Website-Zustand (seit 2.7), der Verlauf unter Einstellungen → Protokoll.

Lässt sich nur ein Bild nicht laden, läuft der Abgleich weiter; ein gelber Hinweis nennt Anzahl und Grund, etwa „HTTP 401 Unauthorized (3×)“, und jeder Lauf versucht es erneut.

= Was passiert, wenn ChurchTools eine leere Antwort liefert? =

Zunächst nichts: Der Bestand bleibt stehen. Erst wenn die Antwort über drei planmäßige Läufe leer bleibt, gilt sie als richtig und die gespeicherten Termine, Gruppen oder Beiträge werden entfernt. Mehrfaches „Jetzt synchronisieren“ verkürzt das bei den Terminen nicht.

= Was passiert, wenn ich einen Kalender deaktiviere? =

Seine Termine verschwinden sofort von der Website und mit dem nächsten Abgleich samt Bildern aus der Datenbank.

= Wie werde ich einen Kalender ganz aus der Liste los? =

Indem man dem API-Benutzer in ChurchTools das Leserecht entzieht. Die Liste zeigt, was der Key sieht, und gleicht sich bei jedem Lauf ab; neue Kalender erscheinen deaktiviert.

= Kann der Termintitel die Dienste enthalten, wie im ChurchTools-Kalender? =

Ja, mit „Dienste im Termintitel“ unter Termine → Synchronisation (ab Werk aus). Das Plugin übernimmt die „Ergänzung für Termin-Titel“ zugesagter Dienste aus dem öffentlichen Kalender-Feed („Gottesdienst mit Max Muster“). **Die Namen werden damit öffentlich**; „Verstecke den Namen der eingetragenen Personen“ ändert daran nichts. Wer keine Namen zeigen will, lässt die Ergänzung am Dienst leer. Die Adresse der Terminseite bleibt gleich.

= Wird die Formatierung aus ChurchTools übernommen? =

Ja: fett, kursiv, Überschriften, Listen, Zitate und Links, für Beiträge ab ChurchTools 3.135, Gruppen ab 3.136, Termine ab 3.137. Erwähnungen (@Person, @Gruppe, @Lied) erscheinen als Name ohne Link, Tabellen als eine Zeile je Tabellenzeile, Durchgestrichenes gar nicht als solches.

= Was passiert bei einem Serverumzug? =

Der API-Key ist mit einem Schlüssel aus `AUTH_KEY` verschlüsselt. Ändert sich dieser Wert, meldet das Backend es, und der Key ist unter „Einstellungen → Verbindung“ neu einzutragen. Wer ihn nicht in der Datenbank haben will, schreibt `define( 'CTP_API_KEY', '…' );` in `wp-config.php` oder setzt eine Umgebungsvariable gleichen Namens; das Feld im Backend ist dann gesperrt.

= Ist das Plugin barrierefrei? =

Alle Ansichten und Popups werden seit 2.10 automatisch auf die maschinell prüfbaren Regeln der WCAG 2.2 (A und AA) getestet, sind mit der Tastatur bedienbar und sagen Vorleseprogrammen Ergebnisse von Filter, Suche und Nachladen an. Zu blasse Kalenderfarben werden als Schrift abgedunkelt. Eine Zusage, dass eine Website damit barrierefrei ist, ist das nicht: Theme, eigene Vorlagen und die Inhalte aus ChurchTools gehören dazu, etwa Text, der nur im Flyer steht. Einzelheiten: `docs/GUT-ZU-WISSEN.md` im Repository.

= Werden die Termine von Suchmaschinen gefunden? =

Ja, ohne Einstellung: Jede Kachel verweist auf die Adresse ihres Termins, auch beim Popup. Listen und Terminseiten tragen strukturierte Daten (schema.org/Event) mit Zeit, Ort samt Anschrift, Bild und Anmeldung. `/churchtools-termine-sitemap.xml` nennt alle kommenden Termine und steht in der robots.txt. Terminseiten haben eigenen Titel, Kurzbeschreibung, Vorschaubild und Canonical. Empfohlen ist eine „Adresse der Terminseite“ (siehe Verwendung).

Yoast SEO und Rank Math übernehmen diese Angaben. SEOPress, All in One SEO und The SEO Framework werden erkannt, damit nichts doppelt erscheint; Titel und Canonical bleiben dort die der Terminliste. Mit dem Klickverhalten „Nichts“ gibt es weder Verweise noch Sitemap-Einträge.

= Verträgt sich das Plugin mit Caching- und Optimierungs-Plugins? =

Mit einem Seiten-Cache ja. Zwei Dateien gehören aber von „Minify“/„Combine JS“ ausgenommen, `frontend.js` auch von „Delay JavaScript“:

`wp-content/plugins/churchtools-plugin/assets/js/frontend.js`
`wp-content/plugins/churchtools-plugin/assets/css/frontend.css`

Beide tragen die Plugin-Version in der Adresse, ein Update lädt sie also neu. In einer zusammengefassten Datei entfällt das, und wiederkehrende Besucher benutzen das alte Skript weiter – dann öffnet ein Klick die Terminseite statt des Popups, im privaten Fenster dagegen nicht. Dasselbe passiert, wenn das Skript erst nach der ersten Interaktion lädt: Diese ist der Klick auf den Termin.

= Was kann das Plugin bewusst nicht? =

* Mehrere ChurchTools-Instanzen: IDs sind nur je Instanz eindeutig. Mehrere Standorte brauchen getrennte WordPress-Installationen.
* Multisite: ungetestet und ohne Support; eine netzwerkweite Aktivierung legt die Tabellen nicht in allen Sites an.
* Anmelden auf der Website: Das geschieht in ChurchTools.
* Termine in WordPress bearbeiten: Jeder Abgleich überschreibt die Kopie.
* Eine REST-API für die synchronisierten Daten.
* Sortieren unter „Einstellungen → Design“ per Touch: Dafür braucht es Maus oder Trackpad.

== Datenschutz ==

= Welche Daten werden gespeichert? =

Auf dem eigenen Server, Bilder in der Mediathek. Besucher laden nichts von ChurchTools, und das Plugin setzt keine Cookies:

* **Termine** ausgewählter Kalender: Titel, Untertitel, Zeitraum, Ort, Beschreibung, Kalender, Tags und der Link am Termin. Gelöscht nach der Aufbewahrungsfrist unter Termine → Synchronisation.
* **Anmeldungen**: nur, ob man sich anmelden kann, die freien Plätze und ob es eine Warteliste gibt.
* **Gruppen** aktiver Homepages: Name, Beschreibung, Kategorie, Wochentag, Treffzeit, Zielgruppe, Bildbeschreibung, Höchst- und Mitgliederzahl, auf Wunsch der Treffpunkt. Keine Namen von Mitgliedern oder Leitern.
* **Beiträge**, nur wenn eingeschaltet: die neuesten (ab Werk 30) mit Titel, Text, Datum, Ablaufdatum, Gruppe und bis zu vier Bildern. Keine Verfasser, Kommentare oder Reaktionen.
* **Protokoll**: höchstens 30 Tage oder 1000 Einträge, ohne Key und Personendaten.

Was in ChurchTools verschwindet, entfernt der nächste Abgleich, bei Gruppen je nach Intervall nach bis zu einer Woche. Liefert ChurchTools für Gruppen oder Beiträge plötzlich gar nichts mehr, bleibt der Bestand bis zum dritten leeren Abgleich stehen. In älteren Backups der Website bleibt es.

= Können Texte personenbezogene Daten enthalten? =

Ja. Orte, Beschreibungen und Beiträge erscheinen, wie sie in ChurchTools stehen, auch mit Namen und Telefonnummern; Freitext lässt sich nicht zuverlässig filtern. Bitte die Texte vor dem Veröffentlichen einmal durchsehen. E-Mail-Adressen bleiben klickbar, stehen aber verschleiert im Quelltext.

= Gibt es einen Text für die Datenschutzerklärung? =

Ja, als Vorschlag unter Einstellungen → Datenschutz → „Richtlinien-Leitfaden“. Die rechtliche Bewertung bleibt beim Betreiber, auch für Verarbeitungsverzeichnis und Auftragsverarbeitung: ChurchTools-Daten liegen mit diesem Plugin zusätzlich auf dem WordPress-Server.

== Upgrade Notice ==

= 2.12.0 =

Gruppen und Beiträge können eigene Seiten haben, nach dem Update zunächst ausgeschaltet. Wer `group-grid.php`, `group-featured.php`, `post-grid.php` oder `post-featured.php` im Theme überschreibt, gleicht die Kopie mit dem Original ab.

= 2.11.1 =

Sicherheitskorrektur für die Terminseiten, das Update wird allen empfohlen. Einstellen muss niemand etwas.

= 2.11.0 =

Neue Möglichkeiten für Beiträge, Gruppen und Termine, fast alle zunächst ausgeschaltet. Einzige Änderung ohne Zutun: `[ctp_groups]` ohne `homepage` zeigt bei mehreren aktiven Homepages jetzt alle Gruppen statt nichts. Wer `post-grid.php`, `group-grid.php` oder `group-featured.php` im Theme überschreibt, gleicht die Kopie mit dem Original ab.

= 2.10.0 =

Helle Kalenderfarben wie Gelb oder Orange erscheinen als Schrift jetzt dunkler, damit sie lesbar sind; Flächen und Ränder behalten die echte Farbe. Einstellen muss niemand etwas. Wer `event-upcoming.php` im Theme überschreibt, gleicht die Kopie mit dem Original ab.

= 2.1.0 =

Neu: Termine mit Anmeldegruppe in ChurchTools zeigen in der Detailansicht einen Knopf „Anmelden“. ChurchTools legt die Anmeldegruppe unveröffentlicht an – erst wenn man sie in ChurchTools öffentlich sichtbar schaltet, erscheint der Knopf. Ausschalten oder auch in Liste und Kacheln zeigen unter „Einstellungen → ChurchTools → Design“. Wer `event-upcoming.php`, `group-grid.php` oder `group-featured.php` im Theme überschreibt, gleicht die Kopie mit dem Original ab.

= 2.0.0 =

Hauptversion: Das Plugin heißt jetzt „Connect ChurchTools“ und braucht PHP 8.3 und WordPress 6.6 – auf älteren Systemen bietet WordPress das Update nicht an. Shortcodes, Blöcke, Einstellungen und Adressen bleiben erhalten. Wer direkt von einer Version vor 1.27.0 aktualisiert, trägt den API-Key unter „Einstellungen → Verbindung“ einmal neu ein. Im Leitfaden zur Datenschutzerklärung steht der Textvorschlag danach unter dem neuen Namen; den Eintrag unter dem alten Namen ChurchTools Events meldet WordPress als entfernt und deaktiviert – der Text ist derselbe, an der Datenschutzerklärung muss nichts geändert werden.

== Changelog ==

= 2.14.0 =

* Neu: Kalendername je Einbindung ausblenden, mit `calendar_name="0"` in `[ctp_events]`, im Block und im WPBakery-Element.
* Geändert: „Bewegung reduzieren“ gilt auch für das Anheben der Kacheln, den Bildzoom und das Blättern der Knopfreihen.
* Behoben: Die Seite hinter dem Popup bleibt stehen.
* Behoben: Der Finder springt am Handy beim Laden nicht mehr.
* Behoben: Kacheln bleiben nach dem Antippen nicht mehr angehoben.
* Behoben: Im Backend haben alle Felder und Knöpfe eine eindeutige Beschriftung für Screenreader.
* Behoben: Das Backend wird in Sprachen von rechts nach links richtig dargestellt.

= 2.13.0 =

* Neu: Vorschau bei Räumen und Tags, noch vor dem Speichern.
* Neu: Reihenfolge im Design auch per Knopf änderbar, nicht nur durch Ziehen.
* Geändert: Neues Aussehen für alle Seiten im Backend, mit Schaltern, kürzeren Texten und Icons. Einstellungen und Website bleiben unverändert.
* Geändert: „Änderungen speichern“ steht immer am unteren Fensterrand und zeigt offene Änderungen an.
* Behoben: Knöpfe, die die Seite neu laden, fragen bei offenen Änderungen nach.
* Behoben: Ein nicht mehr lesbarer API-Key wird direkt am Feld gemeldet.
* Behoben: Farbnamen aus ChurchTools erscheinen bei den Kalendern als Hex-Wert.

= 2.12.0 =

* Neu: Eigene Seite je Gruppe, einstellbar unter „Gruppen → Eigene Seiten“, ab Werk aus.
* Neu: Eigene Seite je Beitrag, einstellbar unter „Beiträge → Eigene Seiten“, ab Werk aus.
* Neu: `click` bei `[ctp_groups]` und `[ctp_posts]`, in Block und WPBakery-Element: Popup, eigene Seite oder nicht klickbar.
* Neu: Freigabe der neuen Seiten für Suchmaschinen, mit eigenen Sitemaps. Ab Werk gesperrt.
* Geändert: Die Vorlagen `group-grid.php`, `group-featured.php`, `post-grid.php` und `post-featured.php`. Kopien im Theme mit dem Original abgleichen.
* Behoben: Der Termin-Parameter in der Adresse wirkt nur noch auf der Terminseite.

= 2.11.1 =

* Behoben: Sicherheit – Spitze Klammern im Titel eines Termins gelangten unverändert in den Seitentitel der Terminseite. Wer in ChurchTools Termine anlegen darf, konnte so Skripte ausführen.

= 2.11.0 =

* Neu: Beiträge lassen sich nach Gruppe filtern (`finder`), durchsuchen (`search`) und nachladen (`paging`).
* Neu: 1 bis 100 gespeicherte Beiträge, einstellbar unter „Beiträge → Synchronisation“ (bisher immer 30).
* Neu: Button „Weitere Informationen“ zum Link des Termins, ab Werk aus.
* Neu: Link zu Google Maps beim Ort eines Termins und beim Treffpunkt einer Gruppe, ab Werk aus.
* Neu: Treffpunkt der Gruppen auf Kachel, im Popup und in der Suche, ab Werk aus.
* Neu: Der Button nach ChurchTools steht bei Gruppen auf Wunsch nur im Popup oder gar nicht.
* Neu: ChurchTools-Instanzen, die auf `krz.tools` weiterleiten, lassen sich verbinden.
* Geändert: `[ctp_groups]` ohne `homepage` zeigt die Gruppen aller aktiven Homepages. Bisher blieb die Liste bei mehreren leer.
* Geändert: Die Vorlagen `post-grid.php`, `group-grid.php` und `group-featured.php`. Kopien im Theme mit dem Original abgleichen.

= 2.10.1 =

* Neu: Unter „Einstellungen → Verbindung“ steht, wo in ChurchTools das Login-Token für den API-Key zu finden ist, mit Link zu einer Anleitung mit Bildern.
* Geändert: Termine gelten im Abo und in der Sitemap nur noch als geändert, wenn sich etwas ändert, das das Plugin speichert.
* Geändert: Die vollständige Antwort von ChurchTools wird nicht mehr zu jedem Termin gespeichert. Eigene `event-detail.php` im Theme: Das Feld `raw_data` in `$event` entfällt.

= 2.10.0 =

* Neu: Screenreader sagen nach Filtern, Suchen und Nachladen an, wie viele Termine oder Gruppen zu sehen sind, und nennen beim Öffnen des Popups den Titel.
* Neu: Mit der Tastatur geht es nach „Weitere Termine laden“ beim ersten neuen Termin weiter; im Menü „Importieren“ ist der ausgewählte Eintrag zu sehen.
* Geändert: Zu helle Kalenderfarben erscheinen als Schrift dunkler. Flächen und Ränder behalten die echte Farbe.
* Geändert: Knöpfe, Tags und Kalenderfarben sind auf dunklen Themes lesbar.
* Geändert: In der Monatsansicht sind vergangene Termine und Tage der Nachbarmonate besser lesbar. Fünf Tag-Farben und das Standardblau sind etwas kräftiger.
* Behoben: Wer während des Nachladens den Filter änderte, bekam Termine angehängt, die nicht dazu passten.

= 2.9.1 =

* Geändert: Der API-Key bleibt bei seiner Instanz. Wer eine andere einträgt, gibt deren Key mit ein; ein geleertes Instanzfeld entfernt auch den Key.
* Geändert: Der Sync-Zeitraum geht höchstens bis 730 Tage.
* Behoben: Ein falscher Instanzname wie `example.org` wird gemeldet, statt still verändert gespeichert.
* Behoben: Termine mit sehr langem Titel oder Ort galten bei jedem Abgleich als geändert.
* Behoben: Einstellungen, die während des Ladens von Kalendern, Räumen oder Tags gespeichert werden, gehen nicht mehr verloren.

= 2.9.0 =

* Neu: Eine Checkliste in der Übersicht führt nach der Installation in vier Schritten bis zum ersten Termin auf der Website. Sie lässt sich ausblenden.
* Geändert: Fehler beim Abruf aus ChurchTools stehen als verständlicher deutscher Satz im Backend, die ursprüngliche Antwort im Protokoll.
* Geändert: „Jetzt synchronisieren“ sagt, wenn noch kein Kalender ausgewählt ist.

= 2.8.5 =

* Geändert: Skript und Stylesheet des Plugins sind verkleinert, zusammen rund 12 statt 59 KB beim ersten Besuch. Aussehen und Dateinamen bleiben gleich.

= 2.8.4 =

* Behoben: Langsame Bilder konnten den Abgleich viele Minuten aufhalten. Jetzt gilt ein Zeitlimit; was fehlt, holt der nächste Abgleich.
* Behoben: Wurde ein Termin verschoben und ließ sich sein neues Bild nicht laden, stand er ohne Bild da. Jetzt bleibt so lange das alte.

= 2.8.3 =

* Behoben: Konnte die Datenbank Termine nicht speichern, meldete der Abgleich trotzdem Erfolg. Jetzt erscheint eine Meldung, und der bisherige Stand bleibt.
* Behoben: Der Quelltext von GitHub („Source code (zip)“) statt der Plugin-Datei legte die ganze Website lahm. Jetzt erscheint ein Hinweis im Backend.

= 2.8.2 =

* Behoben (Sicherheit): Viele Anfragen von außen konnten den Zwischenspeicher in der Datenbank stark anwachsen lassen.
* Behoben (Datenschutz): Das Kalender-Abo enthielt Termine eines abgewählten Kalenders noch bis zum nächsten Abgleich.
* Behoben: Mehrere gleichnamige Termine am selben Tag haben eigene Adressen. Bisher führten Terminseite, „Teilen“ und „Importieren“ immer zum frühesten.
* Behoben: Ließen sich die Raumbuchungen nicht abrufen, verschwanden alle Raumangaben.
* Geändert: Eine geänderte Kalenderauswahl startet sofort einen Abgleich.
* Geändert: Für eigene Vorlagen im Theme: Termine in Listen enthalten das Feld `raw_data` nicht mehr.

= 2.8.1 =

* Behoben: In langen Popups ragte der Schließen-Knopf in den Scrollbalken, daneben stand ein abgesetzter Streifen. Der Balken ist jetzt schmal.

= 2.8.0 =

* Neu: Shortcodes funktionieren auch in Text-Widgets, in der Fußzeile und in Theme-Vorlagen mit Gestaltung und Popup.

= 2.7.1 =

* Behoben: Auf Seiten mit mehreren Blockarten des Plugins hängte „Weitere Termine laden“ dieselben Termine mehrfach an.
* Behoben: Auf Seiten mit Blöcken konnte nach einem Update das alte Stylesheet im Browser-Cache bleiben.
* Geändert: Blöcke und Shortcodes nutzen gemeinsame Namen für Stylesheet und Skript (`ctp-frontend`, `ctp-frontend-filter`).

= 2.7.0 =

* Neu: „Verbindung testen“ zeigt, was der API-Key in ChurchTools sieht – Kalender, Räume, Gruppen-Homepages, Tags und Beiträge.
* Neu: Werkzeuge → Website-Zustand meldet, ob die Synchronisation läuft; der Bericht enthält weder Instanz noch Key.
* Neu: Drei Vorlagen im Block-Editor – Startseite, Terminseite und Gruppenseite.
* Neu: WP-CLI-Befehle `wp churchtools sync` und `wp churchtools status`.
* Neu: Hook `ctp_synced` nach einem Abgleich mit neuen oder entfernten Daten, etwa zum Leeren des Seiten-Cache.
* Geändert: Kürzere Texte in Anleitung und Backend. An bestehenden Seiten ändert sich nichts.
* Behoben: Knöpfe im Backend blieben nach einem Netzwerkfehler auf „Lade…“ oder „Prüfe…“ stehen.

= 2.6.0 =

* Neu: Dienste im Termintitel – unter Termine → Synchronisation zuschaltbar (standardmäßig aus): Die „Ergänzung für Termin-Titel“ zugesagter Dienste aus ChurchTools erscheint wie im ChurchTools-Kalender im Termintitel, z. B. „Gottesdienst mit Max Muster“. Die Adresse der Terminseiten bleibt gleich.

= 2.5.2 =

* Behoben: Ein Termin, der schon läuft und in ChurchTools gelöscht wird, verschwindet jetzt beim nächsten Abgleich von der Website – bisher blieb er bis zu seinem Ende stehen.

= 2.5.1 =

* Behoben: Ganztägige Termine verschwanden in der Nacht ihres letzten Tages aus Liste, Kacheln und „Nächster Termin“ – jetzt bleiben sie bis Mitternacht stehen. Bereits gespeicherte Termine werden beim Update angepasst.

= 2.5.0 =

* Neu: Monatsansicht – `[ctp_events layout="month"]`, im Block und im WPBakery-Element als „Monat“: der laufende Monat als Kalenderraster zum Blättern, vergangene Tage ausgegraut, mehrtägige Termine an jedem ihrer Tage. Auf dem Handy Punkte je Termin und die Termine des gewählten Tages darunter. Kalender- und Tag-Auswahl sowie Eventfinder gelten auch hier.

= 2.4.0 =

* Neu: Beiträge im Gruppen-Popup – das Popup einer Gruppe zeigt unter der Beschreibung ihre bis zu drei neuesten Beiträge zum Aufklappen (Titel und Datum, aufgeklappt Text und Bilder). Ab Werk aus; einschalten unter „Beiträge → Synchronisation“, „Neueste Beiträge im Gruppen-Popup zeigen“.

= 2.3.0 =

* Neu: Tags am Termin – im Reiter „Termine → Tags“ angehakte Tags aus ChurchTools erscheinen als farbiges Kennzeichen in Liste, Kacheln, Popup und Terminseite (Standard: keiner angehakt).
* Neu: Kalenderfilter und Eventfinder bieten die angehakten Tags zur Auswahl an.
* Neu: Attribut `tags` im Shortcode und Auswahl „Tags“ in Block und WPBakery-Element beschränken eine Liste fest auf Tags.
* Neu: Schalter für die Kennzeichen unter „Einstellungen → Design → Detailansicht“.
* Geändert: Vorlage `event-upcoming.php` auf `@version 2.3.0`.

= 2.2.0 =

* Geändert: Die Update-Prüfung nutzt plugin-update-checker 6.0 statt 5.7. Sichtbar ändert sich nichts; als eigene Version, weil sie den Update-Weg selbst betrifft.

= 2.1.0 =

* Neu: Anmeldung am Termin – Termine mit öffentlicher Anmeldegruppe in ChurchTools zeigen einen Knopf „Anmelden“ zur Anmeldeseite, mit freien Plätzen; ausgebucht ohne Warteliste gesperrt.
* Neu: Schalter für den Knopf in der Detailansicht (Standard an) und in Liste, Kacheln und „Nächster Termin“ (Standard aus) unter „Design“.
* Neu: Termine mit Anmeldung tragen in den strukturierten Daten ein Angebot (`offers`) ohne Preis.
* Geändert: Der Gruppenknopf nennt den Namen der ChurchTools-Instanz; Gruppenbilder tragen die Bildbeschreibung als Alternativtext.
* Geändert: Vorlagen `event-upcoming.php`, `group-grid.php` und `group-featured.php` auf `@version 2.1.0`.

= 2.0.1 =

* Behoben: Formatierung aus ChurchTools (fett, kursiv, Überschriften, Listen, Zitate, Links) erscheint formatiert statt als Sternchen und Klammern – in Beiträgen, Gruppen- und Terminbeschreibungen. Tabellen stehen als eine Zeile je Tabellenzeile da.
* Behoben: Erwähnungen (@Person, @Gruppe, @Lied) erscheinen nur als Name, ohne Link in die interne Ansicht von ChurchTools.
* Behoben: Kalender-Abo und Termin-Sitemap melden einen Termin nur noch als geändert, wenn er sich geändert hat – nicht mehr nach jedem Abgleich. Beim ersten Abgleich nach dem Update einmal noch alle.

= 2.0.0 =

* Geändert: Neuer Name „Connect ChurchTools“. Blöcke und WPBakery-Elemente heißen „Termine (ChurchTools)“, „Gruppen (ChurchTools)“ und „Beiträge (ChurchTools)“, der Bereich „Events“ heißt „Termine“. Shortcodes, Block-Namen, Einstellungen und gespeicherte Seiten bleiben. Unabhängiges Projekt, nicht von der ChurchTools Innovations GmbH.
* Geändert: Mindestversionen PHP 8.3 und WordPress 6.6.
* Geändert: Neues Symbol im WordPress-Menü statt des Kalenders – drei Kacheln für Termine, Gruppen und Beiträge und ein Punkt für die Verbindung.
* Geändert: Die Kompatibilitätszusage gilt – Shortcodes, Blöcke, Elemente, Vorlagen und Adressen ändern sich nur noch mit einer neuen Hauptversion.
* Geändert: Übergangswege aus älteren Versionen entfallen: API-Key in der Verschlüsselung vor 1.27.0 (das Backend meldet ihn, dann neu eintragen), Räume-Einstellung aus 1.12, Weiterleitung alter Backend-Adressen.
* Geändert: Hinweis „Version 2.0.0 kommt“ und „Vorbereitung auf 2.0.0“ in der Übersicht entfallen.

= Ältere Versionen =

Vollständig in CHANGELOG.md: https://github.com/wirsindcgks/connect-churchtools/blob/main/CHANGELOG.md

# Termine anzeigen

Zurück zur [Übersicht](../README.md).

## Drei Wege zum Einbinden

Alle drei benutzen denselben Unterbau und können dasselbe:

- **Gutenberg-Block:** Block „Termine (ChurchTools)“ einfügen, alles Weitere in der Seitenleiste rechts.
- **WPBakery:** Element „Termine (ChurchTools)“ aus der Kategorie „ChurchTools“ – oben die Kalender zum Anhaken, darunter der Rest, aufgebaut wie das Element „Gruppen (ChurchTools)“.
- **Shortcode** `[ctp_events]`: für Theme-Dateien, Widgets und alles andere.

## Die Ansichten

| Ansicht | `layout` | Beschreibung |
| --- | --- | --- |
| **Liste** | `list` | Kompakte Zeilen mit Datums-Chip, Titel, Zeit und Ort, die Kategorie rechts daneben; mit `month_dividers="1"` nach Monaten gruppiert. |
| **Raster** | `grid` | Bild, Datums-Badge und ein kurzer Auszug, Spaltenzahl einstellbar. Termine ohne eigenes Bild bekommen eine Fläche in der Farbe ihres Kalenders. |
| **Nächster Termin** | `upcoming` | Eine große Kachel für den nächsten Termin, darunter die folgenden in Kurzform. |
| **Monat** | `month` | Der laufende Monat als Kalenderraster, mit Blättern in die kommenden Monate (seit 2.5). |

Dazu kommt der **Eventfinder** (`finder="1"`): ein geführter Einstieg statt Dropdown, mit einem Button je Thema in der Farbe des Kalenders und Knöpfen für den Zeitraum; mit `search="1"` steht das Suchfeld darin. Geht ein Zeitraum leer aus („Diesen Monat“ am Monatsende), stehen die nächsten Termine danach darunter statt einer leeren Liste.

Bilder der Ansichten zeigt die [Übersicht](../README.md#so-sieht-das-aus).

## Monatsansicht

*Seit 2.5.* Die Monatsansicht zeigt den laufenden Monat als Kalenderraster – der Wochenbeginn folgt *Einstellungen → Allgemein → Woche beginnt am* von WordPress.

```
[ctp_events layout="month" click="popup" filter="1"]
```

<img src="screenshots/monat.png" width="600" alt="Monatsansicht mit Kalenderraster, Terminen mit Uhrzeit und Titel in den Tagen und dem Tagesbereich darunter">

- **Blättern:** Mit ‹ und › geht es in den Vormonat bzw. Folgemonat, „Heute“ springt zum laufenden Monat zurück. Vor den laufenden Monat führt der Weg nicht zurück, nach vorn nur, solange später noch Termine liegen – höchstens 24 Monate. Das Blättern funktioniert auch ohne JavaScript: Die Knöpfe sind Links auf die Seite mit `?ctp_month=JJJJ-MM`. Stehen mehrere Monatsansichten auf einer Seite, teilen sie sich diesen Wert: Wer die Seite nach dem Blättern neu lädt, sieht alle im zuletzt gewählten Monat.
- **Vergangene Tage** des laufenden Monats sind ausgegraut und zeigen, was davon noch gespeichert ist (Aufbewahrungsfrist unter *Termine → Synchronisation*, ab Werk 30 Tage).
- **Mehrtägige Termine** stehen an jedem ihrer Tage; ab dem zweiten Tag sind sie gestrichelt als „Fortsetzung“ markiert. Ganztägige Termine haben einen durchgezogenen Rand.
- **Breite Darstellung:** Jeder Tag zeigt Uhrzeit und Titel (bis zu zwei Zeilen), höchstens drei Einträge. Weitere fasst „+N weitere“ zusammen; ein Klick darauf öffnet den **Tagesbereich** unter dem Raster, ebenso ein Klick auf die Tageszahl.
- **Auf dem Handy** (Kalender schmaler als 600px) zeigt jeder Tag farbige Punkte, einen je Termin. Der Tagesbereich darunter listet die Termine des gewählten Tages; vorgewählt ist heute, sonst der erste Tag mit Terminen.

<img src="screenshots/monat-handy.png" width="300" alt="Monatsansicht auf dem Handy: Raster mit farbigen Punkten, darunter die Termine des gewählten Tages">

- **Es gelten** `calendar`, `tags`, `click` (das Popup öffnet aus Raster und Tagesbereich), `filter` (Auswahl nach Kalender und Tag) und `finder` – hier nur mit den Knöpfen für Kalender und Tags, ohne Zeitraum-Knöpfe und Suche.
- **Ohne Wirkung** sind `limit`, `columns`, `month_dividers`, `months`, `paging` und `search`; Block und WPBakery-Element blenden sie bei „Monat“ aus.
- **Strukturierte Daten** für Suchmaschinen entstehen nur für Termine, die noch nicht vorbei sind.
- **Eigene Vorlage:** `event-month.php` lässt sich im Theme überschreiben (siehe [Eigenes Layout](#eigenes-layout)). Sie muss `partials/event-month-grid.php` einbinden – sonst bekommt sie nach dem Blättern das Standard-Markup.

## Termine, die gerade stattfinden

Läuft ein Termin gerade, steht neben seinem Namen ein Kennzeichen mit einem pulsierenden Punkt – in allen drei Ansichten und in der Detailansicht. Es erscheint, sobald der Termin beginnt, und verschwindet, wenn er endet. Ganztägige Termine und mehrtägige Freizeiten tragen es an jedem ihrer Tage.

Das Wort steht unter *ChurchTools → Einstellungen → Design → Stil* bei **Laufende Termine** und ist ab Werk „Jetzt“. Dort passt jede Gemeinde es an ihren Ton an – „Live“, „Läuft gerade“, „Wir sind dabei“. **Ein leeres Feld schaltet das Kennzeichen ab.** Die Vorschau daneben zeigt beim Tippen, wie die Pille aussieht.

Die Entscheidung, ob ein Termin gerade läuft, fällt im Browser des Besuchers und nicht auf dem Server. Das ist Absicht: Ein Caching-Plugin legt die fertige Seite ab und liefert sie stundenlang unverändert aus – ein auf dem Server gesetztes „Jetzt“ bliebe darin stehen, lange nachdem der Termin vorbei ist. Die Uhr im Browser läuft dagegen immer richtig, auch aus dem Cache heraus. Wo JavaScript abgeschaltet ist, erscheint das Kennzeichen nicht; die Kachel sieht dann aus wie ohne die Funktion.

## Beispiele

**Startseite: der nächste Termin, groß, mit drei weiteren darunter**

```
[ctp_events layout="upcoming" limit="4"]
```

**Terminseite: alle Kalender mit geführter Suche und Monatsüberschriften**

```
[ctp_events layout="list" finder="1" search="1" month_dividers="1"]
```

**Nur die Gottesdienste als Raster, drei Spalten**

```
[ctp_events calendar="Gottesdienste" layout="grid" columns="3"]
```

**Teaser in der Seitenleiste: drei Termine, ohne Nachladen-Button**

```
[ctp_events layout="list" limit="3" paging="0"]
```

**Zwei Kalender, Auswahl per Dropdown und Suchfeld**

```
[ctp_events calendar="Gottesdienste,Jugend" layout="list" filter="1" search="1"]
```

**Nur Termine mit dem Tag „Familie“, quer über alle Kalender**

```
[ctp_events layout="grid" tags="Familie"]
```

**Monatskalender mit Popup und Kalenderauswahl**

```
[ctp_events layout="month" click="popup" filter="1"]
```

Welche Kalender-Namen und -IDs zur Verfügung stehen, zeigt *Termine → Kalender*, welche Tags es gibt, *Termine → Tags*. Unter *Termine → Einbinden* stehen dieselben Beispiele noch einmal – dort mit einem echten Kalender aus der eigenen Instanz, fertig zum Kopieren, samt Tabelle aller Optionen.

## Die wichtigsten Optionen

| Option | Wirkung |
| --- | --- |
| `calendar` | Kalender-IDs und/oder -Namen, kommagetrennt. Leer = alle aktiven |
| `tags` | Nur Termine mit einem dieser Tags (Namen und/oder IDs, kommagetrennt). Leer = keine Einschränkung |
| `layout` | `list` (Standard), `grid`, `upcoming` oder `month` (seit 2.5) |
| `columns` | Spalten bei `grid`, 2–6 (Standard 3) – höchstens so viele, wie in den Inhaltsbereich passen, je Kachel mindestens 240px |
| `limit` | Obergrenze; bei `upcoming` die Gesamtzahl inklusive der großen Kachel |
| `finder` | Eventfinder: geführte Leiste mit Themen- und Zeitraum-Knöpfen, bei `month` nur mit Themen-Knöpfen (früher `eventfinder`, gilt weiter) |
| `filter` | Kalender-Dropdown, die einfache Variante des Eventfinders; gilt auch bei `month` |
| `search` | Suchfeld – allein oder im Eventfinder (nicht bei `month`) |
| `month_dividers` | Termine nach Monaten gruppieren (nur `list`/`grid`) |
| `months` / `paging` | Länge eines Zeitraums bzw. der „Weitere Termine laden“-Button (nur `list`/`grid`) |
| `click` | Was ein Klick auf eine Kachel tut: `popup`, `page` oder `none` |

Die vollständige Referenz mit allen Standardwerten steht in der [readme.txt](../readme.txt), im Backend unter *Plugins → Connect ChurchTools → Details* im Reiter *Verwendung*.

## Laden, Filtern, Suchen

**Es wird nicht alles auf einmal geladen.** Liste und Grid zeigen zunächst den laufenden und den nächsten Monat; „Weitere Termine laden“ hängt die folgenden an, ohne die Seite neu zu laden. Das hält die Seite schnell, auch bei vielen wöchentlichen Serien. Abschaltbar mit `paging="0"`.

**Filter und Suche laufen im Browser** und funktionieren deshalb auch hinter einem Caching-Plugin. Was jenseits des geladenen Zeitraums liegt, holt das Plugin bei Bedarf nach.

## Tags

ChurchTools kann Termine mit **Tags** versehen. Seit 2.3 zeigt das Plugin sie als farbige Kennzeichen am Termin – in Liste, Kacheln, „Nächster Termin“, Popup und auf der Terminseite – und bietet sie zum Filtern an.

- **Welche Tags erscheinen,** bestimmt der Reiter *Termine → Tags*: Angehakte Tags sind auf der Website zu sehen, alle anderen nicht. Nach dem Update ist keiner angehakt – Tags sind in ChurchTools oft interne Markierungen. Die Liste gleicht jede Synchronisation ab; „Tags von ChurchTools laden“ holt sie sofort. Ein Haken wirkt ohne neuen Abgleich.
- **Die Farbe** kommt aus ChurchTools. Tags ohne eigene Farbe erscheinen in der Farbe des Kalenders.
- **Filtern:** Kalenderfilter (`filter="1"`) und Eventfinder (`finder="1"`) bekommen eine Auswahl „Tags“, sobald unter den kommenden Terminen mindestens ein angehakter Tag vorkommt. Wie die Suche fragt sie den ganzen synchronisierten Zeitraum ab, nicht nur die gerade geladenen Monate.
- **Fest einschränken:** `tags="Familie,Draußen"` im Shortcode, die Auswahl „Tags“ im Block oder im WPBakery-Element. Ein Termin muss einen der Tags tragen, nicht alle. Mit `calendar` zusammen gilt beides.
- **Ein- und ausschalten:** *Einstellungen → Design → Detailansicht*, Feld „Tags“ – für Popup und Terminseite, mit einem zweiten Häkchen für Liste und Kacheln. Beides ist standardmäßig an; zu sehen ist trotzdem nichts, solange kein Tag angehakt ist.

## Termindetails

Ein Klick auf einen Termin öffnet seine Details – als **Popup** auf derselben Seite oder als **eigene Terminseite**. Umgestellt wird das unter *Einstellungen → Design → Detailansicht* oder je Einbindung mit `click`.

### Anmelden

Hat ein Termin in ChurchTools eine **Anmeldung**, zeigen Popup und eigene Terminseite einen „Anmelden“-Button. Er führt im selben Fenster auf die öffentliche Anmeldeseite der Anmeldegruppe in ChurchTools; angemeldet wird dort, die Website speichert keine Anmeldungen. Daneben stehen die freien Plätze mit denselben Texten wie bei den Gruppen („Noch 3 Plätze frei“, „10+ Plätze frei“, „Ausgebucht – Warteliste“). Ist der Termin ausgebucht und gibt es keine Warteliste, bleibt der Button ausgegraut stehen und „Ausgebucht“ daneben.

<img src="screenshots/anmelden-popup.png" width="440" alt="Popup eines Termins mit Anmelden-Button, daneben Noch 3 Plätze frei, rechts der Teilen-Button">

In Liste und Kacheln steht er, wenn „Auch in Liste und Kacheln anzeigen“ eingeschaltet ist – hier mit vielen freien Plätzen, ausgebucht und knapp:

<img src="screenshots/anmelden-kacheln.png" width="600" alt="Drei Terminkacheln mit Anmelden-Button: 10+ Plätze frei, ausgegraut mit Ausgebucht, Noch 3 Plätze frei">

Damit der Button erscheint, muss die **Anmeldegruppe in ChurchTools sichtbar geschaltet** sein. ChurchTools legt sie beim Speichern eines Termins mit Anmeldung selbst an, aber unveröffentlicht – solange sie das bleibt, meldet ChurchTools dem Plugin gar keine Anmeldung. Ist die Anmeldung geschlossen (Gruppe inaktiv, nicht offen für Anmeldungen oder abgelaufen), erscheint nichts.

Die Plätze sind so alt wie der letzte Abgleich; die Anmeldeseite in ChurchTools zeigt immer den echten Stand.

### Teilen

Der „Teilen“-Button steht unter dem Termin, im Popup rechts unter der Beschreibung. Auf dem Telefon öffnet er das Teilen-Menü des Geräts, am Rechner legt er die Adresse des Termins in die Zwischenablage und meldet „Link kopiert“.

Im Bild zusammen mit dem Importieren-Button:

<img src="screenshots/teilen-popup.png" width="440" alt="Popup mit Teilen- und Importieren-Button unter der Beschreibung">

Auf der eigenen Terminseite steht er unter der vollen Breite, linksbündig an der Textkante – hier mit der Rückmeldung nach einem Klick am Rechner, daneben Importieren und Abonnieren:

<img src="screenshots/teilen-seite.png" width="600" alt="Eigene Terminseite mit Teilen-, Importieren- und Abonnieren-Button, dazu die Meldung Link kopiert">

### Importieren

Der „Importieren“-Button legt den Termin als Kalenderdatei ab, die Handy, Outlook und Thunderbird direkt öffnen – mit Titel, Zeit, Ort, Beschreibung, Kategorie und Bild, dazu Anschrift und Koordinaten, wo ChurchTools sie kennt.

Gehört der Termin zu einer Serie, fragt der Button nach dem Klick, was in die Datei soll: „Nur dieser Termin“ oder „Alle N Termine“. Die Zahl steht dort, weil „ganze Serie“ mehr verspräche, als sich halten lässt: Gezählt wird über den Basistermin aus ChurchTools, und ein dort einzeln nachbearbeitetes Datum zählt als eigener. Bei einem Einzeltermin entfällt die Rückfrage.

Die Datei ist eine Momentaufnahme: Ändert sich der Termin später, erfährt der Kalender davon nichts. Wer sie erneut herunterlädt, aktualisiert seinen Eintrag aber, statt einen zweiten anzulegen.

### Abonnieren

„Abonnieren“ trägt alle künftigen Termine des Kalenders dauerhaft ein. Der Kalender des Besuchers holt sie sich selbst wieder ab, Verschiebungen und Absagen kommen von allein an.

### Knöpfe ein- und ausschalten

Alle Knöpfe stehen unter *Einstellungen → Design → Detailansicht* unter *Aufbau der Detailansicht*, wo sie sich wie jedes andere Feld frei platzieren lassen; jeder ist einzeln schaltbar.

- **Anmelden** ist in Popup und Terminseite standardmäßig an – er erscheint ohnehin nur bei Terminen mit öffentlicher Anmeldung. Mit dem zweiten Häkchen „Auch in Liste und Kacheln anzeigen“ steht er zusätzlich auf jeder Kachel und Listenzeile, auch in der Ansicht „Nächster Termin“; das ist standardmäßig aus.
- **Teilen, Importieren und Abonnieren** sind standardmäßig aus. Zwei passen gut neben „Anmelden“, bei mehr wird es im Popup eng.

Keiner der Knöpfe lädt ein Skript von Drittanbietern oder ein Zählpixel.

## Adressen der Terminseiten

Jeder Termin hat eine eigene Adresse aus **Titel und Datum** (`gottesdienst-06-09-2026`), nicht aus einer Nummer und nicht aus dem Titel allein: „Gottesdienst“ gibt es jedes Wochenende, ein Titel benennt also eine Serie und nicht einen Termin. Ändert sich der Titel in ChurchTools, ändert sich die Adresse mit. Wird die Elternseite nachträglich gesetzt, leiten die bisherigen Adressen dauerhaft auf die neuen weiter. Wie man die Elternseite setzt: [Einrichtung, Schritt 6](EINRICHTUNG.md#6-eigene-terminseiten-optional).

## Dienste im Termintitel

ChurchTools hängt bei Diensten mit einer „Ergänzung für Termin-Titel“ für jede **zugesagte** Einteilung einen Text an den Termintitel („Gottesdienst mit Max Muster“). Mit **Termine → Synchronisation → „Dienste im Termintitel“** übernimmt das Plugin diese Titel. Die Option ist standardmäßig aus und wirkt ab dem nächsten Abgleich; Ein- und Ausschalten stößt einen Abgleich an, Ausschalten setzt die Titel sofort zurück.

- **Quelle ist der öffentliche Kalender-Feed von ChurchTools,** nicht die Dienstplan-Schnittstelle: Pro Kalender mit Terminen ruft der Abgleich einmal den Feed ab (ohne Anmeldung, der API-Schlüssel geht nicht mit). Das Plugin baut die Regel von ChurchTools nicht nach, es übernimmt den Titel aus dem Feed – und nur, wenn er den Titel aus ChurchTools ergänzt.
- **Die Namen werden damit öffentlich.** „Verstecke den Namen der eingetragenen Personen“ in ChurchTools ändert daran nichts. Wer keine Namen zeigen will, lässt die Ergänzung am Dienst leer.
- **Nicht erreichbar?** Dann zeigen die Termine für diesen Lauf ihren normalen Titel, der Abgleich läuft weiter, und das Protokoll nennt den Kalender.
- **Die Adresse der Terminseite bleibt gleich,** ebenso der Dateiname beim Herunterladen einer Serie: Sie entsteht weiter aus dem Titel ohne Ergänzung.

## Suchmaschinen und Bilder

- **Strukturierte Daten:** Jeder Termin trägt schema.org/Event-Daten (mit Anmeldung auch ein Angebot mit Anmeldeseite und Verfügbarkeit, ohne Preis), hat einen Eintrag in einer eigenen Sitemap und passende Angaben für die Vorschau beim Teilen – verträglich mit Yoast SEO und Rank Math.
- **Vollständiger Ort:** Der Ort steht als Anschrift mit Koordinaten, wo ChurchTools eine kennt – bei einem gebuchten Raum die Anschrift der Gemeinde, bei einem auswärtigen Termin dessen eigene.
- **Passende Bildgrößen:** eigene Bildbreiten plus `srcset`, WebP beim Import, ein Bild je Terminserie statt je Termin.
- **Keine Abrufe bei ChurchTools:** Bilder werden importiert statt nachgeladen; Besucher laden nichts von der ChurchTools-Domain.

## Eigenes Layout

Möglich, aber selten nötig: Die Templates aus `includes/Frontend/templates/` lassen sich nach `wp-content/themes/euer-theme/churchtools-plugin/` kopieren und dort anpassen – updatesicher. Details in der [readme.txt](../readme.txt); welche Vorlagen stabil bleiben, steht in der [Kompatibilitätszusage](COMPATIBILITY.md).

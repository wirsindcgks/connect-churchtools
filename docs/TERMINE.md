# Termine anzeigen

Zurück zur [Übersicht](../README.md).

Einbinden per Gutenberg-Block oder WPBakery-Element „Termine (ChurchTools)“ oder per Shortcode `[ctp_events]`. Alle drei können dasselbe. Fertige Beispiele mit den eigenen Kalendern und die Tabelle aller Optionen stehen unter *Termine → Einbinden*, die volle Referenz in der [readme.txt](../readme.txt).

## Die Ansichten

| Ansicht | `layout` | Beschreibung |
| --- | --- | --- |
| **Liste** | `list` | Kompakte Zeilen mit Datum, Titel, Zeit und Ort. |
| **Raster** | `grid` | Kacheln mit Bild und kurzem Auszug; ohne Bild eine Fläche in der Kalenderfarbe. |
| **Nächster Termin** | `upcoming` | Eine große Kachel, darunter die folgenden Termine. |
| **Monat** | `month` | Kalenderraster zum Blättern. |

Bilder zeigt die [Übersicht](../README.md#so-sieht-das-aus).

**Liste und Raster** zeigen zuerst den laufenden und den nächsten Monat; „Weitere Termine laden“ hängt weitere an (abschaltbar mit `paging="0"`). Darüber stehen auf Wunsch:

- **Eventfinder** (`finder="1"`): Knöpfe je Kalender, Tag und Zeitraum. Geht ein Zeitraum leer aus, stehen die nächsten Termine danach darunter.
- **Kalenderfilter** (`filter="1"`): dasselbe schlicht als Dropdown.
- **Suche** (`search="1"`), allein oder im Eventfinder.

Alle drei durchsuchen den ganzen synchronisierten Zeitraum und funktionieren hinter einem Caching-Plugin.

## Optionen

Für `[ctp_events]`; Block und WPBakery-Element bieten dasselbe. Das Aussehen kommt aus *Einstellungen → Design*.

| Attribut | Wirkung |
| --- | --- |
| `calendar`, `tags` | nur diese Kalender bzw. Tags |
| `layout` | `list`, `grid`, `upcoming` oder `month` |
| `limit` | Liste und Raster: höchstens so viele je Ladeschritt. „Nächster Termin“: Anzahl insgesamt, `0` = 10. Monat: ohne Wirkung |
| `months` | Monate je Schritt; `0` = Wert aus *Design → Listen*. Ein leerer Zeitraum springt zum nächsten Monat mit Terminen |
| `paging` | `0` blendet „Weitere Termine laden“ aus |
| `columns` | 2 bis 6, nur Raster, je Kachel mindestens 240px |
| `click` | `popup`, `page`, `none` oder `default` |
| `filter` | Kalenderfilter ab zwei Kalendern (Liste, Raster, Monat) |
| `search` | Suche in Titel, Untertitel und Ort (Liste, Raster) |
| `month_dividers` | Monatsüberschriften |
| `calendar_name` | `0` blendet den Kalendernamen an den Terminen aus; `1` (Standard) wie unter *Design* eingestellt. Im Monat ohne Wirkung |
| `finder` | Eventfinder, auch `eventfinder`; ersetzt `filter` und enthält die Suche. Im Monat ohne Zeitraum und Suche |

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

Seit 2.8 funktionieren die Shortcodes mit Gestaltung und Popup auch in Text-Widgets, in der Fußzeile und in Theme-Vorlagen, dort per `echo do_shortcode('[ctp_events layout="upcoming" limit="3"]');`.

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

## Monatsansicht

<img src="screenshots/monat.png" width="600" alt="Monatsansicht mit Kalenderraster, Terminen mit Uhrzeit und Titel in den Tagen und dem Tagesbereich darunter">

- **Blättern** mit ‹ › und „Heute“, auch ohne JavaScript: nicht vor den laufenden Monat, nach vorn, solange Termine folgen, höchstens 24 Monate. Mehrere Monatsansichten auf einer Seite teilen sich beim Neuladen den gewählten Monat (`?ctp_month=JJJJ-MM`).
- **Wochenbeginn** wie in den allgemeinen Einstellungen von WordPress.
- **Vergangene Tage** sind ausgegraut und zeigen, was die Aufbewahrungsfrist (*Termine → Synchronisation*, ab Werk 30 Tage) noch gespeichert hält.
- **Mehrtägige Termine** stehen an jedem ihrer Tage, ab dem zweiten gestrichelt als „Fortsetzung“.
- **Breit** zeigt jeder Tag bis zu drei Termine, dann „+N weitere“. Ein Klick darauf oder auf die Tageszahl öffnet den Tagesbereich unter dem Raster.
- **Auf dem Handy** (unter 600px) stehen Punkte im Raster, die Termine des gewählten Tages darunter.
- **Es gelten** `calendar`, `tags`, `click`, `filter` und `finder` (ohne Zeitraum-Knöpfe). Die übrigen Optionen sind ohne Wirkung.

<img src="screenshots/monat-handy.png" width="300" alt="Monatsansicht auf dem Handy: Raster mit farbigen Punkten, darunter die Termine des gewählten Tages">

## Termine, die gerade stattfinden

Ein laufender Termin trägt in Liste, Raster, „Nächster Termin“ und Detailansicht ein Kennzeichen neben dem Namen, ganztägige und mehrtägige an jedem ihrer Tage. Das Wort steht unter *Einstellungen → Design → Stil* bei **Laufende Termine**, ab Werk „Jetzt“; **ein leeres Feld schaltet es ab**.

Ob ein Termin läuft, entscheidet der Browser des Besuchers. So stimmt es auch auf einer Seite, die ein Caching-Plugin seit Stunden ausliefert. Ohne JavaScript erscheint es nicht.

## Tags

- **Auswählen:** Nur unter *Termine → Tags* angehakte Tags erscheinen; ab Werk keiner, weil Tags in ChurchTools oft interne Markierungen sind. Ein Haken wirkt sofort.
- **Anzeigen:** als farbiges Kennzeichen, in der Farbe aus ChurchTools oder sonst der des Kalenders. Abschaltbar unter *Einstellungen → Design → Detailansicht*, getrennt für Detailansicht und Kacheln.
- **Filtern:** Kalenderfilter und Eventfinder bieten sie an, sobald kommende Termine welche tragen.
- **Fest einschränken:** `tags="Familie,Draußen"` oder die Auswahl „Tags“ in Block und WPBakery-Element. Ein Tag genügt; mit `calendar` zusammen gilt beides.

## Termindetails

Ein Klick öffnet den Termin als **Popup** oder als **eigene Seite**, einstellbar unter *Einstellungen → Design → Detailansicht* oder je Einbindung mit `click`. Dort schaltet und platziert man unter *Aufbau der Detailansicht* auch die Knöpfe; im Popup passen zwei bis drei nebeneinander. Keiner lädt ein Skript von Drittanbietern oder ein Zählpixel.

### Anmelden

Ab Werk an. Erscheint bei Terminen mit Anmeldung und führt auf die Anmeldeseite in ChurchTools; die Website speichert keine Anmeldungen. Daneben stehen die freien Plätze, so alt wie der letzte Abgleich („Noch 3 Plätze frei“, „10+ Plätze frei“, „Ausgebucht – Warteliste“). Ausgebucht ohne Warteliste ist der Knopf ausgegraut.

<img src="screenshots/anmelden-popup.png" width="440" alt="Popup eines Termins mit Anmelden-Button, daneben Noch 3 Plätze frei, rechts der Teilen-Button">

**Kein Knopf zu sehen?** Dann ist die Anmeldegruppe in ChurchTools noch nicht sichtbar geschaltet: ChurchTools legt sie unveröffentlicht an und meldet dem Plugin bis dahin keine Anmeldung. Auch bei geschlossener Anmeldung erscheint nichts.

Mit „Auch in Liste und Kacheln anzeigen“ (ab Werk aus) steht der Knopf auch dort und in „Nächster Termin“:

<img src="screenshots/anmelden-kacheln.png" width="600" alt="Drei Terminkacheln mit Anmelden-Button: 10+ Plätze frei, ausgegraut mit Ausgebucht, Noch 3 Plätze frei">

### Weitere Informationen

Ab Werk aus. Führt zur Adresse, die am Termin in ChurchTools im Feld „Link“ steht, etwa zur Seite einer Freizeit. Adressen von ChurchTools selbst zeigt das Plugin nur, wenn Besucher sie öffnen können: öffentliche Gruppen (`/publicgroup/…`) und Gruppen-Homepages (`/grouphomepage/…`). Alles andere führt ohne Anmeldung auf die Anmeldemaske und entfällt.

Nach dem Update auf 2.11 kennt das Plugin die Links erst nach dem nächsten Abgleich.

### Kartenlink am Ort

Ab Werk aus. Setzt hinter den Ort „Auf Google Maps ansehen“, wenn ChurchTools eine Straße oder Koordinaten kennt; bei einem gebuchten Raum im Haus der Gemeinde gilt deren Anschrift. Es ist ein gewöhnlicher Link, keine eingebettete Karte: Google erfährt erst beim Klick etwas. Der Schalter gilt auch für die [Treffpunkte der Gruppen](GRUPPEN.md).

### Teilen

Ab Werk aus. Öffnet auf dem Telefon das Teilen-Menü, kopiert am Rechner die Adresse und meldet „Link kopiert“.

<img src="screenshots/teilen-popup.png" width="440" alt="Popup mit Teilen- und Importieren-Button unter der Beschreibung">

<img src="screenshots/teilen-seite.png" width="600" alt="Eigene Terminseite mit Teilen-, Importieren- und Abonnieren-Button, dazu die Meldung Link kopiert">

### Importieren

Ab Werk aus. Legt den Termin als Kalenderdatei ab. Bei einer Serie fragt der Knopf „Nur dieser Termin“ oder „Alle N Termine“; ein in ChurchTools einzeln bearbeitetes Datum zählt dabei als eigener Termin. Spätere Änderungen erreichen die Datei nicht, erneutes Herunterladen aktualisiert den Eintrag.

### Abonnieren

Ab Werk aus. Trägt alle künftigen Termine des Kalenders dauerhaft ein; Verschiebungen und Absagen kommen von selbst an. Wer Abonnieren einschaltet, schaltet Importieren am besten ab: Im Popup passen zwei Knöpfe gut, drei wird eng. Der öffentliche Feed enthält genau das, was auch auf der Website steht.

## Adressen der Terminseiten

Die Adresse besteht aus **Titel und Datum** (`gottesdienst-06-09-2026`), weil der Titel allein eine Serie benennt. Gibt es am selben Tag mehrere Termine mit demselben Titel, trägt jeder ab dem zweiten zusätzlich die Uhrzeit (`gottesdienst-06-09-2026-1100`). Ändert sich der Titel in ChurchTools, ändert sie sich mit. Wer nachträglich eine Elternseite setzt ([Einrichtung, Schritt 6](EINRICHTUNG.md#6-eigene-terminseiten-optional)), behält die alten Adressen als dauerhafte Weiterleitung.

## Dienste im Termintitel

ChurchTools hängt für jede **zugesagte** Einteilung die „Ergänzung für Termin-Titel“ des Dienstes an den Titel („Gottesdienst mit Max Muster“). *Termine → Synchronisation → „Dienste im Termintitel“* übernimmt das (ab Werk aus).

- **Die Namen werden damit öffentlich.** „Verstecke den Namen der eingetragenen Personen“ in ChurchTools ändert daran nichts. Wer keine Namen zeigen will, lässt die Ergänzung am Dienst leer.
- **Quelle** ist der öffentliche Kalender-Feed von ChurchTools, einmal je Kalender und Abgleich, ohne API-Key. Ist er nicht erreichbar, erscheint der normale Titel, und das Protokoll nennt den Kalender.
- **Die Adresse** der Terminseite bleibt gleich.

## Suchmaschinen

Jeder Termin trägt strukturierte Daten (schema.org/Event) samt Anmeldung, steht in einer eigenen Sitemap und hat eine Vorschau fürs Teilen. Als Ort steht dort die volle Anschrift mit Koordinaten, wo ChurchTools sie kennt; bei einem gebuchten Raum die der Gemeinde, sofern das Feld „Ort“ der Ressource in ChurchTools denselben Gebäudenamen trägt wie die Anschrift der Gemeinde.

## Eigenes Layout

Vorlagen aus `includes/Frontend/templates/` lassen sich nach `wp-content/themes/euer-theme/churchtools-plugin/` kopieren und dort updatesicher anpassen. Was sie bekommen und einbinden müssen, steht in der [Kompatibilitätszusage](COMPATIBILITY.md#vorlagen-im-theme).

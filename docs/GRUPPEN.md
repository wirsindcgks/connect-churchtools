# Gruppen anzeigen

Zurück zur [Übersicht](../README.md).

Die Gruppen einer Gruppen-Homepage in der Optik des Plugins statt im iframe: mit Zielgruppe, Treffzeit, Auszug und freien Plätzen. Ein Klick auf die Kachel öffnet den ganzen Text im Popup; der Button „In ChurchTools ansehen“ führt zur Anmeldung.

Voraussetzung ist eine aktive Homepage unter *ChurchTools → Gruppen → Homepages*, siehe [Einrichtung, Schritt 7](EINRICHTUNG.md#7-gruppen-zeigen-optional).

## Zwei Ansichten

**Raster:** alle Gruppen einer Homepage als Kacheln.

<img src="screenshots/gruppen.png" width="600" alt="Drei Gruppenkacheln mit dem Button In ChurchTools ansehen, eine davon mit der Zahl der freien Plätze">

**Hervorgehoben:** je Gruppe eine große Kachel, Bild neben einem kurzen Auszug.

<img src="screenshots/gruppen-hervorgehoben.png" width="600" alt="Zwei hervorgehobene Gruppen, Bild links, rechts Name, Text, Treffzeit und Button">

## Einbinden

**Block oder WPBakery:** „Gruppen (ChurchTools)“. Zuerst wählen, ob alle Gruppen einer Homepage oder einzelne erscheinen, dann Ansicht, „Gruppenfinder anzeigen“ und „Suchleiste anzeigen“.

**Shortcode:**

```
[ctp_groups homepage="Kleingruppen" columns="3"]
[ctp_groups groups="514,269" layout="featured"]
[ctp_groups homepage="Kleingruppen" finder="1" search="1"]
```

Ohne `homepage` und `groups` erscheinen die Gruppen aller aktiven Homepages, jede einmal, in der Reihenfolge der Homepages (seit 2.11). Steht eine Gruppe auf mehreren, gilt der Eintrag der ersten, auch beim Bild.

`groups` zeigt einzelne Gruppen in der angegebenen Reihenfolge; die IDs stehen unter *Gruppen → Gruppenliste*. Wählbar sind nur Gruppen aktiver Homepages. Fällt eine dort heraus, verschwindet sie von der Seite, und der Block zeigt sie als „nicht mehr verfügbar“. Fertige Beispiele stehen unter *Gruppen → Einbinden*.

| Attribut | Wirkung |
| --- | --- |
| `homepage` | Gruppen dieser Homepage |
| `groups` | einzelne Gruppen nach ID; geht `homepage` vor |
| `source` | `homepage` oder `groups`, leer = automatisch; setzt das WPBakery-Element selbst |
| `layout` | `grid` oder `featured` |
| `columns` | 2 bis 6, nur Raster |
| `click` | `popup`, `page`, `none` oder `default` |
| `finder` | `1` = Gruppenfinder, nur Raster; die Suche steht dann darin |
| `search` | `1` = Suche in Name, Kategorie, Wochentag, Zielgruppe und Beschreibung, nur Raster |

## Eigene Seiten

Seit 2.12 kann jede Gruppe eine eigene Adresse haben, zum Verschicken mit eigener Vorschau: `/<elternseite>/<name>-<nummer>/`. Ab Werk aus, ein Update ändert nichts.

<img src="screenshots/gruppenseite.png" width="600" alt="Eigene Seite einer Gruppe mit Zurück-Knopf, Bild, Name, freien Plätzen, Treffzeit, Zielgruppe, Beschreibung und Button nach ChurchTools">

1. Unter *ChurchTools → Gruppen → Eigene Seiten* bei „Adresse der Gruppenseiten“ eine Seite wählen, am besten die mit der Gruppenliste. Die Elternseiten der Termine und Beiträge gehen nicht.
2. Bei Bedarf „Bei Klick auf eine Kachel“ auf „Eigene Seite“ stellen. Bei „Popup“ öffnet der Klick weiter das Popup; der Verweis der Kachel (neuer Tab, ohne JavaScript) führt auf die Seite. Je Einbindung geht es mit `click` (`popup`, `page`, `none`). Ohne gewählte Seite öffnet „Eigene Seite“ das Popup.

Gut zu wissen:

- **Umbenennungen:** Wird eine Gruppe umbenannt, leitet die alte Adresse weiter. Wird die Elternseite umbenannt, laufen schon verschickte Links ins Leere.
- **Suchmaschinen:** Die Seiten sind ab Werk nicht freigegeben, weil Gruppennamen oft Personen nennen. Mit der Freigabe sind auch Beschreibung und, falls eingeschaltet, Treffpunkte auffindbar; Neuigkeiten stehen dann nur auf der Seite, wenn auch die [Beitragsseiten](BEITRAEGE.md#eigene-seiten) freigegeben sind. Freigegebene Gruppen mit Beschreibung, Zeit oder Treffpunkt stehen dann auch in `/churchtools-gruppen-sitemap.xml`, angekündigt in der `robots.txt`.
- **Nur freigegebene Gruppen:** Eine Gruppe, die auf keiner aktiven Homepage mehr steht, hat keine Seite (404).
- Eine echte Unterseite der Elternseite geht vor, auch wenn ihre Adresse wie die einer Gruppe aussieht.

## Gruppenfinder

Knöpfe für Kategorie, Wochentag und Zielgruppe über dem Raster, dazu auf Wunsch die Suche. Mehrere Knöpfe greifen zusammen: Musik und Sonntag zeigt die Musikgruppen am Sonntag. Gruppen für „Jeder“ passen zu jeder Zielgruppe.

<img src="screenshots/gruppenfinder.png" width="600" alt="Gruppenfinder mit Knöpfen für Kategorie, Wochentag und Zielgruppe, darunter ein Suchfeld und drei Gruppenkacheln">

**Die Knöpfe kommen aus ChurchTools:** nur Filter, die die Homepage dort eingeschaltet hat, und nur Knöpfe, die etwas eingrenzen. Dafür pflegen die Gruppenverantwortlichen je Gruppe:

| Feld in ChurchTools | Wofür |
| --- | --- |
| Kategorie | Themenknöpfe; die Kategorien legt ein Administrator in den Stammdaten an |
| Wochentag und Treffzeit | Knopf und Zeile auf der Kachel |
| Zielgruppe | Knopf „Für wen“ – „Jeder“ nur, wenn die Gruppe wirklich allen offen steht |
| Bild und Beschreibung | Kachel, Popup und Suche |
| Bildbeschreibung (freiwillig) | Alternativtext für Screenreader |
| Höchstzahl (freiwillig) | freie Plätze |

## Gut zu wissen

- **ChurchTools entscheidet, was erscheint:** die Gruppen, die die Homepage öffentlich zeigt, und Bilder nur, wo sie welche zeigt. Leiter und Angaben über Personen übernimmt das Plugin nie.
- **Freie Plätze** sind so alt wie der letzte Abgleich (ab Werk täglich, *Gruppen → Synchronisation*). Die Anmeldung in ChurchTools zeigt den echten Stand.
- **Statt des iframes:** Das Plugin übernimmt je Gruppe Name, Beschreibung, Kategorie, Treffzeit, Zielgruppe, freie Plätze, Bild und, falls eingeschaltet, den Treffpunkt.
- **Aussehen:** Es gilt *Einstellungen → Design*. Wer dort unter *Kachel* den Kalendernamen ausblendet, blendet hier die Zielgruppe aus.
- **Treffpunkt:** Mit „Treffpunkt der Gruppen übernehmen und anzeigen“ (*Gruppen → Synchronisation*, ab Werk aus) stehen die Treffpunkte aus ChurchTools auf Kachel (der erste) und im Popup (alle, höchstens fünf), und die Suche findet sie. Sie sind dann öffentlich sichtbar – Hauskreise treffen sich oft privat. Ob die Straße dabei ist, bestimmt „Straße anzeigen“ an der Gruppen-Homepage in ChurchTools. Ausschalten löscht sie sofort; ein Seiten-Cache folgt mit dem nächsten Abgleich. Wer unter *Design* den Ort ausblendet, blendet sie ebenfalls aus. Mit dem „Kartenlink“ (*Einstellungen → Design → Detailansicht*, ab Werk aus) steht im Popup hinter jedem Treffpunkt mit Straße ein Link zu Google Maps.
- **Button nach ChurchTools:** auf Kachel und im Popup (Standard), nur im Popup oder nirgends (*Gruppen → Synchronisation*). Ohne ihn kommen Besucher nicht zur Anmeldung; nur ohne JavaScript bleibt der Gruppenname ein Link nach ChurchTools, solange es keine [eigenen Seiten](#eigene-seiten) gibt.
- **Name im Button:** Hat die Gemeinde ChurchTools umbenannt, steht dieser Name im Button („In … ansehen“).
- **Neuigkeiten im Popup:** Mit „Neueste Beiträge im Gruppen-Popup zeigen“ stehen unter der Beschreibung bis zu drei [Beiträge](BEITRAEGE.md) der Gruppe zum Aufklappen (ab Werk aus).

  <img src="screenshots/gruppe-beitraege.png" width="600" alt="Gruppen-Popup mit dem Abschnitt Neuigkeiten, ein Beitrag aufgeklappt">

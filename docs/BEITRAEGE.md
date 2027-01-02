# Beiträge anzeigen

Zurück zur [Übersicht](../README.md).

Beiträge aus ChurchTools als Neuigkeiten: Kacheln mit Titel, Datum, Gruppe, Auszug und Bild. Ein Klick öffnet den ganzen Beitrag mit allen Bildern im Popup.

<img src="screenshots/beitraege.png" width="600" alt="Drei Beitragskacheln mit Bild, Titel, Auszug, Datum und Gruppe">

## Einschalten

*ChurchTools → Beiträge → Synchronisation*: **Beiträge öffentlicher Gruppen aus ChurchTools übernehmen** anhaken, Intervall wählen (ab Werk stündlich), speichern. Der erste Abgleich startet von selbst; vorher fragt das Plugin ChurchTools nicht nach Beiträgen. Der API-Key braucht keine eigenen Rechte.

Wer wieder ausschaltet, nimmt die Beiträge sofort von der Website; der nächste Lauf löscht sie samt Bildern.

## Was übernommen wird

**Nur Beiträge öffentlicher Gruppen, die für alle sichtbar sind, die die Gruppe sehen** – die neuesten 30 (einstellbar), mit Titel, Text, Datum, Gruppe und bis zu vier Bildern. **Keine Verfasser, Kommentare oder Reaktionen**, denn sie nennen Personen.

Beiträge nur für Mitglieder oder aus nicht öffentlichen Gruppen bleiben draußen, auch wenn der Key sie sehen darf; ebenso abgelaufene, gesperrte und aus anderen Instanzen eingebundene.

## Einbinden

**Block oder WPBakery:** „Beiträge (ChurchTools)“. Ohne Haken bei den Gruppen erscheinen alle.

**Shortcode:**

```
[ctp_posts]
[ctp_posts layout="featured" limit="1"]
[ctp_posts groups="31,44" columns="2" limit="4"]
[ctp_posts finder="1" search="1" paging="1"]
```

| Attribut | Bedeutung | Standard |
| --- | --- | --- |
| `groups` | nur diese Gruppen, IDs kommagetrennt (siehe *Beiträge → Beitragsliste*) | alle |
| `limit` | Anzahl, die neuesten zuerst; `0` = alle gespeicherten | `6` |
| `click` | `popup`, `page` (eigene Seite), `none` (nicht klickbar) oder `default` (die Einstellung, seit 2.12) | `default` |
| `layout` | `grid` (Kacheln) oder `featured` (je Beitrag eine große Kachel) | `grid` |
| `columns` | höchstens so viele Spalten, 2–6; nur bei `grid` | `3` |
| `finder` | `1` = Knöpfe für die Gruppen („Was gibt es Neues?“), ab zwei Gruppen; nur bei `grid` | `0` |
| `search` | `1` = Suchfeld für Titel, Gruppe und Text; nur bei `grid` | `0` |
| `paging` | `1` = Button „Weitere Beiträge anzeigen“, je Klick so viele wie `limit`; nur bei `grid` | `0` |

Finder und Suche filtern die Beiträge, die in der Seite stehen – ohne `paging` also nur die ersten `limit`, mit `paging` alle gespeicherten der Auswahl. Ohne JavaScript bleiben die ersten `limit` sichtbar.

## Anzahl

*ChurchTools → Beiträge → Synchronisation → Anzahl Beiträge*: wie viele der neuesten Beiträge gespeichert werden, 1 bis 100, ab Werk 30. Mehr Beiträge heißt mehr Bilder in der Mediathek; bei weniger verschwinden die ältesten samt Bildern und [eigenen Seiten](#eigene-seiten) beim nächsten Lauf. Eine Änderung startet den Abgleich sofort.

Beispiele mit den eigenen Gruppen stehen unter *Beiträge → Einbinden*.

## Eigene Seiten

Seit 2.12 kann jeder Beitrag eine eigene Adresse haben, zum Verschicken mit eigener Vorschau: `/<elternseite>/<titel>-<nummer>/`. Ab Werk aus, ein Update ändert nichts.

1. Unter *ChurchTools → Beiträge → Eigene Seiten* bei „Adresse der Beitragsseiten“ eine Seite wählen, am besten die mit der Beitragsliste. Die Elternseiten der Termine und Gruppen gehen nicht.
2. Bei Bedarf „Bei Klick auf eine Kachel“ auf „Eigene Seite“ stellen. Bei „Popup“ öffnet der Klick weiter das Popup; der Verweis der Kachel (neuer Tab, ohne JavaScript) führt auf die Seite. Je Einbindung geht es mit `click`. Ohne gewählte Seite öffnet „Eigene Seite“ das Popup.

Gut zu wissen:

- **Nur gespeicherte Beiträge haben eine Seite.** Ein abgelaufener, aus der Zahl gefallener oder ausgeschalteter Beitrag ergibt 404 – schon verschickte Links laufen dann ins Leere.
- **Umbenennungen:** Ein alter Titel leitet weiter. Wird die Elternseite umbenannt, gilt das nicht.
- **Suchmaschinen:** Ab Werk nicht freigegeben, weil Beiträge sich meist an die eigene Gruppe richten. Freigegeben stehen sie in `/churchtools-beitraege-sitemap.xml`, angekündigt in der `robots.txt`.
- **Kein Verfasser:** Die Seite zeigt Titel, Datum, Gruppe, Text und Bilder.
- Eine echte Unterseite der Elternseite geht vor, auch wenn ihre Adresse wie die eines Beitrags aussieht.

## Gut zu wissen

- **Aussehen:** Es gilt *Einstellungen → Design*. Wer dort unter *Kachel* den Kalendernamen ausblendet, blendet hier die Gruppe aus.
- **Im Gruppen-Popup:** „Neueste Beiträge im Gruppen-Popup zeigen“ (*Beiträge → Synchronisation*, ab Werk aus) zeigt unter der Beschreibung einer Gruppe ihre bis zu drei neuesten Beiträge zum Aufklappen.
- **Kein Button nach ChurchTools:** Ein Beitrag hat dort keine öffentliche Seite. Ohne JavaScript führt die Kachel zur öffentlichen Seite der Gruppe, solange es keine [eigenen Seiten](#eigene-seiten) gibt.
- **Störungen:** Liefert ChurchTools plötzlich keine Beiträge, bleiben die letzten drei Läufe lang stehen.

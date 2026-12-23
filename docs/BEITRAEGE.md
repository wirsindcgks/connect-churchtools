# Beiträge anzeigen

Zurück zur [Übersicht](../README.md).

Beiträge aus ChurchTools als Neuigkeiten: Kacheln mit Titel, Datum, Gruppe, Auszug und Bild. Ein Klick öffnet den ganzen Beitrag mit allen Bildern im Popup.

<img src="screenshots/beitraege.png" width="600" alt="Drei Beitragskacheln mit Bild, Titel, Auszug, Datum und Gruppe">

## Einschalten

*ChurchTools → Beiträge → Synchronisation*: **Beiträge öffentlicher Gruppen aus ChurchTools übernehmen** anhaken, Intervall wählen (ab Werk stündlich), speichern. Der erste Abgleich startet von selbst; vorher fragt das Plugin ChurchTools nicht nach Beiträgen. Der API-Key braucht keine eigenen Rechte.

Wer wieder ausschaltet, nimmt die Beiträge sofort von der Website; der nächste Lauf löscht sie samt Bildern.

## Was übernommen wird

**Nur Beiträge öffentlicher Gruppen, die für alle sichtbar sind, die die Gruppe sehen** – die neuesten 30, mit Titel, Text, Datum, Gruppe und bis zu vier Bildern. **Keine Verfasser, Kommentare oder Reaktionen**, denn sie nennen Personen.

Beiträge nur für Mitglieder oder aus nicht öffentlichen Gruppen bleiben draußen, auch wenn der Key sie sehen darf; ebenso abgelaufene, gesperrte und aus anderen Instanzen eingebundene.

## Einbinden

**Block oder WPBakery:** „Beiträge (ChurchTools)“. Ohne Haken bei den Gruppen erscheinen alle.

**Shortcode:**

```
[ctp_posts]
[ctp_posts layout="featured" limit="1"]
[ctp_posts groups="31,44" columns="2" limit="4"]
```

| Attribut | Bedeutung | Standard |
| --- | --- | --- |
| `groups` | nur diese Gruppen, IDs kommagetrennt (siehe *Beiträge → Beitragsliste*) | alle |
| `limit` | Anzahl, die neuesten zuerst; `0` = alle gespeicherten | `6` |
| `layout` | `grid` (Kacheln) oder `featured` (je Beitrag eine große Kachel) | `grid` |
| `columns` | höchstens so viele Spalten, 2–6; nur bei `grid` | `3` |

Beispiele mit den eigenen Gruppen stehen unter *Beiträge → Einbinden*.

## Gut zu wissen

- **Aussehen:** Es gilt *Einstellungen → Design*. Wer dort unter *Kachel* den Kalendernamen ausblendet, blendet hier die Gruppe aus.
- **Im Gruppen-Popup:** „Neueste Beiträge im Gruppen-Popup zeigen“ (*Beiträge → Synchronisation*, ab Werk aus) zeigt unter der Beschreibung einer Gruppe ihre bis zu drei neuesten Beiträge zum Aufklappen.
- **Kein Button nach ChurchTools:** Ein Beitrag hat dort keine öffentliche Seite. Ohne JavaScript führt die Kachel zur öffentlichen Seite der Gruppe.
- **Störungen:** Liefert ChurchTools plötzlich keine Beiträge, bleiben die letzten drei Läufe lang stehen.

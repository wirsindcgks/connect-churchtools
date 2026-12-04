# Connect ChurchTools

[![Version](https://img.shields.io/github/v/release/wirsindcgks/connect-churchtools?label=Version)](https://github.com/wirsindcgks/connect-churchtools/releases/latest)
[![Downloads](https://img.shields.io/github/downloads/wirsindcgks/connect-churchtools/total?label=Downloads "Abrufe der Release-Pakete – automatische Updates zählen mit, es sind also keine Installationszahlen")](https://github.com/wirsindcgks/connect-churchtools/releases)
[![Tests](https://img.shields.io/github/actions/workflow/status/wirsindcgks/connect-churchtools/ci.yml?branch=main&label=Tests "PHPUnit und PHPCS auf dem Hauptzweig")](https://github.com/wirsindcgks/connect-churchtools/actions/workflows/ci.yml)
![WordPress](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fwirsindcgks%2Fconnect-churchtools%2Fmain%2Fupdate.json&query=%24.requires&label=WordPress&prefix=%E2%89%A5)
![PHP](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fwirsindcgks%2Fconnect-churchtools%2Fmain%2Fupdate.json&query=%24.requires_php&label=PHP&prefix=%E2%89%A5)
[![Lizenz](https://img.shields.io/github/license/wirsindcgks/connect-churchtools?label=Lizenz)](LICENSE)

**Termine, Gruppen und Beiträge aus ChurchTools auf der eigenen WordPress-Website – einmal in ChurchTools gepflegt, auf der Website von selbst aktuell.**

*Connect ChurchTools ist ein unabhängiges Projekt und steht in keiner Verbindung zur ChurchTools Innovations GmbH, der Herstellerin von ChurchTools. ChurchTools ist eine Marke der ChurchTools Innovations GmbH.*

Das Plugin gleicht ausgewählte ChurchTools-Kalender, Gruppen-Homepages und auf Wunsch die Beiträge öffentlicher Gruppen regelmäßig ab und zeigt sie in fertig gestalteten Ansichten an. Farben, Ecken und Aufbau stellt man im Backend mit Live-Vorschau ein, ganz ohne CSS.

## Was es kann

- **Termine automatisch übernehmen:** Serien kommen als einzelne Termine an, abgesagte verschwinden wieder.
- **Vier Ansichten:** Liste, Raster, „Nächster Termin“ und Monat (Kalenderraster zum Blättern). Einbinden per Gutenberg-Block, WPBakery-Element oder Shortcode.
- **Schnell finden:** Eventfinder mit Themen- und Zeitraum-Knöpfen, Suche und Monatsüberschriften.
- **Termindetails** als Popup oder als eigene Seite, auf Wunsch zum Teilen, als Kalenderdatei oder als Kalender-Abo.
- **Anmeldung am Termin:** Hat ein Termin in ChurchTools eine Anmeldung, führt ein Button samt freien Plätzen direkt auf die Anmeldeseite.
- **Tags aus ChurchTools:** Ausgewählte Termin-Tags erscheinen als farbige Kennzeichen und lassen sich im Filter und im Eventfinder wählen oder fest vorgeben.
- **„Jetzt“ an laufenden Terminen:** Ein Termin, der gerade stattfindet, trägt ein Kennzeichen neben seinem Namen. Das Wort ist frei wählbar und lässt sich abschalten.
- **Gruppen statt iframe:** die Gruppen einer Gruppen-Homepage in derselben Optik, mit freien Plätzen und Gruppenfinder.
- **Beiträge als Neuigkeiten:** die Beiträge öffentlicher Gruppen als Kacheln, mit Bild und ganzem Text im Popup, auf Wunsch auch die neuesten Beiträge einer Gruppe in deren Popup – nur, wenn man sie einschaltet.
- **Gut für Suchmaschinen:** eigene Adresse je Termin, strukturierte Daten und Sitemap, verträglich mit Yoast SEO und Rank Math.
- **Datensparsam:** Bilder werden importiert, Besucher laden nichts von der ChurchTools-Domain. Die Teilen-Knöpfe kommen ohne Skript von Drittanbietern und ohne Zählpixel aus.
- **Updates** wie bei jedem anderen Plugin über die WordPress-Plugin-Übersicht.

## So sieht das aus

<table>
  <tr>
    <td width="50%" valign="top">
      <b>Kachelraster</b>: Bild, Datum und kurzer Auszug<br>
      <img src="docs/screenshots/grid.png" width="100%" alt="Kachelraster mit drei Spalten">
    </td>
    <td width="50%" valign="top">
      <b>Gruppen</b>: die Gruppen einer Homepage als Kacheln<br>
      <img src="docs/screenshots/gruppen.png" width="100%" alt="Drei Gruppenkacheln mit Treffzeit und freien Plätzen">
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <b>Nächster Termin</b>: groß, die folgenden darunter<br>
      <img src="docs/screenshots/naechster-termin.png" width="100%" alt="Große Kachel für den nächsten Termin, darunter die folgenden">
    </td>
    <td width="50%" valign="top">
      <b>Eventfinder</b>: nach Thema und Zeitraum filtern<br>
      <img src="docs/screenshots/eventfinder.png" width="100%" alt="Eventfinder mit Themen- und Zeitraum-Knöpfen über einer Terminliste">
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <b>Liste</b>: kompakt, nach Monaten gruppiert<br>
      <img src="docs/screenshots/liste.png" width="100%" alt="Terminliste mit Monatsüberschriften">
    </td>
    <td width="50%" valign="top">
      <b>Termindetails</b>: als Popup oder eigene Seite<br>
      <img src="docs/screenshots/popup.png" width="100%" alt="Popup mit Bild, Datum, Titel, Zeit, Ort und Beschreibung">
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <b>Monat</b>: Kalenderraster zum Blättern<br>
      <img src="docs/screenshots/monat.png" width="100%" alt="Monatsansicht mit Kalenderraster und den Terminen in ihren Tagen">
    </td>
    <td width="50%" valign="top">
      <b>Monat auf dem Handy</b>: Punkte im Raster, Termine des Tages darunter<br>
      <img src="docs/screenshots/monat-handy.png" width="60%" alt="Monatsansicht auf dem Handy mit farbigen Punkten und den Terminen des gewählten Tages">
    </td>
  </tr>
</table>

<sub>Alle Bilder zeigen erfundene Beispieltermine mit Platzhalterbildern.</sub>

## Installation

Voraussetzungen: WordPress ab 6.6, PHP ab 8.3, eine ChurchTools-Instanz und ein API-Key dafür.

1. Unter [Releases](https://github.com/wirsindcgks/connect-churchtools/releases/latest) die Datei `churchtools-plugin-vX.Y.Z.zip` herunterladen. **Nicht** „Source code (zip)“ – darin fehlen die gebauten Bestandteile, das Plugin läuft damit nicht.
2. In WordPress unter *Plugins → Installieren → Plugin hochladen* die ZIP-Datei installieren und aktivieren.
3. Im linken Menü erscheint **ChurchTools**. Neue Versionen meldet das Plugin danach selbst.

> **Umgezogen:** Bis Version 1.36.1 lag das Plugin unter `churchtools-plugin`. Installationen mit diesen Versionen fragen weiter die alte Adresse ab und bekommen keine Updates mehr angeboten. Einmal die aktuelle ZIP-Datei wie oben hochladen und *Aktuelle Version ersetzen* wählen – Einstellungen und Termine bleiben erhalten, danach laufen die Updates wieder von selbst. Ältere Versionen zum Zurückgehen liegen weiter unter den [bisherigen Releases](https://github.com/cgksmedia/churchtools-plugin/releases).

## Erste Schritte

1. **Verbinden:** *ChurchTools → Einstellungen → Verbindung* – Instanz-Name und API-Key eintragen.
2. **Kalender wählen:** *ChurchTools → Termine → Kalender* – Kalender laden und anhaken.
3. **Abgleichen:** *ChurchTools → Übersicht* – **Jetzt synchronisieren**.
4. **Einbauen:** auf einer Seite den Block „Termine (ChurchTools)“ einfügen, oder als Shortcode:

   ```
   [ctp_events layout="list" finder="1" search="1" month_dividers="1"]
   ```

Die ausführliche Anleitung mit Design, eigenen Terminseiten, Gruppen und Beiträgen steht unter [Einrichtung](docs/EINRICHTUNG.md).

## Dokumentation

| | |
| --- | --- |
| [Einrichtung](docs/EINRICHTUNG.md) | Verbindung, Kalender, Design, Terminseiten, API-Key |
| [Termine anzeigen](docs/TERMINE.md) | Ansichten, Beispiele, Optionen, Teilen, Importieren und Abonnieren |
| [Gruppen anzeigen](docs/GRUPPEN.md) | Gruppen-Homepages, Gruppenfinder, einzelne Gruppen hervorheben |
| [Beiträge anzeigen](docs/BEITRAEGE.md) | Beiträge öffentlicher Gruppen als Neuigkeiten, was übernommen wird |
| [Gut zu wissen](docs/GUT-ZU-WISSEN.md) | Caching-Plugins, Spaltenzahl, Grenzen, häufige Fragen |
| [readme.txt](readme.txt) | Vollständige Referenz aller Optionen und FAQ, im Backend unter *Plugins → Connect ChurchTools → Details* |
| [Changelog](CHANGELOG.md) | Was sich mit jeder Version geändert hat |

## Version 2.0

Seit 2.0 heißt das Plugin **Connect ChurchTools** (vorher *ChurchTools Events*) und braucht PHP 8.3 und WordPress 6.6. Einstellungen, Shortcodes, Blöcke und Adressen sind beim Update erhalten geblieben; Shortcodes, Vorlagen und Blöcke ändern sich seitdem nur noch mit einer neuen Hauptversion. Was genau zugesagt ist und was mit 2.0 entfallen ist, steht in der [Kompatibilitätszusage](docs/COMPATIBILITY.md).

## Hilfe und Mitmachen

Ein Problem gefunden oder etwas vermisst? Gern als [Issue](https://github.com/wirsindcgks/connect-churchtools/issues) melden.

Für Entwickler: Aufbau, lokale Entwicklung und Release-Ablauf stehen in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Lizenz

GPL-2.0-or-later, siehe [LICENSE](LICENSE).

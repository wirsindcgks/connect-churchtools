# Connect ChurchTools

[![Version](https://img.shields.io/github/v/release/wirsindcgks/connect-churchtools?label=Version)](https://github.com/wirsindcgks/connect-churchtools/releases/latest)
[![Downloads](https://img.shields.io/github/downloads/wirsindcgks/connect-churchtools/total?label=Downloads "Abrufe der Release-Pakete – automatische Updates zählen mit, es sind also keine Installationszahlen")](https://github.com/wirsindcgks/connect-churchtools/releases)
[![Tests](https://img.shields.io/github/actions/workflow/status/wirsindcgks/connect-churchtools/ci.yml?branch=main&label=Tests "PHPUnit und PHPCS auf dem Hauptzweig")](https://github.com/wirsindcgks/connect-churchtools/actions/workflows/ci.yml)
![WordPress](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fwirsindcgks%2Fconnect-churchtools%2Fmain%2Fupdate.json&query=%24.requires&label=WordPress&prefix=%E2%89%A5)
![PHP](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fwirsindcgks%2Fconnect-churchtools%2Fmain%2Fupdate.json&query=%24.requires_php&label=PHP&prefix=%E2%89%A5)
[![Lizenz](https://img.shields.io/github/license/wirsindcgks/connect-churchtools?label=Lizenz)](LICENSE)

**Termine, Gruppen und Beiträge aus ChurchTools auf der eigenen WordPress-Website – einmal in ChurchTools gepflegt, auf der Website von selbst aktuell.**

*Connect ChurchTools ist ein unabhängiges Projekt und steht in keiner Verbindung zur ChurchTools Innovations GmbH, der Herstellerin von ChurchTools. ChurchTools ist eine Marke der ChurchTools Innovations GmbH.*

Das Plugin gleicht ausgewählte Kalender, Gruppen-Homepages und auf Wunsch die Beiträge öffentlicher Gruppen regelmäßig ab. Das Aussehen stellt man im Backend mit Live-Vorschau ein, ganz ohne CSS.

## Was es kann

- **Termine** als Liste, Raster, „Nächster Termin“ oder Monat, mit Eventfinder, Suche und Tags. Serien kommen als einzelne Termine an, abgesagte verschwinden wieder. Was gerade läuft, trägt ein „Jetzt“.
- **Termindetails** als Popup oder eigene Seite, mit Anmeldung und freien Plätzen, auf Wunsch zum Teilen, als Kalenderdatei oder Abo.
- **Gruppen statt iframe,** mit Treffzeit, freien Plätzen und Gruppenfinder, auf Wunsch mit eigener Seite je Gruppe.
- **Beiträge als Neuigkeiten,** auf Wunsch auch im Popup ihrer Gruppe oder mit eigener Seite.
- **Drei Wege zum Einbinden:** Gutenberg-Block, WPBakery-Element oder Shortcode, dazu fertige Vorlagen für ganze Seiten.
- **Gut für Suchmaschinen:** eigene Adresse je Termin, auf Wunsch auch je Gruppe und Beitrag, strukturierte Daten und Sitemaps, verträglich mit Yoast SEO und Rank Math.
- **Datensparsam:** Besucher laden nichts von ChurchTools oder Drittanbietern.
- **Im Blick:** Verbindungsprüfung, Protokoll, Website-Zustand und WP-CLI zeigen, ob der Abgleich läuft.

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

> **Version 1.36.1 oder älter?** Sie bekommt keine Updates mehr angeboten, weil das Repository umgezogen ist. Einmal die aktuelle ZIP-Datei hochladen und *Aktuelle Version ersetzen* wählen; Einstellungen und Termine bleiben. Alte Versionen liegen unter den [bisherigen Releases](https://github.com/cgksmedia/churchtools-plugin/releases).

## Erste Schritte

1. **Verbinden:** *ChurchTools → Einstellungen → Verbindung* – Adresse eures ChurchTools und API-Key eintragen.
2. **Kalender wählen:** *Termine → Kalender* – laden und anhaken.
3. **Abgleichen:** *Übersicht* – **Jetzt synchronisieren**.
4. **Einbauen:** den Block „Termine (ChurchTools)“ einfügen, oder als Shortcode:

   ```
   [ctp_events layout="list" finder="1" search="1" month_dividers="1"]
   ```

## Dokumentation

| | |
| --- | --- |
| [Einrichtung](docs/EINRICHTUNG.md) | Verbindung, Design, Terminseiten, Betrieb |
| [Termine](docs/TERMINE.md) | Ansichten, Beispiele, Knöpfe, Tags |
| [Gruppen](docs/GRUPPEN.md) | Homepages, Gruppenfinder, Hervorheben |
| [Beiträge](docs/BEITRAEGE.md) | Was übernommen wird, Einbinden |
| [Gut zu wissen](docs/GUT-ZU-WISSEN.md) | Caching, Spaltenzahl, Formatierung, Barrierefreiheit |
| [readme.txt](readme.txt) | Referenz aller Optionen, FAQ, Datenschutz – im Backend unter *Plugins → Connect ChurchTools → Details* |
| [Kompatibilitätszusage](docs/COMPATIBILITY.md) | Was sich nur mit einer Hauptversion ändert, und was mit 2.0 entfallen ist |
| [Changelog](CHANGELOG.md) | Änderungen je Version |

## Hilfe und Mitmachen

Ein Problem gefunden oder etwas vermisst? Gern als [Issue](https://github.com/wirsindcgks/connect-churchtools/issues) melden.

Für Entwickler: Aufbau, lokale Entwicklung und Release-Ablauf stehen in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Lizenz

GPL-2.0-or-later, siehe [LICENSE](LICENSE).

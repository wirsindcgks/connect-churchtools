# Kompatibilitätszusage

Was sich **nur mit einer neuen Hauptversion** (3.0) ändert. Die Zusage gilt seit **2.0.0**. Die Versionsnummern folgen [Semantic Versioning](https://semver.org/lang/de/): Minor-Versionen (2.1, 2.2 …) bringen Neues, ohne dass eine Website etwas anpassen muss, Patch-Versionen (2.1.1 …) beheben Fehler.

## Was zugesagt ist

### Shortcodes

`[ctp_events]` mit den Attributen `calendar`, `tags` (seit 2.3), `layout` (`list`, `grid`, `upcoming`, `month` – seit 2.5), `limit`, `columns`, `click` (`default`, `popup`, `page`, `none`), `filter`, `search`, `month_dividers`, `finder` (früher `eventfinder`, beide gelten), `months`, `paging`, `calendar_name` (`1`, `0`; seit 2.14).

`[ctp_groups]` mit den Attributen `source` (`homepage`, `groups`), `homepage`, `groups`, `layout` (`grid`, `featured`), `columns`, `finder`, `search`, `click` (`default`, `popup`, `page`, `none`; seit 2.12). Ohne `homepage` und `groups` erscheinen die Gruppen aller aktiven Homepages (seit 2.11; davor blieb die Liste bei mehreren aktiven Homepages leer).

`[ctp_posts]` (seit 1.38.0) mit den Attributen `groups`, `layout` (`grid`, `featured`), `columns`, `limit` (`0` = alle gespeicherten); seit 2.11 `finder`, `search`, `paging` (ab Werk `0`); seit 2.12 `click` (`default`, `popup`, `page`, `none`).

Zugesagt sind Name, erlaubte Werte und Bedeutung. Neue können jederzeit dazukommen; Standardwerte ändern sich nur, wenn bestehende Seiten gleich bleiben. Beschreibung: [readme.txt](../readme.txt).

### Adressen

Die Seiten der Gruppen liegen seit 2.12 unter `/<elternseite>/<name>-<id>/` mit der Gruppen-ID aus ChurchTools; ein alter Name leitet mit 301 weiter. Die der Beiträge ebenso unter `/<elternseite>/<titel>-<id>/` mit der Beitrags-ID.

### Blöcke und WPBakery-Elemente

Die Blöcke `churchtools-plugin/event-list`, `churchtools-plugin/group-list` und `churchtools-plugin/post-list` mit ihren gespeicherten Attributen, die WPBakery-Elemente `ctp_events`, `ctp_groups` und `ctp_posts` mit ihren Parametern. Seit 2.3 gehören dazu das Block-Attribut `tagIds` und der WPBakery-Parameter `tags`, seit 2.14 das Block-Attribut `calendarName` und der WPBakery-Parameter `calendar_name`. Eine gespeicherte Seite rendert nach einem Minor-Update gleich. Nicht zugesagt sind Beschriftungen im Editor und der Inhalt der Block-Vorlagen (seit 2.7); eingefügt sind sie normale Blöcke.

### Vorlagen im Theme

Ein Theme kann diese Dateien unter `wp-content/themes/<theme>/churchtools-plugin/` überschreiben:

| Datei | Bekommt | Muss einbinden |
| --- | --- | --- |
| `event-list.php` | `$events`, `$args`, `$filterCalendars` | `partials/event-list-items.php` (sonst `paging="0"`) |
| `event-grid.php` | `$events`, `$args`, `$filterCalendars` | `partials/event-grid-items.php` (sonst `paging="0"`) |
| `event-upcoming.php` | `$events`, `$args` | – |
| `event-month.php` (seit 2.5) | `$events`, `$args`, `$filterCalendars` | `partials/event-month-grid.php` (sonst bekommt sie nach dem Blättern das Standard-Markup); für das Popup einmal `partials/modal.php` |
| `event-detail.php` | `$event`, `$order`, `$backUrl`, `$designClass`, `$designStyle`, `$detailContext` | `partials/event-detail-content.php` |
| `group-grid.php` | `$groups`, `$args` | `partials/group-cta.php` für den Button nach ChurchTools; für das Popup je Kachel `partials/group-detail.php` in einem `<template class="ctp-events__detail-template">` und einmal `partials/modal.php`; `$args['click_behavior']` für `click` und `$group['detail_url']` für den Verweis (seit 2.12, eine ältere Kopie öffnet immer das Popup) |
| `group-featured.php` | `$groups`, `$args` | wie `group-grid.php` |
| `group-page.php` (seit 2.12) | `$group`, `$args`, `$backUrl`, `$designClass`, `$designStyle`, `$detailContext` | `partials/group-detail.php` mit `$titleId` |
| `post-grid.php` | `$posts`, `$args` | `partials/post-finder.php` für `finder` und `search`, `partials/post-more.php` und `hidden` ab der Kachel nach `limit` für `paging` (sonst `paging="0"`; seit 2.11); für das Popup je Kachel `partials/post-detail.php` in einem `<template class="ctp-events__detail-template">` und einmal `partials/modal.php`; `$args['click_behavior']` für `click` und `$ctpPost['detail_url']` für den Verweis (seit 2.12, eine ältere Kopie öffnet immer das Popup) |
| `post-featured.php` | `$posts`, `$args` | wie `post-grid.php` |
| `post-page.php` (seit 2.12) | `$ctpPost`, `$args`, `$backUrl`, `$designClass`, `$designStyle`, `$detailContext` | `partials/post-detail.php` mit `$titleId` |

Zugesagt sind die Dateinamen, die Variablen und die Schlüssel, die in den mitgelieferten Vorlagen gelesen werden. Neue Schlüssel können dazukommen, und die mitgelieferten Vorlagen selbst können sich jederzeit ändern. Ihre Zeile `@version x.y.z` nennt die Version, ab der Kopien nachziehen sollten. Ist eine Kopie älter oder fehlt ihr die Zeile, nennt das Backend die Datei: mit dem Original abgleichen und die Zeile anheben.

Die Partials unter `partials/` sind **nicht** einzeln überschreibbar und nicht zugesagt.

### CSS

- **Container-Klassen**: `ctp-events`, `ctp-events--list`, `ctp-events--grid`, `ctp-events--upcoming`, `ctp-events--month` (seit 2.5), `ctp-events--detail`, `ctp-groups`, `ctp-groups--featured`, `ctp-posts`, `ctp-posts--featured`.
- **Klassen in den überschreibbaren Vorlagen** (`ctp-events__…`, `ctp-groups__…`, `ctp-posts__…`) bleiben erhalten; neue können dazukommen.
- **Buttons**: `ctp-button` (betont) und `ctp-button ctp-button--quiet` (zurückhaltend), auch für Buttons in eigenen Vorlagen. Die Variablen `--ctp-btn-*` sind nicht zugesagt.
- **Custom Properties**, über die ein Theme das Aussehen anpassen kann: `--ctp-accent`, `--ctp-color-surface`, `--ctp-color-text`, `--ctp-color-muted`, `--ctp-color-border`, `--ctp-color-button`, `--ctp-color-button-text`, `--ctp-color-button-border`, `--ctp-color-button-strong`, `--ctp-color-button-strong-text`, `--ctp-radius`, `--ctp-radius-pill`, `--ctp-shadow`, `--ctp-gap`, `--ctp-font-base`, `--ctp-card-min`.

Nicht zugesagt: konkrete Abstände, Größen und Farbwerte, die `--ctp-order-*`-Variablen (setzt das Design im Backend), die berechneten Farben `--ctp-accent-text`, `--ctp-accent-on`, `--ctp-accent-default`, `--ctp-button-ground`, `--ctp-tag-ink` und `--ctp-tag-lift` (seit 2.10) und die abgeleiteten Schriftgrößen (`--ctp-font-xs` bis `--ctp-font-xl` folgen `--ctp-font-base`).

### Adressen

- Kalender-Abo: `/churchtools-termine.ics`, Auswahl über `?kalender=` (IDs oder Namen)
- Termin-Sitemap: `/churchtools-termine-sitemap.xml`
- Gruppen-Sitemap: `/churchtools-gruppen-sitemap.xml` (seit 2.12, leer ohne Freigabe für Suchmaschinen)
- Beitrags-Sitemap: `/churchtools-beitraege-sitemap.xml` (seit 2.12, ebenso)
- Terminseiten: `/churchtools-termin/<id>/` sowie `/<elternseite>/<titel>-<datum>/`, wenn eine Elternseite gesetzt ist; die ältere Form leitet dauerhaft auf die neuere weiter. Gleichnamige Termine am selben Tag tragen ab dem zweiten die Uhrzeit (`<titel>-<datum>-1100`), bei gleicher Uhrzeit dazu die Termin-ID aus ChurchTools

### Hooks

Beides sind Aktionen, keine Filter:

- `ctp_log` (seit 1.35.0): bei jedem Protokolleintrag, mit `(string $level, string $area, string $message, array $context)`. `$level`: `error`, `warning`, `info`; `$area`: `events`, `groups`, `posts` (seit 1.38.0), `images`, `migration`; `$context` ist bereinigt – kein API-Key, keine Personendaten, keine Adresse mit Abfrageteil.
- `ctp_synced` (seit 2.7.0): nach jedem Abgleich, der Daten gespeichert hat, mit `(string $area)` – `events`, `groups` oder `posts`. Gedacht zum Beispiel, um den Seiten-Cache zu leeren:

  ```php
  add_action( 'ctp_synced', function ( string $area ) {
      if ( function_exists( 'w3tc_flush_posts' ) ) {
          w3tc_flush_posts(); // W3 Total Cache
      }
  } );
  ```

### WP-CLI (seit 2.7.0)

`wp churchtools sync [termine|gruppen|beitraege]` und `wp churchtools status`, Ausgang 1 bei einem Fehler. Nicht zugesagt ist der Wortlaut der Ausgabe.

## Was nicht zugesagt ist

- PHP-Klassen, Methoden und Konstanten unter `includes/` – außer den Hooks oben gibt es keine PHP-Schnittstelle
- Datenbanktabelle, Optionen und ihre Inhalte
- das Markup und die Klassen außerhalb der überschreibbaren Vorlagen (Backend, Popup-Rahmen, Partials)
- Texte und Beschriftungen

## Wie etwas abgekündigt wird

1. Mindestens eine Minor-Version vorher steht es im Changelog, in der Upgrade Notice der readme.txt und – wenn eine Website etwas tun muss – als Hinweis im Backend, samt Prüfung, ob es diese Website betrifft.
2. Entfernt wird es erst mit der nächsten Hauptversion.
3. Was eine Website selbst umstellen kann (Einstellungen, gespeicherte Werte), stellt ein Update nach Möglichkeit selbst um, bevor der alte Weg entfällt.

## Was sich mit 2.0.0 geändert hat

- **Neuer Name „Connect ChurchTools“**, Mindestversionen PHP 8.3 und WordPress 6.6.
- **Übergangswege sind entfallen.** Wer von einer Version vor 1.27.0 direkt auf 2.x springt, trägt den API-Key neu ein (das Backend meldet es). Die Räume-Einstellung aus 1.12 ist unter *Termine → Räume* neu zu wählen; sonst gilt „Nur nennen, wenn genau ein ausgewählter Raum gebucht ist“. Backend-Adressen aus der Zeit vor 1.26 leiten nicht mehr weiter.
- **Erhalten geblieben** sind Einstellungen, Auswahl, Design, alle Einbindungen, die Adressen und die technische Kennung `churchtools-plugin`, über die Updates kommen.

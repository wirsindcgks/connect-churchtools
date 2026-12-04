# Kompatibilitätszusage

Was sich an diesem Plugin **nur mit einer neuen Hauptversion** ändert – und was dagegen jederzeit ändern darf. Die Zusage gilt seit **2.0.0** (angekündigt mit 1.29.0).

Die Versionsnummern folgen [Semantic Versioning](https://semver.org/lang/de/): Eine Minor-Version (2.1, 2.2 …) bringt Neues, ohne dass eine Website etwas anpassen muss; eine Patch-Version (2.1.1 …) behebt Fehler. Was unten zugesagt ist, bricht erst eine neue Hauptversion (3.0).

## Was sich mit 2.0.0 geändert hat

- **Neuer Name: „Connect ChurchTools“.** Connect ChurchTools ist ein unabhängiges Projekt und steht in keiner Verbindung zur ChurchTools Innovations GmbH, der Herstellerin von ChurchTools. ChurchTools ist eine Marke der ChurchTools Innovations GmbH.
- **Mindestversionen: PHP 8.3 und WordPress 6.6.** Darunter lässt sich 2.0 nicht aktivieren, und WordPress bietet das Update dort nicht an.
- **Übergangswege für Einstellungen aus älteren Versionen sind entfallen.** 1.27.0 bis 1.39.0 haben sie bei jedem Update ins aktuelle Format umgeschrieben und in der Übersicht unter „Vorbereitung auf 2.0.0“ gezeigt, was noch offen war. Wer von einer älteren Version direkt auf 2.x springt:
  - Ein API-Key in der Verschlüsselung vor 1.27.0 wird nicht mehr gelesen. Das Backend meldet es; dann einmal unter *Einstellungen → Verbindung* neu eintragen.
  - Die Räume-Einstellung aus 1.12 gilt nicht mehr; ohne neuere Auswahl gilt „Nur nennen, wenn genau ein ausgewählter Raum gebucht ist“. Unter *Termine → Räume* lässt sie sich wieder einstellen.
  - Backend-Adressen aus der Zeit vor 1.26 (`page=churchtools-plugin&tab=…`) leiten nicht mehr weiter.
- **Die Zusage unten gilt.**

**Blieb beim Update auf 2.0 erhalten:** Einstellungen, Kalender- und Gruppenauswahl, die Beiträge, Design, alle Shortcodes, Blöcke und WPBakery-Elemente auf bestehenden Seiten, die Adressen der Terminseiten und der Kalender-Abos. Ordner und technische Kennung des Plugins (`churchtools-plugin`) ändern sich nicht – Updates kommen weiter auf dem gewohnten Weg.

## Was zugesagt ist

### Shortcodes

`[ctp_events]` mit den Attributen `calendar`, `tags` (seit 2.3), `layout` (`list`, `grid`, `upcoming`, `month` – seit 2.5), `limit`, `columns`, `click` (`default`, `popup`, `page`, `none`), `filter`, `search`, `month_dividers`, `finder` (früher `eventfinder`, beide gelten), `months`, `paging`.

`[ctp_groups]` mit den Attributen `source` (`homepage`, `groups`), `homepage`, `groups`, `layout` (`grid`, `featured`), `columns`, `finder`, `search`.

`[ctp_posts]` (seit 1.38.0) mit den Attributen `groups`, `layout` (`grid`, `featured`), `columns`, `limit` (`0` = alle gespeicherten).

Zugesagt sind Name, erlaubte Werte und Bedeutung. Neue Attribute und neue Werte können in jeder Minor-Version dazukommen; Standardwerte ändern sich nur, wenn sich dadurch auf bestehenden Seiten nichts ändert. Die Beschreibung jedes Attributs steht in der [readme.txt](../readme.txt) und im Backend unter *Einbinden*.

### Blöcke und WPBakery-Elemente

Die Blöcke `churchtools-plugin/event-list`, `churchtools-plugin/group-list` und `churchtools-plugin/post-list` mit ihren gespeicherten Attributen, die WPBakery-Elemente `ctp_events`, `ctp_groups` und `ctp_posts` mit ihren Parametern. Seit 2.3 gehören dazu das Block-Attribut `tagIds` und der WPBakery-Parameter `tags`. Eine gespeicherte Seite rendert nach einem Minor-Update gleich.

Nicht zugesagt sind die Beschriftungen im Editor – mit 2.0 heißen die Blöcke zum Beispiel anders, gespeicherte Seiten betrifft das nicht.

### Vorlagen im Theme

Ein Theme kann diese Dateien unter `wp-content/themes/<theme>/churchtools-plugin/` überschreiben:

| Datei | Bekommt | Muss einbinden |
| --- | --- | --- |
| `event-list.php` | `$events`, `$args`, `$filterCalendars` | `partials/event-list-items.php` (sonst `paging="0"`) |
| `event-grid.php` | `$events`, `$args`, `$filterCalendars` | `partials/event-grid-items.php` (sonst `paging="0"`) |
| `event-upcoming.php` | `$events`, `$args` | – |
| `event-month.php` (seit 2.5) | `$events`, `$args`, `$filterCalendars` | `partials/event-month-grid.php` (sonst bekommt sie nach dem Blättern das Standard-Markup); für das Popup einmal `partials/modal.php` |
| `event-detail.php` | `$event`, `$order`, `$backUrl`, `$designClass`, `$designStyle`, `$detailContext` | `partials/event-detail-content.php` |
| `group-grid.php` | `$groups`, `$args` | `partials/group-cta.php` für den Button nach ChurchTools; für das Popup je Kachel `partials/group-detail.php` in einem `<template class="ctp-events__detail-template">` und einmal `partials/modal.php` |
| `group-featured.php` | `$groups`, `$args` | `partials/group-cta.php` |
| `post-grid.php` | `$posts`, `$args` | für das Popup je Kachel `partials/post-detail.php` in einem `<template class="ctp-events__detail-template">` und einmal `partials/modal.php` |
| `post-featured.php` | `$posts`, `$args` | wie `post-grid.php` |

Zugesagt sind die Dateinamen, die Variablen und die Schlüssel, die in den mitgelieferten Vorlagen gelesen werden. Neue Schlüssel können dazukommen. Die mitgelieferten Vorlagen selbst können sich in jeder Version ändern – eine Kopie im Theme bekommt solche Änderungen nicht und sollte nach Updates mit dem Original verglichen werden. Dafür trägt jede Vorlage seit 1.39.0 im Kopf eine Zeile `@version x.y.z`: die Version, mit der sie sich zuletzt so geändert hat, dass Kopien nachziehen sollten. Ist die Kopie im Theme älter oder hat sie keine solche Zeile, nennt ein Hinweis auf den Seiten des Plugins die Datei. Nach dem Abgleich die Zeile in der Kopie auf die Version des Originals setzen, dann verschwindet der Hinweis.

Die Partials unter `partials/` sind **nicht** einzeln überschreibbar und nicht zugesagt.

### CSS

- **Container-Klassen**: `ctp-events`, `ctp-events--list`, `ctp-events--grid`, `ctp-events--upcoming`, `ctp-events--month` (seit 2.5), `ctp-events--detail`, `ctp-groups`, `ctp-groups--featured`, `ctp-posts`, `ctp-posts--featured`.
- **Klassen in den überschreibbaren Vorlagen** (`ctp-events__…`, `ctp-groups__…`, `ctp-posts__…`) bleiben erhalten; neue können dazukommen.
- **Buttons**: `ctp-button` (betont: Rand, beim Überfahren gefüllt) und `ctp-button ctp-button--quiet` (zurückhaltend). Farben und Zustände aller Buttons kommen von diesen Klassen, samt Schutz gegen Link-Regeln des Themes; eine Vorlage im Theme, die einen Button mitbringt, gibt ihm diese Klassen. Die Variablen `--ctp-btn-*` darin sind nicht zugesagt.
- **Custom Properties**, über die ein Theme das Aussehen anpassen kann: `--ctp-accent`, `--ctp-color-surface`, `--ctp-color-text`, `--ctp-color-muted`, `--ctp-color-border`, `--ctp-color-button`, `--ctp-color-button-text`, `--ctp-color-button-border`, `--ctp-color-button-strong`, `--ctp-color-button-strong-text`, `--ctp-radius`, `--ctp-radius-pill`, `--ctp-shadow`, `--ctp-gap`, `--ctp-font-base`, `--ctp-card-min`.

Nicht zugesagt: konkrete Abstände, Größen und Farbwerte, die `--ctp-order-*`-Variablen (setzt das Design im Backend) und die abgeleiteten Schriftgrößen (`--ctp-font-xs` bis `--ctp-font-xl` folgen `--ctp-font-base`).

### Adressen

- Kalender-Abo: `/churchtools-termine.ics`, Auswahl über `?kalender=` (IDs oder Namen)
- Termin-Sitemap: `/churchtools-termine-sitemap.xml`
- Terminseiten: `/churchtools-termin/<id>/` sowie `/<elternseite>/<titel>-<datum>/`, wenn eine Elternseite gesetzt ist; die ältere Form leitet dauerhaft auf die neuere weiter

### Hooks

- `ctp_log` (seit 1.35.0, der erste Hook, den dieses Plugin anbietet): feuert bei jedem Protokolleintrag (`Log::error()`/`warning()`/`info()`) mit `(string $level, string $area, string $message, array $context)`. `$level` ist eine von `error`, `warning`, `info`; `$area` eine von `events`, `groups`, `posts` (seit 1.38.0), `images`, `migration`; `$context` ist bereits bereinigt – kein API-Key, keine Personendaten, keine Adresse mit Abfrageteil. Eine Aktion, kein Filter: Ein angehängter Callback bekommt keinen Rückgabewert ausgewertet.

## Was nicht zugesagt ist

- PHP-Klassen, Methoden und Konstanten unter `includes/` – außer dem Hook oben bietet das Plugin keine PHP-Schnittstelle an
- Datenbanktabelle, Optionen und ihre Inhalte
- das Markup und die Klassen außerhalb der überschreibbaren Vorlagen (Backend, Popup-Rahmen, Partials)
- Texte und Beschriftungen

## Wie etwas abgekündigt wird

1. Mindestens eine Minor-Version vorher steht es im Changelog, in der Upgrade Notice der readme.txt und – wenn eine Website etwas tun muss – als Hinweis im Backend, samt Prüfung, ob es diese Website betrifft.
2. Entfernt wird es erst mit der nächsten Hauptversion.
3. Was eine Website selbst umstellen kann (Einstellungen, gespeicherte Werte), stellt ein Update nach Möglichkeit selbst um, bevor der alte Weg entfällt.

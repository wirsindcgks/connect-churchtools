# Einrichtung

Zurück zur [Übersicht](../README.md); die Installation steht dort.

## Das Backend im Überblick

Im WordPress-Menü erscheint **ChurchTools** mit fünf Bereichen, darin Reiter:

| Bereich | Enthält |
| --- | --- |
| **Übersicht** | Zustand von Terminen, Gruppen und Beiträgen |
| **Termine** | Terminliste, Kalender, Räume, Tags, Synchronisation, Einbinden |
| **Gruppen** | Gruppenliste, Homepages, Synchronisation, Einbinden |
| **Beiträge** | Beitragsliste, Synchronisation, Einbinden |
| **Einstellungen** | Verbindung, Design, Updates, Protokoll |

## Schritt für Schritt

Die **Übersicht** zeigt die ersten vier Schritte als Checkliste; sie verschwindet, sobald alles erledigt ist. Termine in Widgets oder Theme-Vorlagen erkennt sie nicht; dann **Checkliste ausblenden** wählen.

### 1. Verbindung herstellen

Das Plugin braucht den Namen der ChurchTools-Instanz und einen API-Key. Der API-Key ist ein Login-Token aus ChurchTools, und zwar das der Person, die dort gerade angemeldet ist.

1. In ChurchTools einen eigenen Benutzer nur für die Website anlegen, der die gewünschten Kalender und Räume sehen darf und sonst nichts. Fehlen dir die Rechte dafür, macht das eure ChurchTools-Administration.
2. Mit diesem Benutzer in ChurchTools anmelden, am einfachsten in einem privaten Browserfenster. Mit dem eigenen Konto bekäme die Website alle eigenen Rechte.
3. Oben rechts auf das Profilbild klicken und „Mein Profil“ wählen.

   <img src="screenshots/login-token-menue.png" width="294" alt="Geöffnetes Menü unter dem Profilbild in ChurchTools, oberster Eintrag „Mein Profil“">

4. Ganz unten auf der Seite im Abschnitt „Login-Token“ auf „Login-Token anzeigen“ klicken und das Token kopieren.

   <img src="screenshots/login-token-anzeigen.png" width="540" alt="Abschnitt „Login-Token“ in „Mein Profil“ mit dem Knopf „Login-Token anzeigen“">

5. In WordPress unter *Einstellungen → Verbindung* den Instanz-Namen eintragen – bei `https://musterkirche.church.tools` also `musterkirche` – und das Token als API-Key einfügen. Leitet ChurchTools im Browser auf eine Adresse unter `krz.tools` weiter, die ganze Adresse eintragen, z. B. `musterkirche.krz.tools`. Andere Adressen unterstützt das Plugin nicht.
6. **Verbindung testen** klicken und danach speichern.

Das Token ist so vertraulich wie ein Passwort: nicht per E-Mail oder Chat verschicken und auf Bildschirmfotos abdecken. Wer später eine andere Instanz einträgt, gibt deren API-Key gleich mit ein: Der gespeicherte Key wird an keine andere Adresse geschickt.

Der Key darf alles, was seine Person darf, und läuft nicht ab, daher der eigene Benutzer. Ihn **nicht in Gruppen aufnehmen**: Als Mitglied sähe er auch interne Beiträge. Das Plugin filtert sie heraus, aber was der Key nicht sieht, kann nicht durchrutschen.

**Verbindung testen** prüft Instanz-Namen und API-Key, auch ungespeichert, und zeigt seit 2.7, was der Key sieht: Kalender, Räume, Homepages, Tags und Beiträge. Steht dort „keine sichtbar“, fehlt das Recht in ChurchTools.

### 2. Kalender auswählen

*Termine → Kalender*: **Kalender laden** und anhaken. Je Kalender optional eine **Farbe** und ein **Standardbild** für Termine ohne eigenes Bild.

Jeder Abgleich holt auch die Kalenderliste neu; Farben und Bilder bleiben. Warnt das Plugin bei einem Kalender „Kein Gemeindekalender“, erscheinen seine Termine trotzdem: hier ausschalten oder in ChurchTools als Gemeindekalender führen.

### 3. Erstmals abgleichen

*Übersicht*: **Jetzt synchronisieren**. Danach läuft der Abgleich von selbst. Intervall, Vorlaufzeitraum und Aufbewahrungsfrist stehen unter *Termine → Synchronisation*.

### 4. Termine einbauen

Den Block „Termine (ChurchTools)“, das WPBakery-Element oder den Shortcode einfügen, siehe [Termine anzeigen](TERMINE.md). Fertige Seiten bietet der Block-Editor seit 2.7 unter *Vorlagen → ChurchTools*: Startseite, Terminseite und Gruppenseite.

### 5. Aussehen anpassen

*Einstellungen → Design*, mit Vorschau:

| Bereich | Einstellungen |
| --- | --- |
| **Stil** | Vorlage (Standard, Ruhig, Warm, Strukturiert), Ecken, Akzent- und Buttonfarbe, Wort für laufende Termine |
| **Kachel** | Reihenfolge und Sichtbarkeit der Angaben, Bildformat |
| **Detailansicht** | Klickverhalten, Adresse, Knöpfe, Reihenfolge |
| **Listen** | Zeitraum pro Seite |

Einzeleinstellungen gelten vor der Vorlage. Alles gilt auch für Gruppen und Beiträge.

- **Reihenfolge:** ziehen oder mit den Pfeilknöpfen. Trenner und Abstände lassen sich beliebig oft einfügen und mit × entfernen. Ein Bild steht über oder unter dem Text, nie dazwischen.
- **Sichtbarkeit:** Der Titel bleibt immer. Popup und eigene Seite folgen dem Aufbau der Detailansicht. In der Liste steht der Kalendername rechts vom Text, schmal darunter.
- **Farben:** Die Akzentfarbe gilt für Symbole, Datumsfelder, Rahmen und aktive Finder-Knöpfe, wenn kein Kalender eine Farbe vorgibt. Die Buttonfarbe füllt Finder-, Nachlade- und Schließen-Knopf; die Schrift wird von selbst schwarz oder weiß.

### 6. Eigene Terminseiten (optional)

Unter *Detailansicht* bei *Bei Klick auf eine Kachel* „Eigene Seite“ wählen und bei *Adresse der Terminseite* eine bestehende Seite, meist die mit der Terminliste. Die Termine liegen dann unter deren Adresse (`/termine/gottesdienst-06-09-2026/`), in der Vorlage des Theme. Startseite und Beitragsseite des Blogs stehen nicht zur Wahl. Ohne gewählte Seite lautet die Adresse `/churchtools-termin/4021/`, und auf Block-Themes fehlt die Vorlage.

### 7. Gruppen zeigen (optional)

*Gruppen → Homepages*: **Homepages laden**, aktivieren, speichern. Weiter unter [Gruppen anzeigen](GRUPPEN.md).

### 8. Beiträge zeigen (optional)

*Beiträge → Synchronisation*: **Beiträge öffentlicher Gruppen aus ChurchTools übernehmen** anhaken und speichern. Weiter unter [Beiträge anzeigen](BEITRAEGE.md).

Termine und Beiträge gleichen sich ab Werk stündlich ab, Gruppen täglich; jeder Bereich hat sein eigenes Intervall.

## Wenn etwas nicht läuft

- Die **Übersicht** zeigt je Bereich den letzten Abgleich und Fehler im Klartext, auch nicht übernommene Bilder.
- **Einstellungen → Protokoll** zeigt den Verlauf der letzten 30 Tage.
- **Werkzeuge → Website-Zustand** führt seit 2.7 den Test „Verbindung zu ChurchTools“. Der Bericht dort eignet sich für Supportanfragen: Er enthält weder Key noch Instanz-Name.

## Zuverlässig abgleichen

WP-Cron läuft nur bei Seitenaufrufen. Auf ruhigen Websites hilft ein System-Cronjob, der `wp-cron.php` aufruft (siehe FAQ in der [readme.txt](../readme.txt)), oder seit 2.7 WP-CLI:

```
wp churchtools sync            # alles, was eingeschaltet ist
wp churchtools sync termine    # oder gruppen, beitraege
wp churchtools status
```

Bei einem Fehler enden die Befehle mit Ausgang 1.

## Den API-Key außerhalb der Datenbank ablegen

```php
define( 'CTP_API_KEY', '…' );
```

in `wp-config.php` oder eine Umgebungsvariable `CTP_API_KEY` haben Vorrang; das Feld im Backend ist dann gesperrt.

Sonst liegt der Key verschlüsselt in der Datenbank. Nach einem Umzug mit neuen WordPress-Salts muss er einmal neu eingegeben werden; das Backend weist darauf hin. Beim Deinstallieren wird er immer gelöscht, auch wenn die übrigen Daten bleiben (Schalter unter *Einstellungen → Updates*). Beim bloßen Deaktivieren bleibt alles erhalten.

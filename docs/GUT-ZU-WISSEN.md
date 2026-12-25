# Gut zu wissen

Zurück zur [Übersicht](../README.md). Weitere Antworten stehen im FAQ-Teil der [readme.txt](../readme.txt), im Backend unter *Plugins → Connect ChurchTools → Details*.

## Caching-Plugins brauchen eine Ausnahme

„Minify“/„Combine“ sollte `assets/js/frontend.js` und `assets/css/frontend.css` auslassen, sonst benutzen wiederkehrende Besucher nach einem Update tagelang das alte Skript.

`frontend.js` gehört auch nicht in „JavaScript erst bei der ersten Interaktion laden“: Das Popup und das Kennzeichen an [laufenden Terminen](TERMINE.md#termine-die-gerade-stattfinden) funktionierten dann erst nach dem ersten Klick.

## Weniger Spalten als eingestellt?

`columns` ist eine Obergrenze. Jede Kachel ist mindestens 240px breit: Drei brauchen rund 790px, viele Block-Themes geben dem Inhalt nur um 650px. Abhilfe: den Block auf **Weite Breite** oder **Volle Breite** stellen, einen Shortcode-Block in einen Gruppe-Block mit weiter Breite legen.

## Formatierung aus ChurchTools

Fett, kursiv, Überschriften, Listen, Zitate und Links erscheinen wie in ChurchTools. Erwähnungen (@Person, @Gruppe, @Lied) stehen als Name ohne Link da, Tabellen als eine Zeile je Tabellenzeile.

## Neue Bilder kommen nach und nach

Ein Abgleich holt höchstens zwei Minuten lang neue Bilder. Kommen viele auf einmal, etwa bei der Einrichtung, folgt der Rest beim nächsten Abgleich; bis dahin steht im Backend ein Hinweis. Schneller geht es mit *Jetzt synchronisieren*.

## Barrierefreiheit

Seit 2.10 werden alle Ansichten und Popups bei jeder Änderung automatisch auf die maschinell prüfbaren Regeln der WCAG 2.2 (Stufen A und AA) getestet. Das findet nur einen Teil möglicher Hürden und ist **keine Zusage, dass eine Website barrierefrei ist** oder ein Gesetz erfüllt.

**Darum kümmert sich das Plugin:**

- Ansichten und Popups sind mit der Tastatur bedienbar; nach „Weitere Termine laden“ geht es beim ersten neuen Termin weiter.
- Ergebnisse von Filter, Suche und Nachladen werden Vorleseprogrammen angesagt.
- Ist eine Kalenderfarbe als Schrift zu blass, erscheint die Schrift in einem dunkleren Ton, auf dunklem Grund in einem helleren. Flächen, Ränder und Farbstreifen behalten die Farbe aus ChurchTools.

**Das hängt von eurer Website ab:**

- **Theme:** Schriftart, Text- und Linkfarbe und die Hauptfarbe des Themes übernimmt das Plugin, ohne sie nachzurechnen.
- **Dunkle Websites:** Ob der Grund dunkel ist, liest das Plugin aus der Palettenfarbe `base` in der `theme.json` des Themes. Fehlt sie oder steht sie nicht als Hexwert wie `#111111` da, geht es von einem hellen Grund aus, und Schrift in Kalenderfarbe kann zu dunkel werden. Abhilfe: in der Farbpalette des Themes `base` auf die Hintergrundfarbe setzen. In einem Child-Theme dabei die **vollständige** Palette übernehmen, denn WordPress ersetzt sie als Ganzes; stünde dort nur `base`, fehlten alle übrigen Farben.
- **Überschriften:** Monat, „Nächster Termin“ und die großen Kacheln für Gruppen und Beiträge beginnen mit einer Überschrift dritter Ebene. Damit keine Ebene fehlt, gehört eine Überschrift zweiter Ebene darüber.
- **Inhalte aus ChurchTools:** Text, der nur in einem Flyer steht, erreicht Vorleseprogramme nicht. Wichtige Angaben gehören zusätzlich in die Beschreibung, Links brauchen verständliche Namen.
- **Eigene Vorlagen im Theme:** Kopien übernehmen Verbesserungen erst, wenn sie mit dem Original abgeglichen sind.

Eine Hürde gefunden? Bitte als [Issue](https://github.com/wirsindcgks/connect-churchtools/issues) melden.

## Grenzen

- eine ChurchTools-Instanz pro WordPress-Installation
- Multisite ungetestet
- Anmelden und Bearbeiten geschieht in ChurchTools

Nicht dabei? Gern als [Issue](https://github.com/wirsindcgks/connect-churchtools/issues) melden.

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

## Grenzen

- eine ChurchTools-Instanz pro WordPress-Installation
- Multisite ungetestet
- Anmelden und Bearbeiten geschieht in ChurchTools

Nicht dabei? Gern als [Issue](https://github.com/wirsindcgks/connect-churchtools/issues) melden.

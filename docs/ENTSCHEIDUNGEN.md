# Entscheidungen

Was heute gilt und warum. Jeder Eintrag ist am 2026-12-25 am Code geprüft; die ausführliche Begründung steht im verlinkten Archiv.
Neue Entscheidungen kommen hierher. Wird eine aufgehoben, wird ihr Eintrag ersetzt, nicht ergänzt.

Nicht wiederholt wird, was schon anderswo verbindlich steht:

- Zusagen an Websites (Shortcodes, Vorlagen, CSS, Adressen, Hooks): [`COMPATIBILITY.md`](COMPATIBILITY.md)
- Aufbau, Datenhaltung, Auffindbarkeit und bewusste Grenzen: [`ARCHITECTURE.md`](ARCHITECTURE.md)
- Sicherheitsregeln, Release-Ablauf und Prüfpunkte: [`CLAUDE.md`](../CLAUDE.md)
- Was noch offen oder zurückgestellt ist: [`plan.md`](../plan.md), „Offene Punkte“

## Datenhaltung und Abgleich

- **Sync statt Live.** Die Website zeigt immer den gespeicherten Stand, ein Seitenaufruf fragt nie ChurchTools. Deshalb sind freie Plätze bis zu einem Abgleich alt; das ist so gewollt, weil der Knopf ohnehin zu ChurchTools führt. *(2026-12-04, [2.0–2.6][a3])*
- **Eine leere Antwort leert nichts.** Termine, Gruppen und Beiträge verschwinden erst nach drei leeren Läufen in Folge, Termine zusätzlich erst nach einer Mindestdauer. Leere Kalender-, Raum- und Tag-Listen ersetzen den Bestand nicht. Ein *einzelner* fehlender Kalender fällt dagegen weg: Gelöscht und nicht mehr freigegeben lassen sich nicht unterscheiden. *(2026-08-18, [Grundlagen][a1])*
- **Veraltete API-Felder werden nicht gelesen,** wenn es einen Nachfolger gibt. ChurchTools weist sie selbst unter `@deprecated` aus. *(2026-09-01, [Ausbau und Review][a2])*
- **Die Antwort von ChurchTools wird nicht gespeichert,** nur die Spalten, die das Plugin braucht. So gilt ein Termin im Abo und in der Sitemap nur als geändert, wenn sich etwas ändert, das die Website kennt. Wer die Antwort zur Fehlersuche braucht, ruft sie neu ab. *(2.10.1, [2.10][a5], R1)*
- **Ganztägige Termine** behalten das Datum, wie ChurchTools es liefert, ohne Umrechnung der Zeitzone. *(2.5.1, [2.0–2.6][a3])*
- **Zerfallene Serien repariert das Plugin nicht.** Einzeln bearbeitete Termine lösen sich in ChurchTools von ihrer Serie. Das ist Datenpflege; ein Hinweis in WordPress erreicht nicht, wer dort pflegt. *(2026-09-08, [Grundlagen][a1])*

## ChurchTools-API und Key

- **Nur angemeldet.** Alle Abrufe der API laufen mit Key, es gibt keinen Betrieb ohne. Ein ungültiger Key soll auffallen, nicht umgangen werden. *(2026-09-14, [Ausbau und Review][a2])*
- **Drei Abrufe gehen bewusst ohne Key:** Bilder und der öffentliche iCal-Feed für die Dienste im Titel, weil er dort nicht gebraucht wird *([2.0–2.6][a3])*, und die Prüfung der Adresse im Backend (`Api\InstanceProbe`), weil er erst an eine Adresse gehen soll, die stimmt. Sie liest nur Version und Namen und speichert nichts. *(2027-01-02)*
- **Der Key lässt sich aus der Datenbank heraushalten:** `CTP_API_KEY` als Konstante oder Umgebungsvariable hat Vorrang. *(1.27.0, [Ausbau und Review][a2])*
- **Beim Deinstallieren wird der Key immer gelöscht,** auch mit „Daten behalten“. Behalten heißt Termine und Einstellungen, nicht das Geheimnis. *(1.27.0, [Ausbau und Review][a2])*
- **Nur `name.church.tools` und `name.krz.tools`.** Weitere Hosts höchstens über diese feste Liste (`Settings::INSTANCE_DOMAINS`), damit der Key keinen beliebigen Host erreicht. Weiterleitungen folgt das Plugin nie; führt eine zum selben Namen auf einem Host der Liste, nennt die Fehlermeldung ihn. Derselbe Name auf einem anderen Host gilt als andere Instanz und braucht den Key neu. *(2.9.1, [2.7–2.9][a4], „Instanzname“; `krz.tools` seit 2026-12-31)*

## Datenschutz

- **Interne Termine werden nie gespeichert** (`isInternal`), nicht erst beim Anzeigen ausgeblendet. *(1.10.0, [Ausbau und Review][a2])*
- **Besucher laden nichts von ChurchTools oder Dritten.** Bilder liegen lokal, Beschreibungen gehen durch eine eigene Liste erlaubter Elemente ohne Bilder und Einbettungen. *(1.27.0, [Ausbau und Review][a2])*
- **E-Mail-Adressen aus ChurchTools werden auf der Website verschleiert,** in jedem Text. Kalenderdateien und Abo-Feed bleiben im Klartext. *(1.35.5, [Ausbau und Review][a2])*
- **Beiträge ohne Verfasser, Kommentare und Reaktionen,** und nur aus öffentlichen Gruppen. Solange ihr Abgleich aus ist, fragt das Plugin nicht danach. *([`ARCHITECTURE.md`](ARCHITECTURE.md))*
- **Dienste im Termintitel sind standardmäßig aus,** weil damit Namen öffentlich werden. Übernommen wird der Titel aus dem Feed, nur wenn er den API-Titel ergänzt; die Regel von ChurchTools wird nicht nachgebaut. *(2.6.0, [2.0–2.6][a3])*
- **Der Bericht im Website-Zustand nennt weder Instanz noch Key noch Fehlertexte,** weil er in Foren kopiert wird. *(2.7.0, [2.7–2.9][a4])*

## Darstellung

- **Ein Update ändert keine bestehende Seite.** Neues, das dort sichtbar würde, ist zuerst aus, etwa Teilen, Importieren, Abonnieren, Beiträge im Gruppen-Popup und der Anmeldeknopf in Listen und Kacheln. Ausnahmen brauchen eine eigene Entscheidung. *(2026-12-03, [2.0–2.6][a3])*
- **Lesbarkeit geht vor Kalenderfarbe.** Ist eine Farbe als Schrift oder Fokusrahmen zu hell, wird sie dort abgedunkelt; Flächen und Ränder behalten die echte Farbe, ausreichend dunkle Farben bleiben. Bewusste Ausnahme von der Regel darüber. *(2.10.0, [2.10][a5])*
- **Gepflegter Ort vor Raum.** Der gebuchte Raum erscheint nur, wenn am Termin kein Ort steht; sonst schickt eine versehentliche Buchung Besucher an den falschen Ort. Angezeigt wird die Bezeichnung des Raums, nicht seine iCal-Ortsangabe. *(2026-09-11, [Ausbau und Review][a2])*
- **Welche Räume und Tags erscheinen, wählt das Backend.** Tags sind anfangs alle aus, weil sie in ChurchTools oft interne Markierungen sind. *(2.3.0, [2.0–2.6][a3])*
- **Eine Gruppenkachel im Raster öffnet das Popup, nach ChurchTools führt der Knopf,** im selben Fenster. So verlässt niemand unangekündigt die Website; nur ohne JavaScript ist auch die Kachel ein Link dorthin, solange es keine eigenen Seiten gibt. Der Knopf heißt für alle Gruppen „In … ansehen“, denn ob man sich anmelden kann, meldet die API für den API-Benutzer, nicht für Besucher. *(1.28.0 und 1.30.0, [Ausbau und Review][a2], G3, und [`CHANGELOG.md`](../CHANGELOG.md))*
- **Treffpunkte der Gruppen nur auf ausdrücklichen Wunsch,** weil sich Hauskreise oft privat treffen. Ausgeschaltet werden sie weder angezeigt noch gespeichert. Ob die Straße dabei ist, bestimmt „Straße anzeigen“ in ChurchTools; ungenaue Koordinaten übernimmt das Plugin nie. *(2.11, Idee aus einem Fork)*
- **Eigene Seiten für Gruppen und Beiträge nur mit eigener Elternseite,** je Art einer anderen. Eine Notadresse ohne Elternseite gibt es nicht, sie passt auf Block-Themes nicht ins Theme. Ist eine gewählt, führt der Verweis der Kachel auch beim Popup dorthin; eine echte Unterseite geht vor. *(2.12.0, [2.12][a6])*
- **Diese Seiten sind für Suchmaschinen gesperrt, bis der Betreiber sie freigibt,** je Art ein Schalter: Gruppennamen nennen oft Personen, Beiträge richten sich meist an die eigene Gruppe. Neuigkeiten stehen auf einer freigegebenen Gruppenseite nur, wenn auch Beiträge freigegeben sind. *(2.12.0, [2.12][a6])*
- **Freie Plätze genau bis 10, darüber „10+“.** Eine große Zahl liest sich wie eine leere Gruppe. *(2026-09-14, [Ausbau und Review][a2], G5)*
- **Anmeldeknopf am Termin nur bei öffentlicher Anmeldegruppe.** In den strukturierten Daten steht kein Preis, denn `0` hieße „kostenlos“. *(2.1.0, [2.0–2.6][a3])*
- **Der Link am Termin erscheint nur, wenn Besucher ihn öffnen können.** Oft steht dort eine interne Adresse aus ChurchTools, die zur Anmeldemaske führt; deshalb war das Feld bis 2.10 ganz verworfen. Von ChurchTools-Adressen gelten jetzt nur öffentliche Gruppen und Gruppen-Homepages, umgeschrieben wird nichts. *(2.11, Idee aus einem Fork)*
- **Karten nur als Link, nie eingebettet,** und nur bei Straße oder Koordinaten. Ein bloßer Ortsname fände irgendeinen Ort. *(2.11, Idee aus einem Fork)*
- **Monatsansicht:** nicht vor den laufenden Monat zurück, mehrtägige Termine stehen in jedem ihrer Tage, Filter nur nach Kalender und Tags. *(2.5.0, [2.0–2.6][a3])*
- **Teilen über das Menü des Geräts,** sonst Link kopieren. Keine Knöpfe für einzelne Netzwerke. *([Grundlagen][a1])*
- **Kalenderdateien ohne Erinnerung, Teilnehmer und Serienregel.** Erinnerungen setzt, wem der Kalender gehört; jedes Vorkommnis ist ein eigener Eintrag. *(1.18.0, [Grundlagen][a1])*
- **Eigener Abo-Feed statt des Feeds von ChurchTools.** Er enthält genau, was die Website zeigt, und verrät keinen Zugangsschlüssel. *(2026-09-12, [Ausbau und Review][a2])*

## Backend

- **Termine, Gruppen und Beiträge heißen und schalten gleich.** Wer eine Seite ändert, zieht die anderen mit; eine neue Option richtet sich nach ihrem Gegenstück. *(2026-09-15, [2.0–2.6][a3])*
- **Eine Vorlage plus Feinheiten statt eines Schalters „an Theme anlehnen“.** Zwei Stil-Modi nebeneinander müssten dauerhaft gepflegt werden. *(2026-08-18, [Grundlagen][a1])*
- **Das Protokoll bleibt schlank:** 30 Tage oder 1000 Einträge, keine einstellbare Aufbewahrung, Stufe „Info“ an. *(2026-09-16, [2.0–2.6][a3])*
- **Texte am Feld sagen, was es tut.** Das Warum steht in der Doku. *(2026-09-11, [Grundlagen][a1])*
- **Reiter als graue Umschaltleiste, ohne Linien.** Ersetzt die klassischen Buttons vom 2026-09-11. *(2027-01-01)*
- **Farbe aus dem WordPress-Profil,** nicht im Violett des Plugins. So gehört die Seite zum übrigen Backend. *(2027-01-01)*
- **Kennzahlen nur, wo sie helfen:** Übersicht, Listen, Synchronisation. *(2027-01-01)*
- **So wenig Text wie möglich: höchstens ein Satz je Einstellung,** und nur, wo Überschrift und Beschriftung nicht reichen. Erklärungen stehen in der Doku. Hinweise zu Datenschutz und Datenverlust bleiben sichtbar. *(2027-01-02)*
- **Auswahl als Kacheln, daneben eine Vorschau,** wo man die Wirkung sieht (Räume, Tags, Design). Eine schlichte Liste auf voller Breite wirkte leer. Eingeschaltete und gewählte Kacheln haben keinen farbigen Rand, die übrigen treten zurück, überall gleich. *(2027-01-02)*
- **Jede Backend-Seite hat denselben Rahmen in voller Breite,** mit oder ohne Vorschauspalte; einzelne Karten endeten je Seite an anderen Kanten. *(2027-01-02)*
- **Das Backend nutzt die Fensterbreite bis 1760 px,** durch mehr Spalten, nicht durch längere Zeilen. *(2027-01-02)*
- **Eigenes CSS statt einer UI-Bibliothek.** shadcn/ui und Verwandte brauchen React; übernommen ist nur die Gestaltung. *(2027-01-01)*

## Versionen, Verteilung und Name

- **Brüche gebündelt in einer Hauptversion,** ohne neue Funktionen darin: Ein Fehler nach dem Update soll eindeutig der Umstellung zuzuordnen sein. Neues kommt klein, ungefähr eine Funktion je Minor. *(2026-12-02, [2.0–2.6][a3])*
- **Die Mindestversion von WordPress bleibt niedrig,** solange das Plugin nichts Neueres braucht, damit andere Gemeinden nicht zum Update gezwungen werden. PHP richtet sich nach den Sicherheitsupdates. *(2.0.0, [2.0–2.6][a3])*
- **Die Kennung `churchtools-plugin` bleibt für immer,** ebenso Ordner, Textdomain und ZIP-Name. Eine neue Kennung wäre für WordPress ein zweites Plugin ohne Updates. *(2.0.0, [2.0–2.6][a3])*
- **„Connect ChurchTools“ mit dem Hinweis auf Unabhängigkeit.** Bittet ChurchTools um eine Änderung, ändert sich nur der sichtbare Name. *(2026-09-15, [2.0–2.6][a3])*
- **Die Update-Bibliothek wird nur allein angehoben,** in einer eigenen Minor. Ein Fehler darin schneidet jede Installation von Updates ab. *(2026-12-03, [2.0–2.6][a3])*
- **Verkleinertes CSS und JavaScript nur im ZIP, unter demselben Dateinamen,** weil Ausnahmen in Caching-Plugins die Pfade nennen. *(2026-12-23, [2.7–2.9][a4])*

## Werkzeuge

- **Linter suchen Fehler, keine Formatierung.** Die Vorgabe von `@wordpress/scripts` meldete fast 2400 Stellen ohne Nutzen. *(2.8.5, [2.7–2.9][a4])*
- **Bilder für die Doku entstehen aus erfundenen Daten,** nie aus einer echten Gemeinde. *([`ARCHITECTURE.md`](ARCHITECTURE.md), „Screenshots fürs README“)*

## Bewusst nicht

| Was | Warum |
| --- | --- |
| Veröffentlichung auf WordPress.org | GitHub reicht *(2026-08-15)* |
| Dienstplan, Ablaufplan, Lieder, Personen, Wiki, Finanzen | nicht für Außenstehende gedacht *(2026-09-01, 2026-12-03)* |
| Gruppenleiter anzeigen | Namen von Ehrenamtlichen sind eine Datenschutzfrage *(2026-12-25)* |
| Elementor-Element | kein Bedarf, wäre ein vierter Einbindungsweg *(2026-12-03)* |
| Übersicht „Jetzt anmelden“ | der Absprung nach ChurchTools reicht *(2026-12-04)* |
| Termine in der WordPress-Suche | Suche, Eventfinder und Sitemap decken das meiste ab *(2026-12-23)* |
| Abzeichen „Serie“ an Terminen | stünde auf drei von vier Kacheln und wäre bei zerfallenen Serien falsch *(2026-09-08)* |
| Farbpunkt im Kalender-Auswahlfeld | Browser gestalten `<option>` nicht verlässlich, der Eventfinder kann es *(2026-08-18)* |
| Blocksatz in Beschreibungen | gebaut und verworfen, zu große Lücken *(2026-09-06)* |
| Webhooks | ChurchTools bietet keine an *(Stand 3.140)* |
| Seiten-Cache selbst leeren | dafür gibt es den Hook `ctp_synced` *(2.7.0)* |

[a1]: archiv/2026-08-grundlagen.md
[a2]: archiv/2026-09-ausbau-und-review.md
[a3]: archiv/2.0-bis-2.6.md
[a4]: archiv/2.7-bis-2.9.md
[a5]: archiv/2.10.md
[a6]: archiv/2.12.md

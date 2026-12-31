<?php

/**
 * Baut die Demo-Seiten, aus denen die Screenshots im README entstehen.
 *
 * Bewusst ohne WordPress: Das Skript laedt denselben Stub-Bootstrap wie die
 * Tests, baut erfundene Termine und bindet die Layout-Templates direkt ein.
 * Der Grund ist nicht Bequemlichkeit, sondern Datenschutz - aus einer echten
 * Installation koennten Namen, Orte und Fotos einer Gemeinde in die Bilder
 * geraten, und um eine einzelne Ansicht zu zeigen, muesste man dort globale
 * Design-Einstellungen umstellen und hinterher wieder zuruecksetzen.
 *
 * Aufruf:
 *   php bin/demo-screenshots.php
 *   node bin/demo-screenshots.js      (Playwright, macht daraus die PNGs)
 *
 * Die Platzhalterbilder liegen unter docs/demo-assets/ - abstrakte Verlaeufe,
 * keine Fotos. Ergebnis sind docs/.demo/demo.html, demo-popup.html und die
 * beiden Teilen-Seiten (nicht eingecheckt, siehe .gitignore).
 */

declare(strict_types=1);

require __DIR__ . '/../tests/bootstrap.php';

$GLOBALS['ctp_test_options']['time_format'] = 'H:i';
$GLOBALS['ctp_test_options']['date_format'] = 'd.m.Y';

/*
 * Stubs, die der Test-Bootstrap nicht braucht, die Templates aber schon.
 * wp_json_encode(), wp_unique_id() und seit dem formatierten Gruppenauszug auch
 * wp_kses(), make_clickable(), wpautop() und antispambot() standen hier
 * ebenfalls, bis der Bootstrap sie selbst mitbrachte - eine zweite Deklaration
 * bricht PHP hart ab, deshalb kommen sie nicht zurueck.
 */

function _e(string $text, string $domain = ''): void
{
    echo $text;
}

$repo = dirname(__DIR__);
$assets = $repo . '/docs/demo-assets';
$build = $repo . '/docs/.demo';

if (!is_dir($build) && !mkdir($build, 0o755, true) && !is_dir($build)) {
    fwrite(STDERR, "Konnte {$build} nicht anlegen.\n");
    exit(1);
}

$kalender = [
    'gottesdienst' => ['name' => 'Gottesdienst', 'farbe' => '#2f6f7e'],
    'jugend' => ['name' => 'Jugend', 'farbe' => '#b4654a'],
    'musik' => ['name' => 'Musik', 'farbe' => '#5b6bbf'],
    'gemeinde' => ['name' => 'Gemeindeleben', 'farbe' => '#4a8a5c'],
];

/* Titel, Untertitel, Kalender, Beginn, Ende, Ort, Bild, Beschreibung. */
$rohdaten = [
    ['Gottesdienst', 'mit Kinderprogramm', 'gottesdienst', '2026-09-06 10:00:00', '2026-09-06 11:30:00', 'Gemeindezentrum, Saal', 'bild-gottesdienst.jpg', 'Der Gottesdienst am Sonntagmorgen mit Musik, Predigt und anschliessendem Kirchencafé. Für Kinder gibt es ein eigenes Programm.'],
    ['Jugendtreff', 'offener Abend für alle ab 13', 'jugend', '2026-09-11 18:30:00', '2026-09-11 21:00:00', 'Jugendraum', 'bild-jugend.jpg', 'Kickern, quatschen, kochen – jeden zweiten Freitag im Jugendraum. Einfach vorbeikommen, Anmeldung ist nicht nötig.'],
    ['Gemeindefrühstück', '', 'gemeinde', '2026-09-19 09:00:00', '2026-09-19 11:00:00', 'Foyer', 'bild-fruehstueck.jpg', 'Frühstück in gemütlicher Runde mit einem kurzen Impuls. Um eine Anmeldung im Büro wird gebeten.'],
    ['Konzertabend', 'Chor und Band', 'musik', '2026-09-26 19:30:00', '2026-09-26 21:30:00', 'Kirchsaal', 'bild-konzert.jpg', 'Ein Abend mit Chor, Band und Publikum, das gerne mitsingt. Der Eintritt ist frei, am Ausgang wird gesammelt.'],
    ['Bibelkreis', '', 'gemeinde', '2026-09-29 19:00:00', '2026-09-29 20:30:00', 'Raum 2', '', 'Wir lesen gemeinsam einen Abschnitt und tauschen uns darüber aus. Neue Gesichter sind jederzeit willkommen.'],
    ['Familienfest', 'Spiele, Grillen, Musik', 'gemeinde', '2026-10-03 14:00:00', '2026-10-03 18:00:00', 'Gemeindegarten', 'bild-fest.jpg', 'Hüpfburg, Grill und Kaffeetafel im Gemeindegarten. Wer einen Kuchen beisteuern mag, trägt sich in die Liste im Foyer ein.'],
];

$termine = [];
foreach ($rohdaten as $i => [$titel, $untertitel, $kalKey, $start, $ende, $ort, $bild, $text]) {
    $termine[] = [
        'id' => $i + 1,
        'ct_calendar_id' => $i + 1,
        'title' => $titel,
        'subtitle' => $untertitel,
        'location' => $ort,
        'description' => $text,
        'start_date' => $start,
        'end_date' => $ende,
        'all_day' => 0,
        'calendar_name' => $kalender[$kalKey]['name'],
        'calendar_color' => $kalender[$kalKey]['farbe'],
        'image_url' => $bild !== '' ? $assets . '/' . $bild : '',
        'image_is_fallback' => false,
        'detail_url' => '#',
        'detail_html' => '',
    ];
}

/* Detailmarkup je Termin, wie EventListRenderer es fuers Popup einhaengt. */
foreach ($termine as $i => $termin) {
    $event = $termin;
    $order = ['media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location', 'description'];
    ob_start();
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/event-detail-content.php';
    $termine[$i]['detail_html'] = (string) ob_get_clean();
}

function ctp_demo_args(array $overrides = []): array
{
    return array_merge([
        'layout' => 'list',
        'columns' => 3,
        'click_behavior' => 'popup',
        'hidden_elements' => [],
        // design_class ist im Betrieb die Stil-Vorlage aus DesignPreset::bodyClass();
        // leer heisst „Standard", und genau die zeigen die Bilder.
        'design_class' => '',
        'design_style' => '',
        'design_separators' => '',
        'month_dividers' => false,
        'eventfinder' => false,
        'search' => false,
        'show_toolbar' => false,
        'toolbar_config' => [],
        'paging' => false,
        'paging_config' => [],
        'instance' => wp_unique_id('ctp-demo-'),
    ], $overrides);
}

/**
 * @param array $args            Wird im Template als $args gelesen.
 * @param array $events          Wird im Template als $events gelesen.
 * @param array $filterCalendars Nur der Eventfinder liest das.
 */
function ctp_demo_render(string $layout, array $args, array $events, array $filterCalendars = []): string
{
    ob_start();
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/event-' . $layout . '.php';

    return (string) ob_get_clean();
}

$filterCalendars = [];
foreach ($kalender as $eintrag) {
    $filterCalendars[] = [
        'id' => count($filterCalendars) + 1,
        'name' => $eintrag['name'],
        'color' => $eintrag['farbe'],
    ];
}

$abschnitte = [
    'liste' => ctp_demo_render('list', ctp_demo_args(['layout' => 'list', 'month_dividers' => true]), $termine),
    'grid' => ctp_demo_render('grid', ctp_demo_args(['layout' => 'grid', 'columns' => 3]), array_slice($termine, 0, 3)),
    'naechster-termin' => ctp_demo_render('upcoming', ctp_demo_args(['layout' => 'upcoming']), array_slice($termine, 0, 4)),
    'eventfinder' => ctp_demo_render(
        'list',
        ctp_demo_args(['layout' => 'list', 'eventfinder' => true, 'search' => true]),
        array_slice($termine, 0, 3),
        $filterCalendars
    ),
];

/*
 * Die Gruppenliste bekommt ihre Felder so, wie GroupListRenderer::prepareGroups()
 * sie ans Template reicht - ausgedachte Gruppen, eine davon ohne Bild, damit
 * die Farbflaeche zu sehen ist, die dann an die Stelle des Bildes tritt. Die
 * Zielgruppen sind Werte, die ChurchTools zur Auswahl anbietet; Kategorien
 * legt jede Gemeinde selbst an.
 */
$gruppen = [];
foreach ([
    ['Hauskreis Nord', 'Familien', 'Donnerstag', '19:30 Uhr', 'Hauskreise', 'bild-fruehstueck.jpg', 'Noch 3 Plätze frei', "Wir treffen uns reihum in unseren Wohnzimmern, lesen einen Bibeltext und reden darüber, was uns gerade beschäftigt.\n\nNeu dabei? Einfach vorher kurz melden."],
    ['Seniorenkreis', 'Jeder', 'Mittwoch', '9:30 Uhr', 'Begegnung', 'bild-fest.jpg', '', 'Frühstück, ein kurzer Impuls und viel Zeit zum Erzählen. Neue Gesichter sind jederzeit willkommen.'],
    ['Lobpreisband', 'Männer', 'Sonntag', '', 'Musik', '', '', 'Wir spielen im Gottesdienst und proben alle zwei Wochen. Gesucht werden gerade Bass und Schlagzeug.'],
] as $i => [$name, $zielgruppe, $tag, $uhrzeit, $kategorie, $bild, $plaetze, $text]) {
    $gruppen[] = [
        'id' => $i + 1,
        'name' => $name,
        'url' => '#',
        'detail_url' => '#',
        'image_src' => $bild !== '' ? $assets . '/' . $bild : '',
        'image_srcset' => '',
        'show_media' => true,
        'schedule' => $uhrzeit !== '' ? $tag . ', ' . $uhrzeit : $tag,
        'target_group_label' => $zielgruppe,
        'places_label' => $plaetze,
        'excerpt' => $text,
        'feature_excerpt_html' => esc_html($text),
        // Wie GroupListRenderer::excerptHtml(): Absaetze und Zeilen bleiben.
        'excerpt_html' => '<p>' . str_replace("\n\n", '</p><p>', $text) . '</p>',
        'image_srcset_full' => '',
        'description_html' => '<p>' . str_replace("\n\n", '</p><p>', $text) . '</p>',
        // Fuer den Gruppenfinder, wie in prepareGroups(): „Jeder" steht leer.
        'finder_category' => $kategorie,
        'finder_weekday' => $tag,
        'finder_target' => $zielgruppe === 'Jeder' ? '' : $zielgruppe,
        'finder_search' => mb_strtolower($name . ' ' . $text),
        'category_sort' => $i,
        'weekday_sort' => ['Montag' => 0, 'Mittwoch' => 2, 'Donnerstag' => 3, 'Sonntag' => 6][$tag],
        'target_group_sort' => null,
    ];
}

$abschnitte['gruppen'] = (static function (array $groups): string {
    $args = ctp_demo_args(['columns' => 3]);
    ob_start();
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/group-grid.php';

    // Der Abschnitt liegt unten auf der Sammelseite, ausserhalb des Bildes,
    // das Playwright zuerst sieht - mit loading="lazy" kaeme das Bild nie an.
    return str_replace('loading="lazy"', 'loading="eager"', (string) ob_get_clean());
})($gruppen);

// Gruppenfinder ueber dem Raster (finder="1"), Knoepfe wie im Plugin berechnet.
$abschnitte['gruppenfinder'] = (static function (array $groups): string {
    $args = ctp_demo_args(['columns' => 3]);
    $args['finder'] = true;
    $args['search'] = true;
    $args['show_toolbar'] = true;
    $args['finder_rows'] = \ChurchToolsPlugin\Frontend\GroupListRenderer::finderRows($groups, null);
    ob_start();
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/group-grid.php';

    return str_replace('loading="lazy"', 'loading="eager"', (string) ob_get_clean());
})($gruppen);

// Hervorgehobene Gruppen (layout="featured"): die ersten beiden, mit Bild.
$abschnitte['gruppen-hervorgehoben'] = (static function (array $groups): string {
    $args = ctp_demo_args();
    ob_start();
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/group-featured.php';

    return str_replace('loading="lazy"', 'loading="eager"', (string) ob_get_clean());
})(array_slice($gruppen, 0, 2));

// Die eigene Seite einer Gruppe (seit 2.12), wie sie im Inhalt der Elternseite steht.
$abschnitte['gruppenseite'] = (static function (array $group): string {
    $args = ctp_demo_args();
    $backUrl = '#';
    $designClass = '';
    $designStyle = '';
    $detailContext = 'page';
    ob_start();
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/group-page.php';

    return (string) ob_get_clean();
})($gruppen[0]);

/*
 * Beitraege ([ctp_posts]) mit den Feldern, die PostListRenderer::preparePosts()
 * ans Template reicht - ausgedachte Beitraege aus ausgedachten Gruppen, einer
 * ohne Bild fuer die Farbflaeche.
 */
$beitraege = [];
foreach ([
    ['Helfer fürs Herbstfest gesucht', '28.09.2026', 'Gemeindeleben', 'bild-fest.jpg', "Für den Aufbau am Samstagmorgen brauchen wir noch sechs Paar Hände.\n\nWer Zeit hat, meldet sich einfach im Büro."],
    ['Neue Termine im Jugendraum', '24.09.2026', 'Jugend', 'bild-jugend.jpg', 'Ab Oktober treffen wir uns freitags schon um 18 Uhr. Kochen, Kickern und Gespräche wie gewohnt.'],
    ['Liederabend: Stimmen gesucht', '19.09.2026', 'Chor', '', 'Für den Liederabend im November proben wir sechs Wochen lang dienstags. Notenkenntnisse sind nicht nötig.'],
] as $i => [$titel, $datum, $gruppe, $bild, $text]) {
    $absaetze = '<p>' . str_replace("\n\n", '</p><p>', $text) . '</p>';
    $beitraege[] = [
        'id' => $i + 1,
        'title' => $titel,
        'group_url' => '#',
        'detail_url' => '#',
        'image_src' => $bild !== '' ? $assets . '/' . $bild : '',
        'image_srcset' => '',
        'image_srcset_full' => '',
        'show_media' => true,
        'gallery' => [],
        'date_label' => $datum,
        'group_label' => $gruppe,
        'excerpt' => $text,
        'excerpt_html' => $absaetze,
        'feature_excerpt_html' => esc_html($text),
        'description_html' => $absaetze,
    ];
}

$abschnitte['beitraege'] = (static function (array $posts): string {
    $args = ctp_demo_args(['columns' => 3]);
    ob_start();
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/post-grid.php';

    return str_replace('loading="lazy"', 'loading="eager"', (string) ob_get_clean());
})($beitraege);

/*
 * Die Anmeldung am Termin (2.1): drei Kacheln mit eingeschaltetem
 * „Anmelden" in Liste und Kacheln, je ein Zustand - Plaetze frei, knapp,
 * ausgebucht. Den Stand baut ctp_demo_signup() so, wie ihn
 * EventListRenderer::signupFor() an die Vorlagen reicht.
 */
function ctp_demo_signup(?int $max, ?int $free, bool $full = false, bool $waitinglist = false): array
{
    $signup = [
        'id' => 1,
        'open' => true,
        'full' => $full,
        'waitinglist' => $waitinglist,
        'max_members' => $max,
        'free_places' => $free,
        'url' => '#',
    ];

    return $signup + [
        'status' => \ChurchToolsPlugin\Signup\Signup::status($signup),
        'places_label' => \ChurchToolsPlugin\Signup\Signup::placesLabel($signup),
    ];
}

$anmeldeTermine = [$termine[3], $termine[4], $termine[5]];
$anmeldeTermine[0]['signup'] = ctp_demo_signup(80, 52);
$anmeldeTermine[1]['signup'] = ctp_demo_signup(12, 0, true);
$anmeldeTermine[2]['signup'] = ctp_demo_signup(40, 3);
$abschnitte['anmelden-kacheln'] = ctp_demo_render(
    'grid',
    ctp_demo_args(['layout' => 'grid', 'columns' => 3, 'card_signup' => true]),
    $anmeldeTermine
);

$css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/frontend.css');
$rahmen = 'body{margin:0;padding:40px;background:#f4f5f7;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1f2933;}'
    . 'section{max-width:1100px;margin:0 auto 64px;background:#fff;padding:32px;border-radius:14px;}';

$seite = '<!doctype html><html lang="de"><head><meta charset="utf-8"><style>' . $css . '</style><style>' . $rahmen . '</style></head><body>';
foreach ($abschnitte as $id => $markup) {
    $seite .= '<section id="' . $id . '">' . $markup . '</section>';
}
$seite .= '</body></html>';

file_put_contents($build . '/demo.html', $seite);

/*
 * Das Popup bekommt eine eigene Datei: Ein offener <dialog> liegt ueber der
 * Seite, in einer Sammelseite scheinen die Abschnitte darunter durch.
 */
$popup = '<div class="ctp-events"><dialog class="ctp-events__modal" open>'
    . '<button type="button" class="ctp-events__modal-close" aria-label="Schliessen">&times;</button>'
    . '<div class="ctp-events__modal-body">' . $termine[0]['detail_html'] . '</div>'
    . '</dialog></div>';

$popupRahmen = '<style>body{margin:0;height:100vh;background:#e9ebef;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}</style>';

file_put_contents(
    $build . '/demo-popup.html',
    '<!doctype html><html lang="de"><head><meta charset="utf-8"><style>' . $css . '</style>'
    . $popupRahmen
    . '</head><body>' . $popup . '</body></html>'
);

/*
 * Der „Teilen"-Knopf bekommt eigene Seiten, statt im Popup oben mitzulaufen:
 * Er ist standardmaessig aus, das Popup-Bild im README zeigt also den
 * Auslieferungszustand und soll ihn weiter zeigen. Und er steht in beiden
 * Ansichten - im Popup rechts unter der Beschreibung, auf der eigenen Seite
 * linksbuendig unter der vollen Breite -, das sind zwei Anordnungen und damit
 * zwei Seiten.
 *
 * Die Adresse ist hier eine erfundene, aber vollstaendige: Genau die legt der
 * Knopf am Rechner in die Zwischenablage, und wo auch die fehlt, steht sie als
 * Rueckmeldung da.
 */
$shareTermin = $termine[0];
$shareTermin['detail_url'] = 'https://musterkirche.de/termine/gottesdienst-06-09-2026/';

/*
 * Neben „Teilen" gibt es seit 1.18.0 „Importieren" und seit 1.25.0
 * „Abonnieren". Im Popup stehen zwei davon - drei werden dort eng, und die
 * Doku raet genau davon ab -, auf der eigenen Seite alle drei, damit jeder
 * Knopf einmal im Bild ist.
 */
$shareEnabled = true;
$icsEnabled = true;
$subscribeEnabled = false;
$order = ['media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location', 'description', 'share', 'ics', 'subscribe'];

$event = $shareTermin;
$detailContext = 'popup';
ob_start();
require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/event-detail-content.php';
$sharePopupHtml = (string) ob_get_clean();

$subscribeEnabled = true;
$event = $shareTermin;
$detailContext = 'page';
ob_start();
require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/event-detail-content.php';
$sharePageHtml = (string) ob_get_clean();

file_put_contents(
    $build . '/demo-teilen-popup.html',
    '<!doctype html><html lang="de"><head><meta charset="utf-8"><style>' . $css . '</style>'
    . $popupRahmen
    . '</head><body><div class="ctp-events"><dialog class="ctp-events__modal" open>'
    . '<button type="button" class="ctp-events__modal-close" aria-label="Schliessen">&times;</button>'
    . '<div class="ctp-events__modal-body">' . $sharePopupHtml . '</div>'
    . '</dialog></div></body></html>'
);

/*
 * Die eigene Terminseite steht im Theme zwischen Kopf und Fuss; hier reicht
 * der weisse Kasten darum, damit das Bild dasselbe zeigt wie die uebrigen
 * Abschnitte der Sammelseite.
 */
file_put_contents(
    $build . '/demo-teilen-seite.html',
    '<!doctype html><html lang="de"><head><meta charset="utf-8"><style>' . $css . '</style>'
    . '<style>' . $rahmen . '</style></head><body><section id="teilen-seite">'
    . '<div class="ctp-events ctp-events--detail">'
    . '<a class="ctp-events__back" href="#">&larr; Zurück</a>'
    . $sharePageHtml
    . '</div></section></body></html>'
);

/*
 * „Anmelden" im Popup, wie es nach dem Update aussieht: standardmaessig an,
 * daneben „Teilen". Ein eigener Termin mit Anmeldung, damit popup.png den
 * Termin ohne Anmeldung weiter zeigt.
 */
$event = $termine[5];
$event['signup'] = ctp_demo_signup(40, 3);
$order = ['media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location', 'description', 'signup', 'share', 'ics', 'subscribe'];
$signupEnabled = true;
$shareEnabled = true;
$icsEnabled = false;
$subscribeEnabled = false;
$detailContext = 'popup';
ob_start();
require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/event-detail-content.php';
$signupPopupHtml = (string) ob_get_clean();

file_put_contents(
    $build . '/demo-anmelden-popup.html',
    '<!doctype html><html lang="de"><head><meta charset="utf-8"><style>' . $css . '</style>'
    . $popupRahmen
    . '</head><body><div class="ctp-events"><dialog class="ctp-events__modal" open>'
    . '<button type="button" class="ctp-events__modal-close" aria-label="Schliessen">&times;</button>'
    . '<div class="ctp-events__modal-body">' . $signupPopupHtml . '</div>'
    . '</dialog></div></body></html>'
);

echo "Demo-Seiten geschrieben: docs/.demo/demo.html, demo-popup.html, demo-teilen-popup.html, demo-teilen-seite.html, demo-anmelden-popup.html\n";
echo "Weiter mit: node bin/demo-screenshots.js\n";

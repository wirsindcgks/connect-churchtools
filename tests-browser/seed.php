<?php

/**
 * Befuellt die Wegwerf-Installation fuer die Browsertests mit erfundenen
 * Terminen, Gruppen und Seiten. Wiederholbar: Jeder Lauf ersetzt den Stand.
 *
 *   php tests-browser/seed.php <wordpress-verzeichnis> <adresse>
 */

declare(strict_types=1);

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Frontend\EventQueryCache;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Signup\Signup;
use ChurchToolsPlugin\Signup\SignupStore;

if (PHP_SAPI !== 'cli' || $argc < 3) {
    exit(1);
}

[, $ctp_dir, $ctp_url] = $argv;

$_SERVER['HTTP_HOST'] = (string) parse_url($ctp_url, PHP_URL_HOST) . ':' . (string) parse_url($ctp_url, PHP_URL_PORT);

require $ctp_dir . '/wp-load.php';

// Alles Folgende loescht und ueberschreibt - nie in einer echten Installation.
if (!defined('DB_FILE') || DB_FILE !== 'integration.sqlite') {
    fwrite(STDERR, "seed.php laeuft nur gegen eine Installation aus bin/integration-setup.sh.\n");
    exit(1);
}

$ctp_check = static function (bool $ok, string $what): void {
    if (!$ok) {
        fwrite(STDERR, "seed.php: {$what} fehlgeschlagen.\n");
        exit(1);
    }
};

update_option('siteurl', $ctp_url);
update_option('home', $ctp_url);
update_option('timezone_string', 'Europe/Berlin');

$ctp_theme = WP_CONTENT_DIR . '/themes/ctp-browser';
wp_mkdir_p($ctp_theme);
foreach (['style.css', 'index.php', 'functions.php'] as $ctp_file) {
    $ctp_check(copy(__DIR__ . '/theme/' . $ctp_file, $ctp_theme . '/' . $ctp_file), 'Theme kopieren');
}
wp_clean_themes_cache();
switch_theme('ctp-browser');

// Die ersten drei Termine tragen eine Anmeldung: frei, ausgebucht, Warteliste.
$ctp_signups = [];

foreach ([501 => [20, 17, false], 502 => [10, 10, false], 503 => [10, 10, true]] as $ctp_id => [$ctp_max, $ctp_taken, $ctp_waiting]) {
    $ctp_signups[$ctp_id] = Signup::normalize([
        'id' => $ctp_id,
        'maxMemberCount' => $ctp_max,
        'currentMemberCount' => $ctp_taken,
        'allowWaitinglist' => $ctp_waiting,
        'signUpConditions' => [
            'groupIsPublic' => true,
            'groupIsActive' => true,
            'groupIsOpenForMembers' => true,
            'endDateNotPassed' => true,
        ],
    ], 'https://musterkirche.example.test');
}

update_option(SignupStore::OPTION, $ctp_signups, false);
SignupStore::flush();

// Tag-Farben von hell bis dunkel, verteilt auf die Termine des ersten Monats.
$ctp_tags = [];

foreach (['amber', 'lime', 'basic', 'green', 'yellow', 'orange'] as $ctp_index => $ctp_color) {
    $ctp_tags[$ctp_index + 1] = ['name' => 'Merkmal ' . ucfirst($ctp_color), 'color' => $ctp_color, 'enabled' => true];
}

$ctp_event_tags = [1 => ',1,2,3,', 2 => ',4,5,6,', 3 => ',1,5,', 4 => ',2,6,'];

// Vier Termine je Monat (zwei je Kalender) ueber sechs Monate, erst ab dem
// naechsten Monat: So haengt kein Test daran, wie weit der laufende schon ist.
$ctp_repository = new EventRepository();
$ctp_repository->deleteAll();

// Ein Demobild fuer Termine, Gruppe und Beitrag, damit auch Bilder geprueft
// werden. Erst nach deleteAll(): Das loescht die Bilder der Serien mit.
$ctp_existing = get_posts(['post_type' => 'attachment', 'title' => 'ctp-browser-bild', 'fields' => 'ids']);
$ctp_image = (int) ($ctp_existing[0] ?? 0);

if ($ctp_image === 0) {
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $ctp_source = dirname(__DIR__) . '/docs/demo-assets/bild-fest.jpg';
    $ctp_upload = wp_upload_bits('ctp-browser-bild.jpg', null, (string) file_get_contents($ctp_source));
    $ctp_check(empty($ctp_upload['error']), 'Bild hochladen');

    $ctp_image = (int) wp_insert_attachment(
        ['post_mime_type' => 'image/jpeg', 'post_title' => 'ctp-browser-bild', 'post_status' => 'inherit'],
        $ctp_upload['file']
    );
    $ctp_check($ctp_image > 0, 'Bild anlegen');
    wp_update_attachment_metadata($ctp_image, wp_generate_attachment_metadata($ctp_image, $ctp_upload['file']));
}

$ctp_this_month = new DateTimeImmutable('first day of this month', wp_timezone());
$ctp_number = 0;

for ($ctp_month = 1; $ctp_month <= 6; $ctp_month++) {
    foreach ([1 => 'Gottesdienst', 2 => 'Jugendabend'] as $ctp_calendar => $ctp_title) {
        foreach ([10, 15] as $ctp_day) {
            $ctp_number++;
            $ctp_start = $ctp_this_month
                ->modify("+{$ctp_month} months")
                ->modify('+' . ($ctp_day - 1) . ' days')
                ->setTime(9 + $ctp_calendar, 0);

            $ctp_check($ctp_repository->upsert([
                // Termin 5 gehoert zur Serie von Termin 1: Nur eine Serie hat
                // das aufklappbare Import-Menue.
                'ct_event_id' => $ctp_number === 5 ? 1 : $ctp_number,
                'ct_calendar_id' => $ctp_calendar,
                'title' => "{$ctp_title} {$ctp_number}",
                'subtitle' => '',
                'description' => "Beschreibung zu {$ctp_title} {$ctp_number}"
                    . ($ctp_number <= 3 ? ' mit <a href="https://example.test">Verweis</a>' : ''),
                'location' => 'Gemeindehaus Musterkirche',
                'start_date' => $ctp_start->format('Y-m-d H:i:s'),
                'end_date' => $ctp_start->modify('+1 hour')->format('Y-m-d H:i:s'),
                'all_day' => 0,
                'image_url' => '',
                'signup_group_id' => $ctp_number <= 3 ? 500 + $ctp_number : 0,
                'tag_ids' => $ctp_event_tags[$ctp_number] ?? '',
            ]), 'Termin speichern');
        }
    }
}

$ctp_repository->setSeriesAttachment(1, $ctp_image);
$ctp_repository->setSeriesAttachment(3, $ctp_image);

EventQueryCache::flush();

GroupSettings::saveHomepages([
    1 => ['name' => 'Kleingruppen', 'hash' => 'browsertest', 'enabled' => true],
]);

$ctp_groups = [];

foreach (
    [
        [11, 'Hauskreis Nord', 'Gebet', 'Dienstag', 2, 7, false],
        [12, 'Hauskreis Sued', 'Gebet', 'Donnerstag', 4, 12, true],
        [13, 'Wandergruppe', 'Sport', 'Donnerstag', 4, 12, false],
    ] as [$ctp_id, $ctp_name, $ctp_category, $ctp_weekday, $ctp_weekday_sort, $ctp_members, $ctp_waiting]
) {
    $ctp_groups[] = GroupSync::normalizeGroup([
        'id' => $ctp_id,
        'name' => $ctp_name,
        'maxMemberCount' => 12,
        'currentMemberCount' => $ctp_members,
        'allowWaitinglist' => $ctp_waiting,
        'information' => [
            'imageUrl' => $ctp_id === 11 ? 'https://musterkirche.example.test/gruppe.jpg' : null,
            'meetingTime' => '19:30',
            'targetGroup' => ['name' => 'adults', 'nameTranslated' => 'Erwachsene', 'sortKey' => 1],
            'note' => "Treffen der {$ctp_name}",
            'weekday' => ['nameTranslated' => $ctp_weekday, 'sortKey' => $ctp_weekday_sort],
            'groupCategory' => ['name' => $ctp_category, 'sortKey' => $ctp_category === 'Gebet' ? 1 : 2],
        ],
    ], 'https://musterkirche.example.test');
}

update_option(GroupSync::DATA_OPTION, [
    1 => GroupSync::nextHomepageData(null, $ctp_groups, current_time('mysql'))
        + ['filters' => ['weekday', 'targetgroups', 'groupcategory']],
], false);
update_option(GroupSync::IMAGES_OPTION, [11 => $ctp_image], false);

// Zwei Beitraege der ersten Gruppe, damit auch ihr Popup welche zeigt.
$ctp_posts = [];

foreach ([21 => 'Rueckblick auf den Ausflug', 22 => 'Neuer Treffpunkt'] as $ctp_id => $ctp_title) {
    $ctp_posts[] = PostSync::normalizePost([
        'id' => $ctp_id,
        'title' => $ctp_title,
        'content' => '<p>Text mit <a href="https://example.test">Verweis</a>.</p>',
        'visibility' => 'group_visible',
        'groupVisibility' => 'public',
        'publishedDate' => '2026-01-15T10:00:00Z',
        'group' => ['domainIdentifier' => 11, 'title' => 'Hauskreis Nord'],
        'images' => $ctp_id === 21 ? ['https://musterkirche.example.test/beitrag.jpg', 'https://musterkirche.example.test/beitrag2.jpg'] : [],
    ], 'https://musterkirche.example.test', time());
}

// Drei aeltere einer zweiten Gruppe, fuer Finder und Nachladen.
foreach ([23 => 'Tour in die Berge', 24 => 'Neue Stiefel', 25 => 'Fotos vom Gipfel'] as $ctp_id => $ctp_title) {
    $ctp_posts[] = PostSync::normalizePost([
        'id' => $ctp_id,
        'title' => $ctp_title,
        'content' => '<p>Unterwegs.</p>',
        'visibility' => 'group_visible',
        'groupVisibility' => 'public',
        'publishedDate' => '2025-12-15T10:00:00Z',
        'group' => ['domainIdentifier' => 13, 'title' => 'Wandergruppe'],
        'images' => [],
    ], 'https://musterkirche.example.test', time());
}

update_option(PostSync::DATA_OPTION, PostSync::nextData([], $ctp_posts, current_time('mysql')), false);
update_option(PostSync::IMAGES_OPTION, array_fill_keys(PostSync::wantedImages($ctp_posts), $ctp_image), false);
update_option(PostSettings::OPTION_KEY, array_merge(PostSettings::defaults(), [
    'enabled' => true,
    'group_popup' => true,
]));

$ctp_pages = [];

foreach (
    [
        'bt-liste' => '[ctp_events layout="list" finder="1" search="1"]',
        'bt-zwei' => '[ctp_events layout="list" calendar="Gottesdienst"]' . "\n\n"
            . '[ctp_events layout="list" calendar="Jugend"]',
        'bt-monat' => '[ctp_events layout="month"]',
        'bt-monat-filter' => '[ctp_events layout="month" filter="1"]',
        'bt-gruppen' => '[ctp_groups finder="1" search="1"]',
        'bt-ohne-klick' => '[ctp_events layout="list" click="none"]',
        'bt-ohne-kalender' => '[ctp_events layout="list" search="1" limit="3" calendar_name="0"]',
        'bt-raster' => '[ctp_events layout="grid" finder="1" search="1"]',
        'bt-naechster' => '[ctp_events layout="upcoming"]',
        'bt-gruppen-gross' => '[ctp_groups layout="featured"]',
        'bt-gruppenseiten' => '[ctp_groups]',
        'bt-beitraege' => '[ctp_posts]',
        'bt-beitraege-gross' => '[ctp_posts layout="featured"]',
        'bt-beitraege-finder' => '[ctp_posts finder="1" search="1" paging="1" limit="2"]',
        'bt-beitraege-ohne-klick' => '[ctp_posts click="none" paging="1" limit="2"]',
    ] as $ctp_slug => $ctp_content
) {
    $ctp_page = get_page_by_path($ctp_slug);
    $ctp_pages[$ctp_slug] = (int) wp_insert_post([
        'ID' => $ctp_page ? $ctp_page->ID : 0,
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => $ctp_slug,
        'post_title' => $ctp_slug,
        'post_content' => $ctp_content,
    ]);
    $ctp_check($ctp_pages[$ctp_slug] > 0, "Seite {$ctp_slug} anlegen");
}

// Eine echte Unterseite, deren Pfad wie die Adresse einer Gruppe aussieht.
$ctp_page = get_page_by_path('bt-gruppenseiten/hauskreis-sued-12');
$ctp_check((int) wp_insert_post([
    'ID' => $ctp_page ? $ctp_page->ID : 0,
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_parent' => $ctp_pages['bt-gruppenseiten'],
    'post_name' => 'hauskreis-sued-12',
    'post_title' => 'Echte Unterseite',
    'post_content' => 'Nur eine Unterseite.',
]) > 0, 'Unterseite anlegen');

update_option(GroupSettings::OPTION_KEY, array_merge(GroupSettings::get(), [
    'page_id' => $ctp_pages['bt-gruppenseiten'],
]));

update_option(PostSettings::OPTION_KEY, array_merge(PostSettings::get(), [
    'page_id' => $ctp_pages['bt-beitraege'],
]));

// Erst nach den Seiten: Die Terminseiten haengen unter der Liste.
Settings::writeUnsanitized(array_merge(Settings::defaults(), [
    'calendars' => [
        // Fuer das Backend: eigene Farbe neben der Vorgabe, dazu ein
        // abgewaehlter Kalender mit Farbnamen und ein paar Raeume.
        1 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '#1f5f8b', 'default_color' => '#336699'],
        // Hellgelb: als Schrift zu hell, hier greift Frontend\AccentColor.
        2 => ['name' => 'Jugend', 'enabled' => true, 'color' => '#f5c518'],
        3 => ['name' => 'Seniorenkreis', 'enabled' => false, 'color' => 'black', 'default_color' => 'black'],
    ],
    'resources' => [
        1 => ['name' => 'Saal', 'enabled' => true, 'sort_key' => 1],
        2 => ['name' => 'Foyer', 'enabled' => false, 'sort_key' => 2],
        3 => ['name' => 'Jugendraum', 'enabled' => false, 'sort_key' => 3],
        4 => ['name' => 'Besprechungsraum im Obergeschoss', 'enabled' => false, 'sort_key' => 4],
    ],
    'tags' => $ctp_tags,
    'detail_page_id' => $ctp_pages['bt-liste'],
    'detail_share_enabled' => true,
    'detail_ics_enabled' => true,
    'detail_subscribe_enabled' => true,
    'card_signup_enabled' => true,
]));

global $wp_rewrite;
$wp_rewrite->set_permalink_structure('/%postname%/');
flush_rewrite_rules(false);

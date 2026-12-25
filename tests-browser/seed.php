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
use ChurchToolsPlugin\Settings;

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
foreach (['style.css', 'index.php'] as $ctp_file) {
    $ctp_check(copy(__DIR__ . '/theme/' . $ctp_file, $ctp_theme . '/' . $ctp_file), 'Theme kopieren');
}
wp_clean_themes_cache();
switch_theme('ctp-browser');

Settings::writeUnsanitized(array_merge(Settings::defaults(), [
    'calendars' => [
        1 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '#1f5f8b'],
        2 => ['name' => 'Jugend', 'enabled' => true, 'color' => '#8b3f1f'],
    ],
]));

// Vier Termine je Monat (zwei je Kalender) ueber sechs Monate, erst ab dem
// naechsten Monat: So haengt kein Test daran, wie weit der laufende schon ist.
$ctp_repository = new EventRepository();
$ctp_repository->deleteAll();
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
                'ct_event_id' => $ctp_number,
                'ct_calendar_id' => $ctp_calendar,
                'title' => "{$ctp_title} {$ctp_number}",
                'subtitle' => '',
                'description' => "Beschreibung zu {$ctp_title} {$ctp_number}",
                'location' => 'Gemeindehaus Musterkirche',
                'start_date' => $ctp_start->format('Y-m-d H:i:s'),
                'end_date' => $ctp_start->modify('+1 hour')->format('Y-m-d H:i:s'),
                'all_day' => 0,
                'image_url' => '',
            ]), 'Termin speichern');
        }
    }
}

EventQueryCache::flush();

GroupSettings::saveHomepages([
    1 => ['name' => 'Kleingruppen', 'hash' => 'browsertest', 'enabled' => true],
]);

$ctp_groups = [];

foreach (
    [
        [11, 'Hauskreis Nord', 'Gebet', 'Dienstag', 2],
        [12, 'Hauskreis Sued', 'Gebet', 'Donnerstag', 4],
        [13, 'Wandergruppe', 'Sport', 'Donnerstag', 4],
    ] as [$ctp_id, $ctp_name, $ctp_category, $ctp_weekday, $ctp_weekday_sort]
) {
    $ctp_groups[] = GroupSync::normalizeGroup([
        'id' => $ctp_id,
        'name' => $ctp_name,
        'information' => [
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

foreach (
    [
        'bt-liste' => '[ctp_events layout="list" finder="1" search="1"]',
        'bt-zwei' => '[ctp_events layout="list" calendar="Gottesdienst"]' . "\n\n"
            . '[ctp_events layout="list" calendar="Jugend"]',
        'bt-monat' => '[ctp_events layout="month"]',
        'bt-monat-filter' => '[ctp_events layout="month" filter="1"]',
        'bt-gruppen' => '[ctp_groups finder="1" search="1"]',
        'bt-ohne-klick' => '[ctp_events layout="list" click="none"]',
    ] as $ctp_slug => $ctp_content
) {
    $ctp_page = get_page_by_path($ctp_slug);
    $ctp_check((bool) wp_insert_post([
        'ID' => $ctp_page ? $ctp_page->ID : 0,
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => $ctp_slug,
        'post_title' => $ctp_slug,
        'post_content' => $ctp_content,
    ]), "Seite {$ctp_slug} anlegen");
}

global $wp_rewrite;
$wp_rewrite->set_permalink_structure('/%postname%/');
flush_rewrite_rules(false);

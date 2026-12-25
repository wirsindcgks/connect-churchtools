<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\AccentColor;
use ChurchToolsPlugin\Frontend\EventListRenderer;
use ChurchToolsPlugin\Frontend\EventSchema;
use ChurchToolsPlugin\Frontend\EventQueryCache;
use ChurchToolsPlugin\Frontend\EventsEndpoint;
use ChurchToolsPlugin\Frontend\ReturnAnchor;
use CtpTestJsonResponse;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Monatsansicht (2.5) in der Ausgabe: Vorlage, Raster-Partial, Navigation,
 * Werkzeugleiste und der Endpunkt, der beim Blaettern denselben Teil neu
 * liefert. Das Raster selbst prueft MonthGridTest; hier geht es darum, was
 * davon im Markup ankommt.
 */
final class MonthViewTest extends TestCase
{
    private const NOW = '2026-12-04 12:00:00';

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_transients();
        ctp_test_set_current_time(self::NOW);
        ctp_test_set_option('date_format', 'j. F Y');
        ctp_test_set_option('time_format', 'H:i');
        ctp_test_set_option('start_of_week', 1);
        ctp_test_set_option('ctp_settings', ['calendars' => [
            1 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '#006d8f'],
            2 => ['name' => 'Jugend', 'enabled' => true, 'color' => '#aa3300'],
        ]]);
        ReturnAnchor::reset();
        EventSchema::reset();
        $_GET = [];

        $wpdb = ctp_test_install_wpdb();
        $wpdb->seedEvent(1, '2026-12-02 19:00:00', '2026-12-02 21:00:00', null, null, ['title' => 'Vergangen']);
        foreach (['Alpha', 'Beta', 'Gamma', 'Delta'] as $i => $title) {
            $wpdb->seedEvent(1, sprintf('2026-12-10 %02d:00:00', 9 + $i), sprintf('2026-12-10 %02d:30:00', 9 + $i), null, null, ['title' => $title]);
        }
        $wpdb->seedEvent(2, '2026-12-15 18:00:00', '2026-12-15 20:00:00', null, null, ['title' => 'Jugendabend']);
        $wpdb->seedEvent(1, '2026-12-24 16:00:00', '2026-12-24 17:00:00', null, null, ['title' => '<script>alert(1)</script>']);
        $wpdb->seedEvent(1, '2027-01-09 10:00:00', '2027-01-09 12:00:00', null, null, ['title' => 'Im Januar']);
        // seedEvent() laesst die Beschreibung leer (NULL), die Vorlagen erwarten Text.
        $wpdb->query("UPDATE `wp_ctp_events` SET description = ''");
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['ctp_test_palette']);
        AccentColor::reset();
        $_GET = [];
        ctp_test_reset_options();
    }

    private function render(array $args = []): string
    {
        return (new EventListRenderer())->render($args + ['layout' => 'month', 'click' => 'none']);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function cls(string $class): string
    {
        return "//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]";
    }

    private function nodes(DOMXPath $xpath, string $query): int
    {
        return $xpath->query($query)->length;
    }

    public function testRendersTheContainerTheGridAndOneRowPerWeek(): void
    {
        $xpath = $this->xpath($this->render());

        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events--month')));
        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events__month-grid')));
        $this->assertSame(1, $this->nodes($xpath, '//*[@data-ctp-month-host]'));
        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events__month-view')));
        // Die alte Huellenklasse ist das Monatskuerzel im Datumsabzeichen.
        $this->assertSame(0, $this->nodes($xpath, $this->cls('ctp-events__month')));
        // Dezember 2026, Wochenbeginn Montag: 30.11. bis 3.1. sind fuenf Wochen.
        $this->assertSame(5, $this->nodes($xpath, '//tbody/tr'));
        $this->assertSame(35, $this->nodes($xpath, '//tbody/tr/td'));
        $this->assertSame('December 2026', $xpath->query($this->cls('ctp-events__month-title'))->item(0)?->textContent);
    }

    public function testTheWeekStartsWhereTheSiteSaysIt(): void
    {
        ctp_test_set_option('start_of_week', 0);
        $xpath = $this->xpath($this->render());

        $heads = $xpath->query('//thead/th | //thead/tr/th');
        $this->assertSame(7, $heads->length);
        $this->assertSame('Sun', $heads->item(0)->textContent);
        $this->assertSame('Sunday', $heads->item(0)->getAttribute('abbr'));
        $this->assertSame('col', $heads->item(0)->getAttribute('scope'));
    }

    public function testNoBackLinkInTheCurrentMonthButNextAndNoToday(): void
    {
        $xpath = $this->xpath($this->render());

        $this->assertSame(0, $this->nodes($xpath, $this->cls('ctp-events__month-prev')));
        $this->assertSame(0, $this->nodes($xpath, $this->cls('ctp-events__month-today')));
        $next = $xpath->query($this->cls('ctp-events__month-next'));
        $this->assertSame(1, $next->length);
        $this->assertSame('2027-01', $next->item(0)->getAttribute('data-ctp-month'));
        $this->assertStringContainsString('ctp_month=2027-01', $next->item(0)->getAttribute('href'));
    }

    public function testAnotherMonthOffersBackAndTodayButNoNextWithoutLaterEvents(): void
    {
        $_GET['ctp_month'] = '2027-01';
        $xpath = $this->xpath($this->render());

        $this->assertSame('2026-12', $xpath->query($this->cls('ctp-events__month-prev'))->item(0)?->getAttribute('data-ctp-month'));
        $this->assertSame('2026-12', $xpath->query($this->cls('ctp-events__month-today'))->item(0)?->getAttribute('data-ctp-month'));
        $this->assertSame(0, $this->nodes($xpath, $this->cls('ctp-events__month-next')));
        $this->assertStringContainsString('Im Januar', $xpath->document->textContent);
    }

    /** Eine Freizeit ueber den Jahreswechsel: Der Januar zeigt sie, also fuehrt „›" dorthin. */
    public function testAnEventRunningIntoTheNextMonthKeepsTheNextLink(): void
    {
        $wpdb = ctp_test_install_wpdb();
        $wpdb->seedEvent(1, '2026-12-30 01:00:00', '2027-01-02 01:00:00', null, null, ['title' => 'Freizeit']);
        $wpdb->query("UPDATE `wp_ctp_events` SET all_day = 1, description = ''");

        $xpath = $this->xpath($this->render());

        $this->assertSame('2027-01', $xpath->query($this->cls('ctp-events__month-next'))->item(0)?->getAttribute('data-ctp-month'));
    }

    public function testThereIsNoNextLinkBeyondTheLastMonthAhead(): void
    {
        $wpdb = ctp_test_install_wpdb();
        $wpdb->seedEvent(1, '2029-01-10 10:00:00', '2029-01-10 11:00:00', null, null, ['title' => 'Zu weit']);
        $wpdb->seedEvent(1, '2028-12-10 10:00:00', '2028-12-10 11:00:00', null, null, ['title' => 'Letzter Monat']);

        $_GET['ctp_month'] = '2030-05';
        $xpath = $this->xpath($this->render());

        $this->assertSame('December 2028', $xpath->query($this->cls('ctp-events__month-title'))->item(0)?->textContent);
        $this->assertSame(0, $this->nodes($xpath, $this->cls('ctp-events__month-next')));
    }

    /** @return array<string, array{0: mixed}> */
    public static function badMonthProvider(): array
    {
        return [
            'zu frueh' => ['2025-03'],
            'Muell' => ['<script>'],
            'kein Monat' => ['2026-13'],
            'leer' => [''],
        ];
    }

    #[DataProvider('badMonthProvider')]
    public function testAnInvalidOrEarlyMonthFromTheAddressMeansTheCurrentMonth($raw): void
    {
        $_GET['ctp_month'] = $raw;
        $xpath = $this->xpath($this->render());

        $this->assertSame('December 2026', $xpath->query($this->cls('ctp-events__month-title'))->item(0)?->textContent);
    }

    public function testAPastEventOfTheCurrentMonthStaysInAMutedCell(): void
    {
        $xpath = $this->xpath($this->render());

        $cell = $xpath->query("//td[@data-ctp-date='2026-12-02']")->item(0);
        $this->assertNotNull($cell);
        $this->assertStringContainsString('ctp-events__month-cell--past', $cell->getAttribute('class'));
        $this->assertStringContainsString('Vergangen', $cell->textContent);

        $today = $xpath->query("//td[@data-ctp-date='2026-12-04']")->item(0);
        $this->assertStringContainsString('ctp-events__month-cell--today', $today->getAttribute('class'));
        $this->assertStringNotContainsString('--past', $today->getAttribute('class'));

        $outside = $xpath->query("//td[@data-ctp-date='2026-11-30']")->item(0);
        $this->assertStringContainsString('ctp-events__month-cell--outside', $outside->getAttribute('class'));
        $this->assertSame('span', $outside->getElementsByTagName('span')->item(0)?->nodeName);
        $this->assertSame(0, $outside->getElementsByTagName('button')->length);
    }

    public function testADayButtonNamesTheDayAndTheNumberOfEvents(): void
    {
        $xpath = $this->xpath($this->render());

        $busy = $xpath->query("//td[@data-ctp-date='2026-12-10']//button[contains(@class, 'ctp-events__month-day')]")->item(0);
        $this->assertSame('Thursday, 10. December, 4 Termine', $busy->getAttribute('aria-label'));
        $this->assertSame('10', $busy->textContent);

        $single = $xpath->query("//td[@data-ctp-date='2026-12-15']//button[contains(@class, 'ctp-events__month-day')]")->item(0);
        $this->assertStringEndsWith('1 Termin', $single->getAttribute('aria-label'));

        $none = $xpath->query("//td[@data-ctp-date='2026-12-16']//button[contains(@class, 'ctp-events__month-day')]")->item(0);
        $this->assertStringEndsWith('keine Termine', $none->getAttribute('aria-label'));
    }

    public function testAnEntryShowsTimeTitleCalendarAndColour(): void
    {
        $xpath = $this->xpath($this->render());

        $entry = $xpath->query("//td[@data-ctp-date='2026-12-15']//li")->item(0);
        $this->assertSame('2', $entry->getAttribute('data-ctp-calendar'));
        $this->assertStringContainsString('--ctp-accent:#aa3300', $entry->getAttribute('style'));
        $this->assertStringContainsString('18:00', $entry->textContent);
        $this->assertStringContainsString('Jugendabend', $entry->textContent);
    }

    /**
     * Jede Ansicht gibt neben einer hellen Kalenderfarbe die lesbare Schriftfarbe
     * aus, und jede richtet sich nach dem Grund des Themes.
     */
    public function testEveryLayoutNamesTheReadableTextColour(): void
    {
        $settings = get_option('ctp_settings');
        $settings['calendars'][1]['color'] = '#f5c518';
        ctp_test_set_option('ctp_settings', $settings);
        $finder = $this->render(['layout' => 'list', 'eventfinder' => true, 'calendar_ids' => [1, 2]]);
        $this->assertStringContainsString('--ctp-accent:#f5c518;--ctp-accent-text:#876c0d;--ctp-accent-on:#111827;', $finder);

        // „Nächster Termin" beginnt mit einem Termin von heute an, alle hier im gelben Kalender.
        $GLOBALS['wpdb']->query('DELETE FROM `wp_ctp_events` WHERE ct_calendar_id = 2');

        foreach (['list', 'grid', 'upcoming', 'month'] as $layout) {
            $html = $this->render(['layout' => $layout, 'click' => 'popup', 'limit' => 3]);
            $all = substr_count($html, '--ctp-accent:#f5c518;');
            $this->assertGreaterThan(2, $all, $layout);
            $this->assertSame($all, substr_count($html, '--ctp-accent:#f5c518;--ctp-accent-text:#876c0d;'), $layout);
            $this->assertStringNotContainsString('--ctp-button-ground', $html, $layout);
        }

        $GLOBALS['ctp_test_palette'] = ['theme' => [['slug' => 'base', 'color' => '#111111']]];
        AccentColor::reset();
        foreach (['list', 'grid', 'upcoming', 'month'] as $layout) {
            $html = $this->render(['layout' => $layout, 'click' => 'popup', 'limit' => 3]);
            $this->assertStringContainsString('--ctp-button-ground:#111111;--ctp-tag-lift:50%;', $html, $layout);
            $this->assertStringNotContainsString('--ctp-accent-text', $html, 'Gelb ist auf Dunkel lesbar: ' . $layout);
        }
    }

    /** Die Zahl fuer die Ansage nach dem Filtern: mehrtaegige einmal, auch wenn sie hineinlaufen. */
    public function testTheCountNamesEveryEventOfTheMonthOnce(): void
    {
        $GLOBALS['wpdb']->seedEvent(2, '2026-12-30 18:00:00', '2027-01-02 12:00:00', null, null, ['title' => 'Freizeit']);
        $GLOBALS['wpdb']->query("UPDATE `wp_ctp_events` SET description = ''");
        $count = static fn (array $calendars, string $month): int =>
            (new EventListRenderer())->renderMonth(['calendar_ids' => $calendars, 'click' => 'none'], $month)['count'];

        $this->assertSame(8, $count([1, 2], '2026-12'));
        $this->assertSame(2, $count([2], '2026-12'));
        $this->assertSame(2, $count([1, 2], '2027-01'));
        $this->assertSame(0, $count([1, 2], '2027-02'));
    }

    public function testAnAllDayEventSaysAllDayOnItsFirstDayAndContinuationAfterwards(): void
    {
        // Gespeichert wie ein ganztaegiger Termin aus ChurchTools: reines Datum,
        // als Mitternacht UTC gelesen, also 01:00 Ortszeit (siehe plan.md, 2.5).
        $GLOBALS['wpdb']->seedEvent(1, '2026-12-27 01:00:00', '2026-12-29 01:00:00', null, 900, ['title' => 'Freizeit']);
        $GLOBALS['wpdb']->query("UPDATE `wp_ctp_events` SET all_day = 1, description = '' WHERE ct_event_id = 900");
        $xpath = $this->xpath($this->render());

        $first = $xpath->query("//td[@data-ctp-date='2026-12-27']//li")->item(0);
        $this->assertStringContainsString('Ganztägig', $first->textContent);
        $this->assertStringNotContainsString('Fortsetzung', $first->textContent);
        // Die Klasse blendet „Ganztägig" im Raster nur optisch aus.
        $this->assertStringContainsString('ctp-events__month-entry--all-day', $first->getAttribute('class'));

        foreach (['2026-12-28', '2026-12-29'] as $date) {
            $later = $xpath->query("//td[@data-ctp-date='{$date}']//li")->item(0);
            $this->assertStringContainsString('Fortsetzung', $later->textContent, $date);
            $this->assertStringNotContainsString('Ganztägig', $later->textContent, $date);
            $this->assertStringContainsString('ctp-events__month-entry--continued', $later->getAttribute('class'), $date);
            $this->assertStringNotContainsString('ctp-events__month-entry--all-day', $later->getAttribute('class'), $date);
        }
    }

    public function testAFifthEntryOfADayGetsAMoreButtonButAllStayInTheMarkup(): void
    {
        $xpath = $this->xpath($this->render());

        $this->assertSame(4, $this->nodes($xpath, "//td[@data-ctp-date='2026-12-10']//li"));
        $more = $xpath->query("//td[@data-ctp-date='2026-12-10']//button[contains(@class, 'ctp-events__month-more')]");
        $this->assertSame(1, $more->length);
        $this->assertSame('+1 weiterer', $more->item(0)->textContent);
        $this->assertSame('2026-12-10', $more->item(0)->getAttribute('data-ctp-date'));
        $this->assertSame(0, $this->nodes($xpath, "//td[@data-ctp-date='2026-12-15']//*[contains(@class, 'ctp-events__month-more')]"));
    }

    public function testTheTitleIsEscaped(): void
    {
        $html = $this->render();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testTheTemplateIsOnlyThereForThePopup(): void
    {
        $this->assertSame(0, $this->nodes($this->xpath($this->render(['click' => 'none'])), '//template'));
        $this->assertSame(0, $this->nodes($this->xpath($this->render(['click' => 'page'])), '//template'));

        $popup = $this->xpath($this->render(['click' => 'popup']));
        $this->assertSame(7, $this->nodes($popup, '//template[contains(@class, "ctp-events__detail-template")]'));
        $this->assertSame(7, $this->nodes($popup, '//a[@data-ctp-modal]'));
        $this->assertSame(1, $this->nodes($popup, '//dialog'));
        $this->assertSame(0, $this->nodes($this->xpath($this->render(['click' => 'none'])), '//dialog'));
    }

    public function testTheHostCarriesTheConfigEvenWithoutAToolbar(): void
    {
        $xpath = $this->xpath($this->render(['calendar' => '1']));

        $this->assertSame(0, $this->nodes($xpath, '//*[@data-ctp-toolbar-config]'));
        $host = $xpath->query('//*[@data-ctp-month-host]')->item(0);
        $config = json_decode($host->getAttribute('data-ctp-month-config'), true);
        $this->assertIsArray($config);
        $this->assertSame('month', $config['layout']);
        $this->assertSame('2026-12', $config['month']);
        $this->assertSame('none', $config['click']);
        foreach (['endpoint', 'action', 'calendars', 'tags'] as $key) {
            $this->assertArrayHasKey($key, $config);
        }
    }

    public function testListAndGridCarryNoMonthConfig(): void
    {
        foreach (['list', 'grid'] as $layout) {
            $this->assertSame(0, $this->nodes($this->xpath($this->render(['layout' => $layout])), '//*[@data-ctp-month-config]'), $layout);
        }
    }

    public function testDayButtonAndPanelCarryTheTextsForTheScript(): void
    {
        $xpath = $this->xpath($this->render());

        $busy = $xpath->query("//td[@data-ctp-date='2026-12-10']//button[contains(@class, 'ctp-events__month-day')]")->item(0);
        $this->assertSame('Thursday, 10. December', $busy->getAttribute('data-ctp-day-label'));
        $this->assertSame('false', $busy->getAttribute('aria-pressed'));
        $panel = $xpath->query($this->cls('ctp-events__month-day-panel'))->item(0);
        $this->assertSame('Keine Termine an diesem Tag.', $panel->getAttribute('data-ctp-empty'));
        $this->assertTrue($panel->hasAttribute('hidden'));
    }

    public function testAnEmptyMonthSaysSoAndKeepsTheGrid(): void
    {
        $_GET['ctp_month'] = '2027-03';
        $xpath = $this->xpath($this->render());

        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events__empty')));
        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events__month-grid')));
        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events__month-day-panel')));

        $_GET = [];
        $this->assertSame(0, $this->nodes($this->xpath($this->render()), $this->cls('ctp-events__empty')));
    }

    public function testStructuredDataCarriesOnlyEventsThatAreNotOver(): void
    {
        $html = $this->render(['click' => 'page']);

        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('Jugendabend', substr($html, (int) strpos($html, 'application/ld+json')));
        $this->assertStringNotContainsString('Vergangen', substr($html, (int) strpos($html, 'application/ld+json')));
    }

    public function testTheToolbarKeepsCalendarsButHasNoSearchDividersPagingOrTimeframes(): void
    {
        $finder = $this->xpath($this->render(['eventfinder' => true, 'search' => true, 'month_dividers' => true, 'paging' => true]));

        $this->assertSame(1, $this->nodes($finder, $this->cls('ctp-events__finder-label')));
        $this->assertSame(0, $this->nodes($finder, $this->cls('ctp-events__finder-row--timeframe')));
        $this->assertSame(0, $this->nodes($finder, '//*[@data-ctp-finder-timeframe]'));
        $this->assertSame(0, $this->nodes($finder, $this->cls('ctp-events__search-input')));
        $this->assertGreaterThan(0, $this->nodes($finder, '//*[@data-ctp-finder-calendar]'));

        $plain = $this->xpath($this->render(['filter' => true, 'search' => true]));
        $this->assertSame(0, $this->nodes($plain, $this->cls('ctp-events__search-input')));
        $this->assertSame(1, $this->nodes($plain, '//select'));
        $config = $plain->query('//*[@data-ctp-toolbar-config]')->item(0)->getAttribute('data-ctp-toolbar-config');
        $decoded = json_decode(html_entity_decode($config), true);
        $this->assertSame('month', $decoded['layout']);
        $this->assertSame('2026-12', $decoded['month']);
        $this->assertSame(0, $this->nodes($plain, $this->cls('ctp-events__month-divider')));
        $this->assertSame(0, $this->nodes($plain, $this->cls('ctp-events__load-more')));
    }

    public function testTheListFinderKeepsItsTimeframeRow(): void
    {
        $xpath = $this->xpath($this->render(['layout' => 'list', 'eventfinder' => true]));

        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events__finder-row--timeframe')));
    }

    public function testTheMonthKeyReachesTheToolbarConfigOfTheShownMonth(): void
    {
        $_GET['ctp_month'] = '2027-01';
        $xpath = $this->xpath($this->render(['filter' => true]));

        $config = json_decode(html_entity_decode($xpath->query('//*[@data-ctp-toolbar-config]')->item(0)->getAttribute('data-ctp-toolbar-config')), true);
        $this->assertSame('2027-01', $config['month']);
    }

    /** Endpunkt */
    private function ask(array $query): CtpTestJsonResponse
    {
        $_GET = $query + ['layout' => 'month', 'click' => 'none'];

        try {
            (new EventsEndpoint())->handle();
        } catch (CtpTestJsonResponse $response) {
            return $response;
        } finally {
            EventQueryCache::setReadOnly(false);
        }

        $this->fail('Der Endpunkt hat nicht geantwortet.');
    }

    /** Der Besucher bestimmt die Angaben - keine davon darf einen Cache-Eintrag anlegen. */
    public function testTheEndpointLeavesNoCacheEntries(): void
    {
        ctp_test_reset_transients();

        $this->ask(['month' => '2027-01']);
        $this->ask(['layout' => 'list', 'limit' => '123', 'months' => '7']);
        $this->ask(['layout' => 'list', 'search' => 'zufall']);

        $added = array_filter(array_keys($GLOBALS['ctp_test_transients']), static fn (string $key): bool => !str_starts_with($key, 'ctp_slugs_'));
        $this->assertSame([], $added);
    }

    public function testTheEndpointAnswersWithTheMonthGrid(): void
    {
        $response = $this->ask(['month' => '2027-01']);

        $this->assertTrue($response->success);
        $this->assertSame('2027-01', $response->data['month']);
        $xpath = $this->xpath($response->data['html']);
        $this->assertSame(1, $this->nodes($xpath, $this->cls('ctp-events__month-grid')));
        $this->assertSame(0, $this->nodes($xpath, $this->cls('ctp-events--month')), 'Nur das Partial, nicht der Container');
        $this->assertStringContainsString('Im Januar', $response->data['html']);
        $this->assertSame(['html', 'month', 'count'], array_keys($response->data));
    }

    #[DataProvider('endpointMonthProvider')]
    public function testTheEndpointClampsTheMonth(string $asked, string $expected): void
    {
        $this->assertSame($expected, $this->ask(['month' => $asked])->data['month']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function endpointMonthProvider(): array
    {
        return [
            'zu frueh' => ['2020-01', '2026-12'],
            'zu spaet' => ['2099-01', '2028-12'],
            'Muell' => ['abc', '2026-12'],
            'fehlt' => ['', '2026-12'],
        ];
    }

    public function testTheEndpointIgnoresSearchAndTimeframe(): void
    {
        $plain = $this->ask(['month' => '2026-12']);
        $asked = $this->ask(['month' => '2026-12', 'search' => 'Alpha', 'timeframe' => 'week', 'page' => '3']);

        $this->assertTrue($asked->success);
        $this->assertSame($plain->data, $asked->data);
        // Auch eine zu kurze Suche ist hier kein Fehler.
        $this->assertTrue($this->ask(['month' => '2026-12', 'search' => 'a'])->success);
    }

    public function testTheEndpointOnlyAnswersForCheckedCalendars(): void
    {
        $unchecked = $this->ask(['month' => '2026-12', 'calendars' => '9']);
        $this->assertStringContainsString('Keine Termine in diesem Monat.', $unchecked->data['html']);
        $this->assertStringNotContainsString('Alpha', $unchecked->data['html']);

        $narrow = $this->ask(['month' => '2026-12', 'calendar' => '2']);
        $this->assertStringContainsString('Jugendabend', $narrow->data['html']);
        $this->assertStringNotContainsString('Alpha', $narrow->data['html']);

        $outside = $this->ask(['month' => '2026-12', 'calendars' => '2', 'calendar' => '1']);
        $this->assertStringContainsString('Keine Termine in diesem Monat.', $outside->data['html']);
    }

    public function testTheEndpointHonoursTheClickBehaviour(): void
    {
        $this->assertStringContainsString('<template', $this->ask(['month' => '2026-12', 'click' => 'popup'])->data['html']);
        $this->assertStringNotContainsString('<template', $this->ask(['month' => '2026-12', 'click' => 'bogus'])->data['html']);
    }

    public function testTheEndpointStillRejectsUnknownLayouts(): void
    {
        $response = $this->ask(['layout' => 'bogus']);

        $this->assertFalse($response->success);
        $this->assertSame(400, $response->status);
    }
}

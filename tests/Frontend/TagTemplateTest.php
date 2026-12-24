<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\DetailDesign;
use ChurchToolsPlugin\Frontend\EventListRenderer;
use ChurchToolsPlugin\Frontend\ReturnAnchor;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Die Tags am Termin (2.3) in den Vorlagen und in der Filterauswahl:
 * Kennzeichen in jeder Ansicht, abschaltbar, mit Farbklasse und mit den IDs,
 * nach denen das Skript im Browser filtert.
 */
final class TagTemplateTest extends TestCase
{
    private const LAYOUTS = ['list', 'grid', 'upcoming'];

    private const TAGS = [
        ['id' => 4, 'name' => 'Freizeit', 'color' => 'green'],
        ['id' => 9, 'name' => 'Familie <b>', 'color' => 'basic'],
    ];

    protected function setUp(): void
    {
        ctp_test_set_option('date_format', 'j. F Y');
        ctp_test_set_option('time_format', 'H:i');
        ReturnAnchor::reset();
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
    }

    public static function layoutProvider(): array
    {
        return array_combine(self::LAYOUTS, array_map(static fn (string $l): array => [$l], self::LAYOUTS));
    }

    /**
     * Je Termin mit Tags ein Kennzeichen-Block, der Name escaped, die Farbe
     * als Klasse.
     */
    #[DataProvider('layoutProvider')]
    public function testEveryLayoutShowsTheTags(string $layout): void
    {
        $xpath = $this->renderLayout($layout, true);

        $this->assertCount(3, iterator_to_array($xpath->query($this->classQuery('ctp-events__tags'))), $layout);
        $this->assertCount(3, iterator_to_array($xpath->query($this->classQuery('ctp-events__tag--green'))), $layout);
        $this->assertGreaterThan(0, $xpath->query("//*[text()='Familie <b>']")->length, "{$layout}: Name nicht als Text");
        $this->assertCount(0, iterator_to_array($xpath->query('//b')), "{$layout}: Name nicht escaped");
    }

    /**
     * Der Schalter „Auch in Liste und Kacheln" nimmt die Kennzeichen weg - die
     * IDs fuer den Filter im Browser bleiben an Liste und Kacheln stehen.
     */
    #[DataProvider('layoutProvider')]
    public function testTheSwitchHidesTheTags(string $layout): void
    {
        $xpath = $this->renderLayout($layout, false);

        $this->assertCount(0, iterator_to_array($xpath->query($this->classQuery('ctp-events__tags'))), $layout);
    }

    public function testListAndGridCarryTheIdsForTheBrowserFilter(): void
    {
        foreach (['list', 'grid'] as $layout) {
            $values = array_map(
                static fn ($node): string => $node->getAttribute('data-ctp-tags'),
                iterator_to_array($this->renderLayout($layout, false)->query('//*[@data-ctp-tags]'))
            );

            $this->assertSame(['4 9', '4 9', '4 9'], $values, $layout);
        }
    }

    public function testDetailViewShowsTheTagsUnlessSwitchedOff(): void
    {
        $this->assertCount(1, iterator_to_array($this->renderDetail(true)->query($this->classQuery('ctp-events__tags'))));
        $this->assertCount(0, iterator_to_array($this->renderDetail(false)->query($this->classQuery('ctp-events__tags'))));
    }

    /**
     * Die Auswahl im Filter: nur angehakte Tags mit kommenden Terminen; ist die
     * Liste fest eingeschraenkt, nur Tags daraus - und bei weniger als zwei
     * gibt es nichts zu waehlen.
     */
    public function testFilterOffersCheckedTagsWithUpcomingEvents(): void
    {
        ctp_test_set_current_time('2026-08-18 12:00:00');
        ctp_test_set_option('ctp_settings', ['tags' => [
            4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => true],
            7 => ['name' => 'intern', 'color' => 'basic', 'enabled' => false],
            9 => ['name' => 'Familie', 'color' => 'blue', 'enabled' => true],
            11 => ['name' => 'Ohne Termin', 'color' => 'red', 'enabled' => true],
        ]]);

        $wpdb = ctp_test_install_wpdb();
        $wpdb->seedEvent(1, '2026-09-01 19:00:00', '2026-09-01 21:00:00', null, null, ['title' => 'A', 'tag_ids' => ',4,7,']);
        $wpdb->seedEvent(1, '2026-09-02 19:00:00', '2026-09-02 21:00:00', null, null, ['title' => 'B', 'tag_ids' => ',9,']);
        $wpdb->seedEvent(1, '2026-08-01 19:00:00', '2026-08-01 21:00:00', null, null, ['title' => 'Vorbei', 'tag_ids' => ',11,']);

        $method = new ReflectionMethod(EventListRenderer::class, 'filterTags');
        $renderer = new EventListRenderer();
        $names = static fn (array $tags): array => array_column($tags, 'name');

        $this->assertSame(['Familie', 'Freizeit'], $names($method->invoke($renderer, ['calendar_ids' => [], 'tag_ids' => []])));
        $this->assertSame(['Familie', 'Freizeit'], $names($method->invoke($renderer, ['calendar_ids' => [], 'tag_ids' => [4, 9]])));
        $this->assertSame([], $method->invoke($renderer, ['calendar_ids' => [], 'tag_ids' => [4]]));
        $this->assertSame([], $method->invoke($renderer, ['calendar_ids' => [2], 'tag_ids' => []]));
    }

    private function classQuery(string $class): string
    {
        return "//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]";
    }

    private function renderLayout(string $layout, bool $cardTags): DOMXPath
    {
        $events = $this->events();
        $args = [
            'layout' => $layout,
            'columns' => 3,
            'click_behavior' => 'none',
            'hidden_elements' => [],
            'design_style' => '',
            'design_class' => '',
            'design_separators' => '',
            'month_dividers' => false,
            'eventfinder' => false,
            'show_toolbar' => false,
            'paging' => false,
            'card_tags' => $cardTags,
        ];

        ob_start();
        require CTP_PLUGIN_DIR . 'includes/Frontend/templates/event-' . $layout . '.php';

        return $this->toXPath((string) ob_get_clean());
    }

    private function renderDetail(bool $enabled): DOMXPath
    {
        $event = $this->events()[0];
        $detailContext = 'page';
        $tagsEnabled = $enabled;
        $order = array_values(array_diff(DetailDesign::DEFAULT_ORDER, ['description']));

        ob_start();
        require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/event-detail-content.php';

        return $this->toXPath((string) ob_get_clean());
    }

    private function toXPath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function events(): array
    {
        return array_map(static function (string $title, int $day): array {
            return [
                'id' => 200 + $day,
                'ct_calendar_id' => 7,
                'title' => $title,
                'subtitle' => '',
                'location' => 'Halle',
                'description' => '',
                'start_date' => sprintf('2026-09-%02d 19:30:00', $day),
                'end_date' => sprintf('2026-09-%02d 21:00:00', $day),
                'all_day' => 0,
                'calendar_name' => 'Gottesdienst',
                'calendar_color' => '#006d8f',
                'image_url' => '',
                'image_is_fallback' => false,
                'detail_url' => 'https://example.test/termin/' . strtolower($title),
                'detail_html' => '',
                'tags' => self::TAGS,
            ];
        }, ['Alpha', 'Beta', 'Gamma'], [3, 10, 17]);
    }
}

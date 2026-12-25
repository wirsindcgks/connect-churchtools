<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\ReturnAnchor;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Was Vorleseprogramme vom Markup brauchen: Zeilen als Listeneinträge und die
 * unsichtbare Ansagezeile (partials/status.php) mit ihren Texten.
 */
final class AccessibilityTemplateTest extends TestCase
{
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

    /** @return array<string, array{0: string, 1: int}> */
    public static function rowProvider(): array
    {
        // „upcoming" zeigt den ersten Termin als Hero und die übrigen als Zeilen.
        return ['list' => ['list', 3], 'upcoming' => ['upcoming', 2]];
    }

    #[DataProvider('rowProvider')]
    public function testEveryRowIsAListItemOfItsList(string $layout, int $rows): void
    {
        $xpath = $this->renderLayout($layout);

        $this->assertSame(
            $rows,
            $xpath->query('//*[@role="list"]/*[@role="listitem"][contains(concat(" ", @class, " "), " ctp-events__item ")]')->length
        );
        $this->assertSame($rows, $xpath->query('//*[contains(concat(" ", @class, " "), " ctp-events__item ")]')->length);
    }

    /** @return array<string, array{0: string}> */
    public static function partialProvider(): array
    {
        return ['toolbar' => ['toolbar'], 'eventfinder' => ['eventfinder'], 'load-more' => ['load-more']];
    }

    #[DataProvider('partialProvider')]
    public function testEveryToolbarCarriesAnEmptyStatusLine(string $partial): void
    {
        $xpath = $this->renderPartial($partial);
        $lines = $xpath->query('//*[@role="status"]');

        $this->assertSame(1, $lines->length);
        $line = $lines->item(0);
        $this->assertInstanceOf(DOMElement::class, $line);
        $this->assertSame('ctp-events__status', $line->getAttribute('class'));
        $this->assertSame('', trim($line->textContent));
        $this->assertFalse($line->hasAttribute('hidden'), 'Eine verborgene Zeile wird nicht vorgelesen.');

        // Die Anführungszeichen des JSON überstehen das Attribut nur maskiert.
        $this->assertSame([
            'one' => '1 Termin',
            'many' => '%d Termine',
            'none' => 'Keine Termine gefunden',
            'moreOne' => '1 weiterer Termin geladen',
            'moreMany' => '%d weitere Termine geladen',
        ], json_decode($line->getAttribute('data-ctp-status-texts'), true));
    }

    /** Die Hülle des Knopfs wird nach dem letzten Schritt verborgen, die Ansage darf nicht darin stehen. */
    public function testTheStatusLineStandsOutsideTheLoadMoreWrapper(): void
    {
        $xpath = $this->renderPartial('load-more');

        $this->assertSame(0, $xpath->query('//*[contains(concat(" ", @class, " "), " ctp-events__more ")]//*[@role="status"]')->length);
    }

    /**
     * Die Auswahl hinter „Importieren" steht auf der Flächenfarbe; ein Rahmen
     * in --ctp-color-button ist in der Vorgabe genauso weiß und damit unsichtbar.
     */
    public function testTheFocusRingInTheImportMenuUsesTheStrongButtonColor(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/frontend.css');

        $this->assertSame(1, preg_match('/\.ctp-events__import-choice:focus-visible\s*\{([^}]*)\}/', $css, $rule));
        $this->assertStringContainsString('outline: 2px solid var(--ctp-color-button-strong);', $rule[1]);
    }

    private function renderPartial(string $partial): DOMXPath
    {
        $args = [
            'search' => true,
            'toolbar_config' => [],
            'filter_tags' => [],
            'finder_timeframes' => true,
            'paging_config' => [],
        ];
        $filterCalendars = [];

        ob_start();
        require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/' . $partial . '.php';

        return $this->toXPath((string) ob_get_clean());
    }

    private function renderLayout(string $layout): DOMXPath
    {
        $events = array_map(static function (int $day): array {
            return [
                'id' => 300 + $day,
                'ct_calendar_id' => 7,
                'title' => 'Termin ' . $day,
                'subtitle' => '',
                'location' => '',
                'description' => '',
                'start_date' => sprintf('2026-09-%02d 19:30:00', $day),
                'end_date' => sprintf('2026-09-%02d 21:00:00', $day),
                'all_day' => 0,
                'calendar_name' => 'Gottesdienst',
                'calendar_color' => '',
                'image_url' => '',
                'image_is_fallback' => false,
                'detail_url' => 'https://example.test/termin/' . $day,
                'detail_html' => '',
            ];
        }, [3, 10, 17]);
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
        ];

        ob_start();
        require CTP_PLUGIN_DIR . 'includes/Frontend/templates/event-' . $layout . '.php';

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
}

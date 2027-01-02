<?php

declare(strict_types=1);

namespace {
    if (!function_exists('vc_map')) {
        /** Faengt die Element-Definitionen ein, statt sie an WPBakery zu geben. */
        function vc_map(array $settings): void
        {
            $GLOBALS['ctp_test_vc_map'][$settings['base']] = $settings;
        }
    }

    if (!function_exists('shortcode_atts')) {
        /** Wie in WordPress: nur bekannte Attribute, sonst der Standardwert. */
        function shortcode_atts(array $pairs, $atts, string $shortcode = ''): array
        {
            $atts = (array) $atts;
            $out = [];
            foreach ($pairs as $name => $default) {
                $out[$name] = array_key_exists($name, $atts) ? $atts[$name] : $default;
            }

            return $out;
        }
    }
}

namespace ChurchToolsPlugin\Tests\Integrations {
    use ChurchToolsPlugin\Blocks\EventListBlock;
    use ChurchToolsPlugin\Frontend\Shortcode;
    use ChurchToolsPlugin\Integrations\WpBakeryIntegration;
    use PHPUnit\Framework\TestCase;

    /**
     * Die Monatsansicht (2.5) kommt auf allen drei Wegen an - Shortcode, Block
     * und WPBakery-Element -, und die Optionen, die sie nicht kennt, sind im
     * Block-Editor und im WPBakery-Element ausgeblendet.
     */
    final class MonthLayoutIntegrationTest extends TestCase
    {
        protected function setUp(): void
        {
            ctp_test_reset_options();
            ctp_test_reset_transients();
            ctp_test_set_current_time('2026-12-04 12:00:00');
            ctp_test_set_option('ctp_settings', ['calendars' => [
                1 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '#006d8f'],
            ]]);
            ctp_test_install_wpdb();
            $GLOBALS['ctp_test_vc_map'] = [];
            $_GET = [];
        }

        protected function tearDown(): void
        {
            ctp_test_reset_options();
        }

        public function testTheShortcodeRendersTheMonthLayout(): void
        {
            $html = (new Shortcode())->render(['layout' => 'month', 'click' => 'none']);

            $this->assertStringContainsString('ctp-events--month', $html);
            $this->assertStringContainsString('ctp-events__month-grid', $html);
            $this->assertStringContainsString('ctp-events__month-view', $html);
            $this->assertStringContainsString('data-ctp-month-config=', $html);
        }

        public function testTheBlockRendersTheMonthLayout(): void
        {
            $html = (new EventListBlock())->render(['layout' => 'month', 'click' => 'none']);

            $this->assertStringContainsString('ctp-events--month', $html);
        }

        public function testAnUnknownLayoutStillFallsBackToTheList(): void
        {
            $this->assertStringContainsString('ctp-events--list', (new Shortcode())->render(['layout' => 'year']));
        }

        public function testTheBlockEditorOffersMonthAndHidesWhatItDoesNotKnow(): void
        {
            $source = (string) file_get_contents(CTP_PLUGIN_DIR . 'blocks/event-list/index.js');

            $this->assertStringContainsString("value: 'month'", $source);
            // Anzahl, Suche, Gruppieren, Nachladen und Zeitraum je Seite entfallen bei „Monat", der
            // Schalter fuer den Kalendernamen ebenfalls.
            $this->assertSame(3, substr_count($source, "layout !== 'month' &&"));
        }

        /** @return array<string, array<string, mixed>> */
        private function eventParams(): array
        {
            (new WpBakeryIntegration())->mapShortcode();

            return array_column($GLOBALS['ctp_test_vc_map']['ctp_events']['params'], null, 'param_name');
        }

        public function testWpBakeryOffersMonth(): void
        {
            $this->assertSame('month', $this->eventParams()['layout']['value']['Monat']);
        }

        /** Dieselben Optionen wie im Block fallen weg: Anzahl, Suche, Gruppieren, Nachladen, Zeitraum. */
        public function testWpBakeryHidesWhatMonthDoesNotKnow(): void
        {
            $params = $this->eventParams();

            foreach (['search', 'month_dividers', 'paging', 'months'] as $name) {
                $this->assertSame(['element' => 'layout', 'value' => ['list', 'grid']], $params[$name]['dependency'], $name);
            }
            $this->assertSame(['element' => 'layout', 'value' => ['list', 'grid', 'upcoming']], $params['limit']['dependency']);
        }

        /** Dropdown, damit auch „Ausblenden" im Shortcode ankommt; der Monat nennt keine Kalender. */
        public function testWpBakeryOffersTheCalendarNameExceptForTheMonth(): void
        {
            $param = $this->eventParams()['calendar_name'];

            $this->assertSame('dropdown', $param['type']);
            $this->assertSame(['1', '0'], array_values($param['value']));
            $this->assertSame(['element' => 'layout', 'value' => ['list', 'grid', 'upcoming']], $param['dependency']);
        }

        /** Kalender, Tags, Klick, Filter und Finder bleiben - Finder und Filter nur bei „Nächster Termin" aus. */
        public function testWpBakeryKeepsWhatMonthUses(): void
        {
            $params = $this->eventParams();

            foreach (['calendar', 'tags', 'click'] as $name) {
                $this->assertArrayNotHasKey('dependency', $params[$name], $name);
            }
            foreach (['eventfinder', 'filter'] as $name) {
                $this->assertSame(['element' => 'layout', 'value_not_equal_to' => 'upcoming'], $params[$name]['dependency'], $name);
            }
        }
    }
}

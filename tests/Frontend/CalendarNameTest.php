<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Blocks\EventListBlock;
use ChurchToolsPlugin\Frontend\EventsEndpoint;
use ChurchToolsPlugin\Frontend\ReturnAnchor;
use ChurchToolsPlugin\Frontend\Shortcode;
use CtpTestJsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `calendar_name="0"` blendet den Kalendernamen in einer Einbindung aus - auch
 * in dem, was nachgeladen oder gefiltert wird. `1` hebt eine Ausblendung im
 * Design-Tab nicht auf.
 */
final class CalendarNameTest extends TestCase
{
    private const NAME = 'Gottesdienstkreis';

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_transients();
        ctp_test_set_current_time('2026-12-04 12:00:00');
        ctp_test_set_option('date_format', 'j. F Y');
        ctp_test_set_option('time_format', 'H:i');
        $this->settings();
        ReturnAnchor::reset();
        $_GET = [];

        $wpdb = ctp_test_install_wpdb();
        foreach (['Alpha', 'Beta'] as $i => $title) {
            $wpdb->seedEvent(1, sprintf('2026-12-%02d 19:00:00', 10 + $i), sprintf('2026-12-%02d 21:00:00', 10 + $i), null, null, ['title' => $title]);
        }
        $wpdb->query("UPDATE `wp_ctp_events` SET description = ''");
    }

    protected function tearDown(): void
    {
        $_GET = [];
        ctp_test_reset_options();
    }

    /** @param string[] $hidden */
    private function settings(array $hidden = []): void
    {
        ctp_test_set_option('ctp_settings', [
            'calendars' => [1 => ['name' => self::NAME, 'enabled' => true, 'color' => '#006d8f']],
            'hidden_elements' => $hidden,
        ]);
    }

    public static function layoutProvider(): array
    {
        return ['list' => ['list'], 'grid' => ['grid'], 'upcoming' => ['upcoming']];
    }

    #[DataProvider('layoutProvider')]
    public function testTheShortcodeHidesTheNameOnlyWithZero(string $layout): void
    {
        $render = static fn (array $atts): string => (new Shortcode())->render($atts + ['layout' => $layout, 'click' => 'none']);

        foreach ([[], ['calendar_name' => '1']] as $atts) {
            // Beide Termine, bei „upcoming" also auch der grosse oberste.
            $this->assertSame(2, substr_count($render($atts), self::NAME), $layout);
        }

        $hidden = $render(['calendar_name' => '0']);
        $this->assertStringContainsString('Alpha', $hidden);
        $this->assertStringContainsString('Beta', $hidden);
        // Nirgends mehr: ohne Filter nennt sonst nichts in der Liste den Kalender.
        $this->assertStringNotContainsString(self::NAME, $hidden);
    }

    public function testThePopupStillNamesTheCalendar(): void
    {
        $html = (new Shortcode())->render(['calendar_name' => '0', 'click' => 'popup']);

        // Einmal je Termin in dessen Detailansicht.
        $this->assertSame(2, substr_count($html, self::NAME));
    }

    public function testOneDoesNotLiftTheGlobalHiding(): void
    {
        $this->settings(['calendar']);

        $html = (new Shortcode())->render(['calendar_name' => '1', 'click' => 'none']);

        $this->assertStringContainsString('Alpha', $html);
        $this->assertStringNotContainsString(self::NAME, $html);
    }

    public function testBothConfigurationsCarryTheValue(): void
    {
        // Ein Deckel von 1 laesst eine weitere Seite uebrig, damit es den Knopf gibt.
        foreach (['0' => 0, '1' => 1] as $attribute => $expected) {
            $html = (new Shortcode())->render(['search' => '1', 'limit' => '1', 'calendar_name' => (string) $attribute]);

            foreach (['data-ctp-paging', 'data-ctp-toolbar-config'] as $name) {
                $this->assertSame($expected, $this->config($html, $name)['calendar_name'], "{$name} {$attribute}");
            }
        }
    }

    /** @return array<string, mixed> */
    private function config(string $html, string $attribute): array
    {
        $this->assertSame(1, preg_match('/' . $attribute . '="([^"]*)"/', $html, $match), $attribute);

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true);
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function branchProvider(): array
    {
        return ['Nachladen' => [[]], 'Suche' => [['search' => 'a']], 'Zeitraum' => [['timeframe' => 'month']]];
    }

    #[DataProvider('branchProvider')]
    public function testTheEndpointHidesTheNameOnlyWithZero(array $request): void
    {
        if (($request['search'] ?? '') !== '') {
            $request['search'] = 'al';
        }

        $html = $this->respond($request + ['calendar_name' => '0']);
        $this->assertStringContainsString('Alpha', $html);
        $this->assertStringNotContainsString(self::NAME, $html);

        // Eine Seite aus dem Cache schickt nichts oder „undefined".
        foreach ([[], ['calendar_name' => '1'], ['calendar_name' => 'undefined']] as $value) {
            $this->assertStringContainsString(self::NAME, $this->respond($request + $value), (string) json_encode($value));
        }
    }

    /** @param array<string, string> $request */
    private function respond(array $request): string
    {
        $_GET = $request + ['layout' => 'list'];
        try {
            (new EventsEndpoint())->handle();
        } catch (CtpTestJsonResponse $response) {
            $this->assertTrue($response->success);

            return $response->data['html'];
        }
        $this->fail('Keine Antwort');
    }

    public function testTheBlockPassesTheValueOn(): void
    {
        $block = new EventListBlock();

        $this->assertStringContainsString(self::NAME, $block->render(['click' => 'none']));
        $this->assertStringContainsString(self::NAME, $block->render(['click' => 'none', 'calendarName' => true]));
        $this->assertStringNotContainsString(self::NAME, $block->render(['click' => 'none', 'calendarName' => false]));
    }
}

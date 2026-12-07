<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Sync\SyncEngine;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Wie der Abgleich die Feed-Titel auf die Zeilen legt (SyncEngine::withServiceTitles()).
 */
final class SyncEngineServiceTitlesTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_install_wpdb();
        ctp_test_reset_http();
        ctp_test_set_option('ctp_settings', ['instance' => 'example']);
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        unset($GLOBALS['wpdb']);
    }

    public function testSwitchedOffMakesNoRequestAndKeepsTheBaseTitle(): void
    {
        $rows = $this->withServiceTitles([$this->row('u-1')], [7 => 'abc123'], false);

        $this->assertSame([], ctp_test_http_calls());
        $this->assertSame('Gottesdienst', $rows[0]['title']);
        $this->assertSame('Gottesdienst', $rows[0]['base_title']);
        $this->assertArrayNotHasKey('ical_uid', $rows[0]);
    }

    public function testOneRequestPerCalendarAndTheMatchingUidWins(): void
    {
        ctp_test_queue_raw_http(
            "BEGIN:VEVENT\nUID:u-1\nSUMMARY:Gottesdienst mit Max Muster\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nUID:u-2\nSUMMARY:Gottesdienst\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nUID:u-3\nSUMMARY:Ganz anderer Titel\nEND:VEVENT\n"
        );

        $rows = $this->withServiceTitles(
            [$this->row('u-1'), $this->row('u-2'), $this->row('u-3'), $this->row('u-4'), $this->row('')],
            [7 => 'abc123'],
            true
        );

        $this->assertCount(1, ctp_test_http_calls());
        $this->assertSame(
            ['Gottesdienst mit Max Muster', 'Gottesdienst', 'Gottesdienst', 'Gottesdienst', 'Gottesdienst'],
            array_column($rows, 'title')
        );
        $this->assertSame(array_fill(0, 5, 'Gottesdienst'), array_column($rows, 'base_title'));
    }

    public function testAFailedFeedKeepsTheBaseTitlesAndTheRunGoesOn(): void
    {
        ctp_test_queue_raw_http('', 500);

        $rows = $this->withServiceTitles([$this->row('u-1')], [7 => 'abc123'], true);

        $this->assertSame('Gottesdienst', $rows[0]['title']);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, string>               $feedKeys
     */
    private function withServiceTitles(array $rows, array $feedKeys, bool $enabled): array
    {
        $method = new ReflectionMethod(SyncEngine::class, 'withServiceTitles');

        return $method->invoke(null, $rows, $feedKeys, $enabled);
    }

    private function row(string $uid): array
    {
        return ['ct_calendar_id' => 7, 'title' => 'Gottesdienst', 'base_title' => 'Gottesdienst', 'ical_uid' => $uid];
    }
}

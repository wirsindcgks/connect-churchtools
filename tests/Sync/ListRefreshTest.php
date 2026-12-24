<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Sync\CalendarList;
use ChurchToolsPlugin\Sync\ResourceList;
use ChurchToolsPlugin\Sync\TagList;
use PHPUnit\Framework\TestCase;

/**
 * Waehrend ein Abruf laeuft, kann jemand Einstellungen speichern. Die Listen
 * lesen sie deshalb erst danach und am Objekt-Cache vorbei - sonst schriebe
 * das Zurueckschreiben den alten Stand darueber.
 */
final class ListRefreshTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
    }

    public function testCalendarsKeepASettingSavedDuringTheRequest(): void
    {
        $this->saveDuringRequest('calendars', [1 => ['name' => 'Alt', 'enabled' => false, 'color' => '#000000']]);
        ctp_test_queue_http([['id' => 1, 'name' => 'Neu', 'color' => '#ffffff']]);

        CalendarList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSavedDuringRequestSurvived('calendars', 1);
    }

    public function testRoomsKeepASettingSavedDuringTheRequest(): void
    {
        $this->saveDuringRequest('resources', [1 => ['name' => 'Alt', 'enabled' => false, 'sort_key' => 1]]);
        ctp_test_queue_http(['resourceTypes' => [], 'resources' => [['id' => 1, 'name' => 'Neu']]]);

        ResourceList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSavedDuringRequestSurvived('resources', 1);
    }

    public function testTagsKeepASettingSavedDuringTheRequest(): void
    {
        $this->saveDuringRequest('tags', [1 => ['name' => 'Alt', 'color' => 'blue', 'enabled' => false]]);
        ctp_test_queue_http([['id' => 1, 'name' => 'Neu', 'color' => 'blue']]);

        TagList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSavedDuringRequestSurvived('tags', 1);
    }

    /**
     * Dieser Prozess hat die alten Einstellungen schon im Cache; waehrend des
     * Abrufs hakt ein anderer Request den Eintrag an und aendert die Instanz.
     */
    private function saveDuringRequest(string $list, array $entries): void
    {
        $old = ['instance' => 'alt', $list => $entries];
        ctp_test_set_option('ctp_settings', $old);
        ctp_test_cache_option('alloptions', ['ctp_settings' => $old]);

        $GLOBALS['ctp_test_during_http'] = static function () use ($list, $entries): void {
            $entries[1]['enabled'] = true;
            ctp_test_set_option('ctp_settings', ['instance' => 'neu', $list => $entries]);
        };
    }

    private function assertSavedDuringRequestSurvived(string $list, int $id): void
    {
        $stored = $GLOBALS['ctp_test_options']['ctp_settings'];

        $this->assertSame('neu', $stored['instance']);
        $this->assertTrue($stored[$list][$id]['enabled']);
        $this->assertSame('Neu', $stored[$list][$id]['name']);
    }
}

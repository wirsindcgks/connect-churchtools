<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Security\Crypto;
use ChurchToolsPlugin\Sync\SyncEngine;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

/**
 * Ein ganzer Lauf gegen die Datenbank im Speicher: Lehnt sie Zeilen ab, darf
 * der Abgleich nicht Erfolg melden und nichts Bestehendes verlieren.
 */
final class SaveFailureTest extends TestCase
{
    private SqliteWpdb $wpdb;

    private int $announced = 0;

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        ctp_test_reset_hooks();
        ctp_test_reset_transients();
        ctp_test_set_current_time('2026-12-23 08:00:00');

        $this->wpdb = ctp_test_install_wpdb();
        $this->wpdb->addOccurrenceKey();
        $this->announced = 0;
        add_action('ctp_synced', function (): void {
            $this->announced++;
        });

        ctp_test_set_option('ctp_settings', [
            'instance' => 'musterkirche',
            'api_key' => Crypto::encrypt('token'),
            'calendars' => [1 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '#123456']],
        ]);
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        ctp_test_reset_hooks();
        ctp_test_reset_transients();
    }

    public function testAGoodRunStoresEverythingAndReportsNoError(): void
    {
        $this->sync(['Gottesdienst', 'Konzert']);

        $this->assertSame(['Gottesdienst', 'Konzert'], $this->titles());
        $this->assertNull(SyncEngine::getLastError());
        $this->assertNotFalse(get_option('ctp_last_sync', false));
        $this->assertSame(1, $this->announced);
    }

    public function testARejectedRowIsReportedAndKeepsItsOldState(): void
    {
        $this->sync(['Gottesdienst', 'Konzert']);
        $lastSync = get_option('ctp_last_sync');
        $cacheVersion = (int) get_option('ctp_events_cache_version');

        ctp_test_set_current_time('2026-12-23 09:00:00');
        $this->wpdb->rejectContaining = 'Konzert, neu';
        $this->sync(['Gottesdienst, neu', 'Konzert, neu']);

        $this->assertSame(['Gottesdienst, neu', 'Konzert'], $this->titles());
        $this->assertStringContainsString('1 von 2', (string) (SyncEngine::getLastError()['message'] ?? ''));
        $this->assertStringNotContainsString('Konzert', (string) SyncEngine::getLastError()['message']);
        $this->assertSame($lastSync, get_option('ctp_last_sync'));
        $this->assertSame($cacheVersion + 1, (int) get_option('ctp_events_cache_version'));
        $this->assertSame(2, $this->announced, 'Ein Termin ist neu gespeichert, Seiten-Caches muessen es erfahren.');

        // Der naechste gelungene Lauf raeumt die Meldung ab.
        $this->wpdb->rejectContaining = '';
        $this->sync(['Gottesdienst, neu', 'Konzert, neu']);
        $this->assertSame(['Gottesdienst, neu', 'Konzert, neu'], $this->titles());
        $this->assertNull(SyncEngine::getLastError());
    }

    public function testAMovedRowThatIsRejectedKeepsItsOldRowWhileOthersAreStillRemoved(): void
    {
        $this->sync(['Gottesdienst', 'Konzert', 'Abgesagt']);

        $this->wpdb->rejectContaining = 'Konzert';
        $this->sync(['Gottesdienst', 'Konzert'], '11');

        $this->assertSame(['Gottesdienst', 'Konzert'], $this->titles());
        $starts = $this->wpdb->get_col('SELECT start_date FROM wp_ctp_events ORDER BY ct_event_id');
        $this->assertStringContainsString('12:00:00', $starts[0]);
        $this->assertStringContainsString('10:00:00', $starts[1], 'Die alte Zeit bleibt, bis die neue gespeichert ist.');

        $this->wpdb->rejectContaining = '';
        $this->sync(['Gottesdienst', 'Konzert'], '11');
        $starts = $this->wpdb->get_col('SELECT start_date FROM wp_ctp_events ORDER BY ct_event_id');
        $this->assertCount(2, $starts);
        $this->assertStringContainsString('12:00:00', $starts[1]);
    }

    public function testTheMessageFitsTheAdminNotice(): void
    {
        $this->wpdb->rejectContaining = 'ctp_events';
        $this->sync(['Gottesdienst']);

        // SyncHealthNotice::shorten() schneidet bei 200 Zeichen ab.
        $this->assertLessThanOrEqual(200, mb_strlen((string) SyncEngine::getLastError()['message']));
    }

    public function testNothingIsAnnouncedWhenNoRowWasStored(): void
    {
        $this->wpdb->rejectContaining = 'ctp_events';
        $this->sync(['Gottesdienst']);

        $this->assertStringContainsString('1 von 1', (string) (SyncEngine::getLastError()['message'] ?? ''));
        $this->assertSame(0, $this->announced);
    }

    /** @param list<string> $titles */
    private function sync(array $titles, string $hour = '09'): void
    {
        ctp_test_reset_http();
        ctp_test_queue_http([['id' => 1, 'name' => 'Gottesdienst', 'color' => '#123456']]);
        ctp_test_queue_http(['resources' => [], 'resourceTypes' => []]);
        ctp_test_queue_http([]);
        ctp_test_queue_http(array_map(static fn (int $index, string $title): array => ['appointment' => [
            'base' => ['id' => 100 + $index, 'title' => $title, 'calendar' => ['id' => 1]],
            'calculated' => ['startDate' => '2027-01-1' . $index . 'T' . $hour . ':00:00Z', 'endDate' => '2027-01-1' . $index . 'T12:00:00Z'],
        ]], array_keys($titles), $titles));
        // Gemeindeanschrift: ohne sie laeuft der Abgleich weiter.
        ctp_test_queue_raw_http('{"message":"Forbidden"}', 403);

        SyncEngine::run();
    }

    /** @return list<string> */
    private function titles(): array
    {
        return $this->wpdb->get_col('SELECT title FROM wp_ctp_events ORDER BY ct_event_id');
    }
}

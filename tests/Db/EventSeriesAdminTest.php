<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

/**
 * Die Serienliste im Admin gruppiert nach dem Grundtitel: Mit „Dienste im
 * Termintitel" hat jedes Vorkommnis einen eigenen `title`.
 */
final class EventSeriesAdminTest extends TestCase
{
    private SqliteWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = ctp_test_install_wpdb();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
    }

    public function testOccurrencesWithDifferentTitlesStayOneSeries(): void
    {
        foreach ([['06', 'Max Muster'], ['13', 'Erika Beispiel'], ['20', 'Jo Test']] as [$day, $name]) {
            $this->seed(900, "2099-12-{$day} 10:00:00", "Gottesdienst mit {$name}", 'Gottesdienst');
        }

        $series = (new EventRepository())->findSeriesForAdmin(['scope' => 'upcoming'], 20, 0);

        $this->assertCount(1, $series);
        $this->assertSame(3, (int) $series[0]['occurrences']);
        $this->assertSame('Gottesdienst', $series[0]['title']);
    }

    public function testRowsWithoutBaseTitleKeepTheirTitle(): void
    {
        $this->seed(901, '2099-12-06 10:00:00', 'Altbestand', '');

        $series = (new EventRepository())->findSeriesForAdmin(['scope' => 'upcoming'], 20, 0);

        $this->assertCount(1, $series);
        $this->assertSame('Altbestand', $series[0]['title']);
    }

    private function seed(int $id, string $start, string $title, string $baseTitle): void
    {
        $this->wpdb->seedRow([
            'ct_event_id' => $id,
            'ct_calendar_id' => 1,
            'title' => $title,
            'base_title' => $baseTitle,
            'start_date' => $start,
            'end_date' => substr($start, 0, 11) . '12:00:00',
            'updated_at' => '2026-11-01 08:00:00',
        ]);
    }
}

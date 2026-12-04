<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\EventRepository;
use PHPUnit\Framework\TestCase;

/**
 * EventRepository::findInRange() (2.5, Monatsansicht) gegen SQLite im
 * Arbeitsspeicher: Termine, die den Bereich ueberschneiden, auch vergangene.
 */
final class EventRangeQueryTest extends TestCase
{
    private EventRepository $repository;

    protected function setUp(): void
    {
        ctp_test_set_current_time('2026-10-20 12:00:00');

        $wpdb = ctp_test_install_wpdb();
        $this->repository = new EventRepository();

        $wpdb->seedEvent(1, '2026-09-29 10:00:00', '2026-10-02 12:00:00', null, null, ['title' => 'Aus dem Vormonat']);
        $wpdb->seedEvent(1, '2026-10-05 19:00:00', '2026-10-05 21:00:00', null, null, ['title' => 'Vergangen', 'tag_ids' => ',4,']);
        $wpdb->seedEvent(2, '2026-10-25 19:00:00', '2026-10-25 21:00:00', null, null, ['title' => 'Kommend', 'tag_ids' => ',4,14,']);
        $wpdb->seedEvent(2, '2026-10-31 20:00:00', '2026-11-02 12:00:00', null, null, ['title' => 'In den Folgemonat']);
        $wpdb->seedEvent(1, '2026-11-01 00:00:00', '2026-11-01 02:00:00', null, null, ['title' => 'Erster November']);
        $wpdb->seedEvent(1, '2026-09-30 10:00:00', '2026-09-30 23:59:59', null, null, ['title' => 'Vor dem Monat']);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function titles(array $rows): array
    {
        return array_column($rows, 'title');
    }

    private function october(array $calendars = [], array $tags = []): array
    {
        return $this->titles($this->repository->findInRange($calendars, '2026-10-01 00:00:00', '2026-11-01 00:00:00', $tags));
    }

    /** Ueberschneidung statt Beginn im Bereich, und vergangene Termine bleiben drin. */
    public function testOverlappingEventsIncludingPastOnesAreReturnedInOrder(): void
    {
        $this->assertSame(['Aus dem Vormonat', 'Vergangen', 'Kommend', 'In den Folgemonat'], $this->october());
    }

    public function testRangeIsHalfOpen(): void
    {
        $this->assertNotContains('Erster November', $this->october());
        $this->assertNotContains('Vor dem Monat', $this->october());
    }

    public function testCalendarFilter(): void
    {
        $this->assertSame(['Kommend', 'In den Folgemonat'], $this->october([2]));
    }

    public function testTagFilterAndTheSentinel(): void
    {
        $this->assertSame(['Vergangen', 'Kommend'], $this->october([], [4]));
        $this->assertSame(['Kommend'], $this->october([], [14]));
        $this->assertSame([], $this->october([], [0]));
    }

    /** „›" der Monatsansicht: Hineinlaufen genuegt, Beginnen ist nicht noetig. */
    public function testAnEventRunningIntoTheNextMonthCounts(): void
    {
        // Kalender 2: nur „In den Folgemonat" (bis 2.11.) reicht ueber den 1.11.
        $this->assertTrue($this->repository->hasEventsEndingAfter([2], '2026-11-01 00:00:00'));
        $this->assertFalse($this->repository->hasEventsEndingAfter([2], '2026-11-03 00:00:00'));
        $this->assertFalse($this->repository->hasEventsEndingAfter([], '2026-11-01 00:00:00', [0]));
    }

    public function testAnEventEndingAtMidnightDoesNotReachTheNextMonth(): void
    {
        $wpdb = ctp_test_install_wpdb();
        $wpdb->seedEvent(1, '2026-10-31 20:00:00', '2026-11-01 00:00:00', null, null, ['title' => 'Bis Mitternacht']);

        $this->assertFalse($this->repository->hasEventsEndingAfter([], '2026-11-01 00:00:00'));
    }
}

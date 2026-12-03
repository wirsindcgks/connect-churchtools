<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

/**
 * Der Tag-Filter (2.3) in den Abfragen hinter Liste, Paging, Suche und
 * Werkzeugleiste. Laeuft gegen SQLite im Arbeitsspeicher (siehe SqliteWpdb).
 */
final class EventTagQueryTest extends TestCase
{
    private SqliteWpdb $wpdb;

    private EventRepository $repository;

    protected function setUp(): void
    {
        ctp_test_set_current_time('2026-08-18 12:00:00');

        $this->wpdb = ctp_test_install_wpdb();
        $this->repository = new EventRepository();

        $this->wpdb->seedEvent(1, '2026-09-01 19:00:00', '2026-09-01 21:00:00', null, null, ['title' => 'Freizeit', 'tag_ids' => ',4,']);
        $this->wpdb->seedEvent(1, '2026-09-02 19:00:00', '2026-09-02 21:00:00', null, null, ['title' => 'Kinder', 'tag_ids' => ',14,']);
        $this->wpdb->seedEvent(2, '2026-09-03 19:00:00', '2026-09-03 21:00:00', null, null, ['title' => 'Beides', 'tag_ids' => ',4,14,']);
        $this->wpdb->seedEvent(2, '2026-09-04 19:00:00', '2026-09-04 21:00:00', null, null, ['title' => 'Ohne']);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function titles(array $rows): array
    {
        return array_column($rows, 'title');
    }

    /**
     * '%,4,%' trifft die 4, nicht die 14 - und ohne Tags gibt es keinen Filter.
     */
    public function testTagFilterMatchesExactIds(): void
    {
        $this->assertSame(['Freizeit', 'Beides'], $this->titles($this->repository->findInWindow([], null, null, 0, 0, '', [4])));
        $this->assertSame(['Freizeit', 'Kinder', 'Beides', 'Ohne'], $this->titles($this->repository->findInWindow([], null, null, 0, 0, '', [])));
    }

    /** Mehrere Tags heissen „mindestens einer davon". */
    public function testSeveralTagsMeanAnyOfThem(): void
    {
        $this->assertSame(['Freizeit', 'Kinder', 'Beides'], $this->titles($this->repository->findInWindow([], null, null, 0, 0, '', [4, 14])));
    }

    /** [0] ist „nichts trifft", nicht „alle". */
    public function testTheSentinelMatchesNothing(): void
    {
        $this->assertSame([], $this->repository->findInWindow([], null, null, 0, 0, '', [0]));
    }

    /** Tag, Kalender und Suchwort gelten zusammen, die Platzhalter stehen richtig. */
    public function testTagsCombineWithCalendarsAndSearch(): void
    {
        $this->assertSame(['Beides'], $this->titles($this->repository->findInWindow([2], null, null, 0, 0, '', [4])));
        $this->assertSame(['Beides'], $this->titles($this->repository->findInWindow([1, 2], '2026-09-02 00:00:00', null, 0, 0, 'beid', [14])));
    }

    public function testHasEventsFromRespectsTags(): void
    {
        $this->assertTrue($this->repository->hasEventsFrom([], '2026-09-03 00:00:00', [4]));
        $this->assertFalse($this->repository->hasEventsFrom([], '2026-09-04 00:00:00', [4]));
    }

    public function testCalendarsWithUpcomingRespectsTags(): void
    {
        $this->wpdb->seedEvent(3, '2026-09-05 19:00:00', '2026-09-05 21:00:00', null, null, ['title' => 'Nur drei', 'tag_ids' => ',21,']);

        $this->assertSame([3], $this->repository->calendarIdsWithUpcoming([], [21]));
        $this->assertEqualsCanonicalizing([1, 2], $this->repository->calendarIdsWithUpcoming([], [14]));
        $this->assertSame([], $this->repository->calendarIdsWithUpcoming([], [99]));
    }

    /** Die Tags, die Filter und Eventfinder anbieten duerfen. */
    public function testTagIdsWithUpcoming(): void
    {
        $this->assertEqualsCanonicalizing([4, 14], $this->repository->tagIdsWithUpcoming());
        $this->assertSame([14], $this->repository->tagIdsWithUpcoming([1], [14]));
        $this->assertEqualsCanonicalizing([4, 14], $this->repository->tagIdsWithUpcoming([2]));
    }

    public function testPastEventsOfferNoTags(): void
    {
        ctp_test_set_current_time('2026-10-01 12:00:00');

        $this->assertSame([], $this->repository->tagIdsWithUpcoming());
    }
}

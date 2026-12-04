<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Deckt EventRepository::deleteOrphans() ab - insbesondere die Untergrenze:
 * Ein Termin, der vor heute begann und noch laeuft, kommt von ChurchTools mit
 * seinem echten Beginn zurueck und muss beim Loeschen dort entfernt werden,
 * sonst bleibt er nach dem Loeschen in ChurchTools auf der Website stehen.
 *
 * Laeuft gegen SQLite (siehe SqliteWpdb), jetzt ist 2026-12-04 12:00.
 */
final class EventOrphanCleanupTest extends TestCase
{
    private SqliteWpdb $wpdb;

    private EventRepository $repository;

    private DateTimeImmutable $from;

    protected function setUp(): void
    {
        ctp_test_set_current_time('2026-12-04 12:00:00');
        ctp_test_reset_deleted_attachments();

        $this->wpdb = ctp_test_install_wpdb();
        $this->repository = new EventRepository();
        $this->from = new DateTimeImmutable('2026-12-04 00:00:00');
    }

    public function testDeletesARunningTimedEventThatWasNotKept(): void
    {
        $this->wpdb->seedEvent(1, '2026-12-03 20:00:00', '2026-12-05 10:00:00', null, 10);

        $deleted = $this->repository->deleteOrphans([1], $this->from, ['99:2026-12-10 19:00:00']);

        $this->assertSame(1, $deleted);
        $this->assertSame(0, $this->wpdb->countRows());
    }

    public function testKeepsARunningEventThatCameBack(): void
    {
        $this->wpdb->seedEvent(1, '2026-12-03 20:00:00', '2026-12-05 10:00:00', null, 10);

        $deleted = $this->repository->deleteOrphans([1], $this->from, ['10:2026-12-03 20:00:00']);

        $this->assertSame(0, $deleted);
        $this->assertSame(1, $this->wpdb->countRows());
    }

    public function testDeletesARunningAllDayEventThatWasNotKept(): void
    {
        $this->wpdb->seedEvent(1, '2026-12-03 00:00:00', '2026-12-05 23:59:59', null, 11);

        $deleted = $this->repository->deleteOrphans([1], $this->from, ['99:2026-12-10 19:00:00']);

        $this->assertSame(1, $deleted);
    }

    /** Vorbei ist Sache der Aufbewahrung (deleteOlderThan()), nicht dieser Methode. */
    public function testKeepsAnEventThatBeganYesterdayAndIsOver(): void
    {
        $this->wpdb->seedEvent(1, '2026-12-03 20:00:00', '2026-12-04 04:00:00', null, 12);

        $deleted = $this->repository->deleteOrphans([1], $this->from, ['99:2026-12-10 19:00:00']);

        $this->assertSame(0, $deleted);
        $this->assertSame(1, $this->wpdb->countRows());
    }

    public function testDeletesAFutureEventThatWasNotKept(): void
    {
        $this->wpdb->seedEvent(1, '2026-12-20 19:00:00', '2026-12-20 21:00:00', null, 13);

        $deleted = $this->repository->deleteOrphans([1], $this->from, ['99:2026-12-10 19:00:00']);

        $this->assertSame(1, $deleted);
    }

    public function testLeavesOtherCalendarsAlone(): void
    {
        $this->wpdb->seedEvent(2, '2026-12-03 20:00:00', '2026-12-05 10:00:00', null, 14);
        $this->wpdb->seedEvent(2, '2026-12-20 19:00:00', '2026-12-20 21:00:00', null, 15);

        $deleted = $this->repository->deleteOrphans([1], $this->from, ['99:2026-12-10 19:00:00']);

        $this->assertSame(0, $deleted);
        $this->assertSame(2, $this->wpdb->countRows());
    }

    public function testEmptyKeepListDeletesRunningAndFutureButNotPast(): void
    {
        $this->wpdb->seedEvent(1, '2026-12-03 20:00:00', '2026-12-05 10:00:00', null, 16);
        $this->wpdb->seedEvent(1, '2026-12-20 19:00:00', '2026-12-20 21:00:00', null, 17);
        $this->wpdb->seedEvent(1, '2026-11-01 19:00:00', '2026-11-01 21:00:00', null, 18);

        $deleted = $this->repository->deleteOrphans([1], $this->from, []);

        $this->assertSame(2, $deleted);
        $this->assertSame(1, $this->wpdb->countRows());
    }

    /**
     * Die neue Untergrenze laeuft auch durch seriesAttachmentsWhere(): Geht die
     * letzte Zeile einer Serie, die gerade laeuft, geht ihr Bild mit; bleibt
     * eine kommende Zeile derselben Serie, bleibt es.
     */
    public function testDeletesTheImageWithTheLastRunningRowOfASeries(): void
    {
        $this->wpdb->seedEvent(1, '2026-12-03 20:00:00', '2026-12-05 10:00:00', 501, 20);
        $this->wpdb->seedEvent(1, '2026-12-03 20:00:00', '2026-12-05 10:00:00', 502, 21);
        $this->wpdb->seedEvent(1, '2026-12-10 20:00:00', '2026-12-12 10:00:00', 502, 21);

        $this->repository->deleteOrphans([1], $this->from, ['21:2026-12-10 20:00:00']);

        $this->assertSame(1, $this->wpdb->countRows());
        $this->assertSame([501], ctp_test_deleted_attachments());
    }
}

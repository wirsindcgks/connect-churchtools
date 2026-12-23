<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\EventPager;
use ChurchToolsPlugin\Sync\TagList;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

/**
 * Das Nachladen hinter „Weitere Termine laden": Fenster, Portionen und das
 * Ueberspringen leerer Monate, gegen eine ausgefuehrte Abfrage (SqliteWpdb).
 * Die Uhr steht auf dem 18.08.2026, bei zwei Monaten je Fenster reicht
 * Seite 0 also bis zum 01.10.2026.
 */
final class EventPagerTest extends TestCase
{
    private SqliteWpdb $db;

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_transients();
        ctp_test_set_current_time('2026-08-18 12:00:00');
        $this->db = ctp_test_install_wpdb();
    }

    private function seed(int $id, string $day, int $calendarId = 1, array $tagIds = []): void
    {
        $this->db->seedEvent(
            $calendarId,
            $day . ' 19:00:00',
            $day . ' 21:00:00',
            null,
            $id,
            ['tag_ids' => TagList::encodeIds($tagIds)]
        );
    }

    /** @return int[] */
    private static function ids(array $result): array
    {
        return array_map(static fn (array $event): int => (int) $event['ct_event_id'], $result['events']);
    }

    /**
     * Folgt dem Cursor bis zum Ende, wie der Knopf es tut.
     *
     * @return int[]
     */
    private static function walk(int $limit, array $calendarIds = [], array $tagIds = []): array
    {
        $seen = [];
        $page = 0;
        $offset = 0;

        for ($step = 0; $step < 20; $step++) {
            $result = EventPager::load($calendarIds, $page, 2, $limit, $offset, $tagIds);
            $seen = array_merge($seen, self::ids($result));

            if ($result['next_page'] === null) {
                return $seen;
            }

            $page = $result['next_page'];
            $offset = $result['next_offset'];
        }

        self::fail('The cursor never reached the end of the list.');
    }

    public function testWindowFollowsWindow(): void
    {
        $this->seed(1, '2026-08-20');
        $this->seed(2, '2026-09-30');
        $this->seed(3, '2026-10-01');
        $this->seed(4, '2026-11-30');
        $this->seed(5, '2026-12-01');

        $first = EventPager::load([], 0, 2, 0);
        $second = EventPager::load([], 1, 2, 0);
        $third = EventPager::load([], 2, 2, 0);

        $this->assertSame([1, 2], self::ids($first));
        $this->assertSame([0, 1, 0], [$first['page'], $first['next_page'], $first['next_offset']]);
        $this->assertSame([3, 4], self::ids($second));
        $this->assertSame(2, $second['next_page']);
        $this->assertSame([5], self::ids($third));
        $this->assertNull($third['next_page']);
    }

    public function testEmptyWindowsAreSkipped(): void
    {
        $this->seed(1, '2027-03-10');

        $result = EventPager::load([], 0, 2, 0);

        $this->assertSame([1], self::ids($result));
        $this->assertSame(3, $result['page']);
        $this->assertNull($result['next_page']);
    }

    public function testLimitSmallerThanTheWindowLosesAndRepeatsNothing(): void
    {
        foreach (range(1, 5) as $id) {
            $this->seed($id, '2026-09-0' . $id);
        }
        $this->seed(6, '2026-10-05');

        $first = EventPager::load([], 0, 2, 2);

        $this->assertSame([0, 0, 2], [$first['page'], $first['next_page'], $first['next_offset']]);
        $this->assertSame([1, 2, 3, 4, 5, 6], self::walk(2));
    }

    public function testFullLastPortionMovesOnToTheNextWindowFromItsStart(): void
    {
        foreach (range(1, 4) as $id) {
            $this->seed($id, '2026-09-0' . $id);
        }
        $this->seed(5, '2026-10-05');
        $this->seed(6, '2026-10-06');

        $second = EventPager::load([], 0, 2, 2, 2);
        $third = EventPager::load([], 0, 2, 2, 4);

        $this->assertSame([3, 4], self::ids($second));
        $this->assertSame([0, 4], [$second['next_page'], $second['next_offset']]);
        $this->assertSame([5, 6], self::ids($third));
        $this->assertSame([1, 1, 2], [$third['page'], $third['next_page'], $third['next_offset']]);
        $this->assertSame([1, 2, 3, 4, 5, 6], self::walk(2));
    }

    public function testFullLastPortionAtTheVeryEndEndsTheList(): void
    {
        $this->seed(1, '2026-09-01');
        $this->seed(2, '2026-09-02');

        $after = EventPager::load([], 0, 2, 2, 2);

        $this->assertSame([], $after['events']);
        $this->assertNull($after['next_page']);
        $this->assertSame([1, 2], self::walk(2));
    }

    public function testNothingUpcomingEndsTheListAtOnce(): void
    {
        $this->seed(1, '2026-08-01');

        $this->assertSame(
            ['events' => [], 'page' => 0, 'next_page' => null, 'next_offset' => 0],
            EventPager::load([], 0, 2, 0)
        );
    }

    public function testSkippingStopsAfterTheBudgetAndResumesThere(): void
    {
        // 20 Monate entfernt, ein Monat je Fenster: hinter den 13 Fenstern
        // einer Anfrage (0 bis 12).
        $this->seed(1, '2028-04-10');

        $first = EventPager::load([], 0, 1, 0);

        $this->assertSame([], $first['events']);
        $this->assertSame([13, 13, 0], [$first['page'], $first['next_page'], $first['next_offset']]);

        $second = EventPager::load([], $first['next_page'], 1, 0);

        $this->assertSame([1], self::ids($second));
        $this->assertSame(20, $second['page']);
        $this->assertNull($second['next_page']);
    }

    public function testCalendarFilterAppliesToWindowsAndToTheEndOfTheList(): void
    {
        $this->seed(1, '2026-09-01', 1);
        $this->seed(2, '2026-09-02', 2);
        $this->seed(3, '2026-10-01', 1);
        $this->seed(4, '2027-02-01', 2);

        $first = EventPager::load([1], 0, 2, 0);

        $this->assertSame([1], self::ids($first));
        $this->assertSame(1, $first['next_page']);
        $this->assertSame([1, 3], self::walk(0, [1]));
        $this->assertNull(EventPager::load([1], 1, 2, 0)['next_page']);
    }

    public function testTagFilterAppliesToWindowsAndToTheEndOfTheList(): void
    {
        $this->seed(1, '2026-09-01', 1, [4]);
        $this->seed(2, '2026-09-02', 1, [5]);
        $this->seed(3, '2027-01-10', 1, [4, 5]);
        $this->seed(4, '2027-05-01', 1, [5]);

        $this->assertSame([1, 3], self::walk(0, [], [4]));
        $this->assertNull(EventPager::load([], 2, 2, 0, 0, [4])['next_page']);
    }
}

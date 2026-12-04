<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\MonthGrid;
use PHPUnit\Framework\TestCase;

final class MonthGridTest extends TestCase
{
    private const NOW = '2026-10-14 12:00:00';

    /** @return array<string, mixed> */
    private function event(string $title, string $start, string $end, bool $allDay = false): array
    {
        return ['title' => $title, 'start_date' => $start, 'end_date' => $end, 'all_day' => $allDay ? 1 : 0];
    }

    /** @return array<string, array<string, mixed>> Tage nach Datum */
    private function days(array $grid): array
    {
        $days = [];
        foreach ($grid['weeks'] as $week) {
            foreach ($week as $day) {
                $days[$day['date']] = $day;
            }
        }

        return $days;
    }

    /** @return string[] Titel eines Tages */
    private function titles(array $day): array
    {
        return array_map(static fn (array $entry): string => $entry['event']['title'], $day['events']);
    }

    public function testWeekStartsOnMonday(): void
    {
        // 1. Oktober 2026 ist ein Donnerstag.
        $grid = MonthGrid::build('2026-10', [], 1, self::NOW);

        $this->assertSame('2026-10', $grid['key']);
        $this->assertSame('2026-09-28', $grid['weeks'][0][0]['date']);
        $this->assertSame(1, $grid['weeks'][0][0]['weekday']);
        $this->assertSame('2026-11-01', $grid['weeks'][4][6]['date']);
        $this->assertCount(5, $grid['weeks']);
        foreach ($grid['weeks'] as $week) {
            $this->assertCount(7, $week);
        }
    }

    public function testWeekStartsOnSunday(): void
    {
        $grid = MonthGrid::build('2026-10', [], 0, self::NOW);

        $this->assertSame('2026-09-27', $grid['weeks'][0][0]['date']);
        $this->assertSame(0, $grid['weeks'][0][0]['weekday']);
        $this->assertSame('2026-10-31', $grid['weeks'][4][6]['date']);
    }

    public function testInvalidStartOfWeekFallsBackToMonday(): void
    {
        $this->assertSame(MonthGrid::build('2026-10', [], 1, self::NOW), MonthGrid::build('2026-10', [], 9, self::NOW));
    }

    public function testMonthStartingOnMondayHasNoEmptyLeadingWeek(): void
    {
        // 1. Juni 2026 ist ein Montag, der 30. ein Dienstag.
        $grid = MonthGrid::build('2026-06', [], 1, self::NOW);

        $this->assertSame('2026-06-01', $grid['weeks'][0][0]['date']);
        $this->assertTrue($grid['weeks'][0][0]['in_month']);
        $this->assertSame('2026-07-05', $grid['weeks'][4][6]['date']);
    }

    public function testFebruaryOfALeapYear(): void
    {
        // 1. Februar 2028 ist ein Dienstag, der 29. ebenfalls.
        $days = $this->days(MonthGrid::build('2028-02', [], 1, self::NOW));

        $this->assertTrue($days['2028-02-29']['in_month']);
        $this->assertFalse($days['2028-03-01']['in_month']);
        $this->assertSame('2028-01-31', array_key_first($days));
    }

    public function testMonthCanNeedSixWeeks(): void
    {
        // 1. August 2026 ist ein Samstag: Mo-Start braucht sechs Wochen.
        $grid = MonthGrid::build('2026-08', [], 1, self::NOW);

        $this->assertCount(6, $grid['weeks']);
        $this->assertSame('2026-07-27', $grid['weeks'][0][0]['date']);
        $this->assertSame('2026-09-06', $grid['weeks'][5][6]['date']);
    }

    public function testFebruaryCanFitFourWeeks(): void
    {
        // 1. Februar 2027 ist ein Montag, 28 Tage.
        $this->assertCount(4, MonthGrid::build('2027-02', [], 1, self::NOW)['weeks']);
    }

    public function testInMonthFlagMarksOnlyDaysOfTheMonth(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [], 1, self::NOW));

        $this->assertFalse($days['2026-09-30']['in_month']);
        $this->assertTrue($days['2026-10-01']['in_month']);
        $this->assertTrue($days['2026-10-31']['in_month']);
        $this->assertFalse($days['2026-11-01']['in_month']);
        $this->assertSame(1, $days['2026-10-01']['day']);
    }

    public function testTodayAndPastCompareOnlyTheDate(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [], 1, '2026-10-14 23:59:59'));

        $this->assertTrue($days['2026-10-14']['is_today']);
        $this->assertFalse($days['2026-10-14']['is_past']);
        $this->assertTrue($days['2026-10-13']['is_past']);
        $this->assertFalse($days['2026-10-13']['is_today']);
        $this->assertFalse($days['2026-10-15']['is_past']);
        $this->assertTrue($days['2026-09-30']['is_past']);
    }

    public function testAllDayEventIncludesTheEndDayAndIgnoresTheTime(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Freizeit', '2026-10-16 02:00:00', '2026-10-18 02:00:00', true),
        ], 1, self::NOW));

        $this->assertSame([], $days['2026-10-15']['events']);
        $this->assertSame(['Freizeit'], $this->titles($days['2026-10-16']));
        $this->assertSame(['Freizeit'], $this->titles($days['2026-10-17']));
        $this->assertSame(['Freizeit'], $this->titles($days['2026-10-18']));
        $this->assertSame([], $days['2026-10-19']['events']);
        $this->assertFalse($days['2026-10-16']['events'][0]['continued']);
        $this->assertTrue($days['2026-10-17']['events'][0]['continued']);
        $this->assertTrue($days['2026-10-18']['events'][0]['continued']);
    }

    public function testTimedMultiDayEventCoversThreeDays(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Wochenende', '2026-10-16 18:00:00', '2026-10-18 14:00:00'),
        ], 1, self::NOW));

        $this->assertSame(['Wochenende'], $this->titles($days['2026-10-16']));
        $this->assertSame(['Wochenende'], $this->titles($days['2026-10-17']));
        $this->assertSame(['Wochenende'], $this->titles($days['2026-10-18']));
        $this->assertSame([], $days['2026-10-19']['events']);
    }

    public function testEventEndingAtMidnightDoesNotCountTheEndDay(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Nachtwache', '2026-10-16 20:00:00', '2026-10-17 00:00:00'),
        ], 1, self::NOW));

        $this->assertSame(['Nachtwache'], $this->titles($days['2026-10-16']));
        $this->assertSame([], $days['2026-10-17']['events']);
    }

    public function testEndBeforeStartOrEmptyEndCountsOnlyTheStartDay(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Rueckwaerts', '2026-10-16 20:00:00', '2026-10-14 10:00:00'),
            $this->event('Ohne Ende', '2026-10-20 10:00:00', ''),
        ], 1, self::NOW));

        $this->assertSame(['Rueckwaerts'], $this->titles($days['2026-10-16']));
        $this->assertSame([], $days['2026-10-14']['events']);
        $this->assertSame(['Ohne Ende'], $this->titles($days['2026-10-20']));
        $this->assertSame([], $days['2026-10-21']['events']);
    }

    public function testEventStartingInThePreviousMonthContinuesFromTheFirst(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Lager', '2026-09-29 10:00:00', '2026-10-02 12:00:00'),
        ], 1, self::NOW));

        $this->assertSame([], $days['2026-09-29']['events']);
        $this->assertSame([], $days['2026-09-30']['events']);
        $this->assertTrue($days['2026-10-01']['events'][0]['continued']);
        $this->assertTrue($days['2026-10-02']['events'][0]['continued']);
        $this->assertSame([], $days['2026-10-03']['events']);
    }

    public function testEventEndingInTheNextMonthStopsAtTheLastDay(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Reise', '2026-10-30 10:00:00', '2026-11-02 12:00:00'),
        ], 1, self::NOW));

        $this->assertFalse($days['2026-10-30']['events'][0]['continued']);
        $this->assertTrue($days['2026-10-31']['events'][0]['continued']);
        $this->assertSame([], $days['2026-11-01']['events']);
    }

    public function testEntriesKeepTheOriginalRow(): void
    {
        $row = $this->event('Original', '2026-10-16 10:00:00', '2026-10-16 11:00:00') + ['id' => 7];
        $days = $this->days(MonthGrid::build('2026-10', [$row], 1, self::NOW));

        $this->assertSame($row, $days['2026-10-16']['events'][0]['event']);
    }

    public function testDayOrderPutsAllDayAndContinuedFirstThenByTimeAndStable(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Abend', '2026-10-17 19:30:00', '2026-10-17 21:00:00'),
            $this->event('Frueh', '2026-10-17 08:00:00', '2026-10-17 09:00:00'),
            $this->event('Fortsetzung', '2026-10-16 22:00:00', '2026-10-17 10:00:00'),
            $this->event('Ganztags', '2026-10-17 02:00:00', '2026-10-17 02:00:00', true),
            $this->event('Frueh zwei', '2026-10-17 08:00:00', '2026-10-17 08:30:00'),
        ], 1, self::NOW));

        $this->assertSame(
            ['Fortsetzung', 'Ganztags', 'Frueh', 'Frueh zwei', 'Abend'],
            $this->titles($days['2026-10-17'])
        );
    }

    public function testOutsideDaysNeverCarryEvents(): void
    {
        $days = $this->days(MonthGrid::build('2026-10', [
            $this->event('Randtag', '2026-09-30 10:00:00', '2026-09-30 11:00:00'),
        ], 1, self::NOW));

        $this->assertSame([], $days['2026-09-30']['events']);
    }

    public function testClampMonthKey(): void
    {
        $this->assertSame('2026-10', MonthGrid::clampMonthKey(null, self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('', self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('unsinn', self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('2026-1', self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('2026-12-01', self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('2026-13', self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('2026-00', self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('2026-09', self::NOW));
        $this->assertSame('2026-10', MonthGrid::clampMonthKey('2026-10', self::NOW));
        $this->assertSame('2027-03', MonthGrid::clampMonthKey('2027-03', self::NOW));
        $this->assertSame('2028-10', MonthGrid::clampMonthKey('2028-10', self::NOW));
        $this->assertSame('2028-10', MonthGrid::clampMonthKey('2028-11', self::NOW));
        $this->assertSame('2028-10', MonthGrid::clampMonthKey('2031-01', self::NOW));
    }

    public function testClampMonthKeyAtTheEndOfAMonthDoesNotSkip(): void
    {
        $this->assertSame('2028-03', MonthGrid::clampMonthKey('2099-01', '2026-03-31 10:00:00'));
    }

    public function testRangeFor(): void
    {
        $this->assertSame(
            ['from' => '2026-10-01 00:00:00', 'before' => '2026-11-01 00:00:00'],
            MonthGrid::rangeFor('2026-10')
        );
        $this->assertSame(
            ['from' => '2026-12-01 00:00:00', 'before' => '2027-01-01 00:00:00'],
            MonthGrid::rangeFor('2026-12')
        );
        $this->assertSame('2028-03-01 00:00:00', MonthGrid::rangeFor('2028-02')['before']);
    }
}

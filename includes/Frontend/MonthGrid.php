<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use DateTimeImmutable;

/**
 * Das Raster der Monatsansicht (seit 2.5): aus einem Monat und den Terminen,
 * die ihn beruehren, die vollen Wochen mit den Terminen je Tag.
 *
 * Rein, ohne WordPress-Funktionen: Der Monat, der Wochenbeginn und „jetzt"
 * kommen als Parameter (wie bei EventWindow), damit Tests ohne Uhr auskommen.
 * Alle Zeiten sind Site-Zeit (`Y-m-d H:i:s`), wie sie in der Tabelle stehen.
 */
final class MonthGrid
{
    /** Wie weit die Ansicht in die Zukunft blaettern darf (Monate). */
    public const MAX_MONTHS_AHEAD = 24;

    /**
     * Der angezeigte Monat (`Y-m`) aus einer Eingabe: ungueltig, vor dem
     * laufenden Monat oder mehr als MAX_MONTHS_AHEAD danach heisst jeweils
     * laufender Monat bzw. dessen aeusserste Grenze.
     */
    public static function clampMonthKey(?string $raw, string $now): string
    {
        $current = substr($now, 0, 7);

        if ($raw === null || preg_match('/^(\d{4})-(\d{2})$/', $raw, $match) !== 1) {
            return $current;
        }

        $month = (int) $match[2];
        if ($month < 1 || $month > 12) {
            return $current;
        }

        if ($raw < $current) {
            return $current;
        }

        $last = (new DateTimeImmutable($current . '-01'))->modify('+' . self::MAX_MONTHS_AHEAD . ' months')->format('Y-m');

        return $raw > $last ? $last : $raw;
    }

    /**
     * Der halboffene Bereich des Monats fuer EventRepository::findInRange().
     * Immer ab dem Ersten gerechnet - „31. + 1 Monat" springt sonst einen
     * Monat zu weit.
     *
     * @return array{from: string, before: string}
     */
    public static function rangeFor(string $monthKey): array
    {
        $first = new DateTimeImmutable($monthKey . '-01 00:00:00');

        return [
            'from' => $first->format('Y-m-d H:i:s'),
            'before' => $first->modify('+1 month')->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $events       Zeilen aus findInRange()
     * @param int                              $startOfWeek  wie WordPress' `start_of_week`: 0 = Sonntag … 6 = Samstag
     *
     * @return array{key: string, weeks: array<int, array<int, array<string, mixed>>>}
     */
    public static function build(string $monthKey, array $events, int $startOfWeek, string $now): array
    {
        if ($startOfWeek < 0 || $startOfWeek > 6) {
            $startOfWeek = 1;
        }

        $first = new DateTimeImmutable($monthKey . '-01');
        $last = $first->modify('last day of this month');
        $today = substr($now, 0, 10);

        $gridStart = $first->modify('-' . ((7 + (int) $first->format('w') - $startOfWeek) % 7) . ' days');
        $gridEnd = $last->modify('+' . ((7 + $startOfWeek - 1 - (int) $last->format('w')) % 7) . ' days');

        $byDay = self::entriesByDay($events, $first->format('Y-m-d'), $last->format('Y-m-d'));

        $weeks = [];
        $week = [];
        for ($day = $gridStart; $day <= $gridEnd; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $inMonth = $date >= $first->format('Y-m-d') && $date <= $last->format('Y-m-d');

            $week[] = [
                'date' => $date,
                'day' => (int) $day->format('j'),
                'weekday' => (int) $day->format('w'),
                'in_month' => $inMonth,
                'is_today' => $date === $today,
                'is_past' => $date < $today,
                'events' => $inMonth ? self::sortDay($byDay[$date] ?? []) : [],
            ];

            if (count($week) === 7) {
                $weeks[] = $week;
                $week = [];
            }
        }

        return ['key' => $first->format('Y-m'), 'weeks' => $weeks];
    }

    /**
     * Je Tag des Monats die Eintraege in Eingabereihenfolge.
     *
     * @param array<int, array<string, mixed>> $events
     *
     * @return array<string, array<int, array{event: array<string, mixed>, continued: bool, all_day: bool, time: string}>>
     */
    private static function entriesByDay(array $events, string $monthFirst, string $monthLast): array
    {
        $byDay = [];

        foreach ($events as $event) {
            $start = (string) ($event['start_date'] ?? '');
            $end = (string) ($event['end_date'] ?? '');
            $allDay = !empty($event['all_day']);

            $startDay = substr($start, 0, 10);
            if ($startDay === '') {
                continue;
            }

            $endDay = substr($end, 0, 10);
            if ($end === '' || $end < $start) {
                // Ende fehlt oder liegt vor dem Start: nur der Starttag.
                $endDay = $startDay;
            } elseif (!$allDay && substr($end, 11) === '00:00:00' && $end > $start) {
                // Endet genau um Mitternacht: der Endtag gehoert nicht mehr dazu.
                $endDay = (new DateTimeImmutable($endDay))->modify('-1 day')->format('Y-m-d');
                if ($endDay < $startDay) {
                    $endDay = $startDay;
                }
            }

            $from = max($startDay, $monthFirst);
            $to = min($endDay, $monthLast);

            for ($day = new DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+1 day')) {
                $date = $day->format('Y-m-d');
                $byDay[$date][] = [
                    'event' => $event,
                    'continued' => $date > $startDay,
                    'all_day' => $allDay,
                    'time' => substr($start, 11, 8),
                ];
            }
        }

        return $byDay;
    }

    /**
     * Ganztaegige und fortgesetzte zuerst, danach nach Uhrzeit; bei Gleichstand
     * bleibt die Eingabereihenfolge.
     *
     * @param array<int, array{event: array<string, mixed>, continued: bool, all_day: bool, time: string}> $entries
     *
     * @return array<int, array{event: array<string, mixed>, continued: bool}>
     */
    private static function sortDay(array $entries): array
    {
        $indexed = [];
        foreach ($entries as $position => $entry) {
            $indexed[] = [$entry['all_day'] || $entry['continued'] ? 0 : 1, $entry['all_day'] || $entry['continued'] ? '' : $entry['time'], $position, $entry];
        }

        usort($indexed, static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        return array_map(
            static fn (array $item): array => ['event' => $item[3]['event'], 'continued' => $item[3]['continued']],
            $indexed
        );
    }
}

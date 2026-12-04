<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\Installer;
use PHPUnit\Framework\TestCase;

/**
 * Installer::normalizeAllDayDates() (2.5.1, DB 1.13.0) gegen SQLite im
 * Arbeitsspeicher: ganztaegige Termine von 00:00:00 bis 23:59:59.
 */
final class InstallerAllDayTest extends TestCase
{
    private function rows(): array
    {
        return $GLOBALS['wpdb']->get_results(
            'SELECT ct_event_id, start_date, end_date FROM `wp_ctp_events` ORDER BY ct_event_id, start_date',
            ARRAY_A
        );
    }

    public function testAllDayRowsGetTheirWholeDaysAndTimedRowsStay(): void
    {
        $wpdb = ctp_test_install_wpdb();
        // Wie bis 2.5.0 gespeichert: Mitternacht UTC in Berliner Zeit.
        $wpdb->seedEvent(1, '2026-12-03 01:00:00', '2026-12-04 01:00:00', null, 10);
        $wpdb->seedEvent(1, '2026-07-10 02:00:00', '2026-07-12 02:00:00', null, 11);
        $wpdb->seedEvent(1, '2026-12-05 19:00:00', '2026-12-05 21:00:00', null, 12);
        $wpdb->query('UPDATE `wp_ctp_events` SET all_day = 1 WHERE ct_event_id IN (10, 11)');

        $this->assertSame(2, Installer::normalizeAllDayDates());
        $this->assertSame([
            ['ct_event_id' => 10, 'start_date' => '2026-12-03 00:00:00', 'end_date' => '2026-12-04 23:59:59'],
            ['ct_event_id' => 11, 'start_date' => '2026-07-10 00:00:00', 'end_date' => '2026-07-12 23:59:59'],
            ['ct_event_id' => 12, 'start_date' => '2026-12-05 19:00:00', 'end_date' => '2026-12-05 21:00:00'],
        ], $this->rows());

        // Ein zweiter Lauf hat nichts mehr zu tun.
        $this->assertSame(0, Installer::normalizeAllDayDates());
    }

    /** Lief schon ein Sync mit der neuen Form, bleibt nur seine Zeile. */
    public function testAnOldRowNextToItsNewTwinIsRemoved(): void
    {
        $wpdb = ctp_test_install_wpdb();
        $wpdb->seedEvent(1, '2026-12-03 01:00:00', '2026-12-04 01:00:00', null, 10);
        $wpdb->seedEvent(1, '2026-12-03 00:00:00', '2026-12-04 23:59:59', null, 10);
        $wpdb->query('UPDATE `wp_ctp_events` SET all_day = 1');

        $this->assertSame(1, Installer::normalizeAllDayDates());
        $this->assertSame([
            ['ct_event_id' => 10, 'start_date' => '2026-12-03 00:00:00', 'end_date' => '2026-12-04 23:59:59'],
        ], $this->rows());
    }

    /** Aus einem leeren oder kaputten Datum laesst sich kein Tag machen. */
    public function testRowsWithoutAUsableDateAreLeftAlone(): void
    {
        $wpdb = ctp_test_install_wpdb();
        $wpdb->seedEvent(1, '', '', null, 10);
        $wpdb->seedEvent(1, '0000-00-00 00:00:00', '0000-00-00 00:00:00', null, 11);
        $wpdb->query('UPDATE `wp_ctp_events` SET all_day = 1');

        $this->assertSame(0, Installer::normalizeAllDayDates());
        $this->assertSame([
            ['ct_event_id' => 10, 'start_date' => '', 'end_date' => ''],
            ['ct_event_id' => 11, 'start_date' => '0000-00-00 00:00:00', 'end_date' => '0000-00-00 00:00:00'],
        ], $this->rows());
    }

    /** Mehr Zeilen als eine Seite: Die Schleife ueber `id > lastId` findet alle. */
    public function testMoreRowsThanOnePageAreAllNormalized(): void
    {
        $wpdb = ctp_test_install_wpdb();
        for ($i = 1; $i <= 205; $i++) {
            $wpdb->seedEvent(1, '2026-12-03 01:00:00', '2026-12-04 01:00:00', null, $i);
        }
        $wpdb->query('UPDATE `wp_ctp_events` SET all_day = 1');

        $this->assertSame(205, Installer::normalizeAllDayDates());
        $this->assertSame('0', (string) $wpdb->get_var("SELECT COUNT(*) FROM `wp_ctp_events` WHERE end_date <> '2026-12-04 23:59:59'"));
    }
}

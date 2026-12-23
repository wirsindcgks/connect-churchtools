<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

/**
 * „Dienste im Termintitel" umschalten: ein Lauf gleich danach, und beim
 * Ausschalten stehen die Titel sofort wieder ohne die Namen da.
 */
final class InstallerServiceTitlesTest extends TestCase
{
    private SqliteWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = ctp_test_install_wpdb();
        $GLOBALS['ctp_test_single_events'] = [];
        ctp_test_reset_options();
    }

    protected function tearDown(): void
    {
        $GLOBALS['ctp_test_single_events'] = [];
        ctp_test_reset_options();
        unset($GLOBALS['wpdb']);
    }

    public function testOnlyAChangeOfTheSwitchCounts(): void
    {
        $this->assertTrue(Installer::serviceTitlesChanged(['title_service_additions' => false], ['title_service_additions' => true]));
        $this->assertTrue(Installer::serviceTitlesChanged(['title_service_additions' => true], ['title_service_additions' => false]));
        $this->assertTrue(Installer::serviceTitlesChanged([], ['title_service_additions' => true]));
        $this->assertFalse(Installer::serviceTitlesChanged([], ['title_service_additions' => false]));
        $this->assertFalse(Installer::serviceTitlesChanged(['title_service_additions' => true], ['title_service_additions' => true, 'retention_days' => 5]));
    }

    public function testSwitchingOffResetsTheTitlesAtOnce(): void
    {
        $this->seed(1, 'Gottesdienst mit Max Muster', 'Gottesdienst');
        $this->seed(2, 'Jugend', 'Jugend');
        $this->seed(3, 'Altbestand', '');

        Installer::onSettingsUpdated(['title_service_additions' => true], ['title_service_additions' => false]);

        $this->assertSame(['Gottesdienst', 'Jugend', 'Altbestand'], $this->wpdb->get_col('SELECT title FROM wp_ctp_events ORDER BY ct_event_id'));
        $this->assertSame([['time' => $GLOBALS['ctp_test_single_events'][0]['time'], 'hook' => 'ctp_run_sync']], $GLOBALS['ctp_test_single_events']);
        $this->assertSame(1, (int) get_option('ctp_events_cache_version', 0));
    }

    public function testSwitchingOnSchedulesASyncAndKeepsTheTitles(): void
    {
        $this->seed(1, 'Gottesdienst', 'Gottesdienst');

        Installer::onSettingsUpdated(['title_service_additions' => false], ['title_service_additions' => true]);

        $this->assertCount(1, $GLOBALS['ctp_test_single_events']);
        $this->assertSame(['Gottesdienst'], $this->wpdb->get_col('SELECT title FROM wp_ctp_events'));
    }

    public function testResetLeavesRowsWithoutBaseTitleAlone(): void
    {
        $this->seed(1, 'Vor dem Update', '');

        (new EventRepository())->resetTitlesToBase();

        $this->assertSame(['Vor dem Update'], $this->wpdb->get_col('SELECT title FROM wp_ctp_events'));
    }

    private function seed(int $id, string $title, string $baseTitle): void
    {
        $this->wpdb->seedRow([
            'ct_event_id' => $id,
            'ct_calendar_id' => 1,
            'title' => $title,
            'base_title' => $baseTitle,
            'start_date' => '2026-12-06 10:00:00',
            'end_date' => '2026-12-06 11:00:00',
            'updated_at' => '2026-11-01 08:00:00',
        ]);
    }

    /** Die Verdrahtung zu calendarSelectionChanged(): ein Sofortlauf, und nur dann. */
    public function testAChangedCalendarSelectionSchedulesASync(): void
    {
        $one = ['calendars' => [1 => ['enabled' => true], 2 => ['enabled' => false]]];
        $two = ['calendars' => [1 => ['enabled' => true], 2 => ['enabled' => true]]];

        Installer::onSettingsUpdated($one, $one);
        $this->assertSame([], $GLOBALS['ctp_test_single_events']);

        Installer::onSettingsUpdated($one, $two);
        $this->assertSame(['ctp_run_sync'], array_column($GLOBALS['ctp_test_single_events'], 'hook'));
    }
}

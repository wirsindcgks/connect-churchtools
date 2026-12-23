<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Security\Crypto;
use ChurchToolsPlugin\Sync\RunLock;
use ChurchToolsPlugin\Sync\SyncEngine;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Der Hook `ctp_synced`: nach gelungenen Laeufen, sonst nie. */
final class SyncedHookTest extends TestCase
{
    /** @var list<string> */
    private array $fired = [];

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        ctp_test_reset_hooks();
        ctp_test_install_wpdb();
        $this->fired = [];

        add_action('ctp_synced', function (string $area): void {
            $this->fired[] = $area;
        });

        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => Crypto::encrypt('hook-token')]);
    }

    protected function tearDown(): void
    {
        ctp_test_reset_hooks();
    }

    public function testEventsFireAfterCleaningUpWithoutCalendars(): void
    {
        $this->storeEvent();
        $this->queueEventLists();

        $this->assertTrue(SyncEngine::run());
        $this->assertSame(['events'], $this->fired);
    }

    /** Sonst leerte eine reine Gruppen-Website bei jedem Lauf ihren Seiten-Cache. */
    public function testNothingFiresWithoutCalendarsAndWithoutEvents(): void
    {
        $this->queueEventLists();

        $this->assertTrue(SyncEngine::run());
        $this->assertSame([], $this->fired);
    }

    public function testGroupsFireOnceTheDataIsStored(): void
    {
        $this->enableHomepage();
        ctp_test_queue_http([]);
        ctp_test_queue_http(['groups' => []]);
        ctp_test_queue_raw_http('{"version":"3.140.0","brand":"ChurchTools"}');

        GroupSync::run();

        $this->assertSame(['groups'], $this->fired);
    }

    public function testGroupsStaySilentWhenEveryHomepageFails(): void
    {
        $this->enableHomepage();
        ctp_test_queue_http([]);
        ctp_test_queue_raw_http('{"message":"Forbidden"}', 403);
        ctp_test_queue_raw_http('{"version":"3.140.0","brand":"ChurchTools"}');

        GroupSync::run();

        $this->assertNotNull(get_option(GroupSync::ERROR_OPTION, null));
        $this->assertSame([], $this->fired);
    }

    public function testDeselectingTheLastHomepageFiresOnce(): void
    {
        ctp_test_set_option(GroupSync::DATA_OPTION, [4 => ['fetched' => '2026-12-01 08:00:00', 'empty_runs' => 0, 'groups' => [], 'filters' => []]]);

        foreach (range(1, 2) as $unused) {
            ctp_test_queue_http([]);
            ctp_test_queue_raw_http('{"version":"3.140.0","brand":"ChurchTools"}');
            GroupSync::run();
        }

        $this->assertSame(['groups'], $this->fired);
    }

    public function testPostsFireOnSuccess(): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        ctp_test_queue_http([]);

        PostSync::run();

        $this->assertSame(['posts'], $this->fired);
    }

    public function testSwitchedOffPostsFireOnlyWhenSomethingWasRemoved(): void
    {
        PostSync::run();
        $this->assertSame([], $this->fired);

        ctp_test_set_option(PostSync::DATA_OPTION, ['posts' => [['id' => 1]]]);
        PostSync::run();
        $this->assertSame(['posts'], $this->fired);
    }

    public function testNothingFiresOnAFailedRun(): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);

        foreach (range(1, 3) as $unused) {
            ctp_test_queue_raw_http('Service Unavailable', 503);
        }

        SyncEngine::run();
        GroupSync::run();
        PostSync::run();

        $this->assertSame([], $this->fired);
    }

    public function testNothingFiresWhileAnotherRunHoldsTheLock(): void
    {
        RunLock::acquire(SyncEngine::LOCK);

        $this->assertFalse(SyncEngine::run());
        $this->assertSame([], $this->fired);
    }

    public function testAThrowingCallbackIsNoSyncErrorAndTheLockIsReleased(): void
    {
        add_action('ctp_synced', static function (): void {
            throw new RuntimeException('Cache-Plugin kaputt');
        });
        $this->storeEvent();
        $this->queueEventLists();

        // fail() im try-Block finge das catch selbst: PHPUnits Fehler ist eine RuntimeException.
        $thrown = '';

        try {
            SyncEngine::run();
        } catch (RuntimeException $exception) {
            $thrown = $exception->getMessage();
        }

        $this->assertSame('Cache-Plugin kaputt', $thrown, 'Die Ausnahme des Callbacks soll durchkommen.');
        $this->assertNull(SyncEngine::getLastError());
        $this->assertFalse(RunLock::isHeld(SyncEngine::LOCK));
    }

    private function storeEvent(): void
    {
        $GLOBALS['wpdb']->seedEvent(3, '2027-01-10 10:00:00', '2027-01-10 11:00:00');
    }

    private function enableHomepage(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [6 => ['name' => 'Mitarbeit', 'hash' => 'XyZ789', 'enabled' => true]]]);
    }

    /** Kalender-, Raum- und Tag-Liste, die jeder Termin-Lauf zuerst holt. */
    private function queueEventLists(): void
    {
        ctp_test_queue_http([]);
        ctp_test_queue_http(['resources' => [], 'resourceTypes' => []]);
        ctp_test_queue_http([]);
    }
}

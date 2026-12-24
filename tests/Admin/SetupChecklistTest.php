<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\OverviewTab;
use ChurchToolsPlugin\Admin\RoomsTab;
use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Admin\SetupChecklist;
use ChurchToolsPlugin\Security\Crypto;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use CtpTestDie;
use CtpTestJsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SetupChecklistTest extends TestCase
{
    private SqliteWpdb $wpdb;

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        ctp_test_reset_hooks();
        ctp_test_reset_transients();
        $this->wpdb = ctp_test_install_wpdb();
        $GLOBALS['ctp_test_caps'] = [];
        $_REQUEST = [];
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        ctp_test_reset_hooks();
        ctp_test_reset_transients();
        $GLOBALS['ctp_test_caps'] = [];
        $_REQUEST = [];
    }

    public function testAFreshInstallShowsFourOpenSteps(): void
    {
        $steps = SetupChecklist::visibleSteps();

        $this->assertSame([false, false, false, false], $this->done($steps));
        $this->assertSame(
            ['Verbindung eintragen', 'Kalender auswählen', 'Termine abgleichen', 'Termine einbinden'],
            array_column($steps, 'title')
        );
        $this->assertStringContainsString('tab=connection', $steps[0]['url']);
        $this->assertStringContainsString('tab=calendars', $steps[1]['url']);
        $this->assertStringContainsString('tab=sync', $steps[2]['url']);
        $this->assertStringContainsString('tab=embed', $steps[3]['url']);
    }

    /** Der Kasten sagt dasselbe wie die Liste - er steht nur da, wenn sie fehlt. */
    public function testTheOverviewShowsEitherTheListOrTheNotice(): void
    {
        ob_start();
        OverviewTab::render();
        $withList = (string) ob_get_clean();

        $this->assertStringContainsString('ctp-setup__list', $withList);
        $this->assertStringNotContainsString('Noch keine Instanz/API-Key hinterlegt', $withList);

        ctp_test_set_option(SetupChecklist::OPTION, 1);

        ob_start();
        OverviewTab::render();
        $dismissed = (string) ob_get_clean();

        $this->assertStringNotContainsString('ctp-setup__list', $dismissed);
        $this->assertStringContainsString('Noch keine Instanz/API-Key hinterlegt', $dismissed);
    }

    /** Ohne Kalender saehe die Antwort des Laufs wie ein gescheitertes Speichern aus. */
    public function testTheRoomsTabAppliesOnlyWithAnEnabledCalendar(): void
    {
        $_GET['settings-updated'] = 'true';

        try {
            foreach ([['1', true], ['0', false]] as [$auto, $enabled]) {
                $this->configure([2 => $enabled]);
                ob_start();
                RoomsTab::render();
                $this->assertStringContainsString('data-auto="' . $auto . '"', (string) ob_get_clean());
            }
        } finally {
            unset($_GET['settings-updated']);
        }
    }

    public function testAConnectionNeedsAnInstanceAndAReadableKey(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => 'ctp2:unlesbar']);
        $this->assertFalse(SetupChecklist::visibleSteps()[0]['done']);

        $this->configure([]);
        $this->assertSame([true, false, false, false], $this->done(SetupChecklist::visibleSteps()));
    }

    public function testAnEnabledCalendarCompletesTheSecondStep(): void
    {
        $this->configure([2 => false]);
        $this->assertFalse(SetupChecklist::visibleSteps()[1]['done']);

        $this->configure([2 => true]);
        $this->assertSame([true, true, false, false], $this->done(SetupChecklist::visibleSteps()));
    }

    public function testTheSyncStepNeedsARunWithoutAnError(): void
    {
        $this->configure([2 => true]);
        ctp_test_set_option('ctp_last_sync', '2026-09-01 10:00:00');
        ctp_test_set_option('ctp_last_sync_error', ['time' => '2026-09-01 11:00:00', 'message' => 'Fehler']);

        $this->assertFalse(SetupChecklist::visibleSteps()[2]['done']);

        delete_option('ctp_last_sync_error');
        $this->wpdb->seedEvent(2, '2026-09-06 10:00:00', '2026-09-06 11:00:00');
        $steps = SetupChecklist::visibleSteps();

        $this->assertSame([true, true, true, false], $this->done($steps));
        $this->assertSame('1 Termin gespeichert.', $steps[2]['description']);
    }

    public function testASyncWithoutACalendarDoesNotCount(): void
    {
        $this->configure([]);
        ctp_test_set_option('ctp_last_sync', '2026-09-01 10:00:00');

        $this->assertFalse(SetupChecklist::visibleSteps()[2]['done']);
    }

    public function testNothingIsSearchedWhileAnEarlierStepIsOpen(): void
    {
        $this->configure([2 => true]);
        $this->wpdb->seedPost('[ctp_events]');

        SetupChecklist::visibleSteps();

        $this->assertSame(0, $this->wpdb->num_queries);
        $this->assertFalse(get_option(SetupChecklist::OPTION));
    }

    #[DataProvider('embeddings')]
    public function testAPublishedEmbeddingFinishesTheChecklist(string $content, string $status, bool $found): void
    {
        $this->configureSynced();
        $this->wpdb->seedPost($content, $status);

        $steps = SetupChecklist::visibleSteps();

        $this->assertSame($found, $steps === null);
        $this->assertSame($found, (bool) get_option(SetupChecklist::OPTION));
    }

    public static function embeddings(): array
    {
        return [
            'Shortcode' => ['Vorher [ctp_events limit="3"] nachher', 'publish', true],
            'Block' => ['<!-- wp:churchtools-plugin/event-list {"limit":3} /-->', 'publish', true],
            'Entwurf' => ['[ctp_events]', 'draft', false],
            'Fremdinhalt' => ['[ctp_groups] <!-- wp:churchtools-plugin/group-list /--> ctp_events', 'publish', false],
            'Unterstrich ist kein Platzhalter' => ['[ctpXevents]', 'publish', false],
        ];
    }

    public function testAFinishedOrDismissedChecklistNeverSearchesAgain(): void
    {
        $this->configureSynced();
        ctp_test_set_option(SetupChecklist::OPTION, 1);

        $this->assertNull(SetupChecklist::visibleSteps());
        $this->assertSame(0, $this->wpdb->num_queries);
    }

    public function testOnlyGroupsMeansEventsAreNotUsedOnPurpose(): void
    {
        ctp_test_set_option('ctp_group_settings', ['homepages' => [9 => ['name' => 'Kleingruppen', 'hash' => 'AbC123', 'enabled' => true]]]);

        $this->assertNull(SetupChecklist::visibleSteps());
        $this->assertFalse(get_option(SetupChecklist::OPTION));
    }

    public function testOnlyPostsMeansEventsAreNotUsedOnPurpose(): void
    {
        ctp_test_set_option('ctp_post_settings', ['enabled' => true]);

        $this->assertNull(SetupChecklist::visibleSteps());
    }

    public function testACalendarKeepsTheChecklistNextToGroupsAndPosts(): void
    {
        $this->configure([2 => true]);
        ctp_test_set_option('ctp_post_settings', ['enabled' => true]);

        $this->assertNotNull(SetupChecklist::visibleSteps());
    }

    public function testTheFirstOpenStepIsMarkedAndEveryStateIsReadable(): void
    {
        $this->configure([]);

        $html = $this->render(SetupChecklist::visibleSteps());

        $this->assertSame(1, substr_count($html, 'aria-current="step"'));
        $this->assertMatchesRegularExpression('/aria-current="step">.*?Kalender auswählen/s', $html);
        $this->assertSame(1, substr_count($html, 'Erledigt: '));
        $this->assertSame(3, substr_count($html, 'Offen: '));
        $this->assertSame(4, substr_count($html, 'aria-hidden="true"'));
        $this->assertStringContainsString('name="action" value="ctp_dismiss_setup"', $html);
        $this->assertStringContainsString('name="_wpnonce"', $html);
        $this->assertStringContainsString('method="post"', $html);
    }

    public function testTheOutputIsEscaped(): void
    {
        $html = $this->render([
            ['title' => '<script>a</script>', 'description' => '<b>b</b>', 'url' => '"><i>', 'done' => false],
        ]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>', $html);
    }

    public function testDismissingSetsTheOption(): void
    {
        $GLOBALS['ctp_test_caps'] = ['manage_options'];
        $_REQUEST['_wpnonce'] = 'nonce-ctp_dismiss_setup';

        (new SetupChecklist())->dismiss();

        $this->assertSame(1, get_option(SetupChecklist::OPTION));
    }

    public function testDismissingWithoutTheCapabilityChangesNothing(): void
    {
        $_REQUEST['_wpnonce'] = 'nonce-ctp_dismiss_setup';

        $this->assertDismissRefused();
    }

    public function testDismissingWithoutANonceChangesNothing(): void
    {
        $GLOBALS['ctp_test_caps'] = ['manage_options'];

        $this->assertDismissRefused();
    }

    public function testSyncingWithoutACalendarAndWithoutEventsSaysWhatToDo(): void
    {
        $response = $this->runSync();

        $this->assertFalse($response->success);
        $this->assertSame(
            'Noch kein Kalender aktiv. Bitte unter „Termine → Kalender“ mindestens einen auswählen.',
            $response->data['message']
        );
    }

    public function testSyncingWithoutACalendarReportsRemovedEvents(): void
    {
        $this->wpdb->seedEvent(2, '2026-09-06 10:00:00', '2026-09-06 11:00:00');

        $response = $this->runSync();

        $this->assertTrue($response->success);
        $this->assertStringContainsString('wurden entfernt', $response->data['message']);
        $this->assertSame(0, $response->data['count']);
    }

    /** Ein Fehler beim Abruf der Kalenderliste geht vor - auch ohne Termine. */
    public function testACalendarErrorComesFirst(): void
    {
        $response = $this->runSync(401);

        $this->assertFalse($response->success);
        $this->assertStringContainsString('HTTP 401', $response->data['message']);
    }

    private function runSync(int $calendarStatus = 200): CtpTestJsonResponse
    {
        $this->configure([2 => false]);
        $GLOBALS['ctp_test_caps'] = ['manage_options'];
        ctp_test_queue_http([['id' => 2, 'name' => 'Gottesdienste']], $calendarStatus);
        ctp_test_queue_http(['resources' => [], 'resourceTypes' => []]);
        ctp_test_queue_http([]);

        try {
            (new SettingsPage())->ajaxRunSync();
        } catch (CtpTestJsonResponse $response) {
            return $response;
        }

        $this->fail('ajaxRunSync() muss antworten.');
    }

    private function assertDismissRefused(): void
    {
        try {
            (new SetupChecklist())->dismiss();
            $this->fail('Das Ausblenden muss abgewiesen werden.');
        } catch (CtpTestDie $exception) {
            $this->assertSame(403, $exception->status);
        }

        $this->assertFalse(get_option(SetupChecklist::OPTION));
    }

    /** @param array<int, bool> $calendars ID => aktiv */
    private function configure(array $calendars): void
    {
        ctp_test_set_option('ctp_settings', [
            'instance' => 'musterkirche',
            'api_key' => Crypto::encrypt('test-token'),
            'calendars' => array_map(
                static fn (bool $enabled): array => ['name' => 'Gottesdienste', 'color' => '#000000', 'enabled' => $enabled],
                $calendars
            ),
        ]);
    }

    private function configureSynced(): void
    {
        $this->configure([2 => true]);
        ctp_test_set_option('ctp_last_sync', '2026-09-01 10:00:00');
    }

    private function done(array $steps): array
    {
        return array_column($steps, 'done');
    }

    private function render(array $steps): string
    {
        ob_start();
        SetupChecklist::render($steps);

        return (string) ob_get_clean();
    }
}

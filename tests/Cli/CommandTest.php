<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Cli;

use ChurchToolsPlugin\Cli\Command;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Security\Crypto;
use ChurchToolsPlugin\Sync\RunLock;
use CtpCliExit;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WP_CLI;

require_once __DIR__ . '/../Support/WpCliStub.php';

final class CommandTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        ctp_test_install_wpdb();
        ctp_test_set_next_run(PostSync::HOOK, null);
        WP_CLI::$output = [];
    }

    public function testWithoutAnAreaOnlyWhatIsSetUpIsSynced(): void
    {
        $this->assertSame(['termine'], Command::areas(null));

        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [1 => ['name' => 'A', 'hash' => 'abc', 'enabled' => true]]]);
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);

        $this->assertSame(['termine', 'gruppen', 'beitraege'], Command::areas(null));
        $this->assertSame(['gruppen'], Command::areas('gruppen'));
    }

    public function testAnUnknownAreaAndAMissingConnectionAreErrors(): void
    {
        $this->assertSame(1, $this->exitCode(['kalender']));
        $this->assertSame(1, $this->exitCode([]));
        $this->assertSame([], ctp_test_http_calls());
    }

    /** PostSync::run() raeumte sonst die gespeicherten Beitraege ab. */
    public function testAskingForSwitchedOffPostsDoesNotRunTheSync(): void
    {
        $this->configure();
        $stored = ['fetched' => 'x', 'empty_runs' => 0, 'posts' => [['id' => 1]]];
        ctp_test_set_option(PostSync::DATA_OPTION, $stored);

        $this->assertSame(1, $this->exitCode(['beitraege']));
        $this->assertSame($stored, PostSync::storedData());
        $this->assertStringContainsString('Beiträge → Synchronisation', WP_CLI::$output[0][1]);
    }

    public function testAFailedRunEndsWithExitOneWithoutNamingTheInstance(): void
    {
        $this->configure();
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        ctp_test_queue_http_error('Could not resolve host: musterkirche.church.tools');

        $this->assertSame(1, $this->exitCode(['beitraege']));
        $this->assertSame('warning', WP_CLI::$output[0][0]);
        $this->assertStringNotContainsString('musterkirche', (string) json_encode(WP_CLI::$output));
    }

    public function testABusyAreaEndsWithExitOne(): void
    {
        $this->configure();
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        RunLock::acquire(PostSync::LOCK);

        $this->assertSame(1, $this->exitCode(['beitraege']));
        $this->assertStringContainsString(RunLock::busyMessage(), WP_CLI::$output[0][1]);
    }

    public function testASuccessfulRunReportsSuccess(): void
    {
        $this->configure();
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        ctp_test_queue_http([]);

        $this->assertSame(0, $this->exitCode(['beitraege']));
        $this->assertSame('success', WP_CLI::$output[1][0]);
    }

    public function testStatusExitsWithOneOnlyForAnError(): void
    {
        (new Command())->status();
        $this->assertCount(3, WP_CLI::$output);

        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        ctp_test_set_option(PostSync::ERROR_OPTION, ['time' => 'x', 'message' => 'kaputt']);

        $this->expectException(CtpCliExit::class);
        $this->expectExceptionCode(1);
        (new Command())->status();
    }

    /** Lange Meldungen kommen gekuerzt an, der Host darin also womoeglich halbiert. */
    #[TestWith(['musterkirche', ' musterkirche.church.tools'])]
    #[TestWith(['musterkirche.krz.tools', ' musterkirche.krz.tools'])]
    #[TestWith(['musterkirche.krz.tools', ' musterkirche.kr'])]
    public function testStatusHidesACutOffHostToo(string $instance, string $end): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => $instance, 'api_key' => Crypto::encrypt('cli-token'), 'calendars' => [3 => ['enabled' => true]]]);
        ctp_test_set_option('ctp_last_sync_error', ['time' => '2026-12-01 08:00:00', 'message' => str_repeat('x', 183) . $end]);

        try {
            (new Command())->status();
        } catch (\Throwable $exception) {
            // WP_CLI::halt() des Stubs.
        }

        $output = (string) json_encode(WP_CLI::$output, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('xxx', $output);
        $this->assertStringNotContainsString('musterkirche', $output);
    }

    /** „in Ordnung" waere bei etwas, das gar nicht laeuft, irrefuehrend. */
    public function testStatusTellsUnconfiguredAndSwitchedOffFromHealthy(): void
    {
        (new Command())->status();
        $this->assertStringEndsWith('nicht eingerichtet', WP_CLI::$output[0][1]);

        WP_CLI::$output = [];
        $this->configure();
        (new Command())->status();
        $this->assertStringEndsWith('nichts ausgewählt oder ausgeschaltet', WP_CLI::$output[2][1]);
        $this->assertStringNotContainsString('in Ordnung', (string) json_encode(WP_CLI::$output, JSON_UNESCAPED_UNICODE));
    }

    /** @param list<string> $args */
    private function exitCode(array $args): int
    {
        try {
            (new Command())->sync($args);
        } catch (CtpCliExit $exit) {
            return $exit->getCode();
        }

        return 0;
    }

    private function configure(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => Crypto::encrypt('cli-token')]);
    }
}

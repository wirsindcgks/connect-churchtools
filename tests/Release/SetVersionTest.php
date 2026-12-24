<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Release;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * bin/set-version.php writes the version into the files of a release. It runs
 * here as its own process against a minimal fixture in a temporary directory,
 * always with --files-only. What matters most: whenever it refuses, no file has
 * changed.
 */
final class SetVersionTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../../bin/set-version.php';

    private const PLUGIN = "<?php\n\n/**\n * Plugin Name:       Example\n * Version:           2.0.0\n */\n\n// Same as the \"Version:\" header above, see CTP_VERSION.\ndefine('CTP_VERSION', '2.0.0');\n";

    private const README = "=== Example ===\nStable tag: 2.0.0\n\n== Upgrade Notice ==\n\n= 2.1.0 =\nBitte neu speichern.\n\n== Changelog ==\n\n= 2.1.0 =\n* Neu: etwas.\n\n= 2.0.0 =\n* Neu: alles.\n";

    private const CHANGELOG = "# Changelog\n\n## [2.1.0] - 2026-02-28\n\n### Added\n\n- **Etwas.** Neu.\n\n## [2.0.0] - 2026-01-01\n\n- **Alles.** Neu.\n";

    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/ctp-set-version-' . bin2hex(random_bytes(8));
        mkdir($this->root);
        $this->writeFixture($this->fixture());
    }

    protected function tearDown(): void
    {
        foreach (array_keys($this->fixture()) as $file) {
            if (is_file($this->root . '/' . $file)) {
                unlink($this->root . '/' . $file);
            }
        }
        foreach (['log', 'make-pot.sh', 'make-update-json.php'] as $file) {
            if (is_file($this->root . '/bin/' . $file)) {
                unlink($this->root . '/bin/' . $file);
            }
        }
        if (is_dir($this->root . '/bin')) {
            rmdir($this->root . '/bin');
        }
        rmdir($this->root);
    }

    public function testSetsAllThreePlacesAndNothingElse(): void
    {
        [$status, $stderr] = $this->runScript('2.1.0');

        $this->assertSame(0, $status, $stderr);
        $this->assertSame($this->expected($this->fixture()), $this->readFixture());
    }

    public function testKeepsWindowsLineEndings(): void
    {
        $fixture = array_map(static fn (string $content): string => str_replace("\n", "\r\n", $content), $this->fixture());
        $this->writeFixture($fixture);

        [$status, $stderr] = $this->runScript('2.1.0');

        $this->assertSame(0, $status, $stderr);
        $this->assertSame($this->expected($fixture), $this->readFixture());
    }

    public function testSecondRunChangesNothing(): void
    {
        $this->runScript('2.1.0');
        $first = $this->readFixture();

        [$status, $stderr] = $this->runScript('2.1.0');

        $this->assertSame(0, $status, $stderr);
        $this->assertSame($first, $this->readFixture());
    }

    /**
     * @return array<string, array{string, string, string, string, string}>
     *         version, file, search, replacement, expected message
     */
    public static function refusals(): array
    {
        $readmeEntry = "== Changelog ==\n\n= 2.1.0 =\n* Neu: etwas.\n";

        return [
            'kein X.Y.Z' => ['2.1', '', '', '', 'keine Version der Form'],
            'Zeilenumbruch am Ende' => ["2.1.0\n", '', '', '', 'keine Version der Form'],
            'kleinere Version' => ['1.9.0', '', '', '', 'kleiner als die jetzige Version 2.0.0'],
            'falscher oberster Abschnitt' => ['2.1.0', 'CHANGELOG.md', '## [2.1.0]', "## [Unreleased]\n\n- x\n\n## [2.1.0]", 'Der oberste Abschnitt'],
            'Datum fehlt' => ['2.1.0', 'CHANGELOG.md', ' - 2026-02-28', '', 'Der oberste Abschnitt'],
            'Datum unmöglich' => ['2.1.0', 'CHANGELOG.md', '2026-02-28', '2026-02-29', 'ist kein Datum'],
            'Changelog-Abschnitt leer' => ['2.1.0', 'CHANGELOG.md', "- **Etwas.** Neu.\n", '', 'hat keinen Eintrag'],
            'Changelog ohne Abschnitt' => ['2.1.0', 'CHANGELOG.md', '## [', '## ', 'keinen Versionsabschnitt'],
            'readme-Abschnitt fehlt' => ['2.1.0', 'readme.txt', $readmeEntry, "== Changelog ==\n", 'fehlt der Abschnitt'],
            'readme-Abschnitt nur unter Upgrade Notice' => ['2.1.0', 'readme.txt', "Bitte neu speichern.\n\n" . $readmeEntry, "* Bitte neu speichern.\n\n== Changelog ==\n", 'fehlt der Abschnitt'],
            'readme-Abschnitt leer' => ['2.1.0', 'readme.txt', "* Neu: etwas.\n", '', 'hat keine Zeile'],
            'readme ohne Changelog' => ['2.1.0', 'readme.txt', '== Changelog ==', '== Verlauf ==', 'keinen Abschnitt "== Changelog =="'],
            'Version im Kopf fehlt' => ['2.1.0', 'churchtools-plugin.php', " * Version:           2.0.0\n", '', 'im Plugin-Kopf muss genau einmal vorkommen, gefunden: 0'],
            'Version im Kopf doppelt' => ['2.1.0', 'churchtools-plugin.php', " * Version:           2.0.0\n", " * Version: 2.0.0\n * Version: 2.0.0\n", 'im Plugin-Kopf muss genau einmal vorkommen, gefunden: 2'],
            'Konstante fehlt' => ['2.1.0', 'churchtools-plugin.php', "define('CTP_VERSION', '2.0.0');\n", '', 'gefunden: 0'],
            'Konstante doppelt' => ['2.1.0', 'churchtools-plugin.php', "define('CTP_VERSION', '2.0.0');\n", "define('CTP_VERSION', '2.0.0');\ndefine('CTP_VERSION', '2.0.0');\n", 'gefunden: 2'],
            'Stable tag doppelt' => ['2.1.0', 'readme.txt', "Stable tag: 2.0.0\n", "Stable tag: 2.0.0\nStable tag: 2.0.0\n", 'gefunden: 2'],
            'Stable tag fehlt' => ['2.1.0', 'readme.txt', "Stable tag: 2.0.0\n", '', 'gefunden: 0'],
        ];
    }

    #[DataProvider('refusals')]
    public function testRefusalLeavesEveryFileUntouched(
        string $version,
        string $file,
        string $search,
        string $replacement,
        string $message
    ): void {
        $fixture = $this->fixture();
        if ($file !== '') {
            $this->assertStringContainsString($search, $fixture[$file]);
            $fixture[$file] = str_replace($search, $replacement, $fixture[$file]);
            $this->writeFixture($fixture);
        }

        [$status, $stderr] = $this->runScript($version);

        $this->assertSame(1, $status);
        $this->assertStringContainsString($message, $stderr);
        $this->assertSame($fixture, $this->readFixture());
    }

    public function testReportsAllProblemsTogether(): void
    {
        [$status, $stderr] = $this->runScript('3.0.0');

        $this->assertSame(1, $status);
        $this->assertStringContainsString('CHANGELOG.md', $stderr);
        $this->assertStringContainsString('readme.txt', $stderr);
        $this->assertSame($this->fixture(), $this->readFixture());
    }

    public function testUnknownSwitchPrintsUsage(): void
    {
        [$status, $stderr] = $this->runScript('2.1.0', '--dry-run');

        $this->assertSame(1, $status);
        $this->assertStringContainsString('Aufruf:', $stderr);
        $this->assertSame($this->fixture(), $this->readFixture());
    }

    public function testReadOnlyFileStopsBeforeAnythingIsWritten(): void
    {
        chmod($this->root . '/readme.txt', 0444);
        if (is_writable($this->root . '/readme.txt')) {
            $this->markTestSkipped('Running as root, every file is writable.');
        }

        [$status, $stderr] = $this->runScript('2.1.0');

        $this->assertSame(1, $status);
        $this->assertStringContainsString('readme.txt ist nicht beschreibbar', $stderr);
        $this->assertSame($this->fixture(), $this->readFixture());
    }

    public function testMissingFileIsReported(): void
    {
        unlink($this->root . '/readme.txt');

        [$status, $stderr] = $this->runScript('2.1.0');

        $this->assertSame(1, $status);
        $this->assertStringContainsString('readme.txt ist nicht lesbar', $stderr);
        $this->assertSame(self::PLUGIN, file_get_contents($this->root . '/churchtools-plugin.php'));
    }

    public function testFollowUpScriptsRunInOrder(): void
    {
        $this->writeFollowUps(0, 0);

        [$status, $stderr] = $this->runProcess('2.1.0', $this->root);

        $this->assertSame(0, $status, $stderr);
        $this->assertSame("pot\njson\n", file_get_contents($this->root . '/bin/log'));
    }

    /**
     * Whoever repeats only the failed step would keep the old update.json, so
     * the message has to name the whole call.
     */
    public function testFailingFollowUpPassesItsExitCodeOn(): void
    {
        $this->writeFollowUps(3, 0);

        [$status, $stderr] = $this->runProcess('2.1.0', $this->root);

        $this->assertSame(3, $status);
        $this->assertStringContainsString('set-version.php', $stderr);
        $this->assertSame("pot\n", file_get_contents($this->root . '/bin/log'));

        $this->writeFollowUps(0, 7);

        $this->assertSame(7, $this->runProcess('2.1.0', $this->root)[0]);
    }

    private function writeFollowUps(int $potStatus, int $jsonStatus): void
    {
        $bin = $this->root . '/bin';
        if (!is_dir($bin)) {
            mkdir($bin);
        }
        file_put_contents("{$bin}/log", '');
        file_put_contents("{$bin}/make-pot.sh", "#!/bin/sh\necho pot >> \"$(dirname \"\$0\")/log\"\nexit {$potStatus}\n");
        chmod("{$bin}/make-pot.sh", 0755);
        file_put_contents("{$bin}/make-update-json.php", "<?php file_put_contents(__DIR__ . '/log', \"json\\n\", FILE_APPEND); exit({$jsonStatus});");
    }

    /** @return array<string, string> */
    private function fixture(): array
    {
        return [
            'churchtools-plugin.php' => self::PLUGIN,
            'readme.txt' => self::README,
            'CHANGELOG.md' => self::CHANGELOG,
        ];
    }

    /**
     * @param array<string, string> $fixture
     * @return array<string, string>
     */
    private function expected(array $fixture): array
    {
        $fixture['churchtools-plugin.php'] = str_replace('2.0.0', '2.1.0', $fixture['churchtools-plugin.php']);
        $fixture['readme.txt'] = str_replace('Stable tag: 2.0.0', 'Stable tag: 2.1.0', $fixture['readme.txt']);

        return $fixture;
    }

    /** @param array<string, string> $fixture */
    private function writeFixture(array $fixture): void
    {
        foreach ($fixture as $file => $content) {
            file_put_contents($this->root . '/' . $file, $content);
        }
    }

    /** @return array<string, string> */
    private function readFixture(): array
    {
        $files = [];
        foreach (array_keys($this->fixture()) as $file) {
            $files[$file] = (string) file_get_contents($this->root . '/' . $file);
        }

        return $files;
    }

    /** @return array{int, string} exit code and stderr */
    private function runScript(string $version, string ...$switches): array
    {
        return $this->runProcess($version, $this->root, '--files-only', ...$switches);
    }

    /** @return array{int, string} exit code and stderr */
    private function runProcess(string ...$arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, self::SCRIPT, ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);

        stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stderr];
    }
}

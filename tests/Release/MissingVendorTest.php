<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Release;

use PHPUnit\Framework\TestCase;

/**
 * Wer statt des Release-Pakets den Quelltext installiert, hat kein vendor/.
 * Das darf hoechstens einen Hinweis kosten, nie die Website. In einem eigenen
 * Prozess, weil hier im Testlauf der Autoloader laengst geladen ist.
 */
final class MissingVendorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ctp-ohne-vendor-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        copy(dirname(__DIR__, 2) . '/churchtools-plugin.php', $this->dir . '/churchtools-plugin.php');
    }

    protected function tearDown(): void
    {
        array_map('unlink', (array) glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    public function testOnlyANoticeIsRegistered(): void
    {
        [$exit, $output] = $this->load(true);

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString("hooks: admin_notices\n", $output);
        $this->assertStringContainsString('notice-error', $output);
        $this->assertStringContainsString('releases/latest', $output);
    }

    public function testTheNoticeIsOnlyForThoseWhoCanFixIt(): void
    {
        [$exit, $output] = $this->load(false);

        $this->assertSame(0, $exit, $output);
        $this->assertStringNotContainsString('notice-error', $output);
    }

    /** @return array{0: int, 1: string} */
    private function load(bool $mayInstall): array
    {
        file_put_contents($this->dir . '/lauf.php', '<?php
            define("ABSPATH", __DIR__ . "/");
            $hooks = [];
            function plugin_dir_path($file) { return dirname($file) . "/"; }
            function plugin_dir_url($file) { return "https://example.test/"; }
            function register_activation_hook($file, $callback) { global $hooks; $hooks["activation"] = $callback; }
            function register_deactivation_hook($file, $callback) { global $hooks; $hooks["deactivation"] = $callback; }
            function add_action($hook, $callback) { global $hooks; $hooks[$hook] = $callback; }
            function current_user_can($capability) { return ' . var_export($mayInstall, true) . ' && $capability === "activate_plugins"; }
            function esc_html__($text, $domain) { return htmlspecialchars($text); }
            function esc_url($url) { return $url; }
            require __DIR__ . "/churchtools-plugin.php";
            echo "hooks: ", implode(",", array_keys($hooks)), "\n";
            foreach ($hooks as $callback) { $callback(); }
        ');

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->dir . '/lauf.php') . ' 2>&1', $lines, $exit);

        return [$exit, implode("\n", $lines)];
    }
}

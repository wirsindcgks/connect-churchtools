<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\SettingsAjax;
use CtpTestJsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class SettingsAjaxTest extends TestCase
{
    private const ACTIONS = [
        'ctp_test_connection' => 'ajaxTestConnection',
        'ctp_fetch_calendars' => 'ajaxFetchCalendars',
        'ctp_fetch_resources' => 'ajaxFetchResources',
        'ctp_fetch_tags' => 'ajaxFetchTags',
        'ctp_run_sync' => 'ajaxRunSync',
        'ctp_check_updates' => 'ajaxCheckUpdates',
    ];

    protected function setUp(): void
    {
        ctp_test_reset_options();
        $GLOBALS['ctp_test_caps'] = [];
        $_POST = [];
    }

    public function testRegisterHooksExactlyTheSixActions(): void
    {
        $vorher = $GLOBALS['ctp_test_hooks'];
        $GLOBALS['ctp_test_hooks'] = [];

        try {
            $ajax = new SettingsAjax();
            $ajax->register();
            $angemeldet = $GLOBALS['ctp_test_hooks'];
        } finally {
            $GLOBALS['ctp_test_hooks'] = $vorher;
        }

        $this->assertSame(
            array_map(static fn (string $action): string => 'wp_ajax_' . $action, array_keys(self::ACTIONS)),
            array_keys($angemeldet)
        );

        foreach (self::ACTIONS as $action => $method) {
            $this->assertSame([$ajax, $method], $angemeldet['wp_ajax_' . $action][0]['callback']);
            $this->assertCount(1, $angemeldet['wp_ajax_' . $action]);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function actions(): array
    {
        $cases = [];
        foreach (self::ACTIONS as $action => $method) {
            $cases[$action] = [$action, $method];
        }

        return $cases;
    }

    #[DataProvider('actions')]
    public function testEveryActionRefusesWithoutManageOptions(string $action, string $method): void
    {
        try {
            (new SettingsAjax())->{$method}();
            $this->fail('Keine Antwort.');
        } catch (CtpTestJsonResponse $response) {
            $this->assertFalse($response->success);
            $this->assertSame(403, $response->status);
        }
    }

    /**
     * Die Attrappe von check_ajax_referer() laesst alles durch, deshalb hier am
     * Quelltext: Nonce mit dem Namen der Aktion und das Recht.
     */
    #[DataProvider('actions')]
    public function testEveryActionChecksNonceAndCapability(string $action, string $method): void
    {
        $r = new ReflectionMethod(SettingsAjax::class, $method);
        $source = file((string) $r->getFileName());
        $code = implode('', array_slice($source, $r->getStartLine() - 1, $r->getEndLine() - $r->getStartLine() + 1));

        $this->assertStringContainsString("check_ajax_referer('" . $action . "', 'nonce');", $code);
        $this->assertStringContainsString("current_user_can('manage_options')", $code);
    }
}

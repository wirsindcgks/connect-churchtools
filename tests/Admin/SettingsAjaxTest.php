<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\SettingsAjax;
use ChurchToolsPlugin\Security\Crypto;
use CtpTestJsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class SettingsAjaxTest extends TestCase
{
    private const ACTIONS = [
        'ctp_check_instance' => 'ajaxCheckInstance',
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
        ctp_test_reset_http();
    }

    protected function tearDown(): void
    {
        $_POST = [];
        $GLOBALS['ctp_test_caps'] = [];
    }

    public function testRegisterHooksExactlyTheseActions(): void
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

    /** Auch mit getipptem und gespeichertem Key geht keiner mit. */
    public function testCheckInstanceAsksTheTypedAddressWithoutAnyKey(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => Crypto::encrypt('gespeicherter-token')]);
        $_POST = ['instance' => 'https://Beispiel.krz.tools/calendar', 'api_key' => 'getippter-token'];
        ctp_test_queue_raw_http('{"version":"3.140.2","siteName":"Beispielkirche"}');

        $response = $this->checkInstance();

        $this->assertTrue($response->success);
        $this->assertSame(['message' => 'ChurchTools gefunden: Beispielkirche'], $response->data);
        $this->assertCount(1, ctp_test_http_calls());
        $this->assertSame('https://beispiel.krz.tools/api/info', ctp_test_http_calls()[0]['url']);
        $this->assertStringNotContainsString('token', (string) wp_json_encode(ctp_test_http_calls()));
    }

    /** Kein Abruf fuer Hosts ausserhalb der Liste. */
    public function testCheckInstanceCallsNothingForAForeignHost(): void
    {
        foreach (['example.org', '127.0.0.1', 'musterkirche.church.tools@example.org', ''] as $typed) {
            $_POST = ['instance' => $typed];

            $this->assertFalse($this->checkInstance()->success);
        }

        $this->assertSame([], ctp_test_http_calls());
    }

    private function checkInstance(): CtpTestJsonResponse
    {
        $GLOBALS['ctp_test_caps'] = ['manage_options'];

        try {
            (new SettingsAjax())->ajaxCheckInstance();
        } catch (CtpTestJsonResponse $response) {
            return $response;
        }

        $this->fail('Keine Antwort.');
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Security;

use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Security\Crypto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiKeyTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        putenv(ApiKey::CONSTANT);
    }

    protected function tearDown(): void
    {
        putenv(ApiKey::CONSTANT);
    }

    public function testTheStoredKeyIsReadDecrypted(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => Crypto::encrypt('gespeichert')]);

        $this->assertSame('gespeichert', ApiKey::current());
        $this->assertTrue(ApiKey::isConfigured());
        $this->assertFalse(ApiKey::isFromConfig());
    }

    /** Die Serverkonfiguration schlaegt die Datenbank - dafuer gibt es sie. */
    public function testTheEnvironmentWinsOverTheDatabase(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => Crypto::encrypt('gespeichert')]);
        putenv(ApiKey::CONSTANT . '=aus-der-umgebung');

        $this->assertSame('aus-der-umgebung', ApiKey::current());
        $this->assertTrue(ApiKey::isFromConfig());
    }

    /** Ein Key aus der Konfiguration kann nicht „nicht lesbar" sein. */
    public function testAConfiguredKeyHidesAnUnreadableStoredOne(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => 'ctp2:kaputt']);
        putenv(ApiKey::CONSTANT . '=aus-der-umgebung');

        $this->assertFalse(ApiKey::decryptionFailed());
    }

    public function testAnUnreadableStoredKeyIsReportedAsSuch(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => 'ctp2:' . base64_encode(random_bytes(64))]);

        $this->assertSame('', ApiKey::current());
        $this->assertTrue(ApiKey::decryptionFailed());
        $this->assertStringContainsString('AUTH_KEY', ApiKey::unusableMessage());
    }

    public function testNothingConfiguredIsNotAnError(): void
    {
        $this->assertFalse(ApiKey::isConfigured());
        $this->assertFalse(ApiKey::decryptionFailed());
        $this->assertStringContainsString('Kein API-Key', ApiKey::unusableMessage());
    }

    /**
     * Ein Key aus der Verschluesselung vor 1.27.0 (2.0.0 liest sie nicht mehr)
     * gilt als nicht lesbar, geht nie als Token hinaus und bekommt eine
     * eigene Meldung - mit AUTH_KEY hat er nichts zu tun.
     */
    #[DataProvider('outdatedCiphertexts')]
    public function testAKeyFromBefore127IsReportedAsOutdated(string $stored): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => $stored]);

        $this->assertSame('', ApiKey::current());
        $this->assertTrue(ApiKey::isConfigured());
        $this->assertTrue(ApiKey::decryptionFailed());
        $this->assertTrue(ApiKey::isOutdatedFormat());
        $this->assertStringContainsString('vor 1.27.0', ApiKey::unusableMessage());
        $this->assertStringNotContainsString('AUTH_KEY', ApiKey::unusableMessage());
    }

    /** @return array<string, array{string}> */
    public static function outdatedCiphertexts(): array
    {
        return [
            'ctp1: (1.x bis 1.26)' => ['ctp1:' . ctp_test_legacy_encrypt('alter-token')],
            'ohne Praefix (vor 0.12.4)' => [ctp_test_legacy_encrypt('noch-aelterer-token')],
            'doppelt verschluesselt (vor 0.12.4)' => [ctp_test_legacy_encrypt(ctp_test_legacy_encrypt('kaputte-zeit'))],
        ];
    }

    /** Der alte Wert bleibt stehen - geloescht saehe er aus wie „nie eingerichtet". */
    public function testAnOutdatedKeyIsLeftInPlace(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => 'ctp1:' . ctp_test_legacy_encrypt('alter-token')]);
        $before = get_option('ctp_settings');

        ApiKey::current();
        ApiKey::unusableMessage();

        $this->assertSame($before, get_option('ctp_settings'));
    }

    public function testAnOutdatedKeyDoesNotMatterWhenTheConfigHasOne(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => 'ctp1:' . ctp_test_legacy_encrypt('alter-token')]);
        putenv(ApiKey::CONSTANT . '=aus-der-umgebung');

        $this->assertFalse(ApiKey::isOutdatedFormat());
        $this->assertFalse(ApiKey::decryptionFailed());
        $this->assertSame('aus-der-umgebung', ApiKey::current());
    }

    /** Ein aktueller, aber nicht lesbarer Key verdaechtigt weiter AUTH_KEY. */
    public function testAnUnreadableCurrentKeyIsNotCalledOutdated(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => 'ctp2:' . base64_encode(random_bytes(64))]);

        $this->assertFalse(ApiKey::isOutdatedFormat());
    }
}

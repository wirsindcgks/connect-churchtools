<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Api;

use ChurchToolsPlugin\Api\InstanceProbe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstanceProbeTest extends TestCase
{
    private const NOT_FOUND = 'Unter dieser Adresse antwortet kein ChurchTools.';
    private const UNAVAILABLE = 'Diese Adresse ist gerade nicht erreichbar.';

    protected function setUp(): void
    {
        ctp_test_reset_http();
    }

    #[DataProvider('answers')]
    public function testTheAnswerDecides(string $body, int $code, array $headers, bool $ok, string $message): void
    {
        ctp_test_queue_raw_http($body, $code, $headers);

        $result = InstanceProbe::run('https://example.church.tools');

        $this->assertSame($ok, $result['ok']);
        $this->assertStringStartsWith($message, $result['message']);
        $this->assertCount(1, ctp_test_http_calls());
        $this->assertSame(0, ctp_test_http_calls()[0]['args']['redirection']);
        $this->assertArrayNotHasKey('Authorization', ctp_test_http_calls()[0]['args']['headers']);
    }

    public static function answers(): array
    {
        $found = '{"version":"3.140.2","siteName":"Beispielkirche"}';

        return [
            'ChurchTools' => [$found, 200, [], true, 'ChurchTools gefunden: Beispielkirche'],
            'ohne Namen' => ['{"version":"3.140.2","siteName":null}', 200, [], true, 'ChurchTools gefunden'],
            'Name ist kein Text' => ['{"version":"3.140.2","siteName":["a"]}', 200, [], true, 'ChurchTools gefunden'],
            'andere Seite' => ['<html></html>', 200, [], false, self::NOT_FOUND],
            'JSON ohne Version' => ['{"siteName":"Beispielkirche"}', 200, [], false, self::NOT_FOUND],
            'nicht gefunden' => ['', 404, [], false, self::NOT_FOUND],
            'unbekannter Name' => ['', 302, ['location' => 'https://find.church.tools/search?query=example'], false, self::NOT_FOUND],
            'fremdes Ziel' => ['', 302, ['location' => 'https://example.example.org/'], false, self::NOT_FOUND],
            'umgezogen' => ['', 302, ['location' => 'https://example.krz.tools/api/info'], false, 'Dieses ChurchTools liegt unter „example.krz.tools“.'],
            'Wartung' => ['', 503, [], false, self::UNAVAILABLE],
            'Serverfehler' => [$found, 500, [], false, self::UNAVAILABLE],
        ];
    }

    public function testANetworkErrorIsNotReportedAsAWrongAddress(): void
    {
        ctp_test_queue_http_error('cURL error 28: Operation timed out');

        $result = InstanceProbe::run('https://example.church.tools');

        $this->assertFalse($result['ok']);
        $this->assertStringStartsWith(self::UNAVAILABLE, $result['message']);
    }
}

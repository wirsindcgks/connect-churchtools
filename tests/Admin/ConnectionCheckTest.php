<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\ConnectionCheck;
use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Api\UnavailableException;
use PHPUnit\Framework\TestCase;

final class ConnectionCheckTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_http();
    }

    public function testRowsCountWhatTheKeySeesAndNameNothing(): void
    {
        ctp_test_queue_http([['name' => 'Jugendkalender'], ['name' => 'Gemeindekalender']]);
        ctp_test_queue_http(['resources' => [['name' => 'Saal']], 'resourceTypes' => []]);
        ctp_test_queue_http([]);
        ctp_test_queue_http([['name' => 'Offen']]);
        ctp_test_queue_http([['title' => 'Neuigkeit']]);

        $rows = ConnectionCheck::run($this->client(), true);

        $this->assertSame(
            ['Kalender', 'Räume und Ressourcen', 'Gruppen-Homepages', 'Termin-Tags', 'Beiträge öffentlicher Gruppen'],
            array_column($rows, 'label')
        );
        $this->assertSame(['ok', 'ok', 'none', 'ok', 'ok'], array_column($rows, 'state'));
        $this->assertSame(['2 sichtbar', '1 sichtbar', 'keine sichtbar', '1 sichtbar', 'abrufbar'], array_column($rows, 'detail'));
        $this->assertStringNotContainsString('Jugendkalender', (string) json_encode($rows));
    }

    public function testEmptyListsSayWhy(): void
    {
        ctp_test_queue_http([]);
        ctp_test_queue_http(['resources' => [], 'resourceTypes' => []]);
        ctp_test_queue_http([]);
        ctp_test_queue_http([]);
        ctp_test_queue_http([]);

        $details = array_column(ConnectionCheck::run($this->client(), true), 'detail');

        $this->assertStringContainsString('Leserechte', $details[0]);
        $this->assertStringContainsString('Räume als Ort', $details[1]);
        $this->assertSame('keine vorhanden', $details[4]);
    }

    /** Die Zusage: ohne eingeschalteten Abgleich keine Frage nach Beitraegen. */
    public function testPostsAreNotRequestedWhileSwitchedOff(): void
    {
        ctp_test_queue_http([]);
        ctp_test_queue_http(['resources' => [], 'resourceTypes' => []]);
        ctp_test_queue_http([]);
        ctp_test_queue_http([]);

        $rows = ConnectionCheck::run($this->client(), false);

        $this->assertCount(4, $rows);
        $this->assertCount(4, ctp_test_http_calls());
        $this->assertStringNotContainsString('/api/posts', (string) json_encode(array_column(ctp_test_http_calls(), 'url'), JSON_UNESCAPED_SLASHES));
    }

    public function testOneFailingRequestDoesNotHideTheOthers(): void
    {
        ctp_test_queue_raw_http('{"message":"Forbidden"}', 403);
        ctp_test_queue_http(['resources' => [], 'resourceTypes' => []]);
        ctp_test_queue_http([]);
        ctp_test_queue_http([['name' => 'x']]);

        $rows = ConnectionCheck::run($this->client(), false);

        $this->assertSame('error', $rows[0]['state']);
        $this->assertStringContainsString('403', $rows[0]['detail']);
        $this->assertSame('ok', $rows[3]['state']);
    }

    public function testAnUnreachableInstanceAbortsTheCheck(): void
    {
        ctp_test_queue_http_error('Could not resolve host');
        $this->expectException(UnavailableException::class);

        ConnectionCheck::run($this->client(), false);
    }

    private function client(): Client
    {
        return new Client('https://example.church.tools', 'token');
    }
}

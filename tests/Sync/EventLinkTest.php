<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Sync\EventLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventLinkTest extends TestCase
{
    #[DataProvider('usable')]
    public function testKeepsWhatVisitorsCanOpen(string $url): void
    {
        $this->assertSame($url, EventLink::forVisitors(" {$url}\n"));
    }

    public static function usable(): array
    {
        return array_map(static fn (string $url): array => [$url], [
            'https://example.test/mehr?a=1&b=2#oben',
            'http://example.test',
            'https://beispiel.church.tools/publicgroup/31',
            'https://beispiel.church.tools/publicgroup/31?hash=abc#/',
            'https://beispiel.krz.tools/grouphomepage/AbC123',
            // Kein Instanzname, sondern die Website des Herstellers bzw. ein fremder Host.
            'https://church.tools/preise',
            'https://church.tools.example.test/groups/1',
        ]);
    }

    #[DataProvider('unusable')]
    public function testDropsEverythingElse(mixed $link): void
    {
        $this->assertSame('', EventLink::forVisitors($link));
    }

    public static function unusable(): array
    {
        return array_map(static fn (mixed $link): array => [$link], [
            null,
            '',
            ['https://example.test'],
            'example.test/mehr',
            '//example.test/mehr',
            '/groups/31',
            'javascript:alert(1)',
            'data:text/html,x',
            'ftp://example.test/x',
            'https://example.test/mit leerzeichen',
            "https://example.test/\x00x",
            'https://gemeinde.test@example.test/',
            'https://beispiel.church.tools',
            'https://beispiel.church.tools/groups/31/dashboard',
            'https://BEISPIEL.CHURCH.TOOLS./groups/31',
            'https://beispiel.church.tools:443/?q=churchcal',
            'https://beispiel.krz.tools/calendar',
            'https://beispiel.church.tools/publicgroup/',
            'https://beispiel.church.tools/intern/publicgroup/31',
            'https://beispiel.church.tools/publicgroup/31/../../groups/1',
            'https://beispiel.church.tools/publicgroup/31/%2e%2e/%2e%2e/groups/1',
            'https://beispiel.church%2Etools/groups/1',
        ]);
    }

    public function testAnAddressLongerThanTheColumnIsDroppedNotCut(): void
    {
        $base = 'https://example.test/';
        $fits = $base . str_repeat('a', EventLink::MAX_LENGTH - strlen($base));

        $this->assertSame($fits, EventLink::forVisitors($fits));
        $this->assertSame('', EventLink::forVisitors($fits . 'a'));
    }
}

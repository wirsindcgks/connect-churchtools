<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\EventsEndpoint;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Die Wahl eines Tags im Filter (2.3) darf nur innerhalb dessen waehlen, was
 * die Liste zeigt - und nie mit einer breiteren Antwort enden.
 */
final class EventsEndpointTagTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_set_option('ctp_settings', ['tags' => [
            4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => true],
            7 => ['name' => 'intern', 'color' => 'basic', 'enabled' => false],
            9 => ['name' => 'Familie', 'color' => 'blue', 'enabled' => true],
        ]]);
    }

    /** @param int[] $tagIds */
    private function narrow(array $tagIds, int $tag): array
    {
        $method = new ReflectionMethod(EventsEndpoint::class, 'narrowToTag');

        return $method->invoke(new EventsEndpoint(), $tagIds, $tag);
    }

    public function testNoChoiceKeepsTheListAsItIs(): void
    {
        $this->assertSame([], $this->narrow([], 0));
        $this->assertSame([4, 9], $this->narrow([4, 9], 0));
    }

    public function testAChoiceInsideTheListNarrowsToIt(): void
    {
        $this->assertSame([9], $this->narrow([], 9));
        $this->assertSame([4], $this->narrow([4, 9], 4));
    }

    /**
     * Ein Tag ausserhalb der Einschraenkung oder ein nicht angehakter ergibt
     * „nichts trifft", nicht die Liste ohne Tag-Filter.
     */
    public function testAChoiceOutsideTheListMatchesNothing(): void
    {
        $this->assertSame([0], $this->narrow([4], 9));
        $this->assertSame([0], $this->narrow([], 7));
        $this->assertSame([0], $this->narrow([0], 4));
    }

    private function requested(string $rawTags, int $tag): array
    {
        $method = new ReflectionMethod(EventsEndpoint::class, 'requestedTagIds');

        return $method->invoke(new EventsEndpoint(), $rawTags, $tag);
    }

    /**
     * Der Eingang aus dem Netz: Leer ist „nicht eingeschraenkt", alles andere
     * wird gegen die Haken geschnitten - auch Unsinn und die [0] einer Liste,
     * deren Attribut nichts traf, bleiben „nichts trifft".
     */
    public function testRequestParametersAreCutToTheCheckedTags(): void
    {
        $this->assertSame([], $this->requested('', 0));
        $this->assertSame([], $this->requested('  ', 0));
        $this->assertSame([4, 9], $this->requested('4,9', 0));
        $this->assertSame([4], $this->requested('4,7', 0));
        $this->assertSame([0], $this->requested('7', 0));
        $this->assertSame([0], $this->requested('0', 0));
        $this->assertSame([0], $this->requested('abc', 0));
        $this->assertSame([9], $this->requested('', 9));
        $this->assertSame([0], $this->requested('4', 9));
        $this->assertSame([0], $this->requested('', 7));
    }
}

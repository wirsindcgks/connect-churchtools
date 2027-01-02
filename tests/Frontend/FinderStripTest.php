<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\FinderStrip;
use PHPUnit\Framework\TestCase;

final class FinderStripTest extends TestCase
{
    private const PLAIN = 'ctp-events__finder-strip';

    private const MANY = 'ctp-events__finder-strip ctp-events__finder-strip--many';

    public function testASingleRowStripAlreadyScrollsFromTheStart(): void
    {
        $this->assertSame(
            'ctp-events__finder-strip ctp-events__finder-strip--nowrap ctp-events__finder-strip--scroll'
                . ' ctp-events__finder-strip--start',
            FinderStrip::classes([str_repeat('a', 200)], true)
        );
    }

    public function testAShortRowIsLeftToWrap(): void
    {
        $this->assertSame(self::PLAIN, FinderStrip::classes(['Alle', 'Gottesdienst', 'Jugend']));
    }

    public function testALongRowIsMarked(): void
    {
        $this->assertSame(
            self::MANY,
            FinderStrip::classes(['Alle', 'Gottesdienst', 'Jugendabend', 'Kinderkirche', 'Seniorenkreis', 'Chorprobe'])
        );
    }

    public function testUmlautsCountAsOneCharacter(): void
    {
        $this->assertSame(self::PLAIN, FinderStrip::classes($this->labels('ü', 6)));
    }

    public function testExactlyOnTheThresholdIsNotMany(): void
    {
        // Neun Knoepfe mit zusammen 46 Zeichen: 46 * 9 + 9 * 34 = 720.
        $this->assertSame(self::PLAIN, FinderStrip::classes($this->labels('a', 6)));
        $this->assertSame(self::MANY, FinderStrip::classes($this->labels('a', 7)));
    }

    /**
     * Acht Beschriftungen mit je fuenf Zeichen und eine neunte mit `$last`.
     *
     * @return list<string>
     */
    private function labels(string $character, int $last): array
    {
        return [...array_fill(0, 8, str_repeat($character, 5)), str_repeat($character, $last)];
    }
}

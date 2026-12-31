<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\DetailSlug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `<name>-<id>` fuer Einzelseiten. Was sanitize_title() aus Umlauten und
 * nichtlateinischen Zeichen macht, prueft die Integrationsreihe; der Stub hier
 * laesst sie nur fallen.
 */
final class DetailSlugTest extends TestCase
{
    public function testTheSlugEndsInTheId(): void
    {
        $this->assertSame('hauskreis-nord-269', DetailSlug::build('Hauskreis Nord', 269, 'gruppe'));
        $this->assertSame(['title' => 'hauskreis-nord', 'id' => 269], DetailSlug::parse('hauskreis-nord-269'));
    }

    public function testWithoutAReadableNameTheFallbackStandsIn(): void
    {
        $this->assertSame('gruppe-7', DetailSlug::build('', 7, 'gruppe'));
        $this->assertSame('gruppe-7', DetailSlug::build('Хор', 7, 'gruppe'));
        $this->assertStringNotContainsString('%', DetailSlug::build('100% dabei', 7, 'gruppe'));
    }

    /** Eine reine Zahl ist die Seitennummer eines langen Inhalts. */
    #[DataProvider('foreignSlugs')]
    public function testWhatIsNotOurShapeIsNotParsed(string $slug): void
    {
        $this->assertNull(DetailSlug::parse($slug));
    }

    public static function foreignSlugs(): array
    {
        return [['2'], ['anmeldung'], ['hauskreis-0'], ['-5'], ["hauskreis-5\n"]];
    }
}

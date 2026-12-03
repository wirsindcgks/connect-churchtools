<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\TagList;
use PHPUnit\Framework\TestCase;

/**
 * Die Termin-Tags (2.3): Liste aus ChurchTools, Auswahl im Reiter „Tags",
 * Spaltenform und die Uebersetzung des Attributs `tags`.
 */
final class TagListTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
    }

    private function storeTags(): void
    {
        ctp_test_set_option('ctp_settings', ['tags' => [
            4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => true],
            7 => ['name' => 'intern', 'color' => 'basic', 'enabled' => false],
            9 => ['name' => 'Familie', 'color' => 'blue', 'enabled' => true],
        ]]);
    }

    /**
     * Name und Farbe kommen bei jedem Abgleich neu aus ChurchTools, der Haken
     * bleibt. Ein dort geloeschter Tag faellt heraus, ein neuer kommt
     * unangehakt dazu.
     */
    public function testMergeKeepsTheCheckmarkAndTakesEverythingElseFromChurchTools(): void
    {
        $merged = TagList::merge(
            [4 => ['name' => 'Freizeiten', 'color' => 'red', 'enabled' => true], 5 => ['name' => 'alt', 'color' => 'basic', 'enabled' => true]],
            [
                ['id' => 4, 'name' => 'Freizeit', 'color' => 'green', 'description' => null, 'count' => 3],
                ['id' => 8, 'name' => 'Abendmahl', 'color' => 'purple', 'count' => 0],
            ]
        );

        $this->assertSame([
            8 => ['name' => 'Abendmahl', 'color' => 'purple', 'enabled' => false],
            4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => true],
        ], $merged);
    }

    /**
     * Die Farbe wird zum Teil eines Klassennamens - nur Werte aus der Liste
     * kommen durch. Ein Name ohne Inhalt ist kein Tag.
     */
    public function testMergeAllowsOnlyKnownColorsAndDropsNamelessTags(): void
    {
        $merged = TagList::merge([], [
            ['id' => 1, 'name' => 'A', 'color' => 'red" onmouseover="x'],
            ['id' => 2, 'name' => '   ', 'color' => 'blue'],
            ['id' => 0, 'name' => 'ohne ID'],
            ['id' => 3, 'name' => '<b>Fett</b>'],
            'kein Array',
        ]);

        $this->assertSame([
            1 => ['name' => 'A', 'color' => 'basic', 'enabled' => false],
            3 => ['name' => 'Fett', 'color' => 'basic', 'enabled' => false],
        ], $merged);
    }

    /**
     * Wie bei Kalendern und Raeumen: Eine leere Antwort nimmt keine Haken mit.
     */
    public function testAnEmptyAnswerKeepsTheStoredList(): void
    {
        $this->storeTags();
        ctp_test_queue_http([]);

        $result = TagList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSame('empty', $result['status']);
        $this->assertCount(3, Settings::get()['tags']);
        $this->assertTrue(Settings::get()['tags'][4]['enabled']);
    }

    public function testRefreshAsksForTheAppointmentTags(): void
    {
        ctp_test_queue_http([['id' => 4, 'name' => 'Freizeit', 'color' => 'green']]);

        $result = TagList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSame('updated', $result['status']);
        $this->assertStringContainsString('/api/tags/appointment', ctp_test_http_calls()[0]['url']);
        $this->assertSame(['name' => 'Freizeit', 'color' => 'green', 'enabled' => false], Settings::get()['tags'][4]);
    }

    public function testEnabledListsOnlyCheckedTagsByName(): void
    {
        $this->storeTags();

        $this->assertSame([9, 4], TagList::enabledIds());
        $this->assertSame(['id' => 9, 'name' => 'Familie', 'color' => 'blue'], array_values(TagList::enabled())[0]);
    }

    /**
     * Am Termin erscheinen nur angehakte Tags, in der Reihenfolge der Liste.
     */
    public function testForEventShowsOnlyCheckedTags(): void
    {
        $this->storeTags();

        $this->assertSame(['Familie', 'Freizeit'], array_column(TagList::forEvent(',4,7,9,'), 'name'));
        $this->assertSame([], TagList::forEvent(',7,'));
        $this->assertSame([], TagList::forEvent(''));
    }

    /**
     * Das Komma auf beiden Seiten ist das, was die Abfrage exakt macht
     * ('%,4,%' trifft nicht die 14). Sortiert, damit dieselben Tags in
     * anderer Reihenfolge keine Aenderung sind.
     */
    public function testEncodeIdsIsStableAndBracketedByCommas(): void
    {
        $this->assertSame(',4,14,', TagList::encodeIds([14, 4, 4, 0, -2]));
        $this->assertSame(TagList::encodeIds([4, 14]), TagList::encodeIds([14, 4]));
        $this->assertSame('', TagList::encodeIds([]));
        $this->assertSame([4, 14], TagList::decodeIds(',4,14,'));
        $this->assertSame([], TagList::decodeIds(''));
    }

    /**
     * Mehr Tags, als in die Spalte (VARCHAR 255) passen, kappen ganze IDs am
     * Ende - nie mitten in einer, und das Ergebnis bleibt von Kommas umrahmt.
     */
    public function testEncodeIdsFitsTheColumn(): void
    {
        $encoded = TagList::encodeIds(range(1000, 1100));

        $this->assertLessThanOrEqual(255, strlen($encoded));
        $this->assertStringStartsWith(',1000,1001,', $encoded);
        $this->assertStringEndsWith(',', $encoded);
        $this->assertSame(range(1000, 1000 + count(TagList::decodeIds($encoded)) - 1), TagList::decodeIds($encoded));
    }

    public function testResolveRefsAcceptsNamesAndIds(): void
    {
        $this->storeTags();

        $this->assertSame([4, 9], TagList::resolveRefs(['freizeit', ' 9 ']));
        $this->assertSame([], TagList::resolveRefs(['', '  ']));
    }

    /**
     * Ein genannter, aber nicht angehakter oder unbekannter Tag ergibt „nichts
     * trifft" - nie „alle Termine".
     */
    public function testResolveRefsNeverWidensToAllEvents(): void
    {
        $this->storeTags();

        $this->assertSame([0], TagList::resolveRefs(['intern']));
        $this->assertSame([0], TagList::resolveRefs(['7']));
        $this->assertSame([0], TagList::resolveRefs(['gibt es nicht']));
    }

    public function testEnabledOnlyKeepsTheNoMatchSentinel(): void
    {
        $this->storeTags();

        $this->assertSame([], TagList::enabledOnly([]));
        $this->assertSame([0], TagList::enabledOnly([0]));
        $this->assertSame([0], TagList::enabledOnly([7]));
        $this->assertSame([4], TagList::enabledOnly([4, 7]));
    }
}

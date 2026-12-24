<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\EventSlug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die sprechende Adresse eines Termins wird gebaut *und* wieder gelesen — und
 * beide Richtungen müssen zueinander passen, sonst zeigt eine Adresse, die das
 * Plugin selbst in jede Kachel schreibt, auf eine 404. Genau darauf zielen die
 * Rundreise-Tests hier.
 *
 * Exakte Zeichenketten werden nur an ASCII-Titeln geprüft: Der
 * sanitize_title()-Ersatz der Testumgebung bildet Umlaute anders ab als
 * WordPress (und WordPress selbst je nach Sprache verschieden), siehe den
 * Kommentar am Stub in tests/bootstrap.php.
 */
final class EventSlugTest extends TestCase
{
    public function testBuildsTitleAndDate(): void
    {
        $this->assertSame(
            'gottesdienst-06-09-2026',
            EventSlug::forEvent(['title' => 'Gottesdienst', 'start_date' => '2026-09-06 10:30:00'])
        );
    }

    /**
     * Mit „Dienste im Termintitel" trägt `title` den Namen des Predigers; die
     * Adresse darf davon nicht abhängen.
     */
    public function testUsesTheBaseTitleWhenThereIsOne(): void
    {
        $event = ['title' => 'Gottesdienst mit Max Muster', 'base_title' => 'Gottesdienst', 'start_date' => '2026-09-06 10:30:00'];

        $this->assertSame('gottesdienst-06-09-2026', EventSlug::forEvent($event));
        $this->assertTrue(EventSlug::matchesTitle($event, 'gottesdienst'));
        $this->assertFalse(EventSlug::matchesTitle($event, 'gottesdienst-mit-max-muster'));
    }

    public function testRowsWithoutABaseTitleFallBackToTheTitle(): void
    {
        $event = ['title' => 'Gottesdienst', 'base_title' => '', 'start_date' => '2026-09-06 10:30:00'];

        $this->assertSame('gottesdienst-06-09-2026', EventSlug::forEvent($event));
        $this->assertTrue(EventSlug::matchesTitle($event, 'gottesdienst'));
    }

    public function testDropsPunctuationTheWayWordPressDoes(): void
    {
        $this->assertSame(
            'kindergottesdienst-schatzinsel-06-09-2026',
            EventSlug::forEvent(['title' => 'Kindergottesdienst "Schatzinsel"', 'start_date' => '2026-09-06 10:30:00'])
        );
    }

    /**
     * Ein Titel, aus dem sanitize_title() nichts übrig lässt, ergäbe einen
     * Slug, der nur aus dem Datum besteht — und den könnte parse() nicht mehr
     * als Titel plus Datum lesen. Der Ersatzname hält die Form.
     */
    public function testATitleThatSanitizesToNothingStillYieldsAReadableSlug(): void
    {
        $slug = EventSlug::forEvent(['title' => '!!!', 'start_date' => '2026-09-06 10:30:00']);

        $this->assertSame('termin-06-09-2026', $slug);
        $this->assertNotNull(EventSlug::parse($slug));
    }

    public function testParseReadsTitleAndDateBack(): void
    {
        $this->assertSame(
            ['title' => 'gottesdienst', 'date' => '2026-09-06'],
            EventSlug::parse('gottesdienst-06-09-2026')
        );
    }

    /**
     * Der Titel darf selbst wie ein Datum aussehen — der gierige Teil des
     * Ausdrucks nimmt alles bis zu den *letzten* drei Zahlengruppen.
     */
    public function testTheDateIsReadFromTheEndNotTheStart(): void
    {
        $this->assertSame(
            ['title' => 'rueckblick-01-02-2025', 'date' => '2026-09-06'],
            EventSlug::parse('rueckblick-01-02-2025-06-09-2026')
        );
    }

    #[DataProvider('notASlugProvider')]
    public function testRejectsWhatIsNotOneOfOurSlugs(string $slug, string $why): void
    {
        $this->assertNull(EventSlug::parse($slug), $why);
    }

    public static function notASlugProvider(): array
    {
        return [
            'ohne Datum' => ['gottesdienst', 'Ein Seitenslug ohne Datum gehört WordPress, nicht uns.'],
            'nur Datum' => ['06-09-2026', 'Ohne Titelteil ist es keiner unserer Slugs.'],
            'Datum unvollständig' => ['gottesdienst-6-9-2026', 'Zweistellig ist die Form, die forEvent() baut.'],
            // Ohne diese Prüfung liefe eine erfundene Adresse in eine
            // Datumsabfrage statt in eine 404.
            'Tag gibt es nicht' => ['sommerfest-31-02-2026', 'Den 31. Februar hat kein Jahr.'],
            'Monat gibt es nicht' => ['sommerfest-01-13-2026', 'Einen 13. Monat auch nicht.'],
            'leer' => ['', 'Leer ist nichts.'],
        ];
    }

    #[DataProvider('roundTripProvider')]
    public function testAnyTitleSurvivesTheRoundTrip(string $title): void
    {
        $event = ['title' => $title, 'start_date' => '2026-09-06 19:30:00'];
        $parsed = EventSlug::parse(EventSlug::forEvent($event));

        $this->assertNotNull($parsed, 'Jeder gebaute Slug muss wieder lesbar sein.');
        $this->assertSame('2026-09-06', $parsed['date']);
        $this->assertTrue(
            EventSlug::matchesTitle($event, $parsed['title']),
            'Der zerlegte Titelteil muss denselben Termin wiederfinden.'
        );
    }

    public static function roundTripProvider(): array
    {
        return [
            ['Gottesdienst'],
            ['Kindergottesdienst "Schatzinsel"'],
            ['Treff am Mittwoch'],
            ['Kinderferienprogramm: Royal Rangers'],
            ['Gebet für Israel'],
            ['Männerfrühstück'],
            ['Ehe-Kurs 2026'],
            ['Rückblick 01-02-2025'],
            ['!!!'],
            ['   '],
        ];
    }

    /**
     * Zwei Termine desselben Tages mit verschiedenen Titeln dürfen sich nicht
     * gegenseitig treffen — sonst führte eine Adresse auf den falschen Termin.
     */
    public function testMatchesTitleTellsTwoEventsOfTheSameDayApart(): void
    {
        $service = ['title' => 'Gottesdienst'];
        $prayer = ['title' => 'Gebet'];

        $this->assertTrue(EventSlug::matchesTitle($service, 'gottesdienst'));
        $this->assertFalse(EventSlug::matchesTitle($prayer, 'gottesdienst'));
    }

    /** @return array<int, array<string, mixed>> */
    private function sunday(): array
    {
        return [
            ['ct_event_id' => 100, 'title' => 'Gottesdienst', 'start_date' => '2026-09-06 09:00:00'],
            ['ct_event_id' => 101, 'title' => 'Gottesdienst', 'start_date' => '2026-09-06 11:00:00'],
            ['ct_event_id' => 102, 'title' => 'Gottesdienst', 'start_date' => '2026-09-06 11:00:00'],
            ['ct_event_id' => 103, 'title' => 'Gebet', 'start_date' => '2026-09-06 11:00:00'],
            ['ct_event_id' => 100, 'title' => 'Gottesdienst', 'start_date' => '2026-09-13 09:00:00'],
        ];
    }

    public function testOnlyLaterEventsOfTheSameNameAndDayGetASuffix(): void
    {
        $this->assertSame(
            ['101:2026-09-06 11:00:00' => '1100', '102:2026-09-06 11:00:00' => '1100-102'],
            EventSlug::suffixes($this->sunday())
        );
    }

    /** Hin und zurück: Jede Adresse führt auf genau ihren Termin. */
    public function testEveryAddressLeadsBackToItsOwnEvent(): void
    {
        $events = $this->sunday();
        $suffixes = EventSlug::suffixes($events);
        $slugs = [];

        foreach ($events as $event) {
            $slug = EventSlug::forEvent($event, $suffixes[EventSlug::eventKey($event)] ?? '');
            $slugs[] = $slug;
            $parsed = EventSlug::parse($slug);

            $hits = array_values(array_filter($events, static fn (array $candidate): bool =>
                str_starts_with($candidate['start_date'], $parsed['date'])
                && EventSlug::matchesTitle($candidate, $parsed['title'])
                && EventSlug::matchesSuffix($candidate, $parsed)));

            $this->assertSame($event, $hits[0], $slug);
        }

        $this->assertSame($slugs, array_unique($slugs));
    }

    public function testAnImpossibleTimeIsNotOurAddress(): void
    {
        $this->assertNull(EventSlug::parse('gottesdienst-06-09-2026-2500'));
        $this->assertNull(EventSlug::parse('gottesdienst-06-09-2026-1175'));
    }
}

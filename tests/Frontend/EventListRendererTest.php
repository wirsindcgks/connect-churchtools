<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\EventListRenderer;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class EventListRendererTest extends TestCase
{
    /**
     * primeAttachmentCache() holt die Bilder einer Seite in einem Zug in den
     * Objekt-Cache und spart damit zwei Abfragen je Bild (55 auf 5 bei 26
     * Bildern, gemessen gegen die Testumgebung). Dafuer ruft es
     * _prime_post_caches() auf - eine Kernfunktion, die WordPress zwar in jeder
     * WP_Query selbst benutzt, deren fuehrender Unterstrich aber sagt: nicht
     * Teil der oeffentlichen API.
     *
     * Faellt sie irgendwann weg, darf daraus kein Fatal Error auf jeder Seite
     * mit Terminen werden - ohne sie werden die Bilder eben wieder einzeln
     * nachgeschlagen. Dieser Bootstrap definiert sie nicht (er stubbt nur, was
     * die getesteten Klassen wirklich brauchen), der Test laeuft hier also
     * genau in dem Zustand, gegen den die Absicherung schuetzt.
     */
    public function testAttachmentPrimingSurvivesAMissingCoreHelper(): void
    {
        $this->assertFalse(
            function_exists('_prime_post_caches'),
            'Sobald der Bootstrap diese Funktion stubbt, prueft dieser Test nicht mehr, was er pruefen soll.'
        );

        $method = new ReflectionMethod(EventListRenderer::class, 'primeAttachmentCache');

        $method->invoke(null, [
            ['ct_calendar_id' => 7, 'attachment_id' => 42],
            ['ct_calendar_id' => 7, 'attachment_id' => 0],
        ], [
            7 => ['default_image_id' => 99],
        ]);

        // Kein Fatal Error bis hierher ist das Ergebnis.
        $this->addToAssertionCount(1);
    }

    /**
     * Ohne importierten Anhang darf die ChurchTools-Adresse nicht ersatzweise
     * ausgeliefert werden: Der Import laedt mit download_url() und damit ohne
     * Anmeldung, genau wie der Browser eines Besuchers. Was dort scheiterte,
     * scheitert auch dort. Der frueher hier stehende Rueckfall lieferte ein
     * garantiert kaputtes Bild und verhinderte zugleich das Standardbild des
     * Kalenders - und selbst eine ladende Adresse hiesse, dass Besucher von
     * der ChurchTools-Domain laden.
     */
    public function testDropsTheRemoteImageUrlWhenNothingWasImported(): void
    {
        $method = new ReflectionMethod(EventListRenderer::class, 'withCalendarMeta');
        $renderer = new EventListRenderer();

        $events = $method->invoke($renderer, [[
            'id' => 1,
            'ct_event_id' => 6781,
            'ct_calendar_id' => 32,
            'title' => 'Kindergottesdienst',
            'subtitle' => '',
            'description' => '',
            'start_date' => '2026-09-06 10:30:00',
            'end_date' => '2026-09-06 12:00:00',
            'all_day' => 0,
            'location' => '',
            'image_url' => 'https://musterkirche.church.tools/images/9244/abc?w=1600&h=1600&fit=max',
            'attachment_id' => 0,
        ]], 'none', []);

        $this->assertSame('', $events[0]['image_url']);
        $this->assertSame('', $events[0]['image_srcset']);
    }

    /**
     * Ob „Weitere Informationen" und der Kartenlink erscheinen, entscheidet
     * sich hier: Ausgeschaltet bekommt keine Vorlage eine Adresse.
     */
    public function testLinkAndMapAddressAreEmptyUntilSwitchedOn(): void
    {
        $method = new ReflectionMethod(EventListRenderer::class, 'withCalendarMeta');
        $event = [
            'id' => 1,
            'ct_event_id' => 6781,
            'ct_calendar_id' => 32,
            'title' => 'Freizeit',
            'subtitle' => '',
            'description' => '',
            'start_date' => '2026-09-06 10:30:00',
            'end_date' => '2026-09-06 12:00:00',
            'all_day' => 0,
            'location' => 'Freibad',
            'location_data' => '{"street":"Badstraße 1"}',
            'link_url' => 'https://example.test/mehr',
            'image_url' => '',
            'attachment_id' => 0,
        ];

        ctp_test_set_option('ctp_settings', []);
        $off = $method->invoke(new EventListRenderer(), [$event], 'none', [])[0];
        $this->assertSame(['', ''], [$off['link_url'], $off['map_url']]);

        ctp_test_set_option('ctp_settings', ['detail_link_enabled' => true, 'map_link_enabled' => true]);
        $on = $method->invoke(new EventListRenderer(), [$event], 'none', [])[0];
        ctp_test_reset_options();

        $this->assertSame('https://example.test/mehr', $on['link_url']);
        $this->assertStringEndsWith(rawurlencode('Badstraße 1'), $on['map_url']);
    }
}

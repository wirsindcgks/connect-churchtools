<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\MapLink;
use PHPUnit\Framework\TestCase;

final class MapLinkTest extends TestCase
{
    private const SEARCH = 'https://www.google.com/maps/search/?api=1&query=';

    protected function setUp(): void
    {
        ctp_test_reset_options();
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
    }

    public function testAnAddressWithAStreetIsSearchedByNameAndAddress(): void
    {
        $this->assertSame(
            self::SEARCH . rawurlencode('Freibad & Café, Badstraße 1, 12345 Musterstadt'),
            MapLink::forAddress([
                'name' => 'Freibad & Café',
                'street' => 'Badstraße 1',
                'zip' => '12345',
                'city' => 'Musterstadt',
                'latitude' => '49.1',
                'longitude' => '8.2',
            ])
        );
    }

    public function testWithoutAStreetTheCoordinatesDecide(): void
    {
        $this->assertSame(
            self::SEARCH . '49.1%2C8.2',
            MapLink::forAddress(['name' => 'Waldhütte', 'city' => 'Musterstadt', 'latitude' => '49.1', 'longitude' => '8.2'])
        );
    }

    /** Ein Ortsname allein faende auf der Karte irgendeinen Ort. */
    public function testAPlaceWithoutStreetOrCoordinatesGetsNoLink(): void
    {
        $this->assertSame('', MapLink::forAddress([]));
        $this->assertSame('', MapLink::forAddress(['name' => 'Gemeindehaus', 'city' => 'Musterstadt']));
        $this->assertSame('', MapLink::forAddress(['latitude' => '49.1']));
        $this->assertSame('', MapLink::forAddress(['latitude' => 'x', 'longitude' => 'y']));
    }

    public function testTheEventsOwnAddressIsUsed(): void
    {
        $event = ['location' => 'Freibad', 'location_at_church' => 0, 'location_data' => '{"street":"Badstraße 1"}'];

        $this->assertSame(self::SEARCH . rawurlencode('Badstraße 1'), MapLink::forEvent($event));
        $this->assertSame('', MapLink::forEvent(['location' => ''] + $event), 'ohne sichtbaren Ort kein Link');
        $this->assertSame('', MapLink::forEvent(['location_data' => ''] + $event));
        $this->assertSame('', MapLink::forEvent(['location_data' => 'kein json'] + $event));
    }

    public function testARoomPointsToTheChurch(): void
    {
        $event = ['location' => 'Saal 1', 'location_at_church' => 1, 'location_data' => ''];
        $this->assertSame('', MapLink::forEvent($event));

        ctp_test_set_option('ctp_church_address', ['name' => 'Musterkirche', 'street' => 'Hauptstraße 1', 'zip' => '12345', 'city' => 'Musterstadt']);

        $this->assertSame(
            self::SEARCH . rawurlencode('Musterkirche, Hauptstraße 1, 12345 Musterstadt'),
            MapLink::forEvent($event)
        );
    }
}

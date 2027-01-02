<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\RoomsTab;
use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Sync\ResourceList;
use ChurchToolsPlugin\Sync\RoomLookup;
use PHPUnit\Framework\TestCase;

/**
 * Der Reiter „Raeume": links Kacheln mit Schalter und die Auswahl, was bei
 * mehreren Raeumen gilt, rechts die Vorschau.
 */
final class RoomsPageTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_attachments();
        ctp_test_install_wpdb();
        $GLOBALS['ctp_test_caps'] = ['manage_options'];
        $this->rooms([7 => ['name' => 'Saal', 'enabled' => true, 'sort_key' => 1]]);
        ctp_test_set_option(ResourceList::FETCHED_OPTION, '2026-03-02 10:00:00');
    }

    protected function tearDown(): void
    {
        unset($_GET['page'], $_GET['tab']);
    }

    public function testTwoCardsAndThePreviewWithSavingAsTheOnlyMainAction(): void
    {
        $html = $this->renderTab('rooms');

        $this->assertSame(2, substr_count($html, '<div class="ctp-panel">'));
        $this->assertSame(1, substr_count($html, 'ctp-split__aside'));
        // Ausser der Speicherleiste (submit_button, hier ein leerer Stub) traegt
        // nur der offene Reiter die Klasse.
        $this->assertSame(0, substr_count($this->withoutTabs($html), 'button-primary'));
        $this->assertStringContainsString('ctp-save-bar', $html);
        $this->assertStringContainsString('name="ctp_settings[rooms_mode]"', $html);
    }

    public function testTheLoadButtonSitsInTheCardNextToItsState(): void
    {
        $html = $this->renderTab('rooms');

        $this->assertStringContainsString('<button type="button" class="button" id="ctp-fetch-resources">', $html);
        $this->assertStringContainsString('dashicons-image-rotate" aria-hidden="true"', $html);
        $this->assertStringContainsString('Zuletzt geladen: ', $html);
        $this->assertSame(1, substr_count($html, 'class="description"'), 'Hoechstens ein Satz Erklaerung.');
    }

    public function testEachRoomIsAClickableTileWithItsHiddenZero(): void
    {
        $this->rooms([7 => ['name' => 'Saal <b>', 'enabled' => true, 'sort_key' => 1]]);
        $html = $this->renderTab('rooms');
        $name = preg_quote('name="ctp_settings[resources][7][enabled]"', '/');

        $this->assertMatchesRegularExpression(
            '/<li>.*?type="hidden"\s+' . $name . '\s+value="0".*?<label for="ctp-resource-7" class="ctp-tile">\s+<input\s+type="checkbox"\s+id="ctp-resource-7"\s+' . $name . '\s+value="1".*?Saal &lt;b&gt;.*?<\/label>\s+<\/li>/s',
            $html
        );
        $this->assertStringNotContainsString('Saal <b>', $html);
        $this->assertStringContainsString('ctp-tile__icon', $html);
        $this->assertStringNotContainsString('ctp-tile-grid--compact', $html);
    }

    public function testManyRoomsGetCompactTilesWithoutIcon(): void
    {
        $rooms = [];
        for ($id = 1; $id <= 13; $id++) {
            $rooms[$id] = ['name' => 'Raum ' . $id, 'enabled' => false, 'sort_key' => $id];
        }
        $this->rooms($rooms);
        $html = $this->renderTab('rooms');

        $this->assertStringContainsString('ctp-tile-grid ctp-tile-grid--compact', $html);
        $this->assertStringNotContainsString('ctp-tile__icon', $html);
        $this->assertSame(6, substr_count($html, 'class="ctp-chip"'), 'Die Vorschau bietet hoechstens sechs an.');
    }

    public function testThePreviewStartsWithTheEnabledRoomsBookedAndNothingItCanSave(): void
    {
        $this->rooms([
            1 => ['name' => 'Foyer', 'enabled' => false, 'sort_key' => 1],
            2 => ['name' => 'Saal', 'enabled' => true, 'sort_key' => 2],
            3 => ['name' => 'Küche', 'enabled' => true, 'sort_key' => 3],
        ], RoomLookup::MODE_ALL);
        $html = $this->renderTab('rooms');

        preg_match_all('/<button type="button" class="ctp-chip" aria-pressed="(true|false)" data-room="(\d+)">/', $html, $chips);
        $this->assertSame(['2', '3', '1'], $chips[2]);
        $this->assertSame(['true', 'true', 'false'], $chips[1]);
        $this->assertStringContainsString('data-empty="Kein Ort">Saal, Küche</span>', $html);
        preg_match('/<div class="ctp-panel ctp-split__aside.*?<div class="ctp-save-bar">/s', $html, $aside);
        $this->assertStringNotContainsString('name="', $aside[0] ?? 'name="');
    }

    public function testThePreviewSaysSoWhenNoRoomWouldBeNamed(): void
    {
        $this->rooms([
            2 => ['name' => 'Saal', 'enabled' => true, 'sort_key' => 2],
            3 => ['name' => 'Küche', 'enabled' => true, 'sort_key' => 3],
        ]);
        $html = $this->renderTab('rooms');

        $this->assertStringContainsString('ctp-room-preview__place is-empty', $html);
        $this->assertStringContainsString('data-empty="Kein Ort">Kein Ort</span>', $html);
    }

    /** Dieselben Faelle prueft der Browsertest an der Rechnung in admin.js. */
    public function testThePreviewFollowsTheSyncRule(): void
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/room-location-cases.json'), true);
        $rooms = [];
        foreach ($data['rooms'] as $room) {
            $rooms[$room['id']] = $room;
        }

        foreach ($data['cases'] as $case) {
            foreach ([RoomLookup::MODE_ALL, RoomLookup::MODE_SINGLE, RoomLookup::MODE_EXCLUSIVE] as $mode) {
                $this->assertSame(
                    $case[$mode],
                    RoomsTab::previewLocation($rooms, $case['booked'], $mode),
                    $mode . ' ' . implode(',', $case['booked'])
                );
            }
        }
    }

    public function testWithoutRoomsThereIsNoPreviewAndNoSecondCard(): void
    {
        $this->rooms([]);
        $html = $this->renderTab('rooms');

        $this->assertSame(1, substr_count($html, '<div class="ctp-panel">'));
        $this->assertStringNotContainsString('ctp-split', $html);
        $this->assertStringNotContainsString('ctp-room-preview', $html);
    }

    public function testWithoutEventsThereIsNoBar(): void
    {
        $this->assertNull(RoomsTab::locationPercent());
        $this->assertStringContainsString('id="ctp-rooms-meter" aria-hidden="true" hidden>', $this->renderTab('rooms'));
    }

    /** @param array<int, array<string, mixed>> $rooms */
    private function rooms(array $rooms, string $mode = RoomLookup::MODE_SINGLE): void
    {
        ctp_test_set_option('ctp_settings', ['resources' => $rooms, 'rooms_mode' => $mode]);
    }

    private function renderTab(string $tab): string
    {
        $_GET['page'] = 'churchtools-plugin-events';
        $_GET['tab'] = $tab;

        ob_start();
        (new SettingsPage())->renderPage();

        return (string) ob_get_clean();
    }

    /** Der offene Reiter traegt `button-primary` und zaehlt hier nicht. */
    private function withoutTabs(string $html): string
    {
        return preg_replace('/<nav class="ctp-tabnav".*?<\/nav>/s', '', $html) ?? '';
    }
}

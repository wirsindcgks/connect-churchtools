<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\Installer;
use PHPUnit\Framework\TestCase;

/**
 * Die Raumangabe entsteht beim Sync und steht danach als Wert in der
 * Termintabelle. Ohne einen Lauf ausser der Reihe bliebe eine geaenderte
 * Auswahl bis zum naechsten planmaessigen Abgleich wirkungslos - gemeldet als
 * „der Wechsel zeigt nicht direkt zu greifen".
 */
final class InstallerRoomSettingsTest extends TestCase
{
    public function testATickedRoomCountsAsAChange(): void
    {
        $this->assertTrue(Installer::roomSettingsChanged(
            ['resources' => [23 => ['enabled' => false]]],
            ['resources' => [23 => ['enabled' => true]]]
        ));
    }

    public function testAnUntickedRoomCountsAsAChange(): void
    {
        $this->assertTrue(Installer::roomSettingsChanged(
            ['resources' => [23 => ['enabled' => true]]],
            ['resources' => [23 => ['enabled' => false]]]
        ));
    }

    public function testSwitchingTheModeCountsAsAChange(): void
    {
        $this->assertTrue(Installer::roomSettingsChanged(
            ['rooms_mode' => 'single'],
            ['rooms_mode' => 'all']
        ));
    }

    /**
     * Name und Sortierschluessel kommen bei jedem Abgleich frisch aus
     * ChurchTools. Ein dort umbenannter Raum ist kein Grund, ausser der Reihe zu
     * synchronisieren - sonst stiesse jeder stuendliche Listenabgleich einen
     * zweiten Lauf an.
     */
    public function testARenamedRoomIsNotAChange(): void
    {
        $this->assertFalse(Installer::roomSettingsChanged(
            ['resources' => [23 => ['name' => 'Alt', 'enabled' => true, 'sort_key' => 5]]],
            ['resources' => [23 => ['name' => 'Neu', 'enabled' => true, 'sort_key' => 9]]]
        ));
    }

    public function testSavingAnotherTabIsNotAChange(): void
    {
        $settings = ['resources' => [23 => ['enabled' => true]], 'rooms_mode' => 'all'];

        $this->assertFalse(Installer::roomSettingsChanged($settings, $settings));
    }

    /**
     * Beim allerersten Speichern ist der alte Wert kein Array. Das darf keinen
     * Fehler geben - und wo vorher nichts angehakt war, gibt es auch nichts
     * nachzuziehen.
     */
    public function testSurvivesAMissingPreviousValue(): void
    {
        $this->assertFalse(Installer::roomSettingsChanged(false, ['resources' => []]));
        $this->assertTrue(Installer::roomSettingsChanged(false, ['resources' => [23 => ['enabled' => true]]]));
    }

    public function testATickedOrUntickedCalendarCountsAsAChange(): void
    {
        $off = ['calendars' => [1 => ['enabled' => true], 2 => ['enabled' => false]]];
        $on = ['calendars' => [1 => ['enabled' => true], 2 => ['enabled' => true]]];

        $this->assertTrue(Installer::calendarSelectionChanged($off, $on));
        $this->assertTrue(Installer::calendarSelectionChanged($on, $off));
    }

    /** Farbe, Name und ein neu entdeckter, nicht angehakter Kalender brauchen keinen Lauf. */
    public function testOtherCalendarChangesAreNotASelectionChange(): void
    {
        $this->assertFalse(Installer::calendarSelectionChanged(
            ['calendars' => [1 => ['name' => 'Alt', 'color' => '#000000', 'enabled' => true]]],
            ['calendars' => [
                2 => ['name' => 'Neu entdeckt', 'enabled' => false],
                1 => ['name' => 'Neu', 'color' => '#ffffff', 'enabled' => true],
            ]]
        ));
    }
}

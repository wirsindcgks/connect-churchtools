<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Posts;

use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Posts\PostSettings;
use PHPUnit\Framework\TestCase;

final class PostSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
    }

    /** Ohne ausdrueckliches Einschalten fragt das Plugin ChurchTools nicht nach Beitraegen. */
    public function testSwitchedOffByDefault(): void
    {
        $this->assertFalse(PostSettings::isEnabled());
        $this->assertSame(['enabled' => false, 'sync_interval' => 'hourly', 'group_popup' => false], PostSettings::get());
    }

    /** Das versteckte Feld vor dem Kaestchen: „0" allein heisst aus, „0" und „1" heisst an. */
    public function testTheCheckboxAndItsHiddenTwin(): void
    {
        $this->assertTrue(PostSettings::sanitize(['enabled' => '1'])['enabled']);

        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        $this->assertFalse(PostSettings::sanitize(['enabled' => '0'])['enabled']);
    }

    /** Ein fehlender Schluessel heisst „nicht abgeschickt", nicht „leeren". */
    public function testMissingKeysKeepTheStoredValue(): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true, 'sync_interval' => 'daily']);

        $this->assertSame(['enabled' => true, 'sync_interval' => 'daily', 'group_popup' => false], PostSettings::sanitize([]));
        $this->assertSame(['enabled' => true, 'sync_interval' => 'daily', 'group_popup' => false], PostSettings::sanitize(['sync_interval' => 'minutely']));
    }

    public function testAnUnknownStoredIntervalFallsBackToTheDefault(): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => '1', 'sync_interval' => 'yearly', 'fremd' => 'x']);

        $this->assertSame(['enabled' => true, 'sync_interval' => 'hourly', 'group_popup' => false], PostSettings::get());
    }

    /**
     * Beitraege im Gruppen-Popup sind ab Werk aus, auch bei Bestandsinstallationen
     * ohne den Schluessel - ein Update aendert keine bestehende Seite
     * (Nutzerentscheidung 2026-12-03).
     */
    public function testTheGroupPopupIsOffByDefault(): void
    {
        $this->assertFalse(PostSettings::showInGroupPopup());

        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true, 'sync_interval' => 'daily']);
        $this->assertFalse(PostSettings::get()['group_popup']);
    }

    /** Wie der Sync-Schalter: „0" allein heisst aus, ein fehlender Schluessel heisst „nicht abgeschickt". */
    public function testTheGroupPopupSwitchAndItsHiddenTwin(): void
    {
        $this->assertFalse(PostSettings::sanitize(['group_popup' => '0'])['group_popup']);
        $this->assertTrue(PostSettings::sanitize(['group_popup' => '1'])['group_popup']);

        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true, 'group_popup' => false]);
        $this->assertFalse(PostSettings::showInGroupPopup());
        $this->assertFalse(PostSettings::sanitize(['enabled' => '1'])['group_popup'], 'Ohne Schluessel bleibt der gespeicherte Wert.');
    }

    /** Ein- und Ausschalten plant neu und laeuft sofort - beim Ausschalten raeumt der Lauf ab. */
    public function testSwitchingPlansAndRunsAtOnce(): void
    {
        $this->assertSame(
            ['reschedule' => true, 'sync_now' => true],
            Installer::postSettingsChange(['enabled' => false, 'sync_interval' => 'hourly'], ['enabled' => true, 'sync_interval' => 'hourly'])
        );
        $this->assertSame(
            ['reschedule' => true, 'sync_now' => true],
            Installer::postSettingsChange(['enabled' => true, 'sync_interval' => 'hourly'], ['enabled' => false, 'sync_interval' => 'hourly'])
        );
        $this->assertSame(
            ['reschedule' => true, 'sync_now' => true],
            Installer::postSettingsChange(null, ['enabled' => true, 'sync_interval' => 'hourly']),
            'Beim allerersten Speichern gibt es noch keinen alten Wert.'
        );
    }

    public function testChangingTheIntervalPlansAnewWithoutAnExtraRun(): void
    {
        $this->assertSame(
            ['reschedule' => true, 'sync_now' => false],
            Installer::postSettingsChange(['enabled' => true, 'sync_interval' => 'hourly'], ['enabled' => true, 'sync_interval' => 'daily'])
        );
        $this->assertSame(
            ['reschedule' => false, 'sync_now' => false],
            Installer::postSettingsChange(['enabled' => true, 'sync_interval' => 'daily'], ['enabled' => true, 'sync_interval' => 'daily'])
        );
    }
}

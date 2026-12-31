<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Posts;

use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Posts\PostSettings;
use PHPUnit\Framework\TestCase;

final class PostSettingsTest extends TestCase
{
    private const PAGE_DEFAULTS = ['click' => 'popup', 'page_id' => 0, 'page_index' => false];

    protected function setUp(): void
    {
        ctp_test_reset_options();
    }

    /** Ohne ausdrueckliches Einschalten fragt das Plugin ChurchTools nicht nach Beitraegen. */
    public function testSwitchedOffByDefault(): void
    {
        $this->assertFalse(PostSettings::isEnabled());
        $this->assertSame(['enabled' => false, 'sync_interval' => 'hourly', 'group_popup' => false, 'max_posts' => 30] + self::PAGE_DEFAULTS, PostSettings::get());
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

        $this->assertSame(['enabled' => true, 'sync_interval' => 'daily', 'group_popup' => false, 'max_posts' => 30] + self::PAGE_DEFAULTS, PostSettings::sanitize([]));
        $this->assertSame(['enabled' => true, 'sync_interval' => 'daily', 'group_popup' => false, 'max_posts' => 30] + self::PAGE_DEFAULTS, PostSettings::sanitize(['sync_interval' => 'minutely']));
    }

    public function testAnUnknownStoredIntervalFallsBackToTheDefault(): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => '1', 'sync_interval' => 'yearly', 'fremd' => 'x']);

        $this->assertSame(['enabled' => true, 'sync_interval' => 'hourly', 'group_popup' => false, 'max_posts' => 30] + self::PAGE_DEFAULTS, PostSettings::get());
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

    public function testMaxPostsIsClampedAndRepaired(): void
    {
        foreach ([[0, 1], [-5, 1], ['7', 7], [101, 100], ['viele', 30], [[50], 30]] as [$stored, $expected]) {
            ctp_test_set_option(PostSettings::OPTION_KEY, ['max_posts' => $stored]);
            $this->assertSame($expected, PostSettings::get()['max_posts'], var_export($stored, true));
        }
    }

    /** Fehlend oder keine Zahl heisst: Bestand behalten. */
    public function testSanitizingMaxPosts(): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, ['max_posts' => 50]);

        $this->assertSame(50, PostSettings::sanitize([])['max_posts']);
        $this->assertSame(50, PostSettings::sanitize(['max_posts' => ''])['max_posts']);
        $this->assertSame(50, PostSettings::sanitize(['max_posts' => 'viele'])['max_posts']);
        $this->assertSame(50, PostSettings::sanitize(['max_posts' => ['1']])['max_posts']);
        $this->assertSame(12, PostSettings::sanitize(['max_posts' => '12'])['max_posts']);
        $this->assertSame(100, PostSettings::sanitize(['max_posts' => '5000'])['max_posts']);
        $this->assertSame(1, PostSettings::sanitize(['max_posts' => '-3'])['max_posts']);
    }

    public function testChangingMaxPostsRunsAtOnceOnlyWhileSwitchedOn(): void
    {
        $on = ['enabled' => true, 'sync_interval' => 'hourly'];
        $off = ['enabled' => false, 'sync_interval' => 'hourly'];

        $this->assertSame(['reschedule' => false, 'sync_now' => true], Installer::postSettingsChange($on + ['max_posts' => 30], $on + ['max_posts' => 50]));
        $this->assertSame(['reschedule' => false, 'sync_now' => true], Installer::postSettingsChange($on, $on + ['max_posts' => 10]));
        $this->assertSame(['reschedule' => false, 'sync_now' => false], Installer::postSettingsChange($on, $on + ['max_posts' => 30]));
        $this->assertSame(['reschedule' => false, 'sync_now' => false], Installer::postSettingsChange($off + ['max_posts' => 30], $off + ['max_posts' => 50]));
    }
}

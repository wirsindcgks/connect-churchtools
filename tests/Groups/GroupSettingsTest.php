<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Groups;

use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Admin\SettingsSanitizer;
use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Groups\GroupSettings;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GroupSettingsTest extends TestCase
{
    private const HOMEPAGES = [
        9 => ['name' => 'Kleingruppen', 'hash' => 'AbC123', 'enabled' => false],
        6 => ['name' => 'Mitarbeit', 'hash' => 'XyZ789', 'enabled' => true],
    ];

    protected function setUp(): void
    {
        ctp_test_reset_options();
        $GLOBALS['ctp_test_posts'] = [];
        ctp_test_reset_http();
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => self::HOMEPAGES, 'sync_interval' => 'daily']);
    }

    /** Aus dem Formular kommt nur der Haken - Name und Hash nie. */
    public function testSanitizeTakesOnlyTheTickFromTheForm(): void
    {
        $saved = GroupSettings::sanitize(['homepages' => [
            9 => ['enabled' => '1', 'hash' => '../../whoami', 'name' => 'Umbenannt'],
            6 => ['enabled' => '0'],
            77 => ['enabled' => '1'],
        ]]);

        $this->assertSame([
            9 => ['name' => 'Kleingruppen', 'hash' => 'AbC123', 'enabled' => true],
            6 => ['name' => 'Mitarbeit', 'hash' => 'XyZ789', 'enabled' => false],
        ], $saved['homepages']);
    }

    /** Ein fehlender Schluessel heisst „nicht abgeschickt", nicht „leeren". */
    public function testSanitizeKeepsWhatWasNotSubmitted(): void
    {
        $this->assertSame(
            ['homepages' => self::HOMEPAGES, 'sync_interval' => 'daily', 'show_places' => false, 'cta' => 'both', 'click' => 'popup', 'page_id' => 0, 'page_index' => false],
            GroupSettings::sanitize(null)
        );
    }

    /**
     * „Homepages" und „Synchronisation" sind seit 2026-09-15 zwei Formulare
     * derselben Option. Das Speichern des einen darf den anderen nicht
     * zuruecksetzen.
     */
    public function testEachTabSavesOnlyItsOwnPartOfTheOption(): void
    {
        $afterSyncTab = GroupSettings::sanitize(['sync_interval' => 'weekly']);
        $this->assertSame(self::HOMEPAGES, $afterSyncTab['homepages']);

        ctp_test_set_option(GroupSettings::OPTION_KEY, $afterSyncTab);
        $afterHomepagesTab = GroupSettings::sanitize(['homepages' => [6 => ['enabled' => '1']]]);
        $this->assertSame('weekly', $afterHomepagesTab['sync_interval']);
    }

    /** Termine und Gruppen bieten dieselbe Auswahl, mit denselben Beschriftungen. */
    public function testGroupsOfferTheSameIntervalsAsEvents(): void
    {
        $this->assertSame(\ChurchToolsPlugin\Db\Installer::SYNC_INTERVALS, GroupSettings::INTERVALS);
        $this->assertSame(
            \ChurchToolsPlugin\Db\Installer::SYNC_INTERVALS,
            array_keys(\ChurchToolsPlugin\Admin\SettingsPage::syncIntervalLabels())
        );
    }

    public function testSanitizeAcceptsWeeklyAndRejectsUnknownIntervals(): void
    {
        $this->assertSame('weekly', GroupSettings::sanitize(['sync_interval' => 'weekly'])['sync_interval']);
        $this->assertSame('daily', GroupSettings::sanitize(['sync_interval' => 'monthly'])['sync_interval']);
    }

    /**
     * Beim ersten Speichern laeuft der Sanitizer zweimal, der zweite Durchlauf
     * bekommt die Ausgabe des ersten.
     */
    public function testSanitizeIsStableWhenRunOnItsOwnOutput(): void
    {
        $first = GroupSettings::sanitize(['homepages' => [9 => ['enabled' => '1']], 'sync_interval' => 'weekly']);
        ctp_test_set_option(GroupSettings::OPTION_KEY, $first);

        $this->assertSame($first, GroupSettings::sanitize($first));
    }

    /** Fremder Inhalt in der Option erreicht den Reiter nicht als halbe Eintraege. */
    public function testGetDropsMalformedHomepageEntries(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['enabled' => '1'],
            'x' => ['name' => 'Ohne ID', 'hash' => 'a'],
            6 => ['name' => 'Mitarbeit', 'hash' => 'XyZ789', 'enabled' => '1'],
        ], 'sync_interval' => 'minutely']);

        $settings = GroupSettings::get();

        $this->assertSame([6 => ['name' => 'Mitarbeit', 'hash' => 'XyZ789', 'enabled' => true]], $settings['homepages']);
        $this->assertSame('daily', $settings['sync_interval']);
    }

    public function testResolveHomepageByIdOrNameAmongEnabledOnly(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['name' => 'Kleingruppen', 'hash' => 'AbC123', 'enabled' => true],
            6 => ['name' => 'Mitarbeit', 'hash' => 'XyZ789', 'enabled' => true],
            1 => ['name' => 'Hauskreise', 'hash' => 'Hk1', 'enabled' => false],
        ]]);

        $this->assertSame(9, GroupSettings::resolveHomepageId('9'));
        $this->assertSame(6, GroupSettings::resolveHomepageId(' mitarbeit '));
        $this->assertNull(GroupSettings::resolveHomepageId('Hauskreise'), 'Eine abgewaehlte Homepage ist keine Hintertuer.');
        $this->assertNull(GroupSettings::resolveHomepageId('1'));
        $this->assertNull(GroupSettings::resolveHomepageId(''), 'Bei zwei angehakten waere jede Wahl geraten.');
    }

    public function testAHomepageNamedLikeANumberIsFoundByName(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['name' => '2026', 'hash' => 'AbC123', 'enabled' => true],
        ]]);

        $this->assertSame(9, GroupSettings::resolveHomepageId('2026'));
    }

    public function testWithoutAReferenceTheOnlyEnabledHomepageIsUsed(): void
    {
        $this->assertSame(6, GroupSettings::resolveHomepageId(''));
    }

    public function testTickingTheFirstHomepageReschedulesAndSyncsNow(): void
    {
        $this->assertSame(
            ['reschedule' => true, 'sync_now' => true],
            Installer::groupSettingsChange(null, ['homepages' => [9 => ['enabled' => true]], 'sync_interval' => 'daily'])
        );
    }

    /** Eine zweite Homepage aendert nichts am Zeitplan, braucht aber einen Lauf. */
    public function testTickingAnotherHomepageOnlySyncsNow(): void
    {
        $old = ['homepages' => [9 => ['enabled' => true], 6 => ['enabled' => false]], 'sync_interval' => 'daily'];
        $new = ['homepages' => [9 => ['enabled' => true], 6 => ['enabled' => true]], 'sync_interval' => 'daily'];

        $this->assertSame(['reschedule' => false, 'sync_now' => true], Installer::groupSettingsChange($old, $new));
    }

    public function testChangingTheIntervalOnlyReschedules(): void
    {
        $old = ['homepages' => [9 => ['enabled' => true]], 'sync_interval' => 'daily'];
        $new = ['homepages' => [9 => ['enabled' => true]], 'sync_interval' => 'weekly'];

        $this->assertSame(['reschedule' => true, 'sync_now' => false], Installer::groupSettingsChange($old, $new));
    }

    /** Die letzte abgewaehlt: kein Zeitplan mehr, aber ein Lauf, der aufraeumt. */
    public function testUntickingTheLastHomepageReschedulesAndSyncsNow(): void
    {
        $old = ['homepages' => [9 => ['enabled' => true]], 'sync_interval' => 'daily'];
        $new = ['homepages' => [9 => ['enabled' => false]], 'sync_interval' => 'daily'];

        $this->assertSame(['reschedule' => true, 'sync_now' => true], Installer::groupSettingsChange($old, $new));
    }

    /** Der Hash landet im Pfad; geprueft wird vor jedem Aufruf. */
    public function testClientRefusesAHashThatWouldLeaveThePath(): void
    {
        $this->expectException(RuntimeException::class);

        try {
            (new Client('https://musterkirche.church.tools', ''))->getGroupHomepage('../whoami');
        } finally {
            $this->assertSame([], ctp_test_http_calls());
        }
    }

    public function testPlacesAreOffAndTheButtonIsEverywhereByDefault(): void
    {
        $settings = GroupSettings::get();

        $this->assertFalse($settings['show_places']);
        $this->assertSame('both', $settings['cta']);
    }

    /** Versteckte „0“ plus Kaestchen; ein fehlender Schluessel laesst den Bestand. */
    public function testPlacesAndButtonAreSanitizedAsAnAllowlist(): void
    {
        $on = GroupSettings::sanitize(['show_places' => '1', 'cta' => 'popup']);
        $this->assertTrue($on['show_places']);
        $this->assertSame('popup', $on['cta']);

        ctp_test_set_option(GroupSettings::OPTION_KEY, $on);
        $kept = GroupSettings::sanitize(['sync_interval' => 'weekly']);
        $this->assertTrue($kept['show_places']);
        $this->assertSame('popup', $kept['cta']);
        $this->assertSame('popup', GroupSettings::sanitize(['cta' => '<script>'])['cta']);
        $this->assertFalse(GroupSettings::sanitize(['show_places' => '0'])['show_places']);

        ctp_test_set_option(GroupSettings::OPTION_KEY, ['cta' => 'quatsch']);
        $this->assertSame('both', GroupSettings::get()['cta']);
    }

    /** Ohne Angabe alle angehakten in gespeicherter Reihenfolge, Unbekanntes bleibt leer. */
    public function testResolvingSeveralHomepages(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['name' => 'Kleingruppen', 'hash' => 'a', 'enabled' => true],
            1 => ['name' => 'Alt', 'hash' => 'b', 'enabled' => false],
            6 => ['name' => 'Mitarbeit', 'hash' => 'c', 'enabled' => true],
        ]]);

        $this->assertSame([9, 6], GroupSettings::resolveHomepageIds(''));
        $this->assertSame([6], GroupSettings::resolveHomepageIds('mitarbeit'));
        $this->assertSame([], GroupSettings::resolveHomepageIds('Alt'));
    }

    /** Treffpunkte ein- oder ausschalten laeuft sofort, ohne neu zu planen. */
    public function testSwitchingPlacesSyncsNow(): void
    {
        $base = ['homepages' => [9 => ['enabled' => true]], 'sync_interval' => 'daily'];
        $off = $base + ['show_places' => false];
        $on = $base + ['show_places' => true];

        $this->assertSame(['reschedule' => false, 'sync_now' => true], Installer::groupSettingsChange($off, $on));
        $this->assertSame(['reschedule' => false, 'sync_now' => true], Installer::groupSettingsChange($on, $off));
        $this->assertSame(['reschedule' => false, 'sync_now' => false], Installer::groupSettingsChange($base, $off));
        $this->assertSame(['reschedule' => false, 'sync_now' => false], Installer::groupSettingsChange($on, $on + ['cta' => 'none']));
    }

    public function testThePagesSettingsAreAnAllowlist(): void
    {
        ctp_test_set_post(50, 'page', 'publish', 'gruppen');
        ctp_test_set_post(51, 'post', 'publish', 'beitrag');
        ctp_test_set_post(52, 'page', 'draft', 'entwurf');

        $saved = GroupSettings::sanitize(['click' => 'page', 'page_id' => '50', 'page_index' => '1']);
        $this->assertSame(['page', 50, true], [$saved['click'], $saved['page_id'], $saved['page_index']]);

        $this->assertSame('popup', GroupSettings::sanitize(['click' => '<script>'])['click']);
        $this->assertSame(0, GroupSettings::sanitize(['page_id' => '51'])['page_id']);
        $this->assertSame(0, GroupSettings::sanitize(['page_id' => '52'])['page_id']);
    }

    /** Beide Richtungen: Die Elternseite der anderen Art lehnt ab, der alte Wert bleibt, gemeldet wird einmal. */
    public function testOneHostPageCannotServeEventsAndGroups(): void
    {
        ctp_test_set_post(50, 'page', 'publish', 'termine');
        ctp_test_set_post(51, 'page', 'publish', 'gruppen');
        ctp_test_set_option('ctp_settings', ['detail_page_id' => 50]);
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['page_id' => 51]);

        $once = GroupSettings::sanitize(['page_id' => '50']);
        $this->assertSame(51, $once['page_id']);
        $this->assertSame($once, GroupSettings::sanitize($once));
        $this->assertCount(1, ctp_test_settings_errors());

        $events = SettingsSanitizer::sanitize(['detail_page_id' => '51']);
        $this->assertSame(50, $events['detail_page_id']);
        $this->assertSame(50, SettingsSanitizer::sanitize($events)['detail_page_id']);
        $this->assertCount(2, ctp_test_settings_errors());
    }
}

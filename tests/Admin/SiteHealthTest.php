<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\SiteHealth;
use ChurchToolsPlugin\Security\Crypto;
use PHPUnit\Framework\TestCase;

final class SiteHealthTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_install_wpdb();

        if (!defined('CTP_VERSION')) {
            define('CTP_VERSION', '0.0.0');
        }
    }

    public function testAnUnconfiguredSiteIsRecommendedToConnect(): void
    {
        $result = SiteHealth::evaluate(false, []);

        $this->assertSame('recommended', $result['status']);
        $this->assertSame('ChurchTools ist noch nicht verbunden', $result['label']);
        $this->assertSame('connection', $result['tab']);
    }

    public function testNoFindingsAreGood(): void
    {
        $this->assertSame('good', SiteHealth::evaluate(true, ['sync' => null, 'group_sync' => null])['status']);
    }

    /** Verbunden, aber nichts ausgewaehlt: „laeuft" waere falsch. */
    public function testNothingSelectedIsNotReportedAsRunning(): void
    {
        $result = SiteHealth::evaluate(true, ['sync' => null], false);

        $this->assertSame('recommended', $result['status']);
        $this->assertSame('calendars', $result['tab']);
    }

    public function testWarningsAreRecommendedAndOneErrorIsCritical(): void
    {
        $warning = ['type' => 'warning', 'message' => 'Termine <veraltet>'];
        $error = ['type' => 'error', 'message' => 'Gruppen kaputt'];

        $this->assertSame('recommended', SiteHealth::evaluate(true, ['sync' => $warning])['status']);

        $result = SiteHealth::evaluate(true, ['sync' => $warning, 'group_sync' => $error]);

        $this->assertSame('critical', $result['status']);
        $this->assertSame('group_sync', $result['tab']);
        $this->assertStringContainsString('Gruppen kaputt', $result['description']);
        $this->assertStringContainsString('&lt;veraltet&gt;', $result['description']);
    }

    /** Betreiber kopieren den Bericht in Foren. */
    public function testTheReportNamesNeitherInstanceNorKeyNorErrors(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => Crypto::encrypt('geheim-token'), 'calendars' => [3 => ['enabled' => true]]]);
        ctp_test_set_option('ctp_last_sync', '2026-10-07 12:00:00');
        ctp_test_set_option('ctp_last_sync_error', ['time' => 'x', 'message' => 'Could not resolve host: musterkirche.church.tools']);

        $info = (new SiteHealth())->addDebugInformation([]);
        $fields = $info['connect-churchtools']['fields'];
        $report = (string) json_encode($info);

        $this->assertStringNotContainsString('musterkirche', $report);
        $this->assertStringNotContainsString('geheim-token', $report);
        $this->assertStringNotContainsString('resolve host', $report);
        $this->assertSame(1, $fields['calendars']['value']);
        $this->assertSame('2026-10-07 12:00:00', $fields['last_events']['value']);
        $this->assertSame('noch nie', $fields['last_groups']['value']);
    }
}

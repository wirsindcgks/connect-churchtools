<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests;

use ChurchToolsPlugin\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
    }

    /**
     * get() antwortet im selben Prozess aus dem Objekt-Cache, fresh() liest,
     * was inzwischen ein anderer Request gespeichert hat.
     */
    public function testFreshBypassesTheObjectCache(): void
    {
        foreach (['ctp_settings' => ['instance' => 'alt'], 'alloptions' => ['ctp_settings' => ['instance' => 'alt']]] as $key => $cached) {
            ctp_test_reset_options();
            ctp_test_set_option('ctp_settings', ['instance' => 'neu']);
            ctp_test_cache_option($key, $cached);

            $this->assertSame('alt', Settings::get()['instance'], $key);
            $this->assertSame('neu', Settings::fresh()['instance'], $key);
        }
    }

    public function testFreshFillsInTheDefaultsLikeGet(): void
    {
        $this->assertSame(Settings::get(), Settings::fresh());
    }

    /** Die Option kann am Formular vorbei geschrieben sein - der Key geht trotzdem nur an die Liste. */
    public function testBuildBaseUrlKnowsOnlyTheListedHosts(): void
    {
        $this->assertSame('https://musterkirche.church.tools', Settings::buildBaseUrl('musterkirche'));
        $this->assertSame('https://musterkirche.krz.tools', Settings::buildBaseUrl('musterkirche.krz.tools'));

        foreach (['', 'example.org', 'musterkirche.krz.tools@example.org', 'example.org/', 'a.b.krz.tools'] as $instance) {
            $this->assertSame('', Settings::buildBaseUrl($instance), $instance);
        }
    }
}

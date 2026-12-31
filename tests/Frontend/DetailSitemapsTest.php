<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\DetailSitemaps;
use ChurchToolsPlugin\Frontend\EventSitemap;
use ChurchToolsPlugin\Frontend\GroupDetailPage;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use PHPUnit\Framework\TestCase;

/** Die Sitemap der Gruppenseiten: nur freigegeben, nur Seiten mit Inhalt. */
final class DetailSitemapsTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_hooks();
        GroupDetailPage::reset();
        $GLOBALS['ctp_test_posts'] = [];

        ctp_test_set_option('permalink_structure', '/%postname%/');
        ctp_test_set_post(50, 'page', 'publish', 'gruppen');
        $this->settings([]);
        $this->seedGroups([
            ['id' => 1, 'name' => 'Nur Name', 'target_group' => 'Erwachsene', 'image_url' => 'https://musterkirche.example.test/a.jpg'],
            ['id' => 2, 'name' => 'Mit Text', 'note' => 'Wir beten.'],
            ['id' => 3, 'name' => 'Mit Zeit', 'weekday' => 'Montag'],
            ['id' => 4, 'name' => 'Mit Ort', 'places' => [['street' => 'Musterweg 1', 'city' => 'Musterstadt']]],
            ['id' => 5, 'name' => 'Leerer Absatz', 'note' => '<p> </p>'],
        ]);
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_hooks();
        GroupDetailPage::reset();
        $GLOBALS['ctp_test_posts'] = [];
    }

    public function testOnlyPagesWithTextTimeOrPlaceAreListed(): void
    {
        $this->assertSame([2, 3], $this->listed());

        $this->settings(['show_places' => true]);

        $this->assertSame([2, 3, 4], $this->listed());
    }

    public function testAGroupOfADisabledHomepageIsNotListed(): void
    {
        $this->settings(['homepages' => [9 => ['name' => 'Kleingruppen', 'hash' => 'a', 'enabled' => false]]]);

        $this->assertSame([], DetailSitemaps::entries('gruppen'));
    }

    public function testWithoutReleaseTheFileIsEmptyAndNotAnnounced(): void
    {
        foreach ([['page_index' => false], ['page_id' => 0]] as $settings) {
            $this->settings($settings);

            $this->assertSame([], DetailSitemaps::entries('gruppen'));
            $this->assertSame("User-agent: *\n", DetailSitemaps::announceInRobotsTxt("User-agent: *\n", 1));
        }
    }

    public function testTheReleasedSitemapIsAnnouncedOnPublicSitesOnly(): void
    {
        $this->assertStringContainsString(
            "\nSitemap: https://beispiel.test/churchtools-gruppen-sitemap.xml\n",
            DetailSitemaps::announceInRobotsTxt("User-agent: *\n", 1)
        );
        $this->assertSame("User-agent: *\n", DetailSitemaps::announceInRobotsTxt("User-agent: *\n", 0));
    }

    public function testNoEntryClaimsAModificationDate(): void
    {
        $xml = EventSitemap::renderXml(DetailSitemaps::entries('gruppen'));

        $this->assertStringContainsString('<loc>', $xml);
        $this->assertStringNotContainsString('lastmod', $xml);
    }

    public function testTheAddressFallsBackToAQueryStringWithoutPrettyPermalinks(): void
    {
        $this->assertSame('https://beispiel.test/churchtools-gruppen-sitemap.xml', DetailSitemaps::url('gruppen'));

        ctp_test_set_option('permalink_structure', '');

        $this->assertSame('https://beispiel.test/?ctp_sitemap=gruppen', DetailSitemaps::url('gruppen'));
    }

    public function testTheSitemapRendersBeforeWordPressCanRedirectTheAddress(): void
    {
        DetailSitemaps::registerHooks();

        $this->assertSame(9, ctp_test_hook_priority('init', [DetailSitemaps::class, 'registerRewriteRule']));
        $this->assertSame(9, ctp_test_hook_priority('template_redirect', [DetailSitemaps::class, 'maybeRenderSitemap']));
    }

    /** @return list<int> die Nummern aus den Adressen */
    private function listed(): array
    {
        return array_map(
            static fn (array $entry): int => (int) preg_replace('#^.*-(\d+)/$#', '$1', $entry['loc']),
            DetailSitemaps::entries('gruppen')
        );
    }

    private function settings(array $settings): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, $settings + [
            'homepages' => [9 => ['name' => 'Kleingruppen', 'hash' => 'a', 'enabled' => true]],
            'page_id' => 50,
            'page_index' => true,
        ]);
        GroupDetailPage::reset();
    }

    private function seedGroups(array $groups): void
    {
        ctp_test_set_option(GroupSync::DATA_OPTION, [9 => ['fetched' => '', 'empty_runs' => 0, 'groups' => $groups]]);
    }
}

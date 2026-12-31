<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\DetailSeo;
use ChurchToolsPlugin\Frontend\EventDetailPage;
use ChurchToolsPlugin\Frontend\GroupDetailPage;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use PHPUnit\Framework\TestCase;

/** Die eigene Seite einer Gruppe: Aufloesung, Weiterleitung, Regel und noindex. */
final class GroupDetailPageTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_hooks();
        ctp_test_reset_rewrite_rules();
        GroupDetailPage::reset();
        DetailSeo::reset();
        $GLOBALS['ctp_test_posts'] = [];
        $GLOBALS['ctp_test_query_vars'] = [];

        ctp_test_set_option('permalink_structure', '/%postname%/');
        ctp_test_set_post(50, 'page', 'publish', 'gruppen');
        $this->settings(['page_id' => 50]);
        ctp_test_set_option(GroupSync::DATA_OPTION, [9 => ['fetched' => '', 'empty_runs' => 0, 'groups' => [
            ['id' => 269, 'name' => 'Hauskreis Nord', 'url' => 'https://musterkirche.example.test/publicgroup/269', 'image_url' => ''],
        ]]]);
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_hooks();
        ctp_test_reset_rewrite_rules();
        GroupDetailPage::reset();
        DetailSeo::reset();
        $GLOBALS['ctp_test_posts'] = [];
        $GLOBALS['ctp_test_query_vars'] = [];
    }

    public function testAGroupOfAnEnabledHomepageIsOurs(): void
    {
        $vars = $this->request('hauskreis-nord-269');

        $this->assertSame('hauskreis-nord-269', $vars['ctp_group_slug']);
        $this->assertTrue(GroupDetailPage::isDetailRequest());
        $this->assertSame('', GroupDetailPage::redirectTarget());
    }

    public function testAnOldNameRedirectsToTheCurrentAddress(): void
    {
        $this->request('hauskreis-alt-269');

        $this->assertStringEndsWith('/hauskreis-nord-269/', GroupDetailPage::redirectTarget());
    }

    public function testAGroupWithoutAnEnabledHomepageIsNotOurs(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, [
            'homepages' => [9 => ['name' => 'Kleingruppen', 'hash' => 'a', 'enabled' => false]],
            'page_id' => 50,
        ]);

        $vars = $this->request('hauskreis-nord-269');

        $this->assertSame(['pagename' => 'gruppen/hauskreis-nord-269'], $vars);
        $this->assertFalse(GroupDetailPage::isDetailRequest());
    }

    public function testARealSubpageWins(): void
    {
        ctp_test_set_post(51, 'page', 'publish', 'gruppen/hauskreis-nord-269');

        $this->assertSame(['pagename' => 'gruppen/hauskreis-nord-269'], $this->request('hauskreis-nord-269'));
    }

    public function testADraftSubpageDoesNotWin(): void
    {
        ctp_test_set_post(51, 'page', 'draft', 'gruppen/hauskreis-nord-269');

        $this->assertArrayHasKey('ctp_group_slug', $this->request('hauskreis-nord-269'));
    }

    public function testRuleAndStampExistOnlyWithAHostPage(): void
    {
        GroupDetailPage::registerRewriteRule();

        $this->assertSame('^gruppen/([^/]+)/?$', ctp_test_rewrite_rules()[0]['regex']);
        $this->assertSame('|g:50|gruppen', GroupDetailPage::rewriteStamp());

        ctp_test_reset_rewrite_rules();
        $this->settings(['page_id' => 0]);
        GroupDetailPage::registerRewriteRule();

        $this->assertSame([], ctp_test_rewrite_rules());
        $this->assertSame('', GroupDetailPage::rewriteStamp());
    }

    public function testTheGroupRuleIsRegisteredBeforeTheEventRuleWritesTheSet(): void
    {
        GroupDetailPage::registerHooks();
        EventDetailPage::registerHooks();

        $this->assertLessThan(
            ctp_test_hook_priority('init', [EventDetailPage::class, 'registerRewriteRule']),
            ctp_test_hook_priority('init', [GroupDetailPage::class, 'registerRewriteRule'])
        );
    }

    public function testTheEventsPageIsNeverAGroupPage(): void
    {
        ctp_test_set_option('ctp_settings', ['detail_page_id' => 50]);

        $this->assertFalse(GroupDetailPage::hasPages());
        $this->assertSame('', GroupDetailPage::urlForGroup(['id' => 269, 'name' => 'Hauskreis Nord']));
    }

    public function testThePageCarriesNoindexUntilItIsReleased(): void
    {
        $this->assertArrayHasKey('noindex', $this->robots(false));
        $this->assertArrayNotHasKey('noindex', $this->robots(true));
    }

    /** DetailSeo so registriert wie auf der Seite, ohne HostedPage::host(). */
    private function robots(bool $released): array
    {
        ctp_test_reset_hooks();
        DetailSeo::reset();
        GroupDetailPage::reset();
        $this->settings(['page_id' => 50, 'page_index' => $released]);
        $this->request('hauskreis-nord-269');
        GroupDetailPage::maybeHostOnPage();

        return DetailSeo::robots([]);
    }

    private function settings(array $settings): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, $settings + [
            'homepages' => [9 => ['name' => 'Kleingruppen', 'hash' => 'a', 'enabled' => true]],
        ]);
    }

    private function request(string $slug): array
    {
        $vars = GroupDetailPage::resolveHostedRequest(['page_id' => 50, 'ctp_group_slug' => $slug]);
        $GLOBALS['ctp_test_query_vars'] = $vars;

        return $vars;
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Frontend\DetailSeo;
use ChurchToolsPlugin\Frontend\EventDetailPage;
use ChurchToolsPlugin\Frontend\GroupDetailPage;
use ChurchToolsPlugin\Frontend\PostDetailPage;
use ChurchToolsPlugin\Frontend\PostListRenderer;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Die eigene Seite eines Beitrags: Aufloesung, Weiterleitung, noindex und Elternseiten. */
final class PostDetailPageTest extends TestCase
{
    protected function setUp(): void
    {
        $this->reset();
        ctp_test_set_current_time('2026-10-07 12:00:00');
        ctp_test_set_option('date_format', 'd.m.Y');
        ctp_test_set_option('permalink_structure', '/%postname%/');
        ctp_test_set_post(50, 'page', 'publish', 'neues');
        $this->settings(['page_id' => 50]);
        $this->posts([$this->post()]);
    }

    protected function tearDown(): void
    {
        $this->reset();
    }

    private function reset(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_hooks();
        ctp_test_reset_rewrite_rules();
        ctp_test_reset_attachments();
        PostDetailPage::reset();
        GroupDetailPage::reset();
        DetailSeo::reset();
        $GLOBALS['ctp_test_posts'] = [];
        $GLOBALS['ctp_test_query_vars'] = [];
        $GLOBALS['ctp_test_settings_errors'] = [];
    }

    public function testAStoredPostIsOurs(): void
    {
        $this->request('sommerfest-7');

        $this->assertTrue(PostDetailPage::isDetailRequest());
        $this->assertSame('', PostDetailPage::redirectTarget());
    }

    public function testAnOldTitleRedirectsToTheCurrentAddress(): void
    {
        $this->request('sommerfest-alt-7');

        $this->assertStringEndsWith('/sommerfest-7/', PostDetailPage::redirectTarget());
    }

    public function testAnExpiredPostIsNotFound(): void
    {
        $this->posts([$this->post(['expires' => strtotime('2026-10-01')])]);

        $this->assertNotOurs('sommerfest-7');
    }

    public function testAPostThatFellOutOfTheStockIsNotFound(): void
    {
        $this->posts([$this->post(['id' => 8])]);

        $this->assertNotOurs('sommerfest-7');
    }

    public function testSwitchedOffSyncMeansNotFound(): void
    {
        $this->settings(['page_id' => 50, 'enabled' => false]);

        $this->assertNotOurs('sommerfest-7');
    }

    public function testARealSubpageWins(): void
    {
        ctp_test_set_post(51, 'page', 'publish', 'neues/sommerfest-7');

        $this->assertNotOurs('sommerfest-7');
    }

    public function testRuleAndStampExistOnlyWithAHostPage(): void
    {
        PostDetailPage::registerRewriteRule();

        $this->assertSame('^neues/([^/]+)/?$', ctp_test_rewrite_rules()[0]['regex']);
        $this->assertSame('|p:50|neues', PostDetailPage::rewriteStamp());

        ctp_test_reset_rewrite_rules();
        $this->settings(['page_id' => 0]);
        PostDetailPage::registerRewriteRule();

        $this->assertSame([], ctp_test_rewrite_rules());
        $this->assertSame('', PostDetailPage::rewriteStamp());
        $this->assertSame('', PostDetailPage::urlForPost($this->post()));
    }

    public function testThePostRuleIsRegisteredBeforeTheEventRuleWritesTheSet(): void
    {
        PostDetailPage::registerHooks();
        EventDetailPage::registerHooks();

        $this->assertLessThan(
            ctp_test_hook_priority('init', [EventDetailPage::class, 'registerRewriteRule']),
            ctp_test_hook_priority('init', [PostDetailPage::class, 'registerRewriteRule'])
        );
    }

    public function testThePageCarriesNoindexUntilItIsReleased(): void
    {
        $this->assertArrayHasKey('noindex', $this->robots(false));
        $this->assertArrayNotHasKey('noindex', $this->robots(true));
    }

    public function testThePageNamesDateAndGroupButNoAuthor(): void
    {
        $html = (new PostListRenderer())->renderDetail($this->post(['author' => 'Erika Muster']));

        $this->assertStringContainsString('<h1 class="ctp-events__detail-title"', $html);
        $this->assertStringContainsString('ctp-events__detail-text', $html);
        $this->assertStringContainsString('ctp-events--hosted', $html);
        $this->assertStringContainsString('01.10.2026', $html);
        $this->assertStringContainsString('Gartenteam', $html);
        $this->assertStringNotContainsString('Erika', $html);
    }

    public function testAPostWithoutATitleStillHasAHeading(): void
    {
        $this->posts([$this->post(['title' => ''])]);
        $this->request('beitrag-7');
        PostDetailPage::maybeHostOnPage();

        $this->assertStringStartsWith('Beitrag', DetailSeo::title());
        $this->assertMatchesRegularExpression('/<h1[^>]*>\s*Beitrag\s*</', PostDetailPage::renderHostedContent());
    }

    public function testEventsGoBeforeGroupsBeforePosts(): void
    {
        ctp_test_set_option('ctp_settings', ['detail_page_id' => 50]);
        $this->assertFalse(PostDetailPage::hasPages());

        ctp_test_set_option('ctp_settings', []);
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['page_id' => 50]);
        PostDetailPage::reset();
        $this->assertFalse(PostDetailPage::hasPages());
        $this->assertTrue(GroupDetailPage::hasPages());
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function conflicts(): array
    {
        return [
            'Termine nehmen die der Gruppen' => ['events', 'groups', 'Elternseite der Gruppen. Termine brauchen eine eigene.'],
            'Termine nehmen die der Beitraege' => ['events', 'posts', 'Elternseite der Beiträge. Termine brauchen eine eigene.'],
            'Gruppen nehmen die der Termine' => ['groups', 'events', 'Elternseite der Termine. Gruppen brauchen eine eigene.'],
            'Gruppen nehmen die der Beitraege' => ['groups', 'posts', 'Elternseite der Beiträge. Gruppen brauchen eine eigene.'],
            'Beitraege nehmen die der Termine' => ['posts', 'events', 'Elternseite der Termine. Beiträge brauchen eine eigene.'],
            'Beitraege nehmen die der Gruppen' => ['posts', 'groups', 'Elternseite der Gruppen. Beiträge brauchen eine eigene.'],
        ];
    }

    #[DataProvider('conflicts')]
    public function testAParentPageBelongsToOneKindOnly(string $choosing, string $holder, string $message): void
    {
        ctp_test_reset_options();
        ctp_test_set_post(60, 'page', 'publish', 'belegt');
        $key = ['events' => 'detail_page_id', 'groups' => 'page_id', 'posts' => 'page_id'];
        $option = ['events' => 'ctp_settings', 'groups' => GroupSettings::OPTION_KEY, 'posts' => PostSettings::OPTION_KEY];
        ctp_test_set_option($option[$holder], [$key[$holder] => 60]);

        $input = [$key[$choosing] => 60];
        $saved = match ($choosing) {
            'events' => (new SettingsPage())->sanitizeSettings($input),
            'groups' => GroupSettings::sanitize($input),
            'posts' => PostSettings::sanitize($input),
        };

        $this->assertSame(0, (int) $saved[$key[$choosing]]);
        $this->assertStringContainsString($message, ctp_test_settings_errors()[0]['message']);
    }

    private function assertNotOurs(string $slug): void
    {
        $this->assertSame(['pagename' => 'neues/' . $slug], $this->request($slug));
        $this->assertFalse(PostDetailPage::isDetailRequest());
    }

    private function robots(bool $released): array
    {
        ctp_test_reset_hooks();
        DetailSeo::reset();
        PostDetailPage::reset();
        $this->settings(['page_id' => 50, 'page_index' => $released]);
        $this->request('sommerfest-7');
        PostDetailPage::maybeHostOnPage();

        return DetailSeo::robots([]);
    }

    private function settings(array $settings): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, $settings + ['enabled' => true]);
    }

    private function posts(array $posts): void
    {
        ctp_test_set_option(PostSync::DATA_OPTION, ['fetched' => '', 'empty_runs' => 0, 'posts' => $posts]);
    }

    private function post(array $overrides = []): array
    {
        return $overrides + [
            'id' => 7,
            'title' => 'Sommerfest',
            'content' => 'Wir feiern.',
            'published' => '2026-10-01 10:00:00',
            'expires' => null,
            'group_id' => 44,
            'group_name' => 'Gartenteam',
            'group_url' => 'https://musterkirche.example.test/publicgroup/44',
            'images' => [],
        ];
    }

    private function request(string $slug): array
    {
        $vars = PostDetailPage::resolveHostedRequest(['page_id' => 50, 'ctp_post_slug' => $slug]);
        $GLOBALS['ctp_test_query_vars'] = $vars;

        return $vars;
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\HostedPage;
use PHPUnit\Framework\TestCase;

/**
 * Die gemeinsame Technik der Einzelansichten unter einer Elternseite, an einer
 * erfundenen Art geprüft — damit nichts davon an Terminen hängt.
 */
final class HostedPageTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        $GLOBALS['ctp_test_posts'] = [];

        ctp_test_set_post(7, 'page', 'publish', 'raeume');
        ctp_test_set_post(8, 'page', 'publish', 'geraete');
        ctp_test_set_option('permalink_structure', '/%postname%/');
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        $GLOBALS['ctp_test_posts'] = [];
    }

    public function testARealSubpageAndAPageNumberGoBackToWordPress(): void
    {
        $page = $this->page(7);
        $none = static fn (string $slug): ?array => null;

        $this->assertSame(
            ['pagename' => 'raeume/hausordnung'],
            $page->resolveRequest(['page_id' => 7, 'ctp_room_slug' => 'hausordnung'], $none)
        );
        $this->assertSame(
            ['pagename' => 'raeume', 'page' => '2'],
            $page->resolveRequest(['page_id' => 7, 'ctp_room_slug' => '2'], $none)
        );
        $this->assertFalse($page->isActive());
    }

    public function testAFoundItemBecomesActiveAndTheQueryVarsStay(): void
    {
        $page = $this->page(7);
        $vars = ['page_id' => 7, 'ctp_room_slug' => 'saal-1'];

        $this->assertSame($vars, $page->resolveRequest($vars, static fn (string $slug): ?array => ['name' => $slug]));
        $this->assertTrue($page->isActive());
        $this->assertSame(['name' => 'saal-1'], $page->item());
        $this->assertSame('Inhalt: saal-1', $page->renderContent());
        $this->assertSame('', $page->filterTitle('Räume', 7));
        $this->assertSame('https://example.test/saal-1/', $page->filterCanonicalUrl('x', (object) ['ID' => 7]));
        $title = ['blockName' => 'core/post-title'];
        $this->assertSame('', $page->filterBlock('<h1>Räume</h1>', $title));
        $this->assertSame('<h2>Anderes</h2>', $page->filterBlock('<h2>Anderes</h2>', $title, (object) ['context' => ['postId' => 8]]));
        $this->assertSame('<p>Text</p>', $page->filterBlock('<p>Text</p>', ['blockName' => 'core/paragraph']));
    }

    public function testFrontPagePostsPageAndDraftsAreNotUsable(): void
    {
        ctp_test_set_post(9, 'page', 'draft', 'entwurf');
        ctp_test_set_option('page_on_front', 7);
        ctp_test_set_option('page_for_posts', 8);

        $this->assertFalse(HostedPage::isUsablePage(7));
        $this->assertFalse(HostedPage::isUsablePage(8));
        $this->assertFalse(HostedPage::isUsablePage(9));
        $this->assertFalse(HostedPage::isUsablePage(0));
        $this->assertSame(0, $this->page(9)->pageId());
        $this->assertSame('https://beispiel.test/', $this->page(9)->pageUrl());
    }

    public function testTheSlugAddressWithAndWithoutPrettyPermalinks(): void
    {
        $this->assertSame('https://beispiel.test/raeume/saal-1/', $this->page(7)->urlForSlug('saal-1'));

        ctp_test_set_option('permalink_structure', '');

        $this->assertSame(
            'https://beispiel.test/raeume/?ctp_room_slug=saal-1',
            $this->page(7)->urlForSlug('saal-1')
        );
    }

    public function testWithoutAnItemThePlaceholderRendersNothing(): void
    {
        $this->assertSame('', $this->page(7)->renderContent());
    }

    public function testTwoInstancesDoNotAffectEachOther(): void
    {
        $rooms = $this->page(7);
        $devices = $this->page(8, 'ctp_device_slug');

        $rooms->resolveRequest(
            ['page_id' => 7, 'ctp_room_slug' => 'saal-1'],
            static fn (string $slug): ?array => ['name' => $slug]
        );

        $this->assertTrue($rooms->isActive());
        $this->assertFalse($devices->isActive());
        $this->assertSame('', $devices->renderContent());
        $this->assertSame('Geräte', $devices->filterTitle('Geräte', 8));
    }

    private function page(int $pageId, string $slugVar = 'ctp_room_slug'): HostedPage
    {
        return new HostedPage(
            $slugVar,
            'ctp_room_detail',
            static fn (): int => $pageId,
            static fn (array $item): string => 'https://example.test/' . $item['name'] . '/',
            static fn (array $item): string => 'Inhalt: ' . $item['name']
        );
    }
}

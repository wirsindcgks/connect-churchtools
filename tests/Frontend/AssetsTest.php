<?php

declare(strict_types=1);

namespace {
    if (!function_exists('has_shortcode')) {
        /** So weit wie WordPress' has_shortcode() fuer diese Tests reicht: der Tag in eckigen Klammern. */
        function has_shortcode(string $content, string $tag): bool
        {
            return (bool) preg_match('/\[' . preg_quote($tag, '/') . '(?=[\s\]\/])/', $content);
        }
    }

    if (!class_exists('WP_Post')) {
        class WP_Post
        {
            public string $post_content = '';
        }
    }

    if (!function_exists('get_post')) {
        function get_post(): ?WP_Post
        {
            return $GLOBALS['ctp_test_post'] ?? null;
        }
    }

    if (!function_exists('get_query_var')) {
        function get_query_var(string $name): string
        {
            return '';
        }
    }
}

namespace ChurchToolsPlugin\Tests\Frontend {

use ChurchToolsPlugin\Frontend\Assets;
use ChurchToolsPlugin\Frontend\EventListRenderer;
use ChurchToolsPlugin\Frontend\GroupListRenderer;
use ChurchToolsPlugin\Frontend\PostListRenderer;
use ChurchToolsPlugin\Frontend\Shortcode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

/**
 * Stylesheet und Skript laden vorab auf Seiten, deren Inhalt einen Shortcode des
 * Plugins enthaelt, sonst beim Rendern. Beim Bau von [ctp_posts] fehlte der neue Shortcode in
 * dieser Liste: Kacheln ohne Stylesheet, und der Klick auf eine Kachel fuehrte
 * nach ChurchTools statt ins Popup (2026-10-07, erst im Browser gesehen).
 */
final class AssetsTest extends TestCase
{
    #[DataProvider('pagesProvider')]
    public function testThePageDecidesWhetherTheAssetsLoad(string $content, bool $expected): void
    {
        $this->assertSame($expected, Assets::contentUsesShortcode($content));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function pagesProvider(): array
    {
        return [
            'Termine' => ['[ctp_events layout="grid"]', true],
            'Gruppen' => ['<p>Text</p>[ctp_groups homepage="Kleingruppen"]', true],
            'Beitraege' => ["<!-- wp:shortcode -->\n[ctp_posts]\n<!-- /wp:shortcode -->", true],
            'ohne Shortcode' => ['<p>Nur Text über ctp_posts</p>', false],
        ];
    }

    public function testEveryShortcodeLoadsTheFrontendAssets(): void
    {
        $this->assertSame(Shortcode::TAGS, Assets::SHORTCODES);
        $this->assertContains('ctp_posts', Assets::SHORTCODES);
    }

    public function testEveryBlockUsesTheSharedHandles(): void
    {
        $files = glob(CTP_PLUGIN_DIR . 'blocks/*/block.json');
        $this->assertCount(3, $files);

        foreach ($files as $file) {
            $block = json_decode((string) file_get_contents($file), true);

            $this->assertSame(Assets::STYLE_HANDLE, $block['style'], $file);
            $this->assertSame(Assets::SCRIPT_HANDLE, $block['script'], $file);
        }
    }

    public function testTheHandlesAreRegisteredOnceWithFileAndVersion(): void
    {
        ctp_test_reset_assets();

        (new Assets())->registerHandles();

        $this->assertSame([
            ['wp_register_style', 'ctp-frontend', CTP_PLUGIN_URL . 'assets/css/frontend.css', [], CTP_VERSION],
            ['wp_register_script', 'ctp-frontend-filter', CTP_PLUGIN_URL . 'assets/js/frontend.js', [], CTP_VERSION, true],
        ], ctp_test_asset_calls());
    }

    public function testTheHandlesExistBeforeTheBlocksRegister(): void
    {
        ctp_test_reset_hooks();
        $assets = new Assets();

        $assets->register();

        $this->assertSame(5, ctp_test_hook_priority('init', [$assets, 'registerHandles']));
        ctp_test_reset_hooks();
    }

    public function testAShortcodePageEnqueuesTheSharedHandles(): void
    {
        $post = new \WP_Post();
        $post->post_content = '[ctp_events]';
        $GLOBALS['ctp_test_post'] = $post;
        ctp_test_reset_assets();

        (new Assets())->maybeEnqueue();
        $post->post_content = 'Nur Text';
        (new Assets())->maybeEnqueue();
        unset($GLOBALS['ctp_test_post']);

        $this->assertSame([
            ['wp_enqueue_style', Assets::STYLE_HANDLE],
            ['wp_enqueue_script', Assets::SCRIPT_HANDLE],
        ], ctp_test_asset_calls());
    }

    /**
     * Im Text-Widget oder per do_shortcode() in einer Theme-Vorlage gibt es
     * keinen Beitrag, den maybeEnqueue() pruefen koennte.
     *
     * @param class-string $renderer
     */
    #[DataProvider('rendererProvider')]
    public function testRenderingEnqueuesTheAssetsWithoutAPost(string $renderer): void
    {
        ctp_test_reset_options();
        ctp_test_reset_transients();
        ctp_test_install_wpdb();
        unset($GLOBALS['ctp_test_post']);
        ctp_test_reset_assets();

        (new $renderer())->render([]);

        $this->assertSame([
            ['wp_enqueue_style', Assets::STYLE_HANDLE],
            ['wp_enqueue_script', Assets::SCRIPT_HANDLE],
        ], ctp_test_asset_calls());
    }

    /** @return array<string, array{0: class-string}> */
    public static function rendererProvider(): array
    {
        return [
            'Termine' => [EventListRenderer::class],
            'Gruppen' => [GroupListRenderer::class],
            'Beitraege' => [PostListRenderer::class],
        ];
    }

    /** Jeder Shortcode hat eine Methode, die es auch gibt. */
    public function testEveryShortcodeHasARenderMethod(): void
    {
        $methods = (new ReflectionClassConstant(Shortcode::class, 'METHODS'))->getValue();

        $this->assertSame(Shortcode::TAGS, array_keys($methods));

        foreach ($methods as $method) {
            $this->assertTrue(method_exists(Shortcode::class, $method), $method);
        }
    }
}
}

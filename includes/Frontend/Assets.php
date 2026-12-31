<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

final class Assets
{
    public const STYLE_HANDLE = 'ctp-frontend';
    public const SCRIPT_HANDLE = 'ctp-frontend-filter';

    /**
     * Jeder Shortcode, den Shortcode::register() anmeldet. Beim Bau der
     * Beitraege fehlte `ctp_posts` hier: Die Seite zeigte Kacheln ohne
     * Stylesheet, und ein Klick fuehrte nach ChurchTools statt ins Popup -
     * aufgefallen erst im Browser (2026-10-07). AssetsTest haelt die Liste
     * seitdem mit Shortcode::TAGS gleich.
     */
    public const SHORTCODES = Shortcode::TAGS;

    public function register(): void
    {
        // Vor den Blöcken (init 10), deren block.json diese Handles nennt.
        add_action('init', [$this, 'registerHandles'], 5);
        add_action('wp_enqueue_scripts', [$this, 'maybeEnqueue']);
    }

    /**
     * Ein Handle für alle Wege: Meldet jede Blockart ihre Dateien selbst an,
     * läuft das Skript auf einer Seite mit mehreren Arten mehrfach.
     */
    public function registerHandles(): void
    {
        wp_register_style(self::STYLE_HANDLE, CTP_PLUGIN_URL . 'assets/css/frontend.css', [], CTP_VERSION);
        wp_register_script(self::SCRIPT_HANDLE, CTP_PLUGIN_URL . 'assets/js/frontend.js', [], CTP_VERSION, true);
    }

    /**
     * Only for the shortcode/WPBakery path; the Gutenberg blocks name the same
     * handles in block.json, so WordPress enqueues them itself. The renderers
     * enqueue as well, and WordPress prints styles added after wp_head in the
     * footer (print_late_styles) or, since 6.9, hoists them into the head. This
     * early check puts the stylesheet into the head everywhere.
     */
    public function maybeEnqueue(): void
    {
        if (!$this->currentRequestUsesShortcode()) {
            return;
        }

        self::enqueue();
    }

    /** WordPress reiht einen Handle nur einmal ein, egal wie oft gerufen. */
    public static function enqueue(): void
    {
        wp_enqueue_style(self::STYLE_HANDLE);
        wp_enqueue_script(self::SCRIPT_HANDLE);
    }

    /**
     * Covers the shortcode and the WPBakery element, which maps onto the same
     * [ctp_events] shortcode string; the Gutenberg block is covered by
     * block.json's "style"/"script" fields.
     *
     * Also covers EventDetailPage's virtual "own page" route: it has no
     * post_content to scan, but needs the same stylesheet/script (the popup JS
     * in particular, since the detail page can itself be reached from a page
     * whose own [ctp_events] uses the popup).
     */
    private function currentRequestUsesShortcode(): bool
    {
        if (EventDetailPage::isDetailRequest() || GroupDetailPage::isDetailRequest() || PostDetailPage::isDetailRequest()) {
            return true;
        }

        $post = get_post();

        return $post instanceof \WP_Post && self::contentUsesShortcode($post->post_content);
    }

    /** Ob ein Seiteninhalt einen der Shortcodes des Plugins enthaelt. */
    public static function contentUsesShortcode(string $content): bool
    {
        foreach (self::SHORTCODES as $tag) {
            if (has_shortcode($content, $tag)) {
                return true;
            }
        }

        return false;
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Settings;

/**
 * Die eigene Seite eines Beitrags (seit 2.12), aufgebaut wie GroupDetailPage.
 * Nachgeschlagen wird nur in PostSync::visiblePosts(): Abgleich aus,
 * abgelaufen oder herausgefallen heisst also 404. Verfasser kennt das Plugin
 * nicht, die Seite nennt keinen.
 */
final class PostDetailPage
{
    private const SLUG_QUERY_VAR = 'ctp_post_slug';
    /** Der Platzhalter auf der Elternseite, siehe HostedPage. */
    private const CONTENT_SHORTCODE = 'ctp_post_detail';
    private const SLUG_FALLBACK = 'beitrag';

    private static ?HostedPage $page = null;

    private static function page(): HostedPage
    {
        return self::$page ??= new HostedPage(
            self::SLUG_QUERY_VAR,
            self::CONTENT_SHORTCODE,
            static fn (): int => self::configuredPageId(),
            static fn (array $post): string => self::urlForPost($post),
            static fn (array $post): string => (new PostListRenderer())->renderDetail($post)
        );
    }

    /** Termine gehen vor Gruppen, Gruppen vor Beitraegen. */
    private static function configuredPageId(): int
    {
        $pageId = PostSettings::get()['page_id'];
        $taken = [(int) (Settings::get()['detail_page_id'] ?? 0), GroupSettings::get()['page_id']];

        return in_array($pageId, $taken, true) ? 0 : $pageId;
    }

    public static function registerHooks(): void
    {
        // Prioritaet 9: Die Regel muss stehen, bevor EventDetailPage (10) den
        // Regelsatz bei geaendertem Stempel neu schreibt.
        add_action('init', [self::class, 'registerRewriteRule'], 9);
        add_filter('query_vars', [self::class, 'addQueryVar']);
        add_filter('request', [self::class, 'resolveHostedRequest']);
        add_shortcode(self::CONTENT_SHORTCODE, [self::class, 'renderHostedContent']);
        add_action('wp', [self::class, 'maybeHostOnPage']);
    }

    public static function registerRewriteRule(): void
    {
        self::page()->registerRule();
    }

    /** Wie GroupDetailPage::rewriteStamp(). */
    public static function rewriteStamp(): string
    {
        $pageId = self::page()->pageId();

        return $pageId > 0 ? '|p:' . $pageId . '|' . (string) get_page_uri($pageId) : '';
    }

    public static function addQueryVar(array $vars): array
    {
        $vars[] = self::SLUG_QUERY_VAR;

        return $vars;
    }

    /**
     * @param array<string, mixed> $vars
     *
     * @return array<string, mixed>
     */
    public static function resolveHostedRequest(array $vars): array
    {
        return self::page()->resolveRequest($vars, static fn (string $slug): ?array => self::findBySlug($slug));
    }

    /** Die aktuelle Adresse, wenn die angefragte einen alten Titel traegt, sonst ''. */
    public static function redirectTarget(): string
    {
        $post = self::page()->item();

        if ($post === null || (string) get_query_var(self::SLUG_QUERY_VAR) === self::slugFor($post)) {
            return '';
        }

        return self::urlForPost($post);
    }

    public static function maybeHostOnPage(): void
    {
        $target = self::redirectTarget();
        if ($target !== '') {
            wp_safe_redirect($target, 301);
            exit;
        }

        self::page()->host(static function (array $post): void {
            DetailSeo::register([
                'title' => (string) (new PostListRenderer())->prepareDetail($post)['title'],
                'description' => static fn (): string => self::description($post),
                'url' => static fn (): string => self::urlForPost($post),
                'image' => static fn (): string => (new PostListRenderer())->prepareDetail($post)['image_src'],
                'noindex' => !PostSettings::get()['page_index'],
            ]);
        });
    }

    public static function renderHostedContent(): string
    {
        return self::page()->renderContent();
    }

    /** Die Adresse der Seite eines Beitrags, '' ohne Elternseite. */
    public static function urlForPost(array $post): string
    {
        return self::hasPages() ? self::page()->urlForSlug(self::slugFor($post)) : '';
    }

    public static function hasPages(): bool
    {
        return self::page()->pageId() > 0;
    }

    public static function isDetailRequest(): bool
    {
        return self::page()->isActive();
    }

    /** Die Adresse der Elternseite - Ziel von „Zurueck" ohne Verweis. */
    public static function listUrl(): string
    {
        return self::page()->pageUrl();
    }

    /** Nur fuer Tests: Im Betrieb endet ein Request mit der Seite. */
    public static function reset(): void
    {
        self::$page = null;
    }

    private static function slugFor(array $post): string
    {
        return DetailSlug::build((string) ($post['title'] ?? ''), (int) ($post['id'] ?? 0), self::SLUG_FALLBACK);
    }

    /** @return array<string, mixed>|null */
    private static function findBySlug(string $slug): ?array
    {
        $parsed = DetailSlug::parse($slug);
        if ($parsed === null || self::page()->isRealSubpage($slug)) {
            return null;
        }

        foreach (PostSync::visiblePosts() as $post) {
            if ((int) $post['id'] === $parsed['id']) {
                return $post;
            }
        }

        return null;
    }

    /**
     * Datum und Gruppenname zuerst, dann der Text - aus derselben Aufbereitung
     * wie die Seite, also nur, was dort auch steht.
     */
    private static function description(array $post): string
    {
        $prepared = (new PostListRenderer())->prepareDetail($post);

        $facts = array_filter(
            [$prepared['date_label'], $prepared['group_label']],
            static fn (string $part): bool => $part !== ''
        );

        return implode(' – ', array_filter([
            implode(', ', $facts),
            EventFormatter::plainText(trim((string) ($post['content'] ?? ''))),
        ]));
    }
}

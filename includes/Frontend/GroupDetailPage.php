<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Settings;

/**
 * Die eigene Seite einer Gruppe (seit 2.12): `/<elternseite>/<name>-<id>/`,
 * als Inhalt dieser Seite (siehe HostedPage). Ohne Elternseite gibt es keine
 * Gruppenseiten - anders als bei den Terminen keine eigene Route, weil die auf
 * Block-Themes nicht ins Theme passt.
 */
final class GroupDetailPage
{
    private const SLUG_QUERY_VAR = 'ctp_group_slug';
    /** Der Platzhalter auf der Elternseite, siehe HostedPage. */
    private const CONTENT_SHORTCODE = 'ctp_group_detail';
    private const SLUG_FALLBACK = 'gruppe';

    private static ?HostedPage $page = null;

    private static function page(): HostedPage
    {
        return self::$page ??= new HostedPage(
            self::SLUG_QUERY_VAR,
            self::CONTENT_SHORTCODE,
            static fn (): int => self::configuredPageId(),
            static fn (array $group): string => self::urlForGroup($group),
            static fn (array $group): string => (new GroupListRenderer())->renderDetail($group)
        );
    }

    /** Dieselbe Seite wie die der Termine gilt als keine: Die Termine gehen vor. */
    private static function configuredPageId(): int
    {
        $pageId = GroupSettings::get()['page_id'];

        return $pageId === (int) (Settings::get()['detail_page_id'] ?? 0) ? 0 : $pageId;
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

    /**
     * Der Teil, den EventDetailPage an ihren Versionsstempel haengt: So wird
     * der Regelsatz bei Wahl, Wechsel, Umbenennung und Abwahl der Seite neu
     * geschrieben, aber nicht auf Installationen ohne Gruppenseiten.
     */
    public static function rewriteStamp(): string
    {
        $pageId = self::page()->pageId();

        return $pageId > 0 ? '|g:' . $pageId . '|' . (string) get_page_uri($pageId) : '';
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

    /**
     * Wohin die angefragte Adresse gehoert, wenn sie einen alten Namen traegt -
     * '' wenn sie stimmt.
     */
    public static function redirectTarget(): string
    {
        $group = self::page()->item();

        if ($group === null || (string) get_query_var(self::SLUG_QUERY_VAR) === self::slugFor($group)) {
            return '';
        }

        return self::urlForGroup($group);
    }

    public static function maybeHostOnPage(): void
    {
        $target = self::redirectTarget();
        if ($target !== '') {
            wp_safe_redirect($target, 301);
            exit;
        }

        self::page()->host(static function (array $group): void {
            DetailSeo::register([
                'title' => (string) ($group['name'] ?? ''),
                'description' => static fn (): string => self::description($group),
                'url' => static fn (): string => self::urlForGroup($group),
                'image' => static fn (): string => (new GroupListRenderer())->prepareDetail($group)['image_src'],
                'noindex' => !GroupSettings::get()['page_index'],
            ]);
        });
    }

    public static function renderHostedContent(): string
    {
        return self::page()->renderContent();
    }

    /** Die Adresse der Seite einer Gruppe, '' ohne Elternseite. */
    public static function urlForGroup(array $group): string
    {
        return self::hasPages() ? self::page()->urlForSlug(self::slugFor($group)) : '';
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

    private static function slugFor(array $group): string
    {
        return DetailSlug::build((string) ($group['name'] ?? ''), (int) ($group['id'] ?? 0), self::SLUG_FALLBACK);
    }

    /**
     * Nur Gruppen der angehakten Homepages: Sonst gaebe eine geratene Nummer
     * eine abgewaehlte Gruppe heraus.
     *
     * @return array<string, mixed>|null
     */
    private static function findBySlug(string $slug): ?array
    {
        $parsed = DetailSlug::parse($slug);
        if ($parsed === null) {
            return null;
        }

        $group = GroupSync::selectableGroups()[$parsed['id']] ?? null;
        if ($group === null) {
            return null;
        }

        // Eine echte Unterseite, deren Pfad nur zufaellig auf eine Nummer
        // endet, geht vor.
        $subpage = get_page_by_path((string) get_page_uri(self::page()->pageId()) . '/' . $slug);

        return $subpage !== null && get_post_status($subpage->ID) === 'publish' ? null : $group;
    }

    /**
     * Treffzeit, erster Treffpunkt und Zielgruppe zuerst, dann der Text - wie
     * bei den Terminen. Aus derselben Aufbereitung wie die Seite, also steht
     * der Treffpunkt nur mit `show_places` darin.
     */
    private static function description(array $group): string
    {
        $prepared = (new GroupListRenderer())->prepareDetail($group);

        $facts = array_filter([
            $prepared['schedule'],
            $prepared['place_labels'][0] ?? '',
            $prepared['target_group_label'],
        ], static fn (string $part): bool => $part !== '');

        return implode(' – ', array_filter([
            implode(', ', $facts),
            EventFormatter::plainText(trim((string) ($group['note'] ?? ''))),
        ]));
    }
}

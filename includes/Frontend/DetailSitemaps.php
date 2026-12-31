<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;

/**
 * Die Sitemaps der eigenen Seiten, je Art eine Datei (seit 2.12:
 * `/churchtools-gruppen-sitemap.xml` und `/churchtools-beitraege-sitemap.xml`). Gruende, Hooks und Prioritaeten wie bei
 * EventSitemap; die Abfragevariable ctp_sitemap meldet sie dort an.
 *
 * Anders als bei den Terminen steht darin nur, was der Betreiber ausdruecklich
 * freigegeben hat: Ohne Freigabe ist die Datei leer und fehlt in der robots.txt.
 */
final class DetailSitemaps
{
    private const QUERY_VAR = 'ctp_sitemap';

    public static function registerHooks(): void
    {
        add_action('init', [self::class, 'registerRewriteRule'], 9);
        add_action('template_redirect', [self::class, 'maybeRenderSitemap'], 9);
        add_filter('robots_txt', [self::class, 'announceInRobotsTxt'], 10, 2);
    }

    public static function registerRewriteRule(): void
    {
        foreach (self::kinds() as $kind => $sitemap) {
            add_rewrite_rule('^' . preg_quote($sitemap['path'], '/') . '$', 'index.php?' . self::QUERY_VAR . '=' . $kind, 'top');
        }
    }

    public static function url(string $kind): string
    {
        if (get_option('permalink_structure') === '') {
            return home_url('/?' . self::QUERY_VAR . '=' . $kind);
        }

        return home_url('/' . self::kinds()[$kind]['path']);
    }

    /**
     * @param mixed $public
     */
    public static function announceInRobotsTxt(string $output, $public): string
    {
        if (!$public) {
            return $output;
        }

        foreach (self::kinds() as $kind => $sitemap) {
            if ($sitemap['released']()) {
                $output = rtrim($output, "\n") . "\n\nSitemap: " . self::url($kind) . "\n";
            }
        }

        return $output;
    }

    public static function maybeRenderSitemap(): void
    {
        $kind = (string) get_query_var(self::QUERY_VAR);
        if (!isset(self::kinds()[$kind])) {
            return;
        }

        status_header(200);
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, follow', true);

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- EventSitemap::renderXml() escaped jeden Wert selbst.
        echo EventSitemap::renderXml(self::entries($kind));
        exit;
    }

    /**
     * @return array<int, array{loc: string, lastmod: string}>
     */
    public static function entries(string $kind): array
    {
        $sitemap = self::kinds()[$kind];

        return $sitemap['released']() ? $sitemap['entries']() : [];
    }

    /**
     * Je Art die Datei, ob sie freigegeben ist und was darin steht.
     *
     * @return array<string, array{path: string, released: \Closure(): bool, entries: \Closure(): array<int, array{loc: string, lastmod: string}>}>
     */
    private static function kinds(): array
    {
        return [
            'gruppen' => [
                'path' => 'churchtools-gruppen-sitemap.xml',
                'released' => static fn (): bool => GroupDetailPage::hasPages() && GroupSettings::get()['page_index'],
                'entries' => static fn (): array => self::groupEntries(),
            ],
            'beitraege' => [
                'path' => 'churchtools-beitraege-sitemap.xml',
                'released' => static fn (): bool => PostSettings::isEnabled() && PostDetailPage::hasPages() && PostSettings::get()['page_index'],
                // Ohne Aenderungsdatum: Das Plugin kennt nur das der Veroeffentlichung.
                'entries' => static fn (): array => array_map(
                    static fn (array $post): array => ['loc' => PostDetailPage::urlForPost($post), 'lastmod' => ''],
                    PostSync::visiblePosts()
                ),
            ],
        ];
    }

    /**
     * Nur Gruppen, deren Seite ausser dem Namen etwas sagt: Beschreibung, Zeit
     * oder Treffpunkt - aus derselben Aufbereitung wie die Seite, also zaehlt
     * nur, was dort auch steht. Ein Aenderungsdatum kennt das Plugin fuer
     * Gruppen nicht, also steht keines darin.
     *
     * @return array<int, array{loc: string, lastmod: string}>
     */
    private static function groupEntries(): array
    {
        $entries = [];
        $renderer = new GroupListRenderer();

        foreach (GroupSync::selectableGroups() as $group) {
            $prepared = $renderer->prepareDetail($group);

            if (
                trim(EventFormatter::plainText((string) ($group['note'] ?? ''))) === ''
                && $prepared['schedule'] === ''
                && $prepared['place_labels'] === []
            ) {
                continue;
            }

            $entries[] = ['loc' => GroupDetailPage::urlForGroup($group), 'lastmod' => ''];
        }

        return $entries;
    }
}

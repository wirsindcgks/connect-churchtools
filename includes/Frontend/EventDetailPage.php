<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Settings;

/**
 * Die Einzelansicht eines Termins als eigene Adresse. Es gibt sie in zwei
 * Ausführungen, und welche gilt, entscheidet die Einstellung „Terminseite" im
 * Design-Tab:
 *
 *   ohne Elternseite (Voreinstellung, Verhalten bis 1.4.1)
 *       /churchtools-termin/<id>/ — eine virtuelle Rewrite-Route ohne echten
 *       WP_Post (siehe „kein Custom Post Type" in docs/ARCHITECTURE.md). Der
 *       Termin wird auf template_redirect zwischen get_header() und
 *       get_footer() ausgegeben, der Request endet dort.
 *
 *   mit Elternseite
 *       /<pfad-der-seite>/gottesdienst-06-09-2026/ — der Termin wird zum
 *       *Inhalt* dieser Seite. WordPress rendert eine ganz normale Seite, wir
 *       tauschen nur ihren Inhalt und ihre Überschrift aus.
 *
 * Der Unterschied zwischen beiden ist größer, als die Adresse vermuten lässt,
 * und er ist der eigentliche Grund für die zweite Ausführung. Die erste endet
 * den Request auf `template_redirect` — also *vor* dem Template-Loader. In dem
 * sitzt aber `locate_block_template()`, und die Funktion hängt nebenbei das
 * Viewport-Tag an wp_head und lädt die Block-Vorlage des Themes. Auf einem
 * Block-Theme (Twenty Twenty-Two aufwärts, seit 2022 der Standard) bekommt die
 * erste Ausführung deshalb weder die Vorlage des Themes noch dessen Kopf- und
 * Fußbereich: `get_header()` findet dort keine header.php und lädt die
 * Notfassung aus wp-includes/theme-compat/ — eine Datei, die WordPress seit
 * 3.0 als veraltet führt. Das Viewport-Tag reicht maybeRenderViewportMetaTag()
 * unten von Hand nach; alles andere kann sie nicht nachholen.
 *
 * Die zweite Ausführung hat dieses Problem nicht, weil sie es gar nicht erst
 * hat: Es gibt einen echten Beitrag, der Template-Loader läuft, das Theme
 * rendert seine Seite. Deshalb ist die Elternseite nicht nur eine hübschere
 * Adresse, sondern die Antwort auf „fügt sich nicht ins Theme ein".
 */
final class EventDetailPage
{
    private const QUERY_VAR = 'ctp_event';
    private const SLUG_QUERY_VAR = 'ctp_event_slug';
    private const SLUG = 'churchtools-termin';
    /** Der Platzhalter auf der Elternseite; warum ein Shortcode, steht in HostedPage. */
    private const CONTENT_SHORTCODE = 'ctp_event_detail';
    /**
     * Bump this when the rewrite rule itself changes, to force one more
     * flush_rewrite_rules() on the next request — same self-migrating idea as
     * Installer::DB_VERSION/maybeUpgrade(), no reactivation needed.
     *
     * Zählt auch für Regeln, die woanders dazukommen: Der Aufruf von
     * flush_rewrite_rules() unten schreibt den gesamten Regelsatz, und
     * EventSitemap hängt seine Regel auf dieselbe Aktion (mit Priorität 9,
     * also vorher). „3" ist die Sitemap-Adresse aus 1.16.0, „4" die des
     * Abo-Feeds (Frontend\EventFeed) — ohne das Hochzählen antwortete sie auf
     * jeder bestehenden Installation mit 404, bis jemand die Permalinks von
     * Hand speichert. „5“ ist die Sitemap der Gruppen
     * (Frontend\DetailSitemaps), „6“ die der Beiträge.
     */
    private const REWRITE_VERSION = '6';

    /** Die Elternseiten-Ausführung, siehe page(). */
    private static ?HostedPage $page = null;

    private static function page(): HostedPage
    {
        return self::$page ??= new HostedPage(
            self::SLUG_QUERY_VAR,
            self::CONTENT_SHORTCODE,
            static fn (): int => (int) (Settings::get()['detail_page_id'] ?? 0),
            static fn (array $event): string => self::urlForEvent($event),
            static fn (array $event): string => (new EventListRenderer())->renderDetail($event, true)
        );
    }

    public static function registerHooks(): void
    {
        add_action('init', [self::class, 'registerRewriteRule']);
        add_filter('query_vars', [self::class, 'addQueryVar']);
        add_filter('request', [self::class, 'resolveHostedRequest']);
        add_shortcode(self::CONTENT_SHORTCODE, [self::class, 'renderHostedContent']);
        add_action('wp', [self::class, 'maybeHostOnPage']);
        add_action('template_redirect', [self::class, 'maybeRenderDetail']);
    }

    public static function registerRewriteRule(): void
    {
        add_rewrite_rule('^' . self::SLUG . '/([0-9]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top');

        // Der Stempel der Elternseite kommt aus HostedPage::registerRule().
        // Die der Gruppen- und Beitragsseiten nur, wenn es welche gibt (seit 2.12).
        $version = self::REWRITE_VERSION . '|' . self::page()->registerRule() . GroupDetailPage::rewriteStamp() . PostDetailPage::rewriteStamp();
        if (get_option('ctp_rewrite_version') !== $version) {
            flush_rewrite_rules();
            update_option('ctp_rewrite_version', $version);
        }
    }

    public static function addQueryVar(array $vars): array
    {
        $vars[] = self::QUERY_VAR;
        $vars[] = self::SLUG_QUERY_VAR;

        return $vars;
    }

    /**
     * Der Termin, den dieser Request meint — oder null, wenn es keiner ist.
     *
     * Beide Ausfuehrungen zusammengefasst: Auf der Elternseiten-Route steht er
     * seit resolveHostedRequest() bereit, auf der ID-Route muss er noch
     * nachgeschlagen werden. Oeffentlich, seit Frontend\EventIcs denselben
     * Termin braucht, nur um etwas anderes daraus zu machen — die Aufloesung
     * ein zweites Mal zu schreiben hiesse, zwei Wege zu derselben Antwort zu
     * haben, und die laufen frueher oder spaeter auseinander.
     *
     * Die Sichtbarkeitspruefung gehoert mit hierher und nicht zum Aufrufer:
     * Sie ist der Schutz davor, dass eine geratene fortlaufende ID den Termin
     * eines abgewaehlten Kalenders herausgibt.
     *
     * @return array<string, mixed>|null
     */
    public static function currentEvent(): ?array
    {
        $hosted = self::page()->item();
        if ($hosted !== null) {
            return $hosted;
        }

        $id = (int) get_query_var(self::QUERY_VAR);
        if ($id <= 0) {
            return null;
        }

        $event = (new EventRepository())->find($id);

        return $event !== null && self::isVisible($event) ? $event : null;
    }
    /**
     * Ob dieser Request die Einzelansicht eines Termins ist — beide
     * Ausführungen. Assets::maybeEnqueue() hängt daran, ob Stylesheet und Skript des
     * Plugins geladen werden; ohne den zweiten Zweig stünde der Termin auf der
     * Elternseite ohne jede Formatierung da.
     */
    public static function isDetailRequest(): bool
    {
        return (int) get_query_var(self::QUERY_VAR) > 0 || self::page()->isActive();
    }

    /**
     * Die Adresse eines Termins. Mit Elternseite die sprechende, ohne sie die
     * bisherige ID-Adresse — und bei „Plain"-Permalinks in beiden Fällen die
     * Query-String-Form, denn Rewrite-Regeln greifen dort gar nicht.
     */
    public static function urlForEvent(array $event): string
    {
        $id = (int) ($event['id'] ?? 0);
        if (self::page()->pageId() <= 0) {
            return self::url($id);
        }

        $suffixes = EventQueryCache::slugSuffixes(Settings::getEnabledCalendarIds());
        $slug = EventSlug::forEvent($event, $suffixes[EventSlug::eventKey($event)] ?? '');

        return self::page()->urlForSlug($slug);
    }

    /**
     * Wohin der „Zurück"-Knopf zeigt, wenn kein Verweis vorliegt — also bei
     * jedem, der den Termin aus einer Suchmaschine, einem Newsletter oder
     * einer weitergeleiteten Nachricht heraus öffnet. Das ist die Elternseite,
     * wenn es eine gibt: Von dort kommen die Termine, dort geht es weiter.
     * Ohne Elternseite bleibt nur die Startseite.
     */
    public static function listUrl(): string
    {
        return self::page()->pageUrl();
    }

    /**
     * Falls back to a plain query-string URL when the site uses "Plain"
     * permalinks (get_option('permalink_structure') === '') — the rewrite rule
     * registered above only takes effect once pretty permalinks are enabled.
     */
    public static function url(int $id): string
    {
        if (get_option('permalink_structure') === '') {
            return add_query_arg(self::QUERY_VAR, $id, home_url('/'));
        }

        return home_url('/' . self::SLUG . '/' . $id . '/');
    }

    /**
     * Elternseiten-Route: unsere Adressen von echten Unterseiten trennen. Die
     * Begründung steht bei HostedPage::resolveRequest().
     *
     * @param array<string, mixed> $vars
     *
     * @return array<string, mixed>
     */
    public static function resolveHostedRequest(array $vars): array
    {
        return self::page()->resolveRequest($vars, static fn (string $slug): ?array => self::findBySlug($slug));
    }

    /** Die Elternseiten-Ausführung auf `wp`, siehe HostedPage::host(). */
    public static function maybeHostOnPage(): void
    {
        // Dokumenttitel, Kurzbeschreibung, Vorschaubild — und dieselben Werte
        // in den Filtern von Yoast und Rank Math, wo eines davon im Haus ist.
        // Ohne das trüge jede Terminseite die Angaben der Elternseite (siehe
        // DetailSeo). Das Canonical kommt hier weiter von WordPress selbst, es
        // gibt ja einen Beitrag — HostedPage biegt es auf den Termin um.
        self::page()->host(static function (array $event): void {
            DetailSeo::registerForEvent($event);
        });
    }

    public static function renderHostedContent(): string
    {
        return self::page()->renderContent();
    }

    /**
     * Die Ausführung ohne Elternseite — und, sobald eine gesetzt ist, die
     * Weiterleitung der alten Adressen auf die neuen. Ohne diese Weiterleitung
     * wären alle bereits verschickten und verlinkten Termin-Adressen tot,
     * sobald jemand die Einstellung setzt.
     */
    public static function maybeRenderDetail(): void
    {
        $id = (int) get_query_var(self::QUERY_VAR);
        if ($id <= 0) {
            return;
        }

        $event = (new EventRepository())->find($id);

        // Guards against leaking a disabled/removed calendar's events via a
        // guessable sequential ID — the same privacy boundary every other
        // frontend surface (shortcode, filter, popup) already respects by only
        // ever querying enabled calendars in the first place.
        if ($event === null || !self::isVisible($event)) {
            HostedPage::send404();
            include get_query_template('404');
            exit;
        }

        if (self::page()->pageId() > 0) {
            wp_safe_redirect(self::urlForEvent($event), 301);
            exit;
        }

        // Wie oben, mit einem Unterschied: Auf dieser Route gibt es keinen
        // Beitrag, aus dem WordPress ein Canonical bauen könnte — also setzt
        // DetailSeo es selbst (das zweite Argument).
        DetailSeo::registerForEvent($event, true);
        add_action('wp_head', [self::class, 'maybeRenderViewportMetaTag'], 0);

        status_header(200);
        get_header();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderDetail() escapes every field itself while building the markup (see partials/event-detail-content.php), same trust boundary as EventListRenderer::render()'s return value being echoed by Shortcode::render().
        echo (new EventListRenderer())->renderDetail($event);
        get_footer();
        exit;
    }

    /**
     * Block-Themes (Twenty Twenty-Two aufwärts, seit 2022 der Standard)
     * bekommen ihr <meta name="viewport"> nicht aus dem Theme, sondern von
     * WordPress selbst: locate_block_template() hängt dafür
     * _block_template_viewport_meta_tag() an wp_head. Diese Funktion läuft im
     * Template-Loader — also *nach* template_redirect, und damit nach dem
     * exit() oben. Auf einem Block-Theme hatte diese Seite deshalb gar kein
     * Viewport-Tag, und Telefone bauten sie in 980px Breite auf und zoomten
     * heraus: Alles korrekt angeordnet, nur unlesbar klein. Sichtbar wird das
     * nur auf einem echten Telefon oder in der Geräteansicht, nicht in einem
     * schmal gezogenen Fenster — deshalb ist es bis 1.3.1 nicht aufgefallen.
     *
     * Nur für Block-Themes, und nur wenn WordPress das Tag nicht doch selbst
     * beisteuert: Klassische Themes schreiben es in ihre header.php, die
     * get_header() unten ganz normal lädt, und zwei Viewport-Tags sind
     * schlimmer als eins.
     *
     * Die Elternseiten-Ausführung braucht das alles nicht: Dort läuft der
     * Template-Loader, und WordPress setzt das Tag selbst.
     */
    public static function maybeRenderViewportMetaTag(): void
    {
        if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
            return;
        }

        if (has_action('wp_head', '_block_template_viewport_meta_tag') !== false) {
            return;
        }

        echo '<meta name="viewport" content="width=device-width, initial-scale=1" />' . "\n";
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findBySlug(string $slug): ?array
    {
        $parsed = EventSlug::parse($slug);
        if ($parsed === null) {
            return null;
        }

        $enabledIds = Settings::getEnabledCalendarIds();
        if ($enabledIds === []) {
            // Ohne diese Zeile wäre die Kalenderbedingung in findOnDate() leer
            // und die Abfrage gäbe *jeden* Termin des Tages zurück — die
            // Umkehrung dessen, was „kein Kalender freigegeben" heißt.
            return null;
        }

        $candidates = (new EventRepository())->findOnDate($parsed['date'], $enabledIds);
        foreach ($candidates as $candidate) {
            if (
                EventSlug::matchesTitle($candidate, $parsed['title'])
                && EventSlug::matchesSuffix($candidate, $parsed)
                && self::isVisible($candidate)
            ) {
                return $candidate;
            }
        }

        return null;
    }

    private static function isVisible(array $event): bool
    {
        return in_array((int) $event['ct_calendar_id'], Settings::getEnabledCalendarIds(), true);
    }
}

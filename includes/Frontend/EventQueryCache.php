<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Db\EventRepository;

/**
 * Wraps the EventRepository read queries in a short-lived transient cache so that
 * pages using [ctp_events] don't hit the DB on every request. WP's transient API
 * already uses a persistent object cache (Redis/Memcached) when the site has one
 * configured and falls back to the options table otherwise, so this stays a thin
 * wrapper rather than a custom caching layer.
 */
final class EventQueryCache
{
    private const TTL = 10 * MINUTE_IN_SECONDS;
    private const VERSION_OPTION = 'ctp_events_cache_version';

    private static bool $readOnly = false;

    /**
     * Für den öffentlichen Endpunkt (EventsEndpoint): vorhandene Einträge
     * nutzen, aber keine anlegen. Dort bestimmt der Besucher Suche, Grenzen und
     * Kalender, und jede Kombination wäre ein eigener Eintrag in `wp_options` -
     * beliebig viele also. Bei einem Seitenaufruf stehen die Angaben dagegen in
     * der Einbindung, und die hat ein Redakteur gesetzt.
     */
    public static function setReadOnly(bool $readOnly): void
    {
        self::$readOnly = $readOnly;
    }

    /** @param mixed $value */
    private static function store(string $key, $value): void
    {
        if (!self::$readOnly) {
            set_transient($key, $value, self::TTL);
        }
    }

    /**
     * One page of the month-window paging (see EventWindow). The window bounds
     * are part of the cache key, so every page caches independently — and since
     * the bounds only move when the calendar month rolls over, the keys stay
     * stable between requests instead of shifting continuously.
     */
    public static function findInWindow(
        array $calendarIds,
        ?string $startFrom,
        ?string $startBefore,
        int $limit,
        int $offset = 0,
        array $tagIds = []
    ): array {
        $key = self::cacheKey($calendarIds, $limit, $startFrom, $startBefore, 'events', $offset, '', $tagIds);
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $events = (new EventRepository())->findInWindow($calendarIds, $startFrom, $startBefore, $limit, $offset, '', $tagIds);
        self::store($key, $events);

        return $events;
    }

    /**
     * Ein Monat (oder jeder andere Bereich) der Monatsansicht, siehe
     * EventRepository::findInRange(). Eigener Praefix `month`, damit der
     * Schluessel nie mit dem eines Listenfensters mit denselben Grenzen
     * zusammenfaellt.
     */
    public static function findInRange(array $calendarIds, string $from, string $before, array $tagIds = []): array
    {
        $key = self::cacheKey($calendarIds, 0, $from, $before, 'month', 0, '', $tagIds);
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $events = (new EventRepository())->findInRange($calendarIds, $from, $before, $tagIds);
        self::store($key, $events);

        return $events;
    }

    public static function findUpcoming(array $calendarIds, int $limit, array $tagIds = []): array
    {
        return self::findInWindow($calendarIds, null, null, $limit, 0, $tagIds);
    }

    /**
     * Cached counterpart of EventRepository::hasEventsFrom() — the "is there
     * another page?" check runs on every rendered list, so it gets the same
     * treatment as the event query itself. Stored as an int rather than a bool
     * because get_transient() returns false for "not cached", which would be
     * indistinguishable from a cached `false`.
     */
    public static function hasEventsFrom(array $calendarIds, string $startFrom, array $tagIds = []): bool
    {
        $key = self::cacheKey($calendarIds, 0, $startFrom, null, 'events_more', 0, '', $tagIds);
        $cached = get_transient($key);

        if (is_numeric($cached)) {
            return (int) $cached === 1;
        }

        $hasMore = (new EventRepository())->hasEventsFrom($calendarIds, $startFrom, $tagIds);
        self::store($key, $hasMore ? 1 : 0);

        return $hasMore;
    }

    /**
     * Zwischengespeichertes EventRepository::hasEventsEndingAfter() fuer den
     * Knopf „›" der Monatsansicht; als int gespeichert wie hasEventsFrom().
     */
    public static function hasEventsEndingAfter(array $calendarIds, string $after, array $tagIds = []): bool
    {
        $key = self::cacheKey($calendarIds, 0, $after, null, 'month_more', 0, '', $tagIds);
        $cached = get_transient($key);

        if (is_numeric($cached)) {
            return (int) $cached === 1;
        }

        $hasMore = (new EventRepository())->hasEventsEndingAfter($calendarIds, $after, $tagIds);
        self::store($key, $hasMore ? 1 : 0);

        return $hasMore;
    }

    /**
     * Cached counterpart of EventRepository::calendarIdsWithUpcoming() — the
     * toolbar asks it on every rendered list, exactly like the "is there
     * another page?" check above, so it gets the same treatment.
     *
     * Wrapped in an array before storing (and unwrapped on read) because the
     * honest answer can be the empty list, which get_transient() would hand
     * back as `false`, i.e. as a cache miss, on every single request.
     *
     * @param int[] $calendarIds
     *
     * @return int[]
     */
    public static function calendarIdsWithUpcoming(array $calendarIds, array $tagIds = []): array
    {
        $key = self::cacheKey($calendarIds, 0, null, null, 'events_calendars', 0, '', $tagIds);
        $cached = get_transient($key);

        if (is_array($cached) && array_key_exists('ids', $cached)) {
            return $cached['ids'];
        }

        $ids = (new EventRepository())->calendarIdsWithUpcoming($calendarIds, $tagIds);
        self::store($key, ['ids' => $ids]);

        return $ids;
    }

    /**
     * Zwilling von calendarIdsWithUpcoming() fuer die Tags (seit 2.3), siehe
     * EventRepository::tagIdsWithUpcoming().
     *
     * @param int[] $calendarIds
     * @param int[] $tagIds
     *
     * @return int[]
     */
    public static function tagIdsWithUpcoming(array $calendarIds, array $tagIds = []): array
    {
        $key = self::cacheKey($calendarIds, 0, null, null, 'events_tags', 0, '', $tagIds);
        $cached = get_transient($key);

        if (is_array($cached) && array_key_exists('ids', $cached)) {
            return $cached['ids'];
        }

        $ids = (new EventRepository())->tagIdsWithUpcoming($calendarIds, $tagIds);
        self::store($key, ['ids' => $ids]);

        return $ids;
    }

    /**
     * Cached counterpart of the "answer a toolbar question completely" query:
     * the frontend search across the whole sync horizon, the eventfinder's
     * timeframe ranges, or both at once. Search terms are unbounded user input,
     * so they enter the key as a hash. Requests from the public endpoint only
     * read this cache and never add to it (see setReadOnly()): every distinct
     * term would otherwise leave its own row in `wp_options`. The query behind
     * it is a LIKE over a few hundred rows with a hard LIMIT.
     */
    public static function findMatching(
        array $calendarIds,
        string $search,
        ?string $startFrom,
        ?string $startBefore,
        int $limit,
        array $tagIds = []
    ): array {
        $key = self::cacheKey($calendarIds, $limit, $startFrom, $startBefore, 'events_search', 0, md5($search), $tagIds);
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $events = (new EventRepository())->findInWindow($calendarIds, $startFrom, $startBefore, $limit, 0, $search, $tagIds);
        self::store($key, $events);

        return $events;
    }

    /**
     * Called by SyncEngine::run() after a successful sync. Bumps a version counter
     * rather than deleting transients directly: the read methods above are called
     * with a different calendar_ids/limit/window combination per shortcode/block/
     * WPBakery instance and per page, so there's no fixed, enumerable set of cache
     * keys to delete — the old-version entries are simply never read again and
     * expire on their own TTL.
     */
    public static function flush(): void
    {
        update_option(self::VERSION_OPTION, (int) get_option(self::VERSION_OPTION, 0) + 1, false);
    }

    /**
     * Die Serienlängen zu den Terminen einer Seite, in einer Abfrage und
     * danach aus dem Zwischenspeicher — dieselbe Behandlung wie die Liste
     * selbst, denn die Zahl steht auf jedem Serienknopf und im Popup-Modus
     * rendert jede Kachel ihre eigene Detailansicht mit.
     *
     * Der Schlüssel führt die sortierte Liste der Serien-IDs mit: Zwei Seiten
     * mit verschiedenen Terminen haben verschiedene Antworten. Und wie bei
     * calendarIdsWithUpcoming() geht die Antwort in ein Array, bevor sie
     * gespeichert wird — die ehrliche Antwort kann leer sein, und ein leeres
     * Array wäre von get_transient()'s „nicht da" sonst nicht zu
     * unterscheiden.
     *
     * @param int[] $ctEventIds
     *
     * @return array<int, int>
     */
    public static function seriesCounts(array $ctEventIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ctEventIds))));
        if ($ids === []) {
            return [];
        }

        sort($ids);
        $key = self::cacheKey([], 0, null, null, 'series', 0, implode(',', $ids));
        $cached = get_transient($key);

        if (is_array($cached) && array_key_exists('counts', $cached)) {
            return $cached['counts'];
        }

        $counts = (new EventRepository())->seriesCounts($ids);
        self::store($key, ['counts' => $counts]);

        return $counts;
    }

    /**
     * Die Zusätze für gleichnamige Termine am selben Tag (siehe
     * EventSlug::suffixes()), einmal für alle Termine statt einmal je Verweis.
     *
     * Wird auch im Nur-Lesen-Betrieb gespeichert: Der Schlüssel hängt allein an
     * den aktiven Kalendern, nicht an der Anfrage.
     *
     * @param int[] $calendarIds
     *
     * @return array<string, string>
     */
    public static function slugSuffixes(array $calendarIds): array
    {
        if ($calendarIds === []) {
            return [];
        }

        $key = self::cacheKey($calendarIds, 0, null, null, 'slugs');
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $suffixes = EventSlug::suffixes((new EventRepository())->slugSources($calendarIds));
        set_transient($key, $suffixes, self::TTL);

        return $suffixes;
    }

    /**
     * $extra carries whatever a single caller adds on top of the shared
     * calendar/limit/window identity — today only findMatching()'s hashed
     * search term, which must not collide with the same window's unfiltered
     * entry.
     */
    private static function cacheKey(
        array $calendarIds,
        int $limit,
        ?string $startFrom = null,
        ?string $startBefore = null,
        string $prefix = 'events',
        int $offset = 0,
        string $extra = '',
        array $tagIds = []
    ): string {
        $calendarIds = array_map('intval', $calendarIds);
        sort($calendarIds);
        $tagIds = array_map('intval', $tagIds);
        sort($tagIds);

        $version = (int) get_option(self::VERSION_OPTION, 0);
        $parts = implode(',', $calendarIds) . '|' . $limit . '|' . ($startFrom ?? '')
            . '|' . ($startBefore ?? '') . '|' . $offset . '|' . $extra;

        // Nur angehaengt, wenn es Tags gibt: So behalten alle Schluessel ohne
        // Tag-Filter ihre bisherige Form, und ein Update leert nicht den
        // ganzen Zwischenspeicher.
        if ($tagIds !== []) {
            $parts .= '|t' . implode(',', $tagIds);
        }

        return 'ctp_' . $prefix . '_' . $version . '_' . md5($parts);
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Groups;

use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Frontend\HostedPage;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Settings;

/**
 * Die Einstellungen des Reiters „Gruppen": welche Gruppen-Homepages
 * uebernommen werden und wie oft.
 *
 * Eine eigene Option statt zweier weiterer Schluessel in `ctp_settings`, aus
 * zwei Gruenden. SettingsSanitizer::sanitize() gibt eine feste
 * Schluesselliste zurueck, jeder neue Schluessel muesste dort nachgetragen
 * werden, sonst verschwindet er beim naechsten Speichern irgendeines anderen
 * Reiters still. Und die Gruppen haben einen eigenen Takt: Installer haengt an
 * `update_option_ctp_group_settings`, ohne bei jedem Speichern des Design-Tabs
 * nachsehen zu muessen, ob sich hier etwas geaendert hat.
 */
final class GroupSettings
{
    public const OPTION_KEY = 'ctp_group_settings';

    /** Die Optionsgruppe fuer settings_fields() im Formular des Reiters. */
    public const OPTION_GROUP = 'churchtools-plugin-groups';

    /**
     * Standard seltener als bei den Terminen, und „Woechentlich" kam hier
     * zuerst (Nutzerwunsch 2026-09-14: „stuendlich ist fuer unseren Anwendungsfall
     * aktuell zu haeufig"). Eine Gruppe aendert Treffpunkt oder Beschreibung
     * selten; was sich oefter bewegt, sind die freien Plaetze, und die zeigt
     * die Anmeldung in ChurchTools ohnehin mit dem echten Stand an.
     *
     * Die Auswahl selbst ist seit 2026-09-15 dieselbe wie bei den Terminen
     * (siehe Installer::SYNC_INTERVALS); verschieden ist nur der Standard.
     */
    public const INTERVALS = Installer::SYNC_INTERVALS;

    public const DEFAULT_INTERVAL = 'daily';

    /**
     * Wo der Button nach ChurchTools steht: auf Kachel und im Popup, nur im
     * Popup oder nirgends (seit 2.11).
     */
    public const CTA_MODES = ['both', 'popup', 'none'];

    /** Was ein Klick auf eine Gruppenkachel tut (seit 2.12). */
    public const CLICK_MODES = ['popup', 'page', 'none'];

    public static function defaults(): array
    {
        return [
            /**
             * Nach ChurchTools-ID der Homepage:
             * [ 'name' => string, 'hash' => string, 'enabled' => bool ]
             */
            'homepages' => [],
            'sync_interval' => self::DEFAULT_INTERVAL,
            /**
             * Treffpunkte uebernehmen und anzeigen (seit 2.11). Ab Werk aus:
             * Hauskreise treffen sich oft privat, und ChurchTools liefert die
             * Orte auch, wenn die Karte dort ausgeschaltet ist.
             */
            'show_places' => false,
            'cta' => 'both',
            'click' => 'popup',
            /** Elternseite der Gruppenseiten, 0 = keine (Frontend\GroupDetailPage). */
            'page_id' => 0,
            /** Gruppenseiten fuer Suchmaschinen freigeben, ab Werk aus: Namen nennen oft Personen. */
            'page_index' => false,
        ];
    }

    public static function get(): array
    {
        $stored = get_option(self::OPTION_KEY, []);
        $settings = wp_parse_args(is_array($stored) ? $stored : [], self::defaults());

        // In der Option kann etwas anderes liegen als das, was dieses Plugin
        // schreibt - ein teilweise eingespieltes Backup, ein fremdes Skript.
        // Am 2026-09-14 in der Testumgebung selbst erzeugt: ein update_option()
        // ohne registrierten Sanitizer legte Eintraege ohne Name und Hash ab,
        // und der Reiter haette jeden davon mit einer PHP-Warnung gezeigt.
        $homepages = [];

        foreach (is_array($settings['homepages']) ? $settings['homepages'] : [] as $id => $homepage) {
            if ((int) $id <= 0 || !is_array($homepage) || !is_string($homepage['hash'] ?? null)) {
                continue;
            }

            $homepages[(int) $id] = [
                'name' => is_string($homepage['name'] ?? null) ? $homepage['name'] : '',
                'hash' => $homepage['hash'],
                'enabled' => !empty($homepage['enabled']),
            ];
        }

        $settings['homepages'] = $homepages;
        $settings['show_places'] = !empty($settings['show_places']);

        if (!in_array($settings['cta'], self::CTA_MODES, true)) {
            $settings['cta'] = 'both';
        }

        if (!in_array($settings['click'], self::CLICK_MODES, true)) {
            $settings['click'] = 'popup';
        }

        $settings['page_id'] = max(0, (int) $settings['page_id']);
        $settings['page_index'] = !empty($settings['page_index']);

        if (!in_array($settings['sync_interval'], self::INTERVALS, true)) {
            $settings['sync_interval'] = self::DEFAULT_INTERVAL;
        }

        return $settings;
    }

    /**
     * Wie SettingsSanitizer::sanitizeCalendars(): Aus dem Formular kommt nur der
     * Haken. Name und Hash stehen nicht im Formular und werden nie von dort
     * uebernommen - der Hash landet im Pfad eines API-Aufrufs, und was dort
     * steht, soll nur aus einer ChurchTools-Antwort stammen koennen. Eine ID,
     * die nicht in der gespeicherten Liste steht, faellt heraus.
     *
     * Ein fehlender Schluessel heisst „nicht abgeschickt", nicht „leeren" -
     * dieselbe Regel wie in SettingsSanitizer::sanitize(). Wichtig beim ersten Speichern:
     * Da laeuft dieser Sanitizer zweimal, der zweite Durchlauf sieht die
     * Ausgabe des ersten. `enabled` ist dann schon ein bool und bleibt es.
     */
    public static function sanitize(?array $input): array
    {
        $input ??= [];
        $existing = self::get();

        $interval = $existing['sync_interval'];
        if (array_key_exists('sync_interval', $input) && in_array($input['sync_interval'], self::INTERVALS, true)) {
            $interval = $input['sync_interval'];
        }

        $showPlaces = $existing['show_places'];
        if (array_key_exists('show_places', $input)) {
            $showPlaces = !empty($input['show_places']);
        }

        $cta = $existing['cta'];
        if (array_key_exists('cta', $input) && in_array($input['cta'], self::CTA_MODES, true)) {
            $cta = $input['cta'];
        }

        $click = $existing['click'];
        if (array_key_exists('click', $input) && in_array($input['click'], self::CLICK_MODES, true)) {
            $click = $input['click'];
        }

        $pageId = $existing['page_id'];
        if (array_key_exists('page_id', $input)) {
            $pageId = HostedPage::chosenPageId((int) $input['page_id'], $pageId, [
                (int) (Settings::get()['detail_page_id'] ?? 0) => __('Diese Seite ist schon die Elternseite der Termine. Gruppen brauchen eine eigene.', 'churchtools-plugin'),
                PostSettings::get()['page_id'] => __('Diese Seite ist schon die Elternseite der Beiträge. Gruppen brauchen eine eigene.', 'churchtools-plugin'),
            ]);
        }

        $pageIndex = $existing['page_index'];
        if (array_key_exists('page_index', $input)) {
            $pageIndex = !empty($input['page_index']);
        }

        $homepages = $existing['homepages'];
        if (array_key_exists('homepages', $input) && is_array($input['homepages'])) {
            foreach ($homepages as $id => $homepage) {
                if (!array_key_exists($id, $input['homepages'])) {
                    continue;
                }

                $homepages[$id]['enabled'] = !empty($input['homepages'][$id]['enabled']);
            }
        }

        return [
            'homepages' => $homepages,
            'sync_interval' => $interval,
            'show_places' => $showPlaces,
            'cta' => $cta,
            'click' => $click,
            'page_id' => $pageId,
            'page_index' => $pageIndex,
        ];
    }

    /**
     * Schreibt eine frisch aus ChurchTools gebaute Liste am Sanitizer vorbei -
     * aus demselben Grund wie CalendarList::refresh(): Der Sanitizer
     * haengt an jedem update_option() dieser Option und liesse beim ersten
     * Abruf keine einzige Homepage durch, weil noch keine „bekannt" ist.
     */
    public static function saveHomepages(array $homepages): void
    {
        $settings = self::get();
        $settings['homepages'] = $homepages;

        remove_filter('sanitize_option_' . self::OPTION_KEY, [self::class, 'sanitize']);
        update_option(self::OPTION_KEY, $settings);
        add_filter('sanitize_option_' . self::OPTION_KEY, [self::class, 'sanitize']);
    }

    /**
     * @return array<int, array{name: string, hash: string, enabled: bool}>
     */
    public static function enabledHomepages(?array $settings = null): array
    {
        $settings ??= self::get();

        return array_filter(
            $settings['homepages'],
            static fn ($homepage): bool => is_array($homepage) && !empty($homepage['enabled'])
        );
    }

    /**
     * Die Homepage zu einer Angabe aus Shortcode, Block oder WPBakery - als ID
     * oder als Name, wie beim Attribut `calendar` der Termine. Gesucht wird nur
     * unter den angehakten Homepages: Eine abgewaehlte hat keine Daten mehr,
     * und ein Shortcode soll nicht die Hintertuer zu ihr sein.
     *
     * Ohne Angabe gilt die einzige angehakte Homepage, falls es genau eine
     * gibt. Bei mehreren waere jede Wahl geraten.
     */
    public static function resolveHomepageId(string $ref, ?array $settings = null): ?int
    {
        $enabled = self::enabledHomepages($settings);
        $ref = trim($ref);

        if ($ref === '') {
            return count($enabled) === 1 ? (int) array_key_first($enabled) : null;
        }

        // Erst als ID, dann als Name - nicht entweder oder: Eine Homepage darf
        // „2026" heissen, und die Zahl allein saehe sonst nur nach einer ID.
        if (ctype_digit($ref) && array_key_exists((int) $ref, $enabled)) {
            return (int) $ref;
        }

        foreach ($enabled as $id => $homepage) {
            if (mb_strtolower(trim((string) $homepage['name'])) === mb_strtolower($ref)) {
                return (int) $id;
            }
        }

        return null;
    }

    /**
     * Die Homepages einer Liste: ohne Angabe alle angehakten in gespeicherter
     * Reihenfolge, sonst die eine genannte - oder keine, wenn es sie nicht
     * (mehr) gibt.
     *
     * @return list<int>
     */
    public static function resolveHomepageIds(string $ref, ?array $settings = null): array
    {
        if (trim($ref) === '') {
            return array_map('intval', array_keys(self::enabledHomepages($settings)));
        }

        $id = self::resolveHomepageId($ref, $settings);

        return $id !== null ? [$id] : [];
    }
}

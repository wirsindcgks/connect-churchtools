<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Posts;

use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Frontend\HostedPage;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Settings;

/**
 * Die Einstellungen des Bereichs „Beiträge": ob Beitraege uebernommen werden
 * und wie oft - und ob das Gruppen-Popup sie zeigt.
 *
 * Eine eigene Option wie bei den Gruppen (siehe GroupSettings fuer die
 * Gruende). Der Schalter steht bewusst vor allem anderen: Ohne ihn fragt das
 * Plugin ChurchTools nicht nach Beitraegen, auch wenn die Verbindung steht
 * (Nutzerentscheidung 2026-10-07: „nur, wenn im WP-Backend der Sync von
 * Beitraegen aktiviert ist"). Eine Auswahl wie die Kalender oder Homepages
 * gibt es nicht - ChurchTools entscheidet ueber die Sichtbarkeit von Gruppe
 * und Beitrag, was oeffentlich ist; welche Gruppen eine Seite zeigt, waehlt
 * die Einbindung.
 */
final class PostSettings
{
    public const OPTION_KEY = 'ctp_post_settings';

    /** Die Optionsgruppe fuer settings_fields() im Formular des Reiters. */
    public const OPTION_GROUP = 'churchtools-plugin-posts';

    public const INTERVALS = Installer::SYNC_INTERVALS;

    /**
     * Stuendlich wie bei den Terminen, nicht taeglich wie bei den Gruppen:
     * Ein Beitrag ist eine Neuigkeit, und ein Lauf ist ein einziger Abruf.
     */
    public const DEFAULT_INTERVAL = 'hourly';

    /**
     * Mehr Beitraege lassen sich nicht vorhalten: Jeder kann Bilder in die
     * Mediathek bringen, und alle stehen in einer Option.
     */
    public const MAX_POSTS_LIMIT = 100;

    /** Was ein Klick auf eine Beitragskachel tut (seit 2.12). */
    public const CLICK_MODES = ['popup', 'page', 'none'];

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'sync_interval' => self::DEFAULT_INTERVAL,
            'group_popup' => false,
            'max_posts' => PostSync::MAX_POSTS,
            'click' => 'popup',
            /** Elternseite der Beitragsseiten, 0 = keine (Frontend\PostDetailPage). */
            'page_id' => 0,
            /** Fuer Suchmaschinen freigeben, ab Werk aus: Beitraege richten sich meist an die eigene Gruppe. */
            'page_index' => false,
        ];
    }

    public static function get(): array
    {
        $stored = get_option(self::OPTION_KEY, []);
        $settings = wp_parse_args(is_array($stored) ? $stored : [], self::defaults());

        $settings['enabled'] = !empty($settings['enabled']);
        $settings['group_popup'] = !empty($settings['group_popup']);

        if (!in_array($settings['sync_interval'], self::INTERVALS, true)) {
            $settings['sync_interval'] = self::DEFAULT_INTERVAL;
        }

        return [
            'enabled' => $settings['enabled'],
            'sync_interval' => $settings['sync_interval'],
            'group_popup' => $settings['group_popup'],
            'max_posts' => is_numeric($settings['max_posts'])
                ? self::clampMaxPosts($settings['max_posts'])
                : PostSync::MAX_POSTS,
            'click' => in_array($settings['click'], self::CLICK_MODES, true) ? $settings['click'] : 'popup',
            'page_id' => max(0, (int) $settings['page_id']),
            'page_index' => !empty($settings['page_index']),
        ];
    }

    /** @param int|float|string $value eine Zahl */
    private static function clampMaxPosts($value): int
    {
        return min(self::MAX_POSTS_LIMIT, max(1, (int) $value));
    }

    public static function isEnabled(?array $settings = null): bool
    {
        $settings ??= self::get();

        return !empty($settings['enabled']);
    }

    /**
     * Ob das Gruppen-Popup die neuesten Beitraege der Gruppe zeigt (seit 2.4).
     * Ein Wert ohne Beitraege-Sync zeigt ohnehin nichts: visiblePosts() ist
     * dann leer.
     */
    public static function showInGroupPopup(?array $settings = null): bool
    {
        $settings ??= self::get();

        return !empty($settings['group_popup']);
    }

    /**
     * Ein fehlender Schluessel heisst „nicht abgeschickt", nicht „leeren" -
     * dieselbe Regel wie in GroupSettings::sanitize(). Der Schalter kommt mit
     * einem versteckten `0`-Zwilling, damit „abgehakt" von „nicht auf dieser
     * Seite" unterscheidbar bleibt.
     */
    public static function sanitize(?array $input): array
    {
        $input ??= [];
        $existing = self::get();

        $interval = $existing['sync_interval'];
        if (array_key_exists('sync_interval', $input) && in_array($input['sync_interval'], self::INTERVALS, true)) {
            $interval = $input['sync_interval'];
        }

        $click = $existing['click'];
        if (array_key_exists('click', $input) && in_array($input['click'], self::CLICK_MODES, true)) {
            $click = $input['click'];
        }

        $pageId = $existing['page_id'];
        if (array_key_exists('page_id', $input)) {
            $pageId = HostedPage::chosenPageId((int) $input['page_id'], $pageId, [
                (int) (Settings::get()['detail_page_id'] ?? 0) => __('Diese Seite ist schon die Elternseite der Termine. Beiträge brauchen eine eigene.', 'churchtools-plugin'),
                GroupSettings::get()['page_id'] => __('Diese Seite ist schon die Elternseite der Gruppen. Beiträge brauchen eine eigene.', 'churchtools-plugin'),
            ]);
        }

        return [
            'enabled' => array_key_exists('enabled', $input) ? !empty($input['enabled']) : $existing['enabled'],
            'sync_interval' => $interval,
            'group_popup' => array_key_exists('group_popup', $input) ? !empty($input['group_popup']) : $existing['group_popup'],
            'max_posts' => is_numeric($input['max_posts'] ?? null)
                ? self::clampMaxPosts($input['max_posts'])
                : $existing['max_posts'],
            'click' => $click,
            'page_id' => $pageId,
            'page_index' => array_key_exists('page_index', $input) ? !empty($input['page_index']) : $existing['page_index'],
        ];
    }
}

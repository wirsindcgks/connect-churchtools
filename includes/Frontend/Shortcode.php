<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\TagList;

final class Shortcode
{
    /**
     * Die Shortcodes des Plugins mit ihrer Methode. Assets liest dieselbe
     * Liste, um zu entscheiden, auf welchen Seiten Stylesheet und Skript
     * geladen werden - ein neuer Shortcode kann dort nicht mehr fehlen.
     */
    public const TAGS = ['ctp_events', 'ctp_groups', 'ctp_posts'];

    private const METHODS = [
        'ctp_events' => 'render',
        'ctp_groups' => 'renderGroups',
        'ctp_posts' => 'renderPosts',
    ];

    public function register(): void
    {
        foreach (self::TAGS as $tag) {
            add_shortcode($tag, [$this, self::METHODS[$tag]]);
        }
    }

    /**
     * [ctp_groups homepage="Kleingruppen" columns="3"] - die Homepage als Name
     * oder ID, wie `calendar` bei den Terminen. Ohne Angabe gelten alle
     * angehakten Homepages (siehe GroupSettings::resolveHomepageIds()).
     *
     * [ctp_groups groups="514,269" layout="featured"] - einzelne Gruppen nach
     * ID, in dieser Reihenfolge, statt einer Homepage (plan.md, G1/G2). IDs und
     * keine Namen: Gruppennamen sind nicht eindeutig und werden oefter
     * umbenannt als Homepages. Steht beides da, gilt `groups` - ausser
     * `source="homepage"` sagt es anders (so schreibt es das WPBakery-Element).
     *
     * [ctp_groups homepage="Kleingruppen" finder="1" search="1"] - mit
     * Gruppenfinder (Kategorie, Wochentag, Zielgruppe) und Suchleiste ueber
     * dem Raster; zwei Schalter wie `eventfinder` und `search` bei den Terminen.
     *
     * @param mixed $atts Attribute-Array; ohne Attribute uebergibt WordPress ''.
     */
    public function renderGroups($atts): string
    {
        $atts = shortcode_atts([
            'source' => '',
            'homepage' => '',
            'groups' => '',
            'layout' => 'grid',
            'columns' => 3,
            'finder' => '0',
            'search' => '0',
            'click' => 'default',
        ], $atts, 'ctp_groups');

        return (new GroupListRenderer())->render([
            'source' => (string) $atts['source'],
            'homepage' => (string) $atts['homepage'],
            'groups' => (string) $atts['groups'],
            'layout' => (string) $atts['layout'],
            'columns' => (int) $atts['columns'],
            // Gelesen wie bei [ctp_events], damit dieselbe Schreibweise dasselbe tut.
            'finder' => (bool) $atts['finder'],
            'search' => (bool) $atts['search'],
            'click' => (string) $atts['click'],
        ]);
    }

    /**
     * [ctp_posts] - die neuesten Beitraege aller oeffentlichen Gruppen.
     *
     * [ctp_posts groups="31,44" limit="3" layout="featured"] - nur die
     * Beitraege dieser Gruppen, nach ID wie `groups` bei [ctp_groups]. `limit`
     * zaehlt Beitraege wie bei [ctp_events]; 0 heisst alle gespeicherten.
     *
     * @param mixed $atts Attribute-Array; ohne Attribute uebergibt WordPress ''.
     */
    public function renderPosts($atts): string
    {
        $atts = shortcode_atts([
            'groups' => '',
            'layout' => 'grid',
            'columns' => 3,
            'limit' => PostListRenderer::DEFAULT_LIMIT,
            'finder' => '0',
            'search' => '0',
            // Wie bei [ctp_events] benannt, dort aber ab Werk an; hier aus,
            // damit bestehende Seiten bleiben, wie sie sind.
            'paging' => '0',
            'click' => 'default',
        ], $atts, 'ctp_posts');

        return (new PostListRenderer())->render([
            'groups' => (string) $atts['groups'],
            'layout' => (string) $atts['layout'],
            'columns' => (int) $atts['columns'],
            'limit' => $atts['limit'],
            'finder' => $atts['finder'],
            'search' => $atts['search'],
            'paging' => $atts['paging'],
            'click' => (string) $atts['click'],
        ]);
    }

    /**
     * Der Eventfinder ist an, wenn `finder` oder der aeltere Name `eventfinder`
     * ihn einschaltet - `finder` heisst der Schalter wie bei [ctp_groups].
     *
     * @param array<string, mixed> $atts nach shortcode_atts()
     */
    public static function finderEnabled(array $atts): bool
    {
        return (bool) ($atts['finder'] ?? false) || (bool) ($atts['eventfinder'] ?? false);
    }

    /**
     * @param mixed $atts Attribute-Array; ohne Attribute uebergibt WordPress ''.
     */
    public function render($atts): string
    {
        $atts = shortcode_atts([
            'calendar' => '',
            // Seit 2.3: nur Termine mit mindestens einem dieser Tags - Namen
            // oder IDs, kommagetrennt wie `calendar`. Nur im Reiter „Tags"
            // angehakte zaehlen (TagList::resolveRefs()).
            'tags' => '',
            'layout' => 'list',
            // 0 = uncapped: how much is shown is decided by the time window
            // ("months" below), not by a count. Still honored when set, as a
            // safety cap per page — and it remains the only knob for the
            // count-based "upcoming" layout, which isn't paged.
            'limit' => 0,
            'columns' => 3,
            'click' => 'default',
            'filter' => '0',
            'search' => '0',
            'month_dividers' => '0',
            // `finder` heisst der Schalter wie bei [ctp_groups]; `eventfinder`
            // ist der aeltere Name und gilt weiter (Kompatibilitaetszusage).
            'finder' => '0',
            'eventfinder' => '0',
            // 0 = fall back to the Design tab's global "Zeitraum pro Seite".
            'months' => 0,
            'paging' => '1',
            // 1 = wie unter Design eingestellt; 0 blendet den Kalendernamen an
            // den Terminen dieser Einbindung aus.
            'calendar_name' => '1',
        ], $atts, 'ctp_events');

        $refs = array_filter(array_map('trim', explode(',', (string) $atts['calendar'])));
        $calendarIds = Settings::resolveCalendarIds($refs);

        return (new EventListRenderer())->render([
            'calendar_ids' => $calendarIds,
            'tag_ids' => TagList::resolveRefs(explode(',', (string) $atts['tags'])),
            'layout' => $atts['layout'],
            'limit' => (int) $atts['limit'],
            'columns' => (int) $atts['columns'],
            'click' => $atts['click'],
            'filter' => (bool) $atts['filter'],
            'search' => (bool) $atts['search'],
            'month_dividers' => (bool) $atts['month_dividers'],
            'eventfinder' => self::finderEnabled($atts),
            'months' => (int) $atts['months'],
            'paging' => (bool) $atts['paging'],
            'calendar_name' => (bool) $atts['calendar_name'],
        ]);
    }
}

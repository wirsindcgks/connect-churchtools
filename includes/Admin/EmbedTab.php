<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Settings;

/**
 * Der Reiter „Einbinden" im Bereich „Events": die drei Wege (Shortcode,
 * Block, WPBakery-Element) und die Referenz der Shortcode-Attribute.
 *
 * Bis 1.38 Teil von SettingsPage, herausgeloest wie GroupsTab/PostsTab
 * (5.1 im Review-Plan). Das Gegenstueck fuer Gruppen ist
 * GroupsTab::renderEmbed().
 */
final class EmbedTab
{
    /**
     * Der Tab „Einbinden": die Shortcode-Referenz, die bis 1.5.2 unter dem
     * Design-Tab hing.
     *
     * Sie gehoerte dort nie hin. Man liest sie, waehrend man eine *Seite*
     * baut, nicht waehrend man das Aussehen einstellt — und sie war das
     * laengste Stueck des ohnehin laengsten Bildschirms, sodass die
     * Design-Einstellungen darueber im Scrollen verschwanden. Ein eigener Tab
     * ist auffindbar (anders als WordPress' eingeklappte „Hilfe" oben rechts)
     * und nimmt dem Design-Tab seine halbe Hoehe.
     */
    public static function render(): void
    {
        ?>
        <div class="ctp-panel">
            <h2><?php esc_html_e('Einbinden', 'churchtools-plugin'); ?></h2>
            <p class="description">
                <?php esc_html_e('Per Shortcode, Block oder WPBakery-Element – alle zeigen dasselbe.', 'churchtools-plugin'); ?>
            </p>
        </div>
        <?php self::renderShortcodeReference(); ?>
        <?php
    }

    private static function renderShortcodeReference(): void
    {
        $calendars = Settings::get()['calendars'];
        $enabledIds = Settings::getEnabledCalendarIds();
        $exampleCalendar = '';
        if ($enabledIds !== []) {
            $firstId = $enabledIds[0];
            $exampleCalendar = $calendars[$firstId]['name'] ?? (string) $firstId;
        }

        $examples = [
            [
                'label' => __('Liste', 'churchtools-plugin'),
                'code' => $exampleCalendar !== ''
                    ? sprintf('[ctp_events calendar="%s" layout="list"]', $exampleCalendar)
                    : '[ctp_events layout="list"]',
            ],
            [
                'label' => __('Liste mit Filter, Suche & Monatstrennern', 'churchtools-plugin'),
                'code' => '[ctp_events layout="list" filter="1" search="1" month_dividers="1"]',
            ],
            [
                'label' => __('Raster mit Eventfinder und Suche', 'churchtools-plugin'),
                'code' => '[ctp_events layout="grid" finder="1" search="1"]',
            ],
            [
                'label' => __('Raster', 'churchtools-plugin'),
                'code' => '[ctp_events layout="grid" columns="3"]',
            ],
            [
                'label' => __('Kurzer Teaser ohne Nachladen', 'churchtools-plugin'),
                'code' => '[ctp_events layout="grid" limit="3" paging="0"]',
            ],
            [
                'label' => __('Nächster Termin', 'churchtools-plugin'),
                'code' => '[ctp_events layout="upcoming" limit="4"]',
            ],
            [
                'label' => __('Monatskalender', 'churchtools-plugin'),
                'code' => '[ctp_events layout="month" click="popup" filter="1"]',
            ],
        ];
        ?>
        <?php // Beispiele zuerst: Wer hier landet, will meistens etwas kopieren
        // und nicht nachschlagen. Die vollstaendige Attributliste steht im
        // Panel darunter, fuer die selteneren Faelle. ?>
        <div class="ctp-panel">
            <h2><?php esc_html_e('Beispiele zum Kopieren', 'churchtools-plugin'); ?></h2>
            <ul class="ctp-shortcode-examples">
                <?php foreach ($examples as $example) : ?>
                    <li>
                        <span class="ctp-shortcode-label"><?php echo esc_html($example['label']); ?></span>
                        <code><?php echo esc_html($example['code']); ?></code>
                        <button type="button" class="button button-small ctp-copy-shortcode" data-shortcode="<?php echo esc_attr($example['code']); ?>" aria-label="<?php echo esc_attr(SettingsPage::namedAction(__('Kopieren', 'churchtools-plugin'), $example['label'])); ?>">
                            <?php esc_html_e('Kopieren', 'churchtools-plugin'); ?>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="ctp-panel">
            <h2><?php esc_html_e('Alle Attribute', 'churchtools-plugin'); ?></h2>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Attribut', 'churchtools-plugin'); ?></th>
                        <th><?php esc_html_e('Beschreibung', 'churchtools-plugin'); ?></th>
                        <th><?php esc_html_e('Standard', 'churchtools-plugin'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>calendar</code></td>
                        <td><?php esc_html_e('Kalender-IDs oder -Namen, kommagetrennt; leer = alle aktiven.', 'churchtools-plugin'); ?></td>
                        <td>&ndash;</td>
                    </tr>
                    <tr>
                        <td><code>tags</code></td>
                        <td><?php esc_html_e('Tag-Namen oder -IDs, kommagetrennt; nur eingeschaltete Tags zählen.', 'churchtools-plugin'); ?></td>
                        <td>&ndash;</td>
                    </tr>
                    <tr>
                        <td><code>layout</code></td>
                        <td><code>list</code> &middot; <code>grid</code> &middot; <code>upcoming</code> &middot; <code>month</code></td>
                        <td><code>list</code></td>
                    </tr>
                    <tr>
                        <td><code>limit</code></td>
                        <td>
                            <?php esc_html_e('Höchstzahl, 0 = unbegrenzt (bei upcoming 10).', 'churchtools-plugin'); ?>
                        </td>
                        <td><code>0</code></td>
                    </tr>
                    <tr>
                        <td><code>months</code></td>
                        <td>
                            <?php
                            printf(
                                /* translators: %d: globally configured number of months per page. */
                                esc_html__('Monate pro Seite, 0 = Wert unter „Design“ (aktuell %d).', 'churchtools-plugin'),
                                (int) Settings::get()['paging_months']
                            );
                            ?>
                        </td>
                        <td><code>0</code></td>
                    </tr>
                    <tr>
                        <td><code>paging</code></td>
                        <td><?php esc_html_e('0 blendet „Weitere Termine laden“ aus.', 'churchtools-plugin'); ?></td>
                        <td><code>1</code></td>
                    </tr>
                    <tr>
                        <td><code>calendar_name</code></td>
                        <td><?php esc_html_e('0 blendet den Kalendernamen aus (nicht bei month), 1 = wie unter „Design“.', 'churchtools-plugin'); ?></td>
                        <td><code>1</code></td>
                    </tr>
                    <tr>
                        <td><code>columns</code></td>
                        <td><?php esc_html_e('Höchstzahl der Spalten (2–6), nur bei grid.', 'churchtools-plugin'); ?></td>
                        <td><code>3</code></td>
                    </tr>
                    <tr>
                        <td><code>click</code></td>
                        <td>
                            <code>default</code> &middot; <code>none</code> &middot; <code>popup</code> &middot; <code>page</code>
                            &ndash; <?php esc_html_e('default = wie unter „Design“', 'churchtools-plugin'); ?>
                        </td>
                        <td><code>default</code></td>
                    </tr>
                    <tr>
                        <td><code>filter</code></td>
                        <td>
                            <?php esc_html_e('Kalenderfilter, ab zwei Kalendern.', 'churchtools-plugin'); ?>
                        </td>
                        <td><code>0</code></td>
                    </tr>
                    <tr>
                        <td><code>search</code></td>
                        <td><?php esc_html_e('Suchfeld für Titel, Untertitel und Ort.', 'churchtools-plugin'); ?></td>
                        <td><code>0</code></td>
                    </tr>
                    <tr>
                        <td><code>month_dividers</code></td>
                        <td><?php esc_html_e('Termine nach Monat gruppiert.', 'churchtools-plugin'); ?></td>
                        <td><code>0</code></td>
                    </tr>
                    <tr>
                        <td><code>finder</code></td>
                        <td>
                            <?php esc_html_e('Knöpfe für Kalender, Tags und Zeitraum.', 'churchtools-plugin'); ?>
                        </td>
                        <td><code>0</code></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }
}

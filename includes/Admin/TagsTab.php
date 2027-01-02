<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\TagList;

/**
 * Der Reiter „Tags" im Bereich „Termine" (seit 2.3): welche Termin-Tags aus
 * ChurchTools auf der Website erscheinen - als Kennzeichen am Termin und als
 * Auswahl in Filter und Eventfinder.
 *
 * Gebaut wie der Reiter „Raeume": eine Liste mit Haken, gespeichert ueber
 * SettingsPage::sanitizeSettings() in `ctp_settings`. Anders als dort wirkt
 * ein Haken sofort, ohne Abgleich - die Termine tragen die IDs aller ihrer
 * Tags schon mit (Sync\TagList).
 */
final class TagsTab
{
    public static function render(): void
    {
        $tags = Settings::get()['tags'] ?? [];
        $tags = is_array($tags) ? $tags : [];
        uasort($tags, static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name']));

        $fetched = (string) get_option(TagList::FETCHED_OPTION, '');
        ?>
        <form method="post" action="options.php" class="ctp-settings-form">
            <div class="ctp-panel">
                <?php settings_fields(SettingsPage::PAGE_SLUG); ?>
                <h2><?php esc_html_e('Tags auf der Website', 'churchtools-plugin'); ?></h2>

                <p class="description">
                    <?php esc_html_e('Angehakte Tags erscheinen als farbiges Kennzeichen am Termin und zur Auswahl in Kalenderfilter und Eventfinder. Tags ohne Haken bleiben unsichtbar, denn in ChurchTools sind sie oft interne Markierungen.', 'churchtools-plugin'); ?>
                </p>

                <p class="description">
                    <?php esc_html_e('Fest auf Tags beschränken: Attribut tags im Shortcode oder Auswahl „Tags“ in Block und WPBakery-Element. Wo Kennzeichen erscheinen, regelt „Einstellungen → Design“.', 'churchtools-plugin'); ?>
                </p>

                <?php
                SettingsPage::renderActionBar(
                    'ctp-fetch-tags',
                    __('Tags von ChurchTools laden', 'churchtools-plugin'),
                    __('Jede Synchronisation gleicht die Liste automatisch mit ab – dieser Button holt sie sofort. Die Haken bleiben dabei erhalten.', 'churchtools-plugin'),
                    // Ohne Tags gibt es nichts zu speichern, dann ist Laden die Hauptaktion.
                    $tags === []
                );
                ?>

                <?php if ($tags === []) : ?>
                    <div class="notice notice-info inline">
                        <p>
                            <?php esc_html_e('Es sind keine Termin-Tags bekannt. Entweder hat die Instanz noch keine angelegt, oder die Liste wurde noch nicht geladen.', 'churchtools-plugin'); ?>
                        </p>
                    </div>
                <?php else : ?>
                    <?php if ($fetched !== '') : ?>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: date and time the tag list was last fetched */
                                esc_html__('Zuletzt geladen: %s', 'churchtools-plugin'),
                                esc_html((string) mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $fetched))
                            );
                            ?>
                        </p>
                    <?php endif; ?>

                    <p class="ctp-switch-list__label" id="ctp-tags-list-label"><?php esc_html_e('Auf der Website zeigen', 'churchtools-plugin'); ?></p>
                    <ul class="ctp-switch-list" role="list" aria-labelledby="ctp-tags-list-label">
                        <?php foreach ($tags as $id => $tag) : ?>
                            <li>
                                <?php
                                // Verstecktes Feld vor jedem Kaestchen, wie bei
                                // den Raeumen: Sonst liesse sich der letzte
                                // Haken nicht abwaehlen.
                                ?>
                                <input
                                    type="hidden"
                                    name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[tags][<?php echo esc_attr((string) $id); ?>][enabled]"
                                    value="0"
                                >
                                <input
                                    type="checkbox"
                                    id="ctp-tag-<?php echo esc_attr((string) $id); ?>"
                                    name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[tags][<?php echo esc_attr((string) $id); ?>][enabled]"
                                    value="1"
                                    <?php checked(!empty($tag['enabled'])); ?>
                                >
                                <label for="ctp-tag-<?php echo esc_attr((string) $id); ?>" class="ctp-tag-list__name">
                                    <span
                                        class="ctp-tag-list__swatch ctp-tag-list__swatch--<?php echo esc_attr(TagList::sanitizeColor((string) ($tag['color'] ?? ''))); ?>"
                                        aria-hidden="true"
                                    ></span>
                                    <?php echo esc_html((string) $tag['name']); ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <p class="description">
                        <?php esc_html_e('Die Farbe kommt aus ChurchTools. Tags ohne eigene Farbe erscheinen in der Farbe des Kalenders.', 'churchtools-plugin'); ?>
                    </p>
                <?php endif; ?>
            </div>

            <?php if ($tags !== []) : ?>
                <?php SettingsPage::renderSaveBar(); ?>
            <?php endif; ?>
        </form>
        <?php
    }

    /**
     * Uebernimmt aus dem Formular nur den Haken, und nur fuer Tags, die
     * schon in der Liste stehen - Name und Farbe kommen nie aus dem Formular
     * (Sicherheits-Review 2026-09-14: Sanitizer als Allowlist).
     *
     * @param array<int|string, mixed>               $input
     * @param array<int|string, array<string, mixed>> $existing
     *
     * @return array<int, array{name: string, color: string, enabled: bool}>
     */
    public static function sanitize(array $input, array $existing): array
    {
        $tags = [];

        foreach ($existing as $id => $tag) {
            $id = (int) $id;
            $row = $input[$id] ?? null;

            $tags[$id] = [
                'name' => (string) ($tag['name'] ?? ''),
                'color' => TagList::sanitizeColor((string) ($tag['color'] ?? '')),
                // Fehlt die Zeile im Formular (der Tag kam erst nach dem
                // Laden der Seite dazu), bleibt der gespeicherte Haken.
                'enabled' => is_array($row) ? !empty($row['enabled']) : !empty($tag['enabled']),
            ];
        }

        return $tags;
    }
}

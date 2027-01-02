<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Frontend\CardDesign;
use ChurchToolsPlugin\Frontend\DesignPreset;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\TagList;

/**
 * Der Reiter „Tags" im Bereich „Termine" (seit 2.3): welche Termin-Tags aus
 * ChurchTools auf der Website erscheinen - als Kennzeichen am Termin und als
 * Auswahl in Filter und Eventfinder.
 *
 * Gebaut wie der Reiter „Raeume": Kacheln mit Schalter und eine Vorschau, gespeichert ueber
 * SettingsPage::sanitizeSettings() in `ctp_settings`. Anders als dort wirkt
 * ein Haken sofort, ohne Abgleich - die Termine tragen die IDs aller ihrer
 * Tags schon mit (Sync\TagList).
 */
final class TagsTab
{
    /** Ab mehr Tags als diesen werden die Kacheln kompakt (wie bei den Raeumen). */
    private const COMPACT_ABOVE = 12;

    public static function render(): void
    {
        $tags = Settings::get()['tags'] ?? [];
        $tags = is_array($tags) ? $tags : [];
        uasort($tags, static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name']));

        $fetched = (string) get_option(TagList::FETCHED_OPTION, '');
        $compact = count($tags) > self::COMPACT_ABOVE;
        ?>
        <form method="post" action="options.php" class="ctp-settings-form">
            <div class="ctp-frame<?php echo $tags === [] ? '' : ' ctp-split'; ?>">
            <div<?php echo $tags === [] ? '' : ' class="ctp-split__main"'; ?>>
            <div class="ctp-panel">
                <?php settings_fields(SettingsPage::PAGE_SLUG); ?>
                <h2 id="ctp-tags-heading"><?php esc_html_e('Tags auf der Website', 'churchtools-plugin'); ?></h2>

                <p class="description">
                    <?php esc_html_e('Eingeschaltete Tags erscheinen am Termin und in den Filtern.', 'churchtools-plugin'); ?>
                </p>

                <?php
                SettingsPage::renderActionBar(
                    'ctp-fetch-tags',
                    __('Tags laden', 'churchtools-plugin'),
                    $fetched === '' ? '' : sprintf(
                        /* translators: %s: date and time the tag list was last fetched */
                        __('Zuletzt geladen: %s', 'churchtools-plugin'),
                        (string) mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $fetched)
                    ),
                    // Ohne Tags gibt es nichts zu speichern, dann ist Laden die Hauptaktion.
                    $tags === [],
                    'image-rotate'
                );
                ?>

                <?php if ($tags === []) : ?>
                    <div class="notice notice-info inline">
                        <p><?php esc_html_e('Noch keine Tags geladen.', 'churchtools-plugin'); ?></p>
                    </div>
                <?php else : ?>
                    <ul class="ctp-tile-grid<?php echo $compact ? ' ctp-tile-grid--compact' : ''; ?>" role="list" aria-labelledby="ctp-tags-heading">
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
                                <label for="ctp-tag-<?php echo esc_attr((string) $id); ?>" class="ctp-tile">
                                    <input
                                        type="checkbox"
                                        id="ctp-tag-<?php echo esc_attr((string) $id); ?>"
                                        name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[tags][<?php echo esc_attr((string) $id); ?>][enabled]"
                                        value="1"
                                        data-tag="<?php echo esc_attr((string) $id); ?>"
                                        <?php checked(!empty($tag['enabled'])); ?>
                                    >
                                    <span class="ctp-tile__name"><?php echo esc_html((string) $tag['name']); ?></span>
                                    <?php
                                    if (!$compact) {
                                        $color = TagList::sanitizeColor((string) ($tag['color'] ?? ''));
                                        // `basic` und `accent` haben keine eigene Farbe, wie bei den Raeumen.
                                        $colored = in_array($color, ['basic', 'accent'], true) ? '' : ' ctp-tile__icon--colored';
                                        SettingsPage::renderTileIcon('tag', 'ctp-tag-icon--' . $color . $colored);
                                    }
                                    ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            </div>
            <?php if ($tags !== []) : ?>
                <?php self::renderPreview($tags); ?>
            <?php endif; ?>
            </div>
            <?php if ($tags !== []) : ?>
                <?php SettingsPage::renderSaveBar(); ?>
            <?php endif; ?>
        </form>
        <?php
    }

    /**
     * Eine Beispielkachel mit den eingeschalteten Tags, mit demselben Markup
     * wie templates/partials/event-tags.php und in derselben Reihenfolge wie
     * TagList::enabled(). Alle bekannten Tags stehen bereit, die
     * ausgeschalteten versteckt; assets/js/admin.js schaltet sie um. Ist das
     * Kennzeichen auf Kacheln im Design abgeschaltet, zeigt die Vorschau keins.
     *
     * @param array<int|string, array<string, mixed>> $tags Nach Namen sortiert.
     */
    private static function renderPreview(array $tags): void
    {
        $settings = Settings::get();
        $onCards = !empty($settings['card_tags_enabled']);
        $any = array_filter($tags, static fn (array $tag): bool => !empty($tag['enabled'])) !== [];
        $style = CardDesign::styleAttribute(
            $settings['element_order'],
            $settings['corner_style'],
            $settings['media_aspect_ratio'],
            $settings['accent_color_enabled'] ? $settings['accent_color'] : '',
            $settings['button_color_enabled'] ? $settings['button_color'] : ''
        );
        ?>
        <div class="ctp-panel ctp-split__aside ctp-room-preview ctp-tag-preview">
            <div class="ctp-room-preview__head">
                <h2><?php esc_html_e('Vorschau', 'churchtools-plugin'); ?></h2>
            </div>
            <div class="ctp-room-preview__stage">
                <div class="ctp-room-preview__card">
                    <div class="ctp-room-preview__image" aria-hidden="true"></div>
                    <div class="ctp-room-preview__body ctp-events <?php echo esc_attr(DesignPreset::bodyClass((string) $settings['design_preset'])); ?>" style="<?php echo esc_attr($style); ?>">
                        <p class="ctp-room-preview__title"><?php esc_html_e('Gottesdienst', 'churchtools-plugin'); ?></p>
                        <?php if ($onCards) : ?>
                            <div class="ctp-events__tags" role="list" aria-label="<?php esc_attr_e('Tags', 'churchtools-plugin'); ?>" aria-live="polite">
                                <?php foreach ($tags as $id => $tag) : ?>
                                    <span class="ctp-events__tag ctp-events__tag--<?php echo esc_attr(TagList::sanitizeColor((string) ($tag['color'] ?? ''))); ?>" role="listitem" data-tag="<?php echo esc_attr((string) $id); ?>" <?php echo empty($tag['enabled']) ? 'hidden' : ''; ?>><?php echo esc_html((string) $tag['name']); ?></span>
                                <?php endforeach; ?>
                            </div>
                            <p class="ctp-note" id="ctp-tag-preview-none" <?php echo $any ? 'hidden' : ''; ?>><?php esc_html_e('Ohne Tags', 'churchtools-plugin'); ?></p>
                        <?php else : ?>
                            <p class="ctp-note"><?php esc_html_e('Auf Kacheln unter „Design“ ausgeschaltet.', 'churchtools-plugin'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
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

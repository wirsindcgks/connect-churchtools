<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\CalendarList;
use ChurchToolsPlugin\Sync\SyncEngine;

/**
 * Der Reiter „Kalender" im Bereich „Events": Kalenderkacheln mit Schalter,
 * Farbe, Standardbild und Terminzahlen, dazu Suche und Sammelschalter.
 *
 * Bis 1.38 Teil von SettingsPage, herausgeloest wie GroupsTab/PostsTab
 * (5.1 im Review-Plan). Gespeichert wird weiter ueber
 * SettingsSanitizer::sanitize() (SettingsSanitizer::sanitizeCalendars()).
 */
final class CalendarsTab
{
    /**
     * Der Tab „Kalender“ - eine Kachelliste statt der bisherigen Tabelle.
     *
     * Vorher steckte die ganze Kalenderauswahl als *ein* Settings-API-Feld in
     * einer .form-table. Das kostete links rund 200 Pixel fuer eine
     * Beschriftung („Kalender“), die nur die Ueberschrift darueber
     * wiederholte, und presste vier Spalten - Haken, Name, Farbe, Standardbild -
     * in den Rest. Die Farbe war ein 36px-Kaestchen zwischen zwei
     * Bedienelementen, und woran man einen Kalender ueberhaupt erkennt,
     * naemlich wie viele Termine er liefert, stand nirgends.
     *
     * Die Kachelliste dreht das um:
     *   - Die Kalenderfarbe steht in jeder Kachel an derselben Stelle.
     *   - Jede Kachel nennt ihre Termine (kommend/gesamt, siehe
     *     EventRepository::countsByCalendar()). Ein Kalender, der seit Monaten
     *     nichts liefert, faellt damit auf.
     *   - Inaktive Kalender sind sichtbar gedimmt, statt sich nur durch einen
     *     leeren Haken ganz links von den aktiven zu unterscheiden.
     *   - Suche und „Alle aktivieren/deaktivieren“ machen die Liste auch bei
     *     zwei Dutzend Kalendern noch bedienbar.
     *   - Jede Kachel liefert den fertigen Shortcode fuer genau diesen
     *     Kalender zum Kopieren - dieselbe Schaltflaeche wie in der
     *     Shortcode-Referenz im Tab „Design“.
     *
     * Kein Settings-API-Abschnitt mehr, sondern direkt gerendert: die
     * Feldnamen sind unveraendert (ctp_settings[calendars][ID][...]), also
     * greifen settings_fields() und SettingsSanitizer::sanitizeCalendars() genau wie zuvor.
     */
    public static function render(): void
    {
        $calendars = Settings::get()['calendars'];
        uasort($calendars, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        $counts = self::calendarEventCounts();
        ?>
        <form method="post" action="options.php" class="ctp-settings-form">
            <div class="ctp-frame">
                <div class="ctp-panel">
                <?php settings_fields(SettingsPage::PAGE_SLUG); ?>
                <h2><?php esc_html_e('Kalender', 'churchtools-plugin'); ?></h2>
                <p class="description">
                    <?php esc_html_e('Termine ausgeschalteter Kalender entfernt der nächste Abgleich.', 'churchtools-plugin'); ?>
                </p>
                <?php
                $fetched = (string) get_option(CalendarList::FETCHED_OPTION, '');
                SettingsPage::renderActionBar(
                    'ctp-fetch-calendars',
                    __('Kalender laden', 'churchtools-plugin'),
                    sprintf(
                        /* translators: %s: date and time the calendar list was last fetched */
                        __('Zuletzt geladen: %s', 'churchtools-plugin'),
                        $fetched !== ''
                            ? (string) mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $fetched)
                            : __('noch nie', 'churchtools-plugin')
                    ),
                    false,
                    'image-rotate'
                );
                ?>

                <?php $calendarError = SyncEngine::getLastCalendarError(); ?>
                <?php if ($calendarError !== null) : ?>
                    <?php
                    /*
                     * Der Sync zieht die Kalenderliste inzwischen bei jedem Lauf
                     * mit nach (siehe SyncEngine::refreshCalendarList()). Scheitert
                     * das, laeuft der Terminabgleich trotzdem weiter - dieser
                     * Hinweis ist die einzige Stelle, an der es auffaellt.
                     */
                    ?>
                    <div class="notice notice-warning inline">
                        <p>
                            <?php
                            printf(
                                /* translators: 1: date/time the calendar refresh last failed, 2: error message */
                                esc_html__('Der automatische Kalenderabgleich ist zuletzt fehlgeschlagen (%1$s): %2$s', 'churchtools-plugin'),
                                esc_html((string) mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $calendarError['time'])),
                                esc_html(wp_html_excerpt($calendarError['message'], 400, '…'))
                            );
                            ?>
                        </p>
                    </div>
                <?php endif; ?>

                <?php $nonPublic = CalendarList::nonPublicEnabled(); ?>
                <?php if ($nonPublic !== []) : ?>
                    <?php // Zahl-neutral formuliert, damit es ohne Plural-Funktion geht. ?>
                    <div class="notice notice-warning inline">
                        <p>
                            <?php
                            printf(
                                /* translators: %s: comma-separated list of calendar names */
                                esc_html__('Kein Gemeindekalender: %s. Die Termine erscheinen trotzdem auf der Website.', 'churchtools-plugin'),
                                esc_html(implode(', ', $nonPublic))
                            );
                            ?>
                        </p>
                    </div>
                <?php endif; ?>

                <?php if ($calendars === []) : ?>
                    <p class="ctp-empty-state"><?php esc_html_e('Noch keine Kalender geladen.', 'churchtools-plugin'); ?></p>
                <?php else : ?>
                    <div class="ctp-toolbar ctp-toolbar--secondary">
                        <label class="screen-reader-text" for="ctp-calendar-search">
                            <?php esc_html_e('Kalender filtern', 'churchtools-plugin'); ?>
                        </label>
                        <input
                            type="search"
                            id="ctp-calendar-search"
                            class="ctp-calendar-search"
                            placeholder="<?php esc_attr_e('Kalender filtern …', 'churchtools-plugin'); ?>"
                        />
                        <span class="ctp-toolbar__spacer"></span>
                        <button type="button" class="button ctp-calendar-bulk" data-enable="1">
                            <?php esc_html_e('Alle aktivieren', 'churchtools-plugin'); ?>
                        </button>
                        <button type="button" class="button ctp-calendar-bulk" data-enable="0">
                            <?php esc_html_e('Alle deaktivieren', 'churchtools-plugin'); ?>
                        </button>
                    </div>

                    <ul class="ctp-calendar-grid" id="ctp-calendar-grid">
                        <?php foreach ($calendars as $id => $calendar) : ?>
                            <?php self::renderCalendarCard((int) $id, $calendar, $counts[(int) $id] ?? ['total' => 0, 'upcoming' => 0]); ?>
                        <?php endforeach; ?>
                    </ul>
                    <p class="ctp-empty-state" id="ctp-calendar-no-match" hidden>
                        <?php esc_html_e('Kein Kalender passt zu diesem Suchbegriff.', 'churchtools-plugin'); ?>
                    </p>

                <?php endif; ?>

                </div>
            </div>
            <?php SettingsPage::renderSaveBar(); ?>
        </form>
        <?php
    }

    /**
     * Eine Kalenderkachel in drei Abschnitten: Kopf (Schalter, Name,
     * Terminzahlen), Einstellungen (Farbe, Standardbild) und Fuss
     * (Shortcode). Das Farbfeld ist dasselbe Paar aus Farbwaehler und Hex-Feld
     * wie im Design-Tab (siehe .ctp-color-field und assets/js/admin.js).
     * „Zuruecksetzen" erscheint nur, wenn die Farbe von der Vorgabe abweicht.
     *
     * @param array{total: int, upcoming: int} $count
     */
    private static function renderCalendarCard(int $id, array $calendar, array $count): void
    {
        $fieldBase = sprintf('%s[calendars][%d]', SettingsPage::OPTION_KEY, $id);
        $imageId = (int) $calendar['default_image_id'];
        $imageUrl = $imageId ? (string) wp_get_attachment_image_url($imageId, 'thumbnail') : '';
        $enabled = !empty($calendar['enabled']);
        $shortcode = sprintf('[ctp_events calendar="%s"]', $calendar['name']);
        $checkboxId = sprintf('ctp-calendar-enabled-%d', $id);
        $nameId = $checkboxId . '-name';
        $defaultColor = $calendar['default_color'] ?? $calendar['color'];
        ?>
        <li
            class="ctp-calendar-card<?php echo $enabled ? '' : ' is-disabled'; ?>"
            data-name="<?php echo esc_attr(mb_strtolower($calendar['name'])); ?>"
            data-id="<?php echo esc_attr((string) $id); ?>"
        >
            <div class="ctp-calendar-card__head">
                <div class="ctp-calendar-card__title">
                    <input
                        type="checkbox"
                        id="<?php echo esc_attr($checkboxId); ?>"
                        class="ctp-calendar-enabled"
                        name="<?php echo esc_attr($fieldBase); ?>[enabled]"
                        value="1"
                        <?php checked($enabled); ?>
                    />
                    <label class="ctp-calendar-card__name" id="<?php echo esc_attr($nameId); ?>" for="<?php echo esc_attr($checkboxId); ?>">
                        <?php echo esc_html($calendar['name']); ?>
                    </label>
                    <?php
                    // Gespeichert ist ein Hex-Code oder ein Farbname aus ChurchTools.
                    $color = (string) $calendar['color'];
                    $color = preg_match('/^(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]+)$/i', $color) === 1 ? $color : '';
                    SettingsPage::renderTileIcon('calendar', $color === '' ? '' : 'ctp-tile__icon--colored', $color);
                    ?>
                </div>

                <p class="ctp-calendar-card__facts">
                    <?php
                    printf(
                        /* translators: 1: number of upcoming events, 2: total number of stored events */
                        esc_html__('%1$d kommend von %2$d gespeicherten Terminen', 'churchtools-plugin'),
                        (int) $count['upcoming'],
                        (int) $count['total']
                    );
                    ?>
                    <span class="ctp-calendar-card__id">ID <?php echo (int) $id; ?></span>
                </p>
            </div>

            <div class="ctp-calendar-card__settings">
                <div class="ctp-calendar-card__row ctp-color-field">
                    <span class="ctp-calendar-card__row-label"><?php esc_html_e('Farbe', 'churchtools-plugin'); ?></span>
                    <?php
                    // Farbwaehler und Hex-Feld sind ein Bedienelement: nur das
                    // <input type="color"> traegt einen Namen und wird
                    // abgeschickt, das Textfeld ist ein Spiegel, den
                    // assets/js/admin.js in beide Richtungen nachfuehrt. Wer
                    // nach einem Styleguide arbeitet, hat den Hex-Code, und ein
                    // nativer Farbwaehler bietet keine Moeglichkeit, ihn
                    // einzutippen.
                    ?>
                    <div class="ctp-calendar-card__controls">
                        <input
                            type="color"
                            class="ctp-color-input"
                            name="<?php echo esc_attr($fieldBase); ?>[color]"
                            value="<?php echo esc_attr($calendar['color']); ?>"
                            aria-label="<?php echo esc_attr(SettingsPage::namedAction(__('Farbe wählen', 'churchtools-plugin'), (string) $calendar['name'])); ?>"
                        />
                        <input
                            type="text"
                            class="ctp-color-hex"
                            value="<?php echo esc_attr($calendar['color']); ?>"
                            maxlength="7"
                            spellcheck="false"
                            autocomplete="off"
                            aria-label="<?php echo esc_attr(SettingsPage::namedAction(__('Farbe als Hex-Code', 'churchtools-plugin'), (string) $calendar['name'])); ?>"
                        />
                        <button
                            type="button"
                            class="button-link ctp-color-reset"
                            aria-label="<?php echo esc_attr(SettingsPage::namedAction(__('Zurücksetzen', 'churchtools-plugin'), (string) $calendar['name'])); ?>"
                            data-default-color="<?php echo esc_attr($defaultColor); ?>"
                            title="<?php esc_attr_e('Auf die Farbe zurücksetzen, die dieser Kalender in ChurchTools hat', 'churchtools-plugin'); ?>"
                            <?php echo strcasecmp($defaultColor, $calendar['color']) === 0 ? 'hidden' : ''; ?>
                        >
                            <?php esc_html_e('Zurücksetzen', 'churchtools-plugin'); ?>
                        </button>
                    </div>
                </div>

                <div class="ctp-calendar-card__row ctp-image-field">
                    <span class="ctp-calendar-card__row-label"><?php esc_html_e('Standardbild', 'churchtools-plugin'); ?></span>
                    <div class="ctp-calendar-card__controls">
                        <input type="hidden" class="ctp-image-id" name="<?php echo esc_attr($fieldBase); ?>[default_image_id]" value="<?php echo esc_attr((string) $imageId); ?>" />
                        <img class="ctp-image-preview" src="<?php echo esc_url($imageUrl); ?>" alt="" <?php echo $imageUrl ? '' : 'hidden'; ?> />
                        <button type="button" class="button button-small ctp-image-select" aria-describedby="<?php echo esc_attr($nameId); ?>">
                            <?php echo $imageUrl ? esc_html__('Ersetzen', 'churchtools-plugin') : esc_html__('Bild wählen', 'churchtools-plugin'); ?>
                        </button>
                        <button type="button" class="button-link ctp-image-remove" aria-describedby="<?php echo esc_attr($nameId); ?>" <?php echo $imageUrl ? '' : 'hidden'; ?>>
                            <?php esc_html_e('Entfernen', 'churchtools-plugin'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <div class="ctp-calendar-card__footer">
                <code><?php echo esc_html($shortcode); ?></code>
                <button
                    type="button"
                    class="button button-small ctp-copy-shortcode"
                    data-shortcode="<?php echo esc_attr($shortcode); ?>"
                    aria-label="<?php echo esc_attr(SettingsPage::namedAction(__('Kopieren', 'churchtools-plugin'), (string) $calendar['name'])); ?>"
                    title="<?php esc_attr_e('Shortcode für genau diesen Kalender kopieren', 'churchtools-plugin'); ?>"
                >
                    <?php esc_html_e('Kopieren', 'churchtools-plugin'); ?>
                </button>
            </div>
        </li>
        <?php
    }

    /**
     * Termine je Kalender, einmal pro Seitenaufbau.
     *
     * @return array<int, array{total: int, upcoming: int}>
     */
    public static function calendarEventCounts(): array
    {
        static $counts = null;

        if ($counts === null) {
            $counts = (new EventRepository())->countsByCalendar();
        }

        return $counts;
    }
}

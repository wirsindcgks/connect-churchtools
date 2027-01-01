<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\ResourceList;
use ChurchToolsPlugin\Sync\RoomLookup;

/**
 * Der Reiter „Räume" im Bereich „Events": welche Raumbuchungen zur
 * Ortsangabe eines Termins werden, und die Zeile, wie viele Termine eine
 * Ortsangabe haben.
 *
 * Bis 1.38 Teil von SettingsPage, herausgeloest wie GroupsTab/PostsTab
 * (5.1 im Review-Plan). Gespeichert wird weiter ueber
 * SettingsPage::sanitizeSettings(), die Felder gehoeren zur Option
 * `ctp_settings`.
 */
final class RoomsTab
{
    /**
     * Der Tab „Raeume". Eine Liste mit Haken, sonst nichts - und das ist die
     * ganze Bedienung dieser Funktion.
     *
     * Warum es keine Reihenfolge gibt: Der verworfene Gegenentwurf war eine
     * Prioritaetenliste, aus der bei mehreren gebuchten Raeumen der oberste
     * gewinnt. Sie erreichte mehr Termine, behauptete aber sichtbar Falsches -
     * ein Ferienprogramm mit zehn gebuchten Raeumen erschien unter dem Namen
     * eines Nebenraums, und dieselbe Serie zeigte von Woche zu Woche einen
     * anderen Raum, weil das gebuchte Buendel wechselt. Ein Haken allein sagt
     * genug: „Dieser Raum ist es wert, oeffentlich genannt zu werden."
     */
    public static function render(): void
    {
        $resources = Settings::get()['resources'] ?? [];

        // ChurchTools' eigene Ordnung: grosse Raeume oben, Testressourcen unten.
        uasort($resources, static function (array $a, array $b): int {
            return [$a['sort_key'] ?? 0, $a['name']] <=> [$b['sort_key'] ?? 0, $b['name']];
        });

        ?>
        <form method="post" action="options.php" class="ctp-settings-form">
            <div class="ctp-panel">
                <?php settings_fields(SettingsPage::PAGE_SLUG); ?>
                <h2 id="ctp-rooms-heading"><?php esc_html_e('Räume als Ort', 'churchtools-plugin'); ?></h2>

                <p class="description">
                    <?php esc_html_e('Fehlt am Termin ein Ort, steht dort der bestätigt gebuchte Raum.', 'churchtools-plugin'); ?>
                </p>

                <?php
                /*
                 * Die Raumangabe entsteht beim Sync und steht danach als Wert in
                 * der Termintabelle - anders als eine Kalenderfarbe, die bei
                 * jedem Seitenaufruf neu gerendert wird. Gemeldet wurde das als
                 * „der Wechsel zeigt nicht direkt zu greifen", und der zweite
                 * Anlauf (ein Hinweis plus ein Knopf oben) war auch noch keine
                 * gute Antwort: Nach dem Speichern landet man am Seitenanfang
                 * und musste den Knopf erst suchen.
                 *
                 * Jetzt uebernimmt die Seite selbst. Kommt sie mit
                 * `settings-updated` zurueck - also direkt nach dem Speichern -,
                 * laeuft der Abgleich von allein an, und darunter steht, was
                 * dabei herausgekommen ist. Der Knopf bleibt fuer den Fall, dass
                 * jemand ohne Aenderung nachsehen will.
                 */
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur die Frage „kommt die Seite von einem Speichern?"; WordPress haengt den Parameter selbst an, und ausgeloest wird davon ein Lesevorgang, der auch per Knopf jederzeit erlaubt ist.
                $justSaved = isset($_GET['settings-updated']);
                // Ohne aktiven Kalender gibt es nichts zu uebernehmen, und die
                // Antwort darauf saehe hier wie ein gescheitertes Speichern aus.
                $applyNow = $justSaved && Settings::getEnabledCalendarIds() !== [];

                $fetched = (string) get_option(ResourceList::FETCHED_OPTION, '');
                $loaded = $fetched === '' ? '' : sprintf(
                    /* translators: %s: date and time the room list was last fetched */
                    __('Zuletzt geladen: %s', 'churchtools-plugin'),
                    (string) mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $fetched)
                );
                ?>
                <div class="ctp-rooms-bar">
                    <?php SettingsPage::renderActionBar('ctp-fetch-resources', __('Räume laden', 'churchtools-plugin'), $loaded, false); ?>
                    <div class="ctp-rooms-apply" data-auto="<?php echo $applyNow ? '1' : '0'; ?>">
                        <p id="ctp-rooms-summary"><?php echo esc_html(self::locationSummary()); ?></p>
                        <button type="button" class="button-link" id="ctp-sync-rooms">
                            <?php esc_html_e('Jetzt abgleichen', 'churchtools-plugin'); ?>
                        </button>
                        <span class="ctp-inline-status" id="ctp-sync-rooms-result" role="status" aria-live="polite"></span>
                    </div>
                </div>

                <?php if ($resources === []) : ?>
                    <div class="notice notice-info inline">
                        <p>
                            <?php esc_html_e('Keine Räume gefunden. Fehlt dem API-Key in ChurchTools die Freigabe „Ressource sehen“?', 'churchtools-plugin'); ?>
                        </p>
                    </div>
                <?php else : ?>
                    <ul class="ctp-switch-list" role="list" aria-labelledby="ctp-rooms-heading">
                        <?php foreach ($resources as $id => $resource) : ?>
                            <li>
                                <?php
                                /*
                                 * Verstecktes Feld vor jedem Kaestchen: Ein
                                 * leeres Kaestchen sendet gar nichts, und ohne
                                 * diese Null waere das Abwaehlen des letzten
                                 * Raums nicht speicherbar - sanitizeSettings()
                                 * saehe dann keinen `resources`-Schluessel und
                                 * truege die alten Haken unveraendert weiter.
                                 */
                                ?>
                                <input
                                    type="hidden"
                                    name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[resources][<?php echo esc_attr((string) $id); ?>][enabled]"
                                    value="0"
                                >
                                <input
                                    type="checkbox"
                                    id="ctp-resource-<?php echo esc_attr((string) $id); ?>"
                                    name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[resources][<?php echo esc_attr((string) $id); ?>][enabled]"
                                    value="1"
                                    <?php checked(!empty($resource['enabled'])); ?>
                                >
                                <label for="ctp-resource-<?php echo esc_attr((string) $id); ?>">
                                    <?php echo esc_html($resource['name']); ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <?php
            if ($resources !== []) {
                self::renderModeCard();
            }

            SettingsPage::renderSaveBar();
            ?>
        </form>
        <?php
    }

    /**
     * Die zweite Karte: was gilt, wenn mehrere Raeume gebucht sind. Ohne
     * bekannte Raeume gibt es dazu nichts zu waehlen.
     */
    private static function renderModeCard(): void
    {
        $mode = ResourceList::mode();
        $options = [
            RoomLookup::MODE_ALL => __('Alle nennen', 'churchtools-plugin'),
            RoomLookup::MODE_SINGLE => __('Nur nennen, wenn genau ein eingeschalteter gebucht ist', 'churchtools-plugin'),
            RoomLookup::MODE_EXCLUSIVE => __('Nur nennen, wenn sonst gar kein Raum gebucht ist', 'churchtools-plugin'),
        ];
        ?>
        <div class="ctp-panel">
            <h2><?php esc_html_e('Bei mehreren Räumen', 'churchtools-plugin'); ?></h2>

            <fieldset>
                <legend class="screen-reader-text"><?php esc_html_e('Bei mehreren Räumen', 'churchtools-plugin'); ?></legend>
                <?php foreach ($options as $value => $label) : ?>
                    <div class="ctp-radio-option">
                        <input
                            type="radio"
                            id="ctp-rooms-mode-<?php echo esc_attr($value); ?>"
                            name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[rooms_mode]"
                            value="<?php echo esc_attr($value); ?>"
                            <?php checked($mode, $value); ?>
                        >
                        <label for="ctp-rooms-mode-<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></label>
                    </div>
                <?php endforeach; ?>
            </fieldset>
        </div>
        <?php
    }

    /**
     * Ein Satz statt zweier Zahlen: Er beantwortet die Frage, mit der jemand den
     * Tab „Raeume" verlaesst - hat die Auswahl etwas bewirkt? Zahl-neutral
     * formuliert, damit es ohne Plural-Funktion geht.
     */
    public static function locationSummary(): string
    {
        $repository = new EventRepository();
        $gesamt = $repository->count();

        if ($gesamt === 0) {
            return __('Es sind noch keine Termine gespeichert.', 'churchtools-plugin');
        }

        return sprintf(
            /* translators: 1: number of events with a location, 2: total number of stored events */
            __('Termine mit Ort: %1$d von %2$d', 'churchtools-plugin'),
            $repository->countWithLocation(),
            $gesamt
        );
    }
}

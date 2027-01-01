<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\ResourceList;
use ChurchToolsPlugin\Sync\RoomLookup;
use DateTimeImmutable;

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
    /** Ab mehr Raeumen als diesen werden die Kacheln kompakt. */
    private const COMPACT_ABOVE = 12;

    /** So viele Raeume bietet die Vorschau als gebucht an, davon die ersten beiden gedrueckt. */
    private const PREVIEW_ROOMS = 6;
    private const PREVIEW_BOOKED = 2;

    /**
     * Der Tab „Raeume". Eine Kachel mit Schalter je Raum - und das ist die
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

        $compact = count($resources) > self::COMPACT_ABOVE;
        ?>
        <form method="post" action="options.php" class="ctp-settings-form">
            <?php if ($resources !== []) : ?>
                <div class="ctp-split">
                <div class="ctp-split__main">
            <?php endif; ?>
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

                SettingsPage::renderActionBar('ctp-fetch-resources', __('Räume laden', 'churchtools-plugin'), $loaded, false, 'image-rotate');
                ?>

                <?php if ($resources === []) : ?>
                    <div class="notice notice-info inline">
                        <p>
                            <?php esc_html_e('Keine Räume gefunden. Fehlt dem API-Key in ChurchTools die Freigabe „Ressource sehen“?', 'churchtools-plugin'); ?>
                        </p>
                    </div>
                <?php else : ?>
                    <ul class="ctp-tile-grid<?php echo $compact ? ' ctp-tile-grid--compact' : ''; ?>" role="list" aria-labelledby="ctp-rooms-heading">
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
                                <label for="ctp-resource-<?php echo esc_attr((string) $id); ?>" class="ctp-tile">
                                    <input
                                        type="checkbox"
                                        id="ctp-resource-<?php echo esc_attr((string) $id); ?>"
                                        name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[resources][<?php echo esc_attr((string) $id); ?>][enabled]"
                                        value="1"
                                        data-room="<?php echo esc_attr((string) $id); ?>"
                                        <?php checked(!empty($resource['enabled'])); ?>
                                    >
                                    <span class="ctp-tile__name"><?php echo esc_html($resource['name']); ?></span>
                                    <?php if (!$compact) : ?>
                                        <span class="ctp-tile__icon" aria-hidden="true">
                                            <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5" focusable="false"><path d="M3 17.5h14M5.5 17.5v-15h9v15"/><path d="M11.75 10h.5" stroke-linecap="round"/></svg>
                                        </span>
                                    <?php endif; ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php $percent = self::locationPercent(); ?>
                <div class="ctp-rooms-apply" data-auto="<?php echo $applyNow ? '1' : '0'; ?>">
                    <p id="ctp-rooms-summary"><?php echo esc_html(self::locationSummary()); ?></p>
                    <span class="ctp-rooms-apply__actions">
                        <span class="ctp-meter" id="ctp-rooms-meter" aria-hidden="true" <?php echo $percent === null ? 'hidden' : ''; ?>>
                            <span style="width:<?php echo (int) $percent; ?>%"></span>
                        </span>
                        <button type="button" class="button-link" id="ctp-sync-rooms">
                            <?php esc_html_e('Jetzt abgleichen', 'churchtools-plugin'); ?>
                        </button>
                    </span>
                    <span class="ctp-inline-status" id="ctp-sync-rooms-result" role="status" aria-live="polite"></span>
                </div>
            </div>
            <?php if ($resources !== []) : ?>
                <?php self::renderModeCard(); ?>
            <?php endif; ?>
            <?php SettingsPage::renderSaveBar(); ?>
            <?php if ($resources !== []) : ?>
                </div>
                <?php self::renderPreview($resources); ?>
                </div>
            <?php endif; ?>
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
            RoomLookup::MODE_SINGLE => __('Nur wenn genau einer eingeschaltet ist', 'churchtools-plugin'),
            RoomLookup::MODE_EXCLUSIVE => __('Nur wenn kein weiterer gebucht ist', 'churchtools-plugin'),
        ];
        ?>
        <div class="ctp-panel">
            <h2><?php esc_html_e('Bei mehreren Räumen', 'churchtools-plugin'); ?></h2>

            <fieldset>
                <legend class="screen-reader-text"><?php esc_html_e('Bei mehreren Räumen', 'churchtools-plugin'); ?></legend>
                <div class="ctp-tile-grid ctp-tile-grid--three">
                    <?php foreach ($options as $value => $label) : ?>
                        <label for="ctp-rooms-mode-<?php echo esc_attr($value); ?>" class="ctp-tile">
                            <input
                                type="radio"
                                id="ctp-rooms-mode-<?php echo esc_attr($value); ?>"
                                name="<?php echo esc_attr(SettingsPage::OPTION_KEY); ?>[rooms_mode]"
                                value="<?php echo esc_attr($value); ?>"
                                <?php checked($mode, $value); ?>
                            >
                            <span class="ctp-tile__name"><?php echo esc_html($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        </div>
        <?php
    }

    /**
     * Die Vorschau neben den Einstellungen: ein erfundener Gottesdienst und
     * der Ort, den er mit den gewaehlten Buchungen truege. Die Umschalter
     * haben keinen Namen und speichern nichts; nach jedem Klick rechnet
     * assets/js/admin.js (ctpRoomLocation) nach.
     *
     * @param array<int|string, array<string, mixed>> $resources In der Reihenfolge der Liste.
     */
    private static function renderPreview(array $resources): void
    {
        // Eingeschaltete zuerst, sonst in der Reihenfolge der Liste (usort ist stabil).
        $offered = [];
        foreach ($resources as $id => $resource) {
            $offered[] = ['id' => (int) $id, 'name' => (string) $resource['name'], 'enabled' => !empty($resource['enabled'])];
        }
        usort($offered, static fn (array $a, array $b): int => $b['enabled'] <=> $a['enabled']);
        $offered = array_slice($offered, 0, self::PREVIEW_ROOMS);
        $booked = array_column(array_slice($offered, 0, self::PREVIEW_BOOKED), 'id');

        $place = self::previewLocation($resources, $booked, ResourceList::mode());
        $noPlace = __('Kein Ort', 'churchtools-plugin');
        $sunday = (new DateTimeImmutable('next sunday 10:00', wp_timezone()))->getTimestamp();
        ?>
        <div class="ctp-panel ctp-split__aside ctp-room-preview">
            <div class="ctp-room-preview__head">
                <h2><?php esc_html_e('Vorschau', 'churchtools-plugin'); ?></h2>
                <p class="ctp-room-preview__label" id="ctp-room-preview-label"><?php esc_html_e('Gebucht für den Termin', 'churchtools-plugin'); ?></p>
                <div class="ctp-room-preview__chips" role="group" aria-labelledby="ctp-room-preview-label">
                    <?php foreach ($offered as $room) : ?>
                        <button type="button" class="ctp-chip" aria-pressed="<?php echo in_array($room['id'], $booked, true) ? 'true' : 'false'; ?>" data-room="<?php echo esc_attr((string) $room['id']); ?>">
                            <?php echo esc_html($room['name']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="ctp-room-preview__stage">
                <div class="ctp-room-preview__card">
                    <div class="ctp-room-preview__image" aria-hidden="true"></div>
                    <div class="ctp-room-preview__body">
                        <p class="ctp-room-preview__date">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: 1: weekday and date, 2: time of day */
                                __('%1$s · %2$s Uhr', 'churchtools-plugin'),
                                (string) wp_date('D, j. F', $sunday),
                                (string) wp_date('H:i', $sunday)
                            ));
                            ?>
                        </p>
                        <p class="ctp-room-preview__title"><?php esc_html_e('Gottesdienst', 'churchtools-plugin'); ?></p>
                        <p class="ctp-room-preview__place<?php echo $place === '' ? ' is-empty' : ''; ?>" aria-live="polite">
                            <span class="dashicons dashicons-location" aria-hidden="true"></span>
                            <span id="ctp-room-preview-place" data-empty="<?php echo esc_attr($noPlace); ?>"><?php echo esc_html($place === '' ? $noPlace : $place); ?></span>
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Der Ort, den der Sync aus diesen Buchungen machen wuerde - ueber
     * dieselbe Regel (Sync\RoomLookup) mit erfundenen, bestaetigten Buchungen.
     *
     * @param array<int|string, array<string, mixed>> $resources In der Reihenfolge der Liste.
     * @param int[]                                   $booked    IDs der gebuchten Raeume.
     */
    public static function previewLocation(array $resources, array $booked, string $mode): string
    {
        $enabled = [];
        $envelopes = [];

        foreach ($resources as $id => $resource) {
            if (!empty($resource['enabled'])) {
                $enabled[] = (int) $id;
            }

            if (in_array((int) $id, $booked, true)) {
                $envelopes[] = [
                    'base' => ['statusId' => 2, 'resourceId' => (int) $id, 'appointmentId' => 1, 'resource' => ['name' => (string) $resource['name']]],
                    'calculated' => ['startDate' => '2000-01-02T12:00:00Z'],
                ];
            }
        }

        return RoomLookup::fromBookings($envelopes, $enabled, $mode)->forOccurrence(1, '2000-01-02 12:00:00');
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
            __('%1$d von %2$d Terminen mit Ort', 'churchtools-plugin'),
            $repository->countWithLocation(),
            $gesamt
        );
    }

    /** Der Anteil fuer den Balken daneben, ohne gespeicherte Termine gibt es keinen. */
    public static function locationPercent(): ?int
    {
        $repository = new EventRepository();
        $total = $repository->count();

        return $total === 0 ? null : (int) round($repository->countWithLocation() / $total * 100);
    }
}

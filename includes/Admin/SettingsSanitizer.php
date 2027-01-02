<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Frontend\CardDesign;
use ChurchToolsPlugin\Frontend\DesignPreset;
use ChurchToolsPlugin\Frontend\DetailDesign;
use ChurchToolsPlugin\Frontend\EventWindow;
use ChurchToolsPlugin\Frontend\HostedPage;
use ChurchToolsPlugin\Frontend\LiveBadge;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\ResourceList;

/**
 * Der sanitize_callback der Option `ctp_settings`, registriert in
 * SettingsPage::registerSettings().
 */
final class SettingsSanitizer
{
    /**
     * Each admin-UI tab is its own <form> and only posts the fields it renders, so
     * $input only ever contains a subset of the keys below (see SettingsPage::tabs()). A key that
     * is entirely absent means "this tab wasn't submitted", not "clear this value" —
     * every branch here must fall back to $existing, not to a hardcoded default.
     *
     * $input is nullable because options.php passes null when the tab's <form> had
     * no ctp_settings[...] field at all — e.g. the Kalender tab before the first
     * successful fetch renders no inputs, only the "Kalender laden" button.
     */
    public static function sanitize(?array $input): array
    {
        // Frisch aus ChurchTools geholte Listen und Migrationen schreiben am
        // Formular vorbei - siehe Settings::writeUnsanitized().
        if (Settings::isWritingUnsanitized() && $input !== null) {
            return $input;
        }

        $input ??= [];
        $existing = Settings::get();
        $connection = ConnectionInput::toStore($input, $existing);

        $syncInterval = $existing['sync_interval'];
        if (array_key_exists('sync_interval', $input) && in_array($input['sync_interval'], Installer::SYNC_INTERVALS, true)) {
            $syncInterval = $input['sync_interval'];
        }

        $designPreset = $existing['design_preset'];
        if (array_key_exists('design_preset', $input) && in_array($input['design_preset'], DesignPreset::PRESETS, true)) {
            $designPreset = $input['design_preset'];
        }

        $cornerStyle = $existing['corner_style'];
        if (array_key_exists('corner_style', $input) && in_array($input['corner_style'], CardDesign::CORNER_STYLES, true)) {
            $cornerStyle = $input['corner_style'];
        }

        $clickBehavior = $existing['click_behavior'];
        if (array_key_exists('click_behavior', $input) && in_array($input['click_behavior'], ['none', 'popup', 'page'], true)) {
            $clickBehavior = $input['click_behavior'];
        }

        // Die Pruefung steht hier und nicht erst beim Rendern, damit die
        // Einstellung nicht still etwas anderes bedeutet, als sie anzeigt
        // (Frontend\HostedPage::chosenPageId()).
        $detailPageId = $existing['detail_page_id'];
        if (array_key_exists('detail_page_id', $input)) {
            $detailPageId = HostedPage::chosenPageId((int) $input['detail_page_id'], (int) $detailPageId, [
                GroupSettings::get()['page_id'] => __('Diese Seite ist schon die Elternseite der Gruppen. Termine brauchen eine eigene.', 'churchtools-plugin'),
                PostSettings::get()['page_id'] => __('Diese Seite ist schon die Elternseite der Beiträge. Termine brauchen eine eigene.', 'churchtools-plugin'),
            ]);
        }

        $mediaAspectRatio = $existing['media_aspect_ratio'];
        if (array_key_exists('media_aspect_ratio', $input) && array_key_exists($input['media_aspect_ratio'], CardDesign::MEDIA_ASPECT_RATIOS)) {
            $mediaAspectRatio = $input['media_aspect_ratio'];
        }

        $accentColor = $existing['accent_color'];
        if (array_key_exists('accent_color', $input)) {
            $sanitizedColor = sanitize_hex_color((string) $input['accent_color']);
            if (!empty($sanitizedColor)) {
                $accentColor = $sanitizedColor;
            }
        }

        $buttonColor = $existing['button_color'];
        if (array_key_exists('button_color', $input)) {
            $sanitizedButtonColor = sanitize_hex_color((string) $input['button_color']);
            if (!empty($sanitizedButtonColor)) {
                $buttonColor = $sanitizedButtonColor;
            }
        }

        // Leer ist ein gueltiger Wert und bedeutet „kein Kennzeichen" - das
        // leere Feld ist der Ausschalter. Deshalb array_key_exists() und nicht
        // eine Pruefung auf einen nichtleeren String: Sonst liesse sich das
        // Kennzeichen nie wieder abschalten.
        $liveLabel = $existing['live_label'] ?? '';
        if (array_key_exists('live_label', $input)) {
            $liveLabel = LiveBadge::sanitizeLabel((string) $input['live_label']);
        }

        return [
            'instance' => $connection['instance'],
            'api_key' => $connection['api_key'],
            'calendars' => array_key_exists('calendars', $input)
                ? self::sanitizeCalendars((array) $input['calendars'], $existing['calendars'])
                : $existing['calendars'],
            'resources' => array_key_exists('resources', $input)
                ? self::sanitizeResources((array) $input['resources'], $existing['resources'] ?? [])
                : ($existing['resources'] ?? []),
            'rooms_mode' => self::sanitizeRoomsMode($input, $existing),
            'tags' => array_key_exists('tags', $input)
                ? TagsTab::sanitize((array) $input['tags'], is_array($existing['tags'] ?? null) ? $existing['tags'] : [])
                : ($existing['tags'] ?? []),
            'sync_interval' => $syncInterval,
            'sync_days_ahead' => array_key_exists('sync_days_ahead', $input)
                ? min(Settings::MAX_SYNC_DAYS_AHEAD, max(1, (int) $input['sync_days_ahead']))
                : $existing['sync_days_ahead'],
            'retention_days' => array_key_exists('retention_days', $input)
                ? max(0, (int) $input['retention_days'])
                : $existing['retention_days'],
            // Checkbox mit vorangestelltem Hidden-Feld, wie keep_data_on_uninstall.
            'title_service_additions' => array_key_exists('title_service_additions', $input)
                ? (bool) $input['title_service_additions']
                : $existing['title_service_additions'],
            'keep_data_on_uninstall' => array_key_exists('keep_data_on_uninstall', $input)
                ? (bool) $input['keep_data_on_uninstall']
                : $existing['keep_data_on_uninstall'],
            'design_preset' => $designPreset,
            'element_order' => array_key_exists('element_order', $input)
                ? self::sanitizeElementOrder(self::orderInput($input['element_order']))
                : $existing['element_order'],
            'corner_style' => $cornerStyle,
            // Checkbox group: DesignTab::renderFieldVisibilityField() prints a hidden
            // "[]" marker before the checkboxes (same trick as
            // keep_data_on_uninstall below) so an all-unchecked submit still
            // arrives as an empty array, not a missing key.
            'hidden_elements' => array_key_exists('hidden_elements', $input)
                ? CardDesign::sanitizeHiddenElements((array) $input['hidden_elements'])
                : $existing['hidden_elements'],
            'media_aspect_ratio' => $mediaAspectRatio,
            'accent_color_enabled' => array_key_exists('accent_color_enabled', $input)
                ? (bool) $input['accent_color_enabled']
                : $existing['accent_color_enabled'],
            'accent_color' => $accentColor,
            'button_color_enabled' => array_key_exists('button_color_enabled', $input)
                ? (bool) $input['button_color_enabled']
                : $existing['button_color_enabled'],
            'button_color' => $buttonColor,
            'live_label' => $liveLabel,
            'click_behavior' => $clickBehavior,
            'detail_page_id' => $detailPageId,
            'detail_element_order' => array_key_exists('detail_element_order', $input)
                ? self::sanitizeDetailElementOrder(self::orderInput($input['detail_element_order']))
                : $existing['detail_element_order'],
            // Checkbox mit vorangestelltem Hidden-Feld, wie
            // keep_data_on_uninstall — ohne das käme ein abgehaktes Kästchen
            // gar nicht erst im $input an und würde als „unverändert" gelesen.
            'detail_share_enabled' => array_key_exists('detail_share_enabled', $input)
                ? (bool) $input['detail_share_enabled']
                : $existing['detail_share_enabled'],
            'detail_ics_enabled' => array_key_exists('detail_ics_enabled', $input)
                ? (bool) $input['detail_ics_enabled']
                : $existing['detail_ics_enabled'],
            'detail_subscribe_enabled' => array_key_exists('detail_subscribe_enabled', $input)
                ? (bool) $input['detail_subscribe_enabled']
                : $existing['detail_subscribe_enabled'],
            'detail_signup_enabled' => array_key_exists('detail_signup_enabled', $input)
                ? (bool) $input['detail_signup_enabled']
                : $existing['detail_signup_enabled'],
            'card_signup_enabled' => array_key_exists('card_signup_enabled', $input)
                ? (bool) $input['card_signup_enabled']
                : $existing['card_signup_enabled'],
            'detail_link_enabled' => array_key_exists('detail_link_enabled', $input)
                ? (bool) $input['detail_link_enabled']
                : $existing['detail_link_enabled'],
            'map_link_enabled' => array_key_exists('map_link_enabled', $input)
                ? (bool) $input['map_link_enabled']
                : $existing['map_link_enabled'],
            'detail_tags_enabled' => array_key_exists('detail_tags_enabled', $input)
                ? (bool) $input['detail_tags_enabled']
                : $existing['detail_tags_enabled'],
            'card_tags_enabled' => array_key_exists('card_tags_enabled', $input)
                ? (bool) $input['card_tags_enabled']
                : $existing['card_tags_enabled'],
            'paging_months' => array_key_exists('paging_months', $input)
                ? EventWindow::sanitizeMonths((int) $input['paging_months'])
                : $existing['paging_months'],
        ];
    }

    /**
     * Beide Reihenfolge-Felder kommen als kommagetrennter String aus ihrem
     * Hidden-Input - beim allerersten Speichern einer Option laeuft dieser
     * Sanitizer aber zweimal (siehe ConnectionInput::apiKeyToStore()), und im zweiten
     * Durchlauf steht dort die bereits zerlegte Liste des ersten. Ohne diese
     * Umwandlung machte (string) daraus "Array": eine PHP-Warnung mitten in
     * der Antwort auf das Speichern, und aus einer gerade eingestellten
     * Anordnung die Standardanordnung (siehe sanitizeElementOrder(), das
     * einen unbekannten Wert bewusst auf CardDesign::DEFAULT_ORDER schnappen
     * laesst).
     */
    private static function orderInput(mixed $raw): string
    {
        return is_array($raw) ? implode(',', array_map('strval', $raw)) : (string) $raw;
    }

    /**
     * The Design tab's hidden input submits the drag&drop order (the fixed
     * CardDesign::ELEMENT_KEYS plus any admin-inserted spacer-/divider-prefixed
     * separators, see DesignTab::renderElementOrderField()) as a comma-separated string.
     * Unlike every other field in this method, an invalid value here does NOT
     * fall back to $existing — a *present but malformed* value (JS bug,
     * tampered POST, a duplicate/missing/unknown fixed key) snaps straight to
     * CardDesign::DEFAULT_ORDER instead. Falling back to $existing would risk
     * silently keeping a half-applied permutation; the known-good default is
     * the safer failure mode. The ordinary "key entirely absent from $input"
     * case (a different tab's form was submitted) still falls back to
     * $existing in sanitize() above, same as every other field.
     */
    private static function sanitizeElementOrder(string $raw): array
    {
        $keys = array_filter(array_map('trim', explode(',', $raw)));
        // Drops anything that isn't a plain key/instance-id string (JS only ever
        // generates keys matching this shape) before the permutation check below,
        // rather than letting one garbage entry invalidate an otherwise-valid order.
        $keys = array_values(array_filter(
            $keys,
            static fn (string $key): bool => (bool) preg_match('/^[a-z0-9-]+$/', $key)
        ));

        return CardDesign::isValidOrder($keys) ? $keys : CardDesign::DEFAULT_ORDER;
    }

    /**
     * Same "present but malformed value snaps to the default, absent value falls
     * back to $existing" rule as sanitizeElementOrder() above, for the detail
     * view's own (separator-free) key set.
     *
     * Der upgradeOrder()-Aufruf vor der Prüfung ist der Unterschied zur
     * Kachel-Fassung, und er gilt einem schmalen, aber stillen Fall: Ein
     * Formular, das *vor* einer Erweiterung des Schlüsselsatzes gerendert
     * wurde, schickt die alte Reihenfolge ab — aus einem Browser-Tab, der seit
     * gestern offen ist, oder aus einer zwischengespeicherten Admin-Seite.
     * Ohne die Verbreiterung schnappte das auf DEFAULT_ORDER, und der
     * Betreiber verlöre beim Speichern einer ganz anderen Einstellung seine
     * eingestellte Anordnung. Betrifft „share" aus 1.17.0 und jedes künftig neue
     * Element.
     */
    private static function sanitizeDetailElementOrder(string $raw): array
    {
        $keys = array_filter(array_map('trim', explode(',', $raw)));
        $keys = array_values(array_filter(
            $keys,
            static fn (string $key): bool => (bool) preg_match('/^[a-z0-9-]+$/', $key)
        ));
        $keys = DetailDesign::upgradeOrder($keys);

        return DetailDesign::isValidOrder($keys) ? $keys : DetailDesign::DEFAULT_ORDER;
    }

    /**
     * The calendar table always posts an entry per known calendar (the checkbox is
     * the only field that can be missing when unchecked), so we only trust rows for
     * IDs we already know about from a previous fetch — the `name` label itself is
     * never taken from user input, it is carried over from $existing.
     */
    /**
     * Zwilling von sanitizeCalendars(): Nur IDs, die schon bekannt sind, kommen
     * durch - alles andere waere ein Formularfeld, das jemand erfunden hat. Name
     * und Sortierschluessel sind keine Eingabefelder, sie stammen aus
     * ChurchTools und werden nur mitgetragen; einstellbar ist genau der Haken.
     */
    private static function sanitizeResources(array $input, array $existing): array
    {
        $resources = [];

        foreach ($input as $id => $row) {
            $id = (int) $id;

            if (!isset($existing[$id])) {
                continue;
            }

            $resources[$id] = [
                'name' => (string) $existing[$id]['name'],
                'enabled' => !empty($row['enabled']),
                'sort_key' => (int) ($existing[$id]['sort_key'] ?? 0),
            ];
        }

        return $resources;
    }

    private static function sanitizeCalendars(array $input, array $existing): array
    {
        $calendars = [];

        foreach ($input as $id => $row) {
            $id = (int) $id;

            if (!isset($existing[$id])) {
                continue;
            }

            $color = sanitize_hex_color((string) ($row['color'] ?? ''));

            $calendars[$id] = [
                'name' => $existing[$id]['name'],
                'enabled' => !empty($row['enabled']),
                'color' => $color ?: $existing[$id]['color'],
                // Not user-editable here (no form field for it) — always carried
                // over from $existing, where mergeCalendars() keeps it in sync
                // with ChurchTools' own color on every "Kalender laden".
                'default_color' => $existing[$id]['default_color'] ?? $existing[$id]['color'],
                'default_image_id' => absint($row['default_image_id'] ?? 0),
                // Ebenfalls kein Formularfeld: Das ist ChurchTools' Angabe,
                // hier waere sie nur eine Meinung. mergeCalendars() haelt sie
                // bei jedem „Kalender laden" aktuell.
                'is_public' => (bool) ($existing[$id]['is_public'] ?? true),
            ];
        }

        return $calendars;
    }

    /**
     * Der Reiter schickt das Feld immer mit (das Formular traegt die ganze
     * Raumauswahl), ein fehlendes `resources` heisst deshalb „von einem anderen
     * Reiter gespeichert" und laesst die Einstellung unangetastet.
     */
    private static function sanitizeRoomsMode(array $input, array $existing): string
    {
        // Ueber resolveMode() und nicht direkt aus $existing, damit ein
        // ungueltiger gespeicherter Wert als Standard weitergeschrieben wird.
        $bestehend = ResourceList::resolveMode($existing);

        if (!array_key_exists('resources', $input)) {
            return $bestehend;
        }

        $gewaehlt = (string) ($input['rooms_mode'] ?? '');

        return in_array($gewaehlt, ResourceList::MODES, true) ? $gewaehlt : $bestehend;
    }
}

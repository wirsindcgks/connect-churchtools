<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Api\InstanceProbe;
use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\CalendarList;
use ChurchToolsPlugin\Sync\ResourceList;
use ChurchToolsPlugin\Sync\RunLock;
use ChurchToolsPlugin\Sync\SyncEngine;
use ChurchToolsPlugin\Sync\TagList;
use ChurchToolsPlugin\Update\GitHubUpdateChecker;
use Throwable;

/**
 * Die AJAX-Aktionen hinter den Knoepfen der Reiter, die SettingsPage zeichnet.
 */
final class SettingsAjax
{
    public function register(): void
    {
        add_action('wp_ajax_ctp_check_instance', [$this, 'ajaxCheckInstance']);
        add_action('wp_ajax_ctp_test_connection', [$this, 'ajaxTestConnection']);
        add_action('wp_ajax_ctp_fetch_calendars', [$this, 'ajaxFetchCalendars']);
        add_action('wp_ajax_ctp_fetch_resources', [$this, 'ajaxFetchResources']);
        add_action('wp_ajax_ctp_fetch_tags', [$this, 'ajaxFetchTags']);
        add_action('wp_ajax_ctp_run_sync', [$this, 'ajaxRunSync']);
        add_action('wp_ajax_ctp_check_updates', [$this, 'ajaxCheckUpdates']);
    }

    /**
     * Beim Verlassen des Adressfelds: nur ob dort ein ChurchTools antwortet,
     * ohne Key. Was der Key sieht, prueft ajaxTestConnection().
     */
    public function ajaxCheckInstance(): void
    {
        check_ajax_referer('ctp_check_instance', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'churchtools-plugin')], 403);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ConnectionInput::parseInstance() laesst nur Hosts der festen Liste durch.
        $typed = (string) wp_unslash($_POST['instance'] ?? '');
        $baseUrl = Settings::buildBaseUrl((string) ConnectionInput::parseInstance($typed));

        if ($baseUrl === '') {
            wp_send_json_error(['message' => ConnectionInput::invalidInstanceMessage($typed)]);
        }

        $result = InstanceProbe::run($baseUrl);

        if (!$result['ok']) {
            wp_send_json_error(['message' => $result['message']]);
        }

        wp_send_json_success(['message' => $result['message']]);
    }

    public function ajaxTestConnection(): void
    {
        check_ajax_referer('ctp_test_connection', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'churchtools-plugin')], 403);
        }

        $connection = ConnectionInput::effective();

        if ($connection['error'] !== '') {
            wp_send_json_error(['message' => $connection['error']]);
        }

        try {
            $client = new Client($connection['base_url'], $connection['api_key']);
            $person = $client->whoami();
            $name = trim(($person['firstName'] ?? '') . ' ' . ($person['lastName'] ?? ''));

            wp_send_json_success([
                'message' => $name !== ''
                    /* translators: %s: full name of the authenticated ChurchTools person */
                    ? sprintf(__('Verbunden als %s', 'churchtools-plugin'), $name)
                    : __('Verbindung erfolgreich', 'churchtools-plugin'),
                'checks' => ConnectionCheck::run($client, PostSettings::isEnabled()),
            ]);
        } catch (Throwable $exception) {
            wp_send_json_error(['message' => $exception->getMessage()]);
        }
    }

    public function ajaxFetchResources(): void
    {
        check_ajax_referer('ctp_fetch_resources', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'churchtools-plugin')], 403);
        }

        $connection = ConnectionInput::effective();

        if ($connection['error'] !== '') {
            wp_send_json_error(['message' => $connection['error']]);
        }

        try {
            $result = ResourceList::refresh(new Client($connection['base_url'], $connection['api_key']));
        } catch (Throwable $exception) {
            wp_send_json_error(['message' => $exception->getMessage()]);
        }

        // Wie bei den Kalendern: Der Erfolgszweig laedt die Seite neu, eine
        // Meldung waere dort nicht zu lesen. Die stehengebliebene Liste ist
        // deshalb ein Fehler fuer die Anzeige - sonst haette der Knopf eben
        // „geladen" gemeldet und nichts getan.
        if ($result['status'] === 'empty') {
            wp_send_json_error(['message' => $result['message']]);
        }

        wp_send_json_success(['count' => $result['count']]);
    }

    /**
     * Der Knopf „Tags von ChurchTools laden" (seit 2.3) - Zwilling von
     * ajaxFetchResources().
     */
    public function ajaxFetchTags(): void
    {
        check_ajax_referer('ctp_fetch_tags', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'churchtools-plugin')], 403);
        }

        $connection = ConnectionInput::effective();

        if ($connection['error'] !== '') {
            wp_send_json_error(['message' => $connection['error']]);
        }

        try {
            $result = TagList::refresh(new Client($connection['base_url'], $connection['api_key']));
        } catch (Throwable $exception) {
            wp_send_json_error(['message' => $exception->getMessage()]);
        }

        if ($result['status'] === 'empty') {
            wp_send_json_error(['message' => $result['message']]);
        }

        wp_send_json_success(['count' => $result['count']]);
    }

    public function ajaxFetchCalendars(): void
    {
        check_ajax_referer('ctp_fetch_calendars', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'churchtools-plugin')], 403);
        }

        $connection = ConnectionInput::effective();

        if ($connection['error'] !== '') {
            wp_send_json_error(['message' => $connection['error']]);
        }

        try {
            $result = CalendarList::refresh(new Client($connection['base_url'], $connection['api_key']));
        } catch (Throwable $exception) {
            wp_send_json_error(['message' => $exception->getMessage()]);
        }

        if ($result['status'] === 'empty') {
            wp_send_json_error(['message' => $result['message']]);
        }

        wp_send_json_success(['count' => $result['count']]);
    }

    /**
     * Zwingt WordPress zu einer frischen Update-Pruefung.
     *
     * Ohne diesen Knopf haengt der Tab „Updates“ am Zwischenspeicher von
     * WordPress (`update_plugins`, ueblicherweise zwoelf Stunden alt) - wer
     * gerade ein Release veroeffentlicht hat und nachsehen will, ob es
     * ankommt, konnte nur warten. Gefragt wird dabei genau eine Quelle - die
     * Metadatendatei dieses Plugins - und nicht mehr ueber
     * wp_update_plugins() der Update-Dienst von WordPress nach saemtlichen
     * installierten Plugins (siehe GitHubUpdateChecker::checkNow()).
     */
    public function ajaxCheckUpdates(): void
    {
        check_ajax_referer('ctp_check_updates', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'churchtools-plugin')], 403);
        }

        $update = GitHubUpdateChecker::checkNow();

        if ($update === null) {
            wp_send_json_error(['message' => __('Die Update-Prüfung steht auf dieser Installation nicht zur Verfügung.', 'churchtools-plugin')]);
        }

        if ($update['version'] !== null && version_compare($update['version'], CTP_VERSION, '>')) {
            wp_send_json_success([
                'message' => sprintf(
                    /* translators: %s: newer version number available via GitHub */
                    __('Version %s steht bereit.', 'churchtools-plugin'),
                    $update['version']
                ),
            ]);
        }

        wp_send_json_success(['message' => __('Das Plugin ist auf dem aktuellen Stand.', 'churchtools-plugin')]);
    }

    public function ajaxRunSync(): void
    {
        check_ajax_referer('ctp_run_sync', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'churchtools-plugin')], 403);
        }

        $settings = Settings::get();
        $calendarIds = Settings::getEnabledCalendarIds();

        if ($settings['instance'] === '' || !ApiKey::isUsable()) {
            wp_send_json_error(['message' => $settings['instance'] === '' ? __('Bitte zuerst die Verbindung zu ChurchTools einrichten.', 'churchtools-plugin') : ApiKey::unusableMessage()]);
        }

        // Ohne aktiven Kalender ist dieser Lauf kein Abgleich mehr, sondern ein
        // Aufraeumen (siehe SyncEngine::run()) - und genau dafuer ist diese
        // Schaltflaeche die Bedienung. Vorher stand hier eine Fehlermeldung,
        // wodurch die Termine des zuletzt abgewaehlten Kalenders bis zum
        // naechsten planmaessigen Lauf im Tab "Events" stehen blieben, ohne
        // dass sich daran etwas machen liess.
        if ($calendarIds === []) {
            // Vor dem Lauf gemerkt: Nur wenn etwas da war, wurde etwas entfernt.
            $hadEvents = (new EventRepository())->count() > 0;

            if (!SyncEngine::run()) {
                wp_send_json_error(['message' => RunLock::busyMessage()]);
            }

            // Auch das Aufraeumen meldet einen Fehler nicht mehr durch eine
            // Ausnahme, sondern ueber die Option (siehe unten).
            $cleanUpError = SyncEngine::getLastError();

            if ($cleanUpError !== null) {
                wp_send_json_error(['message' => $cleanUpError['message']]);
            }

            // „Kein Kalender aktiv“ kann auch heissen: Die Liste liess sich
            // gar nicht erst holen - ein abgelaufener API-Key etwa -, und
            // deshalb ist keiner aktiv. Das ist der Unterschied zwischen
            // „nichts zu tun“ und „kommt nicht an ChurchTools heran“, und er
            // stand bisher nur im Tab „Kalender“, waehrend dieser Knopf
            // Erfolg meldete.
            $calendarError = SyncEngine::getLastCalendarError();

            if ($calendarError !== null) {
                wp_send_json_error(['message' => $calendarError['message']]);
            }

            // Als Fehler gemeldet: Bei Erfolg laedt die Seite neu, und den
            // Satz saehe niemand.
            if (!$hadEvents) {
                wp_send_json_error(['message' => __('Noch kein Kalender aktiv. Bitte unter „Termine → Kalender“ mindestens einen auswählen.', 'churchtools-plugin')]);
            }

            wp_send_json_success([
                'message' => __('Kein Kalender ist aktiv – die gespeicherten Termine wurden entfernt.', 'churchtools-plugin'),
                'count' => (new EventRepository())->count(),
                'location_summary' => RoomsTab::locationSummary(),
                'location_percent' => RoomsTab::locationPercent(),
                'last_sync' => mysql2date(get_option('date_format') . ' ' . get_option('time_format'), (string) get_option('ctp_last_sync', '')),
            ]);
        }

        // SyncEngine::run() catches its own exceptions and persists them (see its
        // docblock) so an unattended WP-Cron run never fatals — that means a failure
        // here no longer surfaces as a thrown exception, it has to be read back via
        // getLastError() instead.
        if (!SyncEngine::run()) {
            wp_send_json_error(['message' => RunLock::busyMessage()]);
        }

        $lastError = SyncEngine::getLastError();

        if ($lastError !== null) {
            wp_send_json_error(['message' => $lastError['message']]);
        }

        wp_send_json_success([
            'message' => __('Synchronisation abgeschlossen.', 'churchtools-plugin'),
            'count' => (new EventRepository())->count(),
            'location_summary' => RoomsTab::locationSummary(),
            'location_percent' => RoomsTab::locationPercent(),
            'last_sync' => mysql2date(get_option('date_format') . ' ' . get_option('time_format'), (string) get_option('ctp_last_sync', '')),
        ]);
    }
}

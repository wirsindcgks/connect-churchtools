<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Settings;

/**
 * Werkzeuge → Website-Zustand: ein Test aus den Befunden, die SyncHealthNotice
 * ohnehin kennt (kein Abruf bei ChurchTools), und ein Abschnitt im Bericht.
 *
 * Der Bericht nennt nur Zahlen und Zeitpunkte - ohne Instanzname, Key und
 * Fehlertexte, weil Betreiber ihn in Foren kopieren.
 *
 * Wird ausserhalb von is_admin() registriert: Der woechentliche Cron-Lauf
 * (wp_site_health_scheduled_check) fuehrt die direkten Tests ebenfalls aus.
 */
final class SiteHealth
{
    private const TEST = 'ctp_connection';

    public function register(): void
    {
        add_filter('site_status_tests', [$this, 'addTest']);
        add_filter('debug_information', [$this, 'addDebugInformation']);
    }

    /**
     * @param array<string, mixed> $tests
     *
     * @return array<string, mixed>
     */
    public function addTest(array $tests): array
    {
        $tests['direct'][self::TEST] = [
            'label' => __('Verbindung zu ChurchTools', 'churchtools-plugin'),
            'test' => [$this, 'runTest'],
        ];

        return $tests;
    }

    /** @return array<string, mixed> */
    public function runTest(): array
    {
        $configured = Settings::get()['instance'] !== '' && ApiKey::isConfigured();

        $active = Settings::getEnabledCalendarIds() !== []
            || GroupSettings::enabledHomepages() !== []
            || PostSettings::isEnabled();

        $result = self::evaluate($configured, $configured ? [
            'sync' => SyncHealthNotice::eventProblem(),
            'group_sync' => SyncHealthNotice::groupProblem(),
            'post_sync' => SyncHealthNotice::postProblem(),
        ] : [], $active);

        return [
            'label' => $result['label'],
            'status' => $result['status'],
            'badge' => ['label' => 'ChurchTools', 'color' => 'blue'],
            'description' => $result['description'],
            'actions' => sprintf(
                '<p><a href="%1$s">%2$s</a></p>',
                esc_url(SettingsPage::tabUrl($result['tab'])),
                match ($result['tab']) {
                    'connection' => esc_html__('Zur Verbindung', 'churchtools-plugin'),
                    'calendars' => esc_html__('Zu den Kalendern', 'churchtools-plugin'),
                    default => esc_html__('Zur Synchronisation', 'churchtools-plugin'),
                }
            ),
            'test' => self::TEST,
        ];
    }

    /**
     * Von den Befunden zum Ergebnis, ohne Zugriff auf WordPress-Zustand.
     *
     * @param array<string, array{type: string, message: string}|null> $problems nach Reiter
     *
     * @return array{status: 'good'|'recommended'|'critical', label: string, description: string, tab: string}
     */
    public static function evaluate(bool $configured, array $problems, bool $active = true): array
    {
        if (!$configured) {
            return [
                'status' => 'recommended',
                'label' => __('ChurchTools ist noch nicht verbunden', 'churchtools-plugin'),
                'description' => '<p>' . esc_html__('Instanz oder API-Key fehlen.', 'churchtools-plugin') . '</p>',
                'tab' => 'connection',
            ];
        }

        $problems = array_filter($problems);

        if ($problems === [] && !$active) {
            return [
                'status' => 'recommended',
                'label' => __('ChurchTools ist verbunden, aber noch nichts ausgewählt', 'churchtools-plugin'),
                'description' => '<p>' . esc_html__('Es ist weder ein Kalender noch eine Gruppen-Homepage aktiv, und Beiträge sind ausgeschaltet.', 'churchtools-plugin') . '</p>',
                'tab' => 'calendars',
            ];
        }

        if ($problems === []) {
            return [
                'status' => 'good',
                'label' => __('Die Synchronisation mit ChurchTools läuft', 'churchtools-plugin'),
                'description' => '<p>' . esc_html__('Zur Synchronisation liegen keine Befunde vor.', 'churchtools-plugin') . '</p>',
                'tab' => 'sync',
            ];
        }

        $errors = array_filter($problems, static fn (array $problem): bool => $problem['type'] === 'error');
        $description = '';

        foreach ($problems as $problem) {
            $description .= '<p>' . esc_html($problem['message']) . '</p>';
        }

        return [
            'status' => $errors !== [] ? 'critical' : 'recommended',
            'label' => $errors !== []
                ? __('Die Synchronisation mit ChurchTools funktioniert nicht', 'churchtools-plugin')
                : __('Die Synchronisation mit ChurchTools braucht Aufmerksamkeit', 'churchtools-plugin'),
            'description' => $description,
            'tab' => (string) array_key_first($errors !== [] ? $errors : $problems),
        ];
    }

    /**
     * @param array<string, mixed> $info
     *
     * @return array<string, mixed>
     */
    public function addDebugInformation(array $info): array
    {
        $yes = __('Ja', 'churchtools-plugin');
        $no = __('Nein', 'churchtools-plugin');
        $never = __('noch nie', 'churchtools-plugin');

        $keySource = __('keiner', 'churchtools-plugin');

        if (ApiKey::isConfigured()) {
            $keySource = ApiKey::isFromConfig()
                ? __('wp-config.php oder Umgebung', 'churchtools-plugin')
                : __('Datenbank', 'churchtools-plugin');
        }

        $fields = [
            'version' => [__('Plugin-Version', 'churchtools-plugin'), CTP_VERSION],
            'db_version' => [__('Datenbank-Version', 'churchtools-plugin'), (string) get_option('ctp_db_version', '')],
            'key' => [__('API-Key hinterlegt', 'churchtools-plugin'), ApiKey::isConfigured() ? $yes : $no],
            'key_source' => [__('Quelle des API-Keys', 'churchtools-plugin'), $keySource],
            'calendars' => [__('Aktive Kalender', 'churchtools-plugin'), count(Settings::getEnabledCalendarIds())],
            'events' => [__('Gespeicherte Termine', 'churchtools-plugin'), (new EventRepository())->count()],
            'homepages' => [__('Aktive Gruppen-Homepages', 'churchtools-plugin'), count(GroupSettings::enabledHomepages())],
            'posts' => [__('Beiträge-Abgleich', 'churchtools-plugin'), PostSettings::isEnabled() ? __('an', 'churchtools-plugin') : __('aus', 'churchtools-plugin')],
            'last_events' => [__('Letzter Abgleich Termine', 'churchtools-plugin'), (string) get_option('ctp_last_sync', '') ?: $never],
            'last_groups' => [__('Letzter Abgleich Gruppen', 'churchtools-plugin'), (string) get_option(GroupSync::LAST_SYNC_OPTION, '') ?: $never],
            'last_posts' => [__('Letzter Abgleich Beiträge', 'churchtools-plugin'), (string) get_option(PostSync::LAST_SYNC_OPTION, '') ?: $never],
            'wp_cron' => ['DISABLE_WP_CRON', defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? $yes : $no],
        ];

        $info['connect-churchtools'] = [
            'label' => 'Connect ChurchTools',
            'fields' => array_map(
                static fn (array $field): array => ['label' => $field[0], 'value' => $field[1]],
                $fields
            ),
        ];

        return $info;
    }
}

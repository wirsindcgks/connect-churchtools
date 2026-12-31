<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Cli;

use ChurchToolsPlugin\Admin\SyncHealthNotice;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\RunLock;
use ChurchToolsPlugin\Sync\SyncEngine;
use WP_CLI;

/**
 * `wp churchtools …` - fuer einen echten System-Cronjob statt WP-Cron.
 * Weder Instanz noch Key stehen in der Ausgabe.
 */
final class Command
{
    private const AREAS = ['termine', 'gruppen', 'beitraege'];

    /**
     * Synchronisiert mit ChurchTools.
     *
     * ## OPTIONS
     *
     * [<bereich>]
     * : termine, gruppen oder beitraege. Ohne Angabe alles, was eingerichtet ist.
     *
     * ## EXAMPLES
     *
     *     wp churchtools sync
     *     wp churchtools sync termine
     *
     * @param array<int, string> $args
     */
    public function sync(array $args = []): void
    {
        $requested = $args[0] ?? null;

        if ($requested !== null && !in_array($requested, self::AREAS, true)) {
            WP_CLI::error(sprintf(
                /* translators: %s: the unknown area name given on the command line */
                __('Unbekannter Bereich „%s“ – möglich sind termine, gruppen und beitraege.', 'churchtools-plugin'),
                $requested
            ));
        }

        // Ohne diese Pruefung liefe der Abgleich still ins Leere.
        if (Settings::getBaseUrl() === '') {
            WP_CLI::error(__('Bitte zuerst unter „Einstellungen → Verbindung“ die ChurchTools-Instanz eintragen.', 'churchtools-plugin'));
        }

        if (!ApiKey::isUsable()) {
            WP_CLI::error(ApiKey::unusableMessage());
        }

        // Ausgeschaltet raeumte PostSync::run() die gespeicherten Beitraege ab.
        if ($requested === 'beitraege' && !PostSettings::isEnabled()) {
            WP_CLI::error(__('Die Synchronisation der Beiträge ist ausgeschaltet. Bitte zuerst unter „Beiträge → Synchronisation“ einschalten und speichern.', 'churchtools-plugin'));
        }

        $failed = false;

        foreach (self::areas($requested) as $area) {
            [$label, $ran, $error] = match ($area) {
                'termine' => [__('Termine', 'churchtools-plugin'), SyncEngine::run(), self::eventError()],
                'gruppen' => [__('Gruppen', 'churchtools-plugin'), GroupSync::run(), GroupSync::getLastError()],
                default => [__('Beiträge', 'churchtools-plugin'), PostSync::run(), PostSync::getLastError()],
            };

            if (!$ran) {
                WP_CLI::warning($label . ': ' . RunLock::busyMessage());
                $failed = true;
            } elseif ($error !== null) {
                WP_CLI::warning($label . ': ' . self::redact($error['message']));
                $failed = true;
            } else {
                /* translators: %s: name of the synchronised area */
                WP_CLI::log(sprintf(__('%s: synchronisiert.', 'churchtools-plugin'), $label));
            }
        }

        if ($failed) {
            WP_CLI::error(__('Die Synchronisation ist nicht vollständig gelungen.', 'churchtools-plugin'));
        }

        WP_CLI::success(__('Synchronisation abgeschlossen.', 'churchtools-plugin'));
    }

    /**
     * Zeigt letzten Abgleich, naechsten Lauf und Befund je Bereich. Endet mit
     * Ausgang 1, wenn ein Befund ein Fehler ist.
     *
     * ## EXAMPLES
     *
     *     wp churchtools status
     */
    public function status(): void
    {
        $connected = Settings::getBaseUrl() !== '' && ApiKey::isConfigured();
        $areas = [
            [__('Termine', 'churchtools-plugin'), 'ctp_last_sync', 'ctp_run_sync', SyncHealthNotice::eventProblem(), Settings::getEnabledCalendarIds() !== []],
            [__('Gruppen', 'churchtools-plugin'), GroupSync::LAST_SYNC_OPTION, GroupSync::HOOK, SyncHealthNotice::groupProblem(), GroupSettings::enabledHomepages() !== []],
            [__('Beiträge', 'churchtools-plugin'), PostSync::LAST_SYNC_OPTION, PostSync::HOOK, SyncHealthNotice::postProblem(), PostSettings::isEnabled()],
        ];

        $hasError = false;

        foreach ($areas as [$label, $lastSyncOption, $hook, $problem, $active]) {
            $lastSync = (string) get_option($lastSyncOption, '');
            $nextRun = wp_next_scheduled($hook);

            WP_CLI::log(sprintf(
                /* translators: 1: area, 2: time of the last sync, 3: time of the next scheduled run, 4: finding */
                __('%1$s: letzter Abgleich %2$s, nächster Lauf %3$s – %4$s', 'churchtools-plugin'),
                $label,
                $lastSync !== '' ? $lastSync : __('noch nie', 'churchtools-plugin'),
                $nextRun !== false ? wp_date('Y-m-d H:i:s', (int) $nextRun) : __('nicht geplant', 'churchtools-plugin'),
                match (true) {
                    $problem !== null => self::redact($problem['message']),
                    !$connected => __('nicht eingerichtet', 'churchtools-plugin'),
                    !$active => __('nichts ausgewählt oder ausgeschaltet', 'churchtools-plugin'),
                    default => __('in Ordnung', 'churchtools-plugin'),
                }
            ));

            $hasError = $hasError || ($problem !== null && $problem['type'] === 'error');
        }

        if ($hasError) {
            WP_CLI::halt(1);
        }
    }

    /**
     * Welche Bereiche ein Aufruf abgleicht: der genannte, sonst alle, die
     * eingerichtet sind.
     *
     * @return list<string>
     */
    public static function areas(?string $requested): array
    {
        if ($requested !== null) {
            return [$requested];
        }

        $areas = ['termine'];

        if (GroupSettings::enabledHomepages() !== []) {
            $areas[] = 'gruppen';
        }

        if (PostSettings::isEnabled()) {
            $areas[] = 'beitraege';
        }

        return $areas;
    }

    /**
     * Ohne aktiven Kalender gelingt der Lauf auch dann, wenn die Kalenderliste
     * sich nicht holen liess - dann zaehlt deren Fehler, wie beim Knopf „Jetzt
     * synchronisieren" (SettingsPage::ajaxRunSync()).
     *
     * @return array{time: string, message: string}|null
     */
    private static function eventError(): ?array
    {
        return SyncEngine::getLastError()
            ?? (Settings::getEnabledCalendarIds() === [] ? SyncEngine::getLastCalendarError() : null);
    }

    /**
     * Netzfehler nennen den Host - er gehoert nicht in ein Cron-Protokoll. Auch
     * abgeschnitten: SyncHealthNotice kuerzt lange Meldungen vorher.
     */
    private static function redact(string $message): string
    {
        // Nur der Name: Unter krz.tools ist die Instanz der ganze Host, und
        // abgeschnitten stuende er sonst doch da.
        $instance = explode('.', (string) Settings::get()['instance'])[0];

        return $instance === '' ? $message : (string) preg_replace('/' . preg_quote($instance, '/') . '\.[a-z.]*/i', '…', $message);
    }
}

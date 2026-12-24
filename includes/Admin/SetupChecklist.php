<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Sync\SyncEngine;

/**
 * Die Checkliste „Einrichtung" in der Uebersicht: vier Schritte bis zu den
 * Terminen auf der Website, jeder aus vorhandenen Daten abgelesen.
 *
 * Sind alle erfuellt oder wurde sie ausgeblendet, merkt sich das die Option
 * `ctp_setup_done` - danach gibt es keine Suche und keine Anzeige mehr.
 */
final class SetupChecklist
{
    public const OPTION = 'ctp_setup_done';
    public const ACTION = 'ctp_dismiss_setup';

    public function register(): void
    {
        add_action('admin_post_' . self::ACTION, [$this, 'handleDismiss']);
    }

    public function handleDismiss(): void
    {
        $this->dismiss();

        wp_safe_redirect(SettingsPage::tabUrl('status'));
        exit;
    }

    /** Getrennt von Weiterleitung und exit, damit die Pruefungen testbar sind. */
    public function dismiss(): void
    {
        check_admin_referer(self::ACTION);

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Keine Berechtigung.', 'churchtools-plugin'), '', ['response' => 403]);
        }

        update_option(self::OPTION, 1, false);
    }

    /**
     * Die Schritte, wenn die Checkliste gezeigt werden soll, sonst null.
     *
     * @return array<int, array{title: string, description: string, url: string, done: bool}>|null
     */
    public static function visibleSteps(): ?array
    {
        if (get_option(self::OPTION)) {
            return null;
        }

        $facts = self::facts();

        if (self::isIntentionallyUnused($facts)) {
            return null;
        }

        $steps = self::steps($facts);

        // Erst suchen, wenn alles davor steht: Die Suche geht durch die Inhalte.
        if ($steps[0]['done'] && $steps[1]['done'] && $steps[2]['done']) {
            $facts['embedded'] = self::isEmbedded();
            $steps = self::steps($facts);
        }

        if (array_filter($steps, static fn (array $step): bool => !$step['done']) === []) {
            update_option(self::OPTION, 1, false);

            return null;
        }

        return $steps;
    }

    /**
     * Ohne Kalender, aber mit Gruppen oder Beitraegen: Diese Website nutzt
     * Termine bewusst nicht.
     *
     * @param array{enabled_calendars: int, uses_groups: bool, uses_posts: bool} $facts
     */
    public static function isIntentionallyUnused(array $facts): bool
    {
        return $facts['enabled_calendars'] === 0 && ($facts['uses_groups'] || $facts['uses_posts']);
    }

    /**
     * @param array{configured: bool, enabled_calendars: int, last_sync: string, sync_failed: bool, event_count: int, embedded: bool} $facts
     *
     * @return array<int, array{title: string, description: string, url: string, done: bool}>
     */
    public static function steps(array $facts): array
    {
        $calendarsDone = $facts['enabled_calendars'] > 0;
        $syncDone = $calendarsDone && $facts['last_sync'] !== '' && !$facts['sync_failed'];

        return [
            [
                'title' => __('Verbindung eintragen', 'churchtools-plugin'),
                'description' => __('Instanzname und API-Key von ChurchTools hinterlegen.', 'churchtools-plugin'),
                'url' => SettingsPage::tabUrl('connection'),
                'done' => $facts['configured'],
            ],
            [
                'title' => __('Kalender auswählen', 'churchtools-plugin'),
                'description' => __('Festlegen, welche Kalender auf der Website erscheinen.', 'churchtools-plugin'),
                'url' => SettingsPage::tabUrl('calendars'),
                'done' => $calendarsDone,
            ],
            [
                'title' => __('Termine abgleichen', 'churchtools-plugin'),
                'description' => $syncDone
                    ? sprintf(
                        /* translators: %d: number of stored events */
                        _n('%d Termin gespeichert.', '%d Termine gespeichert.', $facts['event_count'], 'churchtools-plugin'),
                        $facts['event_count']
                    )
                    : __('Die Termine mit „Jetzt synchronisieren“ aus ChurchTools holen.', 'churchtools-plugin'),
                'url' => SettingsPage::tabUrl('sync'),
                'done' => $syncDone,
            ],
            [
                'title' => __('Termine einbinden', 'churchtools-plugin'),
                'description' => __('Block, Element oder Shortcode auf einer Seite einfügen.', 'churchtools-plugin'),
                'url' => SettingsPage::tabUrl('embed'),
                'done' => $facts['embedded'],
            ],
        ];
    }

    /**
     * @param array<int, array{title: string, description: string, url: string, done: bool}> $steps
     */
    public static function render(array $steps): void
    {
        $current = null;

        foreach ($steps as $index => $step) {
            if (!$step['done']) {
                $current = $index;
                break;
            }
        }
        ?>
        <div class="ctp-panel ctp-setup">
            <h2><?php esc_html_e('Einrichtung', 'churchtools-plugin'); ?></h2>
            <ol class="ctp-setup__list">
                <?php foreach ($steps as $index => $step) : ?>
                    <li class="ctp-setup__step<?php echo $step['done'] ? ' ctp-setup__step--done' : ''; ?>"<?php echo $index === $current ? ' aria-current="step"' : ''; ?>>
                        <div class="ctp-setup__row">
                            <span class="dashicons <?php echo $step['done'] ? 'dashicons-yes-alt' : 'dashicons-marker'; ?>" aria-hidden="true"></span>
                            <div class="ctp-setup__text">
                                <span class="screen-reader-text"><?php echo $step['done'] ? esc_html__('Erledigt', 'churchtools-plugin') : esc_html__('Offen', 'churchtools-plugin'); ?>: </span>
                                <a href="<?php echo esc_url($step['url']); ?>"><?php echo esc_html($step['title']); ?></a>
                                <span class="description"><?php echo esc_html($step['description']); ?></span>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                <?php wp_nonce_field(self::ACTION); ?>
                <button type="submit" class="button"><?php esc_html_e('Checkliste ausblenden', 'churchtools-plugin'); ?></button>
            </form>
        </div>
        <?php
    }

    /**
     * @return array{configured: bool, enabled_calendars: int, uses_groups: bool, uses_posts: bool, last_sync: string, sync_failed: bool, event_count: int, embedded: bool}
     */
    private static function facts(): array
    {
        $status = SettingsPage::statusFacts();
        $enabled = (int) $status['enabled_count'];
        $lastSync = (string) $status['last_sync'];
        $failed = SyncEngine::getLastError() !== null;

        return [
            'configured' => $status['configured'] && !$status['api_key_broken'],
            'enabled_calendars' => $enabled,
            'uses_groups' => GroupSettings::enabledHomepages() !== [],
            'uses_posts' => PostSettings::isEnabled(),
            'last_sync' => $lastSync,
            'sync_failed' => $failed,
            'event_count' => $enabled > 0 && $lastSync !== '' && !$failed ? (new EventRepository())->count() : 0,
            'embedded' => false,
        ];
    }

    /**
     * Steht der Shortcode oder der Termin-Block in einem veroeffentlichten
     * Inhalt? Widgets, Theme-Vorlagen und eigener Code bleiben unerkannt -
     * dafuer gibt es den Knopf zum Ausblenden.
     */
    private static function isEmbedded(): bool
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- einmalige Suche, bis die Option gesetzt ist; ein Zwischenspeicher hielte sie am alten Stand fest.
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM %i WHERE post_status = 'publish' AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 1",
            $wpdb->posts,
            '%' . $wpdb->esc_like('[ctp_events') . '%',
            '%' . $wpdb->esc_like('<!-- wp:churchtools-plugin/event-list') . '%'
        ));

        return $found !== null;
    }
}

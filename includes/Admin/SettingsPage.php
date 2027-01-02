<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\SyncEngine;

final class SettingsPage
{
    public const OPTION_KEY = Settings::OPTION_KEY;

    public const PAGE_SLUG = 'churchtools-plugin';

    /** @var string[] Die Seiten-Hooks aller vier Bereiche, fuer enqueueAssets(). */
    private array $pageHooks = [];

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    /**
     * Das Symbol des Plugins im WordPress-Menue (seit 2.0.0, vorher
     * `dashicons-calendar-alt` - das Plugin zeigt laengst nicht mehr nur
     * Termine): drei Kacheln fuer Termine, Gruppen und Beitraege, auf dem
     * vierten Platz ein Punkt fuer die Verbindung, dazwischen ein Kreuz als
     * Luecke. Bewusst kein Nachbau der ChurchTools-Bildmarke (siehe den
     * Hinweis auf Unabhaengigkeit im Reiter „Updates“).
     *
     * Jede Form traegt ein eigenes `fill`: WordPress faerbt Menue-Symbole aus
     * data-URIs per svg-painter.js nach dem Farbschema um, indem es genau
     * diese Attribute ersetzt.
     */
    public static function menuIcon(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
            . '<rect fill="black" x="1" y="1" width="8" height="8" rx="2.6"/>'
            . '<rect fill="black" x="11" y="1" width="8" height="8" rx="2.6"/>'
            . '<rect fill="black" x="1" y="11" width="8" height="8" rx="2.6"/>'
            . '<circle fill="black" cx="15" cy="15" r="4"/>'
            . '</svg>';

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data-URI fuer add_menu_page(), so verlangt es WordPress.
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public function addMenuPage(): void
    {
        $this->pageHooks[] = (string) add_menu_page(
            __('Connect ChurchTools', 'churchtools-plugin'),
            __('ChurchTools', 'churchtools-plugin'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'renderPage'],
            self::menuIcon(),
            26
        );

        foreach (self::areas() as $area => $label) {
            $this->pageHooks[] = (string) add_submenu_page(
                self::PAGE_SLUG,
                $label,
                $label,
                'manage_options',
                self::areaSlug($area),
                [$this, 'renderPage']
            );
        }
    }

    /**
     * Die Bereiche des Backends, zugleich die Eintraege im linken
     * WordPress-Menue (Nutzerentscheidung 2026-09-14: „links im Menue eine
     * Uebersicht und Einstiegspunkte fuer Events bzw. Gruppen", Design unter
     * „Einstellungen"). Die Beitraege kamen 2026-10-07 als eigener Bereich
     * dazu, nach derselben Regel: eigenes Thema, eigener Eintrag.
     *
     * Bis dahin gab es eine Reiterreihe mit zehn Knoepfen und links drei
     * Abkuerzungen, die per `&tab=` in dieselbe Seite fuehrten. Mit den Gruppen
     * standen dort zwei verschiedene Themen durcheinander. Jetzt ist jeder
     * Bereich eine eigene Unterseite mit eigenem Slug, auf der nur noch seine
     * Reiter stehen - WordPress markiert den Menueeintrag damit von selbst.
     *
     * @return array<string, string>
     */
    private static function areas(): array
    {
        return [
            'overview' => __('Übersicht', 'churchtools-plugin'),
            'events' => __('Termine', 'churchtools-plugin'),
            'groups' => __('Gruppen', 'churchtools-plugin'),
            'posts' => __('Beiträge', 'churchtools-plugin'),
            'settings' => __('Einstellungen', 'churchtools-plugin'),
        ];
    }

    /**
     * Welche Reiter zu welchem Bereich gehoeren, in der Reihenfolge ihrer
     * Knoepfe. Vorne steht, was der Bereich *zeigt*, dahinter, womit man ihn
     * einrichtet (Nutzerwunsch 2026-09-14: „die primaeren Infos in die erste
     * Position") - der erste Reiter ist zugleich das, was ein Klick auf den
     * Menueeintrag oeffnet. Die Reiter-Schluessel sind dieselben wie vorher - sie benennen
     * zugleich die Settings-Seiten (siehe registerSettings()), und
     * `&tab=calendars` bleibt als Adresse gueltig.
     *
     * Termine und Gruppen folgen derselben Reihe: Liste, Auswahl,
     * Synchronisation, Einbinden (Nutzerwunsch 2026-09-15). Die Raeume gibt
     * es nur bei den Terminen. Bis dahin stand die Synchronisation der Gruppen
     * unten im Reiter „Homepages" und wurde dort nicht gefunden.
     */
    private const AREA_TABS = [
        'overview' => ['status'],
        'events' => ['events', 'calendars', 'tags', 'rooms', 'sync', 'embed'],
        'groups' => ['group_list', 'groups', 'group_sync', 'group_pages', 'group_embed'],
        // Ohne Auswahl-Reiter: Was oeffentlich ist, entscheidet ChurchTools,
        // der Schalter steht unter „Synchronisation" (siehe PostsTab).
        'posts' => ['post_list', 'post_sync', 'post_pages', 'post_embed'],
        'settings' => ['connection', 'design', 'updates', 'log'],
    ];

    /**
     * Der Seiten-Slug eines Bereichs. Die Uebersicht behaelt den Slug des
     * Hauptmenuepunkts: Sobald ein Menuepunkt Untereintraege hat, verlinkt er
     * auf den ersten davon (wp-admin/menu-header.php), und ein Klick auf
     * „ChurchTools" soll weiter dorthin fuehren, wo er immer hinfuehrte.
     *
     * @return non-falsy-string
     */
    public static function areaSlug(string $area): string
    {
        return $area === 'overview' ? self::PAGE_SLUG : self::PAGE_SLUG . '-' . $area;
    }

    private static function areaOfTab(string $tab): string
    {
        foreach (self::AREA_TABS as $area => $tabs) {
            if (in_array($tab, $tabs, true)) {
                return $area;
            }
        }

        return 'overview';
    }

    private static function currentArea(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation (which area to display), not a state change.
        $page = sanitize_key((string) ($_GET['page'] ?? ''));

        foreach (array_keys(self::areas()) as $area) {
            if (self::areaSlug($area) === $page) {
                return $area;
            }
        }

        return 'overview';
    }

    /**
     * Die Adresse eines Reiters, samt der Unterseite seines Bereichs. Alle
     * Verweise im Backend gehen hierueber, damit keiner mehr eine Seite und
     * einen Reiter zusammenbaut, die nicht zueinander gehoeren.
     *
     * @param array<string, string|int> $extra
     */
    public static function tabUrl(string $tab, array $extra = []): string
    {
        return add_query_arg(
            array_merge(['page' => self::areaSlug(self::areaOfTab($tab)), 'tab' => $tab], $extra),
            admin_url('admin.php')
        );
    }

    /**
     * One entry per tab; the key doubles as the `tab` query var and as the settings
     * page slug suffix (see registerSettings()) so each tab's <form> only submits its
     * own fields — SettingsSanitizer::sanitize() relies on that to know which keys to touch.
     */
    private static function tabs(): array
    {
        return [
            'status' => __('Übersicht', 'churchtools-plugin'),
            'connection' => __('Verbindung', 'churchtools-plugin'),
            'calendars' => __('Kalender', 'churchtools-plugin'),
            'tags' => __('Tags', 'churchtools-plugin'),
            'rooms' => __('Räume', 'churchtools-plugin'),
            'group_list' => __('Gruppenliste', 'churchtools-plugin'),
            'groups' => __('Homepages', 'churchtools-plugin'),
            'group_sync' => __('Synchronisation', 'churchtools-plugin'),
            'group_pages' => __('Eigene Seiten', 'churchtools-plugin'),
            'group_embed' => __('Einbinden', 'churchtools-plugin'),
            'post_list' => __('Beitragsliste', 'churchtools-plugin'),
            'post_sync' => __('Synchronisation', 'churchtools-plugin'),
            'post_pages' => __('Eigene Seiten', 'churchtools-plugin'),
            'post_embed' => __('Einbinden', 'churchtools-plugin'),
            'sync' => __('Synchronisation', 'churchtools-plugin'),
            'design' => __('Design', 'churchtools-plugin'),
            'embed' => __('Einbinden', 'churchtools-plugin'),
            // „Terminliste" statt „Events": Der Bereich heisst seit 2026-09-14
            // selbst „Events", ein gleichnamiger Reiter darin sagte nicht, was
            // er zeigt.
            'events' => __('Terminliste', 'churchtools-plugin'),
            'updates' => __('Updates', 'churchtools-plugin'),
            'log' => __('Protokoll', 'churchtools-plugin'),
        ];
    }

    /**
     * Der Reiter muss zum Bereich der Seite gehoeren; sonst gilt der erste
     * Reiter des Bereichs. So kann `page=…-groups&tab=design` nicht die
     * Design-Einstellungen unter „Gruppen" zeigen.
     */
    private static function currentTab(): string
    {
        $areaTabs = self::AREA_TABS[self::currentArea()];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation (which tab to display), not a state change.
        $tab = sanitize_key((string) ($_GET['tab'] ?? ''));

        return in_array($tab, $areaTabs, true) ? $tab : $areaTabs[0];
    }

    public function enqueueAssets(string $hook): void
    {
        if (!in_array($hook, $this->pageHooks, true)) {
            return;
        }

        // Nur der Tab „Kalender“ oeffnet einen Medien-Dialog (Standardbild je
        // Kalender) - auf allen uebrigen Tabs waren das bisher rund ein Dutzend
        // Skripte und Stylesheets, die niemand aufruft.
        if (self::currentTab() === 'calendars') {
            wp_enqueue_media();
        }

        wp_enqueue_style('ctp-admin', CTP_PLUGIN_URL . 'assets/css/admin.css', [], CTP_VERSION);

        // Bis 1.38 ein Inline-Skript am Ende von renderPage(). Vor
        // admin-design.js eingereiht, damit die Reihenfolge der Listener am
        // Dokument dieselbe bleibt wie damals (Inline-Block vor dem Footer).
        wp_enqueue_script('ctp-admin', CTP_PLUGIN_URL . 'assets/js/admin.js', ['wp-a11y'], CTP_VERSION, true);
        wp_localize_script('ctp-admin', 'ctpAdmin', [
            'nonces' => [
                'checkInstance' => wp_create_nonce('ctp_check_instance'),
                'testConnection' => wp_create_nonce('ctp_test_connection'),
                'fetchCalendars' => wp_create_nonce('ctp_fetch_calendars'),
                'fetchResources' => wp_create_nonce('ctp_fetch_resources'),
                'fetchTags' => wp_create_nonce('ctp_fetch_tags'),
                'runSync' => wp_create_nonce('ctp_run_sync'),
                'fetchGroupHomepages' => wp_create_nonce('ctp_fetch_group_homepages'),
                'runGroupSync' => wp_create_nonce('ctp_run_group_sync'),
                'runPostSync' => wp_create_nonce('ctp_run_post_sync'),
                'checkUpdates' => wp_create_nonce('ctp_check_updates'),
            ],
            'labels' => [
                'checking' => __('Prüfe…', 'churchtools-plugin'),
                'connectionOk' => __('Verbindung erfolgreich', 'churchtools-plugin'),
                'connectionFailed' => __('Verbindung fehlgeschlagen', 'churchtools-plugin'),
                'loading' => __('Lade…', 'churchtools-plugin'),
                'loadFailed' => __('Laden fehlgeschlagen', 'churchtools-plugin'),
                'applying' => __('Übernehme…', 'churchtools-plugin'),
                'applied' => __('Übernommen', 'churchtools-plugin'),
                'applyFailed' => __('Übernehmen fehlgeschlagen', 'churchtools-plugin'),
                'syncing' => __('Synchronisiere…', 'churchtools-plugin'),
                'syncFailed' => __('Synchronisation fehlgeschlagen', 'churchtools-plugin'),
                'failed' => __('Fehlgeschlagen', 'churchtools-plugin'),
                'chooseDefaultImage' => __('Standardbild wählen', 'churchtools-plugin'),
                'replace' => __('Ersetzen', 'churchtools-plugin'),
                'chooseImage' => __('Bild wählen', 'churchtools-plugin'),
                'checkFailed' => __('Prüfung fehlgeschlagen', 'churchtools-plugin'),
                'copied' => __('Kopiert!', 'churchtools-plugin'),
                'discardChanges' => __('Die Seite lädt danach neu, ungespeicherte Änderungen gehen verloren. Trotzdem fortfahren?', 'churchtools-plugin'),
            ],
        ]);

        // Die Vorschau im Reiter „Tags" zeigt die Kennzeichen wie die Website.
        if (self::currentTab() === 'tags') {
            wp_enqueue_style('ctp-admin-design', CTP_PLUGIN_URL . 'assets/css/frontend.css', ['ctp-admin'], CTP_VERSION);
        }

        // Own handle rather than reusing Assets::STYLE_HANDLE — that class'
        // enqueue is conditioned on the current *frontend* request using the
        // shortcode/block, an unrelated concern to whether the admin's Design
        // tab preview needs the stylesheet. Loaded after ctp-admin so its
        // .ctp-events rules (needed for the live preview) aren't shadowed by it.
        // Der Bereich „Listen" ist der einzige des Design-Tabs ohne Vorschau -
        // dort braucht es weder das Frontend-Stylesheet noch das Skript, das
        // sie treibt (gleiche Rechnung wie beim Medien-Dialog oben).
        if (self::currentTab() === 'design' && DesignTab::currentDesignSection() !== 'list') {
            wp_enqueue_style('ctp-admin-design', CTP_PLUGIN_URL . 'assets/css/frontend.css', ['ctp-admin'], CTP_VERSION);
            wp_enqueue_script('ctp-admin-design', CTP_PLUGIN_URL . 'assets/js/admin-design.js', [], CTP_VERSION, true);
            // Every other user-facing string in this plugin is translated in PHP
            // (__()/esc_html_e()), not duplicated in JS — the labels the script
            // needs for dynamically-added spacer/divider list items (see
            // DesignTab::renderElementOrderField()/separatorLabels()) go through the same path.
            wp_localize_script('ctp-admin-design', 'ctpDesignLabels', array_merge(
                DesignTab::separatorLabels(),
                [
                    'remove' => __('Entfernen', 'churchtools-plugin'),
                    /* translators: %s: name of an entry in the order list */
                    'up' => __('Nach oben: %s', 'churchtools-plugin'),
                    /* translators: %s: name of an entry in the order list */
                    'down' => __('Nach unten: %s', 'churchtools-plugin'),
                ]
            ));
        }
    }

    public function registerSettings(): void
    {
        register_setting(self::PAGE_SLUG, self::OPTION_KEY, [
            'type' => 'array',
            'sanitize_callback' => [SettingsSanitizer::class, 'sanitize'],
            'default' => Settings::defaults(),
        ]);

        $connectionPage = self::PAGE_SLUG . '_connection';
        // Kein $calendarsPage mehr: der Tab „Kalender“ rendert seine Auswahl
        // selbst (siehe CalendarsTab::render()), weil die Settings-API-Tabelle
        // sie in eine Formularzelle gepresst hat, in der weder die
        // Kalenderfarbe noch die Terminzahl Platz fand. Die Feldnamen sind
        // dieselben geblieben, SettingsSanitizer::sanitizeCalendars() merkt davon nichts.
        $syncPage = self::PAGE_SLUG . '_sync';

        add_settings_section('ctp_instance', __('ChurchTools-Instanz', 'churchtools-plugin'), '__return_false', $connectionPage);
        add_settings_field('instance', __('Adresse', 'churchtools-plugin'), [$this, 'renderInstanceField'], $connectionPage, 'ctp_instance', ['label_for' => 'ctp-instance']);

        add_settings_section('ctp_api', __('API-Key & Verbindungstest', 'churchtools-plugin'), '__return_false', $connectionPage);
        add_settings_field('api_key', __('API-Key', 'churchtools-plugin'), [$this, 'renderApiKeyField'], $connectionPage, 'ctp_api', ['label_for' => 'ctp-api-key']);

        // Section-Callback statt '__return_false': er rendert genau zwischen
        // Ueberschrift und Feldtabelle - die Stelle, an der die Aktionsleiste
        // auf jedem anderen Tab auch steht (siehe renderActionBar()).
        add_settings_section('ctp_sync', __('Sync-Einstellungen', 'churchtools-plugin'), [self::class, 'renderSyncIntro'], $syncPage);
        add_settings_field('sync_interval', __('Sync-Intervall', 'churchtools-plugin'), [$this, 'renderSyncIntervalField'], $syncPage, 'ctp_sync', ['label_for' => 'ctp-sync-interval']);
        add_settings_field('sync_days_ahead', __('Sync-Zeitraum (Tage in die Zukunft)', 'churchtools-plugin'), [$this, 'renderSyncDaysAheadField'], $syncPage, 'ctp_sync', ['label_for' => 'ctp-sync-days-ahead']);
        add_settings_field('retention_days', __('Aufbewahrung nach Terminende (Tage)', 'churchtools-plugin'), [$this, 'renderRetentionField'], $syncPage, 'ctp_sync', ['label_for' => 'ctp-retention-days']);
        add_settings_field('title_service_additions', __('Dienste im Termintitel', 'churchtools-plugin'), [$this, 'renderTitleServiceAdditionsField'], $syncPage, 'ctp_sync');

        // Gilt fuer Termine *und* Gruppen (siehe uninstall.php) und stand bis
        // 2026-09-15 trotzdem unter „Events → Synchronisation". Jetzt unter
        // „Einstellungen → Updates", wo es um das Plugin als Ganzes geht.
        add_settings_section('ctp_uninstall', __('Deinstallieren', 'churchtools-plugin'), '__return_false', self::PAGE_SLUG . '_uninstall');
        add_settings_field('keep_data_on_uninstall', __('Beim Deinstallieren', 'churchtools-plugin'), [$this, 'renderKeepDataOnUninstallField'], self::PAGE_SLUG . '_uninstall', 'ctp_uninstall');

        DesignTab::registerFields();
    }

    public function renderInstanceField(): void
    {
        // Immer der ganze Host: Mit einer festen Endung hinter dem Feld sah
        // .krz.tools wie nicht vorgesehen aus. Ob dort ein ChurchTools
        // antwortet, fragt admin.js beim Verlassen des Felds ab.
        printf(
            '<span class="ctp-field-with-button">'
            . '<input type="text" id="ctp-instance" name="%1$s[instance]" value="%2$s" class="regular-text" dir="ltr" inputmode="url" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="musterkirche.church.tools" aria-describedby="ctp-instance-help" />'
            . '<span class="ctp-inline-status" id="ctp-instance-result" role="status" aria-live="polite"></span>'
            . '</span>'
            . '<p class="description" id="ctp-instance-help">%3$s</p>',
            esc_attr(self::OPTION_KEY),
            esc_attr(Settings::instanceHost((string) Settings::get()['instance'])),
            esc_html__('Aus der Adresszeile des Browsers kopieren, endet auf .church.tools oder .krz.tools.', 'churchtools-plugin')
        );
    }

    public function renderApiKeyField(): void
    {
        $fromConfig = ApiKey::isFromConfig();
        $unreadable = ApiKey::decryptionFailed();
        $hasKey = ApiKey::isConfigured() && !$unreadable;

        if ($fromConfig) {
            $placeholder = __('Aus der Serverkonfiguration (CTP_API_KEY)', 'churchtools-plugin');
            $help = esc_html__('Kommt aus wp-config.php oder der Serverumgebung.', 'churchtools-plugin');
        } else {
            $placeholder = $hasKey ? __('Hinterlegt – zum Ändern neuen Key eingeben', 'churchtools-plugin') : '';
            $help = sprintf(
                /* translators: %s: link to the guide with pictures */
                esc_html__('Login-Token eines eigenen ChurchTools-Benutzers mit wenig Rechten – %s', 'churchtools-plugin'),
                sprintf(
                    '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
                    esc_url(UpdatesTab::REPO_URL . 'blob/main/docs/EINRICHTUNG.md#1-verbindung-herstellen'),
                    esc_html__('Anleitung mit Bildern', 'churchtools-plugin')
                )
            );
        }

        // „Verbindung testen“ bleibt bewusst am Feld statt in der
        // Aktionsleiste unter der Ueberschrift: der Knopf prueft genau das,
        // was gerade in diesen beiden Feldern steht - auch ungespeichert
        // (siehe ConnectionInput::effective()). Die Rueckmeldung nutzt trotzdem
        // dasselbe .ctp-inline-status-Bauteil wie jede andere Aktion im
        // Backend.
        printf(
            '<span class="ctp-field-with-button">'
            . '<input type="password" id="ctp-api-key" name="%1$s[api_key]" value="" class="regular-text" autocomplete="new-password" placeholder="%2$s"%5$s />'
            . '<button type="button" class="button" id="ctp-test-connection">%3$s</button>'
            . '<span class="ctp-inline-status" id="ctp-test-connection-result" role="status" aria-live="polite"></span>'
            . '</span>'
            . '<ul id="ctp-connection-checks" class="ctp-connection-checks" aria-live="polite" hidden></ul>'
            . '<p class="description">%4$s</p>',
            esc_attr(self::OPTION_KEY),
            esc_attr($placeholder),
            esc_html__('Verbindung testen', 'churchtools-plugin'),
            wp_kses($help, ['a' => ['href' => [], 'target' => [], 'rel' => []]]),
            $fromConfig ? ' disabled' : ''
        );

        // Die Fehlermeldungen der anderen Seiten schicken hierher.
        if ($unreadable) {
            printf('<div class="notice notice-error inline"><p>%s</p></div>', esc_html(ApiKey::decryptionErrorMessage()));
        }
    }

    /**
     * German labels for Db\Installer::SYNC_INTERVALS — keyed by the WP-Cron
     * recurrence name the schedule is actually created with. Eine Liste fuer
     * Termine und Gruppen, wie die Auswahl selbst.
     *
     * @return array<string, string>
     */
    public static function syncIntervalLabels(): array
    {
        return [
            'hourly' => __('Stündlich', 'churchtools-plugin'),
            'twicedaily' => __('Zweimal täglich', 'churchtools-plugin'),
            'daily' => __('Täglich', 'churchtools-plugin'),
            'weekly' => __('Wöchentlich', 'churchtools-plugin'),
        ];
    }

    /**
     * Das Feld „Sync-Intervall" fuer Termine und Gruppen - dieselbe Auswahl,
     * derselbe Hinweis zu WP-Cron.
     */
    public static function renderIntervalSelect(string $name, string $current): void
    {
        echo '<select id="ctp-sync-interval" name="' . esc_attr($name) . '">';
        foreach (self::syncIntervalLabels() as $value => $label) {
            printf(
                '<option value="%1$s" %2$s>%3$s</option>',
                esc_attr($value),
                selected($current, $value, false),
                esc_html($label)
            );
        }
        echo '</select>';
        echo '<p class="description">'
            . esc_html__('Auf ruhigen Websites läuft der Abgleich seltener.', 'churchtools-plugin')
            . '</p>';
    }

    public function renderSyncIntervalField(): void
    {
        self::renderIntervalSelect(self::OPTION_KEY . '[sync_interval]', Settings::get()['sync_interval']);
    }

    public function renderSyncDaysAheadField(): void
    {
        $days = (int) Settings::get()['sync_days_ahead'];

        // Ein groesserer Wert von frueher darf das Speichern des Reiters nicht
        // im Browser blockieren; der Sanitizer begrenzt ihn dabei.
        printf(
            '<input type="number" id="ctp-sync-days-ahead" min="1" max="%4$s" name="%1$s[sync_days_ahead]" value="%2$s" class="small-text" /> %3$s',
            esc_attr(self::OPTION_KEY),
            esc_attr((string) $days),
            esc_html__('Tage', 'churchtools-plugin'),
            esc_attr((string) max(Settings::MAX_SYNC_DAYS_AHEAD, $days))
        );
    }

    public function renderRetentionField(): void
    {
        printf(
            '<input type="number" id="ctp-retention-days" min="0" name="%1$s[retention_days]" value="%2$s" class="small-text" /> %3$s',
            esc_attr(self::OPTION_KEY),
            esc_attr((string) Settings::get()['retention_days']),
            esc_html__('Tage', 'churchtools-plugin')
        );
        echo '<p class="description">'
            . esc_html__('0 löscht Termine direkt nach ihrem Ende.', 'churchtools-plugin')
            . '</p>';
    }

    /**
     * Hidden field before the checkbox, wie bei renderKeepDataOnUninstallField().
     */
    public function renderTitleServiceAdditionsField(): void
    {
        printf('<input type="hidden" name="%1$s[title_service_additions]" value="0" />', esc_attr(self::OPTION_KEY));
        printf(
            '<label><input type="checkbox" name="%1$s[title_service_additions]" value="1" %2$s /> %3$s</label>',
            esc_attr(self::OPTION_KEY),
            checked(!empty(Settings::get()['title_service_additions']), true, false),
            esc_html__('Ergänzungen aus dem Dienstplan an den Termintitel hängen, wie im ChurchTools-Kalender', 'churchtools-plugin')
        );
        echo '<p class="description">'
            . esc_html__('Namen aus dem Dienstplan werden damit öffentlich, auch in ChurchTools verborgene.', 'churchtools-plugin')
            . '</p>';
    }

    /**
     * Hidden field before the checkbox so an unchecked box still posts
     * "0" — otherwise SettingsSanitizer::sanitize()'s array_key_exists() check would
     * see the key as entirely absent and keep the previous (possibly
     * checked) value instead of actually unchecking it.
     */
    public function renderKeepDataOnUninstallField(): void
    {
        printf('<input type="hidden" name="%1$s[keep_data_on_uninstall]" value="0" />', esc_attr(self::OPTION_KEY));
        printf(
            '<label><input type="checkbox" name="%1$s[keep_data_on_uninstall]" value="1" %2$s /> %3$s</label>',
            esc_attr(self::OPTION_KEY),
            checked(!empty(Settings::get()['keep_data_on_uninstall']), true, false),
            esc_html__('Termine, Gruppen, importierte Bilder und Einstellungen beim Deinstallieren behalten', 'churchtools-plugin')
        );
        echo '<p class="description">'
            . esc_html__('Gilt nur beim Löschen des Plugins.', 'churchtools-plugin')
            . '</p>';
    }

    /**
     * Kopf des Sync-Tabs: dieselbe Aktionsleiste wie auf der Uebersicht und im
     * Tab „Kalender“.
     *
     * „Jetzt synchronisieren“ gab es bisher nur auf der Uebersicht. Wer hier
     * gerade Intervall oder Zeitraum geaendert hat, will das Ergebnis sofort
     * sehen und musste dafuer den Tab wechseln.
     */
    public static function renderSyncIntro(): void
    {
        self::renderSyncHead(
            'ctp-run-sync',
            SyncHealthNotice::eventProblem(),
            SyncEngine::getImageWarning(),
            'events'
        );
    }

    /**
     * Der Kopf beider Reiter „Synchronisation", fuer Termine und Gruppen
     * gleich: Knopf, dann was am Abgleich gerade nicht stimmt (Fehler,
     * fehlender Zeitplan, ueberfaellig - dieselbe Auskunft wie der Hinweis
     * auf den uebrigen Backend-Seiten), dann die Bild-Warnung.
     *
     * @param array{type: string, message: string}|null            $problem
     * @param array{time: string, count: int, reasons: string}|null $imageWarning
     * @param 'events'|'groups'|'posts'                            $subject
     */
    public static function renderSyncHead(string $buttonId, ?array $problem, ?array $imageWarning, string $subject): void
    {
        // Den Hauptknopf stellt die Speicherleiste.
        self::renderActionBar($buttonId, __('Jetzt synchronisieren', 'churchtools-plugin'), '', false);

        if ($problem !== null) {
            printf(
                '<div class="notice notice-%1$s inline"><p>%2$s</p></div>',
                esc_attr($problem['type']),
                esc_html($problem['message'])
            );
        }

        self::renderImageWarning($imageWarning, $subject);
    }

    /**
     * Reference panel for the design tab: the design settings above (element
     * order, corner style) apply to every [ctp_events] shortcode automatically,
     * so this is a natural place to also show how to actually place one. The
     * first example uses a real, currently-enabled calendar when one exists
     * (same idea as the live example already shown at the bottom of the
     * Kalender tab) instead of a made-up placeholder name.
     */
    /** Zeichnungen fuer das Icon-Feld der Kacheln: Strich in `currentColor` auf 20x20. */
    private const TILE_ICONS = [
        'door' => '<path d="M3 17.5h14M5.5 17.5v-15h9v15"/><path d="M11.75 10h.5" stroke-linecap="round"/>',
        'tag' => '<path d="M3 3.5h6.5l7.5 7.5-6 6-8-8z" stroke-linejoin="round"/><path d="M6.75 7h.5" stroke-linecap="round"/>',
        'calendar' => '<path d="M3.5 4.5h13v12.5h-13zM3.5 8.5h13M7 2.5v4M13 2.5v4"/>',
        'home' => '<path d="M2.5 9.5l7.5-6.5 7.5 6.5M4.5 8v9h11v-9M8.5 17v-4.5h3v4.5"/>',
    ];

    /**
     * Das Icon rechts in einer Kachel oder Karte. Nur Zierde, deshalb
     * `aria-hidden`; die Bedeutung traegt der Name daneben.
     *
     * @param string $icon  Schluessel aus TILE_ICONS.
     * @param string $class Zusaetzliche Klassen, etwa fuer eine eigene Farbe.
     * @param string $color CSS-Farbe; leer, wenn die Klasse oder nichts sie bestimmt.
     */
    public static function renderTileIcon(string $icon, string $class = '', string $color = ''): void
    {
        $style = $color === '' ? '' : '--ctp-icon-color: ' . $color;
        ?>
        <span class="ctp-tile__icon<?php echo $class === '' ? '' : ' ' . esc_attr($class); ?>" style="<?php echo esc_attr($style); ?>" aria-hidden="true">
            <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5" focusable="false"><?php echo self::TILE_ICONS[$icon] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- feste Zeichnungen aus der Konstante, keine Eingaben. ?></svg>
        </span>
        <?php
    }

    /**
     * Vorlesename fuer einen Knopf, der je Zeile wiederkehrt: „Kopieren:
     * Gottesdienst“. Der sichtbare Text bleibt vorn, sonst findet ihn die
     * Sprachsteuerung nicht.
     */
    public static function namedAction(string $action, string $subject): string
    {
        if (trim($subject) === '') {
            return $action;
        }

        /* translators: 1: text of a button, 2: what it applies to, e.g. a calendar name */
        return sprintf(__('%1$s: %2$s', 'churchtools-plugin'), $action, $subject);
    }

    /**
     * Die Leiste am Fuss jedes Einstellungsformulars. Sie klebt am unteren
     * Fensterrand,
     * und das ist der ganze Zweck: Der Speichern-Knopf stand unter allem
     * anderen. Im Design-Tab war das am deutlichsten — wer oben zwischen den
     * vier Vorlagen wechselte, sah ihn nicht, und die Vorschauen daneben
     * schalten sofort um; es sah also aus, als waere schon gespeichert. Auf
     * den uebrigen Tabs ist derselbe Knopf dieselbe Sucherei, nur ohne die
     * Verwechslung obendrauf.
     *
     * Der Zustand daneben ist keine Verzierung, sondern die Antwort auf genau
     * diese Verwechslung: „Nicht gespeicherte Aenderungen", sobald ein Feld
     * angefasst wurde (assets/js/admin-design.js setzt die Klasse).
     */
    public static function renderSaveBar(): void
    {
        ?>
        <div class="ctp-save-bar">
            <p class="ctp-save-bar__state" role="status">
                <span class="ctp-save-bar__saved"><?php esc_html_e('Keine offenen Änderungen', 'churchtools-plugin'); ?></span>
                <span class="ctp-save-bar__dirty"><?php esc_html_e('Nicht gespeicherte Änderungen', 'churchtools-plugin'); ?></span>
            </p>
            <?php submit_button(__('Änderungen speichern', 'churchtools-plugin'), 'primary', 'submit', false); ?>
        </div>
        <?php
    }

    /**
     * Die Zahlen, aus denen jede Statuszeile im Backend gebaut wird - einmal
     * an einer Stelle berechnet, damit „Letzte Synchronisation“ auf der
     * Uebersicht, im Tab „Verbindung“ und im Tab „Synchronisation“ nicht drei
     * verschiedene Antworten geben kann. Vorher stand dieselbe Rechnung nur in
     * OverviewTab::render(), und jeder weitere Tab haette sie kopieren
     * muessen.
     *
     * @return array<string, mixed>
     */
    public static function statusFacts(): array
    {
        $settings = Settings::get();
        $calendars = $settings['calendars'];
        $enabled = array_filter($calendars, static fn (array $calendar): bool => !empty($calendar['enabled']));
        $lastSync = (string) get_option('ctp_last_sync', '');
        $nextSync = wp_next_scheduled('ctp_run_sync');
        $dateFormat = get_option('date_format') . ' ' . get_option('time_format');

        $apiKey = ApiKey::current();

        return [
            'settings' => $settings,
            'calendars' => $calendars,
            'calendar_count' => count($calendars),
            'enabled_count' => count($enabled),
            'configured' => $settings['instance'] !== '' && $apiKey !== '',
            // Hinterlegt, aber nicht mehr lesbar - der Befund nach einer
            // AUTH_KEY-Rotation (siehe apiKeyDecryptionFailed()). Hier aus dem
            // bereits entschluesselten Wert abgeleitet, statt ein zweites Mal
            // durch Security\Crypto::decrypt() zu gehen.
            'api_key_broken' => ApiKey::decryptionFailed(),
            'last_sync' => $lastSync,
            'last_sync_label' => $lastSync !== ''
                ? (string) mysql2date($dateFormat, $lastSync)
                : __('noch nie', 'churchtools-plugin'),
            // wp_date(), nicht mysql2date(): wp_next_scheduled() liefert einen
            // UTC-Zeitstempel, und wp_date() ist die Funktion, die so einen
            // Zeitstempel in der Zeitzone der Seite ausgibt.
            'next_sync_label' => $nextSync !== false
                ? (string) wp_date($dateFormat, $nextSync)
                : __('nicht geplant', 'churchtools-plugin'),
            'next_sync_scheduled' => $nextSync !== false,
            'date_format' => $dateFormat,
        ];
    }

    /**
     * Die eine Statuszeile, die auf jedem Tab gleich aussieht.
     *
     * Vorher gab es dieses Kachelraster zweimal wortgleich im Quelltext (Tab
     * „Uebersicht“ und Tab „Events“) und auf allen uebrigen Tabs gar nicht -
     * wer im Tab „Kalender“ oder „Synchronisation“ wissen wollte, wann zuletzt
     * etwas importiert wurde, musste dafuer den Tab wechseln. Jetzt baut jeder
     * Tab, an dem Daten aus ChurchTools hereinkommen, seine Zeile aus derselben
     * Funktion, und sie steht ueberall an derselben Stelle: direkt unter der
     * Tab-Navigation, ueber dem eigentlichen Inhalt.
     *
     * Die Breite ist die der Panels darunter, damit alles auf derselben
     * rechten Kante endet. Bis 1.6.0 gab es dafuer einen $wide-Schalter, weil
     * Formulartabs 960px breit waren und der Rest 1400px; seit es nur noch
     * eine Panelbreite gibt, ist der Schalter entfallen.
     *
     * `swatch` ersetzt bei Bedarf das Dashicon durch einen Farbpunkt; die
     * Akzentfarbe im Tab „Design“ ist als Hex-Code allein nicht ablesbar.
     *
     * @param array<int, array{icon: string, value: string, label: string, tone?: string}> $cards
     */
    public static function renderStatStrip(array $cards): void
    {
        if ($cards === []) {
            return;
        }
        ?>
        <div class="ctp-status-strip">
            <div class="ctp-stat-grid">
                <?php foreach ($cards as $card) : ?>
                    <?php $tone = $card['tone'] ?? ''; ?>
                    <div class="ctp-stat-card<?php echo $tone !== '' ? ' ctp-stat-card--' . esc_attr($tone) : ''; ?>">
                        <span class="dashicons dashicons-<?php echo esc_attr($card['icon']); ?>" aria-hidden="true"></span>
                        <span class="ctp-stat-card__value"><?php echo esc_html($card['value']); ?></span>
                        <span class="ctp-stat-card__label"><?php echo esc_html($card['label']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Statuszeile fuer den Tab, auf dem sie gerade gebraucht wird. Ein Schalter
     * statt fuenf Aufrufstellen, damit renderPage() nicht fuer jeden Tab eine
     * eigene Zeile Sonderbehandlung bekommt und ein neuer Tab hier automatisch
     * mitgedacht wird.
     */
    private static function renderTabStatus(string $tab): void
    {
        $facts = self::statusFacts();
        $settings = $facts['settings'];

        switch ($tab) {
            case 'status':
                self::renderStatStrip(self::statusCardsOverview($facts));

                return;
            case 'sync':
                self::renderStatStrip([
                    [
                        'icon' => 'update',
                        'value' => $facts['last_sync_label'],
                        'label' => __('Letzte Synchronisation', 'churchtools-plugin'),
                        'tone' => self::lastSyncTone(SyncEngine::getLastError() !== null, $facts['last_sync']),
                    ],
                    [
                        'icon' => 'clock',
                        'value' => $facts['next_sync_label'],
                        'label' => sprintf(
                            /* translators: %s: configured sync recurrence, e.g. "Stündlich" */
                            __('Nächste Synchronisation (%s)', 'churchtools-plugin'),
                            self::syncIntervalLabels()[$settings['sync_interval']] ?? $settings['sync_interval']
                        ),
                        'tone' => $facts['next_sync_scheduled'] ? '' : 'error',
                    ],
                    [
                        'icon' => 'list-view',
                        'value' => (string) (new EventRepository())->count(),
                        'label' => __('Gespeicherte Termine', 'churchtools-plugin'),
                    ],
                    [
                        'icon' => 'calendar-alt',
                        'value' => self::dayCountLabel((int) $settings['sync_days_ahead']),
                        'label' => __('Sync-Zeitraum', 'churchtools-plugin'),
                    ],
                    [
                        'icon' => 'backup',
                        'value' => (int) $settings['retention_days'] === 0
                            ? __('sofort löschen', 'churchtools-plugin')
                            : self::dayCountLabel((int) $settings['retention_days']),
                        'label' => __('Aufbewahrung nach Terminende', 'churchtools-plugin'),
                    ],
                ]);

                return;
            case 'group_list':
                self::renderStatStrip(GroupsTab::listCards());

                return;
            case 'group_sync':
                self::renderStatStrip(GroupsTab::syncCards());

                return;
            case 'post_list':
                self::renderStatStrip(PostsTab::listCards());

                return;
            case 'post_sync':
                self::renderStatStrip(PostsTab::syncCards());

                return;
        }
    }

    /**
     * Die Kacheln der Uebersicht: was fuer Termine *und* Gruppen gilt, dazu
     * je eine Zahl fuer beide. Bis 2026-09-15 standen hier Kalender, letzter
     * und naechster Sync - also nur die Termine, waehrend das Panel „Gruppen"
     * darunter dieselben Angaben als Tabelle trug. Jetzt tragen beide Panels
     * ihre Sync-Angaben in derselben Tabelle (siehe overviewRows()).
     *
     * @param array<string, mixed> $facts
     *
     * @return array<int, array{icon: string, value: string, label: string, tone?: string}>
     */
    private static function statusCardsOverview(array $facts): array
    {
        $settings = $facts['settings'];

        $cards = [
            [
                'icon' => 'admin-links',
                'value' => $settings['instance'] !== '' ? $settings['instance'] : '—',
                'label' => __('Instanz', 'churchtools-plugin'),
                'tone' => $facts['configured'] ? 'ok' : 'warn',
            ],
            self::apiKeyCard($facts),
            [
                'icon' => 'calendar-alt',
                'value' => (string) (new EventRepository())->count(),
                'label' => __('Gespeicherte Termine', 'churchtools-plugin'),
            ],
        ];

        // Ohne aktive Homepage keine Gruppen-Kachel: Die meisten
        // Installationen zeigen keine Gruppen, eine dauerhafte 0 waere Rauschen.
        if (GroupSettings::enabledHomepages() !== []) {
            $cards[] = [
                'icon' => 'groups',
                'value' => (string) GroupsTab::storedGroupCount(),
                'label' => __('Gespeicherte Gruppen', 'churchtools-plugin'),
            ];
        }

        // Dieselbe Regel fuer Beitraege: nur, wenn der Abgleich an ist.
        if (PostSettings::isEnabled()) {
            $cards[] = [
                'icon' => 'megaphone',
                'value' => (string) PostsTab::storedPostCount(),
                'label' => __('Gespeicherte Beiträge', 'churchtools-plugin'),
            ];
        }

        return $cards;
    }

    /**
     * Die Kachel „API-Key" auf der Uebersicht.
     *
     * @param array<string, mixed> $facts
     *
     * @return array{icon: string, value: string, label: string, tone: string}
     */
    private static function apiKeyCard(array $facts): array
    {
        return [
            'icon' => 'lock',
            'value' => $facts['api_key_broken']
                ? __('nicht lesbar', 'churchtools-plugin')
                : (ApiKey::isFromConfig()
                    ? __('aus Konfiguration', 'churchtools-plugin')
                    : (ApiKey::isConfigured()
                        ? __('hinterlegt', 'churchtools-plugin')
                        : __('fehlt', 'churchtools-plugin'))),
            'label' => __('API-Key', 'churchtools-plugin'),
            'tone' => $facts['api_key_broken']
                ? 'error'
                : (ApiKey::isConfigured() ? 'ok' : 'warn'),
        ];
    }

    /**
     * Die Zeilen der Tabelle in einem Panel der Uebersicht, fuer Termine und
     * Gruppen in derselben Reihenfolge: Auswahl, Bestand, letzter und
     * naechster Lauf.
     *
     * @param array<int, array{label: string, value: string}> $rows
     */
    public static function renderOverviewRows(array $rows): void
    {
        ?>
        <table class="widefat striped ctp-keyvalue-table">
            <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <th><?php echo esc_html($row['label']); ?></th>
                        <td><?php echo esc_html($row['value']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Die Linkzeile unter einem Panel der Uebersicht - fuer Termine und
     * Gruppen dieselben Ziele in derselben Reihenfolge.
     *
     * @param array<int, array{url: string, icon: string, label: string}> $links
     */
    public static function renderQuicklinks(array $links): void
    {
        ?>
        <p class="ctp-quicklinks">
            <?php foreach ($links as $link) : ?>
                <a href="<?php echo esc_url($link['url']); ?>">
                    <span class="dashicons dashicons-<?php echo esc_attr($link['icon']); ?>" aria-hidden="true"></span>
                    <?php echo esc_html($link['label']); ?>
                </a>
            <?php endforeach; ?>
        </p>
        <?php
    }

    /**
     * Die Farbe der Kachel „Letzte Synchronisation" - fuer Termine und Gruppen
     * nach derselben Regel: rot nach einem Fehler, gruen nach einem Erfolg,
     * neutral, solange noch nie etwas lief.
     */
    public static function lastSyncTone(bool $failed, string $lastSync): string
    {
        if ($failed) {
            return 'error';
        }

        return $lastSync !== '' ? 'ok' : '';
    }

    /**
     * „1 Tag“ statt „1 Tage“, ohne die Plural-Funktion von WordPress.
     * Der Grund ist historisch: Das fruehere Skript fuer die .pot kannte keine
     * Plurale. Seit bin/make-pot.sh WP-CLI nutzt, gilt das nicht mehr, neuer
     * Code darf sie verwenden. Deutsch braucht genau diese eine
     * Unterscheidung, also kostet der Verzicht hier nichts.
     */
    private static function dayCountLabel(int $days): string
    {
        if ($days === 1) {
            return __('1 Tag', 'churchtools-plugin');
        }

        return sprintf(
            /* translators: %d: number of days */
            __('%d Tage', 'churchtools-plugin'),
            $days
        );
    }

    /**
     * Aktionsleiste unter einer Panel-Ueberschrift: genau ein Knopf plus die
     * Statuszeile, in der seine AJAX-Antwort landet.
     *
     * Vorher stand jeder dieser Knoepfe woanders - „Jetzt synchronisieren“ ganz
     * unten im Panel der Uebersicht, „Kalender laden“ oben in einer
     * Formularzelle, und die Rueckmeldung war jedes Mal ein nackter
     * <span> ohne erkennbaren Erfolgs- oder Fehlerzustand. Jetzt sitzt die
     * Leiste ueberall an derselben Stelle (direkt unter der Ueberschrift, ueber
     * dem Inhalt, den sie veraendert) und die Rueckmeldung ist ueberall
     * dasselbe Bauteil (.ctp-inline-status, siehe ctpSetStatus() in
     * renderPage()).
     *
     * Je Seite gibt es einen Hauptknopf. Wo die Speicherleiste ihn stellt,
     * bekommt der Knopf hier `$primary = false`.
     */
    public static function renderActionBar(string $buttonId, string $label, string $hint = '', bool $primary = true, string $icon = ''): void
    {
        ?>
        <div class="ctp-toolbar">
            <button type="button" class="button<?php echo $primary ? ' button-primary' : ''; ?>" id="<?php echo esc_attr($buttonId); ?>">
                <?php if ($icon !== '') : ?>
                    <span class="dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span>
                <?php endif; ?>
                <?php echo esc_html($label); ?>
            </button>
            <span class="ctp-inline-status" id="<?php echo esc_attr($buttonId); ?>-result" role="status" aria-live="polite"></span>
            <?php if ($hint !== '') : ?>
                <span class="ctp-toolbar__hint"><?php echo esc_html($hint); ?></span>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Der Hinweis auf Bilder, die der letzte Lauf nicht uebernehmen konnte -
     * fuer Termine und Gruppen dieselbe Form, gezeigt auf der Uebersicht und
     * dort, wo der jeweilige Knopf „synchronisieren" steht.
     *
     * Gelb und nicht rot, und neben dem Sync-Fehler statt an seiner Stelle:
     * Der Lauf selbst ist gelungen (siehe Sync\ImageImportFailures). Bis
     * 1.32.1 blieb ein gescheiterter Import ganz still, und ein 401 beim
     * Bilddownload fiel zwei Wochen lang niemandem auf.
     *
     * Zahl-neutral formuliert, damit es ohne Plural-Funktion geht.
     *
     * @param array{time: string, count: int, reasons: string}|null $warning
     * @param 'events'|'groups'|'posts'                            $subject
     */
    public static function renderImageWarning(?array $warning, string $subject): void
    {
        if ($warning === null) {
            return;
        }

        if ($subject === 'groups') {
            /* translators: 1: date/time of the group sync, 2: number of groups whose image failed, 3: reasons with counts */
            $format = __('Beim letzten Gruppen-Sync (%1$s) fehlten Bilder – betroffene Gruppen: %2$d, Grund: %3$s. Der nächste Sync versucht es erneut.', 'churchtools-plugin');
        } elseif ($subject === 'posts') {
            /* translators: 1: date/time of the post sync, 2: number of post images that failed, 3: reasons with counts */
            $format = __('Beim letzten Beitrags-Sync (%1$s) fehlten Bilder – betroffene Bilder: %2$d, Grund: %3$s. Der nächste Sync versucht es erneut.', 'churchtools-plugin');
        } else {
            /* translators: 1: date/time of the sync, 2: number of series whose image failed, 3: reasons with counts */
            $format = __('Beim letzten Sync (%1$s) fehlten Terminbilder – betroffene Serien: %2$d, Grund: %3$s. Der nächste Sync versucht es erneut.', 'churchtools-plugin');
        }
        ?>
        <div class="notice notice-warning inline">
            <p>
                <?php
                echo esc_html(sprintf(
                    $format,
                    mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $warning['time']),
                    $warning['count'],
                    wp_html_excerpt($warning['reasons'], 600, '…')
                ));
                ?>
            </p>
        </div>
        <?php
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $tab = self::currentTab();
        ?>
        <div class="wrap ctp-admin">
            <?php
            $area = self::currentArea();
            ?>
            <h1 class="ctp-admin-title"><?php echo esc_html(self::areas()[$area]); ?></h1>
            <?php // Ohne diese Marke schiebt wp-admin Meldungen hinter das h1, also in die Kopfzeile. ?>
            <hr class="wp-header-end">
            <?php
            // Nur die eigenen: options.php meldet „Gespeichert" unter „general".
            settings_errors(self::OPTION_KEY);
            ?>
            <?php
            /*
             * Die Reiter sind eine graue Umschaltleiste ohne Linien, der offene
             * als weisse Flaeche (siehe .ctp-tabs in admin.css). Die
             * `button`-Klassen tragen Fokus und Auszeichnung des offenen
             * Reiters.
             *
             * `aria-current` sagt, welcher Bereich offen ist - vorher stand das
             * nur in einer Farbe, die ein Screenreader nicht sieht. Dieselbe
             * Auszeichnung tragen die Unter-Reiter des Design-Tabs.
             *
             * Seit 2026-09-14 nur die Reiter des Bereichs, in dem man steht -
             * die Bereiche selbst stehen links im WordPress-Menue (siehe
             * areas()). Ein Bereich mit einem einzigen Reiter bekommt keine
             * Reihe: ein Knopf, der nur auf die Seite zeigt, auf der man ist,
             * waere keine Navigation.
             */
            $areaTabs = self::AREA_TABS[self::currentArea()];
            $tabLabels = self::tabs();
            ?>
            <?php if (count($areaTabs) > 1) : ?>
            <nav class="ctp-tabnav" aria-label="<?php esc_attr_e('Bereiche', 'churchtools-plugin'); ?>">
                <div class="ctp-tabs">
                    <?php foreach ($areaTabs as $tabSlug) : ?>
                        <a href="<?php echo esc_url(self::tabUrl($tabSlug)); ?>"
                            class="button <?php echo $tab === $tabSlug ? 'button-primary' : ''; ?>"
                            <?php echo $tab === $tabSlug ? 'aria-current="page"' : ''; ?>>
                            <?php echo esc_html($tabLabels[$tabSlug]); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </nav>
            <?php endif; ?>

            <?php
            /*
             * Die Statuszeile steht auf jedem Tab, an dem Daten aus ChurchTools
             * hereinkommen, an genau derselben Stelle: zwischen Tab-Navigation
             * und Inhalt. renderTabStatus() entscheidet, welche Kacheln der
             * jeweilige Tab braucht.
             *
             * Der Tab „Events“ ist ausgenommen, weil er seine Zeile aus den
             * Zahlen baut, die er fuer die Tabelle ohnehin schon geladen hat
             * (siehe EventsTab::render()) - und der Detailblick auf einen
             * einzelnen Termin bekommt gar keine: dort geht es um eine Zeile,
             * nicht um den Bestand.
             */
            if ($tab !== 'events') {
                self::renderTabStatus($tab);
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation (which event to display), not a state change; same pattern as currentTab()'s $_GET['tab'] read above.
            $eventId = isset($_GET['event_id']) ? absint($_GET['event_id']) : 0;
            ?>

            <?php
            // Seiten ohne Formular: derselbe Rahmen wie auf den Einstellungsseiten. Die
            // Uebersicht setzt ihn selbst, weil ihr Hinweis davor steht.
            $framed = in_array($tab, ['embed', 'group_list', 'group_embed', 'post_list', 'post_embed', 'log'], true);
            ?>
            <?php if ($framed) : ?>
                <div class="ctp-frame">
            <?php endif; ?>

            <?php if ($tab === 'status') : ?>
                <?php OverviewTab::render(); ?>
            <?php elseif ($tab === 'embed') : ?>
                <?php EmbedTab::render(); ?>
            <?php elseif ($tab === 'events') : ?>
                <?php
                if ($eventId > 0) {
                    EventsTab::renderEventDetail($eventId);
                } else {
                    EventsTab::render();
                }
                ?>
            <?php elseif ($tab === 'calendars') : ?>
                <?php CalendarsTab::render(); ?>
            <?php elseif ($tab === 'tags') : ?>
                <?php TagsTab::render(); ?>
            <?php elseif ($tab === 'rooms') : ?>
                <?php RoomsTab::render(); ?>
            <?php elseif ($tab === 'group_list') : ?>
                <?php GroupsTab::renderList(); ?>
            <?php elseif ($tab === 'groups') : ?>
                <?php GroupsTab::render(); ?>
            <?php elseif ($tab === 'group_sync') : ?>
                <?php GroupsTab::renderSync(); ?>
            <?php elseif ($tab === 'group_pages') : ?>
                <?php GroupsTab::renderPages(); ?>
            <?php elseif ($tab === 'group_embed') : ?>
                <?php GroupsTab::renderEmbed(); ?>
            <?php elseif ($tab === 'post_list') : ?>
                <?php PostsTab::renderList(); ?>
            <?php elseif ($tab === 'post_sync') : ?>
                <?php PostsTab::renderSync(); ?>
            <?php elseif ($tab === 'post_pages') : ?>
                <?php PostsTab::renderPages(); ?>
            <?php elseif ($tab === 'post_embed') : ?>
                <?php PostsTab::renderEmbed(); ?>
            <?php elseif ($tab === 'updates') : ?>
                <?php UpdatesTab::render(); ?>
            <?php elseif ($tab === 'log') : ?>
                <?php LogTab::render(); ?>
            <?php elseif ($tab === 'design') : ?>
                <?php DesignTab::render(); ?>
            <?php else : ?>
                <form method="post" action="options.php" class="ctp-settings-form">
                    <?php // „Verbindung": zwei Themen nebeneinander, „Synchronisation": Felder in zwei Spalten. ?>
                    <div class="ctp-frame">
                        <div class="ctp-panel <?php echo $tab === 'connection' ? 'ctp-panel--pair' : 'ctp-panel--columns'; ?>">
                            <?php
                            settings_fields(self::PAGE_SLUG);
                            do_settings_sections(self::PAGE_SLUG . '_' . $tab);
                            ?>
                        </div>
                    </div>
                    <?php $this->renderSaveBar(); ?>
                </form>
            <?php endif; ?>
            <?php if ($framed) : ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}

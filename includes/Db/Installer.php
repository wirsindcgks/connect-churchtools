<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Db;

use ChurchToolsPlugin\Frontend\EventQueryCache;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Log;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Settings;

final class Installer
{
    public const DB_VERSION = '1.16.0';

    /**
     * The recurrences the "Sync-Intervall" select offers — kept here
     * rather than in SettingsPage because this class is what actually hands
     * them to wp_schedule_event(); the select's own whitelist in
     * SettingsSanitizer::sanitize() validates against this same list.
     *
     * Termine und Gruppen bieten dieselbe Auswahl (Nutzerentscheidung
     * 2026-09-15: „Das Plugin soll sich egal ob Events oder Gruppen gleich
     * verhalten"). „Woechentlich" kam mit den Gruppen und gilt seitdem auch
     * fuer Termine; `weekly` bringt WordPress seit 5.4 selbst mit.
     */
    public const SYNC_INTERVALS = ['hourly', 'twicedaily', 'daily', 'weekly'];

    public static function registerHooks(): void
    {
        // The Sync tab's interval select only writes an option — WP-Cron keeps
        // running on whatever recurrence the event was originally scheduled
        // with until something actually reschedules it. Without this the
        // select silently did nothing at all (every install stayed on the
        // "hourly" activate() picked), which is exactly the kind of setting
        // that looks like it works.
        add_action('update_option_ctp_settings', [self::class, 'onSettingsUpdated'], 10, 2);

        // Die Gruppen haben eine eigene Option und damit einen eigenen Haken.
        // Dazu add_option_: Beim allerersten Speichern des Reiters gibt es die
        // Option noch nicht, update_option() reicht dann an add_option() weiter,
        // und update_option_{name} feuert gar nicht - der erste Haken an einer
        // Homepage bliebe bis zum naechsten Admin-Seitenaufruf ohne Zeitplan
        // und ohne sofortigen Lauf.
        add_action('update_option_' . GroupSettings::OPTION_KEY, [self::class, 'onGroupSettingsUpdated'], 10, 2);
        add_action('add_option_' . GroupSettings::OPTION_KEY, [self::class, 'onGroupSettingsAdded'], 10, 2);

        // Die Beitraege ebenso, aus demselben Grund.
        add_action('update_option_' . PostSettings::OPTION_KEY, [self::class, 'onPostSettingsUpdated'], 10, 2);
        add_action('add_option_' . PostSettings::OPTION_KEY, [self::class, 'onPostSettingsAdded'], 10, 2);

        // Self-heal on any admin page load: a cron event can go missing
        // entirely (a plugin that flushes the cron array, a partially restored
        // DB backup, a migration between hosts), and a sync that silently
        // never runs again is the worst failure mode this plugin has.
        // Admin-only so a frontend request never pays for it.
        add_action('admin_init', [self::class, 'ensureSchedules']);
    }

    public static function activate(): void
    {
        self::createTables();
        update_option('ctp_db_version', self::DB_VERSION);
        self::ensureSchedules();
    }

    /**
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public static function onSettingsUpdated($oldValue, $newValue): void
    {
        $previous = is_array($oldValue) ? ($oldValue['sync_interval'] ?? null) : null;
        $current = is_array($newValue) ? ($newValue['sync_interval'] ?? null) : null;

        if ($previous !== $current) {
            self::ensureSchedules();
        }

        $serviceTitlesChanged = self::serviceTitlesChanged($oldValue, $newValue);

        if (
            self::calendarSelectionChanged($oldValue, $newValue)
            || self::roomSettingsChanged($oldValue, $newValue)
            || $serviceTitlesChanged
        ) {
            self::scheduleImmediateSync();
        }

        // Ausgeschaltet: Die Namen sollen nicht bis zum naechsten Lauf im
        // Titel stehen bleiben.
        if ($serviceTitlesChanged && !self::serviceTitlesEnabled($newValue)) {
            (new EventRepository())->resetTitlesToBase();
            EventQueryCache::flush();
        }
    }

    /**
     * Ob andere Kalender angehakt sind als vorher. Ein neu gewaehlter hat bis
     * zum naechsten Lauf keine Termine, und die eines abgewaehlten blieben so
     * lange in der Datenbank. Nur die Haken, aus demselben Grund wie bei
     * roomSettingsChanged().
     *
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public static function calendarSelectionChanged($oldValue, $newValue): bool
    {
        return self::enabledIds($oldValue, 'calendars') !== self::enabledIds($newValue, 'calendars');
    }

    /**
     * @param mixed $settings
     *
     * @return int[]
     */
    private static function enabledIds($settings, string $list): array
    {
        $enabled = [];

        foreach ((is_array($settings) ? ($settings[$list] ?? []) : []) as $id => $entry) {
            if (!empty($entry['enabled'])) {
                $enabled[] = (int) $id;
            }
        }

        sort($enabled);

        return $enabled;
    }

    /**
     * Der Titel steht nach dem Sync als Wert in der Termintabelle (siehe
     * Sync\ServiceTitles) - eine geaenderte Einstellung braucht deshalb einen
     * Lauf, wie bei den Raeumen.
     *
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public static function serviceTitlesChanged($oldValue, $newValue): bool
    {
        return self::serviceTitlesEnabled($oldValue) !== self::serviceTitlesEnabled($newValue);
    }

    /**
     * @param mixed $settings
     */
    private static function serviceTitlesEnabled($settings): bool
    {
        return is_array($settings) && !empty($settings['title_service_additions']);
    }

    /**
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public static function onGroupSettingsUpdated($oldValue, $newValue): void
    {
        $change = self::groupSettingsChange($oldValue, $newValue);

        if ($change['reschedule']) {
            self::ensureSchedules();
        }

        // Nicht erst der Lauf: Er kann ausfallen, und die Treffpunkte privater
        // Hauskreise laegen dann weiter in der Datenbank.
        if (!is_array($newValue) || empty($newValue['show_places'])) {
            GroupSync::forgetPlaces();
        }

        // Ein Lauf gleich nach dem Speichern, aus demselben Grund wie bei den
        // Raeumen: Beim Standardintervall „taeglich" saehe man einen neuen
        // Haken sonst erst am naechsten Tag. Auch beim Abwaehlen - dann raeumt
        // der Lauf die Gruppen und ihre Bilder ab.
        //
        // Wurde eben neu geplant, legt WordPress diesen Einzeltermin gar nicht
        // erst an: wp_schedule_single_event() verweigert einen zweiten Termin
        // desselben Hooks innerhalb von zehn Minuten, und scheduleIfNeeded()
        // setzt den ersten wiederkehrenden Lauf auf eine Minute. Der laeuft
        // dann eben als der sofortige - am 2026-09-14 in der Testumgebung so
        // beobachtet, mit demselben Ergebnis.
        if ($change['sync_now']) {
            wp_schedule_single_event(time() + 10, GroupSync::HOOK);
        }
    }

    /**
     * @param mixed $value
     */
    public static function onGroupSettingsAdded(string $option, $value): void
    {
        self::onGroupSettingsUpdated(null, $value);
    }

    /**
     * Wie onGroupSettingsUpdated(): neu planen, wenn sich Schalter oder
     * Intervall aendern, sofort laufen, wenn sich der Schalter aendert - beim
     * Einschalten holt der Lauf die Beitraege, beim Ausschalten raeumt er sie
     * samt Bildern ab. Ebenso sofort bei geaenderter Anzahl, solange der
     * Abgleich an ist.
     *
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public static function onPostSettingsUpdated($oldValue, $newValue): void
    {
        $change = self::postSettingsChange($oldValue, $newValue);

        if ($change['reschedule']) {
            self::ensureSchedules();
        }

        if ($change['sync_now']) {
            wp_schedule_single_event(time() + 10, PostSync::HOOK);
        }
    }

    /**
     * @param mixed $value
     */
    public static function onPostSettingsAdded(string $option, $value): void
    {
        self::onPostSettingsUpdated(null, $value);
    }

    /**
     * @param mixed $oldValue
     * @param mixed $newValue
     *
     * @return array{reschedule: bool, sync_now: bool}
     */
    public static function postSettingsChange($oldValue, $newValue): array
    {
        $enabled = static fn ($settings): bool => is_array($settings) && !empty($settings['enabled']);
        $interval = static fn ($settings): string => is_array($settings) ? (string) ($settings['sync_interval'] ?? '') : '';

        // Ein fehlender Schluessel (gespeichert vor 2.11) heisst Standard.
        $maxPosts = static fn ($settings): int => is_array($settings) ? (int) ($settings['max_posts'] ?? PostSync::MAX_POSTS) : PostSync::MAX_POSTS;

        return [
            'reschedule' => $interval($oldValue) !== $interval($newValue) || $enabled($oldValue) !== $enabled($newValue),
            'sync_now' => $enabled($oldValue) !== $enabled($newValue)
                || ($enabled($newValue) && $maxPosts($oldValue) !== $maxPosts($newValue)),
        ];
    }

    /**
     * Neu planen, wenn sich das Intervall aendert oder ob ueberhaupt eine
     * Homepage angehakt ist (davon haengt ab, ob es einen Zeitplan gibt, siehe
     * ensureSchedules()); sofort laufen, wenn sich die Auswahl aendert - oder
     * ob Treffpunkte uebernommen werden, damit sie gleich kommen bzw.
     * verschwinden.
     *
     * @param mixed $oldValue
     * @param mixed $newValue
     *
     * @return array{reschedule: bool, sync_now: bool}
     */
    public static function groupSettingsChange($oldValue, $newValue): array
    {
        $enabledIds = static function ($settings): array {
            $ids = is_array($settings) && is_array($settings['homepages'] ?? null)
                ? array_keys(GroupSettings::enabledHomepages(['homepages' => $settings['homepages']]))
                : [];
            $ids = array_map('intval', $ids);
            sort($ids);

            return $ids;
        };
        $interval = static fn ($settings): string => is_array($settings) ? (string) ($settings['sync_interval'] ?? '') : '';

        $places = static fn ($settings): bool => is_array($settings) && !empty($settings['show_places']);

        $old = $enabledIds($oldValue);
        $new = $enabledIds($newValue);

        return [
            'reschedule' => $interval($oldValue) !== $interval($newValue) || ($old === []) !== ($new === []),
            'sync_now' => $old !== $new || $places($oldValue) !== $places($newValue),
        ];
    }

    /**
     * Die Raumangabe entsteht beim Sync und steht danach als Wert in der
     * Termintabelle - anders als etwa eine Kalenderfarbe, die bei jedem
     * Seitenaufruf neu gerendert wird. Wer die Auswahl oder die Regel aendert,
     * sah deshalb bis zum naechsten planmaessigen Lauf gar nichts, bei
     * stuendlichem Sync also bis zu eine Stunde lang (Nutzerbefund 2026-09-02:
     * „Der Wechsel des neuen Radio Buttons zeigt nicht direkt zu greifen").
     *
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public static function roomSettingsChanged($oldValue, $newValue): bool
    {
        $old = is_array($oldValue) ? $oldValue : [];
        $new = is_array($newValue) ? $newValue : [];

        // Nur die Haken vergleichen: Name und Sortierschluessel kommen bei jedem
        // Abgleich frisch aus ChurchTools, und ein dort umbenannter Raum ist
        // kein Grund, ausser der Reihe zu synchronisieren.
        if (self::enabledIds($old, 'resources') !== self::enabledIds($new, 'resources')) {
            return true;
        }

        return (string) ($old['rooms_mode'] ?? '') !== (string) ($new['rooms_mode'] ?? '');
    }

    /**
     * Ein einzelner Lauf gleich nach dem Speichern, nicht der Sync im selben
     * Request: Der holt Termine und Buchungen und braucht dafuer Sekunden - die
     * Einstellungsseite haette sie zu warten.
     *
     * Der planmaessige Lauf bleibt davon unberuehrt; WordPress vertraegt einen
     * Einzeltermin auf demselben Hook. Zehn Sekunden Abstand, damit das
     * Speichern samt Weiterleitung sicher durch ist, bevor der Lauf beginnt.
     */
    private static function scheduleImmediateSync(): void
    {
        wp_schedule_single_event(time() + 10, 'ctp_run_sync');
    }

    /**
     * Makes both cron events exist with the recurrence they're supposed to
     * have, rescheduling only when something actually differs — wp_schedule_event()
     * is a DB write, so this must not fire on every admin page load.
     */
    public static function ensureSchedules(): void
    {
        $interval = Settings::get()['sync_interval'];
        if (!in_array($interval, self::SYNC_INTERVALS, true)) {
            $interval = 'hourly';
        }

        self::scheduleIfNeeded('ctp_run_sync', $interval);
        self::scheduleIfNeeded('ctp_run_retention_cleanup', 'daily');

        // Ohne angehakte Homepage kein Zeitplan: Eine Installation, die keine
        // Gruppen zeigt, soll ChurchTools dafuer auch nicht taeglich fragen.
        $groupSettings = GroupSettings::get();

        if (GroupSettings::enabledHomepages($groupSettings) === []) {
            // Nur einen *wiederkehrenden* Termin abraeumen. Wer die letzte
            // Homepage abwaehlt, bekommt einen Einzellauf, der die Gruppen und
            // ihre Bilder loescht (onGroupSettingsUpdated()) - und diese
            // Methode laeuft gleich danach auf der Weiterleitung zurueck zur
            // Einstellungsseite (admin_init). wp_clear_scheduled_hook() nimmt
            // Einzeltermine mit, der Aufraeumlauf fiele also genau dann aus.
            $event = wp_get_scheduled_event(GroupSync::HOOK);

            if ($event !== false && $event->schedule !== false) {
                wp_clear_scheduled_hook(GroupSync::HOOK);
            }
        } else {
            self::scheduleIfNeeded(GroupSync::HOOK, $groupSettings['sync_interval']);
        }

        // Ohne eingeschalteten Schalter kein Zeitplan fuer Beitraege - und nur
        // den wiederkehrenden abraeumen, aus demselben Grund wie oben: Der
        // Einzellauf nach dem Ausschalten raeumt Beitraege und Bilder ab.
        $postSettings = PostSettings::get();

        if (!PostSettings::isEnabled($postSettings)) {
            $event = wp_get_scheduled_event(PostSync::HOOK);

            if ($event !== false && $event->schedule !== false) {
                wp_clear_scheduled_hook(PostSync::HOOK);
            }
        } else {
            self::scheduleIfNeeded(PostSync::HOOK, $postSettings['sync_interval']);
        }
    }

    /**
     * Die Laenge eines Intervalls in Sekunden - einmal hier, weil diese Klasse
     * die Zeitplaene anlegt und SYNC_INTERVALS besitzt. Gefragt wird von zwei
     * Seiten: SyncHealthNotice, um zu entscheiden, ab wann ein Lauf ueberfaellig
     * ist, und SyncEngine, um zu entscheiden, ueber wie viel Zeit sich leere
     * Antworten erstrecken muessen, bevor sie als richtig gelten.
     *
     * Der Rueckfall auf HOUR_IN_SECONDS greift, wenn ein Intervall aus
     * wp_get_schedules() verschwindet (ein Plugin filtert es weg) - dann lieber
     * die kuerzeste Vorgabe als 0, das waere in beiden Rechnungen oben eine
     * Division durch nichts.
     */
    public static function intervalSeconds(string $interval): int
    {
        $schedules = wp_get_schedules();
        $seconds = (int) ($schedules[$interval]['interval'] ?? 0);

        return $seconds > 0 ? $seconds : HOUR_IN_SECONDS;
    }

    private static function scheduleIfNeeded(string $hook, string $recurrence): void
    {
        $event = wp_get_scheduled_event($hook);

        if ($event !== false && $event->schedule === $recurrence) {
            return;
        }

        if ($event !== false) {
            wp_clear_scheduled_hook($hook);
        }

        // A minute out rather than time(): rescheduling happens right after a
        // settings save, and firing a full sync inside that same request would
        // stall the redirect back to the settings page.
        wp_schedule_event(time() + MINUTE_IN_SECONDS, $recurrence, $hook);
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('ctp_run_sync');
        wp_clear_scheduled_hook('ctp_run_retention_cleanup');
        wp_clear_scheduled_hook(GroupSync::HOOK);
        wp_clear_scheduled_hook(PostSync::HOOK);

        // Der Streak leerer API-Antworten zaehlt *beobachtete* Laeufe. Waehrend
        // das Plugin aus war, ist keiner gelaufen - bliebe der Zaehler stehen,
        // koennte die erste leere Antwort nach dem Reaktivieren sofort loeschen
        // (drei Laeufe von damals, dazwischen Monate). Siehe
        // SyncEngine::looksLikeApiFailure().
        delete_option('ctp_empty_sync_runs');
    }

    /**
     * dbDelta() only ever adds/changes columns and indexes, never drops data, so it's
     * safe to re-run on every version bump instead of building a full migration system.
     * What has to go is removed explicitly in createTables(), each step checking first
     * whether there is still something to remove.
     */
    public static function maybeUpgrade(): void
    {
        $previous = (string) get_option('ctp_db_version', '');

        if ($previous === self::DB_VERSION) {
            return;
        }

        self::createTables();
        $designWidened = self::writeSplitMetaKey();
        // Der Hinweis „2.0.0 kommt" (1.29.0 bis 1.39.0) ist mit 2.0.0
        // entfallen; was Administratoren zum Ausblenden gespeichert haben,
        // braucht niemand mehr.
        delete_metadata('user', 0, 'ctp_dismissed_major_notice', '', true);
        $allDayNormalized = self::normalizeAllDayDates();
        update_option('ctp_db_version', self::DB_VERSION);

        // Erst ab hier: wp_ctp_log existiert erst nach createTables() oben,
        // und ein Log-Eintrag ueber die eigene erste Migration waere ohnehin
        // ohne Nutzen. Die Frage, die die Uebergangszeit bis 2.0.0 offen
        // haelt ("hat diese Installation ihre Migrationen hinter sich?"),
        // beantwortet dieser Eintrag ab dem naechsten Versionssprung.
        Log::info(Log::AREA_MIGRATION, sprintf(
            'Datenbank von %s auf %s aktualisiert.',
            $previous === '' ? '(neu)' : $previous,
            self::DB_VERSION
        ));

        if ($designWidened) {
            Log::info(Log::AREA_MIGRATION, 'Design: das alte Element „meta“ in Datum, Uhrzeit und Ort aufgeteilt.');
        }

        if ($allDayNormalized > 0) {
            EventQueryCache::flush();
            Log::info(Log::AREA_MIGRATION, sprintf('Ganztägige Termine: %d bis zum Ende ihres letzten Tages gespeichert.', $allDayNormalized));
        }
    }

    /**
     * Einmalig mit 2.0.0 (DB 1.10.0): Datum, Uhrzeit und Ort waren frueher
     * ein Element `meta`. Bis 1.39.0 hat Settings::get() die gespeicherten
     * Reihenfolgen bei jedem Lesen verbreitert, geschrieben wurde der neue
     * Stand erst beim naechsten Speichern des Design-Reiters. Diese Bruecke
     * entfaellt mit 2.0.0 - deshalb hier einmal in die Option, damit eine
     * Website, die ihr Design seit damals nie gespeichert hat, ihre Anordnung
     * behaelt (COMPATIBILITY.md, „Wie etwas abgekuendigt wird", Punkt 3).
     *
     * @return bool ob etwas umgeschrieben wurde
     */
    private static function writeSplitMetaKey(): bool
    {
        $settings = get_option('ctp_settings', []);

        if (!is_array($settings)) {
            return false;
        }

        $widened = self::widenSplitMetaKey($settings);

        if ($widened === $settings) {
            return false;
        }

        Settings::writeUnsanitized($widened);

        return true;
    }

    /**
     * Die reine Umschreibung zu writeSplitMetaKey(), ohne Datenbank.
     *
     * In den beiden Reihenfolgen steht `meta` an seiner Stelle als Datum,
     * Uhrzeit, Ort; in den ausgeblendeten Feldern heisst ein ausgeblendetes
     * `meta`, dass alle drei ausgeblendet bleiben.
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    public static function widenSplitMetaKey(array $settings): array
    {
        $parts = ['date', 'time', 'location'];

        foreach (['element_order', 'detail_element_order'] as $field) {
            if (!is_array($settings[$field] ?? null) || !in_array('meta', $settings[$field], true)) {
                continue;
            }

            $widened = [];

            foreach ($settings[$field] as $key) {
                if ($key === 'meta') {
                    array_push($widened, ...$parts);

                    continue;
                }

                $widened[] = $key;
            }

            $settings[$field] = $widened;
        }

        if (is_array($settings['hidden_elements'] ?? null) && in_array('meta', $settings['hidden_elements'], true)) {
            $hidden = array_values(array_diff($settings['hidden_elements'], ['meta']));
            $settings['hidden_elements'] = array_values(array_unique(array_merge($hidden, $parts)));
        }

        return $settings;
    }

    /**
     * Einmalig mit 2.5.1 (DB 1.13.0): ganztaegige Termine von 00:00:00 ihres
     * ersten bis 23:59:59 ihres letzten Tages, wie OccurrenceMapper::calendarDate()
     * sie seitdem schreibt. Bis 2.5.0 standen sie als Mitternacht UTC da
     * (01:00/02:00 in Berliner Zeit) und fielen nachts an ihrem letzten Tag
     * aus Liste und Kacheln.
     *
     * Noetig, obwohl der naechste Sync kommende Termine ohnehin neu schreibt:
     * Eine Zeile ist ueber (ct_event_id, start_date) eindeutig. Ein Termin,
     * der vor heute begonnen hat und noch laeuft, kaeme mit neuem Beginn als
     * zweite Zeile an; bis 2.5.1 blieb die alte stehen, weil deleteOrphans()
     * erst ab heute raeumte. Das Datum bleibt, wie es gespeichert ist -
     * richtig fuer Websites oestlich von UTC. Westlich davon stand bis 2.5.0
     * der Vortag (Mitternacht UTC ist dort noch der Abend davor); diese Zeilen
     * behalten den falschen Tag, und der naechste Sync ersetzt sie - seit
     * 2.5.2 auch laufende, weil deleteOrphans() sie als nicht zurueckgekehrt
     * entfernt. Fuer ein Plugin, dessen Websites in Europa stehen, ein bewusst
     * hingenommener Randfall.
     *
     * Gibt es die Zeile in neuer Form schon (ein Sync lief zwischen Update
     * und Migration), ist die alte ueberzaehlig und geht.
     *
     * @return int wie viele Zeilen umgeschrieben oder entfernt wurden
     */
    public static function normalizeAllDayDates(): int
    {
        global $wpdb;

        $table = $wpdb->prefix . 'ctp_events';
        $lastId = 0;
        $changed = 0;

        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT id, ct_event_id, start_date, end_date FROM %i WHERE all_day = 1 AND id > %d ORDER BY id LIMIT 200',
                $table,
                $lastId
            ), ARRAY_A);

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $startDay = substr((string) $row['start_date'], 0, 10);
                $endDay = substr((string) $row['end_date'], 0, 10);

                // Ein leeres oder kaputtes Datum bleibt, wie es ist - daraus
                // laesst sich kein Tag machen, und der Sync ersetzt die Zeile.
                if (!self::isCalendarDay($startDay) || !self::isCalendarDay($endDay)) {
                    continue;
                }

                $start = $startDay . ' 00:00:00';
                $end = $endDay . ' 23:59:59';

                if ($start === $row['start_date'] && $end === $row['end_date']) {
                    continue;
                }

                $twin = $wpdb->get_var($wpdb->prepare(
                    'SELECT id FROM %i WHERE ct_event_id = %d AND start_date = %s AND id <> %d',
                    $table,
                    (int) $row['ct_event_id'],
                    $start,
                    $lastId
                ));

                if ($twin !== null) {
                    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id = %d', $table, $lastId));
                } else {
                    $wpdb->query($wpdb->prepare(
                        'UPDATE %i SET start_date = %s, end_date = %s WHERE id = %d',
                        $table,
                        $start,
                        $end,
                        $lastId
                    ));
                }

                $changed++;
            }
        } while (count($rows) === 200);

        return $changed;
    }

    private static function isCalendarDay(string $day): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && $day !== '0000-00-00';
    }

    private static function createTables(): void
    {
        global $wpdb;

        $tableName = $wpdb->prefix . 'ctp_events';
        $charsetCollate = $wpdb->get_charset_collate();

        // dbDelta() never drops indexes that are absent from the new SQL, so the 1.0.0
        // UNIQUE KEY on ct_event_id alone has to be removed explicitly — otherwise it
        // would still block storing more than one occurrence per recurring series.
        self::dropLegacyUniqueKeyIfPresent($tableName);

        // One ChurchTools appointment can be a recurring series (e.g. "every Monday",
        // "Mon-Fri"); each occurrence gets its own row here, identified together by
        // (ct_event_id, start_date) — a lone UNIQUE KEY on ct_event_id would collapse
        // every occurrence of a series into a single overwritten row.
        //
        // The start_date index (added in DB 1.4.0) backs the frontend's month-window
        // paging: every list/grid query filters on a start_date range and orders by
        // start_date (EventRepository::findInWindow()), which would otherwise fall
        // back to the end_date index plus a filesort. Kept as a PHP comment rather
        // than an SQL one — dbDelta() parses the CREATE TABLE body line by line and
        // chokes on "--" comments between column definitions.
        //
        // signup_group_id (DB 1.11.0, 2.1): die Anmeldegruppe des Vorkommnisses,
        // 0 ohne Anmeldung. NOT NULL DEFAULT 0 statt NULL, damit bestehende
        // Zeilen beim Hinzufuegen genau den Wert bekommen, den der Abgleich fuer
        // Termine ohne Anmeldung schreibt - sonst galten sie beim ersten Lauf
        // als geaendert (EventRepository::unchangedSince()).
        //
        // tag_ids (DB 1.12.0, 2.3): die IDs aller Tags des Termins in der Form
        // ",4,7," (Sync\TagList::encodeIds()), leer ohne Tags - aus demselben
        // Grund NOT NULL DEFAULT ''.
        //
        // base_title (DB 1.14.0, Dienste im Termintitel): der Titel aus der
        // API, immer ohne die Ergaenzung aus dem Dienstplan; `title` traegt
        // den angezeigten. Bei Zeilen von vor dem Update leer - dort gilt
        // `title`, bis der naechste Lauf die Spalte fuellt.
        //
        // link_url (DB 1.16.0, 2.11): der Link des Termins, soweit Besucher
        // ihn oeffnen koennen (Sync\EventLink), sonst leer - NOT NULL DEFAULT ''
        // aus demselben Grund wie oben.
        $sql = "CREATE TABLE {$tableName} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ct_event_id BIGINT UNSIGNED NOT NULL,
            ct_calendar_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            base_title VARCHAR(255) NOT NULL DEFAULT '',
            subtitle VARCHAR(255) NULL,
            description LONGTEXT NULL,
            start_date DATETIME NOT NULL,
            end_date DATETIME NOT NULL,
            all_day TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            location VARCHAR(255) NULL,
            location_at_church TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            location_data TEXT NULL,
            image_url VARCHAR(1000) NULL,
            signup_group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            tag_ids VARCHAR(255) NOT NULL DEFAULT '',
            link_url VARCHAR(1000) NOT NULL DEFAULT '',
            attachment_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY ct_event_occurrence (ct_event_id, start_date),
            KEY ct_calendar_id (ct_calendar_id),
            KEY end_date (end_date),
            KEY start_date (start_date)
        ) {$charsetCollate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        self::createLogTable();
        self::dropRawDataColumnIfPresent($tableName);
    }

    /**
     * Die Tabelle des Protokolls (Log/Db\LogRepository), seit DB 1.9.0. Eine
     * eigene Tabelle statt einer Option - eine Option wuechse mit jedem
     * Eintrag und wuerde bei jedem Schreiben komplett neu gespeichert.
     *
     * `context` ist bewusst klein gehalten (siehe Log::sanitizeContext()) -
     * LONGTEXT nur aus Vorsicht, nicht weil hier etwas Grosses erwartet wird.
     */
    private static function createLogTable(): void
    {
        global $wpdb;

        $tableName = $wpdb->prefix . 'ctp_log';
        $charsetCollate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$tableName} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            logged_at DATETIME NOT NULL,
            level VARCHAR(20) NOT NULL,
            area VARCHAR(32) NOT NULL,
            message TEXT NOT NULL,
            context LONGTEXT NULL,
            PRIMARY KEY  (id),
            KEY logged_at (logged_at),
            KEY level_area (level, area)
        ) {$charsetCollate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Bis DB 1.14.0 trug jede Zeile die ganze Antwort von ChurchTools. Angezeigt
     * wurde sie nie, aber jede Aenderung darin schob `updated_at` weiter, auch
     * wenn die Website nichts davon zeigt. dbDelta() entfernt keine Spalten,
     * deshalb hier.
     *
     * Bleibt sie stehen, etwa ohne ALTER-Recht, laeuft alles weiter: Die Spalte
     * darf leer sein, und geschrieben wird sie nicht mehr.
     */
    private static function dropRawDataColumnIfPresent(string $tableName): void
    {
        global $wpdb;

        if (!self::hasRawDataColumn($tableName)) {
            return;
        }

        $dropped = $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP COLUMN %i', $tableName, 'raw_data'));

        // Noch einmal nachsehen: Ein zweiter Aufruf zur selben Zeit kann
        // schneller gewesen sein, dann ist nichts schiefgegangen.
        if ($dropped === false && self::hasRawDataColumn($tableName)) {
            Log::warning(Log::AREA_MIGRATION, 'Die nicht mehr benutzte Spalte raw_data ließ sich nicht entfernen. Der Abgleich läuft trotzdem.');
        }
    }

    /** @phpstan-impure Zwischen zwei Aufrufen aendert sich die Tabelle. */
    private static function hasRawDataColumn(string $tableName): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $tableName, 'raw_data')) !== null;
    }

    private static function dropLegacyUniqueKeyIfPresent(string $tableName): void
    {
        global $wpdb;

        $indexExists = $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(1) FROM information_schema.STATISTICS
             WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s',
            $tableName,
            'ct_event_id'
        ));

        if ((int) $indexExists > 0) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP INDEX %i', $tableName, 'ct_event_id'));
        }
    }
}

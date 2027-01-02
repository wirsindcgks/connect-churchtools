<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Api\UnavailableException;
use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Frontend\EventQueryCache;
use ChurchToolsPlugin\Log;
use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Signup\SignupStore;
use DateTimeInterface;
use RuntimeException;
use Throwable;

final class SyncEngine
{
    public static function registerHooks(): void
    {
        add_action('ctp_run_sync', [self::class, 'runScheduled']);
    }

    /** Fuer WP-Cron: Eine Action gibt nichts zurueck, run() sagt, ob es lief. */
    public static function runScheduled(): void
    {
        self::run();
    }

    private const OPTION_LAST_SYNC_ERROR = 'ctp_last_sync_error';
    private const OPTION_EMPTY_RUNS = 'ctp_empty_sync_runs';

    /**
     * Welche Terminbilder der letzte Lauf nicht uebernehmen konnte - eine
     * Warnung neben dem Sync-Fehler, kein Sync-Fehler (siehe
     * ImageImportFailures).
     */
    private const OPTION_IMAGE_WARNING = 'ctp_image_import_warning';

    /**
     * Nach wie vielen leeren Antworten in Folge eine leere Antwort als richtig
     * gilt und geloescht werden darf - zusammen mit einer Mindestdauer, ueber
     * die sie sich erstrecken muessen. Siehe looksLikeApiFailure().
     */
    private const EMPTY_RUNS_BEFORE_DELETE = 3;

    /**
     * Was beim Abgleich der Kalenderliste schiefging - getrennt vom
     * Sync-Fehler, weil ein Fehlschlag hier den Terminabgleich weder aufhaelt
     * noch entwertet (siehe refreshCalendarList()).
     */
    private const OPTION_CALENDARS_ERROR = 'ctp_calendars_sync_error';

    /** Name der Sperre dieses Abgleichs, siehe RunLock. */
    public const LOCK = 'events';

    /**
     * Ein Abgleich unter der Sperre `events` - WP-Cron und der Knopf „Jetzt
     * synchronisieren" laufen damit nie gleichzeitig.
     *
     * @return bool false, wenn gerade ein anderer Lauf die Sperre hielt und
     *              dieser deshalb nichts getan hat
     */
    public static function run(): bool
    {
        $stored = false;
        $ran = RunLock::run(self::LOCK, static function () use (&$stored): void {
            $stored = self::runUnlocked();
        });

        if ($stored) {
            self::announce();
        }

        return $ran;
    }

    /**
     * Ausserhalb der Sperre und der try-Bloecke: Ein langsamer oder werfender
     * Callback haelt weder die Sperre noch gilt er als Sync-Fehler.
     */
    private static function announce(): void
    {
        /**
         * Nach einem Lauf, der neue Daten gespeichert hat - etwa um einen
         * Seiten-Cache zu leeren. Teil der Kompatibilitaetszusage
         * (docs/COMPATIBILITY.md).
         *
         * @param string $area events|groups|posts
         */
        do_action('ctp_synced', Log::AREA_EVENTS);
    }

    /** @return bool true, wenn neue Daten gespeichert sind */
    private static function runUnlocked(): bool
    {
        $settings = Settings::get();

        if ($settings['instance'] === '' || !ApiKey::isConfigured()) {
            return false;
        }

        // Eingerichtet, aber nicht lesbar (AUTH_KEY geaendert): melden statt
        // die Kalender- und Raumliste mit einem leeren Key abzufragen - deren
        // Fehler landeten sonst als irrefuehrende Meldung in eigenen Optionen.
        if (!ApiKey::isUsable()) {
            self::rememberError(new RuntimeException(ApiKey::unusableMessage()));

            return false;
        }

        // Erst die Kalenderliste, dann die Termine - und in dieser Reihenfolge,
        // damit ein in ChurchTools geloeschter Kalender nicht gleich danach
        // noch einmal abgefragt wird und ein dort neu angelegter sofort in der
        // Auswahl auftaucht.
        //
        // Ist ChurchTools gar nicht erreichbar, endet der Lauf schon hier, mit
        // einer einzigen Meldung - die Termine wuerden nur dasselbe sagen.
        try {
            self::refreshCalendarList();
            self::refreshResourceList();
            self::refreshTagList();
        } catch (UnavailableException $exception) {
            self::rememberError($exception);

            return false;
        }

        $calendarIds = Settings::getEnabledCalendarIds();

        if ($calendarIds === []) {
            // Unter demselben Schutz wie der Abgleich darunter, aus demselben
            // Grund: Auch dieser Zweig laeuft unbeaufsichtigt per WP-Cron.
            //
            // Ein noch gespeicherter Fehler wird dabei abgeraeumt wie nach
            // einem gelungenen Abgleich: Er beschreibt einen Lauf, den es so
            // nicht mehr gibt - und stehen bleiben duerfte er nur, wenn ihn
            // noch jemand wiederholen koennte. Wird spaeter wieder ein
            // Kalender aktiviert, meldet ihn der naechste Lauf ohnehin erneut.
            try {
                $removed = self::cleanUpAfterLastCalendar();
                delete_option(self::OPTION_LAST_SYNC_ERROR);
                // Aus demselben Grund: Ohne Termine gibt es keine Bilder, die
                // noch fehlen koennten.
                delete_option(self::OPTION_IMAGE_WARNING);
            } catch (Throwable $exception) {
                self::rememberError($exception);

                return false;
            }

            return $removed;
        }

        // ctp_run_sync is hooked directly to this method (see registerHooks()) and
        // fires unattended via WP-Cron — an uncaught exception here (e.g. the
        // ChurchTools API being down, a 401, a network error) would otherwise fatal
        // the cron request with nobody noticing except via debug.log. Catching here
        // means both the cron path and the manual "Jetzt synchronisieren" button
        // (SettingsAjax::ajaxRunSync(), which calls this method directly) get a persisted,
        // user-visible error instead.
        try {
            $startedAt = microtime(true);
            $stats = self::doRun($settings, $calendarIds);

            // Ein halb gespeicherter Lauf ist nicht gelungen und wird gemeldet.
            // Was durchkam, ist trotzdem neu: Zwischenspeicher leeren und
            // Bescheid geben (true) wie sonst auch. Nur die Zahl, nicht der
            // Datenbankfehler - darin koennen Inhalte des Termins stehen.
            if ($stats['failed'] > 0) {
                EventQueryCache::flush();
                self::rememberError(new RuntimeException(sprintf(
                    /* translators: 1: number of events that could not be saved, 2: number of events in this run */
                    __('Nicht gespeicherte Termine: %1$d von %2$d. Der nächste Abgleich versucht es erneut. Bleibt die Meldung, bitte die Datenbank der Website prüfen lassen, etwa auf freien Speicherplatz.', 'churchtools-plugin'),
                    $stats['failed'],
                    $stats['occurrences']
                )));

                return $stats['failed'] < $stats['occurrences'];
            }

            delete_option(self::OPTION_LAST_SYNC_ERROR);
            update_option('ctp_last_sync', current_time('mysql'));
            EventQueryCache::flush();

            // Eine Zeile je Lauf, damit "77 s statt 2 s" oder "3 Bilder
            // gescheitert" ohne Datenbankzugriff zu sehen ist - genau der Fall,
            // der den stillen 401 beim Bilddownload zwei Wochen unbemerkt liess.
            Log::info(Log::AREA_EVENTS, sprintf(
                'Synchronisation abgeschlossen: %d Termine, %d Bilder gescheitert (%.1f s).',
                $stats['occurrences'],
                $stats['images_failed'],
                microtime(true) - $startedAt
            ));

            return true;
        } catch (Throwable $exception) {
            self::rememberError($exception);

            return false;
        }
    }

    /**
     * Zieht die Kalenderliste bei jedem Lauf mit nach.
     *
     * Bewusst nicht toedlich: Der Terminabgleich ist die Aufgabe dieses Laufs,
     * und ein API-Key, der Termine lesen darf, aber die Kalenderliste nicht,
     * wuerde sonst einen bis dahin funktionierenden Sync zum Erliegen bringen.
     * Der Fehlschlag verschwindet trotzdem nicht still: er landet in einer
     * eigenen Option, die der Tab „Kalender“ als Hinweis anzeigt, und der
     * Zeitstempel „zuletzt geladen“ bleibt stehen.
     */
    private static function refreshCalendarList(): void
    {
        try {
            $client = new Client(Settings::getBaseUrl(), ApiKey::current());
            $result = CalendarList::refresh($client);

            if ($result['status'] === 'empty') {
                update_option(self::OPTION_CALENDARS_ERROR, [
                    'time' => current_time('mysql'),
                    'message' => $result['message'],
                ]);

                Log::error(Log::AREA_EVENTS, 'Kalenderliste konnte nicht abgeglichen werden: ' . $result['message']);

                return;
            }

            delete_option(self::OPTION_CALENDARS_ERROR);

            // Name und Farbe eines Kalenders stehen auf jeder Kachel im
            // Frontend - aendert sich die Liste, ist das Gerenderte veraltet.
            if ($result['changed']) {
                EventQueryCache::flush();
            }
        } catch (UnavailableException $exception) {
            // Kein Fehler der Kalenderliste, sondern des ganzen Laufs - siehe
            // runUnlocked().
            throw $exception;
        } catch (Throwable $exception) {
            update_option(self::OPTION_CALENDARS_ERROR, [
                'time' => current_time('mysql'),
                'message' => $exception->getMessage(),
            ]);

            Log::error(Log::AREA_EVENTS, 'Kalenderliste konnte nicht abgeglichen werden: ' . Log::describe($exception));
        }
    }

    /**
     * Haelt die Raumliste des Tabs „Raeume" aktuell, damit ein in ChurchTools
     * neu angelegter Raum dort von selbst auftaucht - unangehakt, wie ein neuer
     * Kalender.
     *
     * Fehler bleiben ohne Folgen fuer den Sync, anders als beim
     * Kalenderabgleich: Die Raumliste ist eine Zutat, keine Grundlage. Ein
     * API-Key ohne Freigabe fuer Ressourcen ist der Normalfall fuer jede
     * Installation, die diese Funktion nicht benutzt - ins Protokoll kommt ein
     * Fehlschlag deshalb nur, wenn ueberhaupt ein Raum ausgewaehlt ist (sonst
     * waere jeder stuendliche Lauf ohne Raumnutzung eine Protokollzeile ueber
     * eine Abwesenheit). Wer Raeume ausgewaehlt hat und deren Liste veraltet,
     * sieht es zusaetzlich am Zeitstempel „zuletzt geladen" auf dem Tab.
     */
    private static function refreshResourceList(): void
    {
        try {
            ResourceList::refresh(new Client(Settings::getBaseUrl(), ApiKey::current()));
        } catch (UnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // Warnung, nicht Info: Hier sind Raeume ausgewaehlt, der
            // Fehlschlag hat also Folgen - wie bei lookUpRooms().
            if (ResourceList::enabledIds() !== []) {
                Log::warning(Log::AREA_EVENTS, 'Raumliste konnte nicht abgeglichen werden: ' . Log::describe($exception));
            }
        }
    }

    /**
     * Haelt die Liste des Reiters „Tags" aktuell (seit 2.3) - wie die
     * Raumliste eine Zutat, keine Grundlage: Ein Fehlschlag haelt den Sync
     * nicht auf und kommt nur ins Protokoll, wenn ueberhaupt ein Tag angehakt
     * ist. Die Termine selbst tragen ihre Tag-IDs ohnehin mit.
     */
    private static function refreshTagList(): void
    {
        try {
            TagList::refresh(new Client(Settings::getBaseUrl(), ApiKey::current()));
        } catch (UnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if (TagList::enabledIds() !== []) {
                Log::warning(Log::AREA_EVENTS, 'Liste der Termin-Tags konnte nicht abgeglichen werden: ' . Log::describe($exception));
            }
        }
    }

    /**
     * Gleiche Form und gleiche Pruefung wie getLastError(), fuer den
     * Kalenderabgleich - der Tab „Kalender“ liest ihn.
     *
     * @return array{time: string, message: string}|null
     */
    public static function getLastCalendarError(): ?array
    {
        $error = get_option(self::OPTION_CALENDARS_ERROR, null);

        if (!is_array($error) || !is_scalar($error['time'] ?? null) || !is_scalar($error['message'] ?? null)) {
            return null;
        }

        return [
            'time' => (string) $error['time'],
            'message' => (string) $error['message'],
        ];
    }

    /**
     * Die Bilder, die der letzte Lauf nicht uebernehmen konnte - fuer die
     * Uebersicht und den Tab „Synchronisation".
     *
     * @return array{time: string, count: int, reasons: string}|null
     */
    public static function getImageWarning(): ?array
    {
        return ImageImportFailures::read(self::OPTION_IMAGE_WARNING);
    }

    private static function rememberError(Throwable $exception): void
    {
        update_option(self::OPTION_LAST_SYNC_ERROR, [
            'time' => current_time('mysql'),
            'message' => $exception->getMessage(),
        ]);

        Log::error(Log::AREA_EVENTS, 'Synchronisation fehlgeschlagen: ' . Log::describe($exception));
    }

    /**
     * Wer den letzten aktiven Kalender abwaehlt, hat bisher dessen Termine
     * behalten: Dieser Lauf stieg vorher sofort aus, und
     * deleteFromCalendarsNotIn([]) loescht per eigener Schutzbedingung nichts.
     * Im Frontend waren sie damit zwar unsichtbar ("alle Kalender" heisst
     * alle *aktiven*), in der Datenbank und im Admin-Tab "Events" aber
     * weiterhin da - ohne dass es dafuer eine Bedienung gab. Die
     * Aufbewahrungsfrist haette sie erst abgeraeumt, nachdem sie vergangen
     * sind.
     *
     * Kein Fall fuer den Leer-Antwort-Schutz weiter unten: Der schuetzt vor
     * einer Antwort der API, die nicht stimmt. Hier hat niemand die API
     * gefragt, hier steht eine Einstellung, die jemand von Hand gesetzt hat.
     */
    private static function cleanUpAfterLastCalendar(): bool
    {
        $repository = new EventRepository();
        $hadEvents = $repository->count() > 0;

        if ($hadEvents) {
            $repository->deleteAll();
            EventQueryCache::flush();
        }

        // Der Kehraus fuer importierte Bilder, die keine Zeile mehr
        // referenziert - hier besonders, weil doRun() ihn nicht mehr ausfuehrt,
        // solange kein Kalender aktiv ist, und weil nach deleteAll() jedes
        // Bild aus einem frueheren Rueckstand endgueltig unreferenziert ist.
        // Pro Lauf gedeckelt (siehe orphanedAttachmentIds()), ein groesserer
        // Rueckstand wird also ueber mehrere Laeufe abgearbeitet - deshalb
        // steht das hier ausserhalb der Bedingung darueber.
        foreach ($repository->orphanedAttachmentIds() as $attachmentId) {
            wp_delete_attachment($attachmentId, true);
        }

        return $hadEvents;
    }

    /**
     * Geprueft wird die Form, nicht nur der Typ: is_array() allein sagt nichts
     * ueber die Schluessel, und die drei Aufrufer greifen alle direkt auf
     * 'time' bzw. 'message' zu (Admin\OverviewTab::render(),
     * SettingsAjax::ajaxRunSync(), SyncHealthNotice::problem()). Ohne diese
     * Pruefung braeuchte jeder von ihnen sein eigenes ?? '' - und ein
     * vergessenes waere eine Warnung auf einer Admin-Seite. In der Option kann
     * durchaus etwas anderes liegen: ein Wert aus einer aelteren Version, ein
     * teilweise eingespieltes Backup, ein fremdes Plugin.
     *
     * @return array{time: string, message: string}|null
     */
    public static function getLastError(): ?array
    {
        $error = get_option(self::OPTION_LAST_SYNC_ERROR, null);

        if (!is_array($error) || !is_scalar($error['time'] ?? null) || !is_scalar($error['message'] ?? null)) {
            return null;
        }

        return [
            'time' => (string) $error['time'],
            'message' => (string) $error['message'],
        ];
    }

    /**
     * @return array{occurrences: int, failed: int, images_failed: int} fuer die
     *         Zusammenfassung, die runUnlocked() als Info-Eintrag protokolliert
     */
    private static function doRun(array $settings, array $calendarIds): array
    {
        // run() prueft das schon vorher; der Aufruf bleibt fuer den Fall, dass
        // doRun() einmal von anderswo gerufen wird.
        if (ApiKey::decryptionFailed()) {
            throw new RuntimeException(ApiKey::decryptionErrorMessage());
        }

        $client = new Client(Settings::getBaseUrl(), ApiKey::current());
        $repository = new EventRepository();

        // current_datetime() (unlike `new DateTimeImmutable()`) is anchored to the
        // timezone configured in WordPress, matching how start_date/end_date are
        // stored (see OccurrenceMapper::toMysqlDate()) and how EventRepository::findUpcoming() already
        // determines "now" via current_time().
        $from = current_datetime()->setTime(0, 0);
        $daysAhead = max(1, (int) $settings['sync_days_ahead']);
        $to = $from->modify("+{$daysAhead} days");

        $appointmentEnvelopes = $client->getEvents($calendarIds, $from, $to);

        // Ein leeres Ergebnis ist der einzige Fall, in dem "die API ist die
        // Wahrheit" gefaehrlich wird: deleteOrphans() laesst bei leerer
        // Keep-Liste seine Schutzbedingung komplett weg und wuerde dann jeden
        // kuenftigen Termin aller aktiven Kalender loeschen.
        //
        // Ein kaputter Body kommt hier nicht mehr an - den wirft
        // Client::request() inzwischen selbst. Uebrig bleibt die wohlgeformt
        // leere Antwort, und die ist entweder echt (der Kalender wurde geleert)
        // oder eine still entzogene Leseberechtigung. Beide sehen identisch aus,
        // deshalb nicht dauerhaft blockieren, sondern verzoegern: Erst wenn die
        // Antwort ueber mehrere Laeufe *und* ueber die Zeit mehrerer planmaessiger
        // Laeufe hinweg leer bleibt, gilt sie als richtig (siehe
        // looksLikeApiFailure()). Eine voruebergehende Stoerung ist bis dahin
        // vorbei, ein wirklich geleerter Kalender kommt von selbst durch - ohne
        // diesen Ausweg bliebe der Sync fuer immer stehen, weil die
        // Fehlermeldung nur ein erfolgreicher Lauf wieder abraeumt.
        //
        // Das Fenster der Rueckfrage ist genau das der API-Abfrage: oben bis
        // $to, damit Zeilen jenseits des Horizonts (nach einem verkuerzten
        // Zeitraum) keine berechtigt leere Antwort zur Stoerung machen; unten ab
        // $from plus die noch laufenden, weil deleteOrphans() genau die
        // loescht. Gefragt wird nur bei leerer Antwort - sonst entscheidet sie
        // nichts.
        $hasStoredInWindow = $appointmentEnvelopes === [] && $repository->hasEventsBetween(
            $calendarIds,
            $from->format('Y-m-d H:i:s'),
            $to->setTime(23, 59, 59)->format('Y-m-d H:i:s')
        );

        $emptyStreak = $hasStoredInWindow ? self::recordEmptyRun() : self::forgetEmptyRuns();

        $apiFailure = self::looksLikeApiFailure(
            $appointmentEnvelopes,
            $hasStoredInWindow,
            $emptyStreak,
            time(),
            Installer::intervalSeconds($settings['sync_interval'])
        );

        if ($apiFailure) {
            throw new RuntimeException(sprintf(
                /* translators: %d: number of consecutive empty responses so far */
                __('Die ChurchTools-API hat keine Termine zurückgeliefert, obwohl für diesen Zeitraum welche gespeichert sind (%d. Lauf ohne Ergebnis). Es wurde nichts gelöscht – bitte Verbindung und Kalender-Berechtigungen prüfen. Bleibt die Antwort über mehrere planmäßige Läufe hinweg leer, gilt sie als richtig und die gespeicherten Termine werden entfernt.', 'churchtools-plugin'),
                $emptyStreak['runs']
            ));
        }

        $keepOccurrenceKeys = [];
        $failedRows = 0;
        $failedEventIds = [];

        // A recurring series has one image shared by every occurrence row, so the
        // "does this series need a (re-)import" check must happen once per series,
        // not once per row.
        $seriesImageUrls = [];

        $rooms = self::lookUpRooms($client, $from, $to);

        /*
         * Die Anschrift der Gemeinde und die Frage, welche Raeume in ihrem
         * Gebaeude liegen: einmal je Lauf, nicht je Termin. Ein Fehlschlag
         * darf den Sync nicht anhalten - er kostet nur den Merker, und die
         * Termine selbst sind das Wichtigere. Die zuletzt geholte Anschrift
         * bleibt dabei stehen (siehe refreshChurchAddress()).
         */
        try {
            ChurchAddress::refresh($client);
        } catch (Throwable $exception) {
            // Haelt den Sync nicht an (siehe oben), bleibt aber nicht mehr
            // still: Die Anschrift steht auch im .ics und in den
            // strukturierten Daten (Frontend\Ics, Frontend\EventSchema).
            Log::warning(Log::AREA_EVENTS, 'Gemeindeanschrift konnte nicht abgeglichen werden: ' . Log::describe($exception));
        }

        $roomIdsAtChurch = ResourceList::idsInBuilding(
            (string) (ChurchAddress::get()['name'] ?? '')
        );

        $rows = [];
        $feedKeys = [];

        foreach ($appointmentEnvelopes as $envelope) {
            $row = OccurrenceMapper::map($envelope);

            if ($row !== null) {
                $rows[] = $row;

                $randomUrl = $envelope['appointment']['base']['calendar']['randomUrl'] ?? '';
                $feedKeys[$row['ct_calendar_id']] ??= is_string($randomUrl) ? $randomUrl : '';
            }
        }

        $rows = self::withRooms($rows, $rooms, $roomIdsAtChurch, $repository);

        $rows = self::withServiceTitles($rows, $feedKeys, !empty($settings['title_service_additions']));

        $rows = self::withHtmlDescriptions($rows, new Markdown($client));

        // Unveraenderte Zeilen behalten ihren Zeitstempel - an ihm haengen
        // LAST-MODIFIED/SEQUENCE im Abo und `lastmod` in der Sitemap (siehe
        // EventRepository::unchangedSince()).
        $unchangedSince = $repository->unchangedSince($rows);

        foreach ($rows as $row) {
            $row['updated_at'] = $unchangedSince[$row['ct_event_id'] . ':' . $row['start_date']] ?? null;

            $ctEventId = $row['ct_event_id'];

            $keepOccurrenceKeys[] = $ctEventId . ':' . $row['start_date'];

            if (!$repository->upsert($row)) {
                // Der bisherige Stand muss bleiben. Der Schluessel oben reicht
                // dafuer nicht: Bei einem verschobenen Termin traegt er schon
                // die neue Zeit, die alte Zeile gaelte als verwaist.
                $failedRows++;
                $failedEventIds[$ctEventId] = $ctEventId;

                continue;
            }

            $seriesImageUrls[$ctEventId] = $row['image_url'];
        }

        // Plaetze und Status der Anmeldegruppen: eine Abfrage je Gruppe, nicht
        // je Vorkommnis. Scheitert sie, bleibt der letzte Stand (siehe
        // SignupStore::refresh()); der Lauf geht weiter.
        SignupStore::refresh($client, array_column($rows, 'signup_group_id'), Settings::getBaseUrl());

        // Ein gescheiterter Import haelt den Lauf nicht an - die Termine sind
        // das Wichtigere -, bleibt aber auch nicht mehr still (siehe
        // ImageImportFailures).
        $imageFailures = new ImageImportFailures();

        ImageImport::syncSeriesImages($repository, $seriesImageUrls, $imageFailures, new ImageImportBudget());

        $imageFailures->store(self::OPTION_IMAGE_WARNING, current_time('mysql'));

        $repository->deleteOrphans($calendarIds, $from, $keepOccurrenceKeys, array_values($failedEventIds));

        // Ein in den Einstellungen abgewaehlter Kalender wird vom Sync nicht mehr
        // besucht - seine Zeilen muessen deshalb hier weg, sonst blieben sie bis
        // zum Ablauf der Aufbewahrungsfrist *nach* ihrem Termin liegen.
        $repository->deleteFromCalendarsNotIn($calendarIds);

        // Sweeps up imported images nothing references any more (see
        // EventRepository::orphanedAttachmentIds() for how they came to exist).
        // Runs after the image loop above, so an attachment imported in this
        // very run has already been written to its series' rows.
        foreach ($repository->orphanedAttachmentIds() as $attachmentId) {
            wp_delete_attachment($attachmentId, true);
        }

        return [
            'occurrences' => count($keepOccurrenceKeys),
            'failed' => $failedRows,
            'images_failed' => $imageFailures->count(),
        ];
    }

    /**
     * Die Raumbuchungen des Fensters: eine leere Zuordnung ohne ausgewaehlte
     * Raeume, null, wenn sie sich nicht abfragen liessen.
     *
     * Ohne ausgewaehlte Raeume wird gar nicht erst gefragt: Das
     * Ressourcenmodul kostet eine Installation, die es nicht benutzt, damit
     * keine einzige Anfrage. Und ein Fehlschlag beendet den Lauf nicht - der
     * Terminabgleich ist die Aufgabe dieses Laufs, der Raum eine Verfeinerung.
     * Die Termine behalten dann ihre gespeicherte Raumangabe (withStoredRoom()).
     */
    private static function lookUpRooms(Client $client, DateTimeInterface $from, DateTimeInterface $to): ?RoomLookup
    {
        $resourceIds = ResourceList::enabledIds();

        if ($resourceIds === []) {
            return RoomLookup::fromBookings([], []);
        }

        $mode = ResourceList::mode();

        /*
         * Im strengen Modus muessen die Buchungen *aller* bekannten Raeume
         * abgefragt werden, nicht nur die der angehakten: Die Frage lautet dort
         * „ist nebenher noch etwas belegt?", und die laesst sich aus einer
         * Antwort, die nur die angehakten Raeume enthaelt, nicht beantworten.
         * Genau daran ist die erste Fassung gescheitert - sie fragte immer nur
         * die angehakten ab, und der strenge Modus blieb dadurch wirkungslos,
         * ohne dass ein Test das zeigen konnte.
         */
        $fetchIds = $mode === RoomLookup::MODE_EXCLUSIVE ? ResourceList::knownIds() : $resourceIds;

        try {
            return RoomLookup::fromBookings(
                $client->getBookings($fetchIds, $from, $to),
                $resourceIds,
                $mode
            );
        } catch (Throwable $exception) {
            // null und keine leere Zuordnung: „nicht erfahren" ist nicht
            // „nichts gebucht". Die Termine behalten dann ihre gespeicherte
            // Raumangabe (withStoredRoom()).
            Log::warning(Log::AREA_EVENTS, 'Raumbuchungen konnten nicht abgefragt werden, die gespeicherten Raumangaben bleiben: ' . Log::describe($exception));

            return null;
        }
    }

    /**
     * Ausgelagert, damit die Entscheidung ohne Netzwerk testbar ist (siehe
     * SyncEngineTest). Bewusst nur "gar nichts zurueckgekommen" statt einer
     * prozentualen Plausibilitaetsschwelle: Ein Kalender, der ueber die Zeit
     * wirklich schrumpft, wuerde an einer Schwelle dauerhaft haengenbleiben und
     * genau die Handarbeit erzeugen, die das hier vermeiden soll. Null gegen
     * nicht-null ist die eine Grenze, die sich nicht falsch kalibrieren laesst -
     * $consecutiveEmptyRuns sorgt dafuer, dass sie trotzdem nachgibt, wenn die
     * Null bestehen bleibt.
     *
     * Faellt ein *einzelner* Kalender still aus, greift das hier nicht - dann
     * liefern die uebrigen ja Termine. Das ist Absicht: War der Ausfall
     * voruebergehend, stellt der naechste Lauf die Zeilen wieder her; war er
     * dauerhaft (Berechtigung entzogen), ist das Loeschen die richtige Antwort.
     */
    private static function looksLikeApiFailure(
        array $appointmentEnvelopes,
        bool $hasStoredInWindow,
        array $emptyStreak,
        int $now,
        int $intervalSeconds
    ): bool {
        if ($appointmentEnvelopes !== [] || !$hasStoredInWindow) {
            return false;
        }

        // Drei Laeufe - aber auch die Zeit, die drei planmaessige Laeufe
        // brauchen. Ohne die zweite Bedingung waere der Ausweg ueber den Knopf
        // "Jetzt synchronisieren" in Sekunden erreichbar: SettingsAjax::ajaxRunSync() ruft
        // run() direkt auf, drei Klicks eines ratlosen Admins waeren drei
        // Laeufe - und geloescht wuerde ausgerechnet dann, wenn jemand gerade
        // *wegen* der Stoerung am Suchen ist. Die Begruendung fuer das
        // Nachgeben ist "die Stoerung war offensichtlich keine
        // voruebergehende", und das ist eine Aussage ueber Zeit, nicht ueber
        // Klicks. Fuer WP-Cron aendert die Bedingung nichts: Drei Laeufe
        // dauern dort ohnehin laenger als zwei Intervalle.
        $spreadRequired = (self::EMPTY_RUNS_BEFORE_DELETE - 1) * $intervalSeconds;

        return $emptyStreak['runs'] < self::EMPTY_RUNS_BEFORE_DELETE
            || ($now - $emptyStreak['since']) < $spreadRequired;
    }

    /**
     * Zaehlt den laufenden Streak leerer Antworten hoch und merkt sich, wann er
     * begonnen hat. Wird vor dem Werfen geschrieben, damit der naechste Lauf ihn
     * auch dann sieht, wenn dieser hier als Fehler endet.
     *
     * @return array{runs: int, since: int}
     */
    private static function recordEmptyRun(): array
    {
        $streak = self::emptyStreak();
        $streak['runs']++;
        update_option(self::OPTION_EMPTY_RUNS, $streak);

        return $streak;
    }

    /**
     * Eine Antwort mit Terminen (oder nichts Gespeichertes, das zu schuetzen
     * waere) setzt den Streak zurueck - nur *aufeinanderfolgende* leere
     * Antworten duerfen sich zum Loeschen aufsummieren. Der Vergleich davor
     * spart den Schreibzugriff im Normalfall.
     *
     * @return array{runs: int, since: int}
     */
    private static function forgetEmptyRuns(): array
    {
        if (get_option(self::OPTION_EMPTY_RUNS, null) !== null) {
            delete_option(self::OPTION_EMPTY_RUNS);
        }

        return ['runs' => 0, 'since' => time()];
    }

    /**
     * @return array{runs: int, since: int}
     */
    private static function emptyStreak(): array
    {
        $stored = get_option(self::OPTION_EMPTY_RUNS, null);

        if (!is_array($stored) || !isset($stored['runs'], $stored['since'])) {
            return ['runs' => 0, 'since' => time()];
        }

        return ['runs' => (int) $stored['runs'], 'since' => (int) $stored['since']];
    }

    /**
     * Haengt die Ergaenzungen aus dem Dienstplan an die Titel (siehe
     * ServiceTitles) - je Kalender mit Zeilen ein Abruf. Ohne den Schalter
     * kein Abruf; scheitert einer, bleibt es bei den Titeln aus der API.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, string>               $feedKeys Kalender-ID => randomUrl
     *
     * @return array<int, array<string, mixed>> die Zeilen ohne `ical_uid`
     */
    private static function withServiceTitles(array $rows, array $feedKeys, bool $enabled): array
    {
        $summaries = [];

        if ($enabled) {
            foreach ($feedKeys as $calendarId => $randomUrl) {
                $summaries[$calendarId] = ServiceTitles::fetch($calendarId, $randomUrl) ?? [];
            }
        }

        foreach ($rows as $index => $row) {
            $summary = $summaries[$row['ct_calendar_id']][$row['ical_uid']] ?? null;
            $rows[$index]['title'] = ServiceTitles::titleFor($row['base_title'], $summary);
            unset($rows[$index]['ical_uid']);
        }

        return $rows;
    }

    /**
     * Die Beschreibungen als HTML (siehe Markdown) - vor dem Vergleich mit dem
     * Gespeicherten, der sonst jede Zeile fuer geaendert hielte.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private static function withHtmlDescriptions(array $rows, Markdown $markdown): array
    {
        $html = $markdown->toHtml(
            array_map(static fn (array $row): string => (string) $row['description'], $rows),
            Log::AREA_EVENTS
        );

        foreach ($rows as $index => $row) {
            $rows[$index]['description'] = $html[$index] ?? (string) $row['description'];
        }

        return $rows;
    }

    /**
     * Der gepflegte Ort schlaegt den gebuchten Raum, nicht umgekehrt - von
     * 1.12.0 bis 1.22.1 galt die andere Reihenfolge. Eine Raumbuchung ist
     * die schwaechere Aussage: Sie kann aus einer Vorlage oder Serie stammen,
     * der Logistik dienen oder schlicht falsch sein, und bei Raeumen mit
     * isAutoAccept wird sie bestaetigt, ohne dass jemand hinsieht. Einen Ort
     * traegt dagegen jemand fuer genau diesen Termin ein. Ausschlaggebend
     * war ein Taufgottesdienst ausserhalb des eigenen Hauses mit einer
     * versehentlich gebuchten Ressource im eigenen Haus: Die alte Regel
     * haette den Raum gezeigt statt der echten Adresse. Der Raum fuellt die
     * Zeile deshalb nur noch, wo kein Ort gepflegt ist - das traegt
     * weiterhin die Serien ohne eigene Adresse.
     *
     * Ausgelagert, damit die Entscheidung ohne Netzwerk testbar ist (siehe
     * looksLikeApiFailure() fuer dasselbe Muster). Sie nimmt die ganze Zeile
     * und nicht zwei Zeichenketten, damit an der Aufrufstelle nichts zu
     * vertauschen bleibt - und damit der Test auch die Zuordnung ueber
     * Termin-ID und Datum mitprueft.
     */
    private static function withRoom(array $row, RoomLookup $rooms, array $roomIdsAtChurch = []): array
    {
        if ($row['location'] !== '') {
            return $row;
        }

        $row['location'] = $rooms->forOccurrence($row['ct_event_id'], $row['start_date']);

        if ($row['location'] === '') {
            return $row;
        }

        /*
         * Der Merker sagt „diese Zeile benennt einen Raum im Haus der
         * Gemeinde" - erst damit darf die Anschrift der Gemeinde in die
         * strukturierten Daten und in die .ics. Nennt die Zeile mehrere
         * Raeume (Stellung „alle nennen"), muessen *alle* im Haus liegen:
         * Eine Anschrift, die nur fuer einen Teil der genannten Raeume gilt,
         * waere falsch und nicht nur unvollstaendig.
         *
         * Eine leere Liste heisst „nicht zuzuordnen" und nicht „passt schon":
         * Sie entsteht, wenn an der Ressource kein Ort gepflegt ist oder die
         * Gemeindeanschrift keinen Namen traegt.
         */
        $ids = $rooms->resourceIdsForOccurrence($row['ct_event_id'], $row['start_date']);

        $row['location_at_church'] = $ids !== [] && $roomIdsAtChurch !== []
            && array_diff($ids, $roomIdsAtChurch) === [];

        return $row;
    }

    /**
     * Die Raumangaben fuer alle Zeilen eines Laufs: aus den Buchungen, oder aus
     * dem Bestand, wenn die Buchungen nicht zu erfahren waren (null).
     */
    private static function withRooms(array $rows, ?RoomLookup $rooms, array $roomIdsAtChurch, EventRepository $repository): array
    {
        if ($rooms !== null) {
            return array_map(static fn (array $row): array => self::withRoom($row, $rooms, $roomIdsAtChurch), $rows);
        }

        $stored = $repository->storedLocations(array_column($rows, 'ct_event_id'));

        return array_map(static fn (array $row): array => self::withStoredRoom($row, $stored), $rows);
    }

    /**
     * Die gespeicherte Ortsangabe fuer einen Termin ohne gepflegten Ort - der
     * Ersatz fuer withRoom(), wenn die Buchungen nicht abzufragen waren. Ein
     * voruebergehender Fehler leerte sonst die Ortszeile aller Termine, die von
     * den Raeumen lebt. Der naechste gelungene Lauf setzt sie neu.
     *
     * @param array<string, array{location: string, location_at_church: bool}> $stored
     */
    private static function withStoredRoom(array $row, array $stored): array
    {
        $known = $stored[$row['ct_event_id'] . ':' . $row['start_date']] ?? null;

        return $row['location'] !== '' || $known === null ? $row : array_merge($row, $known);
    }
}

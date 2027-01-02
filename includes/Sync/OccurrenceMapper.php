<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

use ChurchToolsPlugin\Address;
use DateTimeImmutable;

/** Macht aus einem Vorkommnis der ChurchTools-API eine Zeile der Termintabelle. */
final class OccurrenceMapper
{
    /**
     * A ChurchTools appointment can be a recurring series ("every Monday", "Mon-Fri",
     * ...); /api/calendars/appointments already expands that into one envelope per
     * actual occurrence inside the requested date range, not one envelope per series.
     * The series-level fields (title, location, image, ...) live under
     * `appointment.base`; the occurrence's own start/end lives under
     * `appointment.calculated` — there is no `calculatedDates` list to iterate
     * (verified against a live response with a recurring "Gottesdienst" series:
     * 54 separate envelopes sharing one `base.id`, not one envelope with 54 dates).
     */
    public static function map(array $envelope): ?array
    {
        $base = $envelope['appointment']['base'] ?? [];
        $calculated = $envelope['appointment']['calculated'] ?? [];

        $eventId = (int) ($base['id'] ?? 0);
        $calendarId = (int) ($base['calendar']['id'] ?? 0);

        if ($eventId === 0 || $calendarId === 0 || empty($calculated['startDate']) || empty($calculated['endDate'])) {
            return null;
        }

        /*
         * ChurchTools kennt am Termin die Option „nur fuer angemeldete
         * Benutzer" (`isInternal`, auf `base` und damit serienweit). Sie ist
         * eine Aussage der Gemeinde darueber, was *nicht* nach draussen soll -
         * WordPress darf sie nicht ueberstimmen, auch nicht ueber den Umweg
         * eines angehakten Kalenders.
         *
         * Weggelassen statt gespeichert-und-beim-Anzeigen-gefiltert: Was hier
         * null zurueckgibt, landet nicht in $keepOccurrenceKeys, und
         * EventRepository::deleteOrphans() raeumt eine bis dahin oeffentliche Serie deshalb von
         * selbst ab, sobald das Haekchen gesetzt wird. Ein zweiter Filter im
         * Frontend waere eine zweite Stelle, an der man ihn vergessen kann.
         */
        if (!empty($base['isInternal'])) {
            return null;
        }

        /*
         * `imageUrl` (Bilddienst) statt `fileUrl` (Dateidownload): Den
         * Download beantwortet ChurchTools ohne Anmeldung inzwischen mit 401
         * „Die Berechtigung appointment_image ist notwendig" - gemessen am
         * 2026-09-15, auch fuer Bilder, die am 2026-08-18 noch so importiert
         * worden waren. importImage() scheiterte daran still, und jede Serie
         * mit neuem Bild blieb ohne Bild. Der Bilddienst liefert dasselbe
         * Bild ohne Anmeldung - so, wie es auch der Kalender von ChurchTools
         * abgemeldeten Besuchern zeigt. Die Gruppen holen ihre Bilder schon
         * seit 1.26.0 auf diesem Weg.
         */
        $image = $base['image'] ?? null;
        $imageUrl = is_array($image) && is_string($image['imageUrl'] ?? null)
            ? ImageImport::sizedImageUrl($image['imageUrl'])
            : '';
        $location = Address::line(is_array($base['address'] ?? null) ? $base['address'] : []);
        $allDay = !empty($base['allDay']);

        return [
            'ct_event_id' => $eventId,
            'ct_calendar_id' => $calendarId,
            'title' => (string) ($base['title'] ?? ''),
            'base_title' => (string) ($base['title'] ?? ''),
            // Nur fuer SyncEngine::withServiceTitles(), geht nicht in die Datenbank.
            'ical_uid' => (string) ($calculated['iCalUid'] ?? ''),
            'subtitle' => (string) ($base['subtitle'] ?? ''),
            'description' => (string) ($base['description'] ?? ''),
            'start_date' => $allDay
                ? self::calendarDate((string) $calculated['startDate']) . ' 00:00:00'
                : self::toMysqlDate((string) $calculated['startDate']),
            'end_date' => $allDay
                ? self::calendarDate((string) $calculated['endDate']) . ' 23:59:59'
                : self::toMysqlDate((string) $calculated['endDate']),
            'all_day' => $allDay,
            'location' => $location,
            // Steht die Adresse vom Termin, ist sie die Auskunft - wo sie
            // liegt, sagt sie selbst. Der Merker gilt nur fuer Zeilen, die
            // ein gebuchter Raum stellt, und wird in SyncEngine::withRoom() gesetzt.
            'location_at_church' => false,
            'location_data' => self::locationData(is_array($base['address'] ?? null) ? $base['address'] : null),
            'image_url' => $imageUrl,
            'signup_group_id' => self::signupGroupId($envelope),
            'tag_ids' => self::tagIds($envelope),
            'link_url' => EventLink::forVisitors($base['link'] ?? null),
        ];
    }

    /**
     * Die Anmeldegruppe des Vorkommnisses (`include[]=group`, siehe
     * Client::getEvents()), oder 0. Nur bei sichtbarer Gruppe - ChurchTools
     * meldet andere ohnehin als `null`, die Pruefung haelt das fest, falls
     * eine kuenftige Fassung es nicht mehr tut. Ob sie oeffentlich zur
     * Anmeldung steht, sagt erst `/publicgroups/{id}` (Signup\SignupStore).
     */
    private static function signupGroupId(array $envelope): int
    {
        $group = $envelope['group'] ?? null;

        if (!is_array($group) || ($group['domainType'] ?? '') !== 'group') {
            return 0;
        }

        if (($group['domainAttributes']['visibility'] ?? '') !== 'public') {
            return 0;
        }

        $id = $group['domainIdentifier'] ?? '';

        return is_numeric($id) && (int) $id > 0 ? (int) $id : 0;
    }

    /**
     * Die IDs der Tags am Vorkommnis (`include[]=tags`, siehe
     * Client::getEvents()) in der Form der Spalte `tag_ids` - alle, nicht nur
     * die angehakten, damit ein Haken im Reiter „Tags" ohne neuen Abgleich
     * wirkt (siehe TagList).
     */
    private static function tagIds(array $envelope): string
    {
        $tags = $envelope['tags'] ?? null;

        if (!is_array($tags)) {
            return '';
        }

        $ids = [];
        foreach ($tags as $tag) {
            if (is_array($tag) && is_numeric($tag['id'] ?? null)) {
                $ids[] = (int) $tag['id'];
            }
        }

        return TagList::encodeIds($ids);
    }

    /**
     * ChurchTools returns all timestamps in Zulu/UTC. mysql2date() (used by the
     * frontend template) treats a stored DATETIME string as already being in the
     * site's configured timezone, so it must be converted here — not just formatted
     * — or every displayed time would be off by the site's UTC offset.
     */
    private static function toMysqlDate(string $isoZuluDate): string
    {
        return (new DateTimeImmutable($isoZuluDate))->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
    }

    /**
     * Der Kalendertag eines ganztaegigen Termins (seit 2.5.1).
     *
     * ChurchTools liefert ihn als reines Datum mit eingeschlossenem Endtag
     * (`startDate 2026-10-16`, `endDate 2026-10-18`, gemessen an CT 3.139.1).
     * Bis 2.5.0 lief das durch toMysqlDate() und wurde als Mitternacht UTC
     * gelesen: gespeichert 01:00/02:00 des letzten Tages. Jede Abfrage mit
     * `end_date >= jetzt` liess den Termin damit schon in der Nacht seines
     * letzten Tages fallen, und westlich von UTC rutschte das Datum auf den
     * Vortag. Gespeichert wird deshalb der Tag, wie er gemeint ist: 00:00:00
     * bis 23:59:59 des letzten Tages - die Leser (Ics, MonthGrid, LiveBadge,
     * EventSchema) nehmen bei ganztaegigen Terminen ohnehin nur das Datum.
     *
     * Kommt doch ein Zeitstempel, gilt der alte Weg fuer das Datum.
     */
    private static function calendarDate(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }

        return substr(self::toMysqlDate($value), 0, 10);
    }

    /**
     * Die Adresse des Termins in ihren Einzelteilen, als JSON fuer die Spalte
     * `location_data` - oder ein leerer String, wo nichts zu holen ist.
     *
     * Gespeichert wird nur, was mehr hergibt als die sichtbare Zeile ohnehin
     * sagt: eine Strasse oder ein Koordinatenpaar. Ein Adressfeld, in dem nur
     * ein Name steht (an der Instanz der haeufigere Fall - 10 von 113
     * Zeilen, alle ohne Strasse), traegt nichts bei; daraus eine Anschrift zu
     * bauen hiesse raten.
     */
    private static function locationData(?array $address): string
    {
        if ($address === null) {
            return '';
        }

        $parts = [];

        foreach (['name', 'street', 'zip', 'city', 'district', 'country', 'latitude', 'longitude'] as $field) {
            $value = trim((string) ($address[$field] ?? ''));

            if ($value !== '') {
                $parts[$field] = $value;
            }
        }

        if (!isset($parts['street']) && !isset($parts['latitude'], $parts['longitude'])) {
            return '';
        }

        return (string) wp_json_encode($parts);
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

/**
 * Baut und liest die sprechende Adresse eines Termins: „gottesdienst-06-09-2026".
 *
 * Titel *und* Datum, nicht der Titel allein — das war eine Entscheidung an
 * echten Daten. In der Testinstanz stehen 120 Termine auf 29 verschiedene
 * Titel, „Gottesdienst" allein 21-mal: Ein Titel-Slug benennt eine Serie, nicht
 * ein Vorkommnis. Und nicht die lokale ID, obwohl die eindeutig wäre: Sie ist
 * ein Auto-Increment dieser Installation, das ein erneuter Vollsync neu
 * vergibt. Titel und Datum stehen dagegen im Termin selbst, und dieselbe
 * Adresse zeigt nach einem Neuaufbau der Tabelle wieder auf denselben Termin.
 *
 * Deshalb gibt es hier auch keine Slug-Spalte in `ctp_events`: Der Slug ist
 * eine Ableitung, keine gespeicherte Eigenschaft. Wird der Titel eines Termins
 * in ChurchTools geändert, ändert sich die Adresse mit — das ist bei einer
 * abgeleiteten Adresse die ehrliche Folge und kein Datenverlust.
 *
 * Zwei Termine mit demselben Titel am selben Tag (der 9-Uhr- und der
 * 11-Uhr-Gottesdienst): Der frühere behält die kurze Adresse, jeder weitere
 * trägt zusätzlich seine Uhrzeit („gottesdienst-06-09-2026-1100"), siehe
 * suffixes(). Nur dann - alle anderen Adressen bleiben kurz.
 */
final class EventSlug
{
    /**
     * Datum als d-m-Y, in derselben Reihenfolge wie die deutsche Schreibweise
     * daneben auf der Seite (06.09.2026 → 06-09-2026). Punkte gehen in einer
     * URL nicht, Bindestriche schon.
     */
    private const DATE_FORMAT = 'd-m-Y';

    /**
     * @param string $suffix Der Zusatz aus suffixes(), leer für die kurze Form.
     */
    public static function forEvent(array $event, string $suffix = ''): string
    {
        $title = sanitize_title(self::baseTitle($event));
        if ($title === '') {
            // sanitize_title() liefert für einen Titel ohne lateinische
            // Zeichen (rein kyrillisch, rein Emoji) einen leeren String. Ein
            // Slug, der nur aus dem Datum besteht, wäre von parse() unten
            // nicht mehr als Titel+Datum zu lesen.
            $title = 'termin';
        }

        return $title . '-' . self::formatDate((string) ($event['start_date'] ?? ''))
            . ($suffix === '' ? '' : '-' . $suffix);
    }

    /**
     * Die Zusätze für alle Termine, deren kurze Adresse schon ein früherer
     * Termin trägt: die Uhrzeit, und wenn auch die nicht unterscheidet, dazu
     * die Termin-ID aus ChurchTools. Die ist anders als die lokale ID nach
     * einem Neuaufbau der Tabelle dieselbe.
     *
     * Aufgelöst wird jeder Zusatz unabhängig davon, ob er noch nötig ist
     * (matchesSuffix()): Entfällt der 9-Uhr-Termin, führt die Adresse des
     * 11-Uhr-Termins weiter auf ihn.
     *
     * @param array<int, array<string, mixed>> $events Aufsteigend nach Beginn und
     *                                                 ct_event_id, wie sie
     *                                                 EventRepository::findOnDate() ordnet.
     *
     * @return array<string, string> eventKey() => Zusatz, nur wo einer nötig ist
     */
    public static function suffixes(array $events): array
    {
        $timesBySlug = [];
        $suffixes = [];

        foreach ($events as $event) {
            $slug = self::forEvent($event);
            $time = self::time($event);

            if (isset($timesBySlug[$slug])) {
                $suffixes[self::eventKey($event)] = isset($timesBySlug[$slug][$time])
                    ? $time . '-' . (int) ($event['ct_event_id'] ?? 0)
                    : $time;
            }

            $timesBySlug[$slug][$time] = true;
        }

        return $suffixes;
    }

    /** Ein Vorkommnis, wie es der eindeutige Schlüssel der Tabelle benennt. */
    public static function eventKey(array $event): string
    {
        return (int) ($event['ct_event_id'] ?? 0) . ':' . (string) ($event['start_date'] ?? '');
    }

    /**
     * Ob ein Termin zu Uhrzeit und ID einer geparsten Adresse passt. Ohne
     * Zusatz passt jeder - der erste des Tages gewinnt dann beim Aufrufer.
     *
     * @param array{title: string, date: string, time?: string, event_id?: int} $parsed
     */
    public static function matchesSuffix(array $event, array $parsed): bool
    {
        if (isset($parsed['time']) && $parsed['time'] !== self::time($event)) {
            return false;
        }

        return !isset($parsed['event_id']) || $parsed['event_id'] === (int) ($event['ct_event_id'] ?? 0);
    }

    /**
     * Zerlegt einen Slug wieder in Titel-Slug und Datum (Y-m-d), dazu Uhrzeit
     * und Termin-ID, wo er sie trägt. Gibt null zurück, wenn er nicht dieser
     * Form entspricht.
     *
     * @return array{title: string, date: string, time?: string, event_id?: int}|null
     */
    public static function parse(string $slug): ?array
    {
        if (preg_match('/^(?<title>.+)-(?<d>\d{2})-(?<m>\d{2})-(?<y>\d{4})(?:-(?<time>(?:[01]\d|2[0-3])[0-5]\d)(?:-(?<id>\d{1,18}))?)?$/', $slug, $m) !== 1) {
            return null;
        }

        $day = (int) $m['d'];
        $month = (int) $m['m'];
        $year = (int) $m['y'];

        // Ohne diese Prüfung würde „sommerfest-31-02-2026" als gültige Anfrage
        // durchgehen und eine leere Datumsabfrage auslösen statt einer 404.
        if (!checkdate($month, $day, $year)) {
            return null;
        }

        $parsed = [
            'title' => $m['title'],
            'date' => sprintf('%04d-%02d-%02d', $year, $month, $day),
        ];

        if (isset($m['time'])) {
            $parsed['time'] = $m['time'];
        }

        if (isset($m['id'])) {
            $parsed['event_id'] = (int) $m['id'];
        }

        return $parsed;
    }

    /**
     * Prüft, ob ein Termin zu einem geparsten Titel-Slug gehört — über
     * denselben Weg, auf dem der Slug entstanden ist, statt über einen
     * Vergleich der Rohtitel.
     */
    public static function matchesTitle(array $event, string $titleSlug): bool
    {
        $slug = sanitize_title(self::baseTitle($event));

        return ($slug === '' ? 'termin' : $slug) === $titleSlug;
    }

    /**
     * Der Titel aus der API, nicht der angezeigte: Mit „Dienste im
     * Termintitel" trägt `title` den Namen des Predigers, und die Adresse
     * wechselte damit jede Woche. Zeilen von vor dem Update haben noch keinen
     * `base_title` und nehmen `title`.
     */
    public static function baseTitle(array $event): string
    {
        $base = (string) ($event['base_title'] ?? '');

        return $base !== '' ? $base : (string) ($event['title'] ?? '');
    }

    /** Die Uhrzeit des Beginns als „1100". */
    private static function time(array $event): string
    {
        $timestamp = strtotime((string) ($event['start_date'] ?? ''));

        return gmdate('Hi', $timestamp === false ? 0 : $timestamp);
    }

    private static function formatDate(string $startDate): string
    {
        $timestamp = strtotime($startDate);

        return gmdate(self::DATE_FORMAT, $timestamp === false ? 0 : $timestamp);
    }
}

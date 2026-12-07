<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

use ChurchToolsPlugin\Log;
use ChurchToolsPlugin\Settings;

/**
 * „Dienste im Termintitel": ChurchTools haengt bei Diensten mit „Ergaenzung
 * fuer Termin-Titel" fuer jede *zugesagte* Einteilung einen Text an den
 * Titel („Gottesdienst mit Max Muster"). Die REST-API liefert ihn nicht; der
 * oeffentliche iCal-Feed des Kalenders schon, im `SUMMARY`.
 *
 * Die Regel von ChurchTools wird nicht nachgebaut (keine Platzhalter, kein
 * /api/events) - uebernommen wird der SUMMARY des Feeds, und das nur, wenn er
 * den Titel aus der API *ergaenzt*. Ein Feed, der einen Titel ersetzt, aendert
 * nichts.
 *
 * Der Abruf geht ohne Anmeldung und nicht ueber Api\Client: Der Feed ist
 * oeffentlich, und der API-Key darf nirgends hin, wo er nicht gebraucht wird.
 * Der Host kommt aus den Einstellungen, nie aus dem Feed.
 */
final class ServiceTitles
{
    private const MAX_LENGTH = 255;

    /**
     * Die Adresse des Feeds, oder '' ohne Instanz oder bei einer `randomUrl`,
     * die nicht nur aus Buchstaben und Ziffern besteht (Allowlist: sie wird
     * in eine Adresse eingesetzt).
     */
    public static function feedUrl(string $baseUrl, string $randomUrl, int $calendarId): string
    {
        if ($baseUrl === '' || $calendarId <= 0 || preg_match('/^[A-Za-z0-9]+\z/', $randomUrl) !== 1) {
            return '';
        }

        return $baseUrl . '/?q=churchcal/ical&security=' . $randomUrl . '&id=' . $calendarId;
    }

    /**
     * Holt den Feed eines Kalenders und gibt UID => SUMMARY zurueck, oder
     * null, wenn das nicht ging. Das Protokoll nennt den Kalender und den
     * Fehler, nie die Adresse (`randomUrl` ist das Geheimnis des Feeds) und
     * nie einen Titel.
     *
     * @return array<string, string>|null
     */
    public static function fetch(int $calendarId, string $randomUrl): ?array
    {
        $url = self::feedUrl(Settings::getBaseUrl(), $randomUrl, $calendarId);

        if ($url === '') {
            Log::warning(Log::AREA_EVENTS, sprintf('Dienste im Termintitel: Kalender %d übersprungen, keine gültige Feed-Adresse.', $calendarId));

            return null;
        }

        $response = wp_remote_get($url, [
            'timeout' => 15,
            'redirection' => 0,
        ]);

        if (is_wp_error($response)) {
            Log::warning(Log::AREA_EVENTS, sprintf('Dienste im Termintitel: Feed von Kalender %d nicht abrufbar: %s', $calendarId, str_replace($randomUrl, '…', $response->get_error_message())));

            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);

        if ($code !== 200 || trim($body) === '') {
            Log::warning(Log::AREA_EVENTS, sprintf('Dienste im Termintitel: Feed von Kalender %d lieferte %s.', $calendarId, $code !== 200 ? 'Status ' . $code : 'keine Daten'));

            return null;
        }

        return self::parse($body);
    }

    /**
     * Liest UID und SUMMARY jedes VEVENT aus einem iCalendar-Text (RFC 5545):
     * gefaltete Zeilen werden zusammengefuegt, Parameter am Namen
     * (`SUMMARY;LANGUAGE=de:`) ueberlesen, die Escapes aufgeloest. Ein
     * VEVENT ohne UID oder ohne SUMMARY faellt weg; Eigenschaften verschachtelter
     * Bloecke (VALARM) zaehlen nicht.
     *
     * @return array<string, string> UID => SUMMARY
     */
    public static function parse(string $ics): array
    {
        $unfolded = (string) preg_replace('/\r\n[ \t]|\n[ \t]|\r[ \t]/', '', $ics);
        $summaries = [];
        $inEvent = false;
        $depth = 0;
        $uid = '';
        $summary = null;

        foreach (preg_split('/\r\n|\n|\r/', $unfolded) ?: [] as $line) {
            $upper = strtoupper(trim($line));

            if ($upper === 'BEGIN:VEVENT' && !$inEvent) {
                $inEvent = true;
                $depth = 0;
                $uid = '';
                $summary = null;
                continue;
            }

            if (!$inEvent) {
                continue;
            }

            if (str_starts_with($upper, 'BEGIN:')) {
                $depth++;
                continue;
            }

            if (str_starts_with($upper, 'END:')) {
                if ($depth > 0) {
                    $depth--;
                    continue;
                }

                if ($upper === 'END:VEVENT') {
                    if ($uid !== '' && $summary !== null) {
                        $summaries[$uid] = $summary;
                    }
                    $inEvent = false;
                }
                continue;
            }

            if ($depth > 0 || preg_match('/^(UID|SUMMARY)((?:;(?:"[^"]*"|[^";:])*)*):(.*)$/i', $line, $match) !== 1) {
                continue;
            }

            $value = trim(self::unescape($match[3]));

            if (strtoupper($match[1]) === 'UID') {
                $uid = $value;
            } else {
                $summary = $value;
            }
        }

        return $summaries;
    }

    /**
     * Der Titel, der angezeigt wird: der SUMMARY des Feeds, wenn er mit dem
     * Titel aus der API und einem Leerzeichen beginnt, sonst dieser. Auf 255
     * Zeichen gekuerzt (Spaltenbreite).
     */
    public static function titleFor(string $baseTitle, ?string $summary): string
    {
        if ($summary === null || $baseTitle === '' || !str_starts_with($summary, $baseTitle . ' ')) {
            return $baseTitle;
        }

        return rtrim(mb_substr($summary, 0, self::MAX_LENGTH));
    }

    private static function unescape(string $value): string
    {
        return (string) preg_replace_callback(
            '/\\\\(.)/s',
            static fn (array $match): string => $match[1] === 'n' || $match[1] === 'N' ? "\n" : $match[1],
            $value
        );
    }
}

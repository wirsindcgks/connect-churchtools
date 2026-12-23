<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Api\UnavailableException;
use Throwable;

/**
 * Was der Key in ChurchTools sieht - die Zeilen unter „Verbindung testen".
 *
 * Jeder Abruf ist einzeln abgesichert: Ein fehlendes Recht an einer Stelle
 * soll die uebrigen Zeilen nicht verschlucken. Nur wenn ChurchTools gar nicht
 * erreichbar ist, bricht die Pruefung ab (UnavailableException). Ausgegeben
 * werden Anzahlen, nie Namen; gespeichert und protokolliert wird nichts.
 */
final class ConnectionCheck
{
    /**
     * @return list<array{label: string, state: 'ok'|'none'|'error', detail: string}>
     */
    public static function run(Client $client, bool $postsEnabled): array
    {
        $rows = [
            self::counted(
                __('Kalender', 'churchtools-plugin'),
                static fn (): int => count($client->getCalendars()),
                __('keine sichtbar – dem Benutzer des Keys in ChurchTools Leserechte geben', 'churchtools-plugin')
            ),
            // Die Antwort nennt Ressourcen, nicht nur Raeume.
            self::counted(
                __('Räume und Ressourcen', 'churchtools-plugin'),
                static fn (): int => count($client->getResourceMasterdata()['resources']),
                __('keine sichtbar – nur nötig, wenn Räume als Ort dienen', 'churchtools-plugin')
            ),
            self::counted(
                __('Gruppen-Homepages', 'churchtools-plugin'),
                static fn (): int => count($client->getGroupHomepages()),
                __('keine sichtbar', 'churchtools-plugin')
            ),
            self::counted(
                __('Termin-Tags', 'churchtools-plugin'),
                static fn (): int => count($client->getAppointmentTags()),
                __('keine sichtbar', 'churchtools-plugin')
            ),
        ];

        // Solange der Abgleich aus ist, fragt das Plugin nicht nach Beitraegen.
        if ($postsEnabled) {
            $rows[] = self::row(
                __('Beiträge öffentlicher Gruppen', 'churchtools-plugin'),
                static fn (): array => $client->getPublicPosts(1) !== []
                    ? ['ok', __('abrufbar', 'churchtools-plugin')]
                    : ['none', __('keine vorhanden', 'churchtools-plugin')]
            );
        }

        return $rows;
    }

    /**
     * @param callable(): int $count
     *
     * @return array{label: string, state: 'ok'|'none'|'error', detail: string}
     */
    private static function counted(string $label, callable $count, string $noneDetail): array
    {
        return self::row($label, static function () use ($count, $noneDetail): array {
            $found = $count();

            return $found > 0
                /* translators: %d: number of entries the API key can see */
                ? ['ok', sprintf(__('%d sichtbar', 'churchtools-plugin'), $found)]
                : ['none', $noneDetail];
        });
    }

    /**
     * @param callable(): array{0: 'ok'|'none', 1: string} $check
     *
     * @return array{label: string, state: 'ok'|'none'|'error', detail: string}
     */
    private static function row(string $label, callable $check): array
    {
        try {
            [$state, $detail] = $check();
        } catch (UnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            return ['label' => $label, 'state' => 'error', 'detail' => $exception->getMessage()];
        }

        return ['label' => $label, 'state' => $state, 'detail' => $detail];
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Signup;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Api\UnavailableException;
use ChurchToolsPlugin\Log;
use Throwable;

/**
 * Der Stand der Anmeldegruppen, je Gruppe einmal - nicht je Vorkommnis: Eine
 * Serie traegt je Datum eine eigene Anmeldegruppe, aber mehrere Kacheln oder
 * eine Liste und ihr Popup zeigen dieselbe.
 *
 * Gefuellt im Terminabgleich (SyncEngine), also so alt wie dessen letzter
 * Lauf - wie die Plaetze der Gruppen. Die Anmeldeseite in ChurchTools zeigt
 * immer den echten Stand.
 *
 * Gespeichert wird nur, was Signup::normalize() benennt; keine Personen.
 */
final class SignupStore
{
    public const OPTION = 'ctp_signups';

    /** @var array<int, array<string, mixed>>|null */
    private static ?array $cache = null;

    /**
     * Holt den Stand aller genannten Anmeldegruppen neu und vergisst die
     * uebrigen - eine Gruppe, die kein Termin mehr nennt, braucht niemand.
     *
     * Ein Fehlschlag bei einer Gruppe laesst ihren letzten Stand stehen (eine
     * gestoerte Antwort darf den Bestand nicht leeren); ist ChurchTools ganz
     * weg, wird fuer den Rest gar nicht erst gefragt. Beides landet als eine
     * Warnung im Protokoll und haelt den Terminabgleich nicht an.
     *
     * @param int[] $groupIds
     *
     * @return int Zahl der Gruppen, deren Stand nicht geholt werden konnte
     */
    public static function refresh(Client $client, array $groupIds, string $baseUrl): int
    {
        $previous = self::all();
        $next = [];
        $failed = [];
        $unavailable = false;
        $lastError = '';

        foreach (array_values(array_unique(array_filter(array_map('intval', $groupIds), static fn (int $id): bool => $id > 0))) as $groupId) {
            if (!$unavailable) {
                try {
                    $signup = Signup::normalize($client->getPublicGroup($groupId), $baseUrl);

                    if ($signup !== null && $signup['id'] === $groupId) {
                        $next[$groupId] = $signup;
                        continue;
                    }
                } catch (UnavailableException $exception) {
                    $unavailable = true;
                    $lastError = Log::describe($exception);
                } catch (Throwable $exception) {
                    $lastError = Log::describe($exception);
                }
            }

            $failed[] = $groupId;

            if (isset($previous[$groupId])) {
                $next[$groupId] = $previous[$groupId];
            }
        }

        if ($failed !== []) {
            Log::warning(Log::AREA_EVENTS, 'Stand der Anmeldungen konnte nicht abgeglichen werden: ' . $lastError, [
                'groups' => count($failed),
            ]);
        }

        if ($next !== $previous) {
            update_option(self::OPTION, $next, false);
        }
        self::$cache = $next;

        return count($failed);
    }

    /**
     * Der gespeicherte Stand einer Anmeldegruppe, oder null.
     *
     * @return array<string, mixed>|null
     */
    public static function get(int $groupId): ?array
    {
        return $groupId > 0 ? (self::all()[$groupId] ?? null) : null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = get_option(self::OPTION, []);
            self::$cache = is_array($stored) ? $stored : [];
        }

        return self::$cache;
    }

    /** Fuer Tests und nach dem Loeschen der Option. */
    public static function flush(): void
    {
        self::$cache = null;
    }
}

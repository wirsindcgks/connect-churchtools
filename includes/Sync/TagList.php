<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Settings;

/**
 * Die Termin-Tags aus ChurchTools und die Auswahl darin (seit 2.3) - Zwilling
 * von ResourceList.
 *
 * Gespeichert wird je Termin nur die Liste seiner Tag-IDs (Spalte `tag_ids`,
 * siehe encodeIds()), und zwar *aller* Tags, nicht nur der angehakten: Ein
 * Haken im Reiter „Tags" wirkt dadurch sofort, ohne neuen Abgleich. Name und
 * Farbe stehen einmal hier in den Einstellungen und kommen bei jedem Sync
 * frisch aus ChurchTools - ein umbenannter Tag heisst auf der Website damit
 * von selbst neu.
 *
 * Auf der Website erscheint nur, was angehakt ist. Leer ist der Normalzustand:
 * Tags sind in ChurchTools oft interne Markierungen („Technik noetig"), und
 * nach dem Update soll keine Website ungefragt welche zeigen.
 */
final class TagList
{
    /** Wann die Liste zuletzt von ChurchTools geholt wurde - Statuszeile des Reiters. */
    public const FETCHED_OPTION = 'ctp_tags_fetched';

    /**
     * Die Farben, die ChurchTools einem Tag geben kann (Schema `TagBase`,
     * CT 3.139). `basic` heisst „keine eigene Farbe" - dann nimmt das
     * Kennzeichen die Akzentfarbe (Kalenderfarbe). Gespeichert wird nur ein
     * Wert aus dieser Liste; er wird im Frontend zum Teil eines
     * Klassennamens.
     */
    public const COLORS = [
        'accent', 'amber', 'basic', 'blue', 'constructive', 'critical', 'cyan', 'destructive', 'emerald',
        'error', 'fuchsia', 'gray', 'green', 'indigo', 'info', 'lime', 'magic', 'orange', 'pink', 'purple',
        'red', 'rose', 'sky', 'success', 'teal', 'violet', 'warning', 'yellow',
    ];

    /** Laenger wird kein Tag-Name - ChurchTools selbst erlaubt 100 Zeichen. */
    private const MAX_NAME_LENGTH = 100;

    /** Breite der Spalte `tag_ids` (Db\Installer). */
    private const MAX_ENCODED_LENGTH = 255;

    /**
     * Holt die Liste und schreibt sie zurueck, mit demselben Schutz gegen die
     * leere Antwort wie Kalender und Raeume: Kommt nichts zurueck, obwohl
     * Tags gespeichert sind, bleibt die Liste stehen - sonst naehme eine
     * einzige leere Antwort jeden Haken mit (siehe ResourceList::refresh()).
     *
     * @return array{status: 'empty', count: int, changed: false, message: string}|array{status: 'updated', count: int, changed: bool}
     */
    public static function refresh(Client $client): array
    {
        $remote = $client->getAppointmentTags();
        // Erst nach dem Abruf lesen: was waehrenddessen gespeichert wurde, bleibt.
        $settings = Settings::fresh();
        $existing = is_array($settings['tags'] ?? null) ? $settings['tags'] : [];
        $merged = self::merge($existing, $remote);

        if ($merged === [] && $existing !== []) {
            return [
                'status' => 'empty',
                'count' => count($existing),
                'changed' => false,
                'message' => __('ChurchTools hat keine Termin-Tags zurückgeliefert. Die gespeicherte Liste bleibt deshalb unverändert, damit die angehakten Tags nicht verloren gehen.', 'churchtools-plugin'),
            ];
        }

        $changed = $merged !== $existing;

        if ($changed) {
            // Am Sanitizer vorbei, der frisch geholte, noch unbekannte IDs
            // herausfiltern wuerde - wie bei Kalendern und Raeumen.
            Settings::writeUnsanitized(array_merge($settings, ['tags' => $merged]));
        }

        update_option(self::FETCHED_OPTION, current_time('mysql'));

        return [
            'status' => 'updated',
            'count' => count($merged),
            'changed' => $changed,
        ];
    }

    /**
     * Baut die Liste aus der Antwort neu auf; nur der Haken kommt aus dem
     * Bestand. Ein in ChurchTools geloeschter Tag verschwindet samt Haken.
     *
     * @param array<int|string, array<string, mixed>> $existing
     * @param array<int, mixed>                       $remoteTags
     *
     * @return array<int, array{name: string, color: string, enabled: bool}>
     */
    public static function merge(array $existing, array $remoteTags): array
    {
        $merged = [];

        foreach ($remoteTags as $tag) {
            if (!is_array($tag)) {
                continue;
            }

            $id = (int) ($tag['id'] ?? 0);
            $name = self::sanitizeName((string) ($tag['name'] ?? ''));

            if ($id <= 0 || $name === '') {
                continue;
            }

            $merged[$id] = [
                'name' => $name,
                'color' => self::sanitizeColor((string) ($tag['color'] ?? '')),
                'enabled' => (bool) ($existing[$id]['enabled'] ?? false),
            ];
        }

        uasort($merged, [self::class, 'compareByName']);

        return $merged;
    }

    /**
     * Die angehakten Tags, nach Namen sortiert - in dieser Reihenfolge stehen
     * sie am Termin und im Filter.
     *
     * @return array<int, array{id: int, name: string, color: string}>
     */
    public static function enabled(): array
    {
        $enabled = [];

        foreach (self::stored() as $id => $tag) {
            if (!empty($tag['enabled'])) {
                $enabled[$id] = [
                    'id' => $id,
                    'name' => (string) $tag['name'],
                    'color' => self::sanitizeColor((string) ($tag['color'] ?? '')),
                ];
            }
        }

        uasort($enabled, [self::class, 'compareByName']);

        return $enabled;
    }

    /**
     * @return int[]
     */
    public static function enabledIds(): array
    {
        return array_keys(self::enabled());
    }

    /**
     * Die angehakten Tags eines Termins, aus seiner Spalte `tag_ids` - in der
     * Reihenfolge von enabled(), nicht in der, in der ChurchTools sie nennt.
     *
     * @param array<int, array{id: int, name: string, color: string}>|null $enabled
     *        Fuer Schleifen ueber viele Termine einmal vorab gelesen.
     *
     * @return array<int, array{id: int, name: string, color: string}>
     */
    public static function forEvent(string $tagIds, ?array $enabled = null): array
    {
        $ids = array_flip(self::decodeIds($tagIds));

        if ($ids === []) {
            return [];
        }

        return array_values(array_filter(
            $enabled ?? self::enabled(),
            static fn (array $tag): bool => isset($ids[$tag['id']])
        ));
    }

    /**
     * Uebersetzt das Attribut `tags` (Namen oder IDs, kommagetrennt wie
     * `calendar`) in angehakte Tag-IDs.
     *
     * Leer heisst „nicht einschraenken" und gibt [] zurueck. Wurde etwas
     * genannt, aber nichts davon ist ein angehakter Tag, kommt [0] zurueck -
     * eine ID, die keinen Termin trifft. Wie bei den Kalendern: Eine engere
     * Frage darf nie mit einer breiteren Antwort beantwortet werden, und ein
     * abgewaehlter Tag ist keine Hintertuer.
     *
     * Namen werden ohne Gross-/Kleinschreibung verglichen; ein Tag-Name, der
     * nur aus Ziffern besteht, ist ueber seine ID zu nennen.
     *
     * @param string[] $refs
     *
     * @return int[]
     */
    public static function resolveRefs(array $refs): array
    {
        $refs = array_values(array_filter(
            array_map(static fn ($ref): string => trim((string) $ref), $refs),
            static fn (string $ref): bool => $ref !== ''
        ));

        if ($refs === []) {
            return [];
        }

        $enabled = self::enabled();
        $resolved = [];

        foreach ($refs as $ref) {
            if (ctype_digit($ref)) {
                if (isset($enabled[(int) $ref])) {
                    $resolved[] = (int) $ref;
                }
                continue;
            }

            foreach ($enabled as $tag) {
                if (mb_strtolower($tag['name']) === mb_strtolower($ref)) {
                    $resolved[] = $tag['id'];
                }
            }
        }

        $resolved = array_values(array_unique($resolved));

        return $resolved !== [] ? $resolved : [0];
    }

    /**
     * Schneidet eine Liste von Tag-IDs (aus dem Endpunkt, also aus dem Netz)
     * auf die angehakten zurueck. Leer bleibt leer („nicht einschraenken"),
     * blieb nichts uebrig, kommt [0] - siehe resolveRefs().
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    public static function enabledOnly(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // Erst nach der Leer-Pruefung: [0] heisst „nichts trifft" und darf
        // hier nicht zu „nicht einschraenken" werden.
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        $allowed = array_values(array_intersect($ids, self::enabledIds()));

        return $allowed !== [] ? $allowed : [0];
    }

    /**
     * Die Form der Spalte `tag_ids`: „,4,7," - mit Komma an beiden Enden,
     * damit eine Abfrage mit `LIKE '%,4,%'` genau die 4 trifft und nicht die
     * 14. Sortiert, damit dieselben Tags immer dieselbe Zeichenkette ergeben
     * (sonst galte ein Termin beim Abgleich als geaendert, nur weil ChurchTools
     * die Reihenfolge wechselt). Ohne Tags die leere Zeichenkette - der
     * Spaltenstandard, mit dem bestehende Zeilen nach dem Update dastehen.
     *
     * @param int[] $ids
     */
    public static function encodeIds(array $ids): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return '';
        }

        sort($ids);

        // Die Spalte ist VARCHAR(255) - gut 40 Tags an einem Termin. Was
        // darueber hinausgeht, faellt hier weg statt im Strict-Mode den
        // ganzen INSERT scheitern zu lassen (oder ohne ihn mitten in einer
        // ID abgeschnitten zu werden).
        $encoded = ',';
        foreach ($ids as $id) {
            if (strlen($encoded . $id . ',') > self::MAX_ENCODED_LENGTH) {
                break;
            }
            $encoded .= $id . ',';
        }

        return $encoded;
    }

    /**
     * @return int[]
     */
    public static function decodeIds(string $encoded): array
    {
        return array_values(array_filter(
            array_map('intval', explode(',', $encoded)),
            static fn (int $id): bool => $id > 0
        ));
    }

    public static function sanitizeColor(string $color): string
    {
        return in_array($color, self::COLORS, true) ? $color : 'basic';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function stored(): array
    {
        $tags = Settings::get()['tags'] ?? [];

        return is_array($tags) ? $tags : [];
    }

    private static function sanitizeName(string $name): string
    {
        return mb_substr(trim(wp_strip_all_tags($name)), 0, self::MAX_NAME_LENGTH);
    }

    /**
     * @param array{name: string} $a
     * @param array{name: string} $b
     */
    private static function compareByName(array $a, array $b): int
    {
        return strnatcasecmp($a['name'], $b['name']);
    }
}

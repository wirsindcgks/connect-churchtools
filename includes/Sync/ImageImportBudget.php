<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

use ChurchToolsPlugin\Log;

/**
 * Wie lange ein Lauf neue Bilder holen darf.
 *
 * Ohne Vorgabe wartet download_url() 300 Sekunden je Bild. Drei haengende
 * Bilder dauerten damit so lange, wie die Sperre des Abgleichs gilt
 * (RunLock::STALE_AFTER) - danach haette ein zweiter Lauf neben dem ersten
 * begonnen. Jetzt beginnt nach PER_RUN kein neuer Import mehr; was fehlt, holt
 * der naechste Lauf.
 *
 * PER_RUN ist bewusst nicht knapper: Ein echter Lauf mit vielen neuen Bildern
 * hat schon 77 Sekunden gebraucht.
 */
final class ImageImportBudget
{
    /** Sekunden je Download. */
    public const PER_IMAGE = 30;

    /** Sekunden, nach denen ein Lauf keinen weiteren Import beginnt. */
    public const PER_RUN = 120;

    /** @var callable(): float */
    private $clock;

    private float $startedAt;

    private int $skipped = 0;

    /** @param (callable(): float)|null $clock Sekunden; nur fuer Tests */
    public function __construct(?callable $clock = null)
    {
        // hrtime() und nicht microtime(): Eine gestellte Systemuhr soll das
        // Limit weder dehnen noch sofort ausloesen.
        $this->clock = $clock ?? static fn (): float => hrtime(true) / 1e9;
        $this->startedAt = ($this->clock)();
    }

    public function exhausted(): bool
    {
        return ($this->clock)() - $this->startedAt >= self::PER_RUN;
    }

    public function skip(): void
    {
        $this->skipped++;
    }

    /** Eine Zeile je Lauf, nicht je Bild. */
    public function logSkipped(): void
    {
        if ($this->skipped > 0) {
            Log::warning(Log::AREA_IMAGES, sprintf(
                'Zeitlimit für Bilder erreicht: %d Bilder folgen beim nächsten Abgleich.',
                $this->skipped
            ));
        }
    }

    /**
     * Dieselben Eintraege in zufaelliger Reihenfolge, Schluessel erhalten.
     *
     * Sonst stuenden haengende Bilder jedes Mal am selben Platz: Vier davon am
     * Anfang verbrauchen das ganze Limit, und alle dahinter kaemen nie dran.
     *
     * @template TKey of array-key
     * @template TValue
     * @param array<TKey, TValue> $items
     * @return array<TKey, TValue>
     */
    public static function shuffled(array $items): array
    {
        $keys = array_keys($items);
        shuffle($keys);
        $shuffled = [];

        foreach ($keys as $key) {
            $shuffled[$key] = $items[$key];
        }

        return $shuffled;
    }
}

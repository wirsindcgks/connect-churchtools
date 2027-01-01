<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

/**
 * Die Klassen einer Knopfleiste der Finder, wie sie schon im HTML stehen.
 *
 * Erst assets/js/frontend.js macht eine Reihe einzeilig. Bis dahin stuende sie
 * umgebrochen da, und der Inhalt darunter rutschte beim Laden nach oben. Der
 * Server gibt deshalb den Zustand mit, den das Skript gleich herstellt - das
 * entscheidet danach weiter selbst, anhand der gemessenen Breite.
 */
final class FinderStrip
{
    /** Geschaetzte Breite eines Zeichens in Pixeln (Versalien mit Sperrung). */
    private const CHAR_WIDTH = 9;

    /** Innenabstand, Rahmen und Zwischenraum je Knopf. */
    private const BUTTON_WIDTH = 34;

    /** Darueber ergaebe die Reihe am Handy drei Zeilen: rund zwei volle Breiten. */
    private const MANY_WIDTH = 720;

    /**
     * @param array<int|string, string> $labels    Beschriftungen aller Knoepfe der Reihe.
     * @param bool                      $singleRow Die Reihe bleibt immer einzeilig.
     */
    public static function classes(array $labels, bool $singleRow = false): string
    {
        $classes = 'ctp-events__finder-strip';

        if ($singleRow) {
            // `--start`: Vor dem ersten Schieben liegt links nichts.
            return $classes . ' ctp-events__finder-strip--nowrap ctp-events__finder-strip--scroll'
                . ' ctp-events__finder-strip--start';
        }

        $width = 0;

        foreach ($labels as $label) {
            $width += mb_strlen($label, 'UTF-8') * self::CHAR_WIDTH + self::BUTTON_WIDTH;
        }

        return $width > self::MANY_WIDTH ? $classes . ' ctp-events__finder-strip--many' : $classes;
    }
}

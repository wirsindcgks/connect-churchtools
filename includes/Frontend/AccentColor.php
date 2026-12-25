<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

/**
 * Macht aus einer Kalenderfarbe eine lesbare Schriftfarbe.
 *
 * Kalenderfarben kommen aus ChurchTools und reichen bis Hellgelb. Als Fläche,
 * Rand und Farbstreifen bleiben sie, wie sie sind (`--ctp-accent`); als Schrift
 * und Fokusrahmen steht daneben `--ctp-accent-text`, sobald der Kontrast nicht
 * reicht. Reicht er, wird nichts ausgegeben, und frontend.css nimmt die echte
 * Farbe.
 */
final class AccentColor
{
    /** WCAG 2.x, 1.4.3 (AA) für normale Schrift. */
    private const MIN_CONTRAST = 4.5;

    /**
     * Die stärkste Tönung, auf der Schrift in der Kalenderfarbe steht: das
     * Kalender-Label der Vorlage „Warm" (frontend.css). Wer dort mehr mischt,
     * zieht diesen Wert mit.
     */
    private const STRONGEST_TINT = 0.18;

    private const WHITE = '#ffffff';

    /** Der Ersatzwert von --ctp-accent in frontend.css, ohne Theme- und Kalenderfarbe. */
    private const DEFAULT_ACCENT = '#225bd8';

    private static ?string $ground = null;

    /**
     * Inline-Style für ein Element in der Farbe seines Kalenders. Leer ohne
     * Farbe; ein Wert, der kein '#rrggbb' ist, geht unverändert durch.
     *
     * @param string|null $ground Grund, auf dem die Schrift steht; null = Grundfarbe des Themes.
     */
    public static function style(string $color, ?string $ground = null): string
    {
        if ($color === '') {
            return '';
        }

        $style = '--ctp-accent:' . $color . ';';
        $text = self::textOn($color, $ground ?? self::ground());

        return $text === $color ? $style : $style . '--ctp-accent-text:' . $text . ';';
    }

    /**
     * Wie style(), für einen Knopf im Eventfinder: Er steht auf der Knopffläche
     * (weiß, auf dunklem Grund dieser) und ist gewählt mit der Farbe gefüllt.
     * Reicht die Knopffläche darauf nicht als Schrift, kommt eine Farbe dafür
     * dazu.
     */
    public static function buttonStyle(string $color, ?string $ground = null): string
    {
        $ground ??= self::ground();
        $button = self::isDark($ground) ? $ground : self::WHITE;
        $style = self::style($color, $button);

        if (!self::isHex($color) || self::contrast($color, $button) >= self::MIN_CONTRAST) {
            return $style;
        }

        // Weiß oder Schwarz reicht immer; Schwarz nur, wo der Ton der übrigen
        // Bedienelemente knapp nicht genügt.
        foreach ([self::WHITE, '#111827', '#000000'] as $label) {
            if (self::contrast($color, $label) >= self::MIN_CONTRAST) {
                return $style . '--ctp-accent-on:' . $label . ';';
            }
        }

        return $style;
    }

    /**
     * Was frontend.css auf dunklem Grund zusätzlich braucht: Knöpfe auf dem
     * Grund statt auf Weiß (ihre Schrift ist dort hell), hellere Tags und einen
     * helleren Ersatzwert für --ctp-accent. Auf hellem Grund nichts.
     *
     * @return array<string, string>
     */
    public static function groundVariables(string $ground): array
    {
        if (!self::isDark($ground)) {
            return [];
        }

        // Der Ersatzwert färbt auch die Tönung unter sich selbst: aufhellen,
        // bis er darauf ebenfalls reicht.
        $accent = self::DEFAULT_ACCENT;
        while (($lighter = self::textOn($accent, $ground)) !== $accent) {
            $accent = $lighter;
        }

        return ['--ctp-button-ground' => $ground, '--ctp-tag-lift' => '50%', '--ctp-accent-default' => $accent];
    }

    private static function isDark(string $ground): bool
    {
        return self::isHex($ground) && self::contrast($ground, self::WHITE) > self::contrast($ground, '#000000');
    }

    /**
     * Die Farbe selbst, wenn sie auf $ground lesbar ist, sonst so weit
     * abgedunkelt (auf dunklem Grund: aufgehellt) wie nötig. Gerechnet gegen
     * den blanken Grund und gegen dessen stärkste Tönung.
     */
    public static function textOn(string $color, string $ground): string
    {
        if (!self::isHex($color) || !self::isHex($ground)) {
            return $color;
        }

        $tinted = self::mix($color, $ground, self::STRONGEST_TINT);
        $target = self::isDark($ground) ? self::WHITE : '#000000';

        for ($percent = 0; $percent < 100; $percent++) {
            $candidate = $percent === 0 ? $color : self::mix($target, $color, $percent / 100);

            if (
                self::contrast($candidate, $ground) >= self::MIN_CONTRAST
                && self::contrast($candidate, $tinted) >= self::MIN_CONTRAST
            ) {
                return $candidate;
            }
        }

        return $target;
    }

    /** Kontrastverhältnis nach WCAG, 1 bis 21. */
    public static function contrast(string $one, string $other): float
    {
        $lighter = max(self::luminance($one), self::luminance($other));
        $darker = min(self::luminance($one), self::luminance($other));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * Die Grundfarbe des Themes, dieselbe wie --ctp-color-surface in
     * frontend.css (Palettenfarbe „base"). Ohne sie, oder in einer Schreibweise
     * außer '#rrggbb', gilt Weiß.
     */
    public static function ground(): string
    {
        if (self::$ground === null) {
            self::$ground = function_exists('wp_get_global_settings')
                ? self::groundFromPalette((array) wp_get_global_settings(['color', 'palette']))
                : self::WHITE;
        }

        return self::$ground;
    }

    /** Für Tests: Der Grund gilt sonst für die ganze Anfrage. */
    public static function reset(): void
    {
        self::$ground = null;
    }

    /**
     * @param array<mixed> $palette Wie von wp_get_global_settings(): je Herkunft eine Liste von Farben.
     */
    public static function groundFromPalette(array $palette): string
    {
        // Reihenfolge wie beim Ausgeben in WordPress: die spätere Herkunft gewinnt.
        foreach (['custom', 'theme', 'default'] as $origin) {
            foreach ((array) ($palette[$origin] ?? []) as $entry) {
                if (is_array($entry) && ($entry['slug'] ?? '') === 'base') {
                    $color = strtolower((string) ($entry['color'] ?? ''));
                    $color = (string) preg_replace('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', '#$1$1$2$2$3$3', $color);

                    return self::isHex($color) ? $color : self::WHITE;
                }
            }
        }

        return self::WHITE;
    }

    private static function isHex(string $color): bool
    {
        return (bool) preg_match('/^#[0-9a-f]{6}$/i', $color);
    }

    /** $share von $color, der Rest von $base - wie color-mix(in srgb, …). */
    private static function mix(string $color, string $base, float $share): string
    {
        $mixed = '#';
        foreach ([1, 3, 5] as $offset) {
            $value = hexdec(substr($color, $offset, 2)) * $share + hexdec(substr($base, $offset, 2)) * (1 - $share);
            $mixed .= sprintf('%02x', (int) round($value));
        }

        return $mixed;
    }

    private static function luminance(string $color): float
    {
        $channels = [];
        foreach ([1, 3, 5] as $offset) {
            $value = hexdec(substr($color, $offset, 2)) / 255;
            $channels[] = $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}

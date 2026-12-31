<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

/**
 * Der Slug einer Einzelseite mit fester Nummer: `<name>-<id>`. Die ID aus
 * ChurchTools haelt die Adresse ueber eine Umbenennung hinweg gueltig, der
 * Name davor ist nur zum Lesen (Termine haben ihren eigenen Slug, siehe
 * EventSlug).
 */
final class DetailSlug
{
    /**
     * WordPress kodiert nichtlateinische Zeichen als %xx. Der Slug muss reines
     * ASCII sein: Sonst vergliche man spaeter kodiert mit dekodiert und leitete
     * endlos weiter.
     */
    public static function build(string $title, int $id, string $fallback): string
    {
        $slug = (string) preg_replace('/%[0-9a-f]{0,2}/i', '', sanitize_title($title));
        $slug = trim((string) preg_replace('/-+/', '-', $slug), '-');

        return ($slug !== '' ? $slug : $fallback) . '-' . $id;
    }

    /**
     * Eine reine Zahl ist die Seitennummer eines langen Seiteninhalts und
     * gehoert WordPress.
     *
     * @return array{title: string, id: int}|null
     */
    public static function parse(string $slug): ?array
    {
        if (preg_match('/^(.+)-([1-9]\d{0,17})\z/', $slug, $match) !== 1) {
            return null;
        }

        return ['title' => $match[1], 'id' => (int) $match[2]];
    }
}

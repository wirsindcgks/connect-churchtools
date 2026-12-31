<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

/**
 * Das Feld „Link" eines Termins (`appointment.base.link`), so wie es Besucher
 * brauchen koennen.
 *
 * Eingetragen wird es in ChurchTools von Hand, und haeufig ist es die Adresse
 * aus der eigenen Adresszeile - etwa `/groups/31/dashboard`. Wer nicht
 * angemeldet ist, landet dort auf der Anmeldemaske (nachgesehen am
 * 2026-09-01). Von Adressen, unter denen ChurchTools-Instanzen liegen, gilt
 * deshalb nur, was ohne Anmeldung zu lesen ist; umgeschrieben wird nichts, ob
 * eine Gruppe eine oeffentliche Seite hat, weiss das Plugin hier nicht.
 */
final class EventLink
{
    /** Breite der Spalte `link_url`. Ein gekuerzter Link waere ein anderer. */
    public const MAX_LENGTH = 1000;

    /** Hosts von ChurchTools-Instanzen, auch fremder: Deren interne Seiten nuetzen Besuchern genauso wenig. */
    private const INSTANCE_HOST = '/\.(?:church|krz)\.tools\z/';

    /**
     * Die Seiten einer Instanz, die ohne Anmeldung etwas zeigen: Gruppe und
     * Gruppen-Homepage. Ohne Punkt und Prozent, sonst fuehrte `/../` woandershin.
     */
    private const PUBLIC_PATH = '~^/(?:publicgroup|grouphomepage)/[A-Za-z0-9][\w/-]*\z~';

    /** Die Adresse fuer den Knopf „Weitere Informationen", oder '' fuer keinen. */
    public static function forVisitors(mixed $link): string
    {
        $url = is_string($link) ? trim($link) : '';

        if ($url === '' || mb_strlen($url) > self::MAX_LENGTH || preg_match('/[\s\x00-\x1f\x7f]/', $url) === 1) {
            return '';
        }

        $parts = wp_parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        // Zugangsdaten in der Adresse: `https://gemeinde.de@example.org/`
        // fuehrt woandershin, als es aussieht.
        if ($host === '' || str_contains($host, '%') || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || isset($parts['user'])) {
            return '';
        }

        if (preg_match(self::INSTANCE_HOST, rtrim($host, '.')) === 1 && preg_match(self::PUBLIC_PATH, (string) ($parts['path'] ?? '')) !== 1) {
            return '';
        }

        return $url;
    }
}

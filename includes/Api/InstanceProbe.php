<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Api;

use ChurchToolsPlugin\Settings;

/**
 * Antwortet unter einer eingetippten Adresse ein ChurchTools?
 *
 * Bewusst ohne Key und deshalb nicht ueber Client: Der Key soll erst an eine
 * Adresse gehen, von der feststeht, dass sie stimmt. `/api/info` antwortet
 * auch ohne Anmeldung (am 2027-01-02 gemessen, CT 3.140.2); gelesen werden nur
 * `version` und `siteName`, gespeichert wird nichts.
 */
final class InstanceProbe
{
    /** Kuerzer als im Client: Hier wartet jemand vor dem Formular. */
    private const TIMEOUT = 8;

    private const MAX_NAME_LENGTH = 80;

    /**
     * @param string $baseUrl aus Settings::buildBaseUrl(), also nur Hosts aus Settings::INSTANCE_DOMAINS
     * @return array{ok: bool, message: string}
     */
    public static function run(string $baseUrl): array
    {
        $response = wp_remote_get($baseUrl . '/api/info', [
            'headers' => ['Accept' => 'application/json'],
            'timeout' => self::TIMEOUT,
            'redirection' => 0,
        ]);

        if (is_wp_error($response)) {
            return self::failed(self::unavailableMessage());
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code >= 300 && $code < 400) {
            $host = self::movedTo($baseUrl, wp_remote_retrieve_header($response, 'location'));

            return self::failed($host !== null
                ? sprintf(
                    /* translators: %s: host name ChurchTools redirects to */
                    __('Dieses ChurchTools liegt unter „%s“. Bitte diese Adresse eintragen.', 'churchtools-plugin'),
                    $host
                )
                : self::notFoundMessage());
        }

        if (in_array($code, UnavailableException::STATUS_CODES, true) || $code === 429 || $code >= 500) {
            return self::failed(self::unavailableMessage());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || !is_array($body) || !isset($body['version'])) {
            return self::failed(self::notFoundMessage());
        }

        $name = is_string($body['siteName'] ?? null) ? mb_substr(sanitize_text_field($body['siteName']), 0, self::MAX_NAME_LENGTH) : '';

        return [
            'ok' => true,
            'message' => $name !== ''
                /* translators: %s: name of the ChurchTools site */
                ? sprintf(__('ChurchTools gefunden: %s', 'churchtools-plugin'), $name)
                : __('ChurchTools gefunden', 'churchtools-plugin'),
        ];
    }

    /**
     * Der Host, unter dem dieselbe Instanz liegt, wenn eine Weiterleitung
     * dorthin zeigt: derselbe Name unter einer anderen Domain der Liste (am
     * 2026-12-31 gemessen: church.tools auf krz.tools).
     *
     * Der Name muss gleich sein. Einen unbekannten schickt ChurchTools auf
     * seine Suche `find.church.tools` (am 2027-01-02 gemessen), und die sieht
     * sonst selbst wie eine Instanz aus.
     *
     * @param string|string[] $location
     */
    public static function movedTo(string $baseUrl, string|array $location): ?string
    {
        $from = strtolower((string) wp_parse_url($baseUrl, PHP_URL_HOST));
        $target = is_string($location) ? strtolower((string) wp_parse_url($location, PHP_URL_HOST)) : '';

        if ($target === $from || Settings::instanceFromHost($target) === null) {
            return null;
        }

        return explode('.', $target)[0] === explode('.', $from)[0] ? $target : null;
    }

    /** @return array{ok: bool, message: string} */
    private static function failed(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    private static function notFoundMessage(): string
    {
        return __('Unter dieser Adresse antwortet kein ChurchTools. Bitte die Schreibweise prüfen.', 'churchtools-plugin');
    }

    private static function unavailableMessage(): string
    {
        return __('Diese Adresse ist gerade nicht erreichbar. Bitte die Schreibweise prüfen oder es später erneut versuchen.', 'churchtools-plugin');
    }
}

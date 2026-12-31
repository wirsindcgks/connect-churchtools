<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Address;
use ChurchToolsPlugin\Sync\ChurchAddress;

/**
 * Der Kartenlink am Ort (Einstellung `map_link_enabled`): eine gewoehnliche
 * Adresse zu Google Maps. Eingebettet wird nichts, Google erfaehrt vom
 * Besucher erst, wenn er klickt.
 *
 * Einen Link gibt es nur zu einer Anschrift, die ChurchTools in Teilen kennt.
 * Eine blosse Ortsangabe („Gemeindehaus") faende auf der Karte irgendeinen Ort.
 */
final class MapLink
{
    private const SEARCH_URL = 'https://www.google.com/maps/search/?api=1&query=';

    /** @param array<string, mixed> $event Eine Zeile der Termintabelle */
    public static function forEvent(array $event): string
    {
        if (trim((string) ($event['location'] ?? '')) === '') {
            return '';
        }

        // Ein gebuchter Raum liegt im Haus der Gemeinde, sonst sagt die
        // Adresse des Termins selbst, wo er ist (wie EventSchema::place()).
        if (!empty($event['location_at_church'])) {
            return self::forAddress(ChurchAddress::get());
        }

        $address = json_decode((string) ($event['location_data'] ?? ''), true);

        return is_array($address) ? self::forAddress($address) : '';
    }

    /**
     * Mit Strasse die Anschrift samt Namen, denn damit zeigt Google den Ort
     * selbst und nicht nur einen Punkt. Ohne Strasse die Koordinaten.
     *
     * @param array<string, mixed> $address Felder wie in Address
     */
    public static function forAddress(array $address): string
    {
        $query = '';

        if (trim((string) ($address['street'] ?? '')) !== '') {
            $query = implode(', ', array_filter(
                [trim((string) ($address['name'] ?? '')), Address::postalLine($address)],
                static fn (string $part): bool => $part !== ''
            ));
        } elseif (is_numeric($address['latitude'] ?? null) && is_numeric($address['longitude'] ?? null)) {
            $query = $address['latitude'] . ',' . $address['longitude'];
        }

        return $query === '' ? '' : self::SEARCH_URL . rawurlencode($query);
    }
}

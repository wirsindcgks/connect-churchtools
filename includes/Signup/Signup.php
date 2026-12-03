<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Signup;

/**
 * Die Anmeldung zu etwas in ChurchTools: Anmeldegruppe, Plaetze, Status,
 * Knopf. Termine nutzen sie seit 2.1 (die Anmeldegruppe eines Vorkommnisses),
 * die Gruppen teilen sich mit ihr die Plaetze-Texte - Logik fuer Plaetze und
 * Status steht nur hier (plan.md, „2.1 – Anmeldung am Termin").
 *
 * Reine Rechnung ohne WordPress-Zustand; gespeichert wird in SignupStore.
 */
final class Signup
{
    /**
     * Bis zu dieser Zahl nennt der Hinweis die freien Plaetze genau, darueber
     * „10+": „Noch 52 Plaetze frei" liest sich eher nach einer leeren Gruppe
     * als nach einem Anlass, sich anzumelden.
     */
    public const PLACES_EXACT_UP_TO = 10;

    /** Angemeldet werden kann; Plaetze frei oder ohne Hoechstzahl. */
    public const STATUS_OPEN = 'open';

    /** Voll, aber die Warteliste nimmt noch jemanden auf. */
    public const STATUS_WAITINGLIST = 'waitinglist';

    /** Voll und keine (freie) Warteliste - der Knopf bleibt stehen, aber gesperrt. */
    public const STATUS_FULL = 'full';

    /** Nichts anzubieten: nicht oeffentlich, nicht aktiv, abgelaufen, geschlossen. */
    public const STATUS_CLOSED = 'closed';

    /**
     * Die Bedingungen aus `signUpConditions`, die die *Gruppe* betreffen und
     * deshalb fuer jeden Besucher gelten. Die anderen dort (`canSignUp`,
     * `canSignUpAsNewPerson`, …) beziehen sich mit Key auf den API-Benutzer
     * und sagen ueber einen Besucher nichts - die Testinstanz meldete mit Key
     * den API-Benutzer selbst als anmeldbare Person (2026-12-03).
     */
    private const OPEN_CONDITIONS = ['groupIsPublic', 'groupIsActive', 'groupIsOpenForMembers', 'endDateNotPassed'];

    /**
     * Die Felder, die die Anmeldung braucht, aus der Antwort von
     * `/publicgroups/{id}` - nur benannte, nur gruppenbezogene. `signUpPersons`
     * nennt mit Key den API-Benutzer samt Familie und wird nie angefasst.
     *
     * Freie Plaetze wie bei den Gruppen (Groups\GroupSync::normalizeGroup()):
     * Hoechstzahl minus Mitglieder minus offene Anfragen. `maxMemberCount`
     * `null` heisst unbegrenzt - dann gibt es keine Zahl und keinen Hinweis.
     *
     * @param array<string, mixed> $group
     *
     * @return array{id: int, open: bool, full: bool, waitinglist: bool, max_members: ?int, free_places: ?int, url: string}|null
     */
    public static function normalize(array $group, string $baseUrl): ?array
    {
        $id = (int) ($group['id'] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $conditions = is_array($group['signUpConditions'] ?? null) ? $group['signUpConditions'] : [];

        $open = true;
        foreach (self::OPEN_CONDITIONS as $condition) {
            // Fehlt eine Bedingung ganz, gilt sie als nicht erfuellt: Eine
            // aeltere oder andere ChurchTools-Fassung soll keinen Knopf zu
            // einer Anmeldung bekommen, deren Oeffentlichkeit niemand bestaetigt.
            if (($conditions[$condition] ?? false) !== true) {
                $open = false;
            }
        }

        $maxMembers = (int) ($group['maxMemberCount'] ?? 0);
        $taken = (int) ($group['currentMemberCount'] ?? 0) + (int) ($group['requestedSeatsCount'] ?? 0);
        $freePlaces = $maxMembers > 0 ? max(0, $maxMembers - $taken) : null;

        // Beide Wege zu „voll": die eigene Rechnung und ChurchTools' Urteil.
        // Weichen sie ab, gilt das vorsichtigere.
        $full = ($freePlaces !== null && $freePlaces <= 0) || ($conditions['groupIsNotFull'] ?? true) === false;

        return [
            'id' => $id,
            'open' => $open,
            'full' => $full,
            'waitinglist' => !empty($group['allowWaitinglist']) && ($conditions['groupHasSpaceOnWaitinglist'] ?? true) !== false,
            'max_members' => $maxMembers > 0 ? $maxMembers : null,
            'free_places' => $freePlaces,
            'url' => self::url($baseUrl, $id),
        ];
    }

    /**
     * Die oeffentliche Anmeldeseite einer Gruppe. Nicht `frontendUrl` aus der
     * Antwort: Die zeigt auf `/groups/{id}`, die interne Ansicht, die
     * Besucher ohne Anmeldung nicht sehen.
     */
    public static function url(string $baseUrl, int $groupId): string
    {
        return trailingslashit($baseUrl) . 'publicgroup/' . $groupId;
    }

    /**
     * Was mit der Anmeldung gerade geht - siehe die STATUS_-Konstanten.
     *
     * @param array<string, mixed> $signup aus normalize()
     */
    public static function status(array $signup): string
    {
        if (empty($signup['open'])) {
            return self::STATUS_CLOSED;
        }

        if (!empty($signup['full'])) {
            return !empty($signup['waitinglist']) ? self::STATUS_WAITINGLIST : self::STATUS_FULL;
        }

        return self::STATUS_OPEN;
    }

    /**
     * „Noch 3 Plätze frei", „10+ Plätze frei", „Ausgebucht – Warteliste",
     * „Ausgebucht" - fuer Gruppen und Termine derselbe Text. Leer ohne
     * Hoechstzahl: Dann gibt es nichts, was knapp werden koennte.
     *
     * Zwei Saetze statt der Plural-Funktion von WordPress: bin/make-pot.php
     * kennt keine Plurale und bricht schon ab, wenn ihr Name mit Klammern in
     * einem Kommentar steht.
     *
     * @param array<string, mixed> $signup `max_members`, `free_places`,
     *        `waitinglist` - so tragen es Gruppen und Anmeldungen
     */
    public static function placesLabel(array $signup): string
    {
        if (($signup['max_members'] ?? null) === null || ($signup['free_places'] ?? null) === null) {
            return !empty($signup['full']) ? self::fullLabel($signup) : '';
        }

        $free = (int) $signup['free_places'];

        if ($free <= 0 || !empty($signup['full'])) {
            return self::fullLabel($signup);
        }

        if ($free === 1) {
            return __('Noch 1 Platz frei', 'churchtools-plugin');
        }

        if ($free > self::PLACES_EXACT_UP_TO) {
            /* translators: %d: threshold above which the exact number of free places is not shown (10) */
            return sprintf(__('%d+ Plätze frei', 'churchtools-plugin'), self::PLACES_EXACT_UP_TO);
        }

        /* translators: %d: number of free places in a group (2 to 10) */
        return sprintf(__('Noch %d Plätze frei', 'churchtools-plugin'), $free);
    }

    /**
     * Die Verfuegbarkeit fuer die strukturierten Daten (schema.org `Offer`):
     * `InStock` mit genug Plaetzen oder ohne Hoechstzahl, `LimitedAvailability`
     * ab PLACES_EXACT_UP_TO abwaerts und auf der Warteliste, `SoldOut` voll.
     * Leer, wenn es nichts anzubieten gibt.
     *
     * @param array<string, mixed> $signup aus normalize()
     */
    public static function availability(array $signup): string
    {
        return match (self::status($signup)) {
            self::STATUS_OPEN => ($signup['free_places'] ?? null) !== null && (int) $signup['free_places'] <= self::PLACES_EXACT_UP_TO
                ? 'https://schema.org/LimitedAvailability'
                : 'https://schema.org/InStock',
            self::STATUS_WAITINGLIST => 'https://schema.org/LimitedAvailability',
            self::STATUS_FULL => 'https://schema.org/SoldOut',
            default => '',
        };
    }

    /** @param array<string, mixed> $signup */
    private static function fullLabel(array $signup): string
    {
        return !empty($signup['waitinglist'])
            ? __('Ausgebucht – Warteliste', 'churchtools-plugin')
            : __('Ausgebucht', 'churchtools-plugin');
    }
}

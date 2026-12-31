<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Api;

use ChurchToolsPlugin\Settings;
use DateTimeInterface;
use RuntimeException;

/**
 * Thin wrapper around the ChurchTools REST API.
 *
 * Verified against the live OpenAPI spec at {instance}/system/runtime/swagger/openapi.json:
 * auth header is `Authorization: Login <token>`, all routes are relative to `/api`,
 * array params are sent repeated as `name[]=a&name[]=b`, and error bodies on 4xx are
 * plain text (e.g. "Session expired!"), not JSON.
 */
final class Client
{
    /**
     * Zeichen, die von einem Fehlerkoerper in die persistierte Fehlermeldung
     * uebernommen werden - genug fuer jede echte Meldung dieser API, zu wenig
     * fuer eine komplette HTML-Fehlerseite.
     */
    private const MAX_ERROR_LENGTH = 300;

    /** So lang darf eine Meldung sein, ohne dass SyncHealthNotice::shorten() sie abschneidet. */
    private const MAX_MESSAGE_LENGTH = 200;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {
    }

    /**
     * Recommended way to verify a base URL + API key pair: returns the authenticated
     * person, or throws on a 401 — unlike a bare /whoami call, which silently falls
     * back to the anonymous public user instead of failing on an invalid key.
     */
    public function whoami(): array
    {
        return $this->request('GET', '/api/whoami', ['only_allow_authenticated' => 'true']);
    }

    public function getCalendars(): array
    {
        return $this->request('GET', '/api/calendars');
    }

    /**
     * Die Vorkommnisse der Kalender im Zeitraum.
     *
     * `include[]=group` haengt an jedes Vorkommnis seine Anmeldegruppe - als
     * `group` oben in der Huelle neben `appointment`, nicht im Termin selbst;
     * ohne Anmeldung `null`. ChurchTools meldet sie nur, wenn die Gruppe
     * sichtbar geschaltet ist, auch mit Key (an der Testinstanz am 2026-12-03
     * nachgesehen). Die Huelle traegt dabei die Gruppenbeschreibung mit -
     * samt Erwaehnungen mit Personen-ID -, SyncEngine::mapOccurrence() nimmt
     * daraus nur die ID.
     *
     * `include[]=tags` haengt die Tags des Termins ebenso oben an die Huelle
     * (`tags`, eine Liste `{id, name, description, color, count}`, ohne Tags
     * `[]`; an der Testinstanz am 2026-12-03 nachgesehen). Gespeichert werden
     * davon nur die IDs, Name und Farbe kommen aus getAppointmentTags().
     */
    public function getEvents(array $calendarIds, DateTimeInterface $from, DateTimeInterface $to): array
    {
        return $this->request('GET', '/api/calendars/appointments', [
            'calendar_ids' => $calendarIds,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'include' => ['group', 'tags'],
        ]);
    }

    /**
     * Alle Termin-Tags der Instanz, auch ungenutzte, nach Namen sortiert -
     * die Liste fuer die Auswahl im Reiter „Tags" (Sync\TagList).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAppointmentTags(): array
    {
        return $this->request('GET', '/api/tags/appointment');
    }

    /**
     * Die oeffentliche Ansicht einer Gruppe - das, was die Anmeldeseite
     * `/publicgroup/{id}` in ChurchTools zeigt: Plaetze, Warteliste, ob
     * angemeldet werden kann.
     *
     * Mit Key gilt ein Teil davon fuer den *API-Benutzer*: `signUpPersons`
     * nennt ihn selbst (samt Familie), `canSignUp` und die
     * personenbezogenen `signUpConditions` beziehen sich auf ihn. Uebernommen
     * wird davon nichts - Signup\Signup::normalize() nimmt nur benannte,
     * gruppenbezogene Felder.
     *
     * @return array<string, mixed>
     */
    public function getPublicGroup(int $groupId): array
    {
        if ($groupId <= 0) {
            throw new RuntimeException(__('Ungültige Gruppen-ID.', 'churchtools-plugin'));
        }

        return $this->request('GET', '/api/publicgroups/' . $groupId);
    }

    /**
     * Die Grundeinstellungen der Instanz. Gebraucht wird davon nur `brand` -
     * der Name, unter dem die Gemeinde ChurchTools zeigt.
     *
     * Die Antwort steht ohne `data`-Huelle oben (am 2026-12-03 an der
     * Testinstanz gelesen); wie bei getInfo() haelt `version` sie gegen eine
     * Fehlerseite mit HTTP 200. `/api/info` selbst kennt `brand` nicht.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $rawBody = $this->send('GET', '/api/config');
        $body = json_decode($rawBody, true);

        if (!is_array($body) || !isset($body['version'])) {
            throw new RuntimeException(sprintf(
                /* translators: %s: shortened beginning of the unexpected response body */
                __('Unerwartete Antwort von /api/config (kein „version“-Feld): %s', 'churchtools-plugin'),
                self::excerpt($rawBody)
            ));
        }

        return $body;
    }

    /**
     * Ressourcen und Ressourcentypen der Instanz in einem Aufruf - die API
     * liefert beides zusammen, und ohne die Typen laesst sich ein Raum nicht von
     * einem Gegenstand unterscheiden (jede Ressource nennt nur ihre
     * `resourceTypeId`).
     *
     * Zugriff haengt nicht am Modulrecht `churchresource.view`, sondern an der
     * Freigabe einzelner Ressourcen (`view resource`) - ein Key ohne jede
     * Freigabe bekommt hier leere Listen statt eines Fehlers.
     *
     * @return array{resources: array, resourceTypes: array}
     */
    public function getResourceMasterdata(): array
    {
        $masterdata = $this->request('GET', '/api/resource/masterdata');

        return [
            'resources' => is_array($masterdata['resources'] ?? null) ? $masterdata['resources'] : [],
            'resourceTypes' => is_array($masterdata['resourceTypes'] ?? null) ? $masterdata['resourceTypes'] : [],
        ];
    }

    /**
     * Raumbuchungen im Zeitfenster. `resource_ids` ist Pflicht - ohne sie
     * antwortet die API mit 400 („Die Eingabe muss ein Array sein.") -, ein
     * leerer Aufruf waere also nur ein teurer Fehler.
     *
     * Die Buchungen kommen in derselben Huelle wie Termine (`base` fuer die
     * Serie, `calculated` fuer das einzelne Vorkommnis) und tragen in
     * `base.appointmentId` den Termin, zu dem sie gehoeren.
     */
    public function getBookings(array $resourceIds, DateTimeInterface $from, DateTimeInterface $to): array
    {
        if ($resourceIds === []) {
            return [];
        }

        return $this->request('GET', '/api/bookings', [
            'resource_ids' => $resourceIds,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ]);
    }

    /**
     * Name und Anschrift der Gemeinde, wie ChurchTools sie selbst fuehrt.
     *
     * Die Antwort steckt *nicht* in einem `data`-Feld, sondern liegt flach
     * (`build`, `version`, `siteName`, `address`; am 2026-09-12 an der echten
     * Instanz nachgesehen). request() wuerde sie deshalb als „keine Antwort
     * dieser API" verwerfen.
     *
     * Bis 1.26.0 ging dieser Aufruf ohne Key, weil ein abgelaufener Key hier
     * 401 lieferte, die oeffentliche Anschrift aber ohne Header erreichbar
     * war. Seit der Entscheidung, alles ueber die Anmeldung an die API zu
     * loesen (Sicherheits-Review 2026-09-14), geht er mit: Ein ungueltiger
     * Key soll auffallen und nicht an einer Stelle umgangen werden. Mit
     * gueltigem Key antwortet die Instanz hier ebenso mit Anschrift.
     *
     * Statt `data` haelt hier `version` die Antwort gegen eine Fehlerseite mit
     * HTTP 200: `address` taugt nicht dafuer, eine Gemeinde ohne gepflegte
     * Anschrift ist ein gueltiger Fall.
     */
    public function getInfo(): array
    {
        $rawBody = $this->send('GET', '/api/info');
        $body = json_decode($rawBody, true);

        if (!is_array($body) || !isset($body['version'])) {
            throw new RuntimeException(sprintf(
                /* translators: %s: shortened beginning of the unexpected response body */
                __('Unerwartete Antwort von /api/info (kein „version“-Feld): %s', 'churchtools-plugin'),
                self::excerpt($rawBody)
            ));
        }

        return $body;
    }

    /**
     * Die Gruppen-Homepages der Instanz.
     *
     * Die Eintraege tragen den Hash nicht als eigenes Feld, sondern am Ende von
     * `apiUrl` (am 2026-09-14 an der echten Instanz nachgesehen), die ID als
     * `domainIdentifier` - siehe GroupSync::mergeHomepages().
     *
     * Bis 1.26.0 ohne Key abgefragt. Umgestellt nach einem Vergleich an der
     * echten Instanz (2026-09-14, nur GETs): Mit und ohne Key kamen dieselben
     * Homepages und Gruppen, kein Feld wich ab. Laut Spec liefert der Endpunkt
     * „alle aktivierten" Homepages - die Freigabe entscheidet also weiterhin
     * ChurchTools an der Homepage, nicht der Key.
     */
    public function getGroupHomepages(): array
    {
        return $this->request('GET', '/api/grouphomepages');
    }

    /**
     * Eine Gruppen-Homepage samt ihren Gruppen.
     *
     * Mit Key traegt die Antwort laut Spec Angaben ueber den *abfragenden*
     * Benutzer (`signUpPersons`, `canSignUp`) und die Leiter mit
     * Personenobjekten. Uebernommen wird davon nichts - GroupSync::normalizeGroup()
     * nimmt nur benannte Felder, und GroupSyncTest haelt genau das fest.
     *
     * Der Hash wird vor dem Einsetzen geprueft: Er stammt zwar aus einer
     * ChurchTools-Antwort, landet aber im Pfad der Adresse, und ein `../`
     * darin fuehrte auf einen anderen Endpunkt.
     */
    public function getGroupHomepage(string $hash): array
    {
        if (!self::isValidHomepageHash($hash)) {
            throw new RuntimeException(__('Ungültige Kennung einer Gruppen-Homepage.', 'churchtools-plugin'));
        }

        return $this->request('GET', '/api/grouphomepages/' . $hash);
    }

    /**
     * Beitraege aus oeffentlichen Gruppen, die neuesten zuerst.
     *
     * Die beiden Sichtbarkeitsfilter stehen hier fest und nicht beim
     * Aufrufer: Der Key sieht mehr als ein Besucher - Beitraege nur fuer
     * Gruppenmitglieder (`group_intern`) und Beitraege aus internen oder
     * versteckten Gruppen. Was dieser Aufruf liefert, soll auf eine
     * oeffentliche Website duerfen, ohne dass sich jemand daran erinnern muss.
     * PostSync::normalizePost() prueft dieselben Felder an jedem Beitrag noch
     * einmal.
     *
     * Seiten gibt es nur ueber einen Cursor (`before` plus
     * `last_post_identifier`, laut Spec weil die Liste Beitraege fremder
     * Instanzen enthalten kann), keine Seitennummern.
     */
    public function getPublicPosts(int $limit, ?string $before = null, ?string $lastPostGuid = null): array
    {
        $query = [
            'group_visibility' => 'public',
            'post_visibility' => 'group_visible',
            'limit' => max(1, $limit),
        ];

        if ($before !== null && $lastPostGuid !== null) {
            $query['before'] = $before;
            $query['last_post_identifier'] = $lastPostGuid;
        }

        return $this->request('GET', '/api/posts', $query);
    }

    /**
     * Wandelt Markdown aus dem Editor von ChurchTools um - mit dessen eigenem
     * Konverter, damit die Website zeigt, was ChurchTools zeigt (siehe
     * Sync\Markdown). Der Aufruf speichert nichts.
     *
     * @param array<int, array<string, mixed>> $sources wie in der Spec: je
     *        Eintrag `shortName`, `inputScope`, `markdown`, `outputFormats`,
     *        `outputScopes`
     *
     * @return array<string, mixed> shortName => Scope => Format => Text
     */
    public function convertMarkdown(array $sources): array
    {
        return $this->request('POST', '/api/markdown/convert', [], ['sources' => $sources]);
    }

    /**
     * Die Hashes an der echten Instanz sind 32 Zeichen aus Buchstaben und
     * Ziffern. Geprueft wird nur die Zeichenmenge, nicht die Laenge - eine
     * andere Instanz oder Version darf laengere oder kuerzere vergeben.
     */
    public static function isValidHomepageHash(string $hash): bool
    {
        return preg_match('/^[A-Za-z0-9]+$/', $hash) === 1;
    }

    private function request(string $method, string $path, array $query = [], ?array $json = null): array
    {
        $rawBody = $this->send($method, $path, $query, $json);
        $body = json_decode($rawBody, true);

        // Jede Antwort dieser API steckt in einem "data"-Feld (verifiziert gegen
        // die OpenAPI-Spec fuer /whoami, /calendars und /calendars/appointments).
        // Fehlt es, ist die Antwort keine Antwort dieser API: die Fehlerseite
        // eines Proxys mit HTTP 200, eine Wartungsseite, ein geaendertes
        // Response-Format. Das frueher hier zurueckgegebene [] machte daraus ein
        // "es gibt eben nichts" - im Sync die Vorstufe zum Leerraeumen der
        // Termintabelle, im Verbindungstest ein falsches "Verbindung erfolgreich".
        //
        // Die Ausnahme ist /api/info, siehe getInfo().
        if (!is_array($body) || !is_array($body['data'] ?? null)) {
            throw new RuntimeException(sprintf(
                /* translators: %s: shortened beginning of the unexpected response body */
                __('Unerwartete Antwort der ChurchTools-API (kein „data“-Feld): %s', 'churchtools-plugin'),
                self::excerpt($rawBody)
            ));
        }

        return $body['data'];
    }

    /**
     * Der gemeinsame HTTP-Teil: Adresse bauen, senden, Statuscode pruefen. Was
     * im Koerper stehen muss, entscheidet der Aufrufer - das ist der einzige
     * Unterschied zwischen den Endpunkten mit `data`-Huelle und /api/info.
     *
     * Jeder Aufruf geht mit Key, ohne Ausnahme; ohne Key gibt es keinen
     * Netzaufruf, sondern eine Ausnahme. Frueher lief ein Teil bewusst ohne
     * Anmeldung - seit 2026-09-14 gibt es keinen Weg mehr daran vorbei.
     *
     * Weiterleitungen sind abgeschaltet: WordPress folgt sonst bis zu fuenf
     * davon und schickt den `Authorization`-Header an den neuen Host mit, auch
     * an einen fremden (lokal nachgewiesen am 2026-09-14: 302 von einem Host
     * auf einen anderen, der zweite bekam den Token). Die API leitet regulaer
     * nicht um; tut sie es doch, ist das ein Fehler, den jemand sehen soll.
     */
    private function send(string $method, string $path, array $query = [], ?array $json = null): string
    {
        if ($this->apiKey === '') {
            throw new RuntimeException(__('Kein API-Key hinterlegt – bitte unter „Einstellungen → Verbindung“ eintragen.', 'churchtools-plugin'));
        }

        $url = trailingslashit($this->baseUrl) . ltrim($path, '/');

        if ($query !== []) {
            $url .= '?' . $this->buildQuery($query);
        }

        $args = [
            'method' => $method,
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Login ' . $this->apiKey,
            ],
            'timeout' => 15,
            'redirection' => 0,
        ];

        if ($json !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = (string) wp_json_encode($json);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            $original = self::original(self::excerpt($this->withoutKey($response->get_error_message())));

            throw new UnavailableException(self::transportMessage($original), 0, $original);
        }

        $code = wp_remote_retrieve_response_code($response);
        $rawBody = wp_remote_retrieve_body($response);

        if ($code >= 300 && $code < 400) {
            throw new RuntimeException($this->redirectMessage((int) $code, wp_remote_retrieve_header($response, 'location')));
        }

        if ($code >= 400) {
            $code = (int) $code;
            $safeBody = $this->withoutKey($rawBody);
            $original = self::original($this->extractErrorMessage($safeBody, json_decode($safeBody, true)));
            $message = self::statusMessage($code, $original);

            throw in_array($code, UnavailableException::STATUS_CODES, true)
                ? new UnavailableException($message, $code, $original)
                : new ApiException($message, $code, $original);
        }

        return $rawBody;
    }

    /**
     * Manche Instanzen antworten unter church.tools nur mit einer
     * Weiterleitung auf ihren eigentlichen Host (am 2026-12-31 gemessen: 302
     * auf denselben Namen unter krz.tools). Gefolgt wird auch dann nicht; den
     * Host nennt die Meldung aber nur, wenn das Plugin ihn annimmt - eine
     * beliebige Adresse aus einer Antwort soll niemand eintragen.
     *
     * @param string|string[] $location
     */
    private function redirectMessage(int $code, string|array $location): string
    {
        $target = is_string($location) ? strtolower((string) wp_parse_url($location, PHP_URL_HOST)) : '';

        if (Settings::instanceFromHost($target) !== null && $target !== strtolower((string) wp_parse_url($this->baseUrl, PHP_URL_HOST))) {
            return sprintf(
                /* translators: %s: host name ChurchTools redirects to */
                __('Diese Instanz liegt unter „%s“. Bitte diese Adresse unter „Einstellungen → Verbindung“ eintragen und den API-Key dazu neu eingeben.', 'churchtools-plugin'),
                $target
            );
        }

        return sprintf(
            /* translators: %d: HTTP status code of the redirect */
            __('ChurchTools hat auf eine andere Adresse umgeleitet (HTTP %d). Aus Sicherheitsgründen folgt das Plugin keiner Weiterleitung – bitte den Instanznamen prüfen.', 'churchtools-plugin'),
            $code
        );
    }

    /**
     * Der Satz zum Statuscode: was los ist und was als Naechstes zu tun ist.
     * Nur fuer die uebrigen 4xx gibt es keinen besseren Hinweis als den
     * Originaltext selbst.
     */
    private static function statusMessage(int $code, string $original): string
    {
        if ($code === 401) {
            return __('ChurchTools hat den API-Key nicht angenommen (HTTP 401). Bitte unter „Einstellungen → Verbindung“ einen gültigen Key eintragen.', 'churchtools-plugin');
        }

        if ($code === 403) {
            return __('Dem Benutzer des API-Keys fehlt in ChurchTools ein Recht (HTTP 403). Bitte dort die Leserechte prüfen.', 'churchtools-plugin');
        }

        if ($code === 404) {
            return __('ChurchTools hat hier nichts gefunden (HTTP 404). Bitte den Instanznamen prüfen. Stimmt er, gibt es den Eintrag oder die Funktion in ChurchTools nicht.', 'churchtools-plugin');
        }

        if ($code === 429) {
            return __('ChurchTools nimmt gerade keine weiteren Anfragen an (HTTP 429). Bitte in einigen Minuten erneut versuchen.', 'churchtools-plugin');
        }

        if (in_array($code, UnavailableException::STATUS_CODES, true)) {
            return sprintf(
                /* translators: %d: HTTP status code */
                __('ChurchTools ist gerade nicht erreichbar, etwa wegen einer Wartung (HTTP %d). Bitte später erneut versuchen.', 'churchtools-plugin'),
                $code
            );
        }

        if ($code >= 500) {
            return sprintf(
                /* translators: %d: HTTP status code */
                __('In ChurchTools ist ein Fehler aufgetreten (HTTP %d). Bitte später erneut versuchen. Bleibt die Meldung, bitte den ChurchTools-Support fragen.', 'churchtools-plugin'),
                $code
            );
        }

        if ($original === '') {
            return sprintf(
                /* translators: %d: HTTP status code */
                __('ChurchTools hat die Anfrage abgelehnt (HTTP %d).', 'churchtools-plugin'),
                $code
            );
        }

        $sentence = sprintf(
            /* translators: %d: HTTP status code; the original error text follows the colon */
            __('ChurchTools hat die Anfrage abgelehnt (HTTP %d):', 'churchtools-plugin'),
            $code
        ) . ' ';

        return $sentence . self::fit($original, self::MAX_MESSAGE_LENGTH - mb_strlen($sentence));
    }

    /**
     * Kein Netzweg. Der Originaltext bleibt in der Meldung: Der Verbindungstest
     * protokolliert nichts, und „Could not resolve host“ ist der einzige
     * Hinweis auf einen Tippfehler.
     */
    private static function transportMessage(string $original): string
    {
        $sentence = __('ChurchTools ist nicht erreichbar. Bitte den Instanznamen prüfen und es später erneut versuchen.', 'churchtools-plugin');

        if ($original === '') {
            return $sentence;
        }

        return $sentence . ' (' . self::fit($original, self::MAX_MESSAGE_LENGTH - mb_strlen($sentence) - 3) . ')';
    }

    private static function fit(string $text, int $width): string
    {
        return mb_strimwidth($text, 0, max(1, $width), '…');
    }

    /** excerpt() meldet einen leeren Koerper als „unknown“ - das ist kein Originaltext. */
    private static function original(string $excerpt): string
    {
        return $excerpt === 'unknown' ? '' : $excerpt;
    }

    /**
     * Ein Originaltext, der den gesendeten Key wiederholt, darf ihn nicht ins
     * Protokoll tragen. Vor dem Kuerzen ersetzt, damit auch kein angeschnittener
     * Rest bleibt.
     */
    private function withoutKey(string $text): string
    {
        return str_replace($this->apiKey, '[redacted]', $text);
    }

    /**
     * ChurchTools sends array query params repeated without an index, e.g.
     * `calendar_ids[]=1&calendar_ids[]=2` — http_build_query()/add_query_arg()
     * would instead produce indexed keys like `calendar_ids[0]=1`, which the API rejects.
     */
    private function buildQuery(array $query): string
    {
        $parts = [];

        foreach ($query as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $item) {
                    $parts[] = rawurlencode($key . '[]') . '=' . rawurlencode((string) $item);
                }
                continue;
            }

            $parts[] = rawurlencode((string) $key) . '=' . rawurlencode((string) $value);
        }

        return implode('&', $parts);
    }

    private function extractErrorMessage(string $rawBody, mixed $decoded): string
    {
        if (is_array($decoded)) {
            if (!empty($decoded['errors'][0]['message'])) {
                return self::excerpt((string) $decoded['errors'][0]['message']);
            }

            if (!empty($decoded['message'])) {
                return self::excerpt((string) $decoded['message']);
            }
        }

        return self::excerpt($rawBody);
    }

    /**
     * Die Fehlerkoerper dieser API sind kurz ("Session expired!"), der Ernstfall
     * ist es nicht: eine 502-Seite von einem Proxy oder eine Wartungsseite sind
     * schnell einige zehn Kilobyte HTML. Ungekuerzt landet das als
     * Exception-Nachricht in der Option ctp_last_sync_error - und von dort seit
     * SyncHealthNotice auf *jeder* Admin-Seite. Tags raus (von einer HTML-Seite
     * bliebe sonst nur Markup uebrig), Whitespace zusammenfalten, harte Grenze.
     */
    private static function excerpt(string $rawBody): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($rawBody)));

        if ($text === '') {
            return 'unknown';
        }

        return mb_strimwidth($text, 0, self::MAX_ERROR_LENGTH, '…');
    }
}

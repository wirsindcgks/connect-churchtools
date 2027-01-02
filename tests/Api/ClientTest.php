<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Api;

use ChurchToolsPlugin\Api\ApiException;
use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Api\UnavailableException;
use ChurchToolsPlugin\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use WP_Error;

/**
 * request() selbst braucht wp_remote_request() und damit ein laufendes
 * WordPress. Getestet wird hier die Aufbereitung des Fehlerkörpers: Sie
 * entscheidet, was in ctp_last_sync_error landet — und das steht seit
 * SyncHealthNotice auf jeder Admin-Seite.
 */
final class ClientTest extends TestCase
{
    /**
     * Der Normalfall: ChurchTools antwortet mit JSON, die Meldung wird
     * unverändert übernommen.
     */
    public function testJsonErrorMessageIsUsedAsIs(): void
    {
        $this->assertSame(
            'Session expired!',
            $this->extractErrorMessage('{}', ['errors' => [['message' => 'Session expired!']]])
        );
    }

    public function testTopLevelJsonMessageIsUsedAsIs(): void
    {
        $this->assertSame('Kalender nicht gefunden', $this->extractErrorMessage('{}', ['message' => 'Kalender nicht gefunden']));
    }

    /**
     * Der Ernstfall: Statt der API antwortet ein Proxy mit einer HTML-Seite.
     * Ungekürzt stünden hier zehntausende Zeichen Markup — in der Option, im
     * Tab „Übersicht" und in jedem Admin-Hinweis.
     */
    public function testHtmlErrorPageIsStrippedAndTruncated(): void
    {
        $body = "<html><head><style>body{color:red}</style></head><body>\n  <h1>502 Bad Gateway</h1>\n  <p>"
            . str_repeat('Fehler bei der Verarbeitung. ', 200)
            . "</p>\n</body></html>";

        $message = $this->extractErrorMessage($body, null);

        $this->assertStringStartsWith('502 Bad Gateway Fehler bei der Verarbeitung.', $message);
        $this->assertStringNotContainsString('<', $message);
        $this->assertStringNotContainsString('color:red', $message);
        $this->assertLessThanOrEqual(301, mb_strlen($message));
        $this->assertStringEndsWith('…', $message);
    }

    /**
     * Ein leerer Körper ist keine Meldung, aber die Meldung darf auch nicht
     * leer bleiben - sonst stünde im Backend "Die letzte Synchronisation ist
     * fehlgeschlagen:" ohne alles dahinter.
     */
    public function testEmptyBodyFallsBackToUnknown(): void
    {
        $this->assertSame('unknown', $this->extractErrorMessage("   \n  ", null));
    }

    /**
     * /api/info antwortet flach, ohne die `data`-Huelle jedes anderen
     * Endpunkts (am 2026-09-12 an der echten Instanz nachgesehen). Ginge der
     * Aufruf durch request(), verwuerfe der Schutz gegen Proxy-Fehlerseiten
     * jede gueltige Antwort.
     */
    public function testGetInfoReadsTheUnwrappedAnswer(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('{"build":"32882","version":"3.136.2","siteName":"Musterkirche","address":{"name":"Gemeindehaus","street":"Hauptstraße 1"}}');

        $info = (new Client('https://example.church.tools', 'token'))->getInfo();

        $this->assertSame('Musterkirche', $info['siteName']);
        $this->assertSame('Hauptstraße 1', $info['address']['street']);
    }

    /**
     * Seit dem Sicherheits-Review vom 2026-09-14 geht jeder Aufruf mit Key,
     * /api/info eingeschlossen - bis 1.26.0 ging dieser eine bewusst ohne.
     */
    public function testGetInfoAsksWithTheAuthorizationHeader(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('{"version":"3.136.2"}');

        (new Client('https://example.church.tools', 'token'))->getInfo();

        $calls = ctp_test_http_calls();

        $this->assertCount(1, $calls);
        $this->assertSame('https://example.church.tools/api/info', $calls[0]['url']);
        $this->assertSame('Login token', $calls[0]['args']['headers']['Authorization']);
    }

    /**
     * WordPress folgt Weiterleitungen und schickt den Header an den neuen Host
     * mit, auch an einen fremden. Der Client schaltet das ab - fuer jeden
     * Endpunkt, deshalb hier an allen oeffentlichen Methoden geprueft.
     */
    public function testNoCallFollowsRedirects(): void
    {
        ctp_test_reset_http();
        $client = new Client('https://example.church.tools', 'token');

        ctp_test_queue_raw_http('{"version":"3.136.2"}');
        $client->getInfo();
        ctp_test_queue_http([]);
        $client->getCalendars();
        ctp_test_queue_http([]);
        $client->getGroupHomepages();
        ctp_test_queue_http(['groups' => []]);
        $client->getGroupHomepage('AbC123');

        foreach (ctp_test_http_calls() as $call) {
            $this->assertSame(0, $call['args']['redirection'], $call['url']);
            $this->assertSame('Login token', $call['args']['headers']['Authorization'], $call['url']);
        }
    }

    /**
     * Kaeme eine Weiterleitung doch an (redirection => 0 reicht sie als
     * Antwort durch), ist sie ein Fehler - nicht der Koerper einer
     * Weiterleitungsseite, der dann an der `data`-Pruefung scheitert und eine
     * irrefuehrende Meldung ergaebe.
     */
    public function testARedirectIsReportedAsSuch(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('', 302);

        try {
            (new Client('https://example.church.tools', 'token'))->getCalendars();
            $this->fail('Eine Weiterleitung muss eine Ausnahme ergeben.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP 302', $exception->getMessage());
        }
    }

    /**
     * 502, 503 und 504 heissen „die Instanz ist weg“ - der Lauf darf daran
     * abbrechen (siehe UnavailableException).
     */
    public function testAGatewayOrMaintenanceStatusMeansUnavailable(): void
    {
        foreach ([502, 503, 504] as $code) {
            ctp_test_reset_http();
            ctp_test_queue_raw_http('Vorübergehend nicht erreichbar', $code);

            try {
                (new Client('https://example.church.tools', 'token'))->getCalendars();
                $this->fail('HTTP ' . $code . ' muss eine Ausnahme ergeben.');
            } catch (UnavailableException $exception) {
                $this->assertSame(
                    'ChurchTools ist gerade nicht erreichbar, etwa wegen einer Wartung (HTTP ' . $code . '). Bitte später erneut versuchen.',
                    $exception->getMessage()
                );
                $this->assertSame($code, $exception->getCode());
                $this->assertSame('Vorübergehend nicht erreichbar', $exception->detail());
            }
        }
    }

    #[DataProvider('statusSentences')]
    public function testEveryStatusHasItsOwnSentence(int $status, string $expected): void
    {
        $exception = $this->failWith($status, '{"message":"Originaltext der Instanz"}');

        $this->assertStringContainsString($expected, $exception->getMessage());
        $this->assertStringContainsString('(HTTP ' . $status . ')', $exception->getMessage());
        $this->assertLessThanOrEqual(200, mb_strlen($exception->getMessage()));
        $this->assertSame($status, $exception->getCode());
        $this->assertSame('Originaltext der Instanz', $exception->detail());
        $this->assertSame(in_array($status, [502, 503, 504], true), $exception instanceof UnavailableException);
    }

    public static function statusSentences(): array
    {
        return [
            [401, 'hat den API-Key nicht angenommen'],
            [403, 'fehlt in ChurchTools ein Recht'],
            [404, 'hat hier nichts gefunden'],
            [429, 'keine weiteren Anfragen'],
            [500, 'ist ein Fehler aufgetreten'],
            [502, 'gerade nicht erreichbar'],
            [503, 'gerade nicht erreichbar'],
            [504, 'gerade nicht erreichbar'],
            [422, 'hat die Anfrage abgelehnt (HTTP 422): Originaltext der Instanz'],
        ];
    }

    public function testALongOriginalTextIsShortenedInTheMessageButNotInTheDetail(): void
    {
        $exception = $this->failWith(422, str_repeat('Ungültige Eingabe. ', 40));

        $this->assertSame(200, mb_strlen($exception->getMessage()));
        $this->assertStringEndsWith('…', $exception->getMessage());
        $this->assertGreaterThan(200, mb_strlen($exception->detail()));
    }

    public function testAnEmptyBodyLeavesNoOriginalText(): void
    {
        $exception = $this->failWith(422, '');

        $this->assertSame('ChurchTools hat die Anfrage abgelehnt (HTTP 422).', $exception->getMessage());
        $this->assertSame('', $exception->detail());
        $this->assertSame($exception->getMessage(), Log::describe($exception));
    }

    public function testTheTransportMessageNamesTheOriginalError(): void
    {
        ctp_test_reset_http();
        $GLOBALS['ctp_test_http'][] = new WP_Error('http_request_failed', 'cURL error 6: Could not resolve host: ' . str_repeat('x', 200));

        try {
            (new Client('https://example.church.tools', 'token'))->getCalendars();
            $this->fail('Ein Netzfehler muss eine Ausnahme ergeben.');
        } catch (UnavailableException $exception) {
            $this->assertStringStartsWith('ChurchTools ist nicht erreichbar. Bitte die Adresse prüfen', $exception->getMessage());
            $this->assertStringContainsString('(cURL error 6: Could not resolve host', $exception->getMessage());
            $this->assertLessThanOrEqual(200, mb_strlen($exception->getMessage()));
            $this->assertSame(0, $exception->getCode());
        }
    }

    public function testTheLogNamesTheAnswerOfTheInstance(): void
    {
        $exception = $this->failWith(401, 'Session expired!');

        $this->assertSame($exception->getMessage() . ' – Antwort: Session expired!', Log::describe($exception));
        $this->assertSame('Anderer Fehler', Log::describe(new RuntimeException('Anderer Fehler')));
        $this->assertSame('Schon drin: x', Log::describe(new ApiException('Schon drin: x', 400, 'x')));
    }

    /**
     * Wiederholt die Gegenseite den Key, darf er weder ueber detail() noch
     * ueber die Meldung ins Protokoll gelangen - auch nicht angeschnitten. Ein
     * verschluesselter Key faellt wie bisher an Log::sanitizeMessage().
     */
    public function testAKeyInTheAnswerNeverReachesTheLog(): void
    {
        ctp_test_install_wpdb();
        ctp_test_reset_hooks();
        $logged = '';
        add_action('ctp_log', static function (string $level, string $area, string $message) use (&$logged): void {
            $logged = $message;
        }, 10, 4);

        $exception = $this->failWith(422, str_repeat('a', 295) . ' token');
        $this->assertStringNotContainsString('tok', $exception->detail());

        $exception = $this->failWith(401, 'Key token und ctp2:geheim abgelehnt');
        Log::error(Log::AREA_EVENTS, Log::describe($exception));
        ctp_test_reset_hooks();

        $this->assertStringContainsString('Antwort: Key [redacted] und [redacted]', $logged);
        $this->assertStringNotContainsString('geheim', $logged);
    }

    private function failWith(int $status, string $body): ApiException
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http($body, $status);

        try {
            (new Client('https://example.church.tools', 'token'))->getCalendars();
        } catch (ApiException $exception) {
            return $exception;
        }

        $this->fail('HTTP ' . $status . ' muss eine Ausnahme ergeben.');
    }

    /** Kein Netzweg ist dasselbe wie eine gesperrte Instanz. */
    public function testATransportErrorMeansUnavailable(): void
    {
        ctp_test_reset_http();
        $GLOBALS['ctp_test_http'][] = new WP_Error('http_request_failed', 'cURL error 28: Operation timed out');

        $this->expectException(UnavailableException::class);
        $this->expectExceptionMessage('cURL error 28');

        (new Client('https://example.church.tools', 'token'))->getCalendars();
    }

    /**
     * Ein 500 kommt auch von einem einzelnen kaputten Endpunkt - der soll den
     * Rest eines Laufs nicht mitnehmen.
     */
    public function testAnInternalErrorIsNotUnavailable(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('Internal Server Error', 500);

        try {
            (new Client('https://example.church.tools', 'token'))->getCalendars();
            $this->fail('HTTP 500 muss eine Ausnahme ergeben.');
        } catch (RuntimeException $exception) {
            $this->assertNotInstanceOf(UnavailableException::class, $exception);
        }
    }

    #[DataProvider('redirects')]
    public function testARedirectIsNotFollowedAndNamesOnlyASupportedHost(string $location, bool $named): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('', 302, ['location' => $location]);

        try {
            (new Client('https://example.church.tools', 'token'))->getCalendars();
            $this->fail('Eine Weiterleitung muss eine Ausnahme ergeben.');
        } catch (RuntimeException $exception) {
            $this->assertCount(1, ctp_test_http_calls());
            $this->assertSame(0, ctp_test_http_calls()[0]['args']['redirection']);
            $this->assertSame($named, str_contains($exception->getMessage(), '„example.krz.tools“'));
            $this->assertSame(!$named, str_contains($exception->getMessage(), 'HTTP 302'));
            $this->assertStringNotContainsString('evil', $exception->getMessage());
        }
    }

    public static function redirects(): array
    {
        return [
            'bekannter Host' => ['https://example.krz.tools/api/calendars', true],
            'Suche nach unbekanntem Namen' => ['https://find.church.tools/search?query=example', false],
            'fremder Host' => ['https://evil.example.org/', false],
            'bekannter Host nur als Benutzer' => ['https://example.krz.tools@evil.example.org/', false],
            'derselbe Host' => ['https://example.church.tools/login', false],
            'relativ' => ['/login', false],
            'ohne Ziel' => ['', false],
        ];
    }

    /** Ohne Key kein Netzaufruf - der anonyme Weg ist abgeschafft. */
    public function testWithoutAKeyNothingIsSent(): void
    {
        ctp_test_reset_http();

        try {
            (new Client('https://example.church.tools', ''))->getGroupHomepages();
            $this->fail('Ohne Key muss der Client abbrechen.');
        } catch (RuntimeException $exception) {
            $this->assertSame([], ctp_test_http_calls());
        }
    }

    /**
     * Die Gegenprobe zum Schutz: Eine Fehlerseite mit HTTP 200 darf nicht als
     * Anschrift durchgehen. `address` taugt als Pflichtfeld nicht - eine
     * Gemeinde ohne gepflegte Anschrift ist ein gueltiger Fall -, deshalb
     * haelt `version` die Antwort.
     */
    public function testGetInfoRejectsAnAnswerWithoutVersion(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('<html><body>502 Bad Gateway</body></html>');

        $this->expectException(RuntimeException::class);

        (new Client('https://example.church.tools', 'token'))->getInfo();
    }

    /**
     * Eine Gemeinde ohne gepflegte Anschrift ist kein Fehler: Die Antwort
     * kommt durch, das Adressfeld fehlt schlicht.
     */
    public function testGetInfoAcceptsAnInstanceWithoutAnAddress(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('{"version":"3.136.2","siteName":"Musterkirche","address":null}');

        $info = (new Client('https://example.church.tools', 'token'))->getInfo();

        $this->assertNull($info['address']);
    }

    private function extractErrorMessage(string $rawBody, mixed $decoded): string
    {
        $method = new ReflectionMethod(Client::class, 'extractErrorMessage');

        return $method->invoke(new Client('https://example.church.tools', 'token'), $rawBody, $decoded);
    }

    /**
     * Die Termine kommen mit Anmeldegruppe und Tags (2.3) - beide haengen
     * oben an der Huelle, OccurrenceMapper::map() nimmt daraus nur IDs.
     */
    public function testGetEventsAsksForGroupAndTags(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_http([]);

        (new Client('https://example.church.tools', 'token'))->getEvents([1], new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-31'));

        $url = rawurldecode(ctp_test_http_calls()[0]['url']);
        $this->assertStringContainsString('include[]=group', $url);
        $this->assertStringContainsString('include[]=tags', $url);
    }
}

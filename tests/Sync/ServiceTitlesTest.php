<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Sync\ServiceTitles;
use PHPUnit\Framework\TestCase;

/**
 * „Dienste im Termintitel": der Feed-Abruf und der Parser dazu. Titel und
 * Namen im Test sind erfunden.
 */
final class ServiceTitlesTest extends TestCase
{
    private const RANDOM_URL = 'abc123XYZ';

    /** @var array<int, array{level: string, message: string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        ctp_test_install_wpdb();
        ctp_test_reset_http();
        ctp_test_reset_hooks();
        ctp_test_set_option('ctp_settings', ['instance' => 'example']);
        $this->logged = [];
        add_action('ctp_log', function (string $level, string $area, string $message): void {
            $this->logged[] = ['level' => $level, 'message' => $message];
        }, 10, 4);
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        unset($GLOBALS['wpdb']);
    }

    public function testParsesUidAndSummaryOfEveryEvent(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:a-1\r\nSUMMARY:Gottesdienst mit Max Muster\r\nEND:VEVENT\r\n"
            . "BEGIN:VEVENT\r\nUID:b-2\r\nSUMMARY:Jugend\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        $this->assertSame(['a-1' => 'Gottesdienst mit Max Muster', 'b-2' => 'Jugend'], ServiceTitles::parse($ics));
    }

    public function testUnfoldsLongLines(): void
    {
        $ics = "BEGIN:VEVENT\r\nUID:a-1\r\nSUMMARY:Gottesdienst mit Max\r\n  Muster und Erika\r\n\tBeispiel\nEND:VEVENT\n";

        $this->assertSame(['a-1' => 'Gottesdienst mit Max Muster und ErikaBeispiel'], ServiceTitles::parse($ics));
    }

    public function testResolvesEscapes(): void
    {
        $ics = "BEGIN:VEVENT\nUID:a-1\nSUMMARY:Fest\\, Essen\; Spiel \\\\ Ende\\nNeu\nEND:VEVENT\n";

        $this->assertSame(['a-1' => "Fest, Essen; Spiel \\ Ende\nNeu"], ServiceTitles::parse($ics));
    }

    public function testIgnoresParametersOnTheName(): void
    {
        $ics = "BEGIN:VEVENT\nUID;X-FOO=bar:a-1\nSUMMARY;LANGUAGE=de:Gottesdienst: mit Gast\nEND:VEVENT\n";

        $this->assertSame(['a-1' => 'Gottesdienst: mit Gast'], ServiceTitles::parse($ics));
    }

    public function testDropsEventsWithoutUidOrSummary(): void
    {
        $ics = "BEGIN:VEVENT\nSUMMARY:Ohne UID\nEND:VEVENT\nBEGIN:VEVENT\nUID:b-2\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nUID:c-3\nSUMMARY:Ganz\nEND:VEVENT\n";

        $this->assertSame(['c-3' => 'Ganz'], ServiceTitles::parse($ics));
    }

    public function testNestedBlocksDoNotCount(): void
    {
        $ics = "BEGIN:VEVENT\nUID:a-1\nSUMMARY:Echt\nBEGIN:VALARM\nSUMMARY:Alarm\nEND:VALARM\nEND:VEVENT\n";

        $this->assertSame(['a-1' => 'Echt'], ServiceTitles::parse($ics));
    }

    public function testGarbageGivesNothing(): void
    {
        $this->assertSame([], ServiceTitles::parse(''));
        $this->assertSame([], ServiceTitles::parse('<html>Fehler</html>'));
    }

    public function testTakesTheSummaryWhenItExtendsTheTitle(): void
    {
        $this->assertSame('Gottesdienst mit Max Muster', ServiceTitles::titleFor('Gottesdienst', 'Gottesdienst mit Max Muster'));
    }

    public function testKeepsTheTitleWhenTheSummaryIsTheSame(): void
    {
        $this->assertSame('Gottesdienst', ServiceTitles::titleFor('Gottesdienst', 'Gottesdienst'));
    }

    /**
     * Der Feed darf einen Titel ergänzen, nie ersetzen - auch nicht, wenn die
     * Anfangsbuchstaben passen („Gottesdienstzeit" beginnt mit „Gottesdienst").
     */
    public function testKeepsTheTitleWhenTheSummaryDoesNotExtendIt(): void
    {
        $this->assertSame('Gottesdienst', ServiceTitles::titleFor('Gottesdienst', 'Jugendabend mit Max'));
        $this->assertSame('Gottesdienst', ServiceTitles::titleFor('Gottesdienst', 'Gottesdienstzeit'));
        $this->assertSame('Gottesdienst', ServiceTitles::titleFor('Gottesdienst', null));
        $this->assertSame('', ServiceTitles::titleFor('', ' mit Max'));
    }

    public function testCutsTheTitleToTheColumnWidth(): void
    {
        $title = ServiceTitles::titleFor('Gottesdienst', 'Gottesdienst ' . str_repeat('ä', 400));

        $this->assertSame(255, mb_strlen($title));
        $this->assertStringStartsWith('Gottesdienst ä', $title);
    }

    public function testBuildsTheFeedUrlFromTheSettingsHost(): void
    {
        $this->assertSame(
            'https://example.church.tools/?q=churchcal/ical&security=abc123XYZ&id=7',
            ServiceTitles::feedUrl('https://example.church.tools', self::RANDOM_URL, 7)
        );
    }

    public function testRefusesARandomUrlOutsideTheAllowlist(): void
    {
        foreach (['', 'abc/../x', 'abc&id=9', 'a b', "abc\n", 'äbc'] as $bad) {
            $this->assertSame('', ServiceTitles::feedUrl('https://example.church.tools', $bad, 7), $bad);
        }

        $this->assertSame('', ServiceTitles::feedUrl('', self::RANDOM_URL, 7));
        $this->assertSame('', ServiceTitles::feedUrl('https://example.church.tools', self::RANDOM_URL, 0));
    }

    /**
     * Der API-Key gehört nur an die API; der Feed ist öffentlich und wird
     * ohne Anmeldung und ohne Weiterleitung abgerufen.
     */
    public function testFetchesWithoutAuthorizationAndWithoutRedirects(): void
    {
        ctp_test_queue_raw_http("BEGIN:VEVENT\nUID:a-1\nSUMMARY:Gottesdienst mit Max Muster\nEND:VEVENT\n");

        $this->assertSame(['a-1' => 'Gottesdienst mit Max Muster'], ServiceTitles::fetch(7, self::RANDOM_URL));

        $calls = ctp_test_http_calls();
        $this->assertCount(1, $calls);
        $this->assertSame('https://example.church.tools/?q=churchcal/ical&security=abc123XYZ&id=7', $calls[0]['url']);
        $this->assertSame(0, $calls[0]['args']['redirection']);
        $this->assertArrayNotHasKey('headers', $calls[0]['args']);
        $this->assertSame([], $this->logged);
    }

    public function testAnInvalidRandomUrlMakesNoRequest(): void
    {
        $this->assertNull(ServiceTitles::fetch(7, 'abc/../x'));

        $this->assertSame([], ctp_test_http_calls());
        $this->assertCount(1, $this->logged);
        $this->assertSame('warning', $this->logged[0]['level']);
        $this->assertStringNotContainsString('abc', $this->logged[0]['message']);
    }

    public function testAnErrorTextNeverCarriesTheRandomUrl(): void
    {
        ctp_test_queue_http_error('Failed to connect to https://example.church.tools/?security=' . self::RANDOM_URL . '&id=7');

        $this->assertNull(ServiceTitles::fetch(7, self::RANDOM_URL));

        $this->assertStringNotContainsString(self::RANDOM_URL, $this->logged[0]['message']);
        $this->assertStringContainsString('…', $this->logged[0]['message']);
    }

    public function testFailuresGiveNullAndALogLineWithoutTheAddress(): void
    {
        ctp_test_queue_http_error('cURL error 28');
        ctp_test_queue_raw_http('Nicht gefunden', 404);
        ctp_test_queue_raw_http('   ', 200);

        $this->assertNull(ServiceTitles::fetch(7, self::RANDOM_URL));
        $this->assertNull(ServiceTitles::fetch(7, self::RANDOM_URL));
        $this->assertNull(ServiceTitles::fetch(7, self::RANDOM_URL));

        $this->assertCount(3, $this->logged);
        $this->assertStringContainsString('cURL error 28', $this->logged[0]['message']);
        $this->assertStringContainsString('404', $this->logged[1]['message']);

        foreach ($this->logged as $entry) {
            $this->assertSame('warning', $entry['level']);
            $this->assertStringContainsString('Kalender 7', $entry['message']);
            $this->assertStringNotContainsString(self::RANDOM_URL, $entry['message']);
        }
    }
}

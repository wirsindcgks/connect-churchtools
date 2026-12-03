<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Sync\Markdown;
use PHPUnit\Framework\TestCase;

/**
 * Markdown aus dem Editor von ChurchTools als HTML (Sync\Markdown).
 *
 * Die Erwaehnungen stammen in ihrer Form von der Testinstanz (CT 3.139,
 * 2026-12-03): Person, Lied und Gruppe, wie der Editor sie schreibt - mit
 * `\&` vor `ctmd_layout`, wo die Adresse schon einen Parameter traegt.
 */
final class MarkdownTest extends TestCase
{
    private const BASE = 'https://musterkirche.church.tools';

    private const PERSON = '[Erika Mustermann](https://musterkirche.church.tools/?q=churchdb\&ctmd_layout=mention#PersonView/searchEntry:%2316/)';
    private const SONG = '[Halleluja](https://musterkirche.church.tools/?q=churchservice\&ctmd_layout=mention#SongView/searchStandard:true/searchEntry:%231/)';
    private const GROUP = '[Kinderkirche](https://musterkirche.church.tools/groups/8?ctmd_layout=mention)';

    /** @var array<int, array<int, mixed>> */
    private array $logged = [];

    protected function setUp(): void
    {
        ctp_test_install_wpdb();
        ctp_test_reset_http();
        ctp_test_reset_hooks();
        $this->logged = [];
        add_action('ctp_log', function (...$args): void {
            $this->logged[] = $args;
        }, 10, 4);
    }

    protected function tearDown(): void
    {
        ctp_test_reset_http();
        ctp_test_reset_hooks();
    }

    public function testMentionsOfEveryKindKeepOnlyTheirTitle(): void
    {
        $this->assertSame(
            "Hallo Erika Mustermann\n\nHalleluja und Kinderkirche",
            Markdown::withoutMentionLinks('Hallo ' . self::PERSON . "\n\n" . self::SONG . ' und ' . self::GROUP)
        );
    }

    /** Ein gewoehnlicher Link ist keine Erwaehnung und bleibt. */
    public function testAnOrdinaryLinkStays(): void
    {
        $text = 'Mehr unter [unserer Website](https://example.org/?q=1&ctmd=nein).';

        $this->assertSame($text, Markdown::withoutMentionLinks($text));
    }

    public function testMentionsDeepInsideAnAnswerKeepOnlyTheirTitle(): void
    {
        $node = ['a' => ['b' => ['description' => 'Mit ' . self::PERSON]], 'n' => 3];

        $this->assertSame(
            ['a' => ['b' => ['description' => 'Mit Erika Mustermann']], 'n' => 3],
            Markdown::withoutMentionLinksIn($node)
        );
    }

    public function testConvertsAllTextsInOneCallAndEachTextOnlyOnce(): void
    {
        $series = "Bitte **pünktlich** mit " . self::PERSON;
        $cleaned = 'Bitte **pünktlich** mit Erika Mustermann';
        $other = "## Ablauf\n\n- Lobpreis";

        ctp_test_queue_http([
            md5($cleaned) => ['description' => ['html' => "<p>Bitte <strong>pünktlich</strong> mit Erika Mustermann</p>\n"]],
            md5($other) => ['description' => ['html' => "<h2>Ablauf</h2>\n<ul>\n<li>Lobpreis</li>\n</ul>\n"]],
        ]);

        $html = $this->markdown()->toHtml([4 => $series, 7 => $series, 9 => $other, 11 => ''], 'events');

        $this->assertSame([
            4 => '<p>Bitte <strong>pünktlich</strong> mit Erika Mustermann</p>',
            7 => '<p>Bitte <strong>pünktlich</strong> mit Erika Mustermann</p>',
            9 => "<h3>Ablauf</h3>\n<ul>\n<li>Lobpreis</li>\n</ul>",
            11 => '',
        ], $html);

        $calls = ctp_test_http_calls();
        $this->assertCount(1, $calls);
        $this->assertSame(self::BASE . '/api/markdown/convert', $calls[0]['url']);
        $this->assertSame('POST', $calls[0]['args']['method']);

        $sources = json_decode($calls[0]['args']['body'], true)['sources'];
        $this->assertSame([$cleaned, $other], array_column($sources, 'markdown'), 'Ohne Erwaehnungs-Adresse, jeder Text einmal.');
        $this->assertSame(['description'], $sources[0]['outputScopes']);
    }

    /**
     * Texte aus der Zeit vor dem Editor koennen HTML sein. Der Konverter
     * maskierte es - auf der Website stuende `<p>` als Text.
     */
    public function testHtmlIsNotSentToTheConverter(): void
    {
        $html = $this->markdown()->toHtml(['<p>Herzlich <strong>willkommen</strong></p>'], 'events');

        $this->assertSame(['<p>Herzlich <strong>willkommen</strong></p>'], $html);
        $this->assertSame([], ctp_test_http_calls());
    }

    /**
     * Ein Fehler haelt den Abgleich nicht an: Der Text bleibt (ohne
     * Erwaehnungs-Adresse) und das Protokoll sagt, warum.
     */
    public function testAFailedCallKeepsTheTextAndIsLogged(): void
    {
        ctp_test_queue_raw_http('Internal Server Error', 500);

        $html = $this->markdown()->toHtml(['Mit ' . self::PERSON], 'groups');

        $this->assertSame(['Mit Erika Mustermann'], $html);
        $this->assertCount(1, $this->logged);
        $this->assertSame('warning', $this->logged[0][0]);
        $this->assertSame('groups', $this->logged[0][1]);
    }

    /** Vor CT 3.135 gibt es den Konverter nicht - und keinen Editor, der Markdown schreibt. */
    public function testAnInstanceWithoutConverterIsNoError(): void
    {
        ctp_test_queue_raw_http('Not Found', 404);

        $this->assertSame(['Text'], $this->markdown()->toHtml(['Text'], 'posts'));
        $this->assertSame([], $this->logged);
    }

    /** Fehlt ein Text in der Antwort, bleibt er, wie er war. */
    public function testATextMissingFromTheAnswerStays(): void
    {
        ctp_test_queue_http([]);

        $this->assertSame(['**fett**'], $this->markdown()->toHtml(['**fett**'], 'posts'));
    }

    private function markdown(): Markdown
    {
        return new Markdown(new Client(self::BASE, 'test-token'));
    }
}

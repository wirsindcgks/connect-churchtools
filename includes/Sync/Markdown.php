<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Log;
use Throwable;

/**
 * Markdown aus dem Editor von ChurchTools als HTML - fuer Terminbeschreibungen,
 * Gruppenbeschreibungen und Beitraege.
 *
 * Seit CT 3.135 (Beitraege), 3.136 (Gruppen) und 3.137 (Termine) speichert der
 * Editor GitHub-Markdown. Das Plugin behandelte die Texte als HTML, auf der
 * Website standen deshalb Sternchen, Rauten und Erwaehnungen als
 * `[Name](interne Adresse)` (gemessen 2026-12-03 an der Testinstanz).
 *
 * Umgewandelt wird beim Abgleich, mit dem Konverter von ChurchTools selbst
 * (`POST /markdown/convert`, Bereich `description`): keine eigene Bibliothek
 * im Plugin, dieselbe Darstellung wie in ChurchTools, ein Aufruf fuer alle
 * Texte eines Laufs. Gespeichert wird das HTML; die Ausgabe filtert es wie
 * bisher (EventFormatter::DESCRIPTION_TAGS).
 *
 * Erwaehnungen (@Person, @Gruppe, @Lied, @Wiki) sind Links mit dem Parameter
 * `ctmd_layout` in interne Ansichten, die Besucher nicht oeffnen koennen. Von
 * ihnen bleibt nur der Titel (Nutzerentscheidung 2026-12-03) - schon im
 * Markdown, damit weder der Konverter noch `raw_data` noch der Rueckfall ohne
 * Konverter die Adresse samt Personen-ID behalten.
 */
final class Markdown
{
    /** So viele Texte gehen hoechstens in einen Aufruf. */
    private const BATCH_SIZE = 50;

    /**
     * `[Titel](Adresse)` mit `ctmd_layout=` in der Adresse. Die Adresse
     * enthaelt keine Leerzeichen und keine schliessende Klammer (ChurchTools
     * kodiert beides), der Titel keine schliessende eckige Klammer.
     */
    private const MENTION_PATTERN = '/\[([^\]\n]*)\]\((?:[^()\s]*[?&\\\\]ctmd_layout=[^()\s]*)\)/';

    /**
     * Ein Text, der schon Tags traegt, stammt aus der Zeit vor dem Editor
     * (oder aus der API) und ist HTML. Der Konverter maskierte es
     * (`&lt;p&gt;`), also bleibt er, wie er ist.
     */
    private const HTML_PATTERN = '/<\/?(?:p|br|strong|b|em|i|u|ul|ol|li|h[1-6]|blockquote|a|div|span)\b[^>]*>/i';

    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Erwaehnungen zu ihrem Titel.
     */
    public static function withoutMentionLinks(string $markdown): string
    {
        return (string) preg_replace(self::MENTION_PATTERN, '$1', $markdown);
    }

    /**
     * Erwaehnungen in allen Zeichenketten einer Antwort zu ihrem Titel - fuer
     * `raw_data`, das sonst die Adresse samt Personen-ID behielte.
     *
     * @param array<mixed> $node
     *
     * @return array<mixed>
     */
    public static function withoutMentionLinksIn(array $node): array
    {
        foreach ($node as $key => $value) {
            if (is_string($value) && str_contains($value, 'ctmd_layout=')) {
                $node[$key] = self::withoutMentionLinks($value);
            } elseif (is_array($value)) {
                $node[$key] = self::withoutMentionLinksIn($value);
            }
        }

        return $node;
    }

    public static function looksLikeHtml(string $text): bool
    {
        return preg_match(self::HTML_PATTERN, $text) === 1;
    }

    /**
     * Die Texte als HTML, unter denselben Schluesseln.
     *
     * Ohne Erwaehnungen sind alle zurueckgegebenen Texte, auch die, die nicht
     * umgewandelt wurden: leere, solche mit HTML und alle, wenn der Aufruf
     * scheitert. Ein Fehler haelt den Abgleich nicht an - der Text steht dann
     * wie vor 2.0.1 da, und der naechste Lauf versucht es wieder.
     *
     * @param array<array-key, string> $texts
     *
     * @return array<array-key, string>
     */
    public function toHtml(array $texts, string $logArea): array
    {
        $texts = array_map(static fn (string $text): string => self::withoutMentionLinks($text), $texts);

        // Gleiche Texte nur einmal: Die Vorkommnisse einer Serie tragen alle
        // dieselbe Beschreibung.
        $pending = [];
        foreach ($texts as $text) {
            if (trim($text) !== '' && !self::looksLikeHtml($text)) {
                $pending[md5($text)] = $text;
            }
        }

        if ($pending === []) {
            return $texts;
        }

        $converted = [];

        try {
            foreach (array_chunk($pending, self::BATCH_SIZE, true) as $batch) {
                $converted += $this->convertBatch($batch);
            }
        } catch (Throwable $exception) {
            // Vor 3.135 gibt es den Konverter nicht - und auch keinen Editor,
            // der Markdown schreibt. Das ist kein Fehler, den jemand sehen muss.
            if (!str_contains($exception->getMessage(), 'error 404')) {
                Log::warning($logArea, 'Formatierung aus ChurchTools konnte nicht umgewandelt werden: ' . $exception->getMessage());
            }

            return $texts;
        }

        foreach ($texts as $key => $text) {
            $html = $converted[md5($text)] ?? null;
            if ($html !== null) {
                $texts[$key] = $html;
            }
        }

        return $texts;
    }

    /**
     * @param array<string, string> $batch md5 => Markdown
     *
     * @return array<string, string> md5 => HTML, nur fuer brauchbare Antworten
     */
    private function convertBatch(array $batch): array
    {
        $sources = [];
        foreach ($batch as $hash => $markdown) {
            $sources[] = [
                'shortName' => $hash,
                'inputScope' => 'description',
                'markdown' => $markdown,
                'outputFormats' => ['html'],
                'outputScopes' => ['description'],
            ];
        }

        $response = $this->client->convertMarkdown($sources);

        $html = [];
        foreach (array_keys($batch) as $hash) {
            $converted = $response[$hash]['description']['html'] ?? null;
            if (is_string($converted) && trim($converted) !== '') {
                $html[$hash] = self::withPageHeadings(trim($converted));
            }
        }

        return $html;
    }

    /**
     * Ueberschriften des Textes unter die der Seite: `h1`/`h2` werden `h3`,
     * alles darunter `h4`. Die Beschreibung steht unter dem Titel des Termins
     * oder der Gruppe; ein `h1` darin waere eine zweite Hauptueberschrift.
     * `h3`/`h4` sind auch die einzigen, die die Ausgabe durchlaesst.
     */
    private static function withPageHeadings(string $html): string
    {
        return (string) preg_replace_callback(
            '/<(\/?)h([1-6])\b([^>]*)>/i',
            static fn (array $match): string => '<' . $match[1] . 'h' . ((int) $match[2] <= 2 ? '3' : '4') . $match[3] . '>',
            $html
        );
    }
}

<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

/**
 * Deckt EventRepository::unchangedSince() ab - die Frage, ob ein Vorkommnis
 * schon genau so gespeichert ist und `updated_at` deshalb stehen bleiben darf.
 *
 * Bis 2.0.0 setzte jeder Sync `updated_at` bei allen Zeilen neu. Daran haengen
 * LAST-MODIFIED und SEQUENCE im Abo und `lastmod` in der Termin-Sitemap -
 * Kalender-Programme und Suchmaschinen sahen stuendlich jeden Termin als
 * geaendert. Beide Fehlerrichtungen zaehlen: Meldet die Methode eine echte
 * Aenderung als „unveraendert", kommt sie im Abo nie an; meldet sie alles als
 * geaendert, ist der alte Fehler zurueck.
 */
final class EventUnchangedSinceTest extends TestCase
{
    private const STORED_AT = '2026-11-01 08:00:00';

    private SqliteWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = new SqliteWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
    }

    public function testAnIdenticalRowKeepsItsTimestamp(): void
    {
        $this->store($this->event());

        $this->assertSame(
            ['123:2026-12-06 10:30:00' => self::STORED_AT],
            (new EventRepository())->unchangedSince([$this->event()])
        );
    }

    /**
     * Jede Spalte, die upsert() ueberschreibt, muss als Aenderung zaehlen.
     * Fehlt eine im Vergleich, kommt genau ihre Aenderung im Abo nie an.
     */
    public function testEveryContentColumnCountsAsAChange(): void
    {
        $changes = [
            'ct_calendar_id' => 8,
            'title' => 'Gottesdienst mit Abendmahl',
            'base_title' => 'Anderer Basistitel',
            'subtitle' => 'Neu',
            'description' => 'Mit Kinderprogramm',
            'end_date' => '2026-12-06 12:30:00',
            'all_day' => true,
            'location' => 'Saal 2',
            'location_at_church' => false,
            'location_data' => '{"city":"Musterstadt"}',
            'image_url' => 'https://example.test/bild.jpg',
            'signup_group_id' => 88,
            'tag_ids' => ',4,',
            'raw_data' => ['base' => ['id' => 123, 'title' => 'anders']],
        ];

        $this->store($this->event());

        foreach ($changes as $column => $value) {
            $this->assertSame(
                [],
                (new EventRepository())->unchangedSince([$this->event([$column => $value])]),
                "Eine Aenderung an {$column} muss updated_at weiterschieben."
            );
        }
    }

    /**
     * MySQL vergleicht Text je nach Kollation ohne Gross-/Kleinschreibung -
     * der Grund, warum der Vergleich in PHP liegt und nicht im SQL.
     */
    public function testACaseOnlyCorrectionIsAChange(): void
    {
        $this->store($this->event());

        $this->assertSame([], (new EventRepository())->unchangedSince([$this->event(['title' => 'GOTTESDIENST'])]));
    }

    /**
     * Ein Null-Zeitstempel bliebe sonst fuer immer stehen - Abo und Sitemap
     * lassen ihn weg, die Zeile haette nie wieder ein Aenderungsdatum.
     */
    public function testAZeroTimestampIsNotKept(): void
    {
        $this->store($this->event(), '0000-00-00 00:00:00');

        $this->assertSame([], (new EventRepository())->unchangedSince([$this->event()]));
    }

    public function testANewOccurrenceHasNoTimestampYet(): void
    {
        $this->store($this->event());

        $this->assertSame(
            [],
            (new EventRepository())->unchangedSince([$this->event(['start_date' => '2026-12-13 10:30:00'])])
        );
    }

    /**
     * Eine Abfrage fuer den ganzen Lauf, nicht eine je Vorkommnis - eine
     * taegliche Serie ueber ein halbes Jahr haette sonst ~180 zusaetzliche.
     */
    public function testOneQueryForAllOccurrences(): void
    {
        $events = [];
        foreach (['06', '13', '20', '27'] as $day) {
            $event = $this->event(['start_date' => "2026-12-{$day} 10:30:00", 'end_date' => "2026-12-{$day} 12:00:00"]);
            $this->store($event);
            $events[] = $event;
        }

        $before = $this->wpdb->num_queries;
        $unchanged = (new EventRepository())->unchangedSince($events);

        $this->assertCount(4, $unchanged);
        $this->assertSame(1, $this->wpdb->num_queries - $before);
    }

    public function testNothingToCompareAsksNothing(): void
    {
        $this->assertSame([], (new EventRepository())->unchangedSince([]));
        $this->assertSame(0, $this->wpdb->num_queries);
    }

    /**
     * MariaDB kuerzt ueberlange Texte auf die Spaltenbreite. Der zweite Lauf
     * muss die so gespeicherte Zeile trotzdem als unveraendert erkennen -
     * sonst wandert `updated_at` stuendlich. Gekuerzt wird in Zeichen: Umlaut
     * und Emoji an der Grenze bleiben ganz.
     */
    public function testAnOverlongTextIsUnchangedOnTheSecondRun(): void
    {
        $long = [
            'title' => str_repeat('a', 254) . 'ä🎉 und mehr',
            'base_title' => str_repeat('ü', 300),
            'subtitle' => str_repeat('b', 254) . '🎉🎉',
            'location' => str_repeat('Saal ö, ', 50),
            'image_url' => 'https://example.test/' . str_repeat('ä', 1200),
        ];
        $widths = ['title' => 255, 'base_title' => 255, 'subtitle' => 255, 'location' => 255, 'image_url' => 1000];

        $stored = [];
        foreach ($long as $column => $value) {
            $stored[$column] = mb_substr($value, 0, $widths[$column], 'UTF-8');
        }
        $this->store($this->event($stored));

        $this->assertCount(1, (new EventRepository())->unchangedSince([$this->event($long)]));
    }

    /**
     * Speichert die Zeile so, wie upsert() sie schreiben wuerde.
     */
    private function store(array $event, string $storedAt = self::STORED_AT): void
    {
        $this->wpdb->seedRow([
            'ct_event_id' => $event['ct_event_id'],
            'ct_calendar_id' => $event['ct_calendar_id'],
            'title' => $event['title'],
            'base_title' => $event['base_title'],
            'subtitle' => $event['subtitle'],
            'description' => $event['description'],
            'start_date' => $event['start_date'],
            'end_date' => $event['end_date'],
            'all_day' => $event['all_day'] ? 1 : 0,
            'location' => $event['location'],
            'location_at_church' => $event['location_at_church'] ? 1 : 0,
            'location_data' => $event['location_data'],
            'image_url' => $event['image_url'],
            'raw_data' => wp_json_encode($event['raw_data']),
            'updated_at' => $storedAt,
        ]);
    }

    private function event(array $overrides = []): array
    {
        return array_replace([
            'ct_event_id' => 123,
            'ct_calendar_id' => 7,
            'title' => 'Gottesdienst',
            'base_title' => 'Gottesdienst',
            'subtitle' => '',
            'description' => '<p>Herzlich willkommen</p>',
            'start_date' => '2026-12-06 10:30:00',
            'end_date' => '2026-12-06 12:00:00',
            'all_day' => false,
            'location' => 'Saal 1',
            'location_at_church' => true,
            'location_data' => '',
            'image_url' => '',
            'raw_data' => ['base' => ['id' => 123, 'title' => 'Gottesdienst']],
        ], $overrides);
    }
}

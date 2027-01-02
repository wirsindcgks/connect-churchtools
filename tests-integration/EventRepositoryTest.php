<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Integration;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Sync\ImageImport;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Die Abfragen der Termintabelle gegen die echte Datenbank (in der CI SQLite,
 * MariaDB und MySQL). Jeder Aufruf geht durch query(), denn $wpdb meldet einen
 * Fehler sonst nur als leeres Ergebnis.
 */
final class EventRepositoryTest extends TestCase
{
    private const CALENDAR = 3;
    private const OTHER_CALENDAR = 4;

    private EventRepository $repository;

    private array $optionsBefore = [];

    protected function setUp(): void
    {
        $this->optionsBefore['ctp_db_version'] = get_option('ctp_db_version', null);

        // Frisch angelegt, damit auch dbDelta() gegen diese Datenbank laeuft.
        global $wpdb;
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ctp_events'));
        delete_option('ctp_db_version');
        Installer::maybeUpgrade();

        $this->repository = new EventRepository();
    }

    protected function tearDown(): void
    {
        $this->repository->deleteAll();

        foreach ($this->optionsBefore as $option => $value) {
            $value === null ? delete_option($option) : update_option($option, $value);
        }
    }

    public function testSavingTwiceOverwritesTheRowAndKeepsItsImage(): void
    {
        $event = self::event(1, '+2 days', ['title' => 'Fest 🎉', 'location' => 'Saal ⛪', 'description' => 'Kommt alle 🙂']);
        $this->save($event);
        $this->query(fn () => $this->repository->setSeriesAttachment(1, 77));

        $stored = $this->query(fn () => $this->repository->findUpcoming())[0];
        $this->assertSame('Fest 🎉', $stored['title']);
        $this->assertSame('Saal ⛪', $stored['location']);
        $this->assertSame('Kommt alle 🙂', $stored['description']);
        $this->assertSame([self::key($event)], array_keys($this->query(fn () => $this->repository->unchangedSince([$event]))));

        $changed = ['title' => 'Sommerfest 🌞'] + $event;
        $this->assertSame([], $this->query(fn () => $this->repository->unchangedSince([$changed])));
        $this->save($changed);

        $this->assertSame(1, $this->query(fn () => $this->repository->count()));
        $row = $this->query(fn () => $this->repository->find((int) $stored['id']));
        $this->assertSame('Sommerfest 🌞', $row['title']);
        $this->assertSame(77, $this->query(fn () => $this->repository->getSeriesAttachmentId(1)));
    }

    public function testAChangeOfCaseOnlyCounts(): void
    {
        $event = self::event(1, '+2 days', ['title' => 'gottesdienst']);
        $this->save($event);

        $corrected = ['title' => 'Gottesdienst'] + $event;
        $this->assertSame([], $this->query(fn () => $this->repository->unchangedSince([$corrected])));

        $this->save($corrected);
        $this->assertSame('Gottesdienst', $this->query(fn () => $this->repository->findUpcoming())[0]['title']);
    }

    /** MySQL und MariaDB kuerzen still; der Vergleich muss dasselbe tun. */
    public function testAnOverlongEventCountsAsUnchangedOnTheNextRun(): void
    {
        $event = self::event(1, '+2 days', [
            'title' => str_repeat('ä', 300),
            'base_title' => str_repeat('ö', 300),
            'subtitle' => str_repeat('ü', 300),
            'location' => str_repeat('Raum ß, ', 50),
            'image_url' => 'https://example.test/' . str_repeat('a', 1100),
        ]);
        $this->save($event);

        $this->assertSame([self::key($event)], array_keys($this->query(fn () => $this->repository->unchangedSince([$event]))));
    }

    public function testSearchIgnoresCaseAndTakesWildcardsLiterally(): void
    {
        $this->save(self::event(1, '+1 day', ['title' => '100% Freude']));
        $this->save(self::event(2, '+2 days', ['title' => '1000 Freunde']));
        $this->save(self::event(3, '+3 days', ['title' => 'Plan a_b']));
        $this->save(self::event(4, '+4 days', ['title' => 'Plan axb', 'subtitle' => 'Taufe']));
        $this->save(self::event(5, '+5 days', ['title' => 'Chor', 'location' => 'Taufkapelle']));

        $search = fn (string $term): array => self::ids($this->query(fn () => $this->repository->findInWindow([], null, null, 0, 0, $term)));

        $this->assertSame([4, 5], $search('tAUF'));
        $this->assertSame([1], $search('%'));
        $this->assertSame([3], $search('a_b'));

        $filters = ['scope' => 'all', 'search' => '0%'];
        $this->assertSame([1], self::ids($this->query(fn () => $this->repository->findForAdmin($filters))));
        $this->assertSame(1, $this->query(fn () => $this->repository->countForAdmin($filters)));
    }

    public function testTagsMatchWholeIdsOnly(): void
    {
        $this->save(self::event(1, '+1 day', ['tag_ids' => ',4,']));
        $this->save(self::event(2, '+2 days', ['tag_ids' => ',14,7,', 'ct_calendar_id' => self::OTHER_CALENDAR]));

        $this->assertSame([1], self::ids($this->query(fn () => $this->repository->findInWindow([], null, null, 0, 0, '', [4]))));
        $this->assertSame([1, 2], self::ids($this->query(fn () => $this->repository->findInWindow([], null, null, 0, 0, '', [4, 7]))));
        $this->assertSame([], $this->query(fn () => $this->repository->findInWindow([], null, null, 0, 0, '', [0])));
        $this->assertSame([self::OTHER_CALENDAR], $this->query(fn () => $this->repository->calendarIdsWithUpcoming([], [14])));

        $tags = $this->query(fn () => $this->repository->tagIdsWithUpcoming());
        sort($tags);
        $this->assertSame([4, 7, 14], $tags);
        $this->assertSame([4], $this->query(fn () => $this->repository->tagIdsWithUpcoming([self::CALENDAR])));
    }

    public function testTimeWindows(): void
    {
        $this->save(self::event(1, '-3 days', ['end_date' => self::stamp('+3 days')]));
        $this->save(self::event(2, '+10 days'));
        $this->save(self::event(3, '+40 days', ['ct_calendar_id' => self::OTHER_CALENDAR]));
        $this->save(self::event(4, '-10 days'));

        $repository = $this->repository;

        $this->assertSame([1, 2, 3], self::ids($this->query(fn () => $repository->findUpcoming())));
        $this->assertSame([2], self::ids($this->query(fn () => $repository->findInWindow([], self::stamp('now'), self::stamp('+20 days')))));
        $this->assertSame([2], self::ids($this->query(fn () => $repository->findInWindow([], null, null, 1, 1))));
        $this->assertSame([3], self::ids($this->query(fn () => $repository->findInWindow([self::OTHER_CALENDAR]))));
        $this->assertSame([1, 2], self::ids($this->query(fn () => $repository->findInRange([], self::stamp('now'), self::stamp('+20 days')))));
        $this->assertSame([2], self::ids($this->query(fn () => $repository->findOnDate(substr(self::stamp('+10 days'), 0, 10), [self::CALENDAR]))));
        $this->assertCount(3, $this->query(fn () => $repository->slugSources([self::CALENDAR])));
        $this->assertTrue($this->query(fn () => $repository->hasEventsFrom([], self::stamp('+20 days'))));
        $this->assertFalse($this->query(fn () => $repository->hasEventsFrom([self::CALENDAR], self::stamp('+20 days'))));
        $this->assertTrue($this->query(fn () => $repository->hasEventsEndingAfter([], self::stamp('+20 days'))));
        $this->assertFalse($this->query(fn () => $repository->hasEventsEndingAfter([], self::stamp('+50 days'))));
        $this->assertTrue($this->query(fn () => $repository->hasEventsBetween([self::CALENDAR], self::stamp('now'), self::stamp('+1 day'))));
        $this->assertFalse($this->query(fn () => $repository->hasEventsBetween([self::OTHER_CALENDAR], self::stamp('now'), self::stamp('+1 day'))));
    }

    public function testSeriesViews(): void
    {
        // Mit Dienst-Ergaenzung im Titel: eine Serie nach dem Grundtitel.
        $this->save(self::event(1, '+1 day', ['title' => 'Andacht (Alex)', 'base_title' => 'Andacht', 'location' => 'Saal']));
        $this->save(self::event(1, '+8 days', ['title' => 'Andacht (Kim)', 'base_title' => 'Andacht']));
        $this->save(self::event(2, '+2 days'));
        $repository = $this->repository;

        $this->assertCount(2, $this->query(fn () => $repository->findSeries(1)));
        $this->assertEquals([1 => 2, 2 => 1], $this->query(fn () => $repository->seriesCounts([1, 2, 9])));

        $series = $this->query(fn () => $repository->findSeriesForAdmin([]));
        $this->assertSame([1, 2], self::ids($series));
        $this->assertSame('Andacht', $series[0]['title']);
        $this->assertSame(2, (int) $series[0]['occurrences']);
        $this->assertSame(2, $this->query(fn () => $repository->countSeriesForAdmin([])));

        $this->assertSame(1, $this->query(fn () => $repository->countWithLocation()));
        $this->assertCount(1, $this->query(fn () => $repository->storedLocations([1, 2])));
        $this->assertSame([self::CALENDAR => ['total' => 3, 'upcoming' => 3]], $this->query(fn () => $repository->countsByCalendar()));
        $this->assertSame(['total' => 3, 'upcoming' => 3, 'past' => 0, 'with_image' => 0], $this->query(fn () => $repository->stats()));

        $this->query(fn () => $repository->resetTitlesToBase());
        $this->assertSame(['Andacht', 'Andacht'], array_column($this->query(fn () => $repository->findSeries(1)), 'title'));
    }

    public function testCleanup(): void
    {
        $kept = self::event(1, '+1 day');
        $this->save($kept);
        $this->save(self::event(1, '+8 days'));
        $this->save(self::event(2, '+2 days'));
        $this->save(self::event(3, '-30 days'));
        $this->save(self::event(4, '+3 days', ['ct_calendar_id' => self::OTHER_CALENDAR]));
        $repository = $this->repository;
        $remaining = fn (): array => self::ids($this->query(fn () => $repository->findForAdmin(['scope' => 'all'])));

        $deleted = $this->query(fn () => $repository->deleteOrphans([self::CALENDAR], new DateTimeImmutable(self::stamp('now')), [self::key($kept)], [2]));
        $this->assertSame(1, $deleted);
        $this->assertSame([3, 1, 2, 4], $remaining());

        $this->assertSame(1, $this->query(fn () => $repository->deleteOlderThan(new DateTimeImmutable(self::stamp('-7 days')))));
        $this->assertSame(1, $this->query(fn () => $repository->deleteFromCalendarsNotIn([self::CALENDAR])));
        $this->assertSame([1, 2], $remaining());

        $this->assertSame([], $this->query(fn () => $repository->orphanedAttachmentIds()));
        $this->assertSame([], $this->query(fn () => $repository->attachmentIdsMissingSizes([ImageImport::IMAGE_META_KEY], '1', '_ctp_sizes_version')));
        $this->assertSame(2, $this->query(fn () => $repository->deleteAll()));
        $this->assertSame([], $remaining());
    }

    public function testImagesMissingSizesAreFoundForAllThreeKinds(): void
    {
        $keys = [ImageImport::IMAGE_META_KEY, GroupSync::IMAGE_META_KEY, PostSync::IMAGE_META_KEY];
        $ids = [];

        try {
            // Termin, Gruppe, Beitrag, fremdes Bild, bereits berechnetes Bild.
            foreach ([$keys[0], $keys[1], $keys[2], null, $keys[1]] as $key) {
                $id = wp_insert_attachment(['post_title' => 'ctp-test', 'post_mime_type' => 'image/webp']);
                $ids[] = $id;

                if ($key !== null) {
                    update_post_meta($id, $key, 'https://example.test/images/' . $id);
                }
            }

            update_post_meta($ids[4], '_ctp_sizes_version', '1');
            // Zwei Merker an einem Bild: Es zaehlt trotzdem nur einmal.
            add_post_meta($ids[1], $keys[2], 'https://example.test/images/doppelt');

            $find = fn (array $keys, string $version, int $limit): array => $this->query(
                fn () => $this->repository->attachmentIdsMissingSizes($keys, $version, '_ctp_sizes_version', $limit)
            );
            // Nur die eigenen: Die Installation kann weitere Bilder haben.
            $own = fn (array $found): array => array_values(array_intersect($found, $ids));

            $all = $find($keys, '1', 1000);
            $this->assertSame(array_slice($ids, 0, 3), $own($all));

            // Die neuen IDs sind die hoechsten, also stehen aeltere davor.
            $older = count($all) - 3;
            $this->assertSame(array_slice($ids, 0, 2), $own($find($keys, '1', $older + 2)));
            $this->assertCount($older + 2, $find($keys, '1', $older + 2));

            $this->assertSame([$ids[0], $ids[1], $ids[2], $ids[4]], $own($find($keys, '2', 1000)));
            $this->assertSame([], $find([], '1', 1000));

            // Verwaist ist nur das Terminbild - der Termin-Abgleich loescht, was hier steht.
            $this->assertSame([$ids[0]], $own($this->query(fn () => $this->repository->orphanedAttachmentIds(1000))));
        } finally {
            foreach ($ids as $id) {
                wp_delete_attachment($id, true);
            }
        }
    }

    /**
     * Fuehrt den Aufruf aus und verlangt, dass keine seiner Abfragen einen
     * Fehler gemeldet hat. $EZSQL_ERROR sammelt alle, `last_error` kennt nur
     * die letzte.
     *
     * @return mixed
     */
    private function query(callable $call)
    {
        global $wpdb, $EZSQL_ERROR;

        $before = count((array) $EZSQL_ERROR);
        $result = $call();

        $this->assertSame('', $wpdb->last_error);
        $this->assertSame([], array_slice((array) $EZSQL_ERROR, $before));

        return $result;
    }

    private function save(array $event): void
    {
        $this->assertTrue($this->query(fn () => $this->repository->upsert($event)));
    }

    private static function event(int $id, string $start, array $fields = []): array
    {
        return $fields + [
            'ct_event_id' => $id,
            'ct_calendar_id' => self::CALENDAR,
            'title' => 'Termin ' . $id,
            'start_date' => self::stamp($start),
            'end_date' => self::stamp($start . ' +1 hour'),
        ];
    }

    /** Zur vollen Minute mittags, damit zwei Aufrufe in einem Test dasselbe ergeben. */
    private static function stamp(string $modifier): string
    {
        $noon = current_datetime()->setTime(12, 0);

        return ($modifier === 'now' ? current_datetime() : $noon->modify($modifier))->format('Y-m-d H:i:s');
    }

    private static function key(array $event): string
    {
        return $event['ct_event_id'] . ':' . $event['start_date'];
    }

    /** @return int[] */
    private static function ids(array $rows): array
    {
        return array_map(static fn (array $row): int => (int) $row['ct_event_id'], $rows);
    }
}

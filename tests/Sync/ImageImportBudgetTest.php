<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Db\LogRepository;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Sync\ImageImportBudget;
use ChurchToolsPlugin\Sync\ImageImportFailures;
use ChurchToolsPlugin\Sync\RunLock;
use ChurchToolsPlugin\Sync\ImageImport;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Das Zeitlimit fuer Bilder: Langsame Bilder duerfen einen Abgleich nicht
 * laenger halten als seine Sperre, und dabei darf kein Bild verloren gehen.
 */
final class ImageImportBudgetTest extends TestCase
{
    private const BASE = 'https://musterkirche.church.tools/images/';

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_post_meta();
        ctp_test_reset_deleted_attachments();
        ctp_test_reset_media();
        ctp_test_install_wpdb();
    }

    public function testTheBudgetEndsExactlyAtItsLimit(): void
    {
        $now = 1000.0;
        $budget = new ImageImportBudget(static function () use (&$now): float {
            return $now;
        });

        $this->assertFalse($budget->exhausted());
        $now += ImageImportBudget::PER_RUN - 0.1;
        $this->assertFalse($budget->exhausted());
        $now += 0.1;
        $this->assertTrue($budget->exhausted());
    }

    /** Auch wenn das letzte Bild knapp vor Schluss beginnt und haengt. */
    public function testImagesStayWellBelowTheRunLock(): void
    {
        $this->assertLessThan(
            RunLock::STALE_AFTER / 2,
            ImageImportBudget::PER_RUN + ImageImportBudget::PER_IMAGE
        );
    }

    public function testShufflingKeepsEveryEntryUnderItsKey(): void
    {
        $items = array_combine(range(501, 540), range(1, 40));
        $first = [];

        for ($run = 0; $run < 20; $run++) {
            $shuffled = ImageImportBudget::shuffled($items);
            $first[] = array_key_first($shuffled);
            ksort($shuffled);
            $this->assertSame($items, $shuffled);
        }

        $this->assertGreaterThan(1, count(array_unique($first)), 'Immer dasselbe Bild vorn blockierte die uebrigen.');
        $this->assertSame([], ImageImportBudget::shuffled([]));
    }

    public function testTheDownloadGetsTheLimitPerImage(): void
    {
        $this->queueImages(1);

        $this->assertSame(301, ImageImport::importImage(self::BASE . '1/neu'));
        $this->assertSame([ImageImportBudget::PER_IMAGE], ctp_test_download_timeouts());
    }

    public function testEventImagesBeyondTheLimitWaitAndNothingIsLost(): void
    {
        // Termin 1 unveraendert, 2 mit neuem Bild, 3 ohne Bild in ChurchTools.
        $attached = [1 => 11, 2 => 12, 3 => 13];
        ctp_test_set_post_meta(11, '_ctp_source_image_url', self::BASE . '1/a');
        ctp_test_set_post_meta(12, '_ctp_source_image_url', self::BASE . '2/alt');
        $images = [1 => self::BASE . '1/a', 2 => self::BASE . '2/neu', 3 => ''];

        $failures = new ImageImportFailures();
        $this->syncEvents($attached, $images, $failures, $this->spent());

        $this->assertSame([], ctp_test_download_calls());
        $this->assertSame([1 => 11, 2 => 12, 3 => null], $attached, 'Das alte Bild bleibt, ein entferntes geht trotzdem.');
        $this->assertSame([13], ctp_test_deleted_attachments());
        $this->assertSame(['Zeitlimit für Bilder erreicht' => 1], $failures->reasons());

        // Der naechste Lauf holt den Rest.
        $this->queueImages(1);
        $failures = new ImageImportFailures();
        $this->syncEvents($attached, [1 => $images[1], 2 => $images[2]], $failures, new ImageImportBudget());

        $this->assertSame([1 => 11, 2 => 301, 3 => null], $attached);
        $this->assertSame([], $failures->reasons());
    }

    /**
     * Neue Zeilen kommen ohne Bild in die Tabelle. Ohne erneutes Eintragen
     * hinge das alte Bild nach einer Verschiebung an keiner Zeile mehr und
     * wuerde als verwaist geloescht.
     */
    public function testTheOldImageIsStampedOnNewRowsWhileTheNewOneWaits(): void
    {
        ctp_test_set_post_meta(12, '_ctp_source_image_url', self::BASE . '2/alt');
        $repository = $this->createMock(EventRepository::class);
        $repository->method('getSeriesAttachmentId')->willReturn(12);
        $repository->expects($this->once())->method('setSeriesAttachment')->with(2, 12);

        (new ReflectionMethod(ImageImport::class, 'syncSeriesImages'))
            ->invoke(null, $repository, [2 => self::BASE . '2/neu'], new ImageImportFailures(), $this->spent());
    }

    public function testTheTimeLimitIsNamedEvenAfterManyOtherReasons(): void
    {
        $failures = new ImageImportFailures();

        for ($i = 1; $i <= 6; $i++) {
            $failures->record("cURL error 28: Operation timed out after 3000{$i} milliseconds");
        }

        ImageImport::importImage(self::BASE . '1', '_ctp_source_image_url', 'churchtools-event-', $failures, $this->spent());

        $this->assertSame(1, $failures->reasons()['Zeitlimit für Bilder erreicht'] ?? 0);
        $this->assertSame(7, $failures->count());
    }

    /** Die Zeit laeuft waehrend des Laufs ab: Was bis dahin geladen ist, zaehlt. */
    public function testImportsBeforeTheLimitAreKept(): void
    {
        $attached = [1 => null, 2 => null, 3 => null];
        $this->queueImages(1);
        $now = -60.0;
        // Je Nachfrage vergeht eine Minute: Start 0, erstes Bild 60, zweites 120.
        $budget = new ImageImportBudget(static function () use (&$now): float {
            return $now += 60.0;
        });

        $failures = new ImageImportFailures();
        $this->syncEvents($attached, [1 => self::BASE . '1', 2 => self::BASE . '2', 3 => self::BASE . '3'], $failures, $budget);

        $this->assertCount(1, ctp_test_download_calls());
        $this->assertCount(1, array_filter($attached));
        $this->assertSame(['Zeitlimit für Bilder erreicht' => 2], $failures->reasons());
    }

    public function testGroupImagesBeyondTheLimitKeepTheirOldImage(): void
    {
        ctp_test_set_option(GroupSync::IMAGES_OPTION, [44 => 11, 45 => 12, 99 => 13]);
        ctp_test_set_post_meta(11, GroupSync::IMAGE_META_KEY, self::BASE . '1/a');
        ctp_test_set_post_meta(12, GroupSync::IMAGE_META_KEY, self::BASE . '2/alt');
        $data = [9 => ['groups' => [
            ['id' => 44, 'image_url' => self::BASE . '1/a'],
            ['id' => 45, 'image_url' => self::BASE . '2/neu'],
            ['id' => 46, 'image_url' => self::BASE . '3/neu'],
        ]]];

        $failures = new ImageImportFailures();
        $this->invoke(GroupSync::class, $data, $failures, $this->spent());

        $this->assertSame([], ctp_test_download_calls());
        $this->assertEquals([44 => 11, 45 => 12], GroupSync::imageMap());
        $this->assertSame([13], ctp_test_deleted_attachments(), 'Nur das Bild der verschwundenen Gruppe geht.');
        $this->assertSame(['Zeitlimit für Bilder erreicht' => 2], $failures->reasons());
        $log = array_column((new LogRepository())->find(), 'message');
        $this->assertSame(['Zeitlimit für Bilder erreicht: 2 Bilder folgen beim nächsten Abgleich.'], $log, 'Eine Zeile je Lauf.');

        $this->queueImages(2);
        $failures = new ImageImportFailures();
        $this->invoke(GroupSync::class, $data, $failures, new ImageImportBudget());

        $this->assertSame([44, 45, 46], $this->sortedKeys(GroupSync::imageMap()));
        $this->assertSame([13, 12], ctp_test_deleted_attachments());
        $this->assertSame([], $failures->reasons());
    }

    public function testPostImagesBeyondTheLimitWaitAndExistingOnesStay(): void
    {
        ctp_test_set_option(PostSync::IMAGES_OPTION, [self::BASE . '1' => 11]);
        ctp_test_set_post_meta(11, PostSync::IMAGE_META_KEY, self::BASE . '1');
        $posts = [['images' => [self::BASE . '1', self::BASE . '2']]];

        $failures = new ImageImportFailures();
        $this->invoke(PostSync::class, $posts, $failures, $this->spent());

        $this->assertSame([], ctp_test_download_calls());
        $this->assertSame([self::BASE . '1' => 11], PostSync::imageMap());
        $this->assertSame([], ctp_test_deleted_attachments());
        $this->assertSame(['Zeitlimit für Bilder erreicht' => 1], $failures->reasons());

        $this->queueImages(1);
        $this->invoke(PostSync::class, $posts, new ImageImportFailures(), new ImageImportBudget());
        $this->assertEquals([self::BASE . '1' => 11, self::BASE . '2' => 301], PostSync::imageMap());
    }

    private function spent(): ImageImportBudget
    {
        $now = 0.0;
        $budget = new ImageImportBudget(static function () use (&$now): float {
            return $now;
        });
        $now = (float) ImageImportBudget::PER_RUN;

        return $budget;
    }

    private function queueImages(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            ctp_test_queue_download((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg=='));
            ctp_test_queue_sideload(301 + $i);
        }
    }

    /**
     * @param array<int, int|null> $attached
     * @param array<int, string>   $images
     */
    private function syncEvents(array &$attached, array $images, ImageImportFailures $failures, ImageImportBudget $budget): void
    {
        $repository = $this->createStub(EventRepository::class);
        $repository->method('getSeriesAttachmentId')->willReturnCallback(static function (int $id) use (&$attached): ?int {
            return $attached[$id];
        });
        $repository->method('setSeriesAttachment')->willReturnCallback(static function (int $id, ?int $attachmentId) use (&$attached): void {
            $attached[$id] = $attachmentId;
        });

        (new ReflectionMethod(ImageImport::class, 'syncSeriesImages'))->invoke(null, $repository, $images, $failures, $budget);
    }

    private function invoke(string $class, array $data, ImageImportFailures $failures, ImageImportBudget $budget): void
    {
        (new ReflectionMethod($class, 'syncImages'))->invoke(null, $data, $failures, $budget);
    }

    /** @return int[] */
    private function sortedKeys(array $map): array
    {
        $keys = array_keys($map);
        sort($keys);

        return $keys;
    }
}

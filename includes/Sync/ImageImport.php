<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Sync;

use ChurchToolsPlugin\Db\EventRepository;
use ChurchToolsPlugin\Frontend\CardImage;
use ChurchToolsPlugin\Log;

/**
 * Holt die Bilder aus ChurchTools in die Mediathek - die Terminbilder im
 * Abgleich, dazu die Bilder der Gruppen und Beitraege.
 */
final class ImageImport
{
    /**
     * Merker der Terminbilder. Gruppen und Beitraege haben eigene - warum, steht
     * an importImage().
     */
    public const IMAGE_META_KEY = '_ctp_source_image_url';

    /** Groesse, in der Termin- und Gruppenbilder abgerufen werden - siehe sizedImageUrl(). */
    public const IMAGE_QUERY = 'w=1600&h=1600&fit=max';

    /** @param array<int, string> $imageUrls Termin-ID => Adresse, '' ohne Bild */
    public static function syncSeriesImages(
        EventRepository $repository,
        array $imageUrls,
        ImageImportFailures $failures,
        ImageImportBudget $budget
    ): void {
        foreach (ImageImportBudget::shuffled($imageUrls) as $ctEventId => $imageUrl) {
            self::syncSeriesImage($repository, $ctEventId, $imageUrl, $failures, $budget);
        }

        $budget->logSkipped();
    }

    /**
     * Imports (or clears) the WP attachment for one series. The "did the image
     * change" check compares against the '_ctp_source_image_url' postmeta stored on
     * the *existing attachment itself* (set in importImage()), not against this
     * table's image_url column — that column gets overwritten with ChurchTools'
     * current value by every upsert() regardless of whether an import ever
     * succeeded, so comparing against it would mean a single failed download (e.g.
     * a transient network error) permanently stops future retries: the next sync
     * would find image_url already "matching" the failed URL and skip re-importing
     * forever. Comparing against the attachment's own postmeta instead means we only
     * ever consider an import successful once it actually is.
     */
    private static function syncSeriesImage(
        EventRepository $repository,
        int $ctEventId,
        string $newImageUrl,
        ?ImageImportFailures $failures = null,
        ?ImageImportBudget $budget = null
    ): void {
        $previousAttachmentId = $repository->getSeriesAttachmentId($ctEventId);

        if ($newImageUrl === '') {
            if ($previousAttachmentId !== null) {
                wp_delete_attachment($previousAttachmentId, true);
                $repository->setSeriesAttachment($ctEventId, null);
            }

            return;
        }

        $importedUrl = $previousAttachmentId !== null
            ? get_post_meta($previousAttachmentId, self::IMAGE_META_KEY, true)
            : null;

        if ($importedUrl === $newImageUrl) {
            // Image unchanged - but occurrences added since the last import were
            // INSERTed with a NULL attachment_id (see EventRepository::upsert()),
            // and returning here used to leave them that way permanently: nothing
            // ever revisits a series whose image didn't change. Those rows then
            // fell back to the raw ChurchTools image_url in the frontend, i.e.
            // hotlinked exactly what importing the image exists to avoid.
            // Re-stamping the series is a single cheap UPDATE.
            $repository->setSeriesAttachment($ctEventId, $previousAttachmentId);

            return;
        }

        $newAttachmentId = self::importImage($newImageUrl, self::IMAGE_META_KEY, 'churchtools-event-', $failures, $budget);

        if ($newAttachmentId === null) {
            // Das alte Bild gilt weiter, auch fuer Zeilen aus diesem Lauf: Bei
            // einem verschobenen Termin haelt sonst keine Zeile es mehr, und
            // orphanedAttachmentIds() loescht es.
            if ($previousAttachmentId !== null) {
                $repository->setSeriesAttachment($ctEventId, $previousAttachmentId);
            }

            return;
        }

        $repository->setSeriesAttachment($ctEventId, $newAttachmentId);

        if ($previousAttachmentId !== null && $previousAttachmentId !== $newAttachmentId) {
            wp_delete_attachment($previousAttachmentId, true);
        }
    }

    /**
     * Sideloads into the media library unattached to any post (post_id 0) — the
     * event row's attachment_id column is the only reference that needs to track it,
     * and tying it to a post would have no meaningful post to tie it to. Records the
     * source URL as postmeta so syncSeriesImage() can detect future changes (see its
     * docblock for why that can't just be the events table's image_url column).
     *
     * Deliberately not media_sideload_image() (WP core's usual one-liner for this):
     * it requires the URL itself to end in a recognizable image extension
     * (`preg_match('/[^\?]+\.(jpe?g|jpe|gif|png|webp|avif)\b/i', $url)` internally)
     * and immediately fails with "Invalid image URL" otherwise — before even
     * attempting a download. ChurchTools' image addresses carry no extension
     * (`/images/{id}/{hash}`, back then `…?q=public/filedownload&id=…&filename=<hash>`), so every
     * single import failed this way (verified: 0 of 154 synced rows ever got an
     * attachment_id, despite 116 of them having an image_url). Downloads manually
     * instead, determining the real file type from the downloaded content via
     * getimagesize() — not from the URL — and converting it to WebP via
     * prepareForSideload() before storing it.
     *
     * Oeffentlich fuer GroupSync, das Gruppenbilder auf demselben Weg holt - aber
     * unter einem *anderen* Merker: EventRepository::orphanedAttachmentIds()
     * haelt jedes Bild mit '_ctp_source_image_url', das keine Terminzeile
     * referenziert, fuer verwaist und loescht es. Ein Gruppenbild unter diesem
     * Merker verschwaende also beim naechsten Termin-Sync.
     *
     * Ist die Zeit des Laufs um ($budget), wird nichts geladen. Fuer den
     * Aufrufer ist das dasselbe wie ein Fehlschlag: null, der naechste Lauf
     * versucht es erneut. Termine und Gruppen behalten so lange ihr bisheriges
     * Bild; bei Beitraegen ist die Adresse der Schluessel, ein ersetztes Bild
     * fehlt dort bis zum naechsten Lauf.
     */
    public static function importImage(
        string $url,
        string $sourceMetaKey = self::IMAGE_META_KEY,
        string $filePrefix = 'churchtools-event-',
        ?ImageImportFailures $failures = null,
        ?ImageImportBudget $budget = null
    ): ?int {
        if ($budget !== null && $budget->exhausted()) {
            $budget->skip();
            $failures?->record(__('Zeitlimit für Bilder erreicht', 'churchtools-plugin'), true);

            return null;
        }

        // Nur laden, was noch fehlt - im Admin sind die Dateien schon da, und
        // die Testreihe stellt die Funktionen ohne sie bereit.
        if (!function_exists('media_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }

        if (!function_exists('download_url')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if (!function_exists('wp_generate_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $downloadedFile = download_url($url, ImageImportBudget::PER_IMAGE);

        if (is_wp_error($downloadedFile)) {
            $reason = ImageImportFailures::reasonFor(
                $downloadedFile->get_error_message(),
                $downloadedFile->get_error_data()
            );
            $failures?->record($reason);
            Log::warning(Log::AREA_IMAGES, self::imageFailureMessage($filePrefix, $reason), ['url' => $url]);

            return null;
        }

        [$sideloadFile, $extension] = self::prepareForSideload($downloadedFile);

        if ($sideloadFile !== $downloadedFile) {
            wp_delete_file($downloadedFile);
        }

        if ($sideloadFile === null) {
            // Typisch fuer eine Anmeldeseite, die mit 200 statt mit 401 kommt.
            $reason = __('Die Antwort ist kein Bild', 'churchtools-plugin');
            $failures?->record($reason);
            Log::warning(Log::AREA_IMAGES, self::imageFailureMessage($filePrefix, $reason), ['url' => $url]);

            return null;
        }

        $attachmentId = media_handle_sideload([
            'name' => $filePrefix . md5($url) . '.' . $extension,
            'tmp_name' => $sideloadFile,
        ], 0);

        if (is_wp_error($attachmentId)) {
            wp_delete_file($sideloadFile);
            $reason = ImageImportFailures::reasonFor(
                $attachmentId->get_error_message(),
                $attachmentId->get_error_data()
            );
            $failures?->record($reason);
            Log::warning(Log::AREA_IMAGES, self::imageFailureMessage($filePrefix, $reason), ['url' => $url]);

            return null;
        }

        update_post_meta((int) $attachmentId, $sourceMetaKey, $url);
        // Beim Import sind die Zusatzgroessen aus CardImage::SIZES schon
        // mitgeschrieben worden (registriert an after_setup_theme, also lange
        // vor diesem Cron-Lauf). Der Vermerk haelt das fest, damit
        // ImageSizeBackfill dieses Bild gar nicht erst anfasst.
        update_post_meta((int) $attachmentId, CardImage::VERSION_META_KEY, CardImage::SIZES_VERSION);

        return (int) $attachmentId;
    }

    /**
     * Die Log-Meldung eines gescheiterten Bild-Imports - Termin oder Gruppe
     * unterschieden am Dateipraefix, ohne dass importImage() einen eigenen
     * Parameter dafuer braucht (siehe dessen Aufrufer: ImageImport selbst und
     * GroupSync::syncImages()).
     */
    private static function imageFailureMessage(string $filePrefix, string $reason): string
    {
        if (str_starts_with($filePrefix, 'churchtools-group-')) {
            $subject = __('Gruppenbild', 'churchtools-plugin');
        } elseif (str_starts_with($filePrefix, 'churchtools-post-')) {
            $subject = __('Beitragsbild', 'churchtools-plugin');
        } else {
            $subject = __('Terminbild', 'churchtools-plugin');
        }

        return sprintf(
            /* translators: 1: "Terminbild", "Gruppenbild" or "Beitragsbild", 2: the underlying error reason */
            __('%1$s konnte nicht importiert werden: %2$s', 'churchtools-plugin'),
            $subject,
            $reason
        );
    }

    /**
     * Die Bildadresse in einer Groesse, die fuer Kachel und Detailansicht reicht.
     *
     * Ohne Parameter liefert `/images/{id}/{hash}` ein Vorschaubild mit
     * 150x150 Pixeln (gemessen 2026-09-15) - auf einer Kachel von 400px
     * Breite pixelig. Die Adresse geht an den Bilddienst Glide (siehe
     * OpenAPI-Spec, `get-images-fileId-hash`), und der kennt `w`, `h` und
     * `fit`:
     *
     * - `w` allein reicht nicht: `?w=1600` ergab 1600x150, die Hoehe blieb
     *   beim Vorgabewert.
     * - `w` und `h` allein schneiden auf genau dieses Format zu. Die Kachel
     *   kennt aber drei Seitenverhaeltnisse (CardDesign::MEDIA_ASPECT_RATIOS),
     *   und Detailansicht wie hervorgehobene Ansicht zeigen das Bild ganz.
     * - `fit=max` haelt das Seitenverhaeltnis und vergroessert nicht:
     *   `w=5000&h=5000&fit=max` lieferte das Original mit 1620x1080. Den in
     *   ChurchTools gespeicherten Bildausschnitt beachtet Glide dabei weiter.
     *
     * 1600 statt mehr: Die `srcset`-Liste einer Kachel endet bei
     * CardImage::CARD_MAX_SRCSET_WIDTH, und die Detailansicht ist hoechstens
     * 480px breit, auf dem Telefon 92vw (CardImage::detailSizes()) - selbst
     * bei dreifacher Pixeldichte bleibt das unter 1600.
     *
     * Angehaengt statt ersetzt: Traegt die Adresse eines Tages selbst eine
     * Abfrage, bleibt die erhalten, und die spaeteren gleichnamigen Parameter
     * gewinnen. Weil sich die Adresse damit aendert, holen syncSeriesImage()
     * und GroupSync::syncImages() jedes vorhandene Bild einmal neu - genau
     * das, was ein Update braucht.
     */
    public static function sizedImageUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . self::IMAGE_QUERY;
    }

    /**
     * Converts the downloaded image to WebP — smaller files, one consistent format
     * regardless of whatever ChurchTools originally stored it as — using WordPress'
     * own image editor abstraction (GD or Imagick, whichever the server has).
     * WebP encoding support isn't guaranteed on every host (this plugin's own local
     * dev environment's GD build lacks it, for instance, and Imagick isn't always
     * installed either), so this falls back to keeping the original format rather
     * than failing the whole import — a differently-formatted image still beats
     * hotlinking ChurchTools' original DSGVO-wise, which is the actual point.
     *
     * @return array{0: ?string, 1: ?string} File path to sideload (WebP copy or the
     *                                       original download) and its extension;
     *                                       both null if the file isn't a real image.
     */
    private static function prepareForSideload(string $downloadedFile): array
    {
        $editor = wp_get_image_editor($downloadedFile);

        if (!is_wp_error($editor) && $editor->supports_mime_type('image/webp')) {
            $webpFile = $downloadedFile . '.webp';
            $saved = $editor->save($webpFile, 'image/webp');

            if (!is_wp_error($saved)) {
                return [$webpFile, 'webp'];
            }
        }

        $imageInfo = @getimagesize($downloadedFile);
        $extension = $imageInfo !== false ? image_type_to_extension($imageInfo[2], false) : false;

        return $extension !== false ? [$downloadedFile, $extension] : [null, null];
    }
}

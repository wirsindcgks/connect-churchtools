<?php

/**
 * Inhalt des Gruppen-Popups (group-grid.php, group-featured.php). Steht je Kachel in
 * einem <template> und wird beim Klick in den gemeinsamen Dialog kopiert -
 * derselbe Weg wie beim Termin-Popup (partials/modal.php, frontend.js).
 *
 * Dieselben Klassen wie die Detailansicht eines Termins, damit Groessen,
 * Abstaende und Bildrahmen gleich aussehen; es fehlt nur der Datums-Chip.
 * Die Kennung des Titels bekommt einen Zusatz: Das Template landet als Kopie
 * im Dialog, waehrend die Kachel mit ihrer eigenen Kennung stehen bleibt.
 *
 * Seit 2.12 auch der Inhalt der Gruppenseite (group-page.php) mit
 * $detailContext = 'page': Titel als h1, und die Angaben neben dem Bild in
 * einer Huelle wie auf der Terminseite.
 *
 * @var array  $group
 * @var string $titleId
 * @var string $detailContext 'page' oder 'popup' (Vorgabe).
 */

use ChurchToolsPlugin\Frontend\CardImage;
use ChurchToolsPlugin\Frontend\Icons;

if (!defined('ABSPATH')) {
    exit;
}

$ctpCardTitleId = $titleId;
$titleId = $titleId . '-detail';
$ctpOnPage = ($detailContext ?? 'popup') === 'page';
$ctpTitleTag = $ctpOnPage ? 'h1' : 'h2';
$ctpPostsTag = $ctpOnPage ? 'h2' : 'h3';
?>
<div class="ctp-events__detail ctp-groups__detail<?php echo $group['image_src'] === '' ? ' ctp-events__detail--no-media' : ''; ?>">
    <?php if ($group['image_src'] !== '') : ?>
        <div class="ctp-events__detail-media">
            <div class="ctp-events__detail-media-frame">
                <img
                    src="<?php echo esc_url($group['image_src']); ?>"
                    <?php if ($group['image_srcset_full'] !== '') : ?>
                        srcset="<?php echo esc_attr($group['image_srcset_full']); ?>"
                        sizes="<?php echo esc_attr(CardImage::detailSizes()); ?>"
                    <?php endif; ?>
                    alt="<?php echo esc_attr((string) ($group['image_alt'] ?? '')); ?>"
                    class="skip-lazy"
                    data-no-lazy="1"
                    loading="eager"
                />
            </div>
        </div>
    <?php endif; ?>
<?php if ($ctpOnPage) : ?>
    <div class="ctp-events__detail-text">
<?php endif; ?>
    <div class="ctp-events__detail-heading">
        <<?php echo $ctpTitleTag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed 'h1' or 'h2'. ?> class="ctp-events__detail-title" id="<?php echo esc_attr($titleId); ?>">
            <?php echo esc_html($group['name']); ?>
            <?php if ($group['places_label'] !== '') : ?>
                <span class="ctp-events__badge"><?php echo esc_html($group['places_label']); ?></span>
            <?php endif; ?>
        </<?php echo $ctpTitleTag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?>>
    </div>
    <?php if ($group['schedule'] !== '') : ?>
        <p class="ctp-events__meta-item ctp-events__meta-item--time">
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons:: returns fixed, hard-coded SVG markup with no request input (see Icons.php docblock). ?>
            <?php echo Icons::clock(); ?>
            <?php echo esc_html($group['schedule']); ?>
        </p>
    <?php endif; ?>
    <?php foreach ($group['place_labels'] ?? [] as $ctpPlaceIndex => $ctpPlaceLabel) : ?>
        <p class="ctp-events__meta-item ctp-events__meta-item--location">
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?>
            <?php echo Icons::location(); ?>
            <?php if (($group['place_map_urls'][$ctpPlaceIndex] ?? '') !== '') : ?>
                <span>
                    <?php echo esc_html($ctpPlaceLabel); ?>
                    <?php
                    $ctpMapUrl = $group['place_map_urls'][$ctpPlaceIndex];
                    $ctpMapPlace = $ctpPlaceLabel;
                    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/map-link.php';
                    ?>
                </span>
            <?php else : ?>
                <?php echo esc_html($ctpPlaceLabel); ?>
            <?php endif; ?>
        </p>
    <?php endforeach; ?>
    <?php if ($group['target_group_label'] !== '') : ?>
        <p class="ctp-events__meta-item ctp-events__meta-item--target-group">
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?>
            <?php echo Icons::person(); ?>
            <?php echo esc_html($group['target_group_label']); ?>
        </p>
    <?php endif; ?>
<?php if ($ctpOnPage) : ?>
    </div>
<?php endif; ?>
    <?php if ($group['description_html'] !== '') : ?>
        <div class="ctp-events__detail-description">
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- EventFormatter::descriptionHtml() runs the raw value through wp_kses() with its own allowlist before adding any markup of its own (see its docblock). ?>
            <?php echo $group['description_html']; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($group['posts'])) : ?>
        <section class="ctp-groups__posts">
            <<?php echo $ctpPostsTag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed 'h2' or 'h3'. ?> class="ctp-groups__posts-title"><?php esc_html_e('Neuigkeiten', 'churchtools-plugin'); ?></<?php echo $ctpPostsTag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?>>
            <?php foreach ($group['posts'] as $ctpGroupPost) : ?>
                <details class="ctp-groups__post">
                    <summary>
                        <span class="ctp-groups__post-title"><?php echo esc_html($ctpGroupPost['title']); ?></span>
                        <?php if ($ctpGroupPost['date_label'] !== '') : ?>
                            <span class="ctp-groups__post-date"><?php echo esc_html($ctpGroupPost['date_label']); ?></span>
                        <?php endif; ?>
                    </summary>
                    <?php if ($ctpGroupPost['description_html'] !== '') : ?>
                        <div class="ctp-events__detail-description">
                            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- EventFormatter::descriptionHtml() runs the raw value through wp_kses() with its own allowlist before adding any markup of its own (see its docblock). ?>
                            <?php echo $ctpGroupPost['description_html']; ?>
                        </div>
                    <?php endif; ?>
                    <?php
                    $ctpGroupPostImages = $ctpGroupPost['image_src'] !== ''
                        ? array_merge([['src' => $ctpGroupPost['image_src'], 'srcset' => $ctpGroupPost['image_srcset_full']]], $ctpGroupPost['gallery'])
                        : [];
                    ?>
                    <?php if ($ctpGroupPostImages !== []) : ?>
                        <div class="ctp-posts__gallery">
                            <?php foreach ($ctpGroupPostImages as $image) : ?>
                                <img
                                    src="<?php echo esc_url($image['src']); ?>"
                                    <?php if ($image['srcset'] !== '') : ?>
                                        srcset="<?php echo esc_attr($image['srcset']); ?>"
                                        sizes="<?php echo esc_attr(CardImage::detailSizes()); ?>"
                                    <?php endif; ?>
                                    alt=""
                                    loading="lazy"
                                />
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php
    $ctpCtaInPopup = true;
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/group-cta.php';
    unset($ctpCtaInPopup);
    ?>
</div>
<?php
$titleId = $ctpCardTitleId;

<?php

/**
 * Kachelraster der Beitraege ([ctp_posts], Block, WPBakery). Ueberschreibbar
 * durch eine Kopie unter yourtheme/churchtools-plugin/post-grid.php.
 *
 * Aufgebaut wie group-grid.php, mit denselben Klassen, damit die
 * Einstellungen des Design-Tabs greifen; `ctp-posts` steht zusaetzlich daneben,
 * fuer eigene Regeln eines Themes. Die Zusatzfelder jedes Beitrags (image_src,
 * show_media, date_label, group_label, excerpt_html, description_html,
 * gallery) rechnet PostListRenderer::preparePosts() vor.
 *
 * Was ein Klick auf die Kachel tut, sagt $args['click_behavior'] (seit 2.12):
 * popup oeffnet den ganzen Beitrag (partials/post-detail.php,
 * partials/modal.php), page fuehrt auf die Beitragsseite, none nirgends hin.
 *
 * Mit `finder` und/oder `search` steht die Werkzeugleiste darueber
 * (partials/post-finder.php), mit `paging` der Knopf darunter
 * (partials/post-more.php). Beide arbeiten ueber die data-ctp-group-*-Attribute
 * der Zellen, wie bei den Gruppen.
 *
 * @version 2.12.0
 *
 * @var array $posts
 * @var array $args
 */

use ChurchToolsPlugin\Frontend\CardImage;
use ChurchToolsPlugin\Frontend\ClickTrigger;
use ChurchToolsPlugin\Frontend\EventFormatter;
use ChurchToolsPlugin\Frontend\Icons;

if (!defined('ABSPATH')) {
    exit;
}
?>
<div
    class="ctp-events ctp-events--grid ctp-groups ctp-posts <?php echo esc_attr($args['design_class']); ?>"
    style="--ctp-columns:<?php echo (int) $args['columns']; ?>;<?php echo esc_attr($args['design_style']); ?>"
>
    <?php if (!empty($args['show_toolbar'])) : ?>
        <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/post-finder.php'; ?>
    <?php endif; ?>
    <?php if (empty($posts)) : ?>
        <p class="ctp-events__empty"><?php esc_html_e('Zurzeit gibt es keine Beiträge.', 'churchtools-plugin'); ?></p>
    <?php else : ?>
        <div class="ctp-events__list" role="list">
            <?php foreach ($posts as $index => $ctpPost) : ?>
                <?php $titleId = $args['instance'] . '-' . (int) $index; ?>
                <div
                    class="ctp-events__cell"
                    role="listitem"
                    <?php if (!empty($args['show_toolbar']) || !empty($args['paging'])) : ?>
                        data-ctp-group-id="<?php echo (int) $ctpPost['group_id']; ?>"
                        data-ctp-group-search="<?php echo !empty($args['search']) ? EventFormatter::safeAttr($ctpPost['finder_search']) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr() plus antispambot(), see EventFormatter::safeAttr(). ?>"
                    <?php endif; ?>
                    <?php if (!empty($args['paging']) && $index >= $args['limit']) : ?>
                        hidden
                    <?php endif; ?>
                >
                    <article class="ctp-events__card<?php echo $args['click_behavior'] !== 'none' ? ' ctp-events__card--clickable' : ''; ?> ctp-groups__card ctp-posts__card">
                        <?php if ($ctpPost['show_media']) : ?>
                            <div class="ctp-events__media">
                                <?php if ($ctpPost['image_src'] !== '') : ?>
                                <img
                                    src="<?php echo esc_url($ctpPost['image_src']); ?>"
                                    <?php if ($ctpPost['image_srcset'] !== '') : ?>
                                        srcset="<?php echo esc_attr($ctpPost['image_srcset']); ?>"
                                        sizes="<?php echo esc_attr(CardImage::gridSizes((int) $args['columns'])); ?>"
                                    <?php endif; ?>
                                    alt=""
                                    loading="lazy"
                                />
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="ctp-events__content">
                            <span class="ctp-events__title">
                                <?php
                                // Ausloeser ueber die ganze Kachel. Ein Verweis und kein Knopf, wie
                                // bei den Gruppen: Ohne JavaScript fuehrt er auf die Beitragsseite,
                                // ohne sie zur Gruppe in ChurchTools - der Beitrag selbst hat dort
                                // keine oeffentliche Seite.
                                ?>
                                <?php echo ClickTrigger::open($ctpPost, $args['click_behavior']) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ClickTrigger builds its own escaped markup. ?>
                                    <span id="<?php echo esc_attr($titleId); ?>"><?php echo esc_html($ctpPost['title']); ?></span>
                                <?php echo ClickTrigger::close($args['click_behavior']) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ClickTrigger builds its own escaped markup. ?>
                            </span>
                            <?php if ($ctpPost['date_label'] !== '') : ?>
                                <span class="ctp-events__meta-item ctp-events__meta-item--date">
                                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons:: returns fixed, hard-coded SVG markup with no request input (see Icons.php docblock). ?>
                                    <?php echo Icons::calendar(); ?>
                                    <?php echo esc_html($ctpPost['date_label']); ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($ctpPost['group_label'] !== '') : ?>
                                <span class="ctp-events__meta-item ctp-events__meta-item--group">
                                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?>
                                    <?php echo Icons::person(); ?>
                                    <?php echo esc_html($ctpPost['group_label']); ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($ctpPost['excerpt_html'] !== '') : ?>
                                <div class="ctp-events__excerpt ctp-groups__excerpt">
                                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- GroupListRenderer::excerptHtml() runs the text through EventFormatter::descriptionHtml() (wp_kses() with its own allowlist) or esc_html(). ?>
                                    <?php echo $ctpPost['excerpt_html']; ?>
                                </div>
                            <?php endif; ?>
                            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CardDesign::renderSeparators() builds its own escaped markup. ?>
                            <?php echo $args['design_separators']; ?>
                        </div>
                    </article>
                    <?php
                    if ($args['click_behavior'] === 'popup') {
                        echo '<template class="ctp-events__detail-template">';
                        require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/post-detail.php';
                        echo "</template>\n";
                    }
                    ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (!empty($args['paging'])) : ?>
            <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/post-more.php'; ?>
        <?php endif; ?>
        <?php
        if ($args['click_behavior'] === 'popup') {
            require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/modal.php';
        }
        ?>
    <?php endif; ?>
</div>

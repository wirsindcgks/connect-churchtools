<?php

/**
 * Werkzeugleiste ueber den Beitraegen (post-grid.php): mit `finder` eine
 * Knopfreihe mit den Gruppen, mit `search` das Suchfeld - wie der
 * Gruppenfinder (partials/group-finder.php), mit dessen Klassen und
 * data-Attributen, damit Aussehen und Skript dieselben sind. Welche Gruppen
 * erscheinen, rechnet PostListRenderer::finderGroups() vor.
 *
 * Nicht einzeln ueberschreibbar, wie alle Partials.
 *
 * @var array $args
 */

use ChurchToolsPlugin\Frontend\FinderStrip;
use ChurchToolsPlugin\Frontend\Icons;

if (!defined('ABSPATH')) {
    exit;
}

$questionId = wp_unique_id('ctp-post-finder-question-');
?>
<div class="ctp-events__toolbar<?php echo $args['finder'] ? ' ctp-events__eventfinder ctp-groups__finder' : ' ctp-groups__toolbar'; ?>">
    <?php if ($args['finder']) : ?>
    <p class="ctp-events__finder-label" id="<?php echo esc_attr($questionId); ?>">
        <?php esc_html_e('Was gibt es Neues?', 'churchtools-plugin'); ?>
    </p>
    <div class="ctp-events__finder-row">
        <?php $stripLabels = array_merge([__('Alle', 'churchtools-plugin')], array_values($args['finder_groups'])); ?>
        <div class="<?php echo esc_attr(FinderStrip::classes($stripLabels)); ?>">
            <div class="ctp-events__finder-group" role="group" aria-labelledby="<?php echo esc_attr($questionId); ?>">
                <button
                    type="button"
                    class="ctp-events__finder-btn ctp-events__finder-btn--active"
                    data-ctp-group-filter="id"
                    data-ctp-group-value=""
                    aria-pressed="true"
                ><?php esc_html_e('Alle', 'churchtools-plugin'); ?></button>
                <?php foreach ($args['finder_groups'] as $groupId => $groupName) : ?>
                    <button
                        type="button"
                        class="ctp-events__finder-btn"
                        data-ctp-group-filter="id"
                        data-ctp-group-value="<?php echo (int) $groupId; ?>"
                        aria-pressed="false"
                    ><?php echo esc_html($groupName); ?></button>
                <?php endforeach; ?>
            </div>
            <button type="button" class="ctp-events__finder-scroll ctp-events__finder-scroll--prev" aria-label="<?php esc_attr_e('Vorherige Gruppen anzeigen', 'churchtools-plugin'); ?>" hidden>
                <span aria-hidden="true">&lsaquo;</span>
            </button>
            <button type="button" class="ctp-events__finder-scroll ctp-events__finder-scroll--next" aria-label="<?php esc_attr_e('Weitere Gruppen anzeigen', 'churchtools-plugin'); ?>" hidden>
                <span aria-hidden="true">&rsaquo;</span>
            </button>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($args['search']) : ?>
    <div class="ctp-events__search">
        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons:: returns fixed, hard-coded SVG markup with no request input (see Icons.php docblock). ?>
        <?php echo Icons::search(); ?>
        <input
            type="search"
            class="ctp-events__search-input"
            placeholder="<?php esc_attr_e('Beiträge durchsuchen …', 'churchtools-plugin'); ?>"
            aria-label="<?php esc_attr_e('Beiträge durchsuchen', 'churchtools-plugin'); ?>"
        />
    </div>
    <?php endif; ?>
    <p class="ctp-events__toolbar-empty" hidden><?php esc_html_e('Keine Beiträge gefunden.', 'churchtools-plugin'); ?></p>
    <?php
    $ctpStatusKind = 'posts';
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/status.php';
    ?>
</div>

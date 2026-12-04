<?php

/**
 * Default "month" layout template for the ctp_events output (seit 2.5).
 * Override by copying this file to yourtheme/churchtools-plugin/event-month.php.
 *
 * Das Raster selbst liegt in partials/event-month-grid.php, damit der Endpunkt
 * beim Blaettern und Filtern denselben Markup-Teil neu ausliefern kann - siehe
 * EventListRenderer::renderMonth(). Ein Theme, das diese Vorlage ueberschreibt
 * und das Partial nicht einbindet, bekommt nach dem Blaettern das
 * Standard-Markup.
 *
 * @version 2.5.0
 *
 * @var array $events
 * @var array $args
 * @var array $filterCalendars
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="ctp-events ctp-events--month <?php echo esc_attr($args['design_class']); ?>" style="<?php echo esc_attr($args['design_style']); ?>">
    <?php if ($args['eventfinder']) : ?>
        <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/eventfinder.php'; ?>
    <?php elseif ($args['show_toolbar']) : ?>
        <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/toolbar.php'; ?>
    <?php endif; ?>
    <div class="ctp-events__month-view" data-ctp-month-host data-ctp-month-config="<?php echo esc_attr((string) wp_json_encode($args['month_config'])); ?>">
        <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/event-month-grid.php'; ?>
    </div>
    <?php if ($args['click_behavior'] === 'popup') : ?>
        <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/modal.php'; ?>
    <?php endif; ?>
</div>

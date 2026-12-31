<?php

/**
 * Der Kartenlink hinter einer Ortsangabe (Einstellung `map_link_enabled`,
 * siehe Frontend\MapLink). Ein gewoehnlicher Verweis: Google erfaehrt vom
 * Besucher erst etwas, wenn er klickt, und durch `noreferrer` auch dann nicht,
 * von welcher Seite er kommt.
 *
 * Nicht einzeln ueberschreibbar, wie alle Partials.
 *
 * @var array $event Mit `map_url` und `location`
 */

if (!defined('ABSPATH')) {
    exit;
}

/* translators: %s: location of the event */
$ctpMapLabel = sprintf(__('Auf Google Maps ansehen: %s', 'churchtools-plugin'), (string) $event['location']);
?>
<a class="ctp-events__map-link" href="<?php echo esc_url($event['map_url']); ?>" rel="noreferrer" aria-label="<?php echo esc_attr($ctpMapLabel); ?>"><?php esc_html_e('Auf Google Maps ansehen', 'churchtools-plugin'); ?></a>

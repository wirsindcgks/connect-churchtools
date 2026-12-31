<?php

/**
 * Der Kartenlink hinter einer Ortsangabe (Einstellung `map_link_enabled`,
 * siehe Frontend\MapLink). Ein gewoehnlicher Verweis: Google erfaehrt vom
 * Besucher erst etwas, wenn er klickt, und durch `noreferrer` auch dann nicht,
 * von welcher Seite er kommt.
 *
 * Nicht einzeln ueberschreibbar, wie alle Partials.
 *
 * @var string $ctpMapUrl   aus MapLink, nicht leer
 * @var string $ctpMapPlace die Ortsangabe, fuer die Beschriftung
 */

if (!defined('ABSPATH')) {
    exit;
}

/* translators: %s: location of the event or meeting place of the group */
$ctpMapLabel = sprintf(__('Auf Google Maps ansehen: %s', 'churchtools-plugin'), $ctpMapPlace);
?>
<a class="ctp-events__map-link" href="<?php echo esc_url($ctpMapUrl); ?>" rel="noreferrer" aria-label="<?php echo esc_attr($ctpMapLabel); ?>"><?php esc_html_e('Auf Google Maps ansehen', 'churchtools-plugin'); ?></a>

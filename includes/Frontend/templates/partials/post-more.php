<?php

/**
 * Der Knopf „Weitere Beiträge anzeigen" (post-grid.php mit `paging`). Anders
 * als bei den Terminen (partials/load-more.php) fragt er keinen Server: Die
 * Beitraege stehen schon in der Seite, frontend.js blendet je Klick `limit`
 * weitere ein. Er steht mit `hidden` im Markup und wird vom Skript
 * eingeblendet - ohne JavaScript taete er nichts.
 *
 * Nicht einzeln ueberschreibbar, wie alle Partials.
 *
 * @var array $args
 */

if (!defined('ABSPATH')) {
    exit;
}

// Mit Werkzeugleiste steht die Ansage schon dort (post-finder.php).
if (empty($args['show_toolbar'])) {
    $ctpStatusKind = 'posts';
    require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/status.php';
}
?>
<div class="ctp-events__more">
    <button
        type="button"
        class="ctp-events__load-more ctp-posts__load-more ctp-button"
        data-ctp-step="<?php echo (int) $args['limit']; ?>"
        hidden
    >
        <?php esc_html_e('Weitere Beiträge anzeigen', 'churchtools-plugin'); ?>
    </button>
</div>

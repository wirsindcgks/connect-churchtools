<?php

/**
 * Die eigene Seite eines Beitrags (seit 2.12), als Inhalt der gewaehlten
 * Elternseite (Frontend\PostDetailPage). Ueberschreibbar durch eine Kopie
 * unter yourtheme/churchtools-plugin/post-page.php.
 *
 * Dieselben Klassen wie die eigene Terminseite, damit das Zweispalten-Layout
 * greift; der Inhalt ist der des Popups (partials/post-detail.php).
 *
 * @version 2.12.0
 *
 * @var array  $ctpPost       Aufbereitet von PostListRenderer::preparePosts().
 * @var array  $args
 * @var string $backUrl
 * @var string $designClass
 * @var string $designStyle
 * @var string $detailContext Hier immer 'page', siehe partials/post-detail.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

$titleId = $args['instance'];
?>
<div class="ctp-events ctp-events--detail ctp-groups ctp-posts <?php echo esc_attr($designClass); ?>" style="<?php echo esc_attr($designStyle); ?>">
    <a class="ctp-events__back ctp-button" href="<?php echo esc_url($backUrl); ?>">&larr; <?php esc_html_e('Zurück', 'churchtools-plugin'); ?></a>
    <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/post-detail.php'; ?>
</div>

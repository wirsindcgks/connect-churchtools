<?php

/**
 * Die eigene Seite einer Gruppe (seit 2.12), als Inhalt der gewaehlten
 * Elternseite (Frontend\GroupDetailPage). Ueberschreibbar durch eine Kopie
 * unter yourtheme/churchtools-plugin/group-page.php.
 *
 * Dieselben Klassen wie die eigene Terminseite, damit das Zweispalten-Layout
 * greift; der Inhalt ist der des Popups (partials/group-detail.php).
 *
 * @version 2.12.0
 *
 * @var array  $group         Aufbereitet von GroupListRenderer::prepareGroups().
 * @var array  $args
 * @var string $backUrl
 * @var string $designClass
 * @var string $designStyle
 * @var string $detailContext Hier immer 'page', siehe partials/group-detail.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

$titleId = $args['instance'];
?>
<div class="ctp-events ctp-events--detail ctp-groups <?php echo esc_attr($designClass); ?>" style="<?php echo esc_attr($designStyle); ?>">
    <a class="ctp-events__back ctp-button" href="<?php echo esc_url($backUrl); ?>">&larr; <?php esc_html_e('Zurück', 'churchtools-plugin'); ?></a>
    <?php require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/group-detail.php'; ?>
</div>

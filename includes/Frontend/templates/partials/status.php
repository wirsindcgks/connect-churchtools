<?php

/**
 * Die unsichtbare Zeile, über die assets/js/frontend.js Vorleseprogrammen sagt,
 * was Filter, Suche und Nachladen ergeben haben. Sie steht immer da und ist
 * anfangs leer: Nur in eine vorhandene Zeile mit role="status" wird zuverlässig
 * vorgelesen. Mehrfach je Einbindung schadet nicht, das Skript nimmt die erste.
 *
 * Die Texte kommen übersetzt aus PHP, `%d` ersetzt das Skript.
 *
 * Nicht Teil des Theme-Override-Vertrags, siehe partials/toolbar.php.
 *
 * @var string|null $ctpStatusKind 'groups' für die Gruppen, 'posts' für die Beiträge, sonst Termine.
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctpStatusTexts = match ($ctpStatusKind ?? '') {
    'groups' => [
        'one' => __('1 Gruppe', 'churchtools-plugin'),
        /* translators: %d: number of groups shown */
        'many' => __('%d Gruppen', 'churchtools-plugin'),
        'none' => __('Keine Gruppen gefunden', 'churchtools-plugin'),
    ],
    'posts' => [
        'one' => __('1 Beitrag', 'churchtools-plugin'),
        /* translators: %d: number of posts shown */
        'many' => __('%d Beiträge', 'churchtools-plugin'),
        'none' => __('Keine Beiträge gefunden', 'churchtools-plugin'),
        'moreOne' => __('1 weiterer Beitrag angezeigt', 'churchtools-plugin'),
        /* translators: %d: number of posts just revealed */
        'moreMany' => __('%d weitere Beiträge angezeigt', 'churchtools-plugin'),
    ],
    default => [
        'one' => __('1 Termin', 'churchtools-plugin'),
        /* translators: %d: number of events shown */
        'many' => __('%d Termine', 'churchtools-plugin'),
        'none' => __('Keine Termine gefunden', 'churchtools-plugin'),
        'moreOne' => __('1 weiterer Termin geladen', 'churchtools-plugin'),
        /* translators: %d: number of events just appended */
        'moreMany' => __('%d weitere Termine geladen', 'churchtools-plugin'),
    ],
};
?>
<p class="ctp-events__status" role="status" data-ctp-status-texts="<?php echo esc_attr((string) wp_json_encode($ctpStatusTexts)); ?>"></p>

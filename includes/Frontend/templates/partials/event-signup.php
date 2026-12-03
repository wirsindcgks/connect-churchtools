<?php

/**
 * Der Knopf „Anmelden" eines Termins mit Anmeldegruppe (2.1) - in der
 * Detailansicht und, wenn eingeschaltet, in Liste und Kacheln.
 *
 * Was hier ankommt, hat EventListRenderer::withSignup() schon entschieden:
 * `$event['signup']` steht nur, wenn ChurchTools die Anmeldegruppe oeffentlich
 * fuehrt und sie offen ist; geschlossene Anmeldungen zeigen gar nichts.
 *
 * Gleiches Fenster und dieselbe Form wie der Gruppenknopf (partials/
 * group-cta.php): Die Anmeldung ist ein Absprung nach ChurchTools, und
 * Termine und Gruppen sollen sich gleich bedienen. Ausgebucht ohne Warteliste
 * bleibt der Knopf sichtbar, aber ohne Ziel - der Hinweis daneben sagt warum.
 *
 * Kein `id`: Dasselbe Markup steckt im <template> jeder Kachel. Den Termin
 * nennt deshalb das aria-label, das mit der sichtbaren Beschriftung beginnt
 * (WCAG 2.5.3) - sonst hoerte man in der Linkliste nur mehrmals „Anmelden".
 *
 * @var array  $event
 * @var string $ctpSignupTag 'div' in der Detailansicht, 'span' in Liste und
 *                           Kacheln (dort steht er in einem <span>)
 */

use ChurchToolsPlugin\Frontend\Icons;
use ChurchToolsPlugin\Signup\Signup;

if (!defined('ABSPATH')) {
    exit;
}

$ctpSignup = is_array($event['signup'] ?? null) ? $event['signup'] : null;
$ctpTag = ($ctpSignupTag ?? 'div') === 'span' ? 'span' : 'div';
?>
<?php if ($ctpSignup !== null && (string) ($ctpSignup['url'] ?? '') !== '') : ?>
    <?php
    $ctpFull = ($ctpSignup['status'] ?? '') === Signup::STATUS_FULL;
    /* translators: %s: event title */
    $ctpLabel = sprintf(__('Anmelden: %s', 'churchtools-plugin'), (string) $event['title']);
    ?>
    <<?php echo $ctpTag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 'div' or 'span', fixed above. ?> class="ctp-events__cta-row ctp-events__signup<?php echo $ctpFull ? ' ctp-events__signup--full' : ''; ?>">
        <?php if ($ctpFull) : ?>
            <span class="ctp-events__cta ctp-button ctp-events__cta--disabled" aria-hidden="true">
                <?php esc_html_e('Anmelden', 'churchtools-plugin'); ?>
            </span>
        <?php else : ?>
            <a class="ctp-events__cta ctp-button" href="<?php echo esc_url($ctpSignup['url']); ?>" aria-label="<?php echo esc_attr($ctpLabel); ?>">
                <?php esc_html_e('Anmelden', 'churchtools-plugin'); ?>
                <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons:: returns fixed, hard-coded SVG markup with no request input (see Icons.php docblock). ?>
                <?php echo Icons::external(); ?>
            </a>
        <?php endif; ?>
        <?php if ((string) ($ctpSignup['places_label'] ?? '') !== '') : ?>
            <span class="ctp-events__badge ctp-events__signup-places"><?php echo esc_html($ctpSignup['places_label']); ?></span>
        <?php endif; ?>
    </<?php echo $ctpTag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?>>
<?php endif; ?>

<?php

/**
 * Der Absprung zu einer Gruppe in ChurchTools - ein Button, kein Kachel-Klick
 * (plan.md, G3/G4). Gleiches Fenster: Ein neuer Tab ohne Ankuendigung ist fuer
 * Screenreader schwerer zu bemerken, und der Button sagt schon, wohin es geht.
 *
 * `aria-describedby` nennt den Gruppennamen dazu: Sonst hoerte man in der
 * Linkliste eines Screenreaders nur mehrmals „In ChurchTools ansehen".
 *
 * Ob er erscheint, steht unter Gruppen -> Synchronisation (`$args['cta']`);
 * group-detail.php setzt `$ctpCtaInPopup`, sonst ist es eine Kachel. Die
 * Entscheidung faellt hier, damit Vorlagen im Theme nichts anpassen muessen.
 *
 * @var array  $group
 * @var string $titleId
 */

use ChurchToolsPlugin\Frontend\GroupListRenderer;
use ChurchToolsPlugin\Frontend\Icons;

if (!defined('ABSPATH')) {
    exit;
}

$ctpCtaMode = $args['cta'] ?? 'both';
$ctpCtaShown = $ctpCtaMode !== 'none' && ($ctpCtaMode !== 'popup' || !empty($ctpCtaInPopup));
?>
<?php if ($ctpCtaShown && (string) ($group['url'] ?? '') !== '') : ?>
    <p class="ctp-events__cta-row">
        <a class="ctp-events__cta ctp-button" href="<?php echo esc_url($group['url']); ?>" aria-describedby="<?php echo esc_attr($titleId); ?>">
            <?php echo esc_html(GroupListRenderer::ctaLabel()); ?>
            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons:: returns fixed, hard-coded SVG markup with no request input (see Icons.php docblock). ?>
            <?php echo Icons::external(); ?>
        </a>
    </p>
<?php endif; ?>

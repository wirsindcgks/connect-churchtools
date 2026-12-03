<?php

/**
 * Die Tags eines Termins als Kennzeichen (seit 2.3) - in Liste, Kacheln,
 * „Naechster Termin" und Detailansicht dasselbe Markup.
 *
 * Was hier ankommt, hat EventListRenderer::withCalendarMeta() schon
 * entschieden: `$event['tags']` enthaelt nur die im Reiter „Tags" angehakten,
 * nach Namen sortiert. Die Farbe ist ein Name aus Sync\TagList::COLORS und
 * wird zur Klasse `ctp-events__tag--<farbe>` (frontend.css); `basic` nimmt die
 * Akzentfarbe, also die Kalenderfarbe des Termins.
 *
 * Eine Liste und kein Fliesstext, damit Vorleser die Zahl nennen. Kein Link:
 * Wohin er fuehren sollte, ist offen - der Filter haengt an der jeweiligen
 * Liste, nicht an einer Adresse.
 *
 * @var array  $event
 * @var string $ctpTagsTag 'div' in der Detailansicht, 'span' in Liste und
 *                         Kacheln (die liegen in einem <span>-Rumpf).
 */

if (!defined('ABSPATH')) {
    exit;
}

$ctpTags = is_array($event['tags'] ?? null) ? $event['tags'] : [];
$ctpTagsWrapper = ($ctpTagsTag ?? 'div') === 'span' ? 'span' : 'div';
?>
<?php if ($ctpTags !== []) : ?>
    <<?php echo $ctpTagsWrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 'div' or 'span', fixed above. ?> class="ctp-events__tags" role="list" aria-label="<?php esc_attr_e('Tags', 'churchtools-plugin'); ?>">
        <?php foreach ($ctpTags as $ctpTag) : ?>
            <span class="ctp-events__tag ctp-events__tag--<?php echo esc_attr((string) $ctpTag['color']); ?>" role="listitem"><?php echo esc_html((string) $ctpTag['name']); ?></span>
        <?php endforeach; ?>
    </<?php echo $ctpTagsWrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?>>
<?php endif; ?>

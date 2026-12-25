<?php

/**
 * Das Raster der Monatsansicht (seit 2.5) samt Kopf mit Monatsname und
 * Navigation - pulled out of event-month.php so the endpoint can render the
 * same markup for another month or another filter (see
 * EventListRenderer::renderMonth()).
 *
 * Not part of the theme-override contract: only event-{layout}.php files are
 * looked up via locate_template(), same as partials/event-list-items.php.
 *
 * @var array $args Mit $args['month_view'] aus EventListRenderer::prepareMonth().
 */

use ChurchToolsPlugin\Frontend\AccentColor;
use ChurchToolsPlugin\Frontend\ClickTrigger;

if (!defined('ABSPATH')) {
    exit;
}

$ctpMonth = $args['month_view'];
$ctpMaxVisible = 3;
$ctpWeekdays = [];
foreach ($ctpMonth['weeks'][0] ?? [] as $ctpFirstWeekDay) {
    $ctpName = $GLOBALS['wp_locale']->get_weekday($ctpFirstWeekDay['weekday']);
    $ctpWeekdays[] = ['name' => $ctpName, 'abbrev' => $GLOBALS['wp_locale']->get_weekday_abbrev($ctpName)];
}
?>
<div class="ctp-events__month-head">
    <h3 class="ctp-events__month-title" tabindex="-1" aria-live="polite"><?php echo esc_html($ctpMonth['label']); ?></h3>
    <nav class="ctp-events__month-nav" aria-label="<?php esc_attr_e('Monat wechseln', 'churchtools-plugin'); ?>">
        <?php if ($ctpMonth['prev'] !== null) : ?>
            <a class="ctp-button ctp-button--quiet ctp-events__month-prev" href="<?php echo esc_url(add_query_arg('ctp_month', $ctpMonth['prev'])); ?>" data-ctp-month="<?php echo esc_attr($ctpMonth['prev']); ?>" aria-label="<?php esc_attr_e('Vorheriger Monat', 'churchtools-plugin'); ?>">&lsaquo;</a>
        <?php endif; ?>
        <?php if ($ctpMonth['today'] !== null) : ?>
            <a class="ctp-button ctp-button--quiet ctp-events__month-today" href="<?php echo esc_url(add_query_arg('ctp_month', $ctpMonth['today'])); ?>" data-ctp-month="<?php echo esc_attr($ctpMonth['today']); ?>"><?php esc_html_e('Heute', 'churchtools-plugin'); ?></a>
        <?php endif; ?>
        <?php if ($ctpMonth['next'] !== null) : ?>
            <a class="ctp-button ctp-button--quiet ctp-events__month-next" href="<?php echo esc_url(add_query_arg('ctp_month', $ctpMonth['next'])); ?>" data-ctp-month="<?php echo esc_attr($ctpMonth['next']); ?>" aria-label="<?php esc_attr_e('Nächster Monat', 'churchtools-plugin'); ?>">&rsaquo;</a>
        <?php endif; ?>
    </nav>
</div>
<table class="ctp-events__month-grid">
    <thead>
        <tr>
            <?php foreach ($ctpWeekdays as $ctpWeekday) : ?>
                <th scope="col" abbr="<?php echo esc_attr($ctpWeekday['name']); ?>"><?php echo esc_html($ctpWeekday['abbrev']); ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($ctpMonth['weeks'] as $ctpWeek) : ?>
            <tr>
                <?php foreach ($ctpWeek as $ctpDay) : ?>
                    <?php
                    $ctpCellClass = 'ctp-events__month-cell'
                        . ($ctpDay['in_month'] ? '' : ' ctp-events__month-cell--outside')
                        . ($ctpDay['is_past'] ? ' ctp-events__month-cell--past' : '')
                        . ($ctpDay['is_today'] ? ' ctp-events__month-cell--today' : '');
                    $ctpCount = count($ctpDay['events']);
                    ?>
                    <td class="<?php echo esc_attr($ctpCellClass); ?>" data-ctp-date="<?php echo esc_attr($ctpDay['date']); ?>">
                        <?php if ($ctpDay['in_month']) : ?>
                            <?php
                            $ctpDayName = date_i18n('l, j. F', (int) mysql2date('U', $ctpDay['date'] . ' 00:00:00'));
                            $ctpDayLabel = sprintf(
                                /* translators: 1: weekday and date, e.g. "Sonntag, 6. Dezember", 2: number of events, e.g. "2 Termine" */
                                __('%1$s, %2$s', 'churchtools-plugin'),
                                $ctpDayName,
                                $ctpCount === 0
                                    ? __('keine Termine', 'churchtools-plugin')
                                    /* translators: %d: number of events on this day */
                                    : sprintf(_n('%d Termin', '%d Termine', $ctpCount, 'churchtools-plugin'), $ctpCount)
                            );
                            ?>
                            <button type="button" class="ctp-events__month-day" aria-label="<?php echo esc_attr($ctpDayLabel); ?>" aria-pressed="false" data-ctp-day-label="<?php echo esc_attr($ctpDayName); ?>"><?php echo esc_html((string) $ctpDay['day']); ?></button>
                        <?php else : ?>
                            <span class="ctp-events__month-day"><?php echo esc_html((string) $ctpDay['day']); ?></span>
                        <?php endif; ?>
                        <?php if ($ctpCount > 0) : ?>
                            <ul class="ctp-events__month-entries">
                                <?php foreach ($ctpDay['events'] as $ctpEntry) : ?>
                                    <?php $ctpEvent = $ctpEntry['event']; ?>
                                    <li
                                        class="ctp-events__month-entry<?php echo $ctpEntry['continued'] ? ' ctp-events__month-entry--continued' : (!empty($ctpEvent['all_day']) ? ' ctp-events__month-entry--all-day' : ''); ?>"
                                        data-ctp-calendar="<?php echo esc_attr($ctpEvent['ct_calendar_id']); ?>"
                                        data-ctp-tags="<?php echo esc_attr(implode(' ', array_column($ctpEvent['tags'] ?? [], 'id'))); ?>"
                                        <?php if (($ctpEvent['calendar_color'] ?? '') !== '') : ?>
                                            style="<?php echo esc_attr(AccentColor::style($ctpEvent['calendar_color'])); ?>"
                                        <?php endif; ?>
                                    >
                                        <span class="ctp-events__month-time">
                                            <?php
                                            // Fortsetzung vor Ganztägig: Ab dem zweiten Tag zählt, dass der
                                            // Termin schon läuft - auch bei einer ganztägigen Freizeit.
                                            if ($ctpEntry['continued']) {
                                                esc_html_e('Fortsetzung', 'churchtools-plugin');
                                            } elseif (!empty($ctpEvent['all_day'])) {
                                                esc_html_e('Ganztägig', 'churchtools-plugin');
                                            } else {
                                                echo esc_html(mysql2date((string) get_option('time_format'), $ctpEvent['start_date']));
                                            }
                                            ?>
                                        </span>
                                        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ClickTrigger builds its own escaped attributes internally (esc_url()/esc_attr()), same trust boundary as in event-list-items.php. ?>
                                        <span class="ctp-events__month-name"><?php echo ClickTrigger::open($ctpEvent, $args['click_behavior']); ?><?php echo esc_html($ctpEvent['title']); ?><?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see above. ?><?php echo ClickTrigger::close($args['click_behavior']); ?></span>
                                        <?php if ($args['click_behavior'] === 'popup') : ?>
                                            <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- detail_html is this same event's fields already individually escaped by partials/event-detail-content.php, just pre-rendered server-side (see EventListRenderer::withCalendarMeta()). ?>
                                            <template class="ctp-events__detail-template"><?php echo $ctpEvent['detail_html']; ?></template>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($ctpCount > $ctpMaxVisible) : ?>
                                <button type="button" class="ctp-events__month-more" data-ctp-date="<?php echo esc_attr($ctpDay['date']); ?>"><?php echo esc_html(sprintf(
                                    /* translators: %d: number of further events on this day */
                                    _n('+%d weiterer', '+%d weitere', $ctpCount - $ctpMaxVisible, 'churchtools-plugin'),
                                    $ctpCount - $ctpMaxVisible
                                )); ?></button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php if (!$ctpMonth['has_events']) : ?>
    <p class="ctp-events__empty"><?php esc_html_e('Keine Termine in diesem Monat.', 'churchtools-plugin'); ?></p>
<?php endif; ?>
<div class="ctp-events__month-day-panel" hidden data-ctp-empty="<?php esc_attr_e('Keine Termine an diesem Tag.', 'churchtools-plugin'); ?>"></div>

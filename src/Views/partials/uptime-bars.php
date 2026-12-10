<?php
/**
 * Daily uptime bars. Days before the monitor existed collapse into one
 * "Monitoring since …" segment instead of a row of empty bars.
 *
 * Expects: $series (list of ['date', 'uptime', 'state']), $barsClass, $barsLabel,
 * optional $mobileDays (on phones only the last N days are shown).
 */
$_ub_total = count($series);
$_ub_before = 0;
foreach ($series as $_ub_day) {
    if ($_ub_day['state'] !== 'before') break;
    $_ub_before++;
}
$mobileDays = $mobileDays ?? null;
$_ub_hiddenOnMobile = $mobileDays ? $_ub_total - $mobileDays : 0;

$_ub_long = $_ub_short = $_ub_tiny = $_ub_tipDate = '';
if ($_ub_before > 0 && $_ub_before < $_ub_total) {
    $_ub_first = strtotime($series[$_ub_before]['date']);
    $_ub_date = date(date('Y', $_ub_first) === date('Y') ? 'M j' : 'M j, Y', $_ub_first);
    $_ub_tipDate = date('M j, Y', $_ub_first);
    if ($series[$_ub_before]['date'] === \Core\Time::today()) {
        [$_ub_long, $_ub_short, $_ub_tiny] = ['Monitoring started today', 'Started today', 'Today'];
    } else {
        [$_ub_long, $_ub_short, $_ub_tiny] = ['Monitoring since ' . $_ub_date, 'Since ' . $_ub_date, $_ub_date];
    }
}
?>
<div class="bars <?= e($barsClass ?? '') ?>" role="img" aria-label="<?= e($barsLabel ?? 'Daily uptime') ?>">
    <?php if ($_ub_before > 0): ?>
        <span class="bars-since <?= $_ub_before <= $_ub_hiddenOnMobile ? 'is-old' : '' ?>"
              style="--n: <?= $_ub_before ?>; --n-m: <?= max(0, $_ub_before - $_ub_hiddenOnMobile) ?>"
              <?php if ($_ub_tipDate): ?>data-tip="Monitoring started" data-tip-sub="<?= e($_ub_tipDate) ?>"<?php endif; ?>>
            <?php if ($_ub_long): ?><span class="since-long"><?= e($_ub_long) ?></span><span class="since-short"><?= e($_ub_short) ?></span><span class="since-tiny"><?= e($_ub_tiny) ?></span><?php endif; ?>
        </span>
    <?php endif; ?>
    <?php foreach ($series as $_ub_j => $_ub_day):
        if ($_ub_j < $_ub_before) continue;
        $_ub_label = date('M j, Y', strtotime($_ub_day['date']));
        if ($_ub_day['state'] === 'nodata') { $_ub_cls = ''; $_ub_sub = 'No data'; }
        else { $_ub_cls = 'bar--' . uptime_tone($_ub_day['uptime']); $_ub_sub = number_format($_ub_day['uptime'], 2) . '% uptime'; }
        if ($_ub_j < $_ub_hiddenOnMobile) $_ub_cls .= ' is-old';
    ?><span class="bar <?= $_ub_cls ?>" style="--i: <?= $_ub_j - $_ub_before ?>" data-tip="<?= e($_ub_label) ?>" data-tip-sub="<?= e($_ub_sub) ?>"></span><?php endforeach; ?>
</div>

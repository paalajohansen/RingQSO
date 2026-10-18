<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$tz = local_tz();
$day = $_GET['d'] ?? today_local();
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !checkdate((int)substr($day, 5, 2), (int)substr($day, 8, 2), (int)substr($day, 0, 4))) {
    $day = today_local();
}
$month = $_GET['m'] ?? substr($day, 0, 7);
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = substr($day, 0, 7);
}

$first = new DateTimeImmutable($month . '-01', $tz);
$prev = $first->modify('-1 month')->format('Y-m');
$next = $first->modify('+1 month')->format('Y-m');

// Antall ringer per lokal dag i måneden.
[$mFrom] = local_day_bounds_utc($first->format('Y-m-d'));
[$mTo] = local_day_bounds_utc($first->modify('+1 month')->format('Y-m-d'));
$counts = [];
foreach (q('SELECT starts_at FROM rings WHERE starts_at >= ? AND starts_at < ?', [$mFrom, $mTo]) as $row) {
    $d = to_local($row['starts_at'])->format('Y-m-d');
    $counts[$d] = ($counts[$d] ?? 0) + 1;
}

[$from, $to] = local_day_bounds_utc($day);
$rings = q('SELECT * FROM rings WHERE starts_at >= ? AND starts_at < ? ORDER BY starts_at', [$from, $to])->fetchAll();

$today = today_local();
$gridStart = $first->modify('-' . ((int)$first->format('N') - 1) . ' days');
$daysInMonth = (int)$first->format('t');
$cells = (int)ceil(((int)$first->format('N') - 1 + $daysInMonth) / 7) * 7;

page_head('Kalender', 'kalender');
?>
  <section class="cal-layout">
    <div class="panel cal">
      <div class="panel-head">
        <a class="btn ghost" href="?m=<?= $prev ?>&amp;d=<?= h($day) ?>" aria-label="Forrige måned">‹</a>
        <h2><?= h(ucfirst(MONTHS[(int)$first->format('n') - 1])) ?> <?= $first->format('Y') ?></h2>
        <a class="btn ghost" href="?m=<?= $next ?>&amp;d=<?= h($day) ?>" aria-label="Neste måned">›</a>
      </div>
      <table class="month">
        <thead><tr><?php foreach (['ma', 'ti', 'on', 'to', 'fr', 'lø', 'sø'] as $w): ?><th><?= $w ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php for ($i = 0; $i < $cells; $i++):
            $d = $gridStart->modify("+$i days");
            $ymd = $d->format('Y-m-d');
            $cls = [];
            if ($d->format('Y-m') !== $month) $cls[] = 'out';
            if ($ymd === $today) $cls[] = 'today';
            if ($ymd === $day) $cls[] = 'sel';
            if (!empty($counts[$ymd])) $cls[] = 'has';
            if ($i % 7 === 0) echo '<tr>';
            ?>
            <td class="<?= implode(' ', $cls) ?>"><a href="?m=<?= $d->format('Y-m') ?>&amp;d=<?= $ymd ?>"<?= $ymd === $day ? ' aria-current="date"' : '' ?>><?= $d->format('j') ?><?php if (!empty($counts[$ymd])): ?><i><?= $counts[$ymd] ?></i><?php endif; ?></a></td>
            <?php if ($i % 7 === 6) echo '</tr>';
        endfor; ?>
        </tbody>
      </table>
    </div>

    <div class="day">
      <div class="place"><h2><?= h(ucfirst(format_day(new DateTimeImmutable($day, $tz)))) ?></h2>
        <?php if (current_user()): ?><a class="btn" href="ring_rediger.php?dato=<?= h($day) ?>">Ny ring denne dagen</a><?php endif; ?>
      </div>
      <?php if ($rings): ?>
        <div class="cards one">
          <?php foreach ($rings as $r) ring_card($r); ?>
        </div>
      <?php else: ?>
        <p class="empty">Ingen ringer denne dagen.</p>
      <?php endif; ?>
    </div>
  </section>
<?php
page_foot();

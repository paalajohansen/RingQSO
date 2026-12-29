<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$tz = local_tz();
$day = $_GET['d'] ?? today_local();
if (!valid_ymd($day)) {
    $day = today_local();
}
$month = $_GET['m'] ?? substr($day, 0, 7);
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = substr($day, 0, 7);
}

$first = new DateTimeImmutable($month . '-01', $tz);
$prev = $first->modify('-1 month')->format('Y-m');
$next = $first->modify('+1 month')->format('Y-m');

// Antall ringer per dag i hele rutenettet (også dagene fra nabomånedene).
$gridStart = $first->modify('-' . ((int)$first->format('N') - 1) . ' days');
$daysInMonth = (int)$first->format('t');
$cells = (int)ceil(((int)$first->format('N') - 1 + $daysInMonth) / 7) * 7;
$counts = array_map('count', occurrences_range($gridStart->format('Y-m-d'), $gridStart->modify('+' . ($cells - 1) . ' days')->format('Y-m-d')));

$rings = occurrences_on($day);

$today = today_local();

// Kalenderabonnement: samme adresse som https, og som webcal:// for Apple/Outlook.
$icsUrl = site_url('kalender.ics.php');
$webcal = preg_replace('#^https?://#', 'webcal://', $icsUrl);

page_head('Kalender', 'kalender');
?>
  <section class="cal-layout">
    <div class="cal-side">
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

    <div class="panel subscribe">
      <div class="panel-head"><h2>Abonner i kalender</h2></div>
      <div class="pad">
        <p>Få alle kommende aktiviteter inn i din egen kalender. Navn, frekvens, modus og lenke til aktiviteten følger med, og endringer kommer av seg selv.</p>
        <div class="sub-btns">
          <a class="btn" href="<?= h($webcal) ?>">Abonner i kalender</a>
          <a class="btn ghost" href="https://calendar.google.com/calendar/render?cid=<?= h(rawurlencode($webcal)) ?>" target="_blank" rel="noopener">Google Kalender</a>
          <a class="btn ghost" href="https://outlook.live.com/calendar/0/addfromweb?url=<?= h(rawurlencode($icsUrl)) ?>&amp;name=<?= h(rawurlencode('RingQSO')) ?>" target="_blank" rel="noopener">Outlook.com</a>
        </div>
        <label class="hint" for="icsUrl">Eller kopier adressen og legg den til som kalender fra Internett/URL:</label>
        <input type="text" id="icsUrl" readonly value="<?= h($icsUrl) ?>" onclick="this.select()">
      </div>
    </div>
    </div>

    <div class="day">
      <div class="place"><h2><?= h(ucfirst(format_day(new DateTimeImmutable($day, $tz)))) ?></h2>
        <?php if (current_user()): ?><a class="btn" href="ring_rediger.php?dato=<?= h($day) ?>">Ny aktivitet denne dagen</a><?php endif; ?>
      </div>
      <?php if ($rings): ?>
        <div class="cards one">
          <?php foreach ($rings as $r) ring_card($r); ?>
        </div>
      <?php else: ?>
        <p class="empty">Ingen aktiviteter denne dagen.</p>
      <?php endif; ?>
    </div>
  </section>
<?php
page_foot();

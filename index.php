<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$today = today_local();
$rings = occurrences_on($today);
// Kommende aktiviteter den neste uken.
$upcoming = [];
$tomorrow = (new DateTimeImmutable($today))->modify('+1 day');
foreach (occurrences_range($tomorrow->format('Y-m-d'), $tomorrow->modify('+6 days')->format('Y-m-d')) as $list) {
    array_push($upcoming, ...$list);
}
$upcoming = array_slice($upcoming, 0, 9);

page_head('I dag', 'index');
?>
  <section class="place">
    <h2>Dagens aktiviteter</h2>
    <span class="meta"><?= h(ucfirst(format_day(new DateTimeImmutable('now', local_tz())))) ?></span>
    <?php if (current_user()): ?><a class="btn" href="ring_rediger.php">Ny aktivitet</a><?php endif; ?>
  </section>

  <?php if ($rings): ?>
    <section class="cards" aria-label="Dagens aktiviteter">
      <?php foreach ($rings as $r) ring_card($r); ?>
    </section>
  <?php else: ?>
    <p class="empty">Ingen aktiviteter er satt opp i dag. Se <a href="kalender.php">kalenderen</a> for andre dager.</p>
  <?php endif; ?>

  <?php if ($upcoming): ?>
    <section class="panel">
      <div class="panel-head"><h2>Kommende aktiviteter</h2><a class="meta" href="kalender.php">Hele kalenderen</a></div>
      <div class="cards pad">
        <?php foreach ($upcoming as $r) ring_card($r, true); ?>
      </div>
    </section>
  <?php endif; ?>
<?php
page_foot();

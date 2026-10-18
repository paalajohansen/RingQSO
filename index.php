<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$today = today_local();
[$from, $to] = local_day_bounds_utc($today);
$rings = q('SELECT * FROM rings WHERE starts_at >= ? AND starts_at < ? ORDER BY starts_at', [$from, $to])->fetchAll();
$upcoming = q("SELECT * FROM rings WHERE starts_at >= ? AND status <> 'avsluttet' ORDER BY starts_at LIMIT 6", [$to])->fetchAll();

page_head('I dag', 'index');
?>
  <section class="place">
    <h2>Dagens ringer</h2>
    <span class="meta"><?= h(ucfirst(format_day(new DateTimeImmutable('now', local_tz())))) ?></span>
    <?php if (current_user()): ?><a class="btn" href="ring_rediger.php">Ny ring</a><?php endif; ?>
  </section>

  <?php if ($rings): ?>
    <section class="cards" aria-label="Dagens ringer">
      <?php foreach ($rings as $r) ring_card($r); ?>
    </section>
  <?php else: ?>
    <p class="empty">Ingen ringer er satt opp i dag. Se <a href="kalender.php">kalenderen</a> for andre dager.</p>
  <?php endif; ?>

  <?php if ($upcoming): ?>
    <section class="panel">
      <div class="panel-head"><h2>Kommende ringer</h2><a class="meta" href="kalender.php">Hele kalenderen</a></div>
      <div class="cards pad">
        <?php foreach ($upcoming as $r) ring_card($r, true); ?>
      </div>
    </section>
  <?php endif; ?>
<?php
page_foot();

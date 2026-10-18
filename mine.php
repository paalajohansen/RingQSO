<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();

$sql = 'SELECT DISTINCT r.* FROM rings r LEFT JOIN ring_leaders l ON l.ring_id = r.id
        WHERE (r.owner_id = ? OR l.callsign = ?) AND %s ORDER BY r.starts_at %s LIMIT 50';
[$todayStart] = local_day_bounds_utc(today_local());
$coming = q(sprintf($sql, "(r.starts_at >= ? OR r.status = 'aktiv')", 'ASC'), [$u['id'], $u['callsign'], $todayStart])->fetchAll();
$past = q(sprintf($sql, "r.starts_at < ? AND r.status <> 'aktiv'", 'DESC'), [$u['id'], $u['callsign'], $todayStart])->fetchAll();

page_head('Mine ringer', 'mine');
?>
  <section class="place">
    <h2>Mine ringer</h2>
    <span class="meta">Ringer du har laget, og ringer der <?= h($u['callsign']) ?> er godkjent som ringleder</span>
    <a class="btn" href="ring_rediger.php">Ny ring</a>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>I dag og fremover</h2></div>
    <?php if ($coming): ?>
      <div class="cards pad"><?php foreach ($coming as $r) ring_card($r, true); ?></div>
    <?php else: ?>
      <p class="empty pad">Ingen kommende ringer. <a href="ring_rediger.php">Lag en ny ring</a>.</p>
    <?php endif; ?>
  </section>

  <?php if ($past): ?>
  <section class="panel">
    <div class="panel-head"><h2>Tidligere</h2></div>
    <div class="cards pad"><?php foreach ($past as $r) ring_card($r, true); ?></div>
  </section>
  <?php endif; ?>
<?php
page_foot();

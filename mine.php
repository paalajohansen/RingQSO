<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();

$rings = q('SELECT DISTINCT r.*, o.callsign AS owner_callsign FROM rings r
            LEFT JOIN users o ON o.id = r.owner_id
            LEFT JOIN ring_leaders l ON l.ring_id = r.id
            WHERE r.deleted_at IS NULL AND (r.owner_id = ? OR l.callsign = ? OR ? = 1)
            ORDER BY NOT (r.weekdays <> 0 OR (r.one_day = 1 AND r.valid_from >= ?)), r.start_time, r.name', [$u['id'], $u['callsign'], (int)is_admin($u), today_local()])->fetchAll();

page_head('Mine ringer', 'mine');
?>
  <section class="place">
    <h2>Mine ringer</h2>
    <?php if (is_admin($u)): ?>
      <span class="meta">Alle ringer på siden. Du er administrator og kan endre og slette alle, uten å bli eier av dem.</span>
    <?php else: ?>
      <span class="meta">Ringer du har laget, og ringer der <?= h($u['callsign']) ?> er godkjent som ringleder</span>
    <?php endif; ?>
    <a class="btn ghost" href="import.php">Importer logg</a>
    <a class="btn" href="ring_rediger.php">Ny ring</a>
  </section>

  <?php if (!$rings): ?>
    <p class="empty">Du har ingen ringer ennå. <a href="ring_rediger.php">Lag en ny ring</a>.</p>
  <?php else: ?>
  <section class="panel">
    <div class="scroll">
      <table class="plist series">
        <thead><tr><th>Ring</th><th>Dager</th><th>Kl.</th><th>Ringledere</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach ($rings as $r):
            $next = next_date($r);
            $leaders = array_merge(array_filter([$r['owner_callsign']]), ring_leaders((int)$r['id'])); ?>
          <tr<?= ring_running($r) ? '' : ' class="stopped"' ?>>
            <th><b class="name"><?= h($r['name']) ?></b><small><?= h(format_freq($r['freq_mhz'])) ?> · <?= h($r['mode']) ?></small></th>
            <td><?= h(format_schedule($r)) ?>
              <?php if ($pause = format_pause($r)): ?><small><?= h($pause) ?></small><?php endif; ?>
              <?php if ($next): ?><small><a href="ring.php?id=<?= (int)$r['id'] ?>&amp;dato=<?= h($next) ?>">Neste: <?= h(format_day(new DateTimeImmutable($next))) ?></a></small><?php endif; ?></td>
            <td class="mono"><?= h(hm($r['start_time'])) ?></td>
            <td class="mono"><?= h(implode(', ', $leaders)) ?></td>
            <td class="act"><a class="btn mini ghost" href="statistikk.php?id=<?= (int)$r['id'] ?>">Statistikk</a> <a class="btn mini ghost" href="import.php?id=<?= (int)$r['id'] ?>">Importer</a> <a class="btn mini ghost" href="ring_rediger.php?id=<?= (int)$r['id'] ?>">Endre</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>
<?php
page_foot();

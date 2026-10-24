<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();

$rings = q('SELECT DISTINCT r.*, o.callsign AS owner_callsign FROM rings r
            JOIN users o ON o.id = r.owner_id
            LEFT JOIN ring_leaders l ON l.ring_id = r.id
            WHERE r.owner_id = ? OR l.callsign = ?
            ORDER BY r.weekdays = 0, r.start_time, r.name', [$u['id'], $u['callsign']])->fetchAll();

page_head('Mine ringer', 'mine');
?>
  <section class="place">
    <h2>Mine ringer</h2>
    <span class="meta">Ringer du har laget, og ringer der <?= h($u['callsign']) ?> er godkjent som ringleder</span>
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
            $leaders = array_merge([$r['owner_callsign']], ring_leaders((int)$r['id'])); ?>
          <tr<?= (int)$r['weekdays'] === 0 ? ' class="stopped"' : '' ?>>
            <th><b class="name"><?= h($r['name']) ?></b><small><?= h(format_freq($r['freq_mhz'])) ?> · <?= h($r['mode']) ?></small></th>
            <td><?= h(format_weekdays((int)$r['weekdays'])) ?>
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

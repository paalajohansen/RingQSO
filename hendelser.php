<?php
// Logg (knappen under Brukere): de siste 100 hendelsene fra hendelsesloggen, det ringledere gjør med ringene.
// Bare administratorer. Loggen slettes aldri, men bare de siste 100 vises (inc/hendelser.php).
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/hendelser.php';

$u = require_login();
if (!is_admin($u)) {
    http_response_code(403);
    page_head('Logg');
    echo '<p class="err">Bare administratorer har tilgang til denne siden.</p>';
    page_foot();
    exit;
}

const EVENT_SHOW = 100;

$rows = q('SELECT e.*, r.id AS ring_exists FROM event_log e LEFT JOIN rings r ON r.id = e.ring_id AND r.deleted_at IS NULL
           ORDER BY e.at DESC, e.id DESC LIMIT ' . EVENT_SHOW)->fetchAll();
$total = (int)q('SELECT COUNT(*) FROM event_log')->fetchColumn();

page_head('Logg', 'brukere');
?>
  <section class="place">
    <h2>Logg</h2>
    <span class="meta">De siste <?= EVENT_SHOW ?> hendelsene fra ringlederne<?= $total > EVENT_SHOW ? ' (av ' . $total . ' totalt)' : '' ?>. Tider i norsk tid. Bare administratorer ser denne siden.</span>
    <a class="btn ghost" href="brukere.php">Admin</a>
  </section>

  <section class="panel">
    <?php if (!$rows): ?>
      <p class="pad hint">Ingen hendelser ennå. Her kommer nye, endrede og slettede ringer, og det ringlederne gjør i deltakerlisten.</p>
    <?php else: ?>
    <div class="pad"><input type="text" id="filter" placeholder="Søk etter ringleder, ring, hendelse eller kallesignal" autocomplete="off"></div>
    <div class="scroll">
      <table class="plist" id="logg">
        <thead><tr><th>Tid</th><th>Ringleder</th><th>Ring</th><th>Hendelse</th><th>Detaljer</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $e):
            $at = (new DateTimeImmutable($e['at'], new DateTimeZone('UTC')))->setTimezone(local_tz());
            $ringUrl = $e['ring_exists'] ? 'ring.php?id=' . (int)$e['ring_id'] . ($e['ring_date'] ? '&dato=' . $e['ring_date'] : '') : null; ?>
          <tr>
            <td class="mono"><?= $at->format('d.m.Y H:i:s') ?></td>
            <th><b><?= h($e['callsign'] !== '' ? $e['callsign'] : '–') ?></b></th>
            <td><?php if ($ringUrl): ?><a href="<?= h($ringUrl) ?>"><?= h($e['ring_name']) ?></a><?php else: ?><?= h($e['ring_name']) ?><?php endif; ?>
              <?php if ($e['ring_date']): ?><small class="meta" style="display:block;white-space:nowrap">dagen <?= (new DateTimeImmutable($e['ring_date']))->format('d.m.Y') ?></small><?php endif; ?></td>
            <td><?= h(EVENT_LABEL[$e['event']] ?? $e['event']) ?></td>
            <td><?= h($e['details']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <script>
      document.getElementById('filter').addEventListener('input', function () {
        var s = this.value.trim().toLowerCase();
        document.querySelectorAll('#logg tbody tr').forEach(function (tr) {
          tr.hidden = s !== '' && tr.textContent.toLowerCase().indexOf(s) === -1;
        });
      });
    </script>
    <?php endif; ?>
  </section>
<?php
page_foot();

<?php
// Tidligere ringer for den innloggede: avsluttede ringer der brukeren skrev rapporter eller selv sto på listen.
// Med ?alle=1 vises alle avsluttede ringer. Rapportene er private, så bare egne rapporter telles.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();
$key = report_owner_key();
$all = !empty($_GET['alle']);
$me = base_callsign($u['callsign']);
$year = $_GET['ar'] ?? '';
$year = preg_match('/^\d{4}$/', $year) ? (int)$year : null;

// Ringer der brukeren sto på listen selv, også med /P og lignende.
$onList = [];
foreach (q("SELECT p.session_id, p.callsign FROM participants p JOIN ring_sessions s ON s.id = p.session_id
            JOIN rings r ON r.id = s.ring_id AND r.deleted_at IS NULL
            WHERE s.status = 'avsluttet' AND p.callsign LIKE ?", ['%' . $me . '%']) as $p) {
    if (base_callsign($p['callsign']) === $me) {
        $onList[(int)$p['session_id']] = true;
    }
}

$rows = q("SELECT s.id, s.date, s.start_time, r.id AS ring_id, r.name, COALESCE(s.freq_mhz, r.freq_mhz) AS freq_mhz, r.mode,
                  (SELECT COUNT(*) FROM participants p WHERE p.session_id = s.id) AS n,
                  (SELECT COUNT(*) FROM reports x JOIN participants p ON p.id = x.participant_id
                    WHERE p.session_id = s.id AND x.owner_key = ? AND CHAR_LENGTH(CONCAT(x.rst_sent, x.rst_rcvd)) > 0) AS mine
           FROM ring_sessions s JOIN rings r ON r.id = s.ring_id
           WHERE s.status = 'avsluttet' AND r.deleted_at IS NULL" . ($year ? ' AND YEAR(s.date) = ' . $year : '') . "
           ORDER BY s.date DESC, s.start_time DESC", [$key])->fetchAll();
if (!$all) {
    $rows = array_values(array_filter($rows, fn($r) => $r['mine'] > 0 || isset($onList[(int)$r['id']])));
}

$years = q("SELECT DISTINCT YEAR(s.date) FROM ring_sessions s JOIN rings r ON r.id = s.ring_id AND r.deleted_at IS NULL WHERE s.status = 'avsluttet' ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
$link = fn(array $set) => 'rapporter.php' . (($qs = http_build_query(array_filter($set + ['alle' => $all ? 1 : null, 'ar' => $year])) ) ? '?' . $qs : '');

page_head('Tidligere ringer', 'rapporter');
?>
  <section class="place">
    <h2>Tidligere ringer</h2>
    <span class="meta"><?= $all ? 'Alle avsluttede ringer' : 'Avsluttede ringer der du skrev rapporter eller selv sto på listen' ?>. Rapportene er bare synlige for deg.</span>
    <a class="btn ghost" href="<?= h($all ? $link(['alle' => 0]) : $link(['alle' => 1])) ?>"><?= $all ? 'Bare mine' : 'Vis alle' ?></a>
  </section>

  <?php if (count($years) > 1): ?>
  <nav class="row years" aria-label="År">
    <a class="btn mini<?= $year ? ' ghost' : '' ?>" href="<?= h($link(['ar' => 0])) ?>">Alle år</a>
    <?php foreach ($years as $y): ?>
      <a class="btn mini<?= (int)$y === $year ? '' : ' ghost' ?>" href="<?= h($link(['ar' => (int)$y])) ?>"><?= (int)$y ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php if (!$rows): ?>
    <p class="empty"><?= $all ? 'Ingen avsluttede ringer ennå.' : 'Du har ingen tidligere ringer ennå. Rapportene du skriver i en ring, dukker opp her når ringen er avsluttet.' ?></p>
  <?php else: ?>
  <section class="panel">
    <div class="scroll">
      <table class="plist series">
        <thead><tr><th>Dato</th><th>Ring</th><th class="num">Deltakere</th><th class="num">Dine rapporter</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= h(ucfirst(format_day(new DateTimeImmutable($r['date'])))) ?><small><?= h(substr($r['date'], 0, 4)) ?> · kl. <?= h(hm($r['start_time'])) ?></small></td>
            <td><a class="name" href="ring.php?id=<?= (int)$r['ring_id'] ?>&amp;dato=<?= h($r['date']) ?>"><?= h($r['name']) ?></a><small><?= h(format_freq($r['freq_mhz'])) ?> · <?= h($r['mode']) ?></small></td>
            <td class="num"><?= (int)$r['n'] ?></td>
            <td class="num"><?= (int)$r['mine'] ?: '–' ?></td>
            <td class="act"><a class="btn mini ghost" href="ring.php?id=<?= (int)$r['ring_id'] ?>&amp;dato=<?= h($r['date']) ?>">Se rapport</a><?php if ($r['n'] > 0): ?> <a class="btn mini ghost" href="logg.php?id=<?= (int)$r['ring_id'] ?>&amp;dato=<?= h($r['date']) ?>">ADIF</a><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>
<?php
page_foot();

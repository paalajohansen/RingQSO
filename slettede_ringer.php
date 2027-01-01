<?php
// Slettede ringer (knappen under Brukere): ringer som eieren eller en administrator har slettet.
// Sletting på ring_rediger.php merker bare ringen (rings.deleted_at, migrering 030), så dagene, deltakerlistene og
// rapportene blir liggende. Her kan en administrator gjenopprette ringen, eller slette den endelig.
// Endelig sletting fjerner ringen med alt som hører til (ON DELETE CASCADE) og kan ikke angres.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/hendelser.php';

$u = require_login();
if (!is_admin($u)) {
    http_response_code(403);
    page_head('Slettede ringer');
    echo '<p class="err">Bare administratorer har tilgang til denne siden.</p>';
    page_foot();
    exit;
}

/** Antall dager og innsjekkinger i ringen, til teksten i loggen. */
function held_text(int $ringId): string
{
    $held = q('SELECT COUNT(DISTINCT s.id) AS sessions, COUNT(p.id) AS participants FROM ring_sessions s
               LEFT JOIN participants p ON p.session_id = s.id WHERE s.ring_id = ?', [$ringId])->fetch();
    if (!(int)$held['sessions']) {
        return '';
    }
    return (int)$held['sessions'] . ((int)$held['sessions'] === 1 ? ' dag' : ' dager') . ' og ' . (int)$held['participants']
        . ((int)$held['participants'] === 1 ? ' innsjekking' : ' innsjekkinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $ring = find_ring((int)($_POST['id'] ?? 0), true);
    if (!$ring || $ring['deleted_at'] === null) {
        flash('Ringen finnes ikke blant de slettede ringene lenger.');
        redirect('slettede_ringer.php');
    }
    $what = format_freq($ring['freq_mhz']) . ' ' . $ring['mode'] . ', ' . format_schedule($ring);
    if (isset($_POST['gjenopprett'])) {
        q('UPDATE rings SET deleted_at = NULL, deleted_by = NULL WHERE id = ?', [$ring['id']]);
        log_event($u, $ring, null, 'ring_gjenopprettet', $what . ($ring['deleted_by'] ? ', slettet av ' . $ring['deleted_by'] : ''));
        flash('Ringen ' . $ring['name'] . ' er gjenopprettet og vises igjen på siden.');
    } elseif (isset($_POST['slett_endelig'])) {
        $held = held_text((int)$ring['id']);
        q('DELETE FROM rings WHERE id = ? AND deleted_at IS NOT NULL', [$ring['id']]);
        log_event($u, $ring, null, 'ring_slettet_endelig', $what . ($held !== '' ? ', ' . $held . ' slettet for godt' : ''));
        flash('Ringen ' . $ring['name'] . ' er slettet for godt, sammen med deltakerlister og rapporter.');
    }
    redirect('slettede_ringer.php');
}

$rows = q('SELECT r.*, o.callsign AS owner_callsign,
                  (SELECT COUNT(*) FROM ring_sessions s WHERE s.ring_id = r.id
                     AND EXISTS (SELECT 1 FROM participants p WHERE p.session_id = s.id)) AS held,
                  (SELECT COUNT(*) FROM participants p JOIN ring_sessions s ON s.id = p.session_id WHERE s.ring_id = r.id) AS checkins,
                  (SELECT MAX(s.date) FROM ring_sessions s WHERE s.ring_id = r.id
                     AND EXISTS (SELECT 1 FROM participants p WHERE p.session_id = s.id)) AS last_date
           FROM rings r LEFT JOIN users o ON o.id = r.owner_id
           WHERE r.deleted_at IS NOT NULL
           ORDER BY r.deleted_at DESC, r.id DESC')->fetchAll();

page_head('Slettede ringer', 'brukere');
?>
  <section class="place">
    <h2>Slettede ringer</h2>
    <span class="meta"><?= count($rows) ?> slettet<?= count($rows) === 1 ? ' ring' : 'e ringer' ?>. Deltakerlister og rapporter er tatt vare på til ringen slettes endelig. Tider i norsk tid. Bare administratorer ser denne siden.</span>
    <a class="btn ghost" href="brukere.php">Admin</a>
  </section>

  <section class="panel">
    <?php if (!$rows): ?>
      <p class="pad hint">Ingen slettede ringer. Når en ringleder sletter en ring, havner den her, og du kan gjenopprette den eller slette den endelig.</p>
    <?php else: ?>
    <div class="pad"><input type="text" id="filter" placeholder="Søk etter ring, eier eller hvem som slettet" autocomplete="off"></div>
    <div class="scroll">
      <table class="plist" id="slettede">
        <thead><tr><th>Ring</th><th>Eier</th><th>Holdt</th><th>Slettet</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $at = (new DateTimeImmutable($r['deleted_at'], new DateTimeZone('UTC')))->setTimezone(local_tz()); ?>
          <tr>
            <th><b><?= h($r['name']) ?></b>
              <small><?= h(format_freq($r['freq_mhz'])) ?> · <?= h($r['mode']) ?> · <?= h(format_schedule($r)) ?> <?= h(hm((string)$r['start_time'])) ?></small></th>
            <td><?= h($r['owner_callsign'] ?? '–') ?></td>
            <td class="mono"><?php if (!(int)$r['held']): ?>Aldri holdt<?php else: ?><?= (int)$r['held'] ?> <?= (int)$r['held'] === 1 ? 'gang' : 'ganger' ?>, <?= (int)$r['checkins'] ?> innsj.<?php endif; ?>
              <?php if ($r['last_date']): ?><small class="meta" style="display:block">sist <?= (new DateTimeImmutable($r['last_date']))->format('d.m.Y') ?></small><?php endif; ?></td>
            <td class="mono"><?= $at->format('d.m.Y H:i') ?>
              <?php if ($r['deleted_by']): ?><small class="meta" style="display:block">av <?= h($r['deleted_by']) ?></small><?php endif; ?></td>
            <td class="act">
              <form method="post" class="inline">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" name="gjenopprett" value="1" class="mini">Gjenopprett</button>
              </form>
              <form method="post" class="inline slett-endelig" data-name="<?= h($r['name']) ?>" data-checkins="<?= (int)$r['checkins'] ?>">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" name="slett_endelig" value="1" class="mini danger">Slett endelig</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <script>
      document.getElementById('filter').addEventListener('input', function () {
        var s = this.value.trim().toLowerCase();
        document.querySelectorAll('#slettede tbody tr').forEach(function (tr) {
          tr.hidden = s !== '' && tr.textContent.toLowerCase().indexOf(s) === -1;
        });
      });
      document.querySelectorAll('form.slett-endelig').forEach(function (f) {
        f.addEventListener('submit', function (e) {
          var n = +f.dataset.checkins;
          var msg = 'Slette «' + f.dataset.name + '» for godt?' + (n > 0 ? ' Alle ' + n + ' innsjekkinger, deltakerlister og rapporter forsvinner også.' : '') + ' Det kan ikke angres.';
          if (!confirm(msg)) e.preventDefault();
        });
      });
    </script>
    <?php endif; ?>
  </section>
<?php
page_foot();

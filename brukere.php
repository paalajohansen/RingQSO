<?php
// Brukere: administratoren ser alle registrerte brukere og kan slette dem.
// Sletting går via en egen bekreftelse der kallesignalet må skrives inn, og deretter en dialog i nettleseren.
// Selve slettingen er den samme som på Min side (delete_user): ringer, deltakerlister, rapporter og logger beholdes.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();
if (!is_admin($u)) {
    http_response_code(403);
    page_head('Brukere');
    echo '<p class="err">Bare administratorer har tilgang til denne siden.</p>';
    page_foot();
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['slett_bruker'])) {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $target = q('SELECT id, callsign FROM users WHERE id = ?', [$id])->fetch();
    $typed = strtoupper(trim((string)($_POST['bekreft_kallesignal'] ?? '')));
    if (!$target) {
        flash('Brukeren finnes ikke lenger.');
        redirect('brukere.php');
    } elseif ((int)$target['id'] === (int)$u['id']) {
        $errors[] = 'Du kan ikke slette din egen bruker her. Bruk Min side.';
    } elseif ($typed !== strtoupper($target['callsign']) || ($_POST['bekreft'] ?? '') !== 'SLETT') {
        $errors[] = 'Kallesignalet stemte ikke, så ' . $target['callsign'] . ' ble ikke slettet.';
        $_GET['slett'] = $id;
    } else {
        try {
            delete_user((int)$target['id'], $target['callsign']);
            flash('Brukeren ' . $target['callsign'] . ' er slettet. Ringer og logger er beholdt.');
            redirect('brukere.php');
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }
}

// Bekreftelsessteget: én bruker som er valgt for sletting.
$confirm = null;
if (isset($_GET['slett'])) {
    $confirm = q('SELECT u.id, u.callsign, u.name, u.email, u.created_at,
                  (SELECT COUNT(*) FROM rings r WHERE r.owner_id = u.id) AS rings
                  FROM users u WHERE u.id = ?', [(int)$_GET['slett']])->fetch() ?: null;
    if (!$confirm) {
        $errors[] = 'Brukeren finnes ikke.';
    } elseif ((int)$confirm['id'] === (int)$u['id']) {
        $errors[] = 'Du kan ikke slette din egen bruker her. Bruk Min side.';
        $confirm = null;
    }
}

$users = q('SELECT u.id, u.callsign, u.name, u.email, u.is_admin, u.created_at,
            (SELECT COUNT(*) FROM rings r WHERE r.owner_id = u.id) AS rings
            FROM users u ORDER BY u.callsign')->fetchAll();

page_head('Brukere', 'brukere');
?>
  <section class="place">
    <h2>Brukere</h2>
    <span class="meta"><?= count($users) ?> registrerte brukere. Bare administratorer ser denne siden.</span>
  </section>
  <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>

  <?php if ($confirm): ?>
  <section class="panel form-panel">
    <div class="panel-head"><h2>Slett <?= h($confirm['callsign']) ?>?</h2></div>
    <form method="post" action="brukere.php" class="stack pad" id="slett-bruker">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$confirm['id'] ?>">
      <input type="hidden" name="bekreft" value="">
      <p class="hint">Sletter brukeren <b><?= h($confirm['callsign']) ?></b><?= $confirm['name'] !== '' ? ' (' . h($confirm['name']) . ')' : '' ?>
        med navn, e-post, passord og QRZ.com-innlogging. Ringer, deltakerlister, rapporter og logger blir liggende.
        <?php if ($confirm['rings']): ?>Brukeren eier <?= (int)$confirm['rings'] ?> <?= (int)$confirm['rings'] === 1 ? 'ring' : 'ringer' ?>. De mister eieren, men kan fortsatt ledes av <?= h($confirm['callsign']) ?> og de godkjente ringlederne, og du kan fortsatt styre dem som administrator.<?php endif; ?>
        Sletting kan ikke angres.</p>
      <label>Skriv kallesignalet <?= h($confirm['callsign']) ?> for å bekrefte
        <input type="text" name="bekreft_kallesignal" autocomplete="off" autocapitalize="characters" required></label>
      <div class="row">
        <button type="submit" name="slett_bruker" value="1" class="danger solid">Slett <?= h($confirm['callsign']) ?></button>
        <a class="btn ghost" href="brukere.php">Avbryt</a>
      </div>
    </form>
  </section>
  <script>
    document.getElementById('slett-bruker').addEventListener('submit', function (e) {
      var cs = <?= json_encode($confirm['callsign']) ?>;
      if (this.elements.bekreft_kallesignal.value.trim().toUpperCase() !== cs.toUpperCase()) {
        e.preventDefault();
        alert('Skriv kallesignalet ' + cs + ' nøyaktig for å bekrefte.');
        return;
      }
      if (!confirm('Er du helt sikker? Brukeren ' + cs + ' slettes for godt, og det kan ikke angres.')) {
        e.preventDefault();
        return;
      }
      this.elements.bekreft.value = 'SLETT';
    });
  </script>
  <?php endif; ?>

  <section class="panel">
    <div class="pad"><input type="text" id="filter" placeholder="Søk etter kallesignal, navn eller e-post" autocomplete="off"></div>
    <div class="scroll">
      <table class="plist" id="brukere">
        <thead><tr><th>Kallesignal</th><th>E-post</th><th>Registrert</th><th>Eier ringer</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach ($users as $b): ?>
          <tr>
            <th><b><?= h($b['callsign']) ?></b><?php if ($b['is_admin']): ?><span class="tag-qrt">admin</span><?php endif; ?>
              <?php if ($b['name'] !== ''): ?><small><?= h($b['name']) ?></small><?php endif; ?></th>
            <td><?= h($b['email'] ?? '') ?></td>
            <td class="mono"><?= h(substr((string)$b['created_at'], 0, 10)) ?></td>
            <td class="mono"><?= (int)$b['rings'] ?></td>
            <td class="act">
              <?php if ((int)$b['id'] === (int)$u['id']): ?>
                <span class="meta">Deg</span>
              <?php else: ?>
                <a class="btn mini ghost danger" href="brukere.php?slett=<?= (int)$b['id'] ?>">Slett</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <script>
    document.getElementById('filter').addEventListener('input', function () {
      var s = this.value.trim().toLowerCase();
      document.querySelectorAll('#brukere tbody tr').forEach(function (tr) {
        tr.hidden = s !== '' && tr.textContent.toLowerCase().indexOf(s) === -1;
      });
    });
  </script>
<?php
page_foot();

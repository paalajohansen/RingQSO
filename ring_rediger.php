<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$ring = $id ? find_ring($id) : null;
if ($id && (!$ring || !can_lead($ring, $u))) {
    http_response_code(403);
    exit('Du har ikke tilgang til å endre denne ringen.');
}
$owner = $ring ? is_owner($ring, $u) : true;

// Utgangsverdier: eksisterende ring, kopi av en ring, eller tom.
$src = $ring;
if (!$src && !empty($_GET['kopi'])) {
    $copy = find_ring((int)$_GET['kopi']);
    if ($copy && can_lead($copy, $u)) {
        $src = $copy;
        $srcLeaders = ring_leaders((int)$copy['id']);
    }
}
$start = $src ? to_local($src['starts_at']) : null;
$f = [
    'name' => $src['name'] ?? '',
    'freq' => $src ? rtrim(rtrim((string)$src['freq_mhz'], '0'), '.') : '',
    'mode' => $src['mode'] ?? 'SSB',
    'notes' => $src['notes'] ?? '',
    'date' => $ring ? $start->format('Y-m-d') : (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['dato'] ?? '') ? $_GET['dato'] : today_local()),
    'time' => $start ? $start->format('H:i') : '20:00',
    'leaders' => implode("\n", $ring ? ring_leaders($id) : ($srcLeaders ?? [])),
];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (isset($_POST['slett'])) {
        if (!$ring || !$owner) {
            http_response_code(403);
            exit('Bare den som laget ringen kan slette den.');
        }
        q('DELETE FROM rings WHERE id = ?', [$id]);
        flash('Ringen er slettet.');
        redirect('mine.php');
    }

    foreach (['name', 'freq', 'mode', 'notes', 'date', 'time', 'leaders'] as $k) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $freq = (float)str_replace(',', '.', $f['freq']);
    if ($f['name'] === '' || mb_strlen($f['name']) > 100) $errors[] = 'Ringen må ha et navn (høyst 100 tegn).';
    if ($freq <= 0 || $freq > 300000) $errors[] = 'Skriv frekvensen i MHz, for eksempel 3,650 eller 145,500.';
    if (!in_array($f['mode'], MODES, true)) $errors[] = 'Velg et gyldig modus.';
    if (mb_strlen($f['notes']) > 500) $errors[] = 'Notatet kan være høyst 500 tegn.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date']) || !preg_match('/^\d{2}:\d{2}$/', $f['time'])) $errors[] = 'Velg dato og klokkeslett.';

    $leaders = [];
    if ($owner) {
        foreach (preg_split('/[\s,;]+/', strtoupper($f['leaders']), -1, PREG_SPLIT_NO_EMPTY) as $cs) {
            if (!valid_callsign($cs)) {
                $errors[] = "«$cs» ser ikke ut som et kallesignal.";
            } elseif ($cs !== $u['callsign']) {
                $leaders[$cs] = true;
            }
        }
    }

    if (!$errors) {
        $startsUtc = local_to_utc($f['date'] . ' ' . $f['time']);
        $pdo = db();
        $pdo->beginTransaction();
        if ($ring) {
            q('UPDATE rings SET name = ?, freq_mhz = ?, mode = ?, notes = ?, starts_at = ? WHERE id = ?',
                [$f['name'], $freq, $f['mode'], $f['notes'], $startsUtc, $id]);
        } else {
            q('INSERT INTO rings (owner_id, name, freq_mhz, mode, notes, starts_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$u['id'], $f['name'], $freq, $f['mode'], $f['notes'], $startsUtc]);
            $id = (int)$pdo->lastInsertId();
        }
        if ($owner) {
            q('DELETE FROM ring_leaders WHERE ring_id = ?', [$id]);
            foreach (array_keys($leaders) as $cs) {
                q('INSERT INTO ring_leaders (ring_id, callsign) VALUES (?, ?)', [$id, $cs]);
            }
        }
        $pdo->commit();
        flash($ring ? 'Endringene er lagret.' : 'Ringen er opprettet.');
        redirect('ring.php?id=' . $id);
    }
}

page_head($ring ? 'Endre ring' : 'Ny ring', 'mine');
?>
  <section class="panel form-panel">
    <div class="panel-head"><h2><?= $ring ? 'Endre ' . h($ring['name']) : 'Ny ring' ?></h2>
      <?php if ($ring): ?><a class="meta" href="ring_rediger.php?kopi=<?= $id ?>">Kopier til ny dato</a><?php endif; ?></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <?php if ($ring): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
      <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>
      <label>Navn<input type="text" name="name" value="<?= h($f['name']) ?>" maxlength="100" required placeholder="F.eks. Søndagsringen på 80 m"></label>
      <div class="grid2">
        <label>Frekvens (MHz)<input type="text" name="freq" value="<?= h(str_replace('.', ',', $f['freq'])) ?>" inputmode="decimal" required placeholder="3,650"></label>
        <label>Modus<select name="mode"><?php foreach (MODES as $m): ?><option<?= $m === $f['mode'] ? ' selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></label>
        <label>Dato<input type="date" name="date" value="<?= h($f['date']) ?>" required></label>
        <label>Starter kl.<input type="time" name="time" value="<?= h($f['time']) ?>" required></label>
      </div>
      <label>Notat<textarea name="notes" maxlength="500" rows="3" placeholder="Kort beskrivelse av ringen"><?= h($f['notes']) ?></textarea></label>
      <?php if ($owner): ?>
        <label>Godkjente ringledere
          <textarea name="leaders" rows="3" placeholder="LA1ABC, LB2CD"><?= h($f['leaders']) ?></textarea>
          <span class="hint">Kallesignaler som kan lede ringen når de logger inn. Skill med komma eller linjeskift. Du er alltid ringleder selv.</span>
        </label>
      <?php else: ?>
        <p class="hint">Ringen eies av <?= h($ring['owner_callsign']) ?>, som bestemmer hvem som er godkjente ringledere.</p>
      <?php endif; ?>
      <div class="row">
        <button type="submit"><?= $ring ? 'Lagre' : 'Opprett ring' ?></button>
        <a href="<?= $ring ? 'ring.php?id=' . $id : 'mine.php' ?>">Avbryt</a>
      </div>
    </form>
    <?php if ($ring && $owner): ?>
      <form method="post" class="pad danger-zone" onsubmit="return confirm('Slette ringen med deltakerliste og rapporter?')">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" name="slett" value="1" class="danger">Slett ringen</button>
      </form>
    <?php endif; ?>
  </section>
<?php
page_foot();

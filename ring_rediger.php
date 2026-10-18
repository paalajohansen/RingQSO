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

// Ny ring fra kalenderen: den valgte dagen er krysset av og ringen gjelder fra den dagen.
$fromDay = valid_ymd($_GET['dato'] ?? null) && $_GET['dato'] >= today_local() ? $_GET['dato'] : today_local();
$f = [
    'name' => $ring['name'] ?? '',
    'freq' => $ring ? rtrim(rtrim((string)$ring['freq_mhz'], '0'), '.') : '',
    'mode' => $ring['mode'] ?? 'SSB',
    'notes' => $ring['notes'] ?? '',
    'time' => $ring ? hm($ring['start_time']) : '20:00',
    'weekdays' => $ring ? (int)$ring['weekdays'] : weekday_bit($fromDay),
    'valid_from' => $ring['valid_from'] ?? $fromDay,
    'leaders' => implode("\n", $ring ? ring_leaders($id) : []),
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
        flash('Ringen er slettet, sammen med deltakerlister og rapporter.');
        redirect('mine.php');
    }

    foreach (['name', 'freq', 'mode', 'notes', 'time', 'valid_from', 'leaders'] as $k) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $f['weekdays'] = 0;
    foreach ((array)($_POST['days'] ?? []) as $d) {
        if (ctype_digit((string)$d) && (int)$d >= 0 && (int)$d <= 6) {
            $f['weekdays'] |= 1 << (int)$d;
        }
    }
    $freq = (float)str_replace(',', '.', $f['freq']);
    if ($f['name'] === '' || mb_strlen($f['name']) > 100) $errors[] = 'Ringen må ha et navn (høyst 100 tegn).';
    if ($freq <= 0 || $freq > 300000) $errors[] = 'Skriv frekvensen i MHz, for eksempel 3,650 eller 145,500.';
    if (!in_array($f['mode'], MODES, true)) $errors[] = 'Velg et gyldig modus.';
    if (mb_strlen($f['notes']) > 500) $errors[] = 'Notatet kan være høyst 500 tegn.';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $f['time'])) $errors[] = 'Velg klokkeslett.';
    if (!valid_ymd($f['valid_from'])) $errors[] = 'Velg hvilken dag ringen gjelder fra.';
    if (!$ring && $f['weekdays'] === 0) $errors[] = 'Kryss av minst én ukedag.';

    $leaders = [];
    if ($owner) {
        foreach (preg_split('/[\s,;]+/', strtoupper($f['leaders']), -1, PREG_SPLIT_NO_EMPTY) as $cs) {
            if (!valid_callsign($cs)) {
                $errors[] = "«$cs» ser ikke ut som et kallesignal.";
            } elseif ($cs !== ($ring['owner_callsign'] ?? $u['callsign'])) {
                $leaders[$cs] = true;
            }
        }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $vals = [$f['name'], $freq, $f['mode'], $f['notes'], $f['weekdays'], $f['time'] . ':00', $f['valid_from']];
        if ($ring) {
            q('UPDATE rings SET name = ?, freq_mhz = ?, mode = ?, notes = ?, weekdays = ?, start_time = ?, valid_from = ? WHERE id = ?', [...$vals, $id]);
            // Nytt klokkeslett gjelder også kommende dager som ikke er startet ennå.
            q("UPDATE ring_sessions SET start_time = ? WHERE ring_id = ? AND date >= ? AND status = 'planlagt'", [$f['time'] . ':00', $id, today_local()]);
        } else {
            q('INSERT INTO rings (name, freq_mhz, mode, notes, weekdays, start_time, valid_from, owner_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$vals, $u['id']]);
            $id = (int)$pdo->lastInsertId();
        }
        if ($owner) {
            q('DELETE FROM ring_leaders WHERE ring_id = ?', [$id]);
            foreach (array_keys($leaders) as $cs) {
                q('INSERT INTO ring_leaders (ring_id, callsign) VALUES (?, ?)', [$id, $cs]);
            }
        }
        $pdo->commit();
        if ($f['weekdays'] === 0) {
            flash('Lagret. Ringen har ingen faste dager nå, så den videreføres ikke. Tidligere ringer ligger fortsatt i kalenderen.');
            redirect('mine.php');
        }
        flash($ring ? 'Endringene er lagret.' : 'Ringen er opprettet.');
        redirect('mine.php');
    }
}

page_head($ring ? 'Endre ring' : 'Ny ring', 'mine');
?>
  <section class="panel form-panel">
    <div class="panel-head"><h2><?= $ring ? 'Endre ' . h($ring['name']) : 'Ny ring' ?></h2></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <?php if ($ring): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
      <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>
      <label>Navn<input type="text" name="name" value="<?= h($f['name']) ?>" maxlength="100" required placeholder="F.eks. Søndagsringen på 80 m"></label>
      <div class="grid2">
        <label>Frekvens (MHz)<input type="text" name="freq" value="<?= h(str_replace('.', ',', $f['freq'])) ?>" inputmode="decimal" required placeholder="3,650"></label>
        <label>Modus<select name="mode"><?php foreach (MODES as $m): ?><option<?= $m === $f['mode'] ? ' selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></label>
      </div>
      <fieldset class="days">
        <legend>Dager</legend>
        <div class="day-boxes">
          <?php foreach (['Mandag', 'Tirsdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lørdag', 'Søndag'] as $i => $label): ?>
            <label class="day"><input type="checkbox" name="days[]" value="<?= $i ?>"<?= $f['weekdays'] & (1 << $i) ? ' checked' : '' ?>><span><?= $label ?></span></label>
          <?php endforeach; ?>
        </div>
        <span class="hint"><?= $ring ? 'Fjern alle kryss hvis ringen ikke skal videreføres. Tidligere ringer blir liggende i kalenderen.' : 'Ringen holdes hver uke på dagene du krysser av.' ?></span>
      </fieldset>
      <div class="grid2">
        <label>Starter kl.<input type="time" name="time" value="<?= h($f['time']) ?>" required></label>
        <label>Gjelder fra<input type="date" name="valid_from" value="<?= h($f['valid_from']) ?>" required></label>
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
        <a href="mine.php">Avbryt</a>
      </div>
    </form>
    <?php if ($ring && $owner): ?>
      <form method="post" class="pad danger-zone" onsubmit="return confirm('Slette ringen helt, med alle deltakerlister og rapporter? Vil du bare stoppe den, fjern heller kryssene for dagene.')">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" name="slett" value="1" class="danger">Slett ringen</button>
      </form>
    <?php endif; ?>
  </section>
<?php
page_foot();

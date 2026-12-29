<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/kopa.php';

$u = require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$ring = $id ? find_ring($id) : null;
if ($id && (!$ring || !can_lead($ring, $u))) {
    http_response_code(403);
    exit('Du har ikke tilgang til å endre denne ringen.');
}
// Eieren, eller en administrator som rydder opp. En administrator blir ikke eier av ringen.
$owner = $ring ? can_manage($ring, $u) : true;
$asAdmin = $ring && !is_owner($ring, $u) && is_admin($u);
// Hvor mye som forsvinner hvis ringen slettes.
$held = $ring && $owner ? q('SELECT COUNT(DISTINCT s.id) AS sessions, COUNT(p.id) AS participants FROM ring_sessions s
                             LEFT JOIN participants p ON p.session_id = s.id WHERE s.ring_id = ?', [$id])->fetch() : null;

// Ny ring fra kalenderen: den valgte dagen er krysset av og ringen gjelder fra den dagen.
$fromDay = valid_ymd($_GET['dato'] ?? null) && $_GET['dato'] >= today_local() ? $_GET['dato'] : today_local();
$f = [
    'name' => $ring['name'] ?? '',
    'freq' => $ring ? freq_input($ring['freq_mhz']) : '',
    'mode' => $ring['mode'] ?? 'SSB',
    'notes' => $ring['notes'] ?? '',
    'time' => $ring ? hm($ring['start_time']) : '20:00',
    'weekdays' => $ring && !$ring['one_day'] ? (int)$ring['weekdays'] : weekday_bit($ring['valid_from'] ?? $fromDay),
    'one_day' => (bool)($ring['one_day'] ?? false),
    'every_weeks' => $ring ? every_weeks($ring) : 1,
    'checkin_only' => (bool)($ring['checkin_only'] ?? false),
    'kopa' => is_kopa($ring),
    'valid_from' => $ring['valid_from'] ?? $fromDay,
    // En pause som er over, vises ikke lenger.
    'paused' => format_pause($ring ?? []) !== null,
    'pause_from' => format_pause($ring ?? []) !== null ? $ring['pause_from'] : '',
    'pause_until' => format_pause($ring ?? []) !== null ? (string)$ring['pause_until'] : '',
    'leaders' => implode("\n", $ring ? ring_leaders($id) : []),
];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (isset($_POST['slett'])) {
        if (!$ring || !$owner) {
            http_response_code(403);
            exit('Bare den som laget ringen, eller en administrator, kan slette den.');
        }
        if ($held['participants'] > 0 && empty($_POST['bekreft'])) {
            flash('Ringen ble ikke slettet. Kryss av for at deltakerlistene skal slettes også.');
            redirect('ring_rediger.php?id=' . $id);
        }
        q('DELETE FROM rings WHERE id = ?', [$id]);
        flash('Ringen er slettet, sammen med deltakerlister og rapporter.');
        redirect('mine.php');
    }

    foreach (['name', 'freq', 'mode', 'notes', 'time', 'valid_from', 'leaders', 'pause_from', 'pause_until'] as $k) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $f['one_day'] = ($_POST['repeat'] ?? '') === 'en';
    $f['checkin_only'] = !empty($_POST['checkin_only']);
    // KOPA holdes én dag og logges som «Kun innsjekk» (det følger av KOPA, så krysset lagres ikke).
    $f['kopa'] = !empty($_POST['kopa']);
    if ($f['kopa']) {
        $f['one_day'] = true;
        $f['checkin_only'] = false;
        if ($f['notes'] === '') $f['notes'] = KOPA_NOTES;
    }
    $f['paused'] = !empty($_POST['paused']);
    $f['every_weeks'] = (int)($_POST['every_weeks'] ?? 1);
    if ($f['every_weeks'] < 1 || $f['every_weeks'] > 4) $f['every_weeks'] = 1;
    $f['weekdays'] = 0;
    foreach ((array)($_POST['days'] ?? []) as $d) {
        if (ctype_digit((string)$d) && (int)$d >= 0 && (int)$d <= 6) {
            $f['weekdays'] |= 1 << (int)$d;
        }
    }
    // Retter vanlige skrivefeil, f.eks. 3.725 eller 3725 (kHz) til 3,725 MHz.
    $freq = parse_freq($f['freq']) ?? 0.0;
    if ($freq > 0) $f['freq'] = freq_input($freq);
    if ($f['name'] === '' || mb_strlen($f['name']) > 100) $errors[] = 'Aktiviteten må ha et navn (høyst 100 tegn).';
    if ($freq <= 0 || $freq > 300000) $errors[] = 'Skriv frekvensen i MHz, for eksempel 3,650 eller 145,500.';
    if (!in_array($f['mode'], MODES, true)) $errors[] = 'Velg et gyldig modus.';
    if (mb_strlen($f['notes']) > 500) $errors[] = 'Notatet kan være høyst 500 tegn.';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $f['time'])) $errors[] = 'Velg klokkeslett.';
    if (!valid_ymd($f['valid_from'])) {
        $errors[] = $f['one_day'] ? 'Velg hvilken dag aktiviteten holdes.' : 'Velg hvilken dag ringen gjelder fra.';
    } elseif ($f['one_day'] && $f['valid_from'] < today_local() && $f['valid_from'] !== ($ring['valid_from'] ?? null)) {
        $errors[] = $f['kopa'] ? 'En KOPA kan ikke legges til en dag som har vært.' : 'En engangsring kan ikke legges til en dag som har vært.';
    }
    if ($f['one_day']) {
        $f['weekdays'] = 0; // en engangsring har ingen faste ukedager
        $f['every_weeks'] = 1;
        $f['paused'] = false; // en engangsring kan ikke ha pause
    } elseif ((!$ring || $ring['one_day']) && $f['weekdays'] === 0) {
        $errors[] = 'Kryss av minst én ukedag.';
    }

    if ($f['paused']) {
        if ($f['pause_from'] === '') {
            $f['pause_from'] = today_local();
        }
        if (!valid_ymd($f['pause_from'])) {
            $errors[] = 'Velg hvilken dag pausen starter.';
        } elseif ($f['pause_until'] !== '' && (!valid_ymd($f['pause_until']) || $f['pause_until'] < $f['pause_from'])) {
            $errors[] = 'Pausen må vare til en dag som er samme dag eller etter at den starter.';
        } elseif ($f['pause_until'] !== '' && $f['pause_until'] < today_local()) {
            $errors[] = 'Pausen er allerede over. Velg en senere dag, eller fjern krysset for pause.';
        }
    } else {
        $f['pause_from'] = $f['pause_until'] = '';
    }
    $pauseFrom = $f['paused'] ? $f['pause_from'] : null;
    $pauseUntil = $f['paused'] && $f['pause_until'] !== '' ? $f['pause_until'] : null;

    $leaders = [];
    if ($owner) {
        foreach (preg_split('/[\s,;]+/', strtoupper($f['leaders']), -1, PREG_SPLIT_NO_EMPTY) as $cs) {
            if (!valid_callsign($cs)) {
                $errors[] = "«$cs» ser ikke ut som et kallesignal.";
            } elseif ($cs !== ($ring ? $ring['owner_callsign'] : $u['callsign'])) {
                $leaders[$cs] = true;
            }
        }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $vals = [$f['name'], $freq, $f['mode'], $f['notes'], $f['weekdays'], $f['every_weeks'], (int)$f['one_day'], $f['time'] . ':00', $f['valid_from'], $pauseFrom, $pauseUntil, (int)$f['checkin_only'], (int)$f['kopa']];
        if ($ring) {
            q('UPDATE rings SET name = ?, freq_mhz = ?, mode = ?, notes = ?, weekdays = ?, every_weeks = ?, one_day = ?, start_time = ?, valid_from = ?, pause_from = ?, pause_until = ?, checkin_only = ?, kopa = ? WHERE id = ?', [...$vals, $id]);
            // Nytt klokkeslett gjelder også kommende dager som ikke er startet ennå.
            q("UPDATE ring_sessions SET start_time = ? WHERE ring_id = ? AND date >= ? AND status = 'planlagt'", [$f['time'] . ':00', $id, today_local()]);
            // Flyttes en engangsring, endres dager eller hvor ofte ringen gjentas, eller får ringen pause, fjernes kommende dager
            // som ikke lenger passer med planen, ikke er startet og ikke har deltakere.
            $plan = ['one_day' => $f['one_day'], 'weekdays' => $f['weekdays'], 'every_weeks' => $f['every_weeks'], 'valid_from' => $f['valid_from'],
                     'pause_from' => $pauseFrom, 'pause_until' => $pauseUntil];
            foreach (q("SELECT s.id, s.date FROM ring_sessions s LEFT JOIN participants p ON p.session_id = s.id
                        WHERE s.ring_id = ? AND s.date >= ? AND s.status = 'planlagt' AND p.id IS NULL", [$id, today_local()]) as $s) {
                if (!scheduled_on($plan, $s['date'])) {
                    q('DELETE FROM ring_sessions WHERE id = ?', [$s['id']]);
                }
            }
        } else {
            q('INSERT INTO rings (name, freq_mhz, mode, notes, weekdays, every_weeks, one_day, start_time, valid_from, pause_from, pause_until, checkin_only, kopa, owner_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$vals, $u['id']]);
            $id = (int)$pdo->lastInsertId();
        }
        if ($owner) {
            q('DELETE FROM ring_leaders WHERE ring_id = ?', [$id]);
            foreach (array_keys($leaders) as $cs) {
                q('INSERT INTO ring_leaders (ring_id, callsign) VALUES (?, ?)', [$id, $cs]);
            }
        }
        $pdo->commit();
        if ($f['weekdays'] === 0 && !$f['one_day']) {
            flash('Lagret. Ringen har ingen faste dager nå, så den videreføres ikke. Tidligere ringer ligger fortsatt i kalenderen.');
            redirect('mine.php');
        }
        if ($pauseFrom !== null) {
            flash(($ring ? 'Lagret. ' : 'Ringen er opprettet. ') . format_pause(['one_day' => false, 'pause_from' => $pauseFrom, 'pause_until' => $pauseUntil]) . '.'
                . ($pauseUntil !== null ? ' Etter det planlegges ringen igjen av seg selv.' : ' Fjern krysset for pause når ringen skal holdes igjen.'));
            redirect('mine.php');
        }
        flash($ring ? 'Endringene er lagret.' : ($f['kopa'] ? 'KOPA-aktiviteten er opprettet.' : 'Aktiviteten er opprettet.'));
        redirect('mine.php');
    }
}

page_head($ring ? 'Endre ' . ($f['kopa'] ? 'aktivitet' : 'ring') : 'Ny aktivitet', 'mine');
?>
  <section class="panel form-panel">
    <div class="panel-head"><h2><?= $ring ? 'Endre ' . h($ring['name']) : 'Ny aktivitet' ?></h2></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <?php if ($ring): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
      <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>
      <div class="option">
        <label class="check"><input type="checkbox" name="kopa" value="1"<?= $f['kopa'] ? ' checked' : '' ?>>
          <span>KOPA</span></label>
        <span class="hint">Kom Og Prøv Amatørradio: en rekrutteringsaktivitet der en klubbstasjon lar rekrutter prøve seg på radio. Aktiviteten holdes én dag og logges kontakt for kontakt, og samme kallesignal kan logges én gang for hver rekrutt. Kontaktene, klubben og den ansvarlige operatøren får poeng, og alt samles på en egen KOPA-statistikk med diplomer.</span>
      </div>
      <label class="kopa-only">Sted (valgfritt)<input type="text" name="kopa_place" maxlength="60" placeholder="F.eks. Ekeberg"><span class="hint">Fyller ut navnet, for eksempel «KOPA Ekeberg 01.01.26». Navnet kan endres etterpå.</span></label>
      <label>Navn<input type="text" name="name" value="<?= h($f['name']) ?>" maxlength="100" required placeholder="F.eks. Søndagsringen på 80 m"></label>
      <div class="grid2">
        <label>Frekvens (MHz)<input type="text" name="freq" value="<?= h(str_replace('.', ',', $f['freq'])) ?>" inputmode="decimal" required placeholder="3,650" data-freq data-mode-from="mode" data-warn="freqWarn"></label>
        <label>Modus<select name="mode"><?php foreach (MODES as $m): ?><option<?= $m === $f['mode'] ? ' selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></label>
      </div>
      <p class="freq-warn" id="freqWarn" hidden role="status"></p>
      <fieldset class="days no-kopa">
        <legend>Holdes</legend>
        <div class="day-boxes">
          <label class="day"><input type="radio" name="repeat" value="uke"<?= $f['one_day'] ? '' : ' checked' ?>><span>Faste dager</span></label>
          <label class="day"><input type="radio" name="repeat" value="en"<?= $f['one_day'] ? ' checked' : '' ?>><span>Bare én dag</span></label>
        </div>
      </fieldset>
      <fieldset class="days weekly-only">
        <legend>Dager</legend>
        <div class="day-boxes">
          <?php foreach (['Mandag', 'Tirsdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lørdag', 'Søndag'] as $i => $label): ?>
            <label class="day"><input type="checkbox" name="days[]" value="<?= $i ?>"<?= $f['weekdays'] & (1 << $i) ? ' checked' : '' ?>><span><?= $label ?></span></label>
          <?php endforeach; ?>
        </div>
        <span class="hint"><?= $ring ? 'Fjern alle kryss hvis ringen ikke skal videreføres. Tidligere ringer blir liggende i kalenderen.' : 'Ringen holdes på dagene du krysser av.' ?></span>
      </fieldset>
      <fieldset class="days weekly-only">
        <legend>Gjentas</legend>
        <div class="day-boxes">
          <?php foreach ([1 => 'Hver uke', 2 => 'Hver 2. uke', 3 => 'Hver 3. uke', 4 => 'Hver 4. uke'] as $n => $label): ?>
            <label class="day"><input type="radio" name="every_weeks" value="<?= $n ?>"<?= $f['every_weeks'] === $n ? ' checked' : '' ?>><span><?= $label ?></span></label>
          <?php endforeach; ?>
        </div>
        <span class="hint">Ved hver 2., 3. eller 4. uke holdes ringen første gang i uken «Gjelder fra» ligger i, og deretter hver 2., 3. eller 4. uke.</span>
      </fieldset>
      <div class="grid2">
        <label>Starter kl.<input type="time" name="time" value="<?= h($f['time']) ?>" required></label>
        <label><span class="weekly-only">Gjelder fra</span><span class="one-day-only">Dato</span><input type="date" name="valid_from" value="<?= h($f['valid_from']) ?>" required></label>
      </div>
      <div class="option weekly-only pause">
        <label class="check"><input type="checkbox" name="paused" value="1"<?= $f['paused'] ? ' checked' : '' ?>>
          <span>Pause</span></label>
        <span class="hint">Ringen planlegges ikke i pausen, for eksempel i sommerferien. Ringer som allerede er holdt, blir liggende. Velg en sluttdato så fortsetter ringen av seg selv etterpå, eller la den stå tom for pause til du fjerner krysset.</span>
        <div class="grid2 pause-dates">
          <label>Pause fra og med<input type="date" name="pause_from" value="<?= h($f['pause_from']) ?>" placeholder="I dag"></label>
          <label>Til og med (valgfritt)<input type="date" name="pause_until" value="<?= h($f['pause_until']) ?>"></label>
        </div>
      </div>
      <div class="option no-kopa">
        <label class="check"><input type="checkbox" name="checkin_only" value="1"<?= $f['checkin_only'] ? ' checked' : '' ?>>
          <span>Kun innsjekk</span></label>
        <span class="hint">For QST-sendinger og lignende der stasjonene bare sjekker inn og får en rapport, uten at det kjøres som en vanlig ring-QSO. Ringlederen skriver da rapport sendt og mottatt rett ved kallesignalet når stasjonen legges til.</span>
      </div>
      <label>Notat<textarea name="notes" maxlength="500" rows="3" placeholder="Kort beskrivelse av ringen"><?= h($f['notes']) ?></textarea></label>
      <?php if ($asAdmin): ?>
        <p class="hint"><?= $ring['owner_callsign'] !== null ? 'Ringen eies av ' . h($ring['owner_callsign']) . '. Du endrer den som administrator, og eieren blir den samme.' : 'Ringen har ingen eier, fordi brukeren som laget den er slettet. Du endrer den som administrator.' ?></p>
      <?php endif; ?>
      <?php if ($owner): ?>
        <label>Godkjente ringledere
          <textarea name="leaders" rows="3" placeholder="LA1ABC, LB2CD"><?= h($f['leaders']) ?></textarea>
          <span class="hint">Kallesignaler som kan lede ringen når de logger inn. Skill med komma eller linjeskift. <?= $asAdmin ? ($ring['owner_callsign'] !== null ? 'Eieren, ' . h($ring['owner_callsign']) . ', er alltid ringleder.' : '') : 'Du er alltid ringleder selv.' ?></span>
        </label>
      <?php else: ?>
        <p class="hint"><?= $ring['owner_callsign'] !== null ? 'Ringen eies av ' . h($ring['owner_callsign']) . ', som bestemmer hvem som er godkjente ringledere.' : 'Ringen har ingen eier lenger. En administrator bestemmer hvem som er godkjente ringledere.' ?></p>
      <?php endif; ?>
      <div class="row">
        <button type="submit"><?= $ring ? 'Lagre' : 'Opprett aktivitet' ?></button>
        <a href="mine.php">Avbryt</a>
      </div>
    </form>
    <?php if ($ring && $owner): ?>
      <form method="post" class="pad danger-zone stack" onsubmit="return confirm('Slette ringen helt, med alle deltakerlister og rapporter? Vil du bare stoppe den, fjern heller kryssene for dagene.')">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <?php if ($held['participants'] > 0): ?>
          <label class="check"><input type="checkbox" name="bekreft" value="1" required>
            <span>Slett også <?= (int)$held['sessions'] ?> gjennomføring<?= $held['sessions'] == 1 ? '' : 'er' ?> med <?= (int)$held['participants'] ?> innsjekking<?= $held['participants'] == 1 ? '' : 'er' ?> og rapportene til dem</span></label>
        <?php endif; ?>
        <button type="submit" name="slett" value="1" class="danger">Slett ringen</button>
      </form>
    <?php endif; ?>
  </section>
<?php
page_foot(['assets/frekvens.js', 'assets/aktivitet.js']);

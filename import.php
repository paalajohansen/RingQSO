<?php
// Importerer en ADIF-logg til en ring man leder. Bare QSO-er på ringens frekvens og modus, på dagene og
// klokkeslettet ringen holdes, blir med. Hver QSO blir en innsjekking på riktig dag, og dager som
// mangler blir opprettet som avsluttede ringer. Man ser en forhåndsvisning før noe lagres.
// RST fra loggen blir private rapporter for den som importerer, som når man skriver dem i ringen.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/adif.php';

$u = require_login();

const IMPORT_MAX_BYTES = 5 * 1024 * 1024;
const IMPORT_EARLY_MIN = 30; // QSO-er inntil en halvtime før start regnes med

$rings = q('SELECT DISTINCT r.*, o.callsign AS owner_callsign FROM rings r
            LEFT JOIN users o ON o.id = r.owner_id
            LEFT JOIN ring_leaders l ON l.ring_id = r.id
            WHERE r.deleted_at IS NULL AND (r.owner_id = ? OR l.callsign = ? OR ? = 1)
            ORDER BY r.name', [$u['id'], $u['callsign'], (int)is_admin($u)])->fetchAll();
$byId = array_column($rings, null, 'id');

$f = [
    'ring' => (int)($_GET['id'] ?? $_POST['ring'] ?? 0),
    'tol' => trim((string)($_POST['tol'] ?? '5')),
    'hours' => trim((string)($_POST['hours'] ?? '2')),
    'alldays' => !empty($_POST['alldays']),
];

/** Gjennomføringene ringen allerede har, med kallesignalene som står på listene. */
function import_sessions(int $ringId): array
{
    $out = [];
    foreach (q('SELECT * FROM ring_sessions WHERE ring_id = ?', [$ringId]) as $s) {
        $out[$s['date']] = $s + ['calls' => []];
    }
    foreach (q('SELECT s.date, p.callsign FROM participants p JOIN ring_sessions s ON s.id = p.session_id WHERE s.ring_id = ?', [$ringId]) as $p) {
        $out[$p['date']]['calls'][base_callsign($p['callsign'])] = true;
    }
    return $out;
}

/**
 * Fordeler QSO-ene i loggen på ringens dager. Gir dagene med QSO-er som passer, og hvor mange som ble hoppet over og hvorfor.
 */
function import_plan(array $ring, array $records, float $tolKhz, float $hours, bool $allDays): array
{
    $sessions = import_sessions((int)$ring['id']);
    $ringFreq = (float)$ring['freq_mhz'];
    $ringBand = adif_band($ringFreq);
    $today = today_local();
    $days = [];
    $skip = ['ugyldig' => 0, 'frekvens' => 0, 'modus' => 0, 'tid' => 0];

    foreach ($records as $rec) {
        $call = normalize_callsign($rec['call'] ?? '');
        $at = adif_qso_time($rec);
        if (!valid_callsign($call) || $at === null) {
            $skip['ugyldig']++;
            continue;
        }

        // Frekvensen avgjør. Har loggen bare bånd, må båndet være det samme som ringens.
        $freq = (float)str_replace(',', '.', $rec['freq'] ?? '');
        $onFreq = $freq > 0
            ? abs($freq - $ringFreq) * 1000 <= $tolKhz + 1e-6
            : ($ringBand !== '' && strtolower($rec['band'] ?? '') === $ringBand);
        if (!$onFreq) {
            $skip['frekvens']++;
            continue;
        }
        if (!adif_mode_matches($ring['mode'], $rec)) {
            $skip['modus']++;
            continue;
        }

        // Ringen kan ha startet dagen før, hvis den går over midnatt.
        $local = $at->setTimezone(local_tz());
        $date = null;
        foreach ([$local->format('Y-m-d'), $local->modify('-1 day')->format('Y-m-d')] as $d) {
            $s = $sessions[$d] ?? null;
            if (!$s && !$allDays && !planned_day($ring, $d)) {
                continue;
            }
            // Dagens ring eller senere fylles bare på hvis den er avsluttet.
            if ($d > $today || ($d === $today && ($s['status'] ?? '') !== 'avsluttet')) {
                continue;
            }
            $start = new DateTimeImmutable($d . ' ' . ($s['start_time'] ?? $ring['start_time']), local_tz());
            if ($at >= $start->modify('-' . IMPORT_EARLY_MIN . ' minutes') && $at <= $start->modify('+' . (int)round($hours * 60) . ' minutes')) {
                $date = $d;
                break;
            }
        }
        if ($date === null) {
            $skip['tid']++;
            continue;
        }

        $days[$date] ??= [
            'date' => $date,
            'start_time' => $sessions[$date]['start_time'] ?? $ring['start_time'],
            'exists' => isset($sessions[$date]),
            'qsos' => [],
            'calls' => $sessions[$date]['calls'] ?? [],
        ];
        $base = base_callsign($call);
        $status = isset($days[$date]['calls'][$base]) ? (isset($sessions[$date]['calls'][$base]) ? 'finnes' : 'dobbel') : 'ny';
        $days[$date]['calls'][$base] = true;
        $days[$date]['qsos'][] = [
            'callsign' => $call,
            'name' => mb_substr($rec['name'] ?? '', 0, 80),
            'qth' => mb_substr($rec['qth'] ?? '', 0, 80),
            'at' => $at->format('Y-m-d H:i:s'),
            'rst_sent' => substr($rec['rst_sent'] ?? '', 0, 8),
            'rst_rcvd' => substr($rec['rst_rcvd'] ?? '', 0, 8),
            'status' => $status,
        ];
    }

    ksort($days);
    foreach ($days as &$day) {
        unset($day['calls']);
        usort($day['qsos'], fn($a, $b) => $a['at'] <=> $b['at']);
    }
    unset($day);
    return ['days' => array_values($days), 'skip' => $skip, 'total' => count($records)];
}

/** Lagrer innsjekkingene. Kallesignaler som står på listen allerede, hoppes over, også om noen har lagt dem til etter forhåndsvisningen. */
function import_save(array $ring, array $days, array $user): array
{
    $pdo = db();
    $key = 'u:' . $user['id'];
    $added = 0;
    $newDays = 0;
    $pdo->beginTransaction();
    foreach ($days as $day) {
        $qsos = array_values(array_filter($day['qsos'], fn($x) => $x['status'] === 'ny'));
        if (!$qsos) {
            continue;
        }
        $first = $qsos[0]['at'];
        $last = end($qsos)['at'];
        $s = find_session((int)$ring['id'], $day['date']);
        if (!$s) {
            q("INSERT INTO ring_sessions (ring_id, date, start_time, status, started_at, ended_at) VALUES (?, ?, ?, 'avsluttet', ?, ?)",
                [$ring['id'], $day['date'], $day['start_time'], $first, $last]);
            $s = find_session((int)$ring['id'], $day['date']);
            $newDays++;
        } elseif ($s['status'] === 'planlagt') {
            // En tidligere dag som aldri ble startet her, men som loggen viser at ble holdt.
            q("UPDATE ring_sessions SET status = 'avsluttet', started_at = COALESCE(started_at, ?), ended_at = COALESCE(ended_at, ?) WHERE id = ?",
                [$first, $last, $s['id']]);
        }
        $sid = (int)$s['id'];
        $have = [];
        foreach (q('SELECT callsign FROM participants WHERE session_id = ?', [$sid])->fetchAll(PDO::FETCH_COLUMN) as $cs) {
            $have[base_callsign($cs)] = true;
        }
        $pos = (int)q('SELECT COALESCE(MAX(position), 0) FROM participants WHERE session_id = ?', [$sid])->fetchColumn();
        foreach ($qsos as $x) {
            if (isset($have[base_callsign($x['callsign'])])) {
                continue;
            }
            $have[base_callsign($x['callsign'])] = true;
            q('INSERT INTO participants (session_id, callsign, name, qth, position, added_at, spoke_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$sid, $x['callsign'], $x['name'], $x['qth'], ++$pos, $x['at'], $x['at']]);
            if ($x['rst_sent'] !== '' || $x['rst_rcvd'] !== '') {
                q('INSERT INTO reports (participant_id, owner_key, rst_sent, rst_rcvd, updated_at) VALUES (?, ?, ?, ?, ?)',
                    [(int)$pdo->lastInsertId(), $key, $x['rst_sent'], $x['rst_rcvd'], now_utc()]);
            }
            $added++;
        }
    }
    $pdo->commit();
    return [$added, $newDays];
}

$errors = [];
$plan = null;
$ring = $byId[$f['ring']] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (isset($_POST['lagre'])) {
        $saved = $_SESSION['adif_import'] ?? null;
        $ring = $saved ? ($byId[$saved['ring_id']] ?? null) : null;
        if (!$saved || !$ring || !hash_equals($saved['token'], (string)($_POST['token'] ?? ''))) {
            flash('Forhåndsvisningen er utløpt. Last opp loggen på nytt.');
            redirect('import.php');
        }
        unset($_SESSION['adif_import']);
        [$added, $newDays] = import_save($ring, $saved['days'], $u);
        if ($added > 0) {
            require_once __DIR__ . '/inc/hendelser.php';
            $dates = array_column($saved['days'], 'date');
            log_event($u, $ring, null, 'import', "$added innsjekkinger" . ($newDays ? ", $newDays nye dager" : '')
                . ($dates ? ' (' . min($dates) . ' – ' . max($dates) . ')' : ''));
        }
        flash($added === 0 ? 'Ingen nye innsjekkinger å lagre.'
            : "La inn $added " . ($added === 1 ? 'innsjekking' : 'innsjekkinger') . ' i ' . $ring['name']
                . ($newDays ? ", og $newDays " . ($newDays === 1 ? 'ny dag' : 'nye dager') : '') . '.');
        redirect('statistikk.php?id=' . (int)$ring['id']);
    }

    $tol = (float)str_replace(',', '.', $f['tol']);
    $hours = (float)str_replace(',', '.', $f['hours']);
    $file = $_FILES['adif'] ?? null;
    if (!$ring) $errors[] = 'Velg en av ringene du leder.';
    if ($tol < 0 || $tol > 100) $errors[] = 'Avviket fra frekvensen må være mellom 0 og 100 kHz.';
    if ($hours <= 0 || $hours > 12) $errors[] = 'Varigheten må være mellom 0,5 og 12 timer.';
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Velg en ADIF-fil.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > IMPORT_MAX_BYTES) {
        $errors[] = 'Filen kunne ikke lastes opp. Den kan være på høyst 5 MB.';
    }
    if (!$errors) {
        $records = adif_parse((string)file_get_contents($file['tmp_name']));
        if (!$records) {
            $errors[] = 'Fant ingen QSO-er i filen. Er det en ADIF-fil (.adi)?';
        } else {
            $plan = import_plan($ring, $records, $tol, $hours, $f['alldays']);
            $plan['token'] = bin2hex(random_bytes(16));
            $_SESSION['adif_import'] = ['token' => $plan['token'], 'ring_id' => (int)$ring['id'], 'days' => $plan['days']];
        }
    }
}

page_head('Importer logg', 'mine');

if ($plan):
    $new = $have = $dup = 0;
    $newDays = $daysWithNew = 0;
    foreach ($plan['days'] as $d) {
        $n = count(array_filter($d['qsos'], fn($x) => $x['status'] === 'ny'));
        $new += $n;
        $have += count(array_filter($d['qsos'], fn($x) => $x['status'] === 'finnes'));
        $dup += count(array_filter($d['qsos'], fn($x) => $x['status'] === 'dobbel'));
        $newDays += !$d['exists'] && $n > 0;
        $daysWithNew += $n > 0;
    }
    $skipped = array_sum($plan['skip']);
?>
  <section class="place">
    <h2>Importer logg</h2>
    <span class="meta">Forhåndsvisning for <?= h($ring['name']) ?> · <?= h(format_freq($ring['freq_mhz'])) ?> · Ingenting er lagret ennå</span>
  </section>

  <section class="tiles">
    <div class="tile hero"><span class="lbl">Nye innsjekkinger</span><span class="num"><?= $new ?></span><span class="sub">på <?= $daysWithNew ?> <?= $daysWithNew === 1 ? 'dag' : 'dager' ?></span></div>
    <div class="tile"><span class="lbl">Nye dager</span><span class="num"><?= $newDays ?></span><span class="sub">blir opprettet</span></div>
    <div class="tile"><span class="lbl">Står allerede på listen</span><span class="num"><?= $have + $dup ?></span><span class="sub">hoppes over</span></div>
    <div class="tile"><span class="lbl">Utenfor ringen</span><span class="num"><?= $skipped ?></span><span class="sub">av <?= $plan['total'] ?> QSO-er i filen</span></div>
  </section>

  <?php if ($skipped): ?>
  <p class="hint">Hoppet over:
    <?= implode(', ', array_filter([
        $plan['skip']['frekvens'] ? $plan['skip']['frekvens'] . ' på en annen frekvens' : '',
        $plan['skip']['modus'] ? $plan['skip']['modus'] . ' med en annen modus' : '',
        $plan['skip']['tid'] ? $plan['skip']['tid'] . ' på en annen dag eller tid' : '',
        $plan['skip']['ugyldig'] ? $plan['skip']['ugyldig'] . ' uten gyldig kallesignal, dato eller tid' : '',
    ])) ?>.</p>
  <?php endif; ?>

  <?php if (!$plan['days']): ?>
    <p class="empty">Ingen QSO-er i loggen passer med ringen. Sjekk at du valgte riktig ring, eller øk avviket fra frekvensen eller varigheten.</p>
    <p><a class="btn ghost" href="import.php?id=<?= (int)$ring['id'] ?>">Prøv igjen</a></p>
  <?php else: ?>
  <section class="panel">
    <div class="scroll">
      <table class="plist series">
        <thead><tr><th>Dag</th><th>Kl.</th><th>Nye innsjekkinger</th><th>Hoppes over</th></tr></thead>
        <tbody>
        <?php foreach ($plan['days'] as $d):
            $by = ['ny' => [], 'finnes' => [], 'dobbel' => []];
            foreach ($d['qsos'] as $x) {
                $by[$x['status']][] = $x['callsign'];
            } ?>
          <tr>
            <th><?php if ($d['exists']): ?><a class="name" href="ring.php?id=<?= (int)$ring['id'] ?>&amp;dato=<?= h($d['date']) ?>"><?= h(format_day(new DateTimeImmutable($d['date']))) ?></a><?php else: ?><b class="name"><?= h(format_day(new DateTimeImmutable($d['date']))) ?></b><?php endif; ?>
              <small><?= substr($d['date'], 0, 4) ?> · <?= $d['exists'] ? 'finnes fra før' : 'ny dag' ?></small></th>
            <td class="mono"><?= h(hm($d['start_time'])) ?></td>
            <td class="mono"><?= $by['ny'] ? h(implode(', ', $by['ny'])) : '–' ?></td>
            <td class="mono"><?php if ($by['finnes'] || $by['dobbel']): ?><?= h(implode(', ', array_merge($by['finnes'], $by['dobbel']))) ?><small><?= $by['finnes'] ? 'står på listen' : '' ?><?= $by['finnes'] && $by['dobbel'] ? ' · ' : '' ?><?= $by['dobbel'] ? 'flere QSO-er samme dag' : '' ?></small><?php else: ?>–<?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <form method="post" class="row">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= h($plan['token']) ?>">
    <?php if ($new): ?><button type="submit" name="lagre" value="1">Lagre <?= $new ?> <?= $new === 1 ? 'innsjekking' : 'innsjekkinger' ?></button><?php endif; ?>
    <a href="import.php?id=<?= (int)$ring['id'] ?>">Avbryt</a>
  </form>
  <p class="hint">Rapportene (RST) fra loggen lagres som dine private rapporter, akkurat som når du skriver dem i ringen. Statistikken bygger bare på hvem som sjekket inn.</p>
  <?php endif; ?>

<?php elseif (!$rings): ?>
  <section class="place"><h2>Importer logg</h2></section>
  <p class="empty">Du kan bare importere logg til ringer du leder, og du leder ingen ringer ennå. <a href="ring_rediger.php">Lag en ny ring</a>.</p>

<?php else: ?>
  <section class="panel form-panel">
    <div class="panel-head"><h2>Importer logg</h2></div>
    <form method="post" enctype="multipart/form-data" class="stack pad">
      <?= csrf_field() ?>
      <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>
      <p class="hint">Last opp loggen din som ADIF-fil (.adi). Bare QSO-er på ringens frekvens og modus, på dagene og klokkeslettet ringen holdes, blir med. Er ringen SSB, godtas også USB og LSB. Hver QSO blir en innsjekking på riktig dag, og dager som mangler blir opprettet. Du ser alt før noe lagres.</p>
      <label>Ring
        <select name="ring" required>
          <?php if (!$ring): ?><option value="">Velg ring</option><?php endif; ?>
          <?php foreach ($rings as $r): ?>
            <option value="<?= (int)$r['id'] ?>"<?= (int)$r['id'] === $f['ring'] ? ' selected' : '' ?>><?= h($r['name']) ?> · <?= h(format_freq($r['freq_mhz'])) ?> · <?= h(format_schedule($r)) ?> kl. <?= h(hm($r['start_time'])) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="hint">Ringene du har laget eller er godkjent ringleder for.</span>
      </label>
      <label>ADIF-fil<input type="file" name="adif" accept=".adi,.adif,text/plain" required></label>
      <div class="grid2">
        <label>Avvik fra frekvensen (kHz)<input type="text" name="tol" value="<?= h($f['tol']) ?>" inputmode="decimal" required>
          <span class="hint">QSO-er lenger unna ringens frekvens tas ikke med.</span></label>
        <label>Ringen varer (timer)<input type="text" name="hours" value="<?= h($f['hours']) ?>" inputmode="decimal" required>
          <span class="hint">Fra en halvtime før start til så lenge etter.</span></label>
      </div>
      <label class="check"><input type="checkbox" name="alldays" value="1"<?= $f['alldays'] ? ' checked' : '' ?>> Ta med QSO-er på andre ukedager enn ringens faste dager</label>
      <div class="row">
        <button type="submit">Vis forhåndsvisning</button>
        <a href="mine.php">Avbryt</a>
      </div>
    </form>
  </section>
<?php endif;
page_foot();

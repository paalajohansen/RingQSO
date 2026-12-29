<?php
// JSON-API for ringsiden: henter live-status, lagrer private rapporter og utfører ringleder-handlinger.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/ring_actions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $msg, int $code = 400): never
{
    out(['error' => $msg], $code);
}

$ring = find_ring((int)($_GET['ring'] ?? $_POST['ring'] ?? 0));
$date = $_GET['dato'] ?? $_POST['dato'] ?? '';
$occ = ($ring && valid_ymd($date)) ? occurrence($ring, $date) : null;
if (!$occ) {
    fail('Fant ikke ringen denne dagen.', 404);
}
$user = current_user();
$leader = can_lead($ring, $user);
$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'state');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    // Effekt og antenne for båndet til ringen («Din stasjon»), lagres automatisk når brukeren endrer dem.
    // Gridlokator fra «Din stasjon»: lagres på Min side, men bare når den er tom der. Ellers endres den på Min side.
    if ($action === 'locator') {
        if (!$user) fail('Logg inn for å lagre gridlokatoren.', 403);
        require_once __DIR__ . '/inc/avstand.php';
        if (!has_locator_field()) fail('Gridlokator kan ikke lagres ennå.');
        $loc = normalize_locator((string)($_POST['locator'] ?? ''));
        if ($loc === '') fail('Skriv gridlokatoren med 4, 6 eller 8 tegn, for eksempel JP99 eller JO59jw.');
        $saved = q('UPDATE users SET locator = ? WHERE id = ? AND (locator IS NULL OR locator = \'\')', [$loc, $user['id']])->rowCount();
        if (!$saved) fail('Du har allerede en gridlokator på Min side. Endre den der.');
        forget_positions();
        out(['locator' => $loc]);
    }
    if ($action === 'station') {
        if (!$user) fail('Logg inn for å lagre stasjonen din.', 403);
        require_once __DIR__ . '/inc/stasjon.php';
        try {
            $mhz = (float)occurrence_freq($ring, $occ);
            if ($mhz > 75) fail('Din stasjon brukes ikke på ringer over 75 MHz.');
            out(['station' => station_save((int)$user['id'], adif_band($mhz), $_POST)]);
        } catch (InvalidArgumentException $e) {
            fail($e->getMessage());
        }
    }
    // Øyeblikksbildet til en avsluttet ring: hent det som mangler fra Radiovær for tidspunktet ringen ble avsluttet,
    // og svar med status som vanlig. Bare for den innloggede selv.
    if ($action === 'propagation') {
        if (!$user) fail('Logg inn for å se avstand og vinkler.', 403);
        if ($occ['status'] === 'avsluttet' && $occ['id']) {
            require_once __DIR__ . '/inc/propagasjon.php';
            snapshot_freeze($ring, $occ);
            snapshot_fill($ring, $occ, [(int)$user['id']]);
        }
    }
    // Slett én feilregistrert Sendt- eller Mottatt-rapport fra listen (høyreklikk på rapportfeltet).
    // Svarer med status som vanlig, så listen og feltet oppdateres.
    if ($action === 'report_delete') {
        if (!$user) fail('Logg inn for å endre rapporter.', 403);
        if ($occ['status'] === 'avsluttet') fail('Ringen er avsluttet.');
        $pid = (int)($_POST['pid'] ?? 0);
        if (!$occ['id'] || !q('SELECT 1 FROM participants WHERE id = ? AND session_id = ?', [$pid, $occ['id']])->fetchColumn()) fail('Fant ikke deltakeren.', 404);
        require_once __DIR__ . '/inc/rapport_beste.php';
        report_history_delete($pid, 'u:' . $user['id'], (int)($_POST['hid'] ?? 0));
    }
    // Selve handlingene ligger i inc/ring_actions.php, felles med API-et for eksterne tjenester.
    if ($action !== 'propagation' && $action !== 'report_delete') try {
        $occ = ring_action($ring, $occ, $user, $action, $_POST);
    } catch (RingActionError $e) {
        fail($e->getMessage(), $e->getCode() === 409 ? 400 : $e->getCode());
    }
    if ($action === 'report') {
        require_once __DIR__ . '/inc/rapport_beste.php';
        $hist = report_history_for((int)$occ['id'], 'u:' . $user['id']);
        out(['ok' => true, 'hist' => $hist[(int)($_POST['pid'] ?? 0)] ?? ['sent' => [], 'rcvd' => []], 'radiovaer' => $GLOBALS['RADIOVAER_REPORT_STATUS'] ?? null]);
    }
}

// ---------- Seere ----------
// Hver fane sender en tilfeldig nøkkel når den henter status. Den som ikke har spurt på en stund, telles ikke lenger.
const VIEWER_TTL = 45;
$viewer = (string)($_GET['seer'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('/^[0-9a-f]{32}$/', $viewer)) {
    if ($action === 'forlat') {
        q('DELETE FROM ring_viewers WHERE ring_id = ? AND date = ? AND viewer = ?', [$ring['id'], $date, $viewer]);
        out(['ok' => true]);
    }
    q('INSERT INTO ring_viewers (ring_id, date, viewer, seen_at) VALUES (?, ?, ?, UTC_TIMESTAMP())
       ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at)', [$ring['id'], $date, $viewer]);
    if (random_int(1, 20) === 1) {
        q('DELETE FROM ring_viewers WHERE seen_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE');
    }
}
$viewers = (int)q('SELECT COUNT(*) FROM ring_viewers WHERE ring_id = ? AND date = ? AND seen_at >= UTC_TIMESTAMP() - INTERVAL ' . VIEWER_TTL . ' SECOND', [$ring['id'], $date])->fetchColumn();
if ($action === 'seere') {
    out(['viewers' => $viewers]);
}

// ---------- Status ----------
$ended = $occ['status'] === 'avsluttet';
$sid = (int)($occ['id'] ?? 0);
// KOPA: avstander som mangler, prøves fylt inn mens aktiviteten pågår (posisjonene kan komme litt etter).
require_once __DIR__ . '/inc/kopa.php';
$kopa = is_kopa($ring);
if ($kopa && $leader && $sid && !$ended) {
    kopa_fill_km($occ, $user);
}
$rows = $sid ? q('SELECT id, callsign, name, qth, qrt_at IS NOT NULL AS qrt, hand_at IS NOT NULL AS hand, kopa_recruit, kopa_km FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll() : [];

// En avsluttet ring viser øyeblikksbildet fra da den ble avsluttet: avstand og azimut fra posisjonene da, og svaret
// fra Radiovær for det tidspunktet (lagret i databasen), ikke live. Se inc/propagasjon.php.
$snap = null;
if ($ended && $user && $rows) {
    require_once __DIR__ . '/inc/propagasjon.php';
    try {
        snapshot_freeze($ring, $occ);
        $snap = snapshot_for_user($ring, $occ, $user);
    } catch (Throwable $e) {
        error_log('RingQSO: øyeblikksbilde: ' . $e->getMessage());
    }
}

// Avstand i km og azimut fra den innloggede brukeren til hver deltaker (ikke til en selv). Gjester får ingen avstand.
$km = [];
if ($user && $rows && $snap === null) {
    require_once __DIR__ . '/inc/avstand.php';
    $meBase = base_callsign($user['callsign']);
    $others = array_values(array_filter(array_column($rows, 'callsign'), fn($cs) => base_callsign($cs) !== $meBase));
    try {
        $km = $others ? distances_from($user['callsign'], $others) : [];
    } catch (Throwable $e) {
        error_log('RingQSO: avstand: ' . $e->getMessage()); // ringsiden skal virke selv om avstanden feiler
    }
}
// Deltakernes egne lagrede stasjoner på båndet (effekt/antenne), som motstasjon i QSO-sjansen. Bare for innloggede.
$stations = [];
if ($user && $rows && $snap === null) {
    require_once __DIR__ . '/inc/stasjon.php';
    try {
        $stations = stations_for_callsigns(array_column($rows, 'callsign'), adif_band((float)occurrence_freq($ring, $occ)));
    } catch (Throwable $e) {
        error_log('RingQSO: stasjoner: ' . $e->getMessage());
    }
}
$snapParts = $snap !== null ? snapshot_participants((int)$occ['id']) : [];
$withKm = function (array $row, array $p) use ($km, $stations, $snap, $snapParts, $kopa) {
    if ($kopa) {
        // Poengene for kontakten og rekrutten som kjørte den.
        $pkm = $p['kopa_km'] === null ? null : (int)$p['kopa_km'];
        $row += ['points' => kopa_points($p['callsign'], $pkm), 'pointsInfo' => kopa_points_explain($p['callsign'], $pkm), 'recruit' => (string)($p['kopa_recruit'] ?? '')];
    }
    if ($snap !== null) {
        // Øyeblikksbildet: avstand/azimut og svaret fra Radiovær lagret for denne brukeren, og motstasjonen slik den var.
        $s = $snap[(int)$p['id']] ?? null;
        if ($s && $s['km'] !== null) {
            $row += ['km' => $s['km'], 'az' => $s['az']];
        }
        if ($s && $s['data'] !== null) {
            $row['ang'] = $s['data'];
        }
        $st = $snapParts[(int)$p['id']]['station'] ?? null;
        return ($st && !empty($st['saved'])) ? $row + ['st' => ['power' => $st['power'], 'antenna' => $st['antenna'], 'gain' => $st['gain'], 'smeter' => $st['smeter'] ?? null]] : $row;
    }
    $row = isset($km[$p['callsign']]) ? $row + $km[$p['callsign']] : $row;
    $st = $stations[base_callsign($p['callsign'])] ?? null;
    return $st ? $row + ['st' => $st] : $row;
};

// Egen posisjon til «Utvid» i deltakerlisten: nettleseren henter utstrålingsvinkelen til hver deltaker fra Radiovær
// med denne posisjonen og avstand/azimut. Bare den innloggede får sin egen posisjon, og bare med to desimaler.
$from = null;
if ($user && $snap === null) {
    require_once __DIR__ . '/inc/avstand.php';
    try {
        $pos = callsign_positions([$user['callsign']])[$user['callsign']] ?? null;
        if ($pos) {
            $from = ['lat' => round($pos[0], 2), 'lon' => round($pos[1], 2)];
        }
    } catch (Throwable $e) {
        error_log('RingQSO: egen posisjon: ' . $e->getMessage());
    }
}
// Tidspunktet utstrålingsvinkelen regnes for: starttiden for en planlagt ring innen tre døgn fram, ellers nå
// (Radiovær regner ikke QSO-sjanse bakover i tid, så en starttid som har passert gir nå).
$angleTime = null;
if ($occ['status'] === 'planlagt') {
    $start = new DateTimeImmutable($occ['date'] . ' ' . $occ['start_time'], local_tz());
    if ($start->getTimestamp() > time() && $start->getTimestamp() - time() < 70 * 3600) {
        $angleTime = $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i\Z');
    }
}

$state = [
    'status' => $occ['status'],
    'statusLabel' => STATUS_LABEL[$occ['status']],
    'leader' => $leader,
    'current' => $occ['current_participant_id'] !== null ? (int)$occ['current_participant_id'] : null,
    'viewers' => $viewers,
    // Beskjeden vises bare mens ringen ikke er avsluttet.
    'message' => $ended ? '' : (string)($occ['message'] ?? ''),
    // Frekvensen denne dagen. Har ringlederen flyttet ringen, står den faste frekvensen i ringFreq.
    'freq' => format_freq(occurrence_freq($ring, $occ)),
    'freqValue' => freq_input(occurrence_freq($ring, $occ)),
    'ringFreq' => freq_moved($ring, $occ) ? format_freq($ring['freq_mhz']) : '',
    'mhz' => (float)occurrence_freq($ring, $occ),
    'from' => $from,
    'angleTime' => $angleTime,
];
if ($kopa) {
    // Klubbkallesignal, ansvarlig operatør og rekrutten som kjører nå, og poengene så langt.
    $state['kopa'] = [
        'club' => (string)($occ['kopa_club'] ?? ''),
        'operator' => (string)($occ['kopa_operator'] ?? ''),
        'recruit' => (string)($occ['kopa_recruit'] ?? ''),
    ];
}
if ($snap !== null) {
    // time: tidspunktet øyeblikksbildet gjelder for. fill: noe mangler og kan fortsatt hentes fra Radiovær (innen 72 timer).
    // station: egen stasjon slik den ble brukt (den du hadde da, hvis du var med i ringen).
    $origin = snapshot_viewer_origin($ring, $occ, $user, $snapParts);
    $state['snap'] = [
        'time' => snapshot_time($occ),
        'fill' => snapshot_missing($occ, $snap),
        'station' => $origin['station'] ? ['power_w' => $origin['station']['power'], 'dbi' => $origin['station']['gain'], 'smeter' => $origin['station']['smeter'] ?? null] : null,
    ];
}

if ($ended) {
    // Etter at ringen er ferdig vises kallesignal, navn og QTH.
    $state['participants'] = array_map(fn($p) => $withKm(['id' => (int)$p['id'], 'callsign' => $p['callsign'], 'name' => $p['name'], 'qth' => $p['qth']], $p), $rows);
    // Loggen tar med alle deltakerne unntatt en selv, også dem uten rapport.
    $me = $user ? base_callsign($user['callsign']) : null;
    $state['hasLog'] = (bool)array_filter($rows, fn($p) => base_callsign($p['callsign']) !== $me);
} else {
    // Ropert sendes bare til ringlederen (alle deltakere) og til deltakeren selv (egen rad). Andre får ikke vite det.
    $meBase = $user ? base_callsign($user['callsign']) : null;
    $state['participants'] = array_map(function ($p) use ($leader, $meBase, $withKm) {
        $row = ['id' => (int)$p['id'], 'callsign' => $p['callsign'], 'name' => $p['name'], 'qth' => $p['qth'], 'qrt' => (bool)$p['qrt']];
        if ($leader || ($meBase !== null && base_callsign($p['callsign']) === $meBase)) {
            $row['hand'] = (bool)$p['hand'];
        }
        return $withKm($row, $p);
    }, $rows);
}

// Egne rapporter, både mens ringen pågår og etterpå. Bare den innloggede som skrev dem, ser dem.
$reports = [];
$key = report_owner_key();
foreach ($key === null ? [] : q('SELECT r.participant_id, r.rst_sent, r.rst_rcvd FROM reports r JOIN participants p ON p.id = r.participant_id WHERE p.session_id = ? AND r.owner_key = ?', [$sid, $key]) as $r) {
    $reports[$r['participant_id']] = ['sent' => $r['rst_sent'], 'rcvd' => $r['rst_rcvd']];
}
// Alle Sendt- og Mottatt-rapportene, eldste først: til pilen opp/ned og listen med sletting mens ringen går.
if ($key !== null && $sid && !$ended) {
    require_once __DIR__ . '/inc/rapport_beste.php';
    foreach (report_history_for((int)$sid, $key) as $pid => $list) {
        if (isset($reports[$pid])) $reports[$pid]['hist'] = $list;
    }
}
$state['reports'] = (object)$reports;

out($state);

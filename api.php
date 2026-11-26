<?php
// JSON-API for ringsiden: henter live-status, lagrer private rapporter og utfører ringleder-handlinger.
require __DIR__ . '/inc/bootstrap.php';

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
    $ended = $occ['status'] === 'avsluttet';
    $pid = (int)($_POST['pid'] ?? 0);
    $participant = ($pid && $occ['id']) ? q('SELECT * FROM participants WHERE id = ? AND session_id = ?', [$pid, $occ['id']])->fetch() : null;

    if ($action === 'report') {
        if (!$user) fail('Logg inn for å skrive rapporter.', 403);
        if ($ended) fail('Ringen er avsluttet.');
        if (!$participant) fail('Fant ikke deltakeren.', 404);
        $clean = fn($v) => mb_substr(strtoupper(trim((string)$v)), 0, 8);
        q('INSERT INTO reports (participant_id, owner_key, rst_sent, rst_rcvd, updated_at) VALUES (?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE rst_sent = VALUES(rst_sent), rst_rcvd = VALUES(rst_rcvd), updated_at = VALUES(updated_at)',
            [$pid, report_owner_key(), $clean($_POST['sent'] ?? ''), $clean($_POST['rcvd'] ?? ''), now_utc()]);
        out(['ok' => true]);
    }

    // En innlogget deltaker kan selv gå QRT (og tilbake), rette navn/QTH og slå på ropert på sin egen rad, men ikke på andres.
    $self = $user && $participant && base_callsign($participant['callsign']) === base_callsign($user['callsign']);
    if (!$leader && !($self && in_array($action, ['qrt', 'edit', 'hand'], true))) fail('Bare ringledere kan gjøre dette.', 403);
    // En ring kan bare startes på dagen den er satt opp for (norsk tid etter serverens klokke), ikke en annen dag i planen.
    $notToday = $occ['date'] !== today_local();
    $wrongDay = 'Ringen er satt opp for ' . format_day(new DateTimeImmutable($occ['date'])) . ' og kan bare startes den dagen.';
    if ($action === 'start' && $notToday && $occ['status'] !== 'aktiv') fail($wrongDay);
    if ($action === 'speak' && $notToday && $occ['status'] === 'planlagt') fail($wrongDay);
    $occ = ensure_session($ring, $occ);
    $sid = (int)$occ['id'];

    switch ($action) {
        case 'start':
            q("UPDATE ring_sessions SET status = 'aktiv', started_at = COALESCE(started_at, ?), ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'end':
            // Beskjeden fra ringlederen gjelder bare mens ringen går, så den tømmes.
            q("UPDATE ring_sessions SET status = 'avsluttet', ended_at = ?, current_participant_id = NULL, message = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'reopen':
            // Starttiden flyttes til nå, ellers blir en ring som ble avsluttet automatisk etter 3 timer, avsluttet igjen med en gang.
            q("UPDATE ring_sessions SET status = 'aktiv', started_at = ?, ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'add':
            if ($ended) fail('Ringen er avsluttet.');
            $cs = normalize_callsign((string)($_POST['callsign'] ?? ''));
            if (!valid_callsign($cs)) fail('Skriv et gyldig kallesignal.');
            $pos = (int)q('SELECT COALESCE(MAX(position), 0) + 1 FROM participants WHERE session_id = ?', [$sid])->fetchColumn();
            try {
                // «Inn/ut» (qrt=1): legges til og markeres QRT med en gang.
                $now = now_utc();
                q('INSERT INTO participants (session_id, callsign, name, qth, position, added_at, qrt_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [
                    $sid, $cs,
                    mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80),
                    mb_substr(trim((string)($_POST['qth'] ?? '')), 0, 80),
                    $pos, $now,
                    !empty($_POST['qrt']) ? $now : null,
                ]);
                $newPid = (int)db()->lastInsertId();
            } catch (PDOException $e) {
                if ($e->errorInfo[1] === 1062) fail("$cs står allerede på listen.");
                throw $e;
            }
            // Kun innsjekk: rapporten ringlederen skrev ved kallesignalet, lagres som ringlederens egen (private) rapport.
            $sent = mb_substr(strtoupper(trim((string)($_POST['sent'] ?? ''))), 0, 8);
            $rcvd = mb_substr(strtoupper(trim((string)($_POST['rcvd'] ?? ''))), 0, 8);
            if (($sent !== '' || $rcvd !== '') && $user) {
                q('INSERT INTO reports (participant_id, owner_key, rst_sent, rst_rcvd, updated_at) VALUES (?, ?, ?, ?, ?)',
                    [$newPid, report_owner_key(), $sent, $rcvd, $now]);
            }
            break;
        case 'remove':
            if (!$participant) fail('Fant ikke deltakeren.', 404);
            q('UPDATE ring_sessions SET current_participant_id = NULL WHERE id = ? AND current_participant_id = ?', [$sid, $pid]);
            q('DELETE FROM participants WHERE id = ?', [$pid]);
            break;
        case 'speak':
            if ($ended) fail('Ringen er avsluttet.');
            if (!$participant) fail('Fant ikke deltakeren.', 404);
            if ($participant['qrt_at'] !== null) fail($participant['callsign'] . ' er QRT.');
            // Det er lett å glemme «Start ringen», så den startes når noen får ordet.
            if ($occ['status'] === 'planlagt') {
                q("UPDATE ring_sessions SET status = 'aktiv', started_at = COALESCE(started_at, ?), ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            }
            set_speaker($sid, $pid);
            break;
        case 'next':
            if ($ended) fail('Ringen er avsluttet.');
            // Neste deltaker etter den som prater nå, men hopp over dem som er QRT.
            $list = q('SELECT id, qrt_at IS NOT NULL AS qrt FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!$list) fail('Deltakerlisten er tom.');
            $ids = array_keys($list);
            $i = array_search($occ['current_participant_id'], $ids);
            $start = $i === false ? 0 : $i + 1;
            $nextId = null;
            for ($n = 0; $n < count($ids); $n++) {
                $id = $ids[($start + $n) % count($ids)];
                if (!$list[$id]) { $nextId = (int)$id; break; }
            }
            if ($nextId === null) fail('Alle deltakerne er QRT.');
            set_speaker($sid, $nextId);
            break;
        case 'qrt':
            if ($ended) fail('Ringen er avsluttet.');
            if (!$participant) fail('Fant ikke deltakeren.', 404);
            if ($participant['qrt_at'] === null) {
                q('UPDATE participants SET qrt_at = ?, hand_at = NULL WHERE id = ?', [now_utc(), $pid]);
                q('UPDATE ring_sessions SET current_participant_id = NULL WHERE id = ? AND current_participant_id = ?', [$sid, $pid]);
            } else {
                q('UPDATE participants SET qrt_at = NULL WHERE id = ?', [$pid]);
            }
            break;
        case 'hand':
            // Ropert: deltakeren ber om ordet på sin egen rad og kan angre selv. Ringlederen kan bare slå den av,
            // for andre kan ikke be om ordet på vegne av en deltaker.
            if ($ended) fail('Ringen er avsluttet.');
            if (!$participant) fail('Fant ikke deltakeren.', 404);
            if ($participant['hand_at'] !== null) {
                q('UPDATE participants SET hand_at = NULL WHERE id = ?', [$pid]);
            } elseif (!$self) {
                break; // allerede av
            } elseif ($participant['qrt_at'] !== null) {
                fail('Du er QRT. Trykk Tilbake først.');
            } else {
                q('UPDATE participants SET hand_at = ? WHERE id = ?', [now_utc(), $pid]);
            }
            break;
        case 'edit':
            // Ringlederen (eller deltakeren selv) kan rette navn og QTH, også etter at ringen er avsluttet. Det følger med i loggen og rapportene.
            if (!$participant) fail('Fant ikke deltakeren.', 404);
            q('UPDATE participants SET name = ?, qth = ? WHERE id = ?', [
                mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80),
                mb_substr(trim((string)($_POST['qth'] ?? '')), 0, 80),
                $pid,
            ]);
            break;
        case 'message':
            // Beskjed fra ringlederen til alle som ser ringen, f.eks. at ringen flyttes til en annen frekvens.
            // Tom tekst fjerner beskjeden.
            if ($ended) fail('Ringen er avsluttet.');
            $msg = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['message'] ?? ''))), 0, 200);
            q('UPDATE ring_sessions SET message = ? WHERE id = ?', [$msg === '' ? null : $msg, $sid]);
            break;
        case 'silence':
            q('UPDATE ring_sessions SET current_participant_id = NULL WHERE id = ?', [$sid]);
            break;
        case 'move':
            if (!$participant) fail('Fant ikke deltakeren.', 404);
            $list = q('SELECT id FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll(PDO::FETCH_COLUMN);
            $i = array_search($pid, array_map('intval', $list), true);
            $j = $i + (($_POST['dir'] ?? '') === 'up' ? -1 : 1);
            if ($i !== false && $j >= 0 && $j < count($list)) {
                [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
                foreach ($list as $n => $id) {
                    q('UPDATE participants SET position = ? WHERE id = ?', [$n + 1, $id]);
                }
            }
            break;
        default:
            fail('Ukjent handling.');
    }
    $occ = find_session((int)$ring['id'], $date);
}

function set_speaker(int $sessionId, int $pid): void
{
    q('UPDATE ring_sessions SET current_participant_id = ? WHERE id = ?', [$pid, $sessionId]);
    // Den som får ordet, trenger ikke ropert lenger.
    q('UPDATE participants SET spoke_at = COALESCE(spoke_at, ?), hand_at = NULL WHERE id = ?', [now_utc(), $pid]);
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
$rows = $sid ? q('SELECT id, callsign, name, qth, qrt_at IS NOT NULL AS qrt, hand_at IS NOT NULL AS hand FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll() : [];

// Avstand i km fra den innloggede brukeren til hver deltaker (ikke til en selv). Gjester får ingen avstand.
$km = [];
if ($user && $rows) {
    require_once __DIR__ . '/inc/avstand.php';
    $meBase = base_callsign($user['callsign']);
    $others = array_values(array_filter(array_column($rows, 'callsign'), fn($cs) => base_callsign($cs) !== $meBase));
    try {
        $km = $others ? distances_from($user['callsign'], $others) : [];
    } catch (Throwable $e) {
        error_log('RingQSO: avstand: ' . $e->getMessage()); // ringsiden skal virke selv om avstanden feiler
    }
}
$withKm = fn(array $row, array $p) => isset($km[$p['callsign']]) ? $row + ['km' => $km[$p['callsign']]] : $row;

$state = [
    'status' => $occ['status'],
    'statusLabel' => STATUS_LABEL[$occ['status']],
    'leader' => $leader,
    'current' => $occ['current_participant_id'] !== null ? (int)$occ['current_participant_id'] : null,
    'viewers' => $viewers,
    // Beskjeden vises bare mens ringen ikke er avsluttet.
    'message' => $ended ? '' : (string)($occ['message'] ?? ''),
];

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
$state['reports'] = (object)$reports;

out($state);

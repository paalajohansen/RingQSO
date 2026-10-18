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
        if ($ended) fail('Ringen er avsluttet.');
        if (!$participant) fail('Fant ikke deltakeren.', 404);
        $clean = fn($v) => mb_substr(strtoupper(trim((string)$v)), 0, 8);
        q('INSERT INTO reports (participant_id, owner_key, rst_sent, rst_rcvd, updated_at) VALUES (?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE rst_sent = VALUES(rst_sent), rst_rcvd = VALUES(rst_rcvd), updated_at = VALUES(updated_at)',
            [$pid, report_owner_key(), $clean($_POST['sent'] ?? ''), $clean($_POST['rcvd'] ?? ''), now_utc()]);
        out(['ok' => true]);
    }

    if (!$leader) fail('Bare ringledere kan gjøre dette.', 403);
    $occ = ensure_session($ring, $occ);
    $sid = (int)$occ['id'];

    switch ($action) {
        case 'start':
            q("UPDATE ring_sessions SET status = 'aktiv', started_at = COALESCE(started_at, ?), ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'end':
            q("UPDATE ring_sessions SET status = 'avsluttet', ended_at = ?, current_participant_id = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'reopen':
            q("UPDATE ring_sessions SET status = 'aktiv', ended_at = NULL WHERE id = ?", [$sid]);
            break;
        case 'add':
            if ($ended) fail('Ringen er avsluttet.');
            $cs = normalize_callsign((string)($_POST['callsign'] ?? ''));
            if (!valid_callsign($cs)) fail('Skriv et gyldig kallesignal.');
            $pos = (int)q('SELECT COALESCE(MAX(position), 0) + 1 FROM participants WHERE session_id = ?', [$sid])->fetchColumn();
            try {
                q('INSERT INTO participants (session_id, callsign, name, qth, position, added_at) VALUES (?, ?, ?, ?, ?, ?)', [
                    $sid, $cs,
                    mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80),
                    mb_substr(trim((string)($_POST['qth'] ?? '')), 0, 80),
                    $pos, now_utc(),
                ]);
            } catch (PDOException $e) {
                if ($e->errorInfo[1] === 1062) fail("$cs står allerede på listen.");
                throw $e;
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
            set_speaker($sid, $pid);
            break;
        case 'next':
            if ($ended) fail('Ringen er avsluttet.');
            $list = q('SELECT id FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll(PDO::FETCH_COLUMN);
            if (!$list) fail('Deltakerlisten er tom.');
            $i = array_search($occ['current_participant_id'], $list);
            set_speaker($sid, (int)$list[$i === false ? 0 : ($i + 1) % count($list)]);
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
    q('UPDATE participants SET spoke_at = COALESCE(spoke_at, ?) WHERE id = ?', [now_utc(), $pid]);
}

// ---------- Status ----------
$ended = $occ['status'] === 'avsluttet';
$sid = (int)($occ['id'] ?? 0);
$rows = $sid ? q('SELECT id, callsign, name, qth FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll() : [];

$state = [
    'status' => $occ['status'],
    'statusLabel' => STATUS_LABEL[$occ['status']],
    'leader' => $leader,
    'current' => $occ['current_participant_id'] !== null ? (int)$occ['current_participant_id'] : null,
];

if ($ended) {
    // Etter at ringen er ferdig vises bare kallesignalene.
    $state['participants'] = array_map(fn($p) => ['id' => (int)$p['id'], 'callsign' => $p['callsign']], $rows);
    $key = report_owner_key(false);
    $state['hasReports'] = $key !== null && (bool)q('SELECT 1 FROM reports r JOIN participants p ON p.id = r.participant_id WHERE p.session_id = ? AND r.owner_key = ? LIMIT 1', [$sid, $key])->fetchColumn();
} else {
    $state['participants'] = array_map(fn($p) => ['id' => (int)$p['id'], 'callsign' => $p['callsign'], 'name' => $p['name'], 'qth' => $p['qth']], $rows);
    $reports = [];
    foreach (q('SELECT r.participant_id, r.rst_sent, r.rst_rcvd FROM reports r JOIN participants p ON p.id = r.participant_id WHERE p.session_id = ? AND r.owner_key = ?', [$sid, report_owner_key()]) as $r) {
        $reports[$r['participant_id']] = ['sent' => $r['rst_sent'], 'rcvd' => $r['rst_rcvd']];
    }
    $state['reports'] = (object)$reports;
}

out($state);

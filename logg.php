<?php
// Laster ned en avsluttet ring som ADIF med alle deltakerne. Egne rapporter tas med der de finnes,
// ellers blir RST-feltene blanke. Krever innlogging.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/adif.php';
require __DIR__ . '/inc/kopa.php';

$user = require_login();

$ring = find_ring((int)($_GET['id'] ?? 0));
$date = $_GET['dato'] ?? '';
$session = ($ring && valid_ymd($date)) ? find_session((int)$ring['id'], $date) : null;
if (!$session) {
    http_response_code(404);
    exit('Fant ikke ringen denne dagen.');
}
if ($session['status'] !== 'avsluttet') {
    http_response_code(409);
    exit('Loggen kan lastes ned når ringen er avsluttet.');
}

$key = report_owner_key();
$myCall = $user['callsign'];

$rows = q(
    "SELECT p.callsign, p.name, p.qth, p.kopa_recruit, p.kopa_operator, COALESCE(p.spoke_at, p.added_at) AS qso_at,
            COALESCE(r.rst_sent, '') AS rst_sent, COALESCE(r.rst_rcvd, '') AS rst_rcvd
     FROM participants p LEFT JOIN reports r ON r.participant_id = p.id AND r.owner_key = ?
     WHERE p.session_id = ?
     ORDER BY qso_at, p.position",
    [(string)$key, $session['id']]
)->fetchAll();
// KOPA: loggen er klubbstasjonens, med ansvarlig operatør som operatør og rekrutten i kommentaren.
$kopa = is_kopa($ring) ? ['club' => (string)($session['kopa_club'] ?? ''), 'operator' => (string)($session['kopa_operator'] ?? '')] : null;
// Ingen QSO med seg selv (eller klubbstasjonen), heller ikke når man står på listen med /P eller lignende.
$station = $kopa !== null && $kopa['club'] !== '' ? $kopa['club'] : $myCall;
$rows = array_values(array_filter($rows, fn($r) => base_callsign($r['callsign']) !== base_callsign($station)));

$file = preg_replace('/[^A-Za-z0-9_-]+/', '_', $ring['name']) . '_' . $date . '.adi';
header('Content-Type: text/plain; charset=us-ascii');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Cache-Control: no-store');
// Loggen får frekvensen ringen faktisk ble holdt på, også når ringlederen flyttet den denne dagen.
echo adif_document(['freq_mhz' => occurrence_freq($ring, $session)] + $ring, $rows, $myCall, $kopa);

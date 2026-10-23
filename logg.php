<?php
// Laster ned egne rapporter fra en avsluttet ring som ADIF.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/adif.php';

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

$user = current_user();
$key = report_owner_key(false);
$myCall = $user ? $user['callsign'] : normalize_callsign((string)($_GET['mitt'] ?? ''));
if (!valid_callsign($myCall)) {
    $myCall = '';
}

$rows = $key === null ? [] : q(
    'SELECT p.callsign, p.name, p.qth, COALESCE(p.spoke_at, p.added_at) AS qso_at, r.rst_sent, r.rst_rcvd
     FROM reports r JOIN participants p ON p.id = r.participant_id
     WHERE p.session_id = ? AND r.owner_key = ? AND CHAR_LENGTH(CONCAT(r.rst_sent, r.rst_rcvd)) > 0
     ORDER BY qso_at, p.position',
    [$session['id'], $key]
)->fetchAll();
// Ingen QSO med seg selv, heller ikke når man står på listen med /P eller lignende.
$rows = array_values(array_filter($rows, fn($r) => $myCall === '' || base_callsign($r['callsign']) !== base_callsign($myCall)));

$file = preg_replace('/[^A-Za-z0-9_-]+/', '_', $ring['name']) . '_' . $date . '.adi';
header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Cache-Control: no-store');
echo adif_document($ring, $rows, $myCall);

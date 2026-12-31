<?php
// Laster ned deltakerlisten for en avsluttet ring som en TXT-fil i klartekst, med deg selv og
// rapportene du skrev. Krever innlogging, fordi rapportene er private.
require __DIR__ . '/inc/bootstrap.php';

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
    exit('Deltakerlisten kan lastes ned når ringen er avsluttet.');
}

$rows = q(
    "SELECT p.callsign, p.name, p.qth, p.kopa_recruit, p.kopa_operator, p.kopa_km, COALESCE(p.spoke_at, p.added_at) AS qso_at,
            COALESCE(r.rst_sent, '') AS rst_sent, COALESCE(r.rst_rcvd, '') AS rst_rcvd
     FROM participants p LEFT JOIN reports r ON r.participant_id = p.id AND r.owner_key = ?
     WHERE p.session_id = ?
     ORDER BY p.position, p.id",
    [(string)report_owner_key(), $session['id']]
)->fetchAll();

/** Lokal klokketid (TT:MM) for et UTC-tidspunkt fra databasen. */
function local_hm(?string $utc): string
{
    if (!$utc) {
        return '';
    }
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(local_tz())->format('H:i');
}

/** mb_str_pad finnes først i PHP 8.3, og navn kan ha æøå. */
function pad(string $s, int $len): string
{
    return $s . str_repeat(' ', max(0, $len - mb_strlen($s)));
}

$day = new DateTimeImmutable($date);
$start = local_hm($session['started_at']) ?: hm($session['start_time']);
$end = local_hm($session['ended_at']);
$me = base_callsign($user['callsign']);

$kopa = is_kopa($ring);
$head = [
    $ring['name'],
    'Dato: ' . ucfirst(format_day($day)) . ' ' . $day->format('Y'),
    'Tid: ' . $start . ($end !== '' ? '–' . $end : '') . ' (norsk tid)',
    'Frekvens: ' . format_freq(occurrence_freq($ring, $session)) . ', ' . $ring['mode'],
    'Deltakere: ' . count($rows),
    'Rapportene er de du skrev som ' . $user['callsign'] . '.',
];
if ($kopa) {
    $points = array_sum(array_map(fn($r) => kopa_points($r['callsign'], $r['kopa_km'] === null ? null : (int)$r['kopa_km']), $rows));
    array_splice($head, 4, 0, array_filter([
        ($session['kopa_club'] ?? '') !== '' ? 'Klubbkallesignal: ' . $session['kopa_club'] : '',
        ($ops = array_values(array_unique(array_filter(array_map(fn($r) => trim((string)$r['kopa_operator']), $rows), 'strlen'))))
            ? (count($ops) === 1 ? 'Ansvarlig operatør: ' : 'Ansvarlige operatører: ') . implode(', ', $ops) : '',
        'Poeng for kontaktene: ' . kopa_num($points),
    ]));
}

$lines = [];
$width = ['n' => strlen((string)count($rows)) + 1, 'call' => 0, 'sent' => 0, 'rcvd' => 0, 'pts' => 0];
foreach ($rows as $r) {
    $width['call'] = max($width['call'], mb_strlen($r['callsign']) + (base_callsign($r['callsign']) === $me ? 6 : 0));
    $width['sent'] = max($width['sent'], mb_strlen($r['rst_sent']));
    $width['rcvd'] = max($width['rcvd'], mb_strlen($r['rst_rcvd']));
    if ($kopa) {
        $width['pts'] = max($width['pts'], strlen((string)kopa_points($r['callsign'], $r['kopa_km'] === null ? null : (int)$r['kopa_km'])));
    }
}
foreach ($rows as $i => $r) {
    $call = $r['callsign'] . (base_callsign($r['callsign']) === $me ? ' (deg)' : '');
    $where = implode(', ', array_filter([trim($r['name']), trim($r['qth'])], 'strlen'));
    $lines[] = rtrim(
        pad(($i + 1) . '.', $width['n']) . ' ' . pad($call, $width['call'])
        . ($kopa ? '  ' . str_pad((string)kopa_points($r['callsign'], $r['kopa_km'] === null ? null : (int)$r['kopa_km']), $width['pts'], ' ', STR_PAD_LEFT) . ' p' : '')
        . '  ' . local_hm($r['qso_at'])
        . '  -  Rapport sendt: ' . pad($r['rst_sent'], $width['sent'])
        . '  -  Rapport mottatt: ' . pad($r['rst_rcvd'], $width['rcvd'])
        . ($where !== '' ? '  -  ' . $where : '')
        . ($kopa && trim((string)$r['kopa_recruit']) !== '' ? '  -  Rekrutt: ' . trim($r['kopa_recruit']) : '')
        . ($kopa && isset($ops) && count($ops) > 1 && trim((string)$r['kopa_operator']) !== '' ? '  -  Operatør: ' . trim($r['kopa_operator']) : '')
    );
}
if (!$lines) {
    $lines[] = 'Ingen deltakere.';
}

$text = implode("\r\n", $head) . "\r\n" . str_repeat('#', 60) . "\r\n\r\n" . implode("\r\n", $lines) . "\r\n";

$file = preg_replace('/[^A-Za-z0-9_-]+/', '_', $ring['name']) . '_' . $date . '_deltakere.txt';
header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Cache-Control: no-store');
echo $text;

<?php
// Slår opp navn og QTH for et kallesignal. Svarer med JSON.
// Har brukeren lagt inn egen QRZ.com-innlogging, brukes bare QRZ.com. Ellers brukes kallesignallista fra Nkom.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/qrz.php';
require __DIR__ . '/inc/nkom.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$u = current_user();
if (!$u) reply(['error' => 'Du må være logget inn.'], 403);
if (!hash_equals(csrf_token(), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) reply(['error' => 'Ugyldig forespørsel.'], 400);

$cs = normalize_callsign((string)($_GET['kall'] ?? ''));
if (!valid_callsign($cs)) reply(['error' => 'Ugyldig kallesignal.'], 400);

if (!qrz_account((int)$u['id'])) {
    // Uten QRZ.com: slå opp i Nkom-lista. Det går raskt, så det trengs ingen mellomlagring.
    if (!nkom_available()) reply(['error' => 'Kallesignallista fra Nkom er ikke lagt inn.'], 503);
    $hit = nkom_lookup($cs);
    reply(($hit ? ['found' => true] + $hit : ['found' => false, 'callsign' => $cs]) + ['source' => 'nkom']);
}

// Hold resultatene fra QRZ.com en stund i sesjonen, så samme kallesignal ikke slås opp flere ganger.
$cache = &$_SESSION['qrz_cache'];
$cache = is_array($cache) ? $cache : [];
if (isset($cache[$cs]) && $cache[$cs]['t'] > time() - 3600) {
    reply($cache[$cs]['r']);
}

try {
    $hit = qrz_lookup((int)$u['id'], $cs);
} catch (RuntimeException $e) {
    reply(['error' => $e->getMessage()], 502);
}
$result = ($hit ? ['found' => true] + $hit : ['found' => false, 'callsign' => $cs]) + ['source' => 'qrz'];
$cache = array_slice($cache, -50, null, true);
$cache[$cs] = ['t' => time(), 'r' => $result];
reply($result);

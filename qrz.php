<?php
// Slår opp et kallesignal hos QRZ.com for innlogget bruker med egen QRZ-innlogging. Svarer med JSON.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/qrz.php';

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

// Hold resultatene en stund i sesjonen, så samme kallesignal ikke slås opp flere ganger.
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
$result = $hit ? ['found' => true] + $hit : ['found' => false, 'callsign' => $cs];
$cache = array_slice($cache, -50, null, true);
$cache[$cs] = ['t' => time(), 'r' => $result];
reply($result);

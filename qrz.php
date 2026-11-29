<?php
// Slår opp navn og QTH for et kallesignal for ringsiden. Svarer med JSON. Se inc/oppslag.php.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/oppslag.php';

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

// Selve oppslaget ligger i inc/oppslag.php, felles med API-et for eksterne tjenester.
// Svar fra QRZ.com holdes en stund i sesjonen, så samme kallesignal ikke slås opp flere ganger.
try {
    reply(lookup_callsign((int)$u['id'], $cs, $_SESSION['qrz_cache']));
} catch (RuntimeException $e) {
    reply(['error' => $e->getMessage()], 502);
}

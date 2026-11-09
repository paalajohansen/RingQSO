<?php
// Slår opp navn og QTH for et kallesignal. Svarer med JSON.
// Har eieren av kallesignalet fylt ut navn og/eller QTH på Min side, brukes det foran alt annet.
// Ellers: har brukeren lagt inn egen QRZ.com-innlogging, brukes bare QRZ.com. Ellers brukes kallesignallista fra Nkom.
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

/**
 * Navn og QTH som eieren av kallesignalet selv har fylt ut på Min side (tomme felt er utelatt).
 * LA1ABC/P og LA/LA1ABC regnes som LA1ABC.
 */
function own_fields(string $cs): array
{
    if (!has_own_fields()) return [];
    $row = q('SELECT callsign, own_name, own_qth FROM users WHERE callsign IN (?, ?)
              ORDER BY callsign = ? DESC LIMIT 1', [$cs, base_callsign($cs), $cs])->fetch();
    if (!$row) return [];
    $own = array_filter(['name' => trim((string)$row['own_name']), 'qth' => trim((string)$row['own_qth'])], fn($v) => $v !== '');
    return $own ? $own + ['own_callsign' => $row['callsign']] : [];
}

/** Legger eget navn/QTH oppå svaret fra QRZ.com eller Nkom og svarer. */
function reply_with_own(array $result, array $own, string $cs): never
{
    if ($own) {
        // Felt eieren har latt stå tomme, tas fra oppslaget hvis det fant noe.
        $base = !empty($result['found']) ? $result : ['callsign' => $cs, 'name' => '', 'qth' => ''];
        $result = array_merge($base, $own, [
            'found' => true,
            'source' => !empty($result['found']) ? $result['source'] : 'egen',
            'own' => array_values(array_intersect(['name', 'qth'], array_keys($own))),
        ]);
    }
    reply($result);
}

$own = own_fields($cs);
// Har eieren fylt ut både navn og QTH, trengs ikke noe oppslag.
if (isset($own['name'], $own['qth'])) {
    reply_with_own(['source' => 'egen'], $own, $cs);
}

if (!qrz_account((int)$u['id'])) {
    // Uten QRZ.com: slå opp i Nkom-lista. Det går raskt, så det trengs ingen mellomlagring.
    if (!nkom_available()) {
        // Uten Nkom-liste er det bare egne felt å hente; ellers fyller ringlederen inn selv, som før.
        reply_with_own(['found' => false, 'callsign' => $cs, 'source' => 'egen'], $own, $cs);
    }
    $hit = nkom_lookup($cs);
    reply_with_own(($hit ? ['found' => true] + $hit : ['found' => false, 'callsign' => $cs]) + ['source' => 'nkom'], $own, $cs);
}

// Hold resultatene fra QRZ.com en stund i sesjonen, så samme kallesignal ikke slås opp flere ganger.
$cache = &$_SESSION['qrz_cache'];
$cache = is_array($cache) ? $cache : [];
if (isset($cache[$cs]) && $cache[$cs]['t'] > time() - 3600) {
    reply_with_own($cache[$cs]['r'], $own, $cs);
}

try {
    $hit = qrz_lookup((int)$u['id'], $cs);
} catch (RuntimeException $e) {
    if ($own) reply_with_own(['source' => 'egen'], $own, $cs);
    reply(['error' => $e->getMessage()], 502);
}
$result = ($hit ? ['found' => true] + $hit : ['found' => false, 'callsign' => $cs]) + ['source' => 'qrz'];
$cache = array_slice($cache, -50, null, true);
$cache[$cs] = ['t' => time(), 'r' => $result];
reply_with_own($result, $own, $cs);

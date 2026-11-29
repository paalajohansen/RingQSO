<?php
// Slår opp navn og QTH for et kallesignal for en innlogget bruker. Brukes av qrz.php (ringsiden) og api/v1.php.
// Har eieren av kallesignalet fylt ut navn og/eller QTH på Min side, brukes det foran alt annet.
// Ellers: har brukeren lagt inn egen QRZ.com-innlogging, brukes bare QRZ.com. Ellers brukes kallesignallista fra Nkom.
require_once __DIR__ . '/qrz.php';
require_once __DIR__ . '/nkom.php';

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

/** Legger eget navn/QTH oppå svaret fra QRZ.com eller Nkom. */
function with_own(array $result, array $own, string $cs): array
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
    return $result;
}

/**
 * Navn og QTH for kallesignalet, slik brukeren $userId ville fått det på ringsiden.
 * Gir ['found' => bool, 'callsign', 'name', 'qth', 'source' => egen|nkom|qrz, ...].
 * $cache holder svar fra QRZ.com en time (sesjonen på ringsiden). Kaster RuntimeException hvis QRZ.com feiler.
 */
function lookup_callsign(int $userId, string $cs, ?array &$cache = null): array
{
    $own = own_fields($cs);
    // Har eieren fylt ut både navn og QTH, trengs ikke noe oppslag.
    if (isset($own['name'], $own['qth'])) {
        return with_own(['source' => 'egen'], $own, $cs);
    }

    if (!qrz_account($userId)) {
        // Uten QRZ.com: slå opp i Nkom-lista. Det går raskt, så det trengs ingen mellomlagring.
        if (!nkom_available()) {
            // Uten Nkom-liste er det bare egne felt å hente; ellers fyller ringlederen inn selv, som før.
            return with_own(['found' => false, 'callsign' => $cs, 'source' => 'egen'], $own, $cs);
        }
        $hit = nkom_lookup($cs);
        return with_own(($hit ? ['found' => true] + $hit : ['found' => false, 'callsign' => $cs]) + ['source' => 'nkom'], $own, $cs);
    }

    // Hold resultatene fra QRZ.com en stund, så samme kallesignal ikke slås opp flere ganger.
    $cache = is_array($cache) ? $cache : [];
    if (isset($cache[$cs]) && $cache[$cs]['t'] > time() - 3600) {
        return with_own($cache[$cs]['r'], $own, $cs);
    }

    try {
        $hit = qrz_lookup($userId, $cs);
    } catch (RuntimeException $e) {
        if ($own) return with_own(['source' => 'egen'], $own, $cs);
        throw $e;
    }
    $result = ($hit ? ['found' => true] + $hit : ['found' => false, 'callsign' => $cs]) + ['source' => 'qrz'];
    $cache = array_slice($cache, -50, null, true);
    $cache[$cs] = ['t' => time(), 'r' => $result];
    return with_own($result, $own, $cs);
}

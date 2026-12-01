<?php
// Avstand i km mellom den innloggede brukeren og deltakerne i en ring.
//
// Posisjonen til et kallesignal er gridlokatoren eieren har fylt ut på Min side. Uten gridlokator brukes
// postnummeret i Nkom-lista, og posisjonen til postnummeret hentes fra Geonorge sitt adresse-API
// (midtpunktet av adressene med det postnummeret). Postnummerposisjonene lagres i tabellen postnr_positions,
// så hvert postnummer slås opp hos Geonorge bare én gang. Mangler en av posisjonene, vises ingen avstand.

require_once __DIR__ . '/nkom.php';

const GEONORGE_URL = 'https://ws.geonorge.no/adresser/v1/sok';
// Så mange nye postnumre hentes fra Geonorge per forespørsel. Resten kommer ved neste oppdatering av ringsiden.
const GEONORGE_PER_REQUEST = 3;
// Fant ikke Geonorge postnummeret, prøves det igjen etter så mange dager.
const POSTNR_RETRY_DAYS = 90;
// Posisjonene til kallesignalene huskes så lenge i sesjonen, så ringsiden ikke slår opp på nytt hvert 5. sekund.
const POSITION_TTL = 600;

/** Om users har kolonnen locator (migrering 018). Mangler den, vises Min side og ringsiden som før. */
function has_locator_field(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $ok = (bool)q("SHOW COLUMNS FROM users LIKE 'locator'")->fetch();
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** Gjør en gridlokator om til standard skrivemåte (JP99ab) eller '' hvis den ikke er gyldig. Godtar 4, 6 eller 8 tegn. */
function normalize_locator(string $s): string
{
    $s = preg_replace('/\s+/', '', $s);
    if (!preg_match('/^([A-R]{2})([0-9]{2})(?:([A-X]{2})([0-9]{2})?)?$/i', $s, $m)) {
        return '';
    }
    return strtoupper($m[1]) . $m[2] . strtolower($m[3] ?? '') . ($m[4] ?? '');
}

/** Midtpunktet i ruta til en gridlokator som [lat, lon], eller null hvis den ikke er gyldig. */
function locator_position(string $loc): ?array
{
    $loc = normalize_locator($loc);
    if ($loc === '') {
        return null;
    }
    $u = strtoupper($loc);
    $lon = (ord($u[0]) - 65) * 20 - 180;
    $lat = (ord($u[1]) - 65) * 10 - 90;
    $lon += (int)$u[2] * 2;
    $lat += (int)$u[3];
    $w = 2.0;   // bredden på ruta i grader lengde
    $h = 1.0;   // høyden i grader bredde
    if (strlen($u) >= 6) {
        $w /= 24;
        $h /= 24;
        $lon += (ord($u[4]) - 65) * $w;
        $lat += (ord($u[5]) - 65) * $h;
    }
    if (strlen($u) >= 8) {
        $w /= 10;
        $h /= 10;
        $lon += (int)$u[6] * $w;
        $lat += (int)$u[7] * $h;
    }
    return [$lat + $h / 2, $lon + $w / 2];
}

/** Avstanden langs jordoverflaten i km mellom to posisjoner [lat, lon]. */
function distance_km(array $a, array $b): float
{
    $r = 6371.0;
    $dLat = deg2rad($b[0] - $a[0]);
    $dLon = deg2rad($b[1] - $a[1]);
    $x = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLon / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($x)));
}

/** Azimut (retning i hele grader fra nord, 0–359) fra posisjon a til posisjon b langs storsirkelen. */
function bearing_deg(array $a, array $b): int
{
    $lat1 = deg2rad($a[0]);
    $lat2 = deg2rad($b[0]);
    $dLon = deg2rad($b[1] - $a[1]);
    $y = sin($dLon) * cos($lat2);
    $x = cos($lat1) * sin($lat2) - sin($lat1) * cos($lat2) * cos($dLon);
    return ((int)round(rad2deg(atan2($y, $x))) + 360) % 360;
}

/**
 * Henter midtpunktet for postnummeret fra Geonorge: medianen av bredde og lengde for inntil 1000 adresser,
 * så noen få adresser langt unna (hytter o.l.) ikke trekker punktet ut av området.
 * Gir [lat, lon], [] hvis Geonorge ikke fant noen adresser, eller null hvis oppslaget feilet.
 */
function geonorge_postnr(string $postnr): ?array
{
    $url = GEONORGE_URL . '?' . http_build_query([
        'postnummer' => $postnr,
        'treffPerSide' => 1000,
        'filtrer' => 'adresser.representasjonspunkt',
    ]);
    $agent = 'RingQSO.no';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => $agent]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) {
            $body = false;
        }
    } else {
        $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5, 'user_agent' => $agent]]));
    }
    $j = is_string($body) ? json_decode($body, true) : null;
    if (!is_array($j) || !isset($j['adresser']) || !is_array($j['adresser'])) {
        return null;
    }
    $lats = $lons = [];
    foreach ($j['adresser'] as $a) {
        $p = $a['representasjonspunkt'] ?? null;
        if (isset($p['lat'], $p['lon']) && is_numeric($p['lat']) && is_numeric($p['lon'])) {
            $lats[] = (float)$p['lat'];
            $lons[] = (float)$p['lon'];
        }
    }
    if (!$lats) {
        return [];
    }
    $median = function (array $v): float {
        sort($v);
        $n = count($v);
        return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    };
    return [$median($lats), $median($lons)];
}

/**
 * Posisjonen til hvert postnummer, fra tabellen postnr_positions eller Geonorge.
 * Gir [postnr => [lat, lon]] for dem som har en kjent posisjon. $settled får [postnr => true] for alle
 * postnumre som er avklart (funnet, eller ikke funnet hos Geonorge), og ikke for dem som må prøves igjen.
 */
function postnr_positions(array $postnrs, ?array &$settled = null): array
{
    $settled = [];
    $postnrs = array_values(array_unique($postnrs));
    if (!$postnrs) {
        return [];
    }
    $out = [];
    $known = [];
    try {
        $rows = q('SELECT postnr, lat, lon, fetched_at FROM postnr_positions WHERE postnr IN (' . implode(',', array_fill(0, count($postnrs), '?')) . ')', $postnrs)->fetchAll();
    } catch (PDOException $e) {
        return []; // tabellen finnes ikke ennå (migrering 018)
    }
    $retryBefore = gmdate('Y-m-d H:i:s', time() - POSTNR_RETRY_DAYS * 86400);
    foreach ($rows as $r) {
        if ($r['lat'] !== null) {
            $out[$r['postnr']] = [(float)$r['lat'], (float)$r['lon']];
            $known[$r['postnr']] = true;
        } elseif ($r['fetched_at'] >= $retryBefore) {
            $known[$r['postnr']] = true; // Geonorge fant det ikke nylig
        }
    }
    $fetched = 0;
    foreach ($postnrs as $p) {
        if (isset($known[$p]) || $fetched >= GEONORGE_PER_REQUEST) {
            continue;
        }
        $fetched++;
        $pos = geonorge_postnr($p);
        if ($pos === null) {
            continue; // nettfeil: prøv igjen senere
        }
        q('INSERT INTO postnr_positions (postnr, lat, lon, fetched_at) VALUES (?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE lat = VALUES(lat), lon = VALUES(lon), fetched_at = VALUES(fetched_at)',
            [$p, $pos[0] ?? null, $pos[1] ?? null, now_utc()]);
        $known[$p] = true;
        if ($pos) {
            $out[$p] = $pos;
        }
    }
    $settled = $known;
    return $out;
}

/**
 * Posisjonen til hvert kallesignal som [lat, lon], eller null når den ikke er kjent.
 * Gridlokator fra Min side går foran postnummeret i Nkom-lista. LA1ABC/P regnes som LA1ABC.
 * Svaret huskes en stund i sesjonen.
 */
function callsign_positions(array $callsigns): array
{
    $callsigns = array_values(array_unique($callsigns));
    $cache = &$_SESSION['positions'];
    if (!is_array($cache)) {
        $cache = [];
    }
    $now = time();
    $out = [];
    $todo = [];
    foreach ($callsigns as $cs) {
        if (isset($cache[$cs]) && $cache[$cs]['t'] > $now - POSITION_TTL) {
            $out[$cs] = $cache[$cs]['p'];
        } else {
            $todo[] = $cs;
        }
    }
    if (!$todo) {
        return $out;
    }

    // Gridlokatorer fra Min side. Hele kallesignalet går foran kallesignalet uten /P o.l.
    $locs = [];
    if (has_locator_field()) {
        $look = array_values(array_unique(array_merge($todo, array_map('base_callsign', $todo))));
        $rows = q('SELECT callsign, locator FROM users WHERE locator IS NOT NULL AND callsign IN ('
            . implode(',', array_fill(0, count($look), '?')) . ')', $look)->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($todo as $cs) {
            $loc = $rows[$cs] ?? $rows[base_callsign($cs)] ?? null;
            if ($loc !== null && ($p = locator_position($loc))) {
                $locs[$cs] = $p;
            }
        }
    }

    // Resten: postnummeret i Nkom-lista.
    $rest = array_values(array_filter($todo, fn($cs) => !isset($locs[$cs])));
    $postnr = $rest ? nkom_postnr_many($rest) : [];
    $settled = [];
    $places = $postnr ? postnr_positions(array_values($postnr), $settled) : [];

    foreach ($todo as $cs) {
        $p = $locs[$cs] ?? (isset($postnr[$cs]) ? ($places[$postnr[$cs]] ?? null) : null);
        $out[$cs] = $p;
        // Postnumre som ikke ble hentet denne gangen (eller oppslaget feilet), huskes ikke, så de prøves ved neste oppdatering.
        if ($p !== null || !isset($postnr[$cs]) || isset($settled[$postnr[$cs]])) {
            $cache[$cs] = ['p' => $p, 't' => $now];
        }
    }
    // Ikke la sesjonen vokse uten grense.
    if (count($cache) > 500) {
        $cache = array_filter($cache, fn($c) => $c['t'] > $now - POSITION_TTL);
    }
    return $out;
}

/** Glemmer posisjonene i sesjonen, f.eks. når brukeren har endret gridlokatoren sin. */
function forget_positions(): void
{
    unset($_SESSION['positions']);
}

/**
 * Avstand i hele km og azimut i hele grader fra den innloggede brukeren til hver deltaker:
 * [kallesignal => ['km' => km, 'az' => grader]].
 * Deltakere uten kjent posisjon er utelatt, og alt er utelatt hvis brukerens egen posisjon mangler.
 */
function distances_from(string $me, array $callsigns): array
{
    $pos = callsign_positions(array_merge([$me], $callsigns));
    return empty($pos[$me]) ? [] : distances_from_position($pos[$me], $callsigns, $pos);
}

/**
 * Avstand i hele km og azimut i hele grader fra posisjonen $from [lat, lon] til hver deltaker, som distances_from().
 * $pos kan ha posisjonene som allerede er slått opp.
 */
function distances_from_position(array $from, array $callsigns, ?array $pos = null): array
{
    $pos ??= callsign_positions($callsigns);
    $out = [];
    foreach ($callsigns as $cs) {
        if (!empty($pos[$cs])) {
            $out[$cs] = ['km' => (int)round(distance_km($from, $pos[$cs])), 'az' => bearing_deg($from, $pos[$cs])];
        }
    }
    return $out;
}

/** Gridlokatoren med 6 tegn (JP99ab) for en posisjon [lat, lon]. */
function position_locator(array $p): string
{
    $lon = max(0.0, min(359.9999, $p[1] + 180));
    $lat = max(0.0, min(179.9999, $p[0] + 90));
    $a = intdiv((int)floor($lon), 20);
    $b = intdiv((int)floor($lat), 10);
    $lon -= $a * 20;
    $lat -= $b * 10;
    $c = (int)floor($lon / 2);
    $d = (int)floor($lat);
    $lon -= $c * 2;
    $lat -= $d;
    $e = min(23, (int)floor($lon * 12));
    $f = min(23, (int)floor($lat * 24));
    return chr(65 + $a) . chr(65 + $b) . $c . $d . chr(97 + $e) . chr(97 + $f);
}

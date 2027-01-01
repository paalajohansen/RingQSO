<?php
// API for eksterne tjenester, versjon 1. Dokumentert i manual.php#api.
//
// Adressen er api/v1.php/<sti>, f.eks. api/v1.php/rings/12/2026-11-29. Støtter ikke webhotellet stier etter
// filnavnet (PATH_INFO), virker api/v1.php?path=rings/12/2026-11-29 likt.
//
// Lesing er åpen for alle og viser det samme som siden viser gjester. Med en API-nøkkel fra Min side
// (Authorization: Bearer rq_... eller X-API-Key: rq_...) gjelder rettighetene til brukeren som eier nøkkelen:
// ringledere kan styre ringene de kan lede, administratorer alle, og deltakere kan gå QRT, rette navn/QTH og be om ordet
// på sin egen rad. Alle handlinger går gjennom inc/ring_actions.php, de samme reglene som på ringsiden.
// Sesjonscookien brukes aldri her, så en annen nettside kan ikke gjøre noe på vegne av den som er innlogget.

const RINGQSO_API = true;
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/ring_actions.php';
require __DIR__ . '/../inc/api_keys.php';
require __DIR__ . '/../inc/oppslag.php';
require_once __DIR__ . '/../inc/avstand.php';
require_once __DIR__ . '/../inc/adif.php';

const API_VERSION = '1';
const API_STATUS = ['planlagt' => 'planned', 'aktiv' => 'active', 'avsluttet' => 'ended'];

// Nøkkelen sendes i en header, ikke en cookie, så API-et kan brukes fra nettsider på andre domener.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, X-API-Key, Content-Type, If-None-Match');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Expose-Headers: ETag');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function api_out(array $data, int $code = 200): never
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    // Tjenester som spør ofte, kan sende If-None-Match og få 304 når ingenting er endret.
    if ($code === 200 && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $etag = '"' . substr(hash('sha256', $json), 0, 32) . '"';
        header('ETag: ' . $etag);
        if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            http_response_code(304);
            exit;
        }
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo $json;
    exit;
}

function api_fail(string $msg, int $code = 400, string $error = ''): never
{
    $error = $error !== '' ? $error : match ($code) {
        401 => 'unauthorized', 403 => 'forbidden', 404 => 'not_found', 405 => 'method_not_allowed', 409 => 'conflict', default => 'bad_request',
    };
    api_out(['error' => $error, 'message' => $msg], $code);
}

// ---------- Innlogging med API-nøkkel ----------

function api_token(): ?string
{
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($auth === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $auth = (string)$v;
            }
        }
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $m)) {
        return $m[1];
    }
    $key = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
    return $key !== '' ? $key : null;
}

$token = api_token();
$GLOBALS['API_USER'] = null;
if ($token !== null) {
    // En feil nøkkel avvises også på åpne endepunkter, så man merker det med en gang.
    $GLOBALS['API_USER'] = api_key_user($token) ?? api_fail('API-nøkkelen er ugyldig eller slettet.', 401);
}
$user = current_user();

// ---------- Hjelpere ----------

/** UTC-tid fra databasen som ISO 8601, f.eks. 2026-11-29T18:02:11Z. */
function iso_utc(?string $t): ?string
{
    return $t === null ? null : str_replace(' ', 'T', $t) . 'Z';
}

/** Starttidspunktet for en gjennomføring i norsk tid med tidssone, f.eks. 2026-11-29T19:00:00+01:00. */
function iso_start(string $date, string $time): string
{
    return (new DateTimeImmutable($date . ' ' . $time, local_tz()))->format('c');
}

/** Full adresse til en side. Uten base_url i config.php ville site_url() gitt .../api/side, så api/ tas bort. */
function site_link(string $page): string
{
    $url = site_url($page);
    return str_ends_with($url, '/api/' . $page) ? substr($url, 0, -strlen('/api/' . $page)) . '/' . $page : $url;
}

function ring_json(array $ring, ?array $user): array
{
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        if ((int)$ring['weekdays'] & (1 << $i)) {
            $days[] = $i + 1;
        }
    }
    $pauseFrom = $ring['pause_from'] ?? null;
    $out = [
        'id' => (int)$ring['id'],
        'name' => $ring['name'],
        'freq_mhz' => (float)$ring['freq_mhz'],
        'mode' => $ring['mode'],
        'start_time' => hm($ring['start_time']),
        'one_day' => !empty($ring['one_day']),
        // ISO-ukedager: 1 = mandag ... 7 = søndag. Tom for en engangsring.
        'weekdays' => $days,
        'every_weeks' => every_weeks($ring),
        'valid_from' => $ring['valid_from'],
        'schedule' => format_schedule($ring),
        'pause' => empty($ring['one_day']) && $pauseFrom !== null ? ['from' => $pauseFrom, 'until' => $ring['pause_until'] ?? null] : null,
        'checkin_only' => !empty($ring['checkin_only']),
        'notes' => (string)$ring['notes'],
        'running' => ring_running($ring),
        'next_date' => next_date($ring),
        'url' => site_link('ring.php?id=' . (int)$ring['id']),
    ];
    $out['leaders'] = array_values(array_merge(array_filter([$ring['owner_callsign'] ?? null]), ring_leaders((int)$ring['id'])));
    if ($user) {
        $out['you'] = ['can_lead' => can_lead($ring, $user), 'can_manage' => can_manage($ring, $user)];
    }
    return $out;
}

/** En gjennomføring i en liste (kalender, aktive ringer). $row er en rad fra occurrences_range() eller tilsvarende. */
function occurrence_json(array $row, ?array $user): array
{
    $out = [
        'ring_id' => (int)$row['id'],
        'name' => $row['name'],
        'date' => $row['date'],
        'start_time' => hm($row['time']),
        'start' => iso_start($row['date'], $row['time']),
        'status' => API_STATUS[$row['status']],
        'status_label' => STATUS_LABEL[$row['status']],
        // Frekvensen denne dagen; freq_moved er true når ringlederen har flyttet ringen bort fra den faste (ring_freq_mhz).
        'freq_mhz' => (float)$row['freq_mhz'],
        'ring_freq_mhz' => (float)($row['ring_freq_mhz'] ?? $row['freq_mhz']),
        'freq_moved' => abs((float)$row['freq_mhz'] - (float)($row['ring_freq_mhz'] ?? $row['freq_mhz'])) > 1e-6,
        'mode' => $row['mode'],
        'checkin_only' => !empty($row['checkin_only']),
        'url' => site_link('ring.php?id=' . (int)$row['id'] . '&dato=' . $row['date']),
        'api' => 'rings/' . (int)$row['id'] . '/' . $row['date'],
    ];
    if ($user) {
        $out['you'] = ['can_lead' => can_lead($row, $user)];
    }
    return $out;
}

/**
 * Hvor avstand og azimut regnes fra, etter ?from=: leader (standard, ringlederen), me (eieren av nøkkelen),
 * kallesignalet til en av ringlederne eller en gridlokator. Gir ['basis', 'callsign', 'pos'] eller en
 * forklaring i 'error'. Avstand krever API-nøkkel, som på ringsiden der gjester ikke ser avstand.
 */
function distance_origin(array $ring, ?array $user, array $leaders): array
{
    static $cache = [];
    $want = trim((string)($_GET['from'] ?? 'leader'));
    $key = $want . '|' . (int)$ring['id'];
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $out = ['basis' => null, 'callsign' => null, 'pos' => null, 'error' => null];
    if (!$user) {
        $out['error'] = 'Avstand og azimut krever en API-nøkkel.';
    } elseif (strcasecmp($want, 'me') === 0) {
        $out['basis'] = 'me';
        $out['callsign'] = $user['callsign'];
    } elseif (strcasecmp($want, 'leader') === 0 || $want === '') {
        $out['basis'] = 'leader';
        $out['callsign'] = $leaders[0] ?? null;
        if ($out['callsign'] === null) {
            $out['error'] = 'Ringen har ingen ringleder.';
        }
    } elseif ($match = array_values(array_filter($leaders, fn($l) => base_callsign($l) === base_callsign($want)))) {
        $out['basis'] = 'leader';
        $out['callsign'] = $match[0];
    } elseif (($loc = normalize_locator($want)) !== '') {
        $out['basis'] = 'locator';
        $out['pos'] = locator_position($loc);
    } else {
        $out['error'] = 'from må være leader, me, en gridlokator eller kallesignalet til en av ringlederne i denne ringen.';
    }
    if ($out['callsign'] !== null && $out['error'] === null) {
        try {
            $out['pos'] = callsign_positions([$out['callsign']])[$out['callsign']] ?? null;
        } catch (Throwable $e) {
            error_log('RingQSO API: posisjon: ' . $e->getMessage());
        }
        if (!$out['pos']) {
            $out['error'] = 'Posisjonen til ' . $out['callsign'] . ' er ukjent (ingen gridlokator på Min side og ikke funnet i Nkom-lista).';
        }
    }
    return $cache[$key] = $out;
}

/** distance_from i svaret. Posisjonen gis bare som midten av 6-tegns-ruta (ca. 5 x 5 km), ikke mer nøyaktig. */
function origin_json(array $o): array
{
    if (!$o['pos']) {
        return ['basis' => $o['basis'], 'callsign' => $o['callsign'], 'error' => $o['error']];
    }
    $loc = position_locator($o['pos']);
    $c = locator_position($loc);
    return ['basis' => $o['basis'], 'callsign' => $o['callsign'], 'locator' => $loc, 'lat' => round($c[0], 3), 'lon' => round($c[1], 3)];
}

/** Hele gjennomføringen med deltakere, slik ringsiden viser den for $user. */
function session_json(array $ring, array $occ, ?array $user): array
{
    $leader = can_lead($ring, $user);
    $ended = $occ['status'] === 'avsluttet';
    $sid = (int)($occ['id'] ?? 0);
    $rows = $sid ? q('SELECT id, callsign, name, qth, position, added_at, spoke_at, qrt_at, hand_at FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll() : [];
    $meBase = $user ? base_callsign($user['callsign']) : null;
    $current = $occ['current_participant_id'] !== null ? (int)$occ['current_participant_id'] : null;

    // Avstand og azimut fra ringlederen (eller ?from=) til hver deltaker, regnet på serveren som på ringsiden.
    $leaders = array_values(array_merge(array_filter([$ring['owner_callsign'] ?? null]), ring_leaders((int)$ring['id'])));
    $origin = distance_origin($ring, $user, $leaders);
    $dist = [];
    if ($origin['pos'] && $rows) {
        $originBase = $origin['callsign'] !== null ? base_callsign($origin['callsign']) : null;
        $others = array_values(array_filter(array_column($rows, 'callsign'), fn($cs) => base_callsign($cs) !== $originBase));
        try {
            // En avsluttet ring regnes fra posisjonene deltakerne hadde da den ble avsluttet (se inc/propagasjon.php).
            $frozen = null;
            $originPos = $origin['pos'];
            if ($ended) {
                require_once __DIR__ . '/../inc/propagasjon.php';
                snapshot_freeze($ring, $occ);
                $frozen = [];
                foreach (snapshot_participants($sid) as $sp) {
                    $frozen[$sp['callsign']] = $sp['pos'];
                    if ($originBase !== null && base_callsign($sp['callsign']) === $originBase && $sp['pos']) {
                        $originPos = $sp['pos'];
                    }
                }
            }
            $dist = $others ? distances_from_position($originPos, $others, $frozen) : [];
        } catch (Throwable $e) {
            error_log('RingQSO API: avstand: ' . $e->getMessage());
        }
    }

    $participants = [];
    $currentJson = null;
    foreach ($rows as $p) {
        $self = $meBase !== null && base_callsign($p['callsign']) === $meBase;
        $row = [
            'id' => (int)$p['id'],
            'callsign' => $p['callsign'],
            'name' => $p['name'],
            'qth' => $p['qth'],
            'position' => (int)$p['position'],
            'qrt' => $p['qrt_at'] !== null,
            'status' => $p['qrt_at'] !== null ? 'qrt' : 'qrv',
            // null når posisjonen til deltakeren (eller den det regnes fra) er ukjent, og for den det regnes fra selv.
            'distance_km' => $dist[$p['callsign']]['km'] ?? null,
            'azimuth_deg' => $dist[$p['callsign']]['az'] ?? null,
            'added_at' => iso_utc($p['added_at']),
            'spoke_at' => iso_utc($p['spoke_at']),
            'qrt_at' => iso_utc($p['qrt_at']),
        ];
        // Ropert vises bare for ringlederen og deltakeren selv, som på ringsiden.
        if (!$ended && ($leader || $self)) {
            $row['hand'] = $p['hand_at'] !== null;
        }
        if ($self) {
            $row['is_you'] = true;
        }
        $participants[] = $row;
        if ((int)$p['id'] === $current) {
            $currentJson = ['id' => (int)$p['id'], 'callsign' => $p['callsign'], 'name' => $p['name'], 'qth' => $p['qth']];
        }
    }

    $viewers = (int)q('SELECT COUNT(*) FROM ring_viewers WHERE ring_id = ? AND date = ? AND seen_at >= UTC_TIMESTAMP() - INTERVAL 45 SECOND', [$ring['id'], $occ['date']])->fetchColumn();
    $out = [
        'ring' => ring_json($ring, $user),
        'date' => $occ['date'],
        'start_time' => hm($occ['start_time']),
        'start' => iso_start($occ['date'], $occ['start_time']),
        'status' => API_STATUS[$occ['status']],
        'status_label' => STATUS_LABEL[$occ['status']],
        'started_at' => iso_utc($occ['started_at'] ?? null),
        'ended_at' => iso_utc($occ['ended_at'] ?? null),
        'message' => $ended ? '' : (string)($occ['message'] ?? ''),
        // Frekvensen denne dagen. ring.freq_mhz er den faste; freq_moved er true når ringlederen har flyttet ringen.
        'freq_mhz' => occurrence_freq($ring, $occ),
        'freq_moved' => freq_moved($ring, $occ),
        'band' => adif_band(occurrence_freq($ring, $occ)) ?: null,
        'current' => $currentJson,
        'viewers' => $viewers,
        'participants' => $participants,
        // Hvor distance_km og azimuth_deg er regnet fra. locator/lat/lon er midten av 6-tegns-ruta (ca. 5 x 5 km).
        'distance_from' => origin_json($origin),
        'url' => site_link('ring.php?id=' . (int)$ring['id'] . '&dato=' . $occ['date']),
    ];
    if ($user) {
        $you = ['callsign' => $user['callsign'], 'can_lead' => $leader, 'can_start_now' => $occ['status'] === 'aktiv' || can_start_now($occ)];
        // Egne rapporter er private: bare eieren av nøkkelen ser sine.
        $reports = [];
        if ($sid) {
            foreach (q('SELECT r.participant_id, r.rst_sent, r.rst_rcvd FROM reports r JOIN participants p ON p.id = r.participant_id WHERE p.session_id = ? AND r.owner_key = ?', [$sid, 'u:' . $user['id']]) as $r) {
                $reports[(string)$r['participant_id']] = ['sent' => $r['rst_sent'], 'rcvd' => $r['rst_rcvd']];
            }
        }
        $you['reports'] = (object)$reports;
        $out['you'] = $you;
    }
    return $out;
}

/** Feltene i forespørselen: JSON-body eller vanlig skjema. */
function api_input(): array
{
    $type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($type, 'application/json')) {
        $raw = (string)file_get_contents('php://input');
        if (trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            api_fail('Body er ikke gyldig JSON.');
        }
        return $data;
    }
    return $_POST;
}

/** Datoen i stien: YYYY-MM-DD, today (i dag) eller next (neste gang ringen holdes, ellers siste gang den ble holdt). */
function resolve_date(array $ring, string $d): ?string
{
    if ($d === 'today') {
        return today_local();
    }
    if ($d === 'next') {
        return next_date($ring) ?? (q('SELECT MAX(date) FROM ring_sessions WHERE ring_id = ?', [$ring['id']])->fetchColumn() ?: null);
    }
    return valid_ymd($d) ? $d : null;
}

/** Deltakeren handlingen gjelder: participant (id) eller callsign. Kallesignal finnes også uten /P o.l. hvis det er entydig. */
function resolve_participant(array $occ, array $in): ?int
{
    if (isset($in['participant']) && $in['participant'] !== '') {
        return (int)$in['participant'];
    }
    $cs = normalize_callsign((string)($in['callsign'] ?? ''));
    if ($cs === '' || !$occ['id']) {
        return null;
    }
    $rows = q('SELECT id, callsign FROM participants WHERE session_id = ?', [$occ['id']])->fetchAll();
    foreach ($rows as $r) {
        if ($r['callsign'] === $cs) {
            return (int)$r['id'];
        }
    }
    $base = array_values(array_filter($rows, fn($r) => base_callsign($r['callsign']) === base_callsign($cs)));
    if (count($base) > 1) {
        api_fail("Flere deltakere passer med $cs. Bruk participant (id) i stedet.", 409, 'ambiguous_callsign');
    }
    return $base ? (int)$base[0]['id'] : -1; // -1 gir «Fant ikke deltakeren»
}

function require_get(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        header('Allow: GET');
        api_fail('Bruk GET her.', 405);
    }
}

// ---------- Ruting ----------

$path = (string)($_SERVER['PATH_INFO'] ?? '');
if ($path === '' || $path === '/') {
    $path = (string)($_GET['path'] ?? '');
}
$parts = array_values(array_filter(explode('/', trim($path, '/')), fn($s) => $s !== ''));
$method = $_SERVER['REQUEST_METHOD'];

// GET /  → om API-et
if (!$parts) {
    require_get();
    api_out([
        'name' => 'RingQSO.no API',
        'version' => API_VERSION,
        'docs' => site_link('manual.php#api'),
        'time' => gmdate('Y-m-d\TH:i:s\Z'),
        'timezone' => local_tz()->getName(),
        'authenticated' => $user !== null,
    ]);
}

switch ($parts[0]) {
    case 'me':
        // GET /me → brukeren som eier nøkkelen
        require_get();
        if (!$user) api_fail('Send en API-nøkkel for å bruke dette.', 401);
        $lead = [];
        foreach (q('SELECT r.*, u.callsign AS owner_callsign FROM rings r LEFT JOIN users u ON u.id = r.owner_id WHERE r.deleted_at IS NULL ORDER BY r.name')->fetchAll() as $r) {
            if (can_lead($r, $user)) {
                $lead[] = (int)$r['id'];
            }
        }
        api_out(['callsign' => $user['callsign'], 'name' => $user['name'], 'is_admin' => is_admin($user), 'can_lead_rings' => $lead]);

    case 'rings':
        $ring = isset($parts[1]) ? (ctype_digit($parts[1]) ? find_ring((int)$parts[1]) : null) : null;
        if (count($parts) === 1) {
            // GET /rings[?mine=1][&all=1] → ringene. Uten all=1 bare ringer som holdes igjen.
            require_get();
            $mine = !empty($_GET['mine']);
            if ($mine && !$user) api_fail('mine=1 krever API-nøkkel.', 401);
            $list = [];
            foreach (q('SELECT r.*, u.callsign AS owner_callsign FROM rings r LEFT JOIN users u ON u.id = r.owner_id WHERE r.deleted_at IS NULL ORDER BY r.name')->fetchAll() as $r) {
                if ($mine && !can_lead($r, $user)) continue;
                if (empty($_GET['all']) && !ring_running($r) && !$mine) continue;
                $list[] = ring_json($r, $user);
            }
            api_out(['rings' => $list]);
        }
        if (!$ring) api_fail('Fant ikke ringen.', 404);
        if (count($parts) === 2) {
            // GET /rings/{id}
            require_get();
            api_out(ring_json($ring, $user));
        }
        if (count($parts) === 3 && $parts[2] === 'sessions') {
            // GET /rings/{id}/sessions?from=&to= → gjennomføringene av én ring
            require_get();
            [$from, $to] = api_range(today_local(), 56);
            $items = [];
            foreach (occurrences_range($from, $to) as $day) {
                foreach ($day as $row) {
                    if ((int)$row['id'] === (int)$ring['id']) $items[] = occurrence_json($row, $user);
                }
            }
            api_out(['from' => $from, 'to' => $to, 'sessions' => $items]);
        }
        $date = resolve_date($ring, $parts[2]);
        $occ = $date ? occurrence($ring, $date) : null;
        if (!$occ) api_fail($ring['name'] . ' holdes ikke denne dagen.', 404);
        if (count($parts) === 3) {
            // GET /rings/{id}/{dato}
            require_get();
            api_out(session_json($ring, $occ, $user));
        }
        if (count($parts) === 4) {
            // POST /rings/{id}/{dato}/{handling}
            if ($method !== 'POST') {
                header('Allow: POST');
                api_fail('Bruk POST for handlinger.', 405);
            }
            if (!$user) api_fail('Handlinger krever en API-nøkkel fra Min side.', 401);
            $action = $parts[3];
            if (!in_array($action, RING_ACTIONS, true)) api_fail("Ukjent handling «{$action}».", 404, 'unknown_action');
            $in = api_input();
            if ($action !== 'add' && $action !== 'next' && (isset($in['participant']) || isset($in['callsign']))) {
                $in['pid'] = resolve_participant($occ, $in);
            }
            // «Inn/ut» heter qrt i skjemaet på ringsiden; i API-et kan det også sendes som checkout.
            if ($action === 'add' && isset($in['checkout'])) {
                $in['qrt'] = $in['checkout'];
            }
            if (in_array($action, ['qrt', 'hand'], true) && isset($in['on'])) {
                $in['on'] = filter_var($in['on'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            } else {
                unset($in['on']);
            }
            if ($action === 'add' && isset($in['qrt'])) {
                $in['qrt'] = filter_var($in['qrt'], FILTER_VALIDATE_BOOLEAN);
            }
            // lookup: true fyller inn navn og QTH som mangler, med samme oppslag som ringsiden (egne felt, QRZ.com eller Nkom).
            if ($action === 'add' && filter_var($in['lookup'] ?? false, FILTER_VALIDATE_BOOLEAN)
                && (trim((string)($in['name'] ?? '')) === '' || trim((string)($in['qth'] ?? '')) === '')) {
                $cs = normalize_callsign((string)($in['callsign'] ?? ''));
                if (valid_callsign($cs)) {
                    try {
                        $hit = lookup_callsign((int)$user['id'], $cs);
                        foreach (['name', 'qth'] as $f) {
                            if (trim((string)($in[$f] ?? '')) === '' && !empty($hit['found'])) $in[$f] = (string)($hit[$f] ?? '');
                        }
                    } catch (RuntimeException $e) {
                        // Deltakeren legges til uten navn/QTH heller enn at innsjekkingen feiler.
                    }
                }
            }
            try {
                $occ = ring_action($ring, $occ, $user, $action, $in) ?? $occ;
            } catch (RingActionError $e) {
                api_fail($e->getMessage(), $e->getCode() ?: 400);
            }
            $added = $occ['added_participant_id'] ?? null;
            $out = ['ok' => true, 'action' => $action];
            if ($added !== null) {
                $out['participant_id'] = (int)$added;
            }
            api_out($out + ['session' => session_json($ring, $occ, $user)]);
        }
        api_fail('Ukjent adresse.', 404);

    case 'lookup':
        // GET /lookup/{kallesignal} eller /lookup?callsign= → navn og QTH, som når en ringleder skriver kallesignalet på ringsiden
        require_get();
        if (!$user) api_fail('Oppslag krever en API-nøkkel.', 401);
        // Kallesignal med skråstrek (LA1ABC/P) kan stå rett i stien eller i ?callsign=.
        $cs = normalize_callsign((string)($_GET['callsign'] ?? implode('/', array_slice($parts, 1))));
        if (!valid_callsign($cs)) api_fail('Ugyldig kallesignal.');
        try {
            $hit = lookup_callsign((int)$user['id'], $cs);
        } catch (RuntimeException $e) {
            api_fail($e->getMessage(), 502, 'lookup_failed');
        }
        api_out(['callsign' => $cs, 'found' => !empty($hit['found']), 'name' => (string)($hit['name'] ?? ''), 'qth' => (string)($hit['qth'] ?? ''), 'source' => $hit['source'] ?? null]);

    case 'sessions':
        // GET /sessions?from=&to=&status= → alle gjennomføringer i perioden (kalenderen)
        require_get();
        $status = (string)($_GET['status'] ?? '');
        $code = $status === '' ? null : (array_flip(API_STATUS)[$status] ?? api_fail('status må være planned, active eller ended.'));
        [$from, $to] = api_range(today_local(), 13);
        $items = [];
        foreach (occurrences_range($from, $to) as $day) {
            foreach ($day as $row) {
                if ($code === null || $row['status'] === $code) $items[] = occurrence_json($row, $user);
            }
        }
        api_out(['from' => $from, 'to' => $to, 'sessions' => $items]);

    case 'today':
        // GET /today → dagens ringer i norsk tid, sortert på klokkeslett (navn, tid, frekvens, modus, status)
        require_get();
        $today = today_local();
        api_out(['date' => $today, 'sessions' => array_map(fn($row) => occurrence_json($row, $user), occurrences_on($today))]);

    case 'active':
        // GET /active → ringene som pågår nå, med deltakere
        require_get();
        $items = [];
        foreach (q("SELECT s.ring_id, s.date FROM ring_sessions s WHERE s.status = 'aktiv' ORDER BY s.date, s.start_time")->fetchAll() as $s) {
            $ring = find_ring((int)$s['ring_id']);
            if ($ring) {
                $items[] = session_json($ring, find_session((int)$ring['id'], $s['date']), $user);
            }
        }
        api_out(['sessions' => $items]);
}
api_fail('Ukjent adresse.', 404);

/** from og to fra spørringen (YYYY-MM-DD), med standard fra i dag og $days dager fram. */
function api_range(string $defaultFrom, int $days): array
{
    $from = (string)($_GET['from'] ?? $defaultFrom);
    if (!valid_ymd($from)) api_fail('from må være en dato (YYYY-MM-DD).');
    $to = (string)($_GET['to'] ?? (new DateTimeImmutable($from))->modify("+$days days")->format('Y-m-d'));
    if (!valid_ymd($to)) api_fail('to må være en dato (YYYY-MM-DD).');
    if ($to < $from) api_fail('to kan ikke være før from.');
    if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > API_MAX_DAYS) api_fail('Perioden kan være høyst ' . API_MAX_DAYS . ' dager.');
    return [$from, $to];
}

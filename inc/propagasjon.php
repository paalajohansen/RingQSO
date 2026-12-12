<?php
// Øyeblikksbilde av «Utvid»-kolonnene for en avsluttet ring: avstand, azimut, 1 hopp, 2 hopp, MUF og QSO-sjanse.
// Mens ringen går, regnes alt live i nettleseren (assets/ring.js). Når den avsluttes, låses posisjonene og stasjonene
// til deltakerne, og svaret fra Radiovær for tidspunktet ringen ble avsluttet lagres per innlogget bruker.
// Se migrations/023_oyeblikksbilde.sql.
require_once __DIR__ . '/avstand.php';
require_once __DIR__ . '/stasjon.php';

const RADIOVAER_ANGLE_API = 'https://johansenutvikling.no/radiovaer/api/v1/angle.php';
/** Radiovær regner bare for tidspunkter innen 72 timer fra nå. Litt margin, så kallet ikke avvises. */
const SNAPSHOT_MAX_AGE_H = 71;
/** Høyst så mange kall til Radiovær i én forespørsel. */
const SNAPSHOT_FILL_LIMIT = 60;
const SNAPSHOT_FILL_PARALLEL = 6;

/** Tidspunktet prognosen gjelder for: når ringen ble avsluttet, i UTC som Radiovær vil ha det (2026-12-09T19:30Z). */
function snapshot_time(array $occ): ?string
{
    if (empty($occ['ended_at'])) {
        return null;
    }
    return (new DateTimeImmutable($occ['ended_at'], new DateTimeZone('UTC')))->format('Y-m-d\TH:i\Z');
}

/**
 * Radiovær regner QSO-sjansen (circuit reliability) bare fra nåværende halvtimessteg og framover, og godtar et tidspunkt
 * høyst ca. 25 minutter tilbake (prøvd 2026-12-12: 09:05 gikk, 09:01 ga «Prognosen gjelder bare fra nå» kl. 09:34).
 * Vinkler og MUF regnes også bakover. Innen SNAPSHOT_EXACT_MIN etter avslutningen spørres det for avslutningstiden,
 * innen SNAPSHOT_LATE_MIN for nå (nærmeste tidspunkt QSO-sjansen finnes for), og senere for avslutningstiden uten QSO-sjanse.
 */
const SNAPSHOT_EXACT_MIN = 20;
const SNAPSHOT_LATE_MIN = 90;

/** Tidspunktet som sendes til Radiovær, eller null for nå. Se SNAPSHOT_EXACT_MIN. */
function snapshot_query_time(array $occ): ?string
{
    $time = snapshot_time($occ);
    if ($time === null) {
        return null;
    }
    $age = time() - strtotime($occ['ended_at'] . ' UTC');
    if ($age > SNAPSHOT_EXACT_MIN * 60 && $age <= SNAPSHOT_LATE_MIN * 60) {
        return null;
    }
    return $time;
}

/** Om Radiovær svarte uten QSO-sjanse fordi tidspunktet var passert. */
function snapshot_link_too_old($link): bool
{
    return is_array($link) && !is_numeric($link['reliability'] ?? null) && str_contains((string)($link['reason'] ?? ''), 'bare fra nå');
}

/** Om QSO-sjansen fortsatt kan hentes for ringen (innen SNAPSHOT_LATE_MIN etter avslutningen). */
function snapshot_link_open(array $occ): bool
{
    return !empty($occ['ended_at']) && time() - strtotime($occ['ended_at'] . ' UTC') <= SNAPSHOT_LATE_MIN * 60;
}

/**
 * Om det lagrede svaret skal hentes (på nytt): det mangler, eller QSO-sjansen mangler fordi Radiovær ikke regnet
 * for tidspunktet, og den kan fortsatt hentes.
 */
function snapshot_needs_data(?array $data, array $occ): bool
{
    if ($data === null) {
        return true;
    }
    return snapshot_link_too_old($data['link'] ?? null) && snapshot_link_open($occ);
}

/** Om Radiovær fortsatt kan regne for tidspunktet ringen ble avsluttet. */
function snapshot_can_compute(array $occ): bool
{
    return !empty($occ['ended_at'])
        && strtotime($occ['ended_at'] . ' UTC') > time() - SNAPSHOT_MAX_AGE_H * 3600;
}

/** Båndet og Radiovær-modusen for QSO-sjansen, eller null når QSO-sjansen ikke regnes (ikke amatørbånd eller over 75 MHz). */
function snapshot_link(array $ring, array $occ): ?array
{
    $mhz = occurrence_freq($ring, $occ);
    $band = adif_band($mhz);
    return ($band !== '' && $mhz <= 75) ? ['band' => $band, 'mode' => station_api_mode($ring['mode'])] : null;
}

/** Stasjonen slik den lagres i participants.station og brukes i kallet: effekt, antenne (eller null), dBi, om den var lagret. */
function snapshot_station_json(array $st): array
{
    $custom = $st['antenna'] === 'tilpasset';
    return ['power' => (int)$st['power_w'], 'antenna' => $custom ? null : $st['antenna'], 'gain' => (float)($st['dbi'] ?? 2.0),
        'smeter' => $st['smeter'] ?? null, 'saved' => (bool)$st['saved']];
}

/**
 * Låser posisjonen og stasjonen til hver deltaker slik de er når ringen avsluttes. Gjør ingenting hvis det allerede er gjort.
 * Kalles når ringen avsluttes, og ellers første gang en avsluttet ring vises (f.eks. etter automatisk avslutning).
 */
function snapshot_freeze(array $ring, array $occ): void
{
    $sid = (int)($occ['id'] ?? 0);
    if (!$sid || $occ['status'] !== 'avsluttet') {
        return;
    }
    if (q('SELECT frozen_at FROM ring_sessions WHERE id = ?', [$sid])->fetchColumn()) {
        return;
    }
    $rows = q('SELECT id, callsign FROM participants WHERE session_id = ?', [$sid])->fetchAll();
    $calls = array_values(array_unique(array_column($rows, 'callsign')));
    $pos = [];
    if ($calls) {
        // Postnumre slås opp hos Geonorge noen få om gangen, så prøv et par ganger til alle er funnet eller ingenting skjer.
        $prev = -1;
        for ($i = 0; $i < 4; $i++) {
            $pos = callsign_positions($calls);
            $n = count(array_filter($pos));
            if ($n === count($calls) || $n <= $prev) {
                break;
            }
            $prev = $n;
            forget_missing_positions($calls, $pos);
        }
    }
    // Stasjonene til deltakerne som er brukere her, på båndet til ringen.
    $link = snapshot_link($ring, $occ);
    $stations = [];
    if ($link && $calls) {
        $bases = array_values(array_unique(array_map('base_callsign', $calls)));
        $ids = q('SELECT callsign, id FROM users WHERE callsign IN (' . implode(',', array_fill(0, count($bases), '?')) . ')', $bases)->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($ids as $cs => $uid) {
            $stations[base_callsign($cs)] = json_encode(snapshot_station_json(station_for((int)$uid, $link['band'])));
        }
    }
    foreach ($rows as $p) {
        $pp = $pos[$p['callsign']] ?? null;
        q('UPDATE participants SET pos_lat = ?, pos_lon = ?, station = ? WHERE id = ?', [
            $pp ? round($pp[0], 5) : null, $pp ? round($pp[1], 5) : null,
            $stations[base_callsign($p['callsign'])] ?? null, $p['id'],
        ]);
    }
    q('DELETE FROM session_propagation WHERE session_id = ?', [$sid]);
    q('UPDATE ring_sessions SET frozen_at = ? WHERE id = ? AND frozen_at IS NULL', [now_utc(), $sid]);
}

/** Glemmer posisjoner som ikke ble funnet, så callsign_positions() prøver dem på nytt. */
function forget_missing_positions(array $calls, array $pos): void
{
    foreach ($calls as $cs) {
        if (empty($pos[$cs])) {
            unset($_SESSION['positions'][$cs]);
        }
    }
}

/** Låser opp igjen når ringen åpnes på nytt. Øyeblikksbildet tas på nytt når den avsluttes. */
function snapshot_unfreeze(int $sid): void
{
    q('UPDATE ring_sessions SET frozen_at = NULL WHERE id = ?', [$sid]);
    q('UPDATE participants SET pos_lat = NULL, pos_lon = NULL, station = NULL WHERE session_id = ?', [$sid]);
    q('DELETE FROM session_propagation WHERE session_id = ?', [$sid]);
}

/** Deltakerne i en låst ring med posisjon [lat, lon] og stasjon slik de var da ringen ble avsluttet. */
function snapshot_participants(int $sid): array
{
    $out = [];
    foreach (q('SELECT id, callsign, pos_lat, pos_lon, station FROM participants WHERE session_id = ? ORDER BY position, id', [$sid]) as $p) {
        $out[(int)$p['id']] = [
            'id' => (int)$p['id'],
            'callsign' => $p['callsign'],
            'pos' => $p['pos_lat'] !== null ? [(float)$p['pos_lat'], (float)$p['pos_lon']] : null,
            'station' => $p['station'] !== null ? json_decode($p['station'], true) : null,
        ];
    }
    return $out;
}

/**
 * Hvor brukeren regnes fra i en låst ring, og med hvilken stasjon: var brukeren med i ringen, posisjonen og stasjonen
 * brukeren hadde da. Ellers posisjonen og stasjonen brukeren har nå (og den lagres sammen med avstanden første gang).
 */
function snapshot_viewer_origin(array $ring, array $occ, array $user, array $parts): array
{
    $me = base_callsign($user['callsign']);
    foreach ($parts as $p) {
        if (base_callsign($p['callsign']) === $me) {
            return ['pos' => $p['pos'], 'station' => $p['station'], 'pid' => $p['id']];
        }
    }
    $pos = callsign_positions([$user['callsign']])[$user['callsign']] ?? null;
    $link = snapshot_link($ring, $occ);
    return ['pos' => $pos, 'station' => $link ? snapshot_station_json(station_for((int)$user['id'], $link['band'])) : null, 'pid' => null];
}

/**
 * Det brukeren ser i «Utvid» for en låst ring: [deltaker-id => ['km', 'az', 'data']], der data er det lagrede svaret
 * fra Radiovær (eller null). Avstand og azimut regnes og lagres første gang brukeren ser ringen.
 */
function snapshot_for_user(array $ring, array $occ, array $user): array
{
    $sid = (int)$occ['id'];
    $uid = (int)$user['id'];
    $rows = q('SELECT participant_id, km, az, data FROM session_propagation WHERE session_id = ? AND user_id = ?', [$sid, $uid])->fetchAll();
    $parts = snapshot_participants($sid);
    $origin = null;
    $have = array_flip(array_map('intval', array_column($rows, 'participant_id')));
    $new = false;
    foreach ($parts as $p) {
        if (isset($have[$p['id']])) {
            continue;
        }
        $origin ??= snapshot_viewer_origin($ring, $occ, $user, $parts);
        if ($origin['pid'] === $p['id']) {
            continue; // ikke til seg selv
        }
        $d = ($origin['pos'] && $p['pos']) ? ['km' => (int)round(distance_km($origin['pos'], $p['pos'])), 'az' => bearing_deg($origin['pos'], $p['pos'])] : null;
        q('INSERT IGNORE INTO session_propagation (participant_id, user_id, session_id, km, az, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$p['id'], $uid, $sid, $d['km'] ?? null, $d['az'] ?? null, now_utc()]);
        $new = true;
    }
    if ($new) {
        $rows = q('SELECT participant_id, km, az, data FROM session_propagation WHERE session_id = ? AND user_id = ?', [$sid, $uid])->fetchAll();
    }
    $out = [];
    foreach ($rows as $r) {
        $out[(int)$r['participant_id']] = [
            'km' => $r['km'] !== null ? (int)$r['km'] : null,
            'az' => $r['az'] !== null ? (int)$r['az'] : null,
            'data' => $r['data'] !== null ? json_decode($r['data'], true) : null,
        ];
    }
    return $out;
}

/** Om noe av det brukeren ser, mangler svar fra Radiovær og fortsatt kan regnes ut. */
function snapshot_missing(array $occ, array $snap): bool
{
    if (!snapshot_can_compute($occ)) {
        return false;
    }
    foreach ($snap as $s) {
        if ($s['km'] !== null && $s['km'] >= 10 && snapshot_needs_data($s['data'], $occ)) {
            return true;
        }
    }
    return false;
}

/**
 * Henter det som mangler fra Radiovær for tidspunktet ringen ble avsluttet, for brukerne $userIds, og lagrer det.
 * Høyst $limit kall. Gir antallet som ble lagret.
 */
function snapshot_fill(array $ring, array $occ, array $userIds, int $limit = SNAPSHOT_FILL_LIMIT, ?float $deadline = null): int
{
    $sid = (int)$occ['id'];
    $time = snapshot_time($occ);
    if (!$userIds || !$time || !snapshot_can_compute($occ)) {
        return 0;
    }
    $queryTime = snapshot_query_time($occ);
    $mhz = occurrence_freq($ring, $occ);
    if (!($mhz > 0)) {
        return 0;
    }
    $link = snapshot_link($ring, $occ);
    $parts = snapshot_participants($sid);
    $jobs = [];
    foreach ($userIds as $uid) {
        $user = q('SELECT id, callsign FROM users WHERE id = ?', [$uid])->fetch();
        if (!$user) {
            continue;
        }
        $snap = snapshot_for_user($ring, $occ, $user);
        $origin = null;
        foreach ($snap as $pid => $s) {
            if ($s['km'] === null || $s['km'] < 10 || !isset($parts[$pid]) || !snapshot_needs_data($s['data'], $occ)) {
                continue;
            }
            $origin ??= snapshot_viewer_origin($ring, $occ, $user, $parts);
            if (!$origin['pos']) {
                break;
            }
            $q = ['lat' => round($origin['pos'][0], 2), 'lon' => round($origin['pos'][1], 2), 'km' => $s['km'], 'az' => $s['az'], 'mhz' => $mhz];
            if ($queryTime !== null) {
                $q['time'] = $queryTime;
            }
            // QSO-sjansen med stasjonene slik de var: egen stasjon, modusen til ringen og motstasjonens lagrede stasjon.
            if ($link && $origin['station']) {
                $st = $origin['station'];
                $q['link'] = 1;
                if ($link['mode']) $q['mode'] = $link['mode'];
                $q['power'] = $st['power'];
                if ($st['antenna'] !== null) $q['antenna'] = $st['antenna']; else $q['gain'] = $st['gain'];
                $q += station_smeter_params($st['smeter'] ?? null, $ring['mode']);
                $to = $parts[$pid]['station'];
                if ($to && !empty($to['saved'])) {
                    $q['to_power'] = $to['power'];
                    if ($to['antenna'] !== null) $q['to_antenna'] = $to['antenna']; else $q['to_gain'] = $to['gain'];
                    $q += station_smeter_params($to['smeter'] ?? null, $ring['mode'], 'to_');
                }
            }
            $jobs[] = ['pid' => $pid, 'uid' => (int)$uid, 'url' => RADIOVAER_ANGLE_API . '?' . http_build_query($q), 'had' => $s['data'] !== null];
            if (count($jobs) >= $limit) {
                break 2;
            }
        }
    }
    $saved = 0;
    $results = radiovaer_fetch_many(array_column($jobs, 'url'), $deadline);
    // Avviste Radiovær tidspunktet for QSO-sjansen («bare fra nå»), spørres det en gang til for nå.
    $late = [];
    foreach ($results as $i => $j) {
        if ($queryTime !== null && is_array($j) && snapshot_link_too_old($j['link'] ?? null) && snapshot_link_open($occ)) {
            $late[$i] = preg_replace('/&time=[^&]*/', '', $jobs[$i]['url']);
        }
    }
    if ($late) {
        foreach (array_combine(array_keys($late), radiovaer_fetch_many(array_values($late), $deadline)) as $i => $j) {
            if (is_array($j) && isset($j['modes'])) {
                $results[$i] = $j;
            }
        }
    }
    foreach ($results as $i => $j) {
        if (!is_array($j)) {
            continue; // ingen kontakt: prøves igjen senere
        }
        $keep = isset($j['modes']) && is_array($j['modes'])
            ? ['modes' => $j['modes'], 'best' => $j['best'] ?? null, 'link' => $j['link'] ?? null]
            : ['error' => (string)($j['error'] ?? 'Fikk ikke svar fra Radiovær')];
        // Et svar uten QSO-sjanse skal ikke erstatte et lagret svar (bare fylle et tomt).
        $retry = $jobs[$i]['had'];
        if ($retry && snapshot_link_too_old($keep['link'] ?? null)) {
            continue;
        }
        q('UPDATE session_propagation SET data = ?, computed_at = ? WHERE participant_id = ? AND user_id = ?' . ($retry ? '' : ' AND data IS NULL'),
            [json_encode($keep, JSON_UNESCAPED_UNICODE), now_utc(), $jobs[$i]['pid'], $jobs[$i]['uid']]);
        $saved++;
    }
    return $saved;
}

/**
 * Henter flere adresser fra Radiovær, noen samtidig. Gir det dekodede svaret per adresse, eller null ved feil.
 * Med $deadline (microtime(true)) startes ingen nye kall etter det tidspunktet, og de som går, avbrytes da.
 */
function radiovaer_fetch_many(array $urls, ?float $deadline = null): array
{
    $out = array_fill(0, count($urls), null);
    if (!$urls) {
        return $out;
    }
    $agent = 'RingQSO.no';
    if (!function_exists('curl_multi_init')) {
        foreach ($urls as $i => $u) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                break;
            }
            $body = @file_get_contents($u, false, stream_context_create(['http' => ['timeout' => 10, 'user_agent' => $agent, 'ignore_errors' => true]]));
            $out[$i] = $body !== false ? json_decode($body, true) : null;
        }
        return $out;
    }
    $mh = curl_multi_init();
    $queue = array_keys($urls);
    $active = [];
    $add = function () use (&$queue, &$active, $urls, $mh, $agent, $deadline) {
        while (count($active) < SNAPSHOT_FILL_PARALLEL && $queue) {
            $left = $deadline === null ? 12000 : (int)(($deadline - microtime(true)) * 1000);
            if ($left < 500) {
                $queue = [];
                break;
            }
            $i = array_shift($queue);
            $ch = curl_init($urls[$i]);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT_MS => min(12000, $left), CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => $agent]);
            curl_multi_add_handle($mh, $ch);
            $active[(int)$ch] = [$i, $ch];
        }
    };
    $add();
    do {
        curl_multi_exec($mh, $running);
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            [$i] = $active[(int)$ch];
            $body = curl_multi_getcontent($ch);
            $out[$i] = ($info['result'] === CURLE_OK && $body) ? json_decode($body, true) : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($active[(int)$ch]);
            $add();
            $running = true;
        }
        if ($active) {
            curl_multi_select($mh, 1.0);
        }
    } while ($active);
    curl_multi_close($mh);
    return $out;
}

/** Så mange sekunder kan ringlederen måtte vente på «Avslutt ringen» mens prognosen hentes. */
const SNAPSHOT_INLINE_S = 8;

/**
 * Når ringen avsluttes: lås posisjonene, og hent prognosen med QSO-sjansen for deltakerne som er brukere her med en gang.
 * Det må skje straks: Radiovær regner ikke QSO-sjanse for tidspunkter som har passert (se SNAPSHOT_EXACT_MIN).
 * Det hentes før svaret (høyst SNAPSHOT_INLINE_S sekunder), fordi arbeid etter svaret (fastcgi_finish_request) ikke er
 * til å stole på hos webhotellet. Det som ikke rekkes, hentes etter svaret med PHP-FPM/LiteSpeed, og ellers når hver
 * bruker åpner ringen.
 */
function snapshot_on_end(array $ring, array $occ): void
{
    snapshot_freeze($ring, $occ);
    $run = function (?float $deadline) use ($ring, $occ): bool {
        try {
            $calls = array_values(array_unique(array_map('base_callsign', q('SELECT callsign FROM participants WHERE session_id = ?', [$occ['id']])->fetchAll(PDO::FETCH_COLUMN))));
            if (!$calls) {
                return true;
            }
            $ids = array_map('intval', q('SELECT id FROM users WHERE callsign IN (' . implode(',', array_fill(0, count($calls), '?')) . ')', $calls)->fetchAll(PDO::FETCH_COLUMN));
            $occ = find_session((int)$ring['id'], $occ['date']) ?: $occ;
            for ($i = 0; $i < 8 && ($deadline === null || microtime(true) < $deadline - 0.5)
                && snapshot_fill($ring, $occ, $ids, SNAPSHOT_FILL_LIMIT, $deadline) > 0; $i++) {
            }
            return $deadline === null || microtime(true) < $deadline - 0.5;
        } catch (Throwable $e) {
            error_log('RingQSO: øyeblikksbilde: ' . $e->getMessage());
            return true;
        }
    };
    $done = $run(microtime(true) + SNAPSHOT_INLINE_S);
    if ($done || (!function_exists('fastcgi_finish_request') && !function_exists('litespeed_finish_request'))) {
        return;
    }
    register_shutdown_function(function () use ($run) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        function_exists('fastcgi_finish_request') ? fastcgi_finish_request() : litespeed_finish_request();
        ignore_user_abort(true);
        @set_time_limit(180);
        $run(null);
    });
}

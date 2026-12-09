<?php
// Sender rapportene brukerne gir (Sendt) til Radiovær, som bruker dem som en korreksjon i prognosen akkurat nå.
// Dokumentasjon: paalajohansen/Radiovaer docs/ringqso-rapporter.md. Nøkkelen står i config.php (radiovaer_report_token).
require_once __DIR__ . '/avstand.php';
require_once __DIR__ . '/stasjon.php';

const RADIOVAER_REPORT_URL = 'https://johansenutvikling.no/radiovaer/api/v1/report.php';

/** Om sendingen er slått på: krever nøkkel i config.php. */
function radiovaer_report_enabled(): bool
{
    global $CONFIG;
    return trim((string)($CONFIG['radiovaer_report_token'] ?? '')) !== '';
}

/**
 * Lager rapporten slik Radiovær vil ha den, eller null når den ikke kan sendes
 * (ingen rapport, frekvensen er ikke på et HF-bånd 160–6 m, eller posisjonen til en av stasjonene mangler).
 * $sent er rapporten brukeren ga motstasjonen, altså det brukeren leste av på S-meteret.
 */
function radiovaer_report_payload(array $ring, array $occ, array $user, array $participant, string $sent): ?array
{
    $sent = trim($sent);
    if ($sent === '') {
        return null;
    }
    $mhz = occurrence_freq($ring, $occ);
    $band = adif_band($mhz);
    if ($band === '' || $mhz < 1.8 || $mhz > 54) {
        return null;
    }
    $me = $user['callsign'];
    $other = $participant['callsign'];
    if (base_callsign($me) === base_callsign($other)) {
        return null;
    }
    $pos = callsign_positions([$me, $other]);
    if (empty($pos[$me]) || empty($pos[$other])) {
        return null;
    }
    $r = [
        'id' => 'p' . (int)$participant['id'] . 'u' . (int)$user['id'],
        // Posisjonen er gridlokatoren fra Min side, ellers postnummeret i Nkom-lista (som avstanden i deltakerlisten).
        'loc' => position_locator($pos[$me]),
        'to_loc' => position_locator($pos[$other]),
        'report' => $sent,
        'mhz' => round($mhz, 4),
        'time' => gmdate('Y-m-d\TH:i:s\Z'),
        'call' => $me,
        'to_call' => $other,
    ];
    if ($mode = station_api_mode((string)$ring['mode'])) {
        $r['mode'] = $mode;
    }

    // Egen stasjon på båndet (effekt, antenne og støygulv) og motstasjonens, når de er lagret i «Din stasjon».
    foreach (radiovaer_report_stations([$me, $other], $band) as $cs => $s) {
        $p = $cs === base_callsign($me) ? '' : 'to_';
        $r[$p . 'power'] = $s['power'];
        if ($s['antenna'] !== null) {
            $r[$p . 'antenna'] = $s['antenna'];
        } elseif ($s['gain'] !== null) {
            $r[$p . 'gain'] = $s['gain'];
        }
        if ($p === '' && $s['smeter'] !== null) {
            $r['noise'] = 'S' . $s['smeter'];
        }
    }
    return $r;
}

/**
 * Lagrede stasjoner på båndet: [base-kallesignal => ['power', 'antenna', 'gain', 'smeter']].
 * Leser støygulvet (smeter) bare når kolonnen finnes, så dette virker også før den migreringen har kjørt.
 */
function radiovaer_report_stations(array $callsigns, string $band): array
{
    $bases = array_values(array_unique(array_map('base_callsign', $callsigns)));
    $in = implode(',', array_fill(0, count($bases), '?'));
    $out = [];
    foreach (q("SELECT u.callsign, s.* FROM user_stations s JOIN users u ON u.id = s.user_id WHERE s.band = ? AND u.callsign IN ($in)",
        array_merge([$band], $bases)) as $row) {
        $custom = $row['antenna'] === 'tilpasset';
        $out[base_callsign($row['callsign'])] = [
            'power' => (int)$row['power_w'],
            'antenna' => $custom ? null : $row['antenna'],
            'gain' => $custom && $row['gain_dbi'] !== null ? (float)$row['gain_dbi'] : null,
            'smeter' => isset($row['smeter']) ? (int)$row['smeter'] : null,
        ];
    }
    return $out;
}

/**
 * Sender rapporten til Radiovær etter at svaret til nettleseren er ferdig, så brukeren aldri venter på Radiovær.
 * Feil logges og stopper ingenting.
 */
function radiovaer_report_send_later(array $report): void
{
    register_shutdown_function(function () use ($report) {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            radiovaer_report_post($report);
        } catch (Throwable $e) {
            error_log('RingQSO: rapport til Radiovær: ' . $e->getMessage());
        }
    });
}

/** POST til Radiovær. Gir HTTP-koden (0 hvis tilkoblingen feilet). */
function radiovaer_report_post(array $report): int
{
    global $CONFIG;
    $token = trim(explode(',', (string)($CONFIG['radiovaer_report_token'] ?? ''))[0]);
    $body = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headers = ['Content-Type: application/json', 'X-Radiovaer-Token: ' . $token];
    $agent = 'RingQSO.no';
    if (function_exists('curl_init')) {
        $ch = curl_init(RADIOVAER_REPORT_URL);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => $agent, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $body]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $resp = @file_get_contents(RADIOVAER_REPORT_URL, false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 5,
            'user_agent' => $agent, 'ignore_errors' => true]]));
        $code = preg_match('#^HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m) ? (int)$m[1] : 0;
    }
    if ($code < 200 || $code >= 300) {
        error_log('RingQSO: rapport til Radiovær ga ' . $code . ': ' . mb_substr((string)$resp, 0, 300));
    }
    return $code;
}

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
 * I Radiovær er loc/antenna/noise mottakeren (den som leste av S-meteret) og to_* senderen.
 * Sendt ($received = false): brukeren hørte motstasjonen, så brukeren er mottaker og motstasjonen sender.
 * Mottatt ($received = true): motstasjonen hørte brukeren, så motstasjonen er mottaker og brukeren sender.
 */
function radiovaer_report_payload(array $ring, array $occ, array $user, array $participant, string $sent, ?string &$why = null, bool $received = false): ?array
{
    $sent = trim($sent);
    if ($sent === '') {
        $why = 'tom rapport';
        return null;
    }
    $mhz = occurrence_freq($ring, $occ);
    $band = adif_band($mhz);
    if ($band === '' || $mhz < 1.8 || $mhz > 54) {
        $why = 'frekvensen ' . $mhz . ' MHz er ikke på 160–6 m';
        return null;
    }
    $me = $user['callsign'];
    $other = $participant['callsign'];
    if (base_callsign($me) === base_callsign($other)) {
        $why = 'rapport til seg selv';
        return null;
    }
    $pos = callsign_positions([$me, $other]);
    $missing = array_values(array_filter([$me, $other], fn($cs) => empty($pos[$cs])));
    if ($missing) {
        $why = 'ukjent posisjon for ' . implode(' og ', $missing) . ' (gridlokator på Min side eller postnummer i Nkom-lista mangler)';
        return null;
    }
    [$rx, $tx] = $received ? [$other, $me] : [$me, $other];
    $r = [
        'id' => 'p' . (int)$participant['id'] . 'u' . (int)$user['id'] . ($received ? 'r' : ''),
        // Posisjonen er gridlokatoren fra Min side, ellers postnummeret i Nkom-lista (som avstanden i deltakerlisten).
        'loc' => position_locator($pos[$rx]),
        'to_loc' => position_locator($pos[$tx]),
        // Skråstreker (5/8 → 58) og plusstegn på slutten (59+, 59++, 59+20+) tas bort, så Radiovær får 58, 59 og 59+20.
        // På SSB-ringer blir RST med tredje siffer (591, 592) til RS (59). Det lagrede endres ikke.
        'report' => radiovaer_report_text($sent, (string)$ring['mode']),
        'mhz' => round($mhz, 4),
        'time' => gmdate('Y-m-d\TH:i:s\Z'),
        'call' => $rx,
        'to_call' => $tx,
    ];
    if ($mode = station_api_mode((string)$ring['mode'])) {
        $r['mode'] = $mode;
    }

    // Stasjonene på båndet fra «Din stasjon», når de er lagret: mottakerens antenne, effekt og støygulv,
    // og senderens antenne og effekt (to_*).
    foreach (radiovaer_report_stations([$me, $other], $band) as $cs => $s) {
        $p = $cs === base_callsign($rx) ? '' : 'to_';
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
 * Rapporten slik den sendes til Radiovær: uten skråstreker og uten plusstegn på slutten, og et spenn blir det sterkeste.
 * På SSB-ringer har et tredje siffer (tone) ingen mening, så 591 og 592 blir 59 (Påls ønske).
 */
function radiovaer_report_text(string $rst, string $mode = ''): string
{
    $t = rtrim(preg_replace('#\s*/\s*#', '', $rst), '+ ');
    // Et spenn betyr at signalet varierer, og det sterkeste sendes: 59+10-20 → 59+20, 57-59 → 59, 55-59+5 → 59+5, 49-59 → 59.
    if (preg_match('/\d\s*[-–]\s*[+\d]/u', $t)) {
        $t = radiovaer_report_strongest($t);
    }
    if (strtoupper($mode) === 'SSB' && preg_match('/^([1-5][1-9])\d$/', $t, $m)) {
        $t = $m[1];
    }
    return $t !== '' ? $t : $rst;
}

/**
 * Den sterkeste delen av et spenn (59+10-20, 57-59, 55-59+5, 49-59), eller teksten uendret hvis en del ikke kan leses.
 * Et tall etter en del med pluss (eller med pluss foran) er dB over S9: 59+10-20 er 59+10 til 59+20.
 * Sammenligner S-verdien, så dB over S9, så lesbarheten (49-59 gir 59).
 */
function radiovaer_report_strongest(string $t): string
{
    $best = null;
    $bestKey = null;
    $plus = false;
    foreach (preg_split('/\s*[-–]\s*/u', $t) as $part) {
        $part = str_replace(' ', '', $part);
        if (preg_match('/^([1-5])([1-9])(\d?)(?:\+(\d{1,2}))?$/', $part, $m) && !($plus && strlen($part) <= 2 && !isset($m[4]))) {
            $key = [(int)$m[2], (int)($m[4] ?? 0), (int)$m[1]];
            $text = $m[1] . $m[2] . $m[3] . (isset($m[4]) ? '+' . $m[4] : '');
            $plus = $plus || isset($m[4]);
        } elseif (preg_match('/^\+?(\d{1,2})$/', $part, $m) && ($plus || $part[0] === '+')) {
            $key = [9, (int)$m[1], 5];
            $text = '59+' . $m[1];
            $plus = true;
        } else {
            return $t;
        }
        if ($bestKey === null || ($key <=> $bestKey) > 0) {
            [$best, $bestKey] = [$text, $key];
        }
    }
    return $best ?? $t;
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
            'antenna' => station_api_antenna($row['antenna']),
            'gain' => $custom ? ($row['gain_dbi'] !== null ? (float)$row['gain_dbi'] : null) : (STATION_ANTENNAS[$row['antenna']][1] ?? null),
            'smeter' => isset($row['smeter']) ? (int)$row['smeter'] : null,
        ];
    }
    return $out;
}

/**
 * Sender en ny eller rettet Sendt- eller Mottatt-rapport ($received) til Radiovær og gir status til nettleseren:
 * ['sendt' => bool, 'kode' => HTTP-kode (0 = ingen forbindelse), 'melding' => tekst]. Kaster aldri.
 * Hvert forsøk, også de som ikke sendes, skrives i data/radiovaer_rapporter.log og PHP-feilloggen.
 */
function radiovaer_report_handle(array $ring, array $occ, array $user, array $participant, string $sent, string|false $before, bool $received = false): array
{
    try {
        if (!radiovaer_report_enabled()) {
            $st = ['sendt' => false, 'kode' => 0, 'melding' => 'radiovaer_report_token mangler i config.php'];
        } elseif ($sent === $before) {
            $st = ['sendt' => false, 'kode' => 0, 'melding' => 'rapporten er ikke endret'];
        } elseif (!($r = radiovaer_report_payload($ring, $occ, $user, $participant, $sent, $why, $received))) {
            $st = ['sendt' => false, 'kode' => 0, 'melding' => (string)$why];
        } else {
            [$code, $resp, $url] = radiovaer_report_post($r);
            $st = ['sendt' => $code >= 200 && $code < 300, 'kode' => $code, 'melding' => mb_substr($resp, 0, 300), 'url' => $url];
        }
    } catch (Throwable $e) {
        $st = ['sendt' => false, 'kode' => 0, 'melding' => 'feil i RingQSO: ' . $e->getMessage()];
    }
    radiovaer_report_log(($received ? 'mottatt ' . $participant['callsign'] . ' hørte ' . $user['callsign'] : 'sendt ' . $user['callsign'] . ' hørte ' . $participant['callsign'])
        . ' "' . $sent . '": '
        . ($st['sendt'] ? 'sendt' : 'ikke sendt') . ' ' . $st['kode'] . ' ' . ($st['url'] ?? '') . ' ' . $st['melding']);
    return $st;
}

/** Skriver én linje i data/radiovaer_rapporter.log (stengt for nedlasting) og i PHP-feilloggen. Fila holdes liten. */
function radiovaer_report_log(string $line): void
{
    $line = gmdate('Y-m-d H:i:s') . ' UTC ' . preg_replace('/\s+/', ' ', $line);
    error_log('RingQSO: rapport til Radiovær: ' . $line);
    $file = __DIR__ . '/../data/radiovaer_rapporter.log';
    if (is_file($file) && filesize($file) > 200000) {
        $keep = array_slice(file($file) ?: [], -500);
        @file_put_contents($file, implode('', $keep), LOCK_EX);
    }
    @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * POST til Radiovær, uten å følge omdirigeringer (de ville gjort POST om til GET).
 * Gir [HTTP-kode (0 hvis tilkoblingen feilet), svaret eller feilmeldingen, adressen svaret kom fra].
 */
function radiovaer_report_post(array $report): array
{
    global $CONFIG;
    $token = trim(explode(',', (string)($CONFIG['radiovaer_report_token'] ?? ''))[0]);
    $body = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headers = ['Content-Type: application/json', 'X-Radiovaer-Token: ' . $token];
    $agent = 'RingQSO.no';
    if (function_exists('curl_init')) {
        $ch = curl_init(RADIOVAER_REPORT_URL);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => $agent,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $body]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $url = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $redirect = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $resp = $resp === false ? 'curl: ' . curl_error($ch) : (string)$resp;
        curl_close($ch);
    } else {
        $resp = @file_get_contents(RADIOVAER_REPORT_URL, false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 4,
            'user_agent' => $agent, 'ignore_errors' => true, 'follow_location' => 0]]));
        $hdr = $http_response_header ?? [];
        $code = preg_match('#^HTTP/\S+ (\d+)#', $hdr[0] ?? '', $m) ? (int)$m[1] : 0;
        $url = RADIOVAER_REPORT_URL;
        $redirect = '';
        foreach ($hdr as $h) {
            if (stripos($h, 'Location:') === 0) $redirect = trim(substr($h, 9));
        }
        $resp = $resp === false ? 'ingen forbindelse (' . (error_get_last()['message'] ?? '') . ')' : (string)$resp;
    }
    if ($redirect !== '') {
        $resp = 'omdirigert til ' . $redirect . ' ' . $resp;
    }
    return [$code, $resp, $url];
}

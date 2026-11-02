<?php
// Riktig tid til klokkene i toppen. Nettlesere kan ikke snakke NTP, så serveren spør en NTP-server (SNTP over UDP),
// husker avviket mellom sin egen klokke og NTP en stund, og svarer med korrigert tid. Nettleseren regner ut hvor mye
// dens egen klokke går feil, og viser tiden rettet for det. Får serveren ikke kontakt med NTP, brukes serverens klokke.
require __DIR__ . '/inc/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const NTP_REFRESH = 900;     // Spør NTP på nytt etter 15 minutter.
const NTP_RETRY = 300;       // Etter en feil: prøv igjen om 5 minutter.
const NTP_KEEP_GOOD = 21600; // Et godt avvik kan brukes i opptil 6 timer selv om nye forsøk feiler.

/** Spør én NTP-server. Gir avviket i sekunder (NTP minus serverens klokke), eller null ved feil. */
function sntp_offset(string $host, float $timeout = 1.5): ?float
{
    $sock = @stream_socket_client('udp://' . $host . ':123', $errno, $errstr, $timeout);
    if (!$sock) return null;
    stream_set_timeout($sock, (int)$timeout, (int)(fmod($timeout, 1) * 1e6));
    $t1 = microtime(true);
    if (@fwrite($sock, chr(0x1B) . str_repeat("\0", 47)) !== 48) { fclose($sock); return null; }
    $resp = @fread($sock, 48);
    $t4 = microtime(true);
    fclose($sock);
    if (!is_string($resp) || strlen($resp) < 48) return null;

    $li = ord($resp[0]) >> 6;
    $mode = ord($resp[0]) & 0x07;
    $stratum = ord($resp[1]);
    if ($li === 3 || $mode !== 4 || $stratum < 1 || $stratum > 15) return null;

    $ts = static function (string $b): float {
        $p = unpack('Nsec/Nfrac', $b);
        return $p['sec'] - 2208988800 + $p['frac'] / 4294967296;
    };
    $t2 = $ts(substr($resp, 32, 8)); // Mottatt hos NTP-serveren
    $t3 = $ts(substr($resp, 40, 8)); // Sendt fra NTP-serveren
    if ($t3 <= 0) return null;
    return (($t2 - $t1) + ($t3 - $t4)) / 2;
}

/** Avviket mot NTP, hentet fra en liten fil i temp-mappen så vi ikke spør NTP ved hvert sidebesøk. */
function ntp_offset(): ?float
{
    global $CONFIG;
    $host = (string)($CONFIG['ntp_server'] ?? 'no.pool.ntp.org');
    if ($host === '') return null;

    $file = sys_get_temp_dir() . '/ringqso-ntp-' . md5(__DIR__ . $host) . '.json';
    $now = microtime(true);
    $cache = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (!is_array($cache)) $cache = [];

    $good = isset($cache['offset'], $cache['good_at']) && $now - $cache['good_at'] < NTP_KEEP_GOOD;
    $due = $now - (float)($cache['tried_at'] ?? 0) >= ($good ? NTP_REFRESH : NTP_RETRY);
    if ($due) {
        // Merk forsøket først, så samtidige besøk ikke spør NTP alle sammen.
        $cache['tried_at'] = $now;
        @file_put_contents($file, json_encode($cache), LOCK_EX);
        $offset = sntp_offset($host);
        if ($offset !== null) {
            $cache['offset'] = $offset;
            $cache['good_at'] = $now;
            $good = true;
            @file_put_contents($file, json_encode($cache), LOCK_EX);
        }
    }
    return $good ? (float)$cache['offset'] : null;
}

$offset = ntp_offset();
echo json_encode([
    'now' => (int)round((microtime(true) + ($offset ?? 0)) * 1000), // millisekunder siden 1970, UTC
    'ntp' => $offset !== null,
    'tz' => local_tz()->getName(),
]);

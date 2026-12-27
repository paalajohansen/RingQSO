<?php
// Egen stasjon per bånd (effekt og antenne), til QSO-sjansen fra Radiovær. Se migrations/022_stasjon.sql.
require_once __DIR__ . '/adif.php';

/**
 * Standardantenner. Nøklene er antennetypene Radiovær-API-et kjenner (antenna=…), med forsterkningen Radiovær regner med.
 * 'tilpasset' betyr at brukeren skriver dBi selv (gain=…, −20 til 20 i API-et).
 * Antennene i STATION_LOCAL_ANTENNAS kjenner ikke Radiovær; for dem sendes forsterkningen som gain=… i stedet.
 */
const STATION_ANTENNAS = [
    'dipole' => ['Dipol / inverted V', 2.0],
    'endfed' => ['Endematet (EFHW)', 2.0],
    'windom' => ['Windom (OCF-dipol)', 2.0],
    'loop80' => ['Fullbølge loop', 3.0],
    'vertical' => ['Vertikal med radialer', 0.0],
    'short_vertical' => ['Kort vertikal', -4.0],
    'mobile' => ['Mobilantenne', -10.0],
    'indoor' => ['Innendørsantenne', -10.0],
    'hexbeam' => ['Hexbeam', 5.0],
    'yagi2' => ['Yagi, 2 element', 5.0],
    'yagi3' => ['Yagi, 3 element', 7.0],
    'yagi5' => ['Yagi, 5 element eller mer', 10.0],
];
// Nøkkelen loop80 beholdes fordi den kan være lagret i user_stations, selv om valget nå heter «Fullbølge loop».
const STATION_LOCAL_ANTENNAS = ['windom', 'loop80'];
const STATION_DEFAULT = ['power_w' => 100, 'antenna' => 'dipole', 'gain_dbi' => null, 'smeter' => null];
const STATION_MAX_W = 1500;

/** Stasjonen brukeren har lagret for båndet, ellers standardvalget. 'saved' sier om det er lagret. */
function station_for(int $userId, string $band): array
{
    $row = q('SELECT power_w, antenna, gain_dbi, smeter FROM user_stations WHERE user_id = ? AND band = ?', [$userId, $band])->fetch();
    $s = $row ? ['power_w' => (int)$row['power_w'], 'antenna' => $row['antenna'], 'gain_dbi' => $row['gain_dbi'] === null ? null : (float)$row['gain_dbi'],
        'smeter' => $row['smeter'] === null ? null : (int)$row['smeter']] : STATION_DEFAULT;
    $s['band'] = $band;
    $s['saved'] = (bool)$row;
    $s['dbi'] = station_dbi($s);
    $s['api_antenna'] = station_api_antenna($s['antenna']);
    return $s;
}

/** Antennetypen slik den sendes til Radiovær (antenna=…), eller null når forsterkningen må sendes som gain=… i stedet. */
function station_api_antenna(string $antenna): ?string
{
    return ($antenna === 'tilpasset' || in_array($antenna, STATION_LOCAL_ANTENNAS, true)) ? null : $antenna;
}

/** Forsterkningen i dBi: egen verdi for tilpasset antenne, ellers verdien til standardantennen. */
function station_dbi(array $s): ?float
{
    if ($s['antenna'] === 'tilpasset') {
        return $s['gain_dbi'];
    }
    return STATION_ANTENNAS[$s['antenna']][1] ?? null;
}

/** Lagrer effekt og antenne for båndet. Kaster InvalidArgumentException med en norsk melding ved ugyldige verdier. */
function station_save(int $userId, string $band, array $in): array
{
    if ($band === '') {
        throw new InvalidArgumentException('Frekvensen til ringen er ikke på et amatørbånd.');
    }
    $w = (int)round((float)str_replace(',', '.', (string)($in['power_w'] ?? '')));
    if ($w < 1 || $w > STATION_MAX_W) {
        throw new InvalidArgumentException('Effekten må være mellom 1 og ' . STATION_MAX_W . ' W.');
    }
    $ant = (string)($in['antenna'] ?? '');
    $gain = null;
    if ($ant === 'tilpasset') {
        $g = trim(str_replace(',', '.', (string)($in['gain_dbi'] ?? '')));
        if (!is_numeric($g) || (float)$g < -20 || (float)$g > 20) {
            throw new InvalidArgumentException('Skriv forsterkningen i dBi, mellom −20 og 20.');
        }
        $gain = round((float)$g, 1);
    } elseif (!isset(STATION_ANTENNAS[$ant])) {
        throw new InvalidArgumentException('Ukjent antenne.');
    }
    // Støygulvet på S-meteret, S1–S9. Tomt betyr ikke oppgitt (Radiovær regner da med boligstrøk).
    $sm = trim((string)($in['smeter'] ?? ''));
    $smeter = null;
    if ($sm !== '') {
        if (!preg_match('/^S?([1-9])$/i', $sm, $m)) {
            throw new InvalidArgumentException('Velg støygulvet mellom S1 og S9.');
        }
        $smeter = (int)$m[1];
    }
    q('INSERT INTO user_stations (user_id, band, power_w, antenna, gain_dbi, smeter, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE power_w = VALUES(power_w), antenna = VALUES(antenna), gain_dbi = VALUES(gain_dbi), smeter = VALUES(smeter), updated_at = VALUES(updated_at)',
        [$userId, $band, $w, $ant, $gain, $smeter, now_utc()]);
    return station_for($userId, $band);
}

/** Ringens modus slik Radiovær regner på den: ft8, cw eller ssb (tale). Andre moduser gir null (standardgrensene). */
function station_api_mode(string $mode): ?string
{
    return match ($mode) {
        'FT8' => 'ft8',
        'CW' => 'cw',
        'SSB', 'AM', 'FM' => 'ssb',
        default => null,
    };
}

/**
 * Lagrede stasjoner på båndet for deltakerne som er brukere her, etter kallesignal uten prefiks/suffiks.
 * Brukes som motstasjon (to_power/to_antenna) i QSO-sjansen. Gir [base-kallesignal => ['power' =>, 'antenna' =>, 'gain' =>]].
 */
function stations_for_callsigns(array $callsigns, string $band): array
{
    $bases = array_values(array_unique(array_map('base_callsign', $callsigns)));
    if (!$bases || $band === '') {
        return [];
    }
    $in = implode(',', array_fill(0, count($bases), '?'));
    $out = [];
    foreach (q("SELECT u.callsign, s.power_w, s.antenna, s.gain_dbi, s.smeter FROM user_stations s JOIN users u ON u.id = s.user_id
                WHERE s.band = ? AND u.callsign IN ($in)", array_merge([$band], $bases)) as $r) {
        $custom = $r['antenna'] === 'tilpasset';
        $out[base_callsign($r['callsign'])] = [
            'power' => (int)$r['power_w'],
            'antenna' => station_api_antenna($r['antenna']),
            'gain' => $custom ? (float)$r['gain_dbi'] : (STATION_ANTENNAS[$r['antenna']][1] ?? 2.0),
            'smeter' => $r['smeter'] === null ? null : (int)$r['smeter'],
        ];
    }
    return $out;
}

/**
 * Båndbredden S-meteret leses av i (smeter_bw i Radiovær), etter modusen til ringen: CW-filter 500 Hz.
 * Ellers null, og Radiovær regner med 2400 Hz (SSB-filter).
 */
function station_smeter_bw(string $mode): ?int
{
    return $mode === 'CW' ? 500 : null;
}

/** Parametrene for støygulvet i kallet til Radiovær: smeter/smeter_bw, eller to_smeter/to_smeter_bw for motstasjonen. */
function station_smeter_params(?int $smeter, string $mode, string $prefix = ''): array
{
    if ($smeter === null) {
        return [];
    }
    $q = [$prefix . 'smeter' => 'S' . $smeter];
    if ($bw = station_smeter_bw($mode)) {
        $q[$prefix . 'smeter_bw'] = $bw;
    }
    return $q;
}

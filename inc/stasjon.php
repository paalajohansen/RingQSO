<?php
// Egen stasjon per bånd (effekt og antenne), til QSO-sjansen fra Radiovær. Se migrations/022_stasjon.sql.
require_once __DIR__ . '/adif.php';

/** Standardantenner med omtrentlig forsterkning i dBi. 'tilpasset' betyr at brukeren skriver dBi selv. */
const STATION_ANTENNAS = [
    'dipol' => ['Dipol', 2.1],
    'invv' => ['Inverted V', 1.5],
    'efhw' => ['EFHW (endematet halvbølge)', 2.0],
    'ocf' => ['OCF / Windom', 2.0],
    'langtrad' => ['Langtråd', 0.0],
    'vertikal' => ['Vertikal (kvartbølge)', 0.0],
    'loop' => ['Helbølge-loop', 3.0],
    'magloop' => ['Magnetisk loop', -3.0],
    'mobil' => ['Mobilantenne', -6.0],
    'hexbeam' => ['Hexbeam', 5.0],
    'yagi3' => ['Yagi, 3 element', 7.5],
];
const STATION_DEFAULT = ['power_w' => 100, 'antenna' => 'dipol', 'gain_dbi' => null];
const STATION_MAX_W = 1500;

/** Stasjonen brukeren har lagret for båndet, ellers standardvalget. 'saved' sier om det er lagret. */
function station_for(int $userId, string $band): array
{
    $row = q('SELECT power_w, antenna, gain_dbi FROM user_stations WHERE user_id = ? AND band = ?', [$userId, $band])->fetch();
    $s = $row ? ['power_w' => (int)$row['power_w'], 'antenna' => $row['antenna'], 'gain_dbi' => $row['gain_dbi'] === null ? null : (float)$row['gain_dbi']] : STATION_DEFAULT;
    $s['band'] = $band;
    $s['saved'] = (bool)$row;
    $s['dbi'] = station_dbi($s);
    return $s;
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
        if (!is_numeric($g) || (float)$g < -30 || (float)$g > 30) {
            throw new InvalidArgumentException('Skriv forsterkningen i dBi, mellom -30 og 30.');
        }
        $gain = round((float)$g, 1);
    } elseif (!isset(STATION_ANTENNAS[$ant])) {
        throw new InvalidArgumentException('Ukjent antenne.');
    }
    q('INSERT INTO user_stations (user_id, band, power_w, antenna, gain_dbi, updated_at) VALUES (?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE power_w = VALUES(power_w), antenna = VALUES(antenna), gain_dbi = VALUES(gain_dbi), updated_at = VALUES(updated_at)',
        [$userId, $band, $w, $ant, $gain, now_utc()]);
    return station_for($userId, $band);
}

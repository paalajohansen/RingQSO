<?php
// ADIF 3.1.4-eksport. Lengdene i feltene er i byte, slik ADIF krever.

/**
 * Gjør tekst om til ren ASCII, siden .adi-filer bare tillater ASCII-tegn (32–126).
 * ÆØÅ blir Ae/Oe/Aa (AE/OE/AA i store bokstaver), andre bokstaver med aksenter mister aksenten, og resten fjernes.
 */
function adif_ascii(string $value): string
{
    // Stor bokstav foran liten blir Ae/Oe/Aa (Åse → Aase), ellers AE/OE/AA (ÅL → AAL).
    $value = preg_replace_callback('/[ÆØÅÄÖÜ](?=\p{Ll})/u',
        fn($m) => ['Æ' => 'Ae', 'Ø' => 'Oe', 'Å' => 'Aa', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue'][$m[0]], $value) ?? $value;
    $value = strtr($value, [
        'Æ' => 'AE', 'Ø' => 'OE', 'Å' => 'AA', 'æ' => 'ae', 'ø' => 'oe', 'å' => 'aa',
        'Ä' => 'AE', 'Ö' => 'OE', 'Ü' => 'UE', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
    ]);
    if (!mb_check_encoding($value, 'UTF-8')) {
        $value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
    }
    if (class_exists('Normalizer')) {
        $value = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($value, Normalizer::FORM_D)) ?? $value;
    }
    $value = preg_replace('/[\r\n\t]+/', ' ', $value);
    return preg_replace('/[^\x20-\x7E]/', '', $value);
}

function adif_field(string $name, string $value): string
{
    $value = adif_ascii($value);
    if ($value === '') {
        return '';
    }
    return '<' . $name . ':' . strlen($value) . '>' . $value . ' ';
}

function adif_band(float $mhz): string
{
    $bands = [
        ['2190m', 0.1357, 0.1378], ['630m', 0.472, 0.479], ['160m', 1.8, 2.0], ['80m', 3.5, 4.0],
        ['60m', 5.06, 5.45], ['40m', 7.0, 7.3], ['30m', 10.1, 10.15], ['20m', 14.0, 14.35],
        ['17m', 18.068, 18.168], ['15m', 21.0, 21.45], ['12m', 24.89, 24.99], ['10m', 28.0, 29.7],
        ['6m', 50.0, 54.0], ['4m', 70.0, 71.0], ['2m', 144.0, 148.0], ['1.25m', 222.0, 225.0],
        ['70cm', 420.0, 450.0], ['23cm', 1240.0, 1300.0],
    ];
    foreach ($bands as [$band, $lo, $hi]) {
        if ($mhz >= $lo && $mhz <= $hi) {
            return $band;
        }
    }
    return '';
}

/** Ringens modus til ADIF MODE/SUBMODE. */
function adif_mode(string $mode): array
{
    return match ($mode) {
        'DMR' => ['DIGITALVOICE', 'DMR'],
        'D-STAR' => ['DIGITALVOICE', 'DSTAR'],
        'C4FM' => ['DIGITALVOICE', 'C4FM'],
        default => [$mode, ''],
    };
}

/**
 * $kopa: for en KOPA er ['club' => klubbkallesignal, 'operator' => ansvarlig operatør]. Klubbkallesignalet blir
 * STATION_CALLSIGN, operatøren OPERATOR (raden har kopa_operator, ellers den på dagen), og kommentaren «Rekrutt: <navn>» (kopa_recruit).
 */
function adif_document(array $ring, array $rows, string $myCall, ?array $kopa = null): string
{
    $station = $kopa !== null && ($kopa['club'] ?? '') !== '' ? $kopa['club'] : $myCall;
    $operator = $kopa !== null ? (string)($kopa['operator'] ?? '') : '';
    $freq = (float)$ring['freq_mhz'];
    [$mode, $submode] = adif_mode($ring['mode']);

    $out = "RingQSO.no logg for " . adif_ascii($ring['name']) . "\n"
        . adif_field('ADIF_VER', '3.1.4')
        . adif_field('PROGRAMID', 'RingQSO')
        . adif_field('CREATED_TIMESTAMP', gmdate('Ymd His'))
        . "<EOH>\n";

    foreach ($rows as $r) {
        $t = new DateTimeImmutable($r['qso_at'], new DateTimeZone('UTC'));
        $out .= adif_field('CALL', $r['callsign'])
            . adif_field('QSO_DATE', $t->format('Ymd'))
            . adif_field('TIME_ON', $t->format('Hi'))
            . adif_field('FREQ', rtrim(rtrim(number_format($freq, 4, '.', ''), '0'), '.'))
            . adif_field('BAND', adif_band($freq))
            . adif_field('MODE', $mode)
            . adif_field('SUBMODE', $submode)
            . adif_field('RST_SENT', $r['rst_sent'])
            . adif_field('RST_RCVD', $r['rst_rcvd'])
            . adif_field('NAME', $r['name'])
            . adif_field('QTH', $r['qth'])
            . adif_field('STATION_CALLSIGN', $station)
            . adif_field('OPERATOR', $kopa !== null && trim((string)($r['kopa_operator'] ?? '')) !== '' ? trim($r['kopa_operator']) : $operator)
            . adif_field('COMMENT', $kopa !== null ? (trim((string)($r['kopa_recruit'] ?? '')) !== '' ? 'Rekrutt: ' . trim($r['kopa_recruit']) : 'KOPA: ' . $ring['name']) : 'Ring: ' . $ring['name'])
            . "<EOR>\n";
    }
    return $out;
}

// ---------- Import ----------

/**
 * Leser QSO-ene i en ADIF-fil (.adi). Feltnavn blir små bokstaver.
 * Lengdene er i byte, så filen leses som rå byte og hver verdi gjøres om til UTF-8 etterpå.
 */
function adif_parse(string $data): array
{
    // Hodet slutter med <EOH>. Filer som starter med < har ikke hode.
    if ($data !== '' && $data[0] !== '<' && ($p = stripos($data, '<eoh>')) !== false) {
        $data = substr($data, $p + 5);
    }
    $records = [];
    $rec = [];
    $pos = 0;
    $len = strlen($data);
    while ($pos < $len && preg_match('/<([A-Za-z0-9_]+)(?::(\d+)(?::[A-Za-z])?)?>/', $data, $m, PREG_OFFSET_CAPTURE, $pos)) {
        $name = strtolower($m[1][0]);
        $pos = $m[0][1] + strlen($m[0][0]);
        if ($name === 'eor') {
            if ($rec) {
                $records[] = $rec;
            }
            $rec = [];
            continue;
        }
        if ($name === 'eoh') {
            $rec = [];
            continue;
        }
        $n = isset($m[2][0]) && $m[2][0] !== '' ? (int)$m[2][0] : 0;
        $value = substr($data, $pos, $n);
        $pos += $n;
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
        }
        $rec[$name] = trim($value);
    }
    return $records;
}

/** Tidspunktet (UTC) for en QSO fra QSO_DATE og TIME_ON, eller null hvis det mangler eller er ugyldig. */
function adif_qso_time(array $rec): ?DateTimeImmutable
{
    $d = $rec['qso_date'] ?? '';
    $t = str_pad($rec['time_on'] ?? '', 4, '0');
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $d, $dm) || !checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1])
        || !preg_match('/^([01]\d|2[0-3])([0-5]\d)([0-5]\d)?$/', $t, $tm)) {
        return null;
    }
    return new DateTimeImmutable("$dm[1]-$dm[2]-$dm[3] $tm[1]:$tm[2]:" . ($tm[3] ?? '00'), new DateTimeZone('UTC'));
}

/**
 * Om QSO-en har samme modus som ringen. Både MODE og SUBMODE sjekkes, så SSB med SUBMODE USB
 * og DIGITALVOICE med SUBMODE DMR passer. En SSB-ring godtar også USB og LSB.
 */
function adif_mode_matches(string $ringMode, array $rec): bool
{
    $ok = match ($ringMode) {
        'SSB' => ['SSB', 'USB', 'LSB'],
        'D-STAR' => ['DSTAR', 'D-STAR'],
        default => [$ringMode],
    };
    return in_array(strtoupper($rec['mode'] ?? ''), $ok, true) || in_array(strtoupper($rec['submode'] ?? ''), $ok, true);
}

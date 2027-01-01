<?php
// Hendelseslogg: hva ringledere gjør med ringene (ny/endret/slettet ring, deltakere, prater, frekvens osv.).
// Vises på hendelser.php (knappen «Logg» under Brukere, bare administratorer). Loggen slettes aldri; siden viser de siste 100.
// Kallesignal og ringnavn lagres som tekst, så hendelsen står igjen når brukeren eller ringen er slettet.

/** Navnet på hver hendelse, slik det vises på loggsiden. */
const EVENT_LABEL = [
    'ring_ny' => 'Ny ring',
    'ring_endret' => 'Endret ring',
    'ring_slettet' => 'Slettet ring',
    'ring_gjenopprettet' => 'Gjenopprettet ring',
    'ring_slettet_endelig' => 'Slettet ring endelig',
    'start' => 'Startet ringen',
    'end' => 'Avsluttet ringen',
    'reopen' => 'Åpnet ringen igjen',
    'add' => 'La til deltaker',
    'remove' => 'Slettet deltaker',
    'speak' => 'Endret hvem som prater',
    'next' => 'Endret hvem som prater',
    'silence' => 'Ingen prater',
    'qrt' => 'QRT/QRV',
    'edit' => 'Endret navn/QTH',
    'move' => 'Flyttet deltaker',
    'message' => 'Beskjed',
    'freq' => 'Endret frekvens',
    'import' => 'Importerte logg',
];

/**
 * Skriver én hendelse. Feil i loggen skal aldri stoppe selve handlingen, så de bare skrives til feilloggen.
 * $date er dagen ringen holdes (ring_sessions.date), null for hendelser som gjelder hele ringen.
 */
function log_event(?array $user, ?array $ring, ?string $date, string $event, string $details = ''): void
{
    try {
        q('INSERT INTO event_log (at, user_id, callsign, ring_id, ring_name, ring_date, event, details) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
            now_utc(),
            $user ? (int)$user['id'] : null,
            mb_substr((string)($user['callsign'] ?? ''), 0, 20),
            $ring ? (int)$ring['id'] : null,
            mb_substr((string)($ring['name'] ?? ''), 0, 100),
            $date,
            $event,
            mb_substr($details, 0, 500),
        ]);
    } catch (Throwable $e) {
        error_log('Hendelseslogg: ' . $e->getMessage());
    }
}

/** En ring til sammenligning før og etter en endring: feltnavn => tekst slik den vises. */
function ring_summary(array $r, array $leaders): array
{
    $pause = format_pause($r);
    return [
        'Navn' => (string)$r['name'],
        'Frekvens' => format_freq($r['freq_mhz']),
        'Modus' => (string)$r['mode'],
        'Klokkeslett' => hm((string)$r['start_time']),
        'Dager' => format_schedule($r),
        'Gjelder fra' => empty($r['one_day']) ? (string)$r['valid_from'] : '',
        'Pause' => $pause ?? 'ingen',
        'Kun innsjekk' => !empty($r['checkin_only']) ? 'ja' : 'nei',
        'Notat' => (string)($r['notes'] ?? ''),
        'Ringledere' => $leaders ? implode(', ', $leaders) : 'ingen',
    ];
}

/** Hva som er endret, f.eks. «Frekvens: 3,650 MHz → 3,655 MHz; Klokkeslett: 20:00 → 20:30». */
function ring_changes(array $before, array $after): string
{
    $out = [];
    foreach ($after as $k => $v) {
        $old = $before[$k] ?? '';
        if ($old === $v) continue;
        if ($k === 'Notat') {
            $out[] = 'Notat endret';
            continue;
        }
        $out[] = "$k: " . ($old === '' ? '–' : $old) . ' → ' . ($v === '' ? '–' : $v);
    }
    return implode('; ', $out);
}

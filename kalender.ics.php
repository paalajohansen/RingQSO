<?php
// Kalenderabonnement (iCalendar) med alle kommende ringer, til Google, Apple, Outlook o.l.
// Faste ringer legges ut som enkelthendelser noen måneder framover, så pauser, hver n. uke
// og endringer følger med av seg selv når kalenderprogrammet henter feeden på nytt.
require __DIR__ . '/inc/bootstrap.php';

const ICS_DAYS_BACK = 14;    // nylig holdte ringer blir liggende litt
const ICS_DAYS_AHEAD = 120;  // så langt fram legges faste ringer ut
const ICS_DURATION = 'PT1H'; // ringene har ingen sluttid; vis dem som en time

/** Tekstverdi i iCalendar: skråstrek, komma, semikolon og linjeskift må escapes. */
function ics_text(string $s): string
{
    return str_replace(["\\", ";", ",", "\r\n", "\n", "\r"], ["\\\\", "\;", "\\,", "\\n", "\\n", "\\n"], $s);
}

/** Bryter linjer etter høyst 75 byte uten å dele UTF-8-tegn (RFC 5545 3.1). */
function ics_line(string $line): string
{
    $out = '';
    $max = 75;
    while (strlen($line) > $max) {
        $cut = $max;
        while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
            $cut--;
        }
        $out .= substr($line, 0, $cut) . "\r\n ";
        $line = substr($line, $cut);
        $max = 74; // fortsettelseslinjer starter med et mellomrom
    }
    return $out . $line . "\r\n";
}

$tz = local_tz();
$utc = new DateTimeZone('UTC');
$from = (new DateTimeImmutable('today', $tz))->modify('-' . ICS_DAYS_BACK . ' days')->format('Y-m-d');
$to = (new DateTimeImmutable('today', $tz))->modify('+' . ICS_DAYS_AHEAD . ' days')->format('Y-m-d');
$host = parse_url(site_url(''), PHP_URL_HOST) ?: 'ringqso.no';
$stamp = gmdate('Ymd\THis\Z');

$lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//RingQSO.no//Ringkalender//NO',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'NAME:RingQSO.no',
    'X-WR-CALNAME:RingQSO.no',
    'X-WR-CALDESC:' . ics_text('Kommende ringer for radioamatører på RingQSO.no'),
    'X-WR-TIMEZONE:' . $tz->getName(),
    'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
    'X-PUBLISHED-TTL:PT6H',
];

foreach (occurrences_range($from, $to) as $date => $list) {
    foreach ($list as $o) {
        $start = (new DateTimeImmutable($date . ' ' . $o['time'], $tz))->setTimezone($utc);
        $url = site_url('ring.php?id=' . (int)$o['id'] . '&dato=' . $date);
        $freqMode = format_freq($o['freq_mhz']) . ' · ' . $o['mode'];
        $moved = abs((float)$o['freq_mhz'] - (float)$o['ring_freq_mhz']) > 1e-6;
        $desc = "Frekvens: " . format_freq($o['freq_mhz']) . ($moved ? ' (flyttet fra ' . format_freq($o['ring_freq_mhz']) . ' denne dagen)' : '') . "\nModus: " . $o['mode'];
        if ($o['notes'] !== '') {
            $desc .= "\n\n" . $o['notes'];
        }
        $desc .= "\n\nRingen på RingQSO.no: " . $url;

        array_push($lines,
            'BEGIN:VEVENT',
            'UID:ring-' . (int)$o['id'] . '-' . $date . '@' . $host,
            'DTSTAMP:' . $stamp,
            'DTSTART:' . $start->format('Ymd\THis\Z'),
            'DURATION:' . ICS_DURATION,
            'SUMMARY:' . ics_text($o['name']),
            'LOCATION:' . ics_text($freqMode),
            'DESCRIPTION:' . ics_text($desc),
            'URL;VALUE=URI:' . $url,
            'STATUS:CONFIRMED',
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
        );
    }
}
$lines[] = 'END:VCALENDAR';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="ringqso.ics"');
header('Cache-Control: public, max-age=900');
header_remove('Pragma');
header_remove('Expires');
echo implode('', array_map('ics_line', $lines));

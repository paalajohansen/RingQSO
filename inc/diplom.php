<?php
// Diplomer: regnes ut fra deltakerlistene (samme grunnlag som statistikken), aldri fra rapportene.
// LA1ABC/P og LA/LA1ABC regnes som LA1ABC. En gjennomføring telles én gang selv om kallesignalet står der to ganger.
// Ingenting lagres: diplomene regnes ut på nytt hver gang, så de følger deltakerlistene hvis en ringleder retter dem.

/** Antall innsjekkinger i samme ring som gir diplom. */
const DIPLOM_RING = [1, 10, 25, 50, 100, 250, 500, 1000];
/** Antall innsjekkinger i alle ringer til sammen. */
const DIPLOM_TOTAL = [10, 25, 50, 100, 250, 500, 1000, 2500];
/** Antall ulike ringer man har sjekket inn i. */
const DIPLOM_RINGER = [3, 5, 10, 20];
/** Plasser i «flest innsjekkinger» per ring per avsluttet år. */
const DIPLOM_PLASSER = 3;

function diplom_dato(string $ymd): string
{
    static $mnd = ['januar', 'februar', 'mars', 'april', 'mai', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'desember'];
    [$y, $m, $d] = array_map('intval', explode('-', $ymd));
    return $d . '. ' . $mnd[$m - 1] . ' ' . $y;
}

function diplom_innsjekkinger(int $n): string
{
    return $n === 1 ? '1 innsjekking' : number_format($n, 0, ',', ' ') . ' innsjekkinger';
}

/**
 * Alt kallesignalet har oppnådd, og neste mål.
 * Gir ['callsign', 'name', 'qth', 'rings' => [...], 'diplomas' => [key => diplom], 'next' => [...]].
 * Hvert diplom: key, kind (ring|total|ringer|aar), title, line1, line2, sub, date, badge, ring_id.
 */
function diplomas_for(string $callsign): array
{
    $base = base_callsign($callsign);
    $today = today_local();
    $thisYear = (int)substr($today, 0, 4);

    // Gjennomføringene kallesignalet var med på (hver bare én gang), eldste først.
    $sessions = [];
    $name = '';
    $qth = '';
    $nameAt = '';
    foreach (q('SELECT s.id, s.ring_id, s.date, p.callsign, p.name, p.qth, p.added_at FROM participants p
                JOIN ring_sessions s ON s.id = p.session_id
                WHERE s.date <= ? AND p.callsign LIKE ? ORDER BY s.date, s.start_time, s.id', [$today, '%' . $base . '%']) as $r) {
        if (base_callsign($r['callsign']) !== $base) {
            continue;
        }
        $sessions[(int)$r['id']] = ['ring_id' => (int)$r['ring_id'], 'date' => $r['date']];
        if (trim($r['name']) !== '' && $r['added_at'] >= $nameAt) {
            [$name, $qth, $nameAt] = [trim($r['name']), trim($r['qth']), $r['added_at']];
        }
    }
    if ($name === '') {
        $name = (string)(q('SELECT name FROM users WHERE callsign = ?', [$base])->fetchColumn() ?: '');
    }

    $out = ['callsign' => $base, 'name' => $name, 'qth' => $qth, 'rings' => [], 'diplomas' => [], 'next' => [], 'total' => count($sessions)];
    if (!$sessions) {
        return $out;
    }

    $ringIds = array_values(array_unique(array_column($sessions, 'ring_id')));
    $in = implode(',', array_fill(0, count($ringIds), '?'));
    $rings = [];
    foreach (q("SELECT id, name, freq_mhz, mode FROM rings WHERE id IN ($in)", $ringIds) as $r) {
        $rings[(int)$r['id']] = $r + ['count' => 0, 'first' => null, 'last' => null];
    }

    $add = function (array $d) use (&$out) {
        $out['diplomas'][$d['key']] = $d;
    };
    $ringSub = fn(array $r) => format_freq($r['freq_mhz']) . ' · ' . $r['mode'];

    // Milepæler per ring og totalt, og antall ulike ringer, i den rekkefølgen de ble nådd.
    $total = 0;
    $seenRings = [];
    foreach ($sessions as $s) {
        $rid = $s['ring_id'];
        if (!isset($rings[$rid])) {
            continue;
        }
        $r = &$rings[$rid];
        $r['count']++;
        $r['first'] ??= $s['date'];
        $r['last'] = $s['date'];
        $total++;
        if (in_array($r['count'], DIPLOM_RING, true)) {
            $n = $r['count'];
            $add([
                'key' => "ring-$rid-$n", 'kind' => 'ring', 'ring_id' => $rid, 'date' => $s['date'], 'badge' => (string)$n,
                'title' => $n === 1 ? 'Første innsjekking' : diplom_innsjekkinger($n),
                'line1' => $n === 1 ? 'for første innsjekking i' : 'for ' . diplom_innsjekkinger($n) . ' i',
                'line2' => $r['name'], 'sub' => $ringSub($r),
            ]);
        }
        unset($r);
        if (in_array($total, DIPLOM_TOTAL, true)) {
            $add([
                'key' => "total-$total", 'kind' => 'total', 'ring_id' => null, 'date' => $s['date'], 'badge' => (string)$total,
                'title' => diplom_innsjekkinger($total) . ' totalt',
                'line1' => 'for ' . diplom_innsjekkinger($total), 'line2' => 'i ringene på RingQSO.no', 'sub' => '',
            ]);
        }
        if (!isset($seenRings[$rid])) {
            $seenRings[$rid] = true;
            $k = count($seenRings);
            if (in_array($k, DIPLOM_RINGER, true)) {
                $add([
                    'key' => "ringer-$k", 'kind' => 'ringer', 'ring_id' => null, 'date' => $s['date'], 'badge' => (string)$k,
                    'title' => "$k ulike ringer",
                    'line1' => 'for innsjekking i', 'line2' => "$k ulike ringer", 'sub' => 'på RingQSO.no',
                ]);
            }
        }
    }

    // Plassering blant de mest aktive i hver ring for hvert avsluttede år (delt plass ved likt antall).
    $years = [];
    foreach ($sessions as $s) {
        $y = (int)substr($s['date'], 0, 4);
        if ($y < $thisYear) {
            $years[$s['ring_id']][$y] = true;
        }
    }
    foreach ($years as $rid => $ys) {
        if (!isset($rings[$rid])) {
            continue;
        }
        foreach (array_keys($ys) as $y) {
            $counts = [];
            foreach (q('SELECT s.id, p.callsign FROM ring_sessions s JOIN participants p ON p.session_id = s.id
                        WHERE s.ring_id = ? AND s.date BETWEEN ? AND ?', [$rid, "$y-01-01", "$y-12-31"]) as $row) {
                $counts[base_callsign($row['callsign'])][(int)$row['id']] = true;
            }
            $counts = array_map('count', $counts);
            $mine = $counts[$base] ?? 0;
            $place = 1 + count(array_filter($counts, fn($n) => $n > $mine));
            if ($mine > 0 && $place <= DIPLOM_PLASSER) {
                $shared = count(array_filter($counts, fn($n) => $n === $mine)) > 1;
                $r = $rings[$rid];
                $add([
                    'key' => "aar-$rid-$y", 'kind' => 'aar', 'ring_id' => $rid, 'date' => "$y-12-31", 'badge' => "$place.",
                    'place' => $place, 'year' => $y,
                    'title' => "$place. plass $y" . ($shared ? ' (delt)' : '') . ' · ' . diplom_innsjekkinger($mine),
                    'line1' => ($shared ? 'for delt ' : 'for ') . "$place. plass blant de mest aktive i $y i",
                    'line2' => $r['name'], 'sub' => $ringSub($r) . ' · ' . diplom_innsjekkinger($mine),
                ]);
            }
        }
    }

    // Neste mål.
    foreach ($rings as $rid => $r) {
        foreach (DIPLOM_RING as $n) {
            if ($n > $r['count']) {
                $out['next']["ring-$rid"] = ['goal' => $n, 'left' => $n - $r['count']];
                break;
            }
        }
    }
    foreach (DIPLOM_TOTAL as $n) {
        if ($n > $total) {
            $out['next']['total'] = ['goal' => $n, 'left' => $n - $total];
            break;
        }
    }
    foreach (DIPLOM_RINGER as $n) {
        if ($n > count($seenRings)) {
            $out['next']['ringer'] = ['goal' => $n, 'left' => $n - count($seenRings)];
            break;
        }
    }

    uasort($rings, fn($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);
    $out['rings'] = $rings;
    $out['ring_count'] = count($seenRings);
    return $out;
}

/** Tegner diplomet som PDF og gir fila som tekst. */
function diploma_pdf(array $who, array $d): string
{
    require_once __DIR__ . '/pdf.php';
    $ink = '#13222c';
    $muted = '#5a6b75';
    $accent = '#c2571a';
    $teal = '#4fa9a0';
    $deep = '#136f72';
    $soft = '#e6f2f0';

    $pdf = new SimplePdf();
    $W = $pdf->w;
    $H = $pdf->h;
    $cx = $W / 2;
    $maxW = $W - 220;

    // Ramme.
    $pdf->rect(0, 0, $W, $H, '#fbfaf6');
    $pdf->rect(20, 20, $W - 40, $H - 40, null, $deep, 5);
    $pdf->rect(32, 32, $W - 64, $H - 64, null, $accent, 1);
    foreach ([[32, 32], [$W - 32, 32], [32, $H - 32], [$W - 32, $H - 32]] as [$x, $y]) {
        $pdf->circle($x, $y, 5, $accent);
    }

    // Logo (som favicon.svg) og navnet.
    $lx = $cx - 74;
    $ly = 62;
    $pdf->rect($lx, $ly, 30, 30, $ink);
    $pdf->circle($lx + 15, $ly + 15, 8.4, null, $teal, 2.8);
    $pdf->circle($lx + 15, $ly + 6.6, 3.3, $accent);
    $pdf->text($lx + 40, $ly + 23, 'RingQSO.no', 'Helvetica-Bold', 22, $ink);

    $pdf->centered(160, 'DIPLOM', 'Helvetica-Bold', 54, $ink, $maxW, 12);
    $pdf->line($cx - 90, 176, $cx + 90, 176, $accent, 1.5);
    $pdf->centered(208, 'tildeles', 'Times-Italic', 20, $muted, $maxW);
    $pdf->centered(272, $who['callsign'], 'Helvetica-Bold', 60, $accent, $maxW, 2);
    $person = trim($who['name'] . ($who['qth'] !== '' ? ', ' . $who['qth'] : ''));
    if ($person !== '') {
        $pdf->centered(302, $person, 'Helvetica', 17, $ink, $maxW);
    }

    $pdf->centered(350, $d['line1'], 'Times-Italic', 21, $ink, $maxW);
    $pdf->centered(386, $d['line2'], 'Helvetica-Bold', 28, $deep, $maxW);
    if ($d['sub'] !== '') {
        $pdf->centered(410, $d['sub'], 'Helvetica', 13, $muted, $maxW);
    }

    // Merke med tallet (eller plassen).
    $mx = $W - 128;
    $my = $H - 132;
    $medal = $d['kind'] === 'aar' ? [1 => '#c9a227', 2 => '#9aa4ab', 3 => '#b0703c'][$d['place']] : $deep;
    $pdf->circle($mx, $my, 46, $soft, $medal, 3);
    $pdf->circle($mx, $my, 39, null, $medal, 0.8);
    $size = $pdf->fitSize($d['badge'], 'Helvetica-Bold', 30, 62);
    $pdf->text($mx, $my + $size * 0.36, $d['badge'], 'Helvetica-Bold', $size, $medal, 'center');

    // Dato og kontroll nederst.
    $by = $H - 92;
    $pdf->line(110, $by, 330, $by, $muted, 0.6);
    $pdf->text(220, $by + 16, $d['kind'] === 'aar' ? 'Året ' . $d['year'] : 'Oppnådd ' . diplom_dato($d['date']), 'Helvetica', 11, $ink, 'center');
    $pdf->text(220, $by + 30, 'Utstedt ' . diplom_dato(today_local()), 'Helvetica', 9, $muted, 'center');
    $pdf->text($cx + 20, $by + 16, 'Bygger på deltakerlistene på RingQSO.no', 'Helvetica', 9, $muted, 'center');
    $pdf->text($cx + 20, $by + 30, preg_replace('#^https?://#', '', site_url('diplom.php?kallesignal=' . rawurlencode($who['callsign']))), 'Helvetica', 9, $muted, 'center');

    return $pdf->output('Diplom ' . $who['callsign'] . ' - ' . $d['title']);
}

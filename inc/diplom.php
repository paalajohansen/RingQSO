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

/** Utsmykningsnivåene: 1 er enkelt, 5 har mest stas. Navnet står i medaljen og på diplomsiden. */
const DIPLOM_NIVAA = [1 => '', 2 => 'Bronse', 3 => 'Sølv', 4 => 'Gull', 5 => 'Diamant'];

/** Nivå 1–5 for trinn $n i listen: første trinn er enkelt, siste har mest stas. */
function diplom_niva(array $list, int $n): int
{
    $i = (int)array_search($n, $list, true);
    return count($list) < 2 ? 1 : 1 + (int)round($i * 4 / (count($list) - 1));
}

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
 * Hvert diplom: key, kind (ring|total|ringer|aar), title, line1, line2, sub, date, badge, ring_id, tier (1–5), tier_name.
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
        $d['tier_name'] ??= DIPLOM_NIVAA[$d['tier']];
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
                'key' => "ring-$rid-$n", 'kind' => 'ring', 'ring_id' => $rid, 'tier' => diplom_niva(DIPLOM_RING, $n), 'date' => $s['date'], 'badge' => (string)$n,
                'title' => $n === 1 ? 'Første innsjekking' : diplom_innsjekkinger($n),
                'line1' => $n === 1 ? 'for første innsjekking i' : 'for ' . diplom_innsjekkinger($n) . ' i',
                'line2' => $r['name'], 'sub' => $ringSub($r),
            ]);
        }
        unset($r);
        if (in_array($total, DIPLOM_TOTAL, true)) {
            $add([
                'key' => "total-$total", 'kind' => 'total', 'ring_id' => null, 'tier' => diplom_niva(DIPLOM_TOTAL, $total), 'date' => $s['date'], 'badge' => (string)$total,
                'title' => diplom_innsjekkinger($total) . ' totalt',
                'line1' => 'for ' . diplom_innsjekkinger($total), 'line2' => 'i ringene på RingQSO.no', 'sub' => '',
            ]);
        }
        if (!isset($seenRings[$rid])) {
            $seenRings[$rid] = true;
            $k = count($seenRings);
            if (in_array($k, DIPLOM_RINGER, true)) {
                $add([
                    'key' => "ringer-$k", 'kind' => 'ringer', 'ring_id' => null, 'tier' => diplom_niva(DIPLOM_RINGER, $k), 'date' => $s['date'], 'badge' => (string)$k,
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
                    'place' => $place, 'year' => $y, 'tier' => [1 => 5, 2 => 4, 3 => 3][$place] ?? 3,
                    'tier_name' => [1 => 'Gull', 2 => 'Sølv', 3 => 'Bronse'][$place] ?? '',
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

/**
 * Tegner diplomet som PDF og gir fila som tekst.
 * Nivå 1 er det enkle diplomet; oppover kommer metallfarge (bronse, sølv, gull), bånd, rosett, mønstret ramme,
 * stråleglans, laurbær og til slutt mørk ramme med glitter og en diamant på medaljen.
 */
function diploma_pdf(array $who, array $d): string
{
    require_once __DIR__ . '/pdf.php';
    $ink = '#13222c';
    $muted = '#5a6b75';
    $accent = '#c2571a';
    $teal = '#4fa9a0';
    $deep = '#136f72';
    $soft = '#e6f2f0';

    $tier = max(1, min(5, (int)($d['tier'] ?? 1)));
    // Metallfarger: hoved, lys flate, mørk (tekst), lys glans.
    $metals = [
        'teal' => [$deep, $soft, $deep, $teal],
        'Bronse' => ['#a8652f', '#f6e6d6', '#6e3f17', '#dcab80'],
        'Sølv' => ['#8a959c', '#f0f3f5', '#4b565d', '#c8d0d5'],
        'Gull' => ['#c39a1e', '#fbf1cc', '#7a5c08', '#e9cc63'],
    ];
    $name = $d['tier_name'] ?? '';
    [$metal, $metalSoft, $metalDark, $metalLight] = $metals[$tier === 1 ? 'teal' : ($name === 'Diamant' || !isset($metals[$name]) ? 'Gull' : $name)];

    $pdf = new SimplePdf();
    $W = $pdf->w;
    $H = $pdf->h;
    $cx = $W / 2;
    $maxW = $W - 220;

    // Firetagget glimt.
    $sparkle = fn(float $x, float $y, float $r, string $c) => $pdf->star($x, $y, 4, $r, $r * 0.26, $c);
    $diamond = fn(float $x, float $y, float $r, ?string $fill, ?string $stroke = null, float $lw = 1)
        => $pdf->polygon([[$x, $y - $r], [$x + $r, $y], [$x, $y + $r], [$x - $r, $y]], $fill, $stroke, $lw);

    // Bakgrunn og ramme.
    $paper = $tier === 5 ? '#fdf8ea' : '#fbfaf6';
    if ($tier === 5) {
        $pdf->rect(0, 0, $W, $H, $ink);
        $pdf->rect(13, 13, $W - 26, $H - 26, null, $metal, 0.8);
        $pdf->rect(20, 20, $W - 40, $H - 40, null, $metal, 2.5);
        $pdf->rect(32, 32, $W - 64, $H - 64, $paper, $metalLight, 1.2);
    } else {
        $pdf->rect(0, 0, $W, $H, $paper);
        if ($tier >= 4) {
            $pdf->rect(13, 13, $W - 26, $H - 26, null, $metal, 0.8);
        }
        $pdf->rect(20, 20, $W - 40, $H - 40, null, $tier >= 4 ? $metal : $deep, 5);
        $pdf->rect(32, 32, $W - 64, $H - 64, null, $tier === 1 ? $accent : $metal, $tier >= 4 ? 1.2 : 1);
    }

    // Stråleglans bak teksten.
    if ($tier >= 4) {
        $pdf->clip(32, 32, $W - 64, $H - 64);
        $pdf->setAlpha($tier === 5 ? 0.16 : 0.11);
        $rays = 40;
        for ($i = 0; $i < $rays; $i++) {
            $a1 = 2 * M_PI * $i / $rays;
            $a2 = $a1 + M_PI / $rays;
            $pdf->polygon([[$cx, 270], [$cx + 560 * cos($a1), 270 + 560 * sin($a1)], [$cx + 560 * cos($a2), 270 + 560 * sin($a2)]], $metalLight);
        }
        $pdf->setAlpha(null);
        $pdf->unclip();
    }
    if ($tier >= 4) {
        $pdf->rect(38, 38, $W - 76, $H - 76, null, $metal, 0.5);
    }

    // Mønster i båndet mellom ytre og indre ramme.
    if ($tier >= 3) {
        $o = 27;
        $step = 13;
        $item = 0;
        $put = function (float $x, float $y) use (&$item, $tier, $pdf, $diamond, $metal, $metalLight): void {
            if ($tier >= 4 && $item++ % 2) {
                $diamond($x, $y, 2.3, $tier === 5 ? $metalLight : $metal);
            } else {
                $pdf->circle($x, $y, 1.1, $metal);
            }
        };
        for ($x = $o + 20; $x <= $W - $o - 20; $x += $step) {
            $put($x, $o);
            $put($x, $H - $o);
        }
        for ($y = $o + 20; $y <= $H - $o - 20; $y += $step) {
            $put($o, $y);
            $put($W - $o, $y);
        }
    }

    // Hjørner.
    foreach ([[32, 32, 1, 1], [$W - 32, 32, -1, 1], [32, $H - 32, 1, -1], [$W - 32, $H - 32, -1, -1]] as [$x, $y, $sx, $sy]) {
        if ($tier === 1) {
            $pdf->circle($x, $y, 5, $accent);
            continue;
        }
        if ($tier >= 4) {
            $ix = $x + $sx * 14;
            $iy = $y + $sy * 14;
            $pdf->line($ix, $iy, $ix + $sx * 46, $iy, $metal, 1.2);
            $pdf->line($ix, $iy, $ix, $iy + $sy * 46, $metal, 1.2);
            $pdf->circle($ix + $sx * 50, $iy, 2, $metal);
            $pdf->circle($ix, $iy + $sy * 50, 2, $metal);
            $diamond($ix + $sx * 9, $iy + $sy * 9, 3.2, $metal);
        }
        $diamond($x, $y, $tier >= 3 ? 9 : 7, $metalSoft, $metal, 1.2);
        $pdf->circle($x, $y, 2, $metal);
    }

    // Logo (som favicon.svg) og navnet.
    $lx = $cx - 74;
    $ly = 62;
    $pdf->rect($lx, $ly, 30, 30, $ink);
    $pdf->circle($lx + 15, $ly + 15, 8.4, null, $teal, 2.8);
    $pdf->circle($lx + 15, $ly + 6.6, 3.3, $accent);
    $pdf->text($lx + 40, $ly + 23, 'RingQSO.no', 'Helvetica-Bold', 22, $ink);

    $pdf->centered(160, 'DIPLOM', 'Helvetica-Bold', 54, $tier === 5 ? $metalDark : $ink, $maxW, 12);
    if ($tier === 1) {
        $pdf->line($cx - 90, 176, $cx + 90, 176, $accent, 1.5);
    } else {
        $pdf->line($cx - 110, 176, $cx + 110, 176, $metal, 1.5);
        if ($tier >= 3) {
            $pdf->line($cx - 80, 180, $cx + 80, 180, $metal, 0.5);
            $diamond($cx, 176, 4.5, $metalSoft, $metal, 1);
        }
    }
    // Stjerner på hver side av DIPLOM.
    $stars = [1 => 0, 2 => 1, 3 => 1, 4 => 2, 5 => 3][$tier];
    $half = ($pdf->textWidth('DIPLOM', 'Helvetica-Bold', 54) + 12 * 5) / 2;
    for ($i = 0; $i < $stars; $i++) {
        $r = 8 - $i * 1.5;
        foreach ([-1, 1] as $side) {
            $pdf->star($cx + $side * ($half + 22 + $i * 19), 141, 5, $r, $r * 0.42, $metal);
        }
    }

    $pdf->centered(208, 'tildeles', 'Times-Italic', 20, $muted, $maxW);
    $csSize = $pdf->fitSize($who['callsign'], 'Helvetica-Bold', 60, $maxW);
    $pdf->centered(272, $who['callsign'], 'Helvetica-Bold', 60, $accent, $maxW, 2);
    $person = trim($who['name'] . ($who['qth'] !== '' ? ', ' . $who['qth'] : ''));
    if ($person !== '') {
        $pdf->centered(302, $person, 'Helvetica', 17, $ink, $maxW);
    }

    // Laurbærgrener rundt kallesignalet.
    if ($tier >= 4) {
        $textHalf = max(($pdf->textWidth($who['callsign'], 'Helvetica-Bold', $csSize) + 2 * (strlen($who['callsign']) - 1)) / 2,
            $person !== '' ? $pdf->fitSize($person, 'Helvetica', 17, $maxW) * $pdf->textWidth($person, 'Helvetica', 1) / 2 : 0, 90);
        $off = min($textHalf + 40, $W / 2 - 95);
        foreach ([-1, 1] as $side) {
            $x0 = $cx + $side * $off;
            $at = fn(float $t) => [$x0 + $side * 16 * sin(M_PI * $t), 300 - 86 * $t];
            $prev = $at(0);
            for ($k = 1; $k <= 20; $k++) {
                $p = $at($k / 20);
                $pdf->line($prev[0], $prev[1], $p[0], $p[1], $metalDark, 1.3);
                $prev = $p;
            }
            for ($k = 0; $k < 8; $k++) {
                $t = 0.06 + $k * 0.115;
                [$x, $y] = $at($t);
                $theta = atan2(-86, $side * 16 * M_PI * cos(M_PI * $t));
                $len = 9.5 * (1 - 0.3 * $t);
                foreach ([-1, 1] as $j => $s) {
                    $a = $theta + $s * deg2rad(42);
                    $pdf->ellipse($x + cos($a) * $len, $y + sin($a) * $len, $len, $len * 0.38, rad2deg($a), $j ? $metal : $metalLight, $metalDark, 0.4);
                }
            }
            [$x, $y] = $at(1);
            $a = atan2(-86, $side * 16 * M_PI * cos(M_PI));
            $pdf->ellipse($x + cos($a) * 6, $y + sin($a) * 6, 6.5, 2.6, rad2deg($a), $metal, $metalDark, 0.4);
        }
    }

    $pdf->centered(350, $d['line1'], 'Times-Italic', 21, $ink, $maxW);
    $pdf->centered(386, $d['line2'], 'Helvetica-Bold', 28, $deep, $maxW);
    if ($d['sub'] !== '') {
        $pdf->centered(410, $d['sub'], 'Helvetica', 13, $muted, $maxW);
    }

    // Medalje med tallet (eller plassen).
    $mx = $W - 128;
    $my = $H - 132;
    $R = $tier >= 4 ? 48 : 46;
    if ($tier >= 2) {
        // Bånd under medaljen.
        foreach ([-1 => $deep, 1 => $accent] as $side => $col) {
            $f = fn(float $x) => $mx + $side * $x;
            $pdf->polygon([[$f(6), $my + 8], [$f(28), $my + 8], [$f(48), $my + 76], [$f(36), $my + 70], [$f(26), $my + 82]], $col);
        }
    }
    if ($tier >= 3) {
        if ($tier === 5) {
            $pdf->star($mx, $my, 36, $R + 14, $R + 6, $metalLight, null, 1, 5);
        }
        $pdf->star($mx, $my, [3 => 24, 4 => 30, 5 => 36][$tier], $R + 9, $R + 2.5, $metal, $metalDark, 0.5);
    }
    $pdf->circle($mx, $my, $R, $metalSoft, $metal, 3);
    $pdf->circle($mx, $my, $R - 7, null, $metal, 0.8);
    if ($tier >= 4) {
        for ($i = 0; $i < 30; $i++) {
            $a = 2 * M_PI * $i / 30;
            $pdf->circle($mx + ($R - 3.6) * cos($a), $my + ($R - 3.6) * sin($a), 0.9, $metal);
        }
    }
    $label = $tier >= 2 ? mb_strtoupper($name) : '';
    $size = $pdf->fitSize($d['badge'], 'Helvetica-Bold', 30, 62);
    $ny = $my + $size * 0.36 - ($label !== '' ? 4 : 0);
    $pdf->text($mx, $ny, $d['badge'], 'Helvetica-Bold', $size, $tier === 1 ? $deep : $metalDark, 'center');
    if ($label !== '') {
        $pdf->text($mx, $my + 25, $label, 'Helvetica-Bold', 7, $metalDark, 'center', 1.2);
    }
    if ($tier === 5 && $name === 'Diamant') {
        // Diamant på toppen av medaljen.
        $gy = $my - $R - 4;
        $pdf->polygon([[$mx - 19, $gy - 6], [$mx - 10, $gy - 17], [$mx + 10, $gy - 17], [$mx + 19, $gy - 6], [$mx, $gy + 17]], '#cdeef7', '#2f7f97', 1);
        $pdf->polygon([[$mx - 19, $gy - 6], [$mx + 19, $gy - 6], [$mx, $gy + 17]], '#9fd6e8');
        $pdf->polygon([[$mx - 7, $gy - 6], [$mx + 7, $gy - 6], [$mx, $gy + 17]], '#c4e9f4');
        $pdf->line($mx - 19, $gy - 6, $mx + 19, $gy - 6, '#2f7f97', 0.7);
        $pdf->line($mx - 5, $gy - 17, $mx - 7, $gy - 6, '#2f7f97', 0.5);
        $pdf->line($mx + 5, $gy - 17, $mx + 7, $gy - 6, '#2f7f97', 0.5);
        $pdf->polygon([[$mx - 19, $gy - 6], [$mx - 10, $gy - 17], [$mx + 10, $gy - 17], [$mx + 19, $gy - 6], [$mx, $gy + 17]], null, '#2f7f97', 1);
        $sparkle($mx + 12, $gy - 16, 8, '#ffffff');
    }

    // Glitter.
    if ($tier >= 4) {
        $spots = [
            [$mx - 66, $my - 52, 7], [$mx + 60, $my - 48, 5], [$mx + 68, $my + 22, 4],
            [$cx - $half - 100, 118, 6], [$cx + $half + 96, 126, 5], [$cx - $half - 80, 160, 3.5],
        ];
        if ($tier === 5) {
            $spots = array_merge($spots, [
                [$mx - 74, $my + 8, 4], [$mx - 30, $my - 74, 4.5], [$cx + $half + 70, 160, 3.5],
                [86, 120, 5], [$W - 92, 116, 6], [84, $H - 168, 5], [124, 236, 3.5], [$W - 120, 250, 4],
                [$W - 150, 196, 3], [160, 180, 3],
            ]);
        }
        foreach ($spots as $i => [$x, $y, $r]) {
            $r *= 1.5;
            $sparkle($x, $y, $r, $i % 3 === 1 ? $metalLight : $metal);
            $pdf->star($x, $y, 4, $r * 0.45, $r * 0.12, $i % 3 === 1 ? $metal : $metalLight, null, 1, 45);
            $pdf->circle($x, $y, $r * 0.12, '#ffffff');
        }
    }

    // Dato og kontroll nederst.
    $by = $H - 92;
    $pdf->line(110, $by, 330, $by, $tier === 1 ? $muted : $metal, 0.6);
    $pdf->text(220, $by + 16, $d['kind'] === 'aar' ? 'Året ' . $d['year'] : 'Oppnådd ' . diplom_dato($d['date']), 'Helvetica', 11, $ink, 'center');
    $pdf->text(220, $by + 30, 'Utstedt ' . diplom_dato(today_local()), 'Helvetica', 9, $muted, 'center');
    $pdf->text($cx + 20, $by + 16, 'Bygger på deltakerlistene på RingQSO.no', 'Helvetica', 9, $muted, 'center');
    $pdf->text($cx + 20, $by + 30, preg_replace('#^https?://#', '', site_url('diplom.php?kallesignal=' . rawurlencode($who['callsign']))), 'Helvetica', 9, $muted, 'center');

    return $pdf->output('Diplom ' . $who['callsign'] . ' - ' . $d['title']);
}

<?php
// Statistikk for alle ringer samlet (totaltall og mest aktive) og per ring: innsjekkinger per år og måned,
// flest ganger med, og største, minste og gjennomsnittlige ring.
// Bygger bare på deltakerlistene (kallesignaler). Rapportene er private og brukes ikke.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$today = today_local();
$thisYear = (int)substr($today, 0, 4);

/** Plassering med delt plass: alle som har like mange ganger som siste plass, kommer med (inntil 10). */
function top_callsigns(array $counts, int $places = 3): array
{
    uksort($counts, fn($a, $b) => [$counts[$b], $a] <=> [$counts[$a], $b]);
    $out = [];
    $rank = 0;
    $prev = null;
    foreach ($counts as $cs => $n) {
        $i = count($out) + 1;
        if ($n !== $prev) {
            $rank = $i;
            $prev = $n;
        }
        if ($rank > $places || $i > 10) {
            break;
        }
        $out[] = ['rank' => $rank, 'callsign' => $cs, 'n' => $n];
    }
    return $out;
}

function fmt_avg(float $x): string
{
    return number_format($x, 1, ',', '');
}

// Kallesignalet som lenke til QRZ.com-siden i ny fane.
function qrz_link(string $callsign): string
{
    $base = base_callsign($callsign);
    return '<a class="qrz" href="https://www.qrz.com/db/' . rawurlencode($base) . '" target="_blank" rel="noopener" title="Åpne '
        . h($base) . ' på QRZ.com"><b>' . h($callsign) . '</b></a>';
}

/** $extra: tillegg etter antallet per kallesignal, f.eks. hvilken måned rekorden ble satt. */
function top_list(array $rows, string $empty, string $one = 'gang', string $many = 'ganger', array $extra = []): void
{
    if (!$rows) {
        echo '<p class="empty pad">' . h($empty) . '</p>';
        return;
    }
    echo '<ol class="top3">';
    foreach ($rows as $r) {
        echo '<li class="place-' . $r['rank'] . '"><span class="rank">' . $r['rank'] . '</span>' . qrz_link($r['callsign']) . '<span class="meta">'
            . $r['n'] . ' ' . ($r['n'] === 1 ? $one : $many) . (isset($extra[$r['callsign']]) ? ' · ' . h($extra[$r['callsign']]) : '')
            . '</span></li>';
    }
    echo '</ol>';
}

function month_label(string $ym, bool $short = false): string
{
    $m = MONTHS[(int)substr($ym, 5, 2) - 1];
    return ($short && strlen($m) > 4 ? substr($m, 0, 3) . '.' : $m) . ' ' . substr($ym, 0, 4);
}

/** Lengste rekke ringer på rad per kallesignal. $byRing: ring => [dato => [kallesignal => true]] sortert på dato. */
function streaks(array $byRing): array
{
    $best = [];
    foreach ($byRing as $dates) {
        $run = [];
        foreach ($dates as $calls) {
            $next = [];
            foreach ($calls as $cs => $_) {
                $next[$cs] = ($run[$cs] ?? 0) + 1;
                $best[$cs] = max($best[$cs] ?? 0, $next[$cs]);
            }
            $run = $next;
        }
    }
    return $best;
}

/** Rekord per kallesignal: flest innsjekkinger på én kalendermåned (den første måneden ved likt).
 *  $months: 'ÅÅÅÅ-MM' => [kallesignal => antall]. Gir [antall per kallesignal, måned per kallesignal]. */
function month_record(array $months): array
{
    ksort($months);
    $rec = $when = [];
    foreach ($months as $ym => $counts) {
        foreach ($counts as $cs => $n) {
            if ($n > ($rec[$cs] ?? 0)) {
                $rec[$cs] = $n;
                $when[$cs] = month_label($ym, true);
            }
        }
    }
    return [$rec, $when];
}

$thisMonth = substr($today, 0, 7);
$prevMonth = (new DateTimeImmutable($thisMonth . '-01'))->modify('-1 month')->format('Y-m');

$ring = isset($_GET['id']) ? find_ring((int)$_GET['id']) : null;

// ---------- Oversikt over alle ringer ----------
if (!$ring) {
    if (isset($_GET['id'])) {
        http_response_code(404);
    }
    $rows = q('SELECT r.id, r.name, r.freq_mhz, r.mode, r.weekdays, r.one_day, r.valid_from,
                      COUNT(DISTINCT s.id) AS held, COUNT(p.id) AS checkins,
                      COUNT(DISTINCT CASE WHEN YEAR(s.date) = ? THEN s.id END) AS held_year,
                      SUM(YEAR(s.date) = ?) AS checkins_year, MAX(s.date) AS last_date
               FROM rings r
               LEFT JOIN ring_sessions s ON s.ring_id = r.id AND s.date <= ?
               LEFT JOIN participants p ON p.session_id = s.id
               WHERE r.kopa = 0
               GROUP BY r.id
               HAVING checkins > 0 OR r.weekdays <> 0 OR (r.one_day = 1 AND r.valid_from >= ?)
               ORDER BY checkins_year DESC, checkins DESC, r.name', [$thisYear, $thisYear, $today, $today])->fetchAll();

    // Totaltall for alle ringer. En innsjekking er én QSO; /P, /M o.l. regnes som samme kallesignal.
    $sess = [];
    // KOPA har egne poeng og egen statistikk (kopa.php), så de telles ikke her.
    foreach (q('SELECT s.id, s.ring_id, s.date, p.callsign FROM ring_sessions s JOIN participants p ON p.session_id = s.id
                JOIN rings r ON r.id = s.ring_id
                WHERE s.date <= ? AND r.kopa = 0 ORDER BY s.ring_id, s.date', [$today]) as $row) {
        $sess[$row['id']] ??= ['ring' => (int)$row['ring_id'], 'date' => $row['date'], 'calls' => []];
        $sess[$row['id']]['calls'][base_callsign($row['callsign'])] = true;
    }
    $byRing = [];
    $months = [];  // 'ÅÅÅÅ-MM' => [kallesignal => antall]
    $bigRows = [];
    foreach ($sess as $S) {
        $byRing[$S['ring']][$S['date']] = $S['calls'];
        $ym = substr($S['date'], 0, 7);
        foreach ($S['calls'] as $cs => $_) {
            $months[$ym][$cs] = ($months[$ym][$cs] ?? 0) + 1;
        }
    }
    [$monthRec, $monthRecWhen] = month_record($months);
    // Største ringer: de fem gjennomføringene med flest deltakere (ved likt antall vises de nyeste).
    $big = $sess;
    uasort($big, fn($a, $b) => [count($b['calls']), $b['date']] <=> [count($a['calls']), $a['date']]);
    $rank = 0;
    $prev = null;
    foreach ($big as $S) {
        $i = count($bigRows) + 1;
        $n = count($S['calls']);
        if ($n !== $prev) {
            $rank = $i;
            $prev = $n;
        }
        if ($i > 5) {
            break;
        }
        $bigRows[] = ['rank' => $rank, 'n' => $n] + $S;
    }
    $ringNames = array_column($rows, 'name', 'id');
    $tot = ['checkins' => 0, 'held' => count($sess), 'calls' => [], 'rings' => [], 'max' => null,
            'year_checkins' => 0, 'year_held' => 0, 'year_calls' => [], 'days' => array_fill(0, 7, 0)];
    $callRings = [];
    foreach ($sess as $sid => $S) {
        $n = count($S['calls']);
        $inYear = (int)substr($S['date'], 0, 4) === $thisYear;
        $tot['checkins'] += $n;
        $tot['rings'][$S['ring']] = true;
        $tot['days'][(int)(new DateTimeImmutable($S['date']))->format('N') - 1] += $n;
        if ($tot['max'] === null || $n > $tot['max']['n']) {
            $tot['max'] = ['n' => $n, 'ring' => $S['ring'], 'date' => $S['date']];
        }
        if ($inYear) {
            $tot['year_checkins'] += $n;
            $tot['year_held']++;
        }
        foreach ($S['calls'] as $cs => $_) {
            $tot['calls'][$cs] = ($tot['calls'][$cs] ?? 0) + 1;
            $callRings[$cs][$S['ring']] = true;
            if ($inYear) {
                $tot['year_calls'][$cs] = ($tot['year_calls'][$cs] ?? 0) + 1;
            }
        }
    }
    $busyDay = $tot['checkins'] ? array_search(max($tot['days']), $tot['days'], true) : null;

    page_head('Statistikk', 'statistikk');
    ?>
  <section class="place">
    <h2>Statistikk</h2>
    <span class="meta">Alle ringer samlet og innsjekkinger per ring. Velg en ring for å se mer. KOPA har egen statistikk.</span>
    <span class="btns"><a class="btn" href="diplom.php">Diplomer</a> <a class="btn" href="kopa.php">KOPA</a></span>
  </section>
  <?php if (!$rows): ?>
    <p class="empty">Ingen ringer ennå.</p>
  <?php else: ?>
  <?php if ($sess): ?>
  <section class="tiles">
    <div class="tile hero">
      <span class="lbl">QSO-er totalt</span>
      <span class="num"><?= $tot['checkins'] ?></span>
      <span class="sub"><?= $tot['year_checkins'] ?> i <?= $thisYear ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Ringer holdt</span>
      <span class="num"><?= $tot['held'] ?></span>
      <span class="sub"><?= $tot['year_held'] ?> i <?= $thisYear ?> · snitt <?= fmt_avg($tot['checkins'] / $tot['held']) ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Ulike ringer</span>
      <span class="num"><?= count($tot['rings']) ?></span>
      <span class="sub">med innsjekkinger</span>
    </div>
    <div class="tile">
      <span class="lbl">Ulike kallesignal</span>
      <span class="num"><?= count($tot['calls']) ?></span>
      <span class="sub"><?= count($tot['year_calls']) ?> i <?= $thisYear ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Rekord</span>
      <span class="num"><?= $tot['max']['n'] ?></span>
      <span class="sub"><a href="ring.php?id=<?= $tot['max']['ring'] ?>&amp;dato=<?= h($tot['max']['date']) ?>"><?= h($ringNames[$tot['max']['ring']] ?? 'Ring') ?></a>, <?= h(format_day(new DateTimeImmutable($tot['max']['date']))) ?> <?= substr($tot['max']['date'], 0, 4) ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Travleste ukedag</span>
      <span class="num"><?= h(ucfirst(WEEKDAYS[$busyDay])) ?></span>
      <span class="sub"><?= $tot['days'][$busyDay] ?> QSO-er</span>
    </div>
  </section>

  <div class="stat-grid">
    <section class="panel">
      <div class="panel-head"><h2>Mest aktive totalt</h2></div>
      <?php top_list(top_callsigns($tot['calls'], 5), ''); ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Mest aktive <?= $thisYear ?></h2></div>
      <?php top_list(top_callsigns($tot['year_calls'], 5), 'Ingen innsjekkinger i ' . $thisYear . '.'); ?>
    </section>
    <?php if (count($tot['rings']) > 1): ?>
    <section class="panel">
      <div class="panel-head"><h2>Med i flest ulike ringer</h2></div>
      <?php top_list(top_callsigns(array_map('count', $callRings), 5), '', 'ring', 'ringer'); ?>
    </section>
    <?php endif; ?>
    <section class="panel">
      <div class="panel-head"><h2>Flest innsjekk i <?= h(month_label($thisMonth)) ?></h2></div>
      <?php top_list(top_callsigns($months[$thisMonth] ?? [], 5), 'Ingen innsjekkinger i ' . month_label($thisMonth) . ' ennå.'); ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Flest innsjekk i <?= h(month_label($prevMonth)) ?></h2></div>
      <?php top_list(top_callsigns($months[$prevMonth] ?? [], 5), 'Ingen innsjekkinger i ' . month_label($prevMonth) . '.'); ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Flest innsjekk på én måned</h2></div>
      <?php top_list(top_callsigns($monthRec, 5), '', 'gang', 'ganger', $monthRecWhen); ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Flest ringer på rad</h2></div>
      <?php top_list(top_callsigns(streaks($byRing), 5), '', 'ring', 'ringer'); ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Største ringer</h2></div>
      <ol class="top3">
        <?php foreach ($bigRows as $r): ?>
        <li class="place-<?= $r['rank'] ?>"><span class="rank"><?= $r['rank'] ?></span><span><a href="ring.php?id=<?= $r['ring'] ?>&amp;dato=<?= h($r['date']) ?>"><?= h($ringNames[$r['ring']] ?? 'Ring') ?></a><span class="when"><?= h(format_day(new DateTimeImmutable($r['date']))) ?> <?= substr($r['date'], 0, 4) ?></span></span><span class="meta"><?= $r['n'] ?> deltakere</span></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>
  <?php endif; ?>
  <section class="panel">
    <div class="scroll">
      <table class="plist series">
        <thead><tr><th>Ring</th><th class="num">Ringer i år</th><th class="num">Innsjekk i år</th><th class="num">Innsjekk totalt</th><th>Sist holdt</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr<?= ring_running($r) ? '' : ' class="stopped"' ?>>
            <th><a class="name" href="statistikk.php?id=<?= (int)$r['id'] ?>"><?= h($r['name']) ?></a><small><?= h(format_freq($r['freq_mhz'])) ?> · <?= h($r['mode']) ?></small></th>
            <td class="num mono"><?= (int)$r['held_year'] ?></td>
            <td class="num mono"><?= (int)$r['checkins_year'] ?></td>
            <td class="num mono"><?= (int)$r['checkins'] ?></td>
            <td><?= $r['last_date'] && (int)$r['checkins'] > 0 ? h(format_day(new DateTimeImmutable($r['last_date']))) . ' ' . substr($r['last_date'], 0, 4) : '–' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif;
    page_foot();
    exit;
}

// ---------- Én ring ----------
// En gjennomføring teller når noen har sjekket inn. /P, /M o.l. regnes som samme kallesignal.
$sessions = [];
foreach (q('SELECT s.id, s.date, p.callsign FROM ring_sessions s JOIN participants p ON p.session_id = s.id
            WHERE s.ring_id = ? AND s.date <= ? ORDER BY s.date', [$ring['id'], $today]) as $row) {
    $sessions[$row['date']][base_callsign($row['callsign'])] = true;
}

$years = [];
$allCounts = [];
foreach ($sessions as $date => $calls) {
    $y = (int)substr($date, 0, 4);
    $n = count($calls);
    $years[$y] ??= ['held' => 0, 'checkins' => 0, 'calls' => [], 'max' => null, 'min' => null, 'months' => array_fill(1, 12, 0)];
    $Y = &$years[$y];
    $Y['held']++;
    $Y['checkins'] += $n;
    $Y['months'][(int)substr($date, 5, 2)] += $n;
    if ($Y['max'] === null || $n > $Y['max'][1]) $Y['max'] = [$date, $n];
    if ($Y['min'] === null || $n < $Y['min'][1]) $Y['min'] = [$date, $n];
    foreach ($calls as $cs => $_) {
        $Y['calls'][$cs] = ($Y['calls'][$cs] ?? 0) + 1;
        $allCounts[$cs] = ($allCounts[$cs] ?? 0) + 1;
    }
    unset($Y);
}
krsort($years);

$ringMonths = [];
foreach ($sessions as $date => $calls) {
    foreach ($calls as $cs => $_) {
        $ringMonths[substr($date, 0, 7)][$cs] = ($ringMonths[substr($date, 0, 7)][$cs] ?? 0) + 1;
    }
}
[$ringMonthRec, $ringMonthRecWhen] = month_record($ringMonths);

$year = (int)($_GET['ar'] ?? $thisYear);
if ($year !== $thisYear && !isset($years[$year])) {
    $year = $thisYear;
}
$Y = $years[$year] ?? null;
$last = $years[$year - 1] ?? null;

$totalHeld = count($sessions);
$totalCheckins = array_sum(array_map('count', $sessions));
$maxAll = $minAll = null;
foreach ($sessions as $date => $calls) {
    $n = count($calls);
    if ($maxAll === null || $n > $maxAll[1]) $maxAll = [$date, $n];
    if ($minAll === null || $n < $minAll[1]) $minAll = [$date, $n];
}

$dayLink = fn(array $m) => '<a href="ring.php?id=' . (int)$ring['id'] . '&amp;dato=' . h($m[0]) . '">'
    . h(format_day(new DateTimeImmutable($m[0]))) . ' ' . substr($m[0], 0, 4) . '</a>';

page_head('Statistikk · ' . $ring['name'], 'statistikk');
?>
  <section class="place">
    <h2><?= h($ring['name']) ?></h2>
    <span class="meta">Statistikk · <?= h(format_freq($ring['freq_mhz'])) ?> · <?= h($ring['mode']) ?></span>
    <a class="btn ghost" href="ring.php?id=<?= (int)$ring['id'] ?>">Til ringen</a>
    <a class="btn ghost" href="diplom.php">Diplomer</a>
  </section>

  <?php if (!$sessions): ?>
    <p class="empty">Ingen har sjekket inn i denne ringen ennå. Statistikken kommer når ringen har vært holdt.</p>
  <?php else: ?>

  <?php if (count($years) > 1 || !isset($years[$thisYear])): ?>
  <nav class="years row" aria-label="Velg år">
    <?php foreach (array_unique(array_merge([$thisYear], array_keys($years))) as $y): ?>
      <a class="btn mini<?= $y === $year ? '' : ' ghost' ?>" href="?id=<?= (int)$ring['id'] ?>&amp;ar=<?= $y ?>"<?= $y === $year ? ' aria-current="page"' : '' ?>><?= $y ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <section class="tiles">
    <div class="tile hero">
      <span class="lbl">Innsjekkinger <?= $year ?></span>
      <span class="num"><?= $Y['checkins'] ?? 0 ?></span>
      <span class="sub"><?php if ($last): ?><?= $last['checkins'] ?> i <?= $year - 1 ?><?php else: ?>Ingen i <?= $year - 1 ?><?php endif; ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Ringer holdt <?= $year ?></span>
      <span class="num"><?= $Y['held'] ?? 0 ?></span>
      <span class="sub"><?= $last['held'] ?? 0 ?> i <?= $year - 1 ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Ulike kallesignal <?= $year ?></span>
      <span class="num"><?= $Y ? count($Y['calls']) : 0 ?></span>
      <span class="sub"><?= $last ? count($last['calls']) : 0 ?> i <?= $year - 1 ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Snitt per ring <?= $year ?></span>
      <span class="num"><?= $Y ? fmt_avg($Y['checkins'] / $Y['held']) : '–' ?></span>
      <span class="sub">deltakere</span>
    </div>
    <div class="tile">
      <span class="lbl">Flest deltakere <?= $year ?></span>
      <span class="num"><?= $Y ? $Y['max'][1] : '–' ?></span>
      <span class="sub"><?= $Y ? $dayLink($Y['max']) : '&nbsp;' ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Færrest deltakere <?= $year ?></span>
      <span class="num"><?= $Y ? $Y['min'][1] : '–' ?></span>
      <span class="sub"><?= $Y ? $dayLink($Y['min']) : '&nbsp;' ?></span>
    </div>
  </section>

  <div class="stat-grid">
    <section class="panel">
      <div class="panel-head"><h2>Flest ganger med <?= $year ?></h2></div>
      <?php top_list($Y ? top_callsigns($Y['calls']) : [], 'Ingen innsjekkinger i ' . $year . '.'); ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Flest ganger med totalt</h2></div>
      <?php top_list(top_callsigns($allCounts), ''); ?>
    </section>
    <?php if ($year === $thisYear): ?>
    <section class="panel">
      <div class="panel-head"><h2>Flest ganger med i <?= h(month_label($thisMonth)) ?></h2></div>
      <?php top_list(top_callsigns($ringMonths[$thisMonth] ?? []), 'Ingen innsjekkinger i ' . month_label($thisMonth) . ' ennå.'); ?>
    </section>
    <?php endif; ?>
    <section class="panel">
      <div class="panel-head"><h2>Flest ganger på én måned</h2></div>
      <?php top_list(top_callsigns($ringMonthRec), '', 'gang', 'ganger', $ringMonthRecWhen); ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Flest ringer på rad</h2></div>
      <?php top_list(top_callsigns(streaks([$sessions])), '', 'ring', 'ringer'); ?>
    </section>
  </div>

  <?php if ($Y):
      $peak = max($Y['months']); ?>
  <section class="panel">
    <div class="panel-head"><h2>Innsjekkinger per måned <?= $year ?></h2></div>
    <div class="bars pad" role="img" aria-label="Innsjekkinger per måned i <?= $year ?>">
      <?php foreach ($Y['months'] as $m => $n):
          $future = $year === $thisYear && $m > (int)substr($today, 5, 2); ?>
        <div class="bar<?= $future ? ' future' : '' ?>" title="<?= h(ucfirst(MONTHS[$m - 1])) ?>: <?= $n ?> innsjekkinger">
          <?php $pct = $peak ? round($n / $peak * 100, 1) : 0; ?>
          <span class="plot"><span class="col" style="height: <?= $pct ?>%"></span><span class="v" style="bottom: <?= $pct ?>%"><?= $n ?: '' ?></span></span>
          <span class="m"><?= h(substr(MONTHS[$m - 1], 0, 3)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="panel">
    <div class="panel-head"><h2>År for år</h2></div>
    <div class="scroll">
      <table class="plist series">
        <thead><tr><th>År</th><th class="num">Ringer</th><th class="num">Innsjekk</th><th class="num">Ulike</th><th class="num">Snitt</th><th class="num">Flest</th><th class="num">Færrest</th></tr></thead>
        <tbody>
        <?php foreach ($years as $y => $r): ?>
          <tr>
            <th><a class="name" href="?id=<?= (int)$ring['id'] ?>&amp;ar=<?= $y ?>"><?= $y ?></a></th>
            <td class="num mono"><?= $r['held'] ?></td>
            <td class="num mono"><?= $r['checkins'] ?></td>
            <td class="num mono"><?= count($r['calls']) ?></td>
            <td class="num mono"><?= fmt_avg($r['checkins'] / $r['held']) ?></td>
            <td class="num mono"><?= $r['max'][1] ?></td>
            <td class="num mono"><?= $r['min'][1] ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (count($years) > 1): ?>
          <tr class="total">
            <th>Totalt</th>
            <td class="num mono"><?= $totalHeld ?></td>
            <td class="num mono"><?= $totalCheckins ?></td>
            <td class="num mono"><?= count($allCounts) ?></td>
            <td class="num mono"><?= fmt_avg($totalCheckins / $totalHeld) ?></td>
            <td class="num mono"><?= $maxAll[1] ?></td>
            <td class="num mono"><?= $minAll[1] ?></td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
  <p class="hint">Statistikken bygger bare på hvem som sjekket inn. Rapportene er private og er ikke med. LA1ABC/P og LA1ABC regnes som samme kallesignal.</p>
  <?php endif; ?>
<?php
page_foot();

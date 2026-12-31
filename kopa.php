<?php
// KOPA-statistikk (Kom Og Prøv Amatørradio): poengene som er lagret når KOPA-aktivitetene ble avsluttet (kopa_scores),
// topplister for radioamatører og rekrutter, tidligere KOPA-aktiviteter og diplomer.
// ?hvem=<kallesignal eller navn> viser poeng og diplomer for én, &last_ned=<nøkkel> gir diplomet som PDF.
// Åpen for alle, som statistikken. Poengreglene står i inc/kopa.php.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/kopa.php';
require_once __DIR__ . '/inc/diplom.php';

$input = trim((string)($_GET['hvem'] ?? ''));
$res = $input !== '' ? kopa_person(mb_substr($input, 0, 80)) : null;

if ($res && isset($_GET['last_ned'])) {
    $d = $res['diplomas'][(string)$_GET['last_ned']] ?? null;
    if (!$d) {
        http_response_code(404);
        exit('Fant ikke diplomet.');
    }
    $pdf = diploma_pdf(['callsign' => $res['who'], 'name' => $res['name'], 'qth' => ''], $d);
    $file = 'kopa-diplom-' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $res['who']) . '-' . $d['key'] . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (isset($_GET['vis']) ? 'inline' : 'attachment') . '; filename="' . $file . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0');
    echo $pdf;
    exit;
}

// Poeng per kallesignal (kontakter og ansvarlig operatør samlet, LA1ABC/P = LA1ABC), per klubbstasjon og per rekrutt.
$calls = [];
foreach (q("SELECT who, SUM(points) AS points, SUM(contacts) AS contacts FROM kopa_scores WHERE kind = 'call' AND role <> 'klubb' GROUP BY who") as $r) {
    $calls[$r['who']] = ['points' => (int)$r['points'], 'contacts' => (int)$r['contacts']];
}
$clubs = [];
foreach (q("SELECT who, SUM(points) AS points, COUNT(*) AS n FROM kopa_scores WHERE kind = 'call' AND role = 'klubb' GROUP BY who") as $r) {
    $clubs[$r['who']] = ['points' => (int)$r['points'], 'contacts' => 0, 'n' => (int)$r['n']];
}
$recruits = [];
foreach (q("SELECT who, points, contacts FROM kopa_scores WHERE kind = 'recruit'") as $r) {
    $k = kopa_recruit_key($r['who']);
    $recruits[$k] ??= ['who' => $r['who'], 'points' => 0, 'contacts' => 0];
    $recruits[$k]['points'] += (int)$r['points'];
    $recruits[$k]['contacts'] += (int)$r['contacts'];
}

// Tidligere KOPA-aktiviteter, nyeste først.
$held = q("SELECT s.id, s.date, s.ring_id, s.kopa_club, r.name,
                  (SELECT GROUP_CONCAT(DISTINCT p.kopa_operator ORDER BY p.kopa_operator SEPARATOR ',') FROM participants p WHERE p.session_id = s.id AND p.kopa_operator <> '') AS operators,
                  (SELECT COUNT(*) FROM participants p WHERE p.session_id = s.id) AS contacts,
                  (SELECT COUNT(DISTINCT p.kopa_recruit) FROM participants p WHERE p.session_id = s.id AND p.kopa_recruit <> '') AS recruits,
                  (SELECT COALESCE(SUM(k.points), 0) FROM kopa_scores k WHERE k.session_id = s.id AND k.kind = 'call' AND k.role = 'kontakt') AS points
           FROM ring_sessions s JOIN rings r ON r.id = s.ring_id
           WHERE r.kopa = 1 AND s.status = 'avsluttet'
           ORDER BY s.date DESC, s.start_time DESC")->fetchAll();

/** De $n beste etter poeng (delt plass ved like mange poeng). $rows: [navn => ['points', 'contacts']]. */
function kopa_top(array $rows, int $n = 10): array
{
    uksort($rows, fn($a, $b) => [$rows[$b]['points'], $a] <=> [$rows[$a]['points'], $b]);
    $out = [];
    $rank = 0;
    $prev = null;
    foreach ($rows as $who => $r) {
        $i = count($out) + 1;
        if ($i > $n) {
            break;
        }
        if ($r['points'] !== $prev) {
            $rank = $i;
            $prev = $r['points'];
        }
        $out[] = ['rank' => $rank, 'who' => (string)$who] + $r;
    }
    return $out;
}

$link = fn(string $who) => 'kopa.php?' . http_build_query(['hvem' => $who]);
$dl = fn(array $d, bool $view = false) => 'kopa.php?' . http_build_query(['hvem' => $res['who'], 'last_ned' => $d['key']] + ($view ? ['vis' => 1] : []));
$chip = fn(array $d) => $d['tier_name'] !== '' ? ' <span class="niva niva-' . (int)$d['tier'] . ' niva-' . h(strtolower(strtr($d['tier_name'], ['ø' => 'o']))) . '">' . h($d['tier_name']) . '</span>' : '';
const KOPA_ROLE_LABEL = ['kontakt' => 'Kontakter med klubbstasjonen', 'klubb' => 'Klubbkallesignal', 'operator' => 'Ansvarlig operatør', 'rekrutt' => 'Kontakter som rekrutt'];

page_head('KOPA', 'statistikk');
?>
  <section class="place">
    <h2>KOPA</h2>
    <span class="meta">Kom Og Prøv Amatørradio: poeng og diplomer fra rekrutteringsaktivitetene. Poengene lagres når en KOPA avsluttes. LA1ABC, LA1ABC/P og LA1ABC/M får felles poengsum.</span>
    <span class="btns"><a class="btn ghost" href="statistikk.php">Til statistikken</a> <a class="btn ghost" href="diplom.php">Diplomer</a></span>
  </section>

  <form class="row diplom-form" method="get" action="kopa.php">
    <label for="hvem" class="lbl">Navn eller kallesignal</label>
    <input type="text" id="hvem" name="hvem" value="<?= h($input) ?>" autocomplete="off" spellcheck="false" required maxlength="80" placeholder="Navnet ditt som rekrutt, eller kallesignalet ditt">
    <button type="submit">Vis poeng og diplomer</button>
  </form>

  <?php if ($res && !$res['activities']): ?>
    <p class="empty"><?= h($res['who']) ?> har ingen KOPA-poeng ennå.<?= $res['kind'] === 'recruit' ? ' Skriv navnet slik det står i deltakerlisten, eller et kallesignal.' : '' ?></p>
  <?php elseif ($res): ?>
  <section class="tiles">
    <div class="tile hero">
      <span class="lbl"><?= h($res['who']) ?><?= $res['kind'] === 'recruit' ? ' · rekrutt' : '' ?></span>
      <span class="num"><?= h(kopa_num($res['points'])) ?></span>
      <span class="sub">poeng<?= isset($res['next']['poeng']) ? ' · ' . h(kopa_num($res['next']['poeng']['left'])) . ' igjen til diplom for ' . h(kopa_num($res['next']['poeng']['goal'])) : '' ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Kontakter</span>
      <span class="num"><?= (int)$res['contacts'] ?></span>
      <span class="sub"><?= isset($res['next']['kontakter']) ? h($res['next']['kontakter']['left'] . ' igjen til diplom for ' . $res['next']['kontakter']['goal']) : ($res['kind'] === 'call' ? 'med klubbstasjoner' : 'alle nådd') ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Aktiviteter</span>
      <span class="num"><?= (int)$res['activities'] ?></span>
      <span class="sub">KOPA</span>
    </div>
  </section>

  <div class="stat-grid">
    <section class="panel">
      <div class="panel-head"><h2>Poengene</h2></div>
      <ol class="top3">
        <?php foreach ($res['roles'] as $role => $p): ?>
        <li><span><?= h(KOPA_ROLE_LABEL[$role] ?? $role) ?></span><span class="meta"><?= h(kopa_num($p)) ?> poeng</span></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>

  <section class="panel">
    <div class="panel-head"><h2>Diplomer</h2><span class="meta">For <?= h(implode(', ', array_map('kopa_num', KOPA_DIPLOM_POENG))) ?> poeng<?= $res['kind'] === 'recruit' ? ' og ' . h(implode(', ', KOPA_DIPLOM_KONTAKTER)) . ' QSO-er' : '' ?></span></div>
    <?php if (!$res['diplomas']): ?>
      <p class="empty pad">Ingen diplomer ennå.</p>
    <?php else: ?>
    <div class="scroll">
      <table class="plist series diplomer">
        <thead><tr><th>Diplom</th><th>Oppnådd</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach (array_reverse($res['diplomas']) as $d): ?>
          <tr>
            <td><b><?= h($d['title']) ?></b><?= $chip($d) ?></td>
            <td><?= h(diplom_dato($d['date'])) ?></td>
            <td class="act"><a class="btn mini" href="<?= h($dl($d)) ?>" download>Last ned PDF</a> <a class="btn mini ghost" href="<?= h($dl($d, true)) ?>" target="_blank" rel="noopener">Vis</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (!$held): ?>
    <p class="empty">Ingen KOPA-aktiviteter er avsluttet ennå. Lag en med «Ny ring» og kryss av for KOPA.</p>
  <?php else: ?>
  <section class="tiles">
    <div class="tile hero">
      <span class="lbl">KOPA holdt</span>
      <span class="num"><?= count($held) ?></span>
      <span class="sub"><?= h(kopa_num(array_sum(array_column($calls, 'points')) + array_sum(array_column($clubs, 'points')))) ?> poeng delt ut</span>
    </div>
    <div class="tile">
      <span class="lbl">Kontakter</span>
      <span class="num"><?= array_sum(array_map('intval', array_column($held, 'contacts'))) ?></span>
      <span class="sub">totalt</span>
    </div>
    <div class="tile">
      <span class="lbl">Rekrutter</span>
      <span class="num"><?= count($recruits) ?></span>
      <span class="sub">ulike navn</span>
    </div>
    <div class="tile">
      <span class="lbl">Klubbstasjoner</span>
      <span class="num"><?= count($clubs) ?></span>
      <span class="sub">med poeng</span>
    </div>
    <div class="tile">
      <span class="lbl">Radioamatører</span>
      <span class="num"><?= count($calls) ?></span>
      <span class="sub">med poeng</span>
    </div>
  </section>

  <div class="stat-grid">
    <section class="panel">
      <div class="panel-head"><h2>Flest poeng, radioamatører</h2></div>
      <ol class="top3">
        <?php foreach (kopa_top($calls) as $r): ?>
        <li class="place-<?= $r['rank'] ?>"><span class="rank"><?= $r['rank'] ?></span><a href="<?= h($link($r['who'])) ?>"><b><?= h($r['who']) ?></b></a><span class="meta"><?= h(kopa_num($r['points'])) ?> poeng<?= $r['contacts'] ? ' · ' . $r['contacts'] . ' ' . ($r['contacts'] === 1 ? 'kontakt' : 'kontakter') : '' ?></span></li>
        <?php endforeach; ?>
      </ol>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Flest poeng, klubbstasjoner</h2></div>
      <?php $top = kopa_top($clubs); if (!$top): ?>
        <p class="empty pad">Ingen klubbstasjoner er ført på en KOPA ennå.</p>
      <?php else: ?>
      <ol class="top3">
        <?php foreach ($top as $r): ?>
        <li class="place-<?= $r['rank'] ?>"><span class="rank"><?= $r['rank'] ?></span><a href="<?= h($link($r['who'])) ?>"><b><?= h($r['who']) ?></b></a><span class="meta"><?= h(kopa_num($r['points'])) ?> poeng · <?= $r['n'] ?> KOPA</span></li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Flest poeng, rekrutter</h2></div>
      <?php $top = kopa_top(array_column($recruits, null, 'who')); if (!$top): ?>
        <p class="empty pad">Ingen rekrutter er ført på kontaktene ennå.</p>
      <?php else: ?>
      <ol class="top3">
        <?php foreach ($top as $r): ?>
        <li class="place-<?= $r['rank'] ?>"><span class="rank"><?= $r['rank'] ?></span><a href="<?= h($link($r['who'])) ?>"><b><?= h($r['who']) ?></b></a><span class="meta"><?= h(kopa_num($r['points'])) ?> poeng · <?= $r['contacts'] ?> QSO<?= $r['contacts'] === 1 ? '' : '-er' ?></span></li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>
  </div>

  <section class="panel">
    <div class="panel-head"><h2>Tidligere KOPA-aktiviteter</h2></div>
    <div class="scroll">
      <table class="plist series">
        <thead><tr><th>Dato</th><th>Aktivitet</th><th>Klubb</th><th>Ansvarlig operatør</th><th class="num">Kontakter</th><th class="num">Rekrutter</th><th class="num">Poeng</th></tr></thead>
        <tbody>
        <?php foreach ($held as $s): ?>
          <tr>
            <td><?= h(format_day(new DateTimeImmutable($s['date']))) ?> <?= substr($s['date'], 0, 4) ?></td>
            <th><a class="name" href="ring.php?id=<?= (int)$s['ring_id'] ?>&amp;dato=<?= h($s['date']) ?>"><?= h($s['name']) ?></a></th>
            <td class="mono"><?= $s['kopa_club'] ? '<a href="' . h($link($s['kopa_club'])) . '">' . h($s['kopa_club']) . '</a>' : '–' ?></td>
            <td class="mono"><?= $s['operators'] ? implode(', ', array_map(fn($op) => '<a href="' . h($link($op)) . '">' . h($op) . '</a>', explode(',', $s['operators']))) : '–' ?></td>
            <td class="num mono"><?= (int)$s['contacts'] ?></td>
            <td class="num mono"><?= (int)$s['recruits'] ?></td>
            <td class="num mono"><?= h(kopa_num((int)$s['points'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <section class="panel">
    <div class="panel-head"><h2>Slik regnes poengene</h2></div>
    <div class="pad">
      <p>Hver kontakt gir 1 poeng per 10 km fra klubbstasjonen (minst 1 poeng), ganget med <?= h('1 for LA1ABC, ' . KOPA_SUFFIX_FACTOR['M'] . ' for /M, ' . KOPA_SUFFIX_FACTOR['P'] . ' for /P, ' . KOPA_SUFFIX_FACTOR['MM'] . ' for /MM og ' . KOPA_SUFFIX_FACTOR['AM'] . ' for /AM') ?>. Svarer samme stasjon flere rekrutter, får den poeng for hver kontakt. Rekrutten får poengene for kontaktene sine.</p>
      <p>Klubbkallesignalet får <?= h(kopa_num(KOPA_CLUB_POINTS)) ?> poeng per aktivitet, og den ansvarlige operatøren <?= h(kopa_num(KOPA_OPERATOR_POINTS_PER_QUARTER)) ?> poeng per påbegynte kvarter, regnet fra første loggede kontakt til aktiviteten avsluttes. Bytter dere ansvarlig operatør underveis, får hver tiden fra sine kontakter fram til neste kontakt.</p>
    </div>
  </section>
<?php
page_foot();

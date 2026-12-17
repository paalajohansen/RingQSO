<?php
// Diplomer: skriv et kallesignal og få en oversikt over diplomene det har oppnådd, med nedlasting som PDF.
// Åpen for alle, som statistikken. Bygger bare på deltakerlistene, aldri på rapportene.
// ?kallesignal=LA1ABC viser oversikten, &last_ned=<nøkkel> gir diplomet som PDF (regnes ut på nytt, så det kan ikke lages falske).
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/diplom.php';

$u = current_user();
$input = normalize_callsign((string)($_GET['kallesignal'] ?? ''));
$error = null;
$res = null;
if ($input !== '') {
    if (!valid_callsign($input)) {
        $error = 'Det ser ikke ut som et kallesignal.';
    } else {
        $res = diplomas_for($input);
    }
}

if ($res && isset($_GET['last_ned'])) {
    $d = $res['diplomas'][(string)$_GET['last_ned']] ?? null;
    if (!$d) {
        http_response_code(404);
        exit('Fant ikke diplomet.');
    }
    $pdf = diploma_pdf($res, $d);
    $file = 'diplom-' . $res['callsign'] . '-' . $d['key'] . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (isset($_GET['vis']) ? 'inline' : 'attachment') . '; filename="' . $file . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0');
    echo $pdf;
    exit;
}

$dl = fn(array $d, bool $view = false) => 'diplom.php?' . http_build_query(['kallesignal' => $res['callsign'], 'last_ned' => $d['key']] + ($view ? ['vis' => 1] : []));
$buttons = function (array $d) use ($dl): void {
    echo '<a class="btn mini" href="' . h($dl($d)) . '" download>Last ned PDF</a> <a class="btn mini ghost" href="' . h($dl($d, true)) . '" target="_blank" rel="noopener">Vis</a>';
};
$chip = fn(array $d) => $d['tier_name'] !== '' ? ' <span class="niva niva-' . (int)$d['tier'] . ' niva-' . h(strtolower(strtr($d['tier_name'], ['ø' => 'o']))) . '">' . h($d['tier_name']) . '</span>' : '';
$left = fn(array $n, string $what) => $n['left'] . ' ' . ($n['left'] === 1 ? 'innsjekking' : 'innsjekkinger') . ' igjen til ' . $what . ' ' . $n['goal'];

page_head('Diplomer', 'statistikk');
?>
  <section class="place">
    <h2>Diplomer</h2>
    <span class="meta">Skriv et kallesignal og last ned diplomene det har fått for innsjekkinger i ringene. Diplomene bygger bare på deltakerlistene. LA1ABC/P regnes som LA1ABC.</span>
    <a class="btn ghost" href="statistikk.php">Til statistikken</a>
  </section>

  <form class="row diplom-form" method="get" action="diplom.php">
    <label for="cs" class="lbl">Kallesignal</label>
    <input type="text" id="cs" name="kallesignal" value="<?= h($input !== '' ? $input : ($u['callsign'] ?? '')) ?>" autocapitalize="characters" autocomplete="off" spellcheck="false" required maxlength="16">
    <button type="submit">Vis diplomer</button>
  </form>

  <?php if ($error): ?>
    <p class="flash"><?= h($error) ?></p>
  <?php elseif ($res && !$res['total']): ?>
    <p class="empty"><?= h($res['callsign']) ?> står ikke på noen deltakerliste ennå. Første innsjekking i en ring gir det første diplomet.</p>
  <?php elseif ($res):
      $byKind = ['ring' => [], 'total' => [], 'ringer' => [], 'aar' => []];
      foreach ($res['diplomas'] as $d) {
          $byKind[$d['kind']][] = $d;
      }
  ?>
  <section class="tiles">
    <div class="tile hero">
      <span class="lbl"><?= h($res['callsign']) ?></span>
      <span class="num"><?= count($res['diplomas']) ?></span>
      <span class="sub"><?= count($res['diplomas']) === 1 ? 'diplom' : 'diplomer' ?><?= $res['name'] !== '' ? ' · ' . h($res['name']) : '' ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Innsjekkinger</span>
      <span class="num"><?= (int)$res['total'] ?></span>
      <span class="sub"><?= isset($res['next']['total']) ? h($left($res['next']['total'], 'diplom for')) : 'alle nådd' ?></span>
    </div>
    <div class="tile">
      <span class="lbl">Ulike ringer</span>
      <span class="num"><?= (int)$res['ring_count'] ?></span>
      <span class="sub"><?= isset($res['next']['ringer']) ? h($res['next']['ringer']['left'] . ' ' . ($res['next']['ringer']['left'] === 1 ? 'ring' : 'ringer') . ' til diplom for ' . $res['next']['ringer']['goal']) : 'alle nådd' ?></span>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Per ring</h2><span class="meta">Diplom for første innsjekking og for <?= h(implode(', ', array_slice(DIPLOM_RING, 1))) ?></span></div>
    <div class="scroll">
      <table class="plist series diplomer grouped">
        <thead><tr><th>Ring</th><th>Diplom</th><th>Oppnådd</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach ($res['rings'] as $rid => $r):
            $mine = array_reverse(array_values(array_filter($byKind['ring'], fn($d) => $d['ring_id'] === $rid)));
            $next = $res['next']["ring-$rid"] ?? null;
            foreach ($mine as $i => $d): ?>
          <tr<?= $i === 0 ? ' class="first"' : '' ?>>
            <td><?php if ($i === 0): ?><a class="name" href="statistikk.php?id=<?= (int)$rid ?>"><?= h($r['name']) ?></a><small><?= (int)$r['count'] ?> innsjekkinger<?= $next ? ' · ' . h($left($next, 'diplom for')) : '' ?></small><?php endif; ?></td>
            <td><b><?= h($d['title']) ?></b><?= $chip($d) ?></td>
            <td><?= h(diplom_dato($d['date'])) ?></td>
            <td class="act"><?php $buttons($d); ?></td>
          </tr>
        <?php endforeach; endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <?php if ($byKind['aar']): ?>
  <section class="panel">
    <div class="panel-head"><h2>Mest aktive i året</h2><span class="meta">Plass 1–<?= DIPLOM_PLASSER ?> i en ring for et avsluttet år</span></div>
    <div class="scroll">
      <table class="plist series diplomer">
        <thead><tr><th>Ring</th><th>Diplom</th><th class="act"></th></tr></thead>
        <tbody>
        <?php usort($byKind['aar'], fn($a, $b) => [$b['year'], $a['place']] <=> [$a['year'], $b['place']]);
        foreach ($byKind['aar'] as $d): ?>
          <tr>
            <td><a class="name" href="statistikk.php?id=<?= (int)$d['ring_id'] ?>"><?= h($d['line2']) ?></a></td>
            <td><b><?= h($d['title']) ?></b><?= $chip($d) ?></td>
            <td class="act"><?php $buttons($d); ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <section class="panel">
    <div class="panel-head"><h2>Alle ringer samlet</h2><span class="meta">Innsjekkinger totalt (<?= h(implode(', ', DIPLOM_TOTAL)) ?>) og ulike ringer (<?= h(implode(', ', DIPLOM_RINGER)) ?>)</span></div>
    <?php $all = array_reverse(array_merge($byKind['total'], $byKind['ringer']));
    usort($all, fn($a, $b) => $b['date'] <=> $a['date']);
    if (!$all): ?>
      <p class="empty pad">Ingen ennå. <?= isset($res['next']['total']) ? h($left($res['next']['total'], 'diplom for')) . '.' : '' ?></p>
    <?php else: ?>
    <div class="scroll">
      <table class="plist series diplomer">
        <thead><tr><th>Diplom</th><th>Oppnådd</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach ($all as $d): ?>
          <tr>
            <td><b><?= h($d['title']) ?></b><?= $chip($d) ?></td>
            <td><?= h(diplom_dato($d['date'])) ?></td>
            <td class="act"><?php $buttons($d); ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
<?php
page_foot();

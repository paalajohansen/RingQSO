<?php
// Felles topp og bunn for alle sider.

function page_head(string $title, string $active = ''): void
{
    $u = current_user();
    $nav = [
        'index' => ['index.php', 'I dag'],
        'kalender' => ['kalender.php', 'Kalender'],
    ];
    if ($u) {
        $nav['mine'] = ['mine.php', 'Mine ringer'];
    }
    ?><!doctype html>
<html lang="nb">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · RingQSO</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/style.css">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
</head>
<body>
<div class="wrap">
  <header class="top">
    <div class="brand">
      <a href="index.php" class="logo"><h1>RingQSO</h1></a>
      <small>Ringer for radioamatører: kalender, deltakere og logg</small>
    </div>
    <nav class="nav" aria-label="Hovedmeny">
      <?php foreach ($nav as $key => [$href, $label]): ?>
        <a href="<?= $href ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
      <?php if ($u): ?>
        <form method="post" action="loggut.php" class="inline"><?= csrf_field() ?><button type="submit" class="ghost"><?= h($u['callsign']) ?> · Logg ut</button></form>
      <?php else: ?>
        <a href="logginn.php"<?= $active === 'logginn' ? ' aria-current="page"' : '' ?>>Logg inn</a>
      <?php endif; ?>
    </nav>
  </header>
<?php
    if (!empty($_SESSION['flash'])) {
        echo '<p class="flash">' . h($_SESSION['flash']) . '</p>';
        unset($_SESSION['flash']);
    }
}

function page_foot(array $scripts = []): void
{
    ?>
  <footer class="foot meta">RingQSO.no · Tider vises i norsk tid · Loggen lastes ned som ADIF</footer>
</div>
<?php foreach ($scripts as $s): ?>
<script src="<?= h($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

function flash(string $msg): void
{
    $_SESSION['flash'] = $msg;
}

/** Kort for én ring i lister (forside, kalender, mine ringer). */
function ring_card(array $r, bool $showDate = false): void
{
    $start = to_local($r['starts_at']);
    ?>
  <a class="ring-card status-<?= h($r['status']) ?>" href="ring.php?id=<?= (int)$r['id'] ?>">
    <span class="lbl"><?= $showDate ? h(format_day($start)) . ' · ' : '' ?><?= $start->format('H:i') ?> · <?= h(STATUS_LABEL[$r['status']]) ?></span>
    <span class="best"><?= h($r['name']) ?></span>
    <span class="sub"><?= h(format_freq($r['freq_mhz'])) ?> · <?= h($r['mode']) ?></span>
    <?php if ($r['notes'] !== '' && $r['status'] !== 'avsluttet'): ?><span class="notes-txt"><?= h($r['notes']) ?></span><?php endif; ?>
  </a>
<?php
}

<?php
// Felles topp og bunn for alle sider.

// Nisselue på Q-en i logoen og slede på knapperaden fra 20. desember til og med 1. januar (lokal tid).
function is_christmas(?DateTimeInterface $d = null): bool
{
    $d ??= new DateTimeImmutable('now', local_tz());
    $md = (int) $d->format('md');
    return $md >= 1220 || $md <= 101;
}

// Snø på knappene i menyen fra 1. desember til og med 1. mars (lokal tid).
function is_snow_season(?DateTimeInterface $d = null): bool
{
    $d ??= new DateTimeImmutable('now', local_tz());
    $md = (int) $d->format('md');
    return $md >= 1201 || $md <= 301;
}

// Påskehare som hopper over knapperaden fra palmesøndag til og med 2. påskedag (lokal tid).
function is_easter(?DateTimeInterface $d = null): bool
{
    $d ??= new DateTimeImmutable('now', local_tz());
    $y = (int) $d->format('Y');
    // Påskedag etter den gregorianske regelen (Meeus/Jones/Butcher).
    $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100;
    $e = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
    $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $e - $c % 4) % 7;
    $m = intdiv($a + 11 * $e + 22 * $l, 451);
    $month = intdiv($e + $l - 7 * $m + 114, 31);
    $day = ($e + $l - 7 * $m + 114) % 31 + 1;
    $easter = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $month, $day), $d->getTimezone());
    $today = $d->format('Y-m-d');
    return $today >= $easter->modify('-7 days')->format('Y-m-d')
        && $today <= $easter->modify('+1 day')->format('Y-m-d');
}

// 17. mai-tog med traktor og flagg på grønt gress over knapperaden 17. mai (lokal tid).
function is_may17(?DateTimeInterface $d = null): bool
{
    $d ??= new DateTimeImmutable('now', local_tz());
    return $d->format('md') === '0517';
}

function page_head(string $title, string $active = ''): void
{
    $u = current_user();
    $nav = [
        'index' => ['index.php', 'I dag'],
        'kalender' => ['kalender.php', 'Kalender'],
        'statistikk' => ['statistikk.php', 'Statistikk'],
        'ringsdr' => ['ringsdr.php', 'RingSDR'],
    ];
    if ($u) {
        $nav['mine'] = ['mine.php', 'Mine ringer'];
        $nav['rapporter'] = ['rapporter.php', 'Rapporter'];
    }
    if (is_admin($u)) {
        $nav['brukere'] = ['brukere.php', 'Admin'];
    }
    ?><!doctype html>
<html lang="nb">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · RingQSO</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= h(asset('assets/style.css')) ?>">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
</head>
<body>
<div class="wrap">
  <header class="top">
    <div class="brand">
      <a href="index.php" class="logo"><h1><img class="logo-icon" src="assets/favicon.svg" alt="">Ring<?php if (is_christmas()): ?><span class="q-hat">Q<svg class="santa-hat" viewBox="0 0 64 52" aria-hidden="true"><path d="M8 42 C14 22 26 8 44 6 C52 6 58 14 60 26 C56 20 50 18 46 20 C44 30 46 36 50 40 Z" fill="#d62828"/><path d="M44 8 C50 8 56 14 58 22" fill="none" stroke="#a51d1d" stroke-width="2" stroke-linecap="round" opacity=".5"/><circle cx="59" cy="30" r="5.5" fill="#fff" stroke="#e3e3e3"/><rect x="2" y="38" width="52" height="11" rx="5.5" fill="#fff" stroke="#e3e3e3"/></svg></span><?php else: ?>Q<?php endif; ?>SO.no</h1></a>
      <small>Ringer for radioamatører: kalender, deltakere og logg</small>
      <a class="brand-link" href="manual.php"<?= $active === 'manual' ? ' aria-current="page"' : '' ?>>Brukermanual</a>
    </div>
    <div class="top-info">
    <?php $now = new DateTimeImmutable('now', new DateTimeZone('UTC')); ?>
    <div class="clocks meta">
      <span><span class="lbl">Lokal tid</span> <span class="time" id="clockLocal"><?= $now->setTimezone(local_tz())->format('H:i:s') ?></span></span>
      <span><span class="lbl">UTC</span> <span class="time" id="clockUtc"><?= $now->format('H:i:s') ?></span></span>
      <span id="active" hidden title="Antall som har en side på RingQSO.no åpen akkurat nå, deg selv medregnet"><span class="lbl">Aktive nå</span> <span class="time" id="activeCount"></span></span>
    </div>
    <div class="clocks meta">
      <span><span class="lbl">Dato</span> <span class="time" id="clockDate"><?= h(format_day($now->setTimezone(local_tz())) . ' ' . $now->setTimezone(local_tz())->format('Y')) ?></span></span>
    </div>
    <div class="clocks meta" id="skewLine" hidden title="Hvor mye klokka på maskinen din går foran (+) eller etter (−) serveren. Tallet i parentes er målingens usikkerhet. Klokkene over er rettet for dette.">
      <span><span class="lbl">Din klokke</span> <span class="time" id="skew"></span></span>
    </div>
    </div>
    <nav class="nav top-nav<?= is_snow_season() ? ' snow' : '' ?><?= is_christmas() || is_easter() || is_may17() ? ' sleigh-on' : '' ?><?= is_may17() ? ' grass' : '' ?>" aria-label="Hovedmeny">
      <?php foreach ($nav as $key => [$href, $label]): ?>
        <a href="<?= $href ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
      <?php if ($u): ?>
        <a href="min_side.php"<?= $active === 'min_side' ? ' aria-current="page"' : '' ?>><?= h($u['callsign']) ?></a>
        <form method="post" action="loggut.php" class="inline"><?= csrf_field() ?><button type="submit" class="ghost">Logg ut</button></form>
      <?php else: ?>
        <a href="logginn.php"<?= $active === 'logginn' ? ' aria-current="page"' : '' ?>>Logg inn</a>
      <?php endif; ?>
      <a class="radio-btn" href="https://johansenutvikling.no/radiovaer/" target="_blank" rel="noopener" title="Radioværmelding: bølgeutbredelse og forhold på båndene (åpnes i ny fane)">Radioværmelding <span aria-hidden="true">↗</span></a>
      <?php if (is_christmas()): ?><img class="sleigh" src="assets/slede.svg" alt="" aria-hidden="true"><?php elseif (is_easter()): ?><img class="sleigh hare" src="assets/paaskehare.svg" alt="" aria-hidden="true"><?php elseif (is_may17()): ?><img class="sleigh parade" src="assets/17mai-tog.svg" alt="" aria-hidden="true"><?php endif; ?>
    </nav>
  </header>
<?php
    if (!empty($_SESSION['flash'])) {
        echo '<p class="flash">' . h($_SESSION['flash']) . '</p>';
        unset($_SESSION['flash']);
    }
}

/**
 * Adresse til en fil i assets/ med endringstidspunktet som versjon, så nettleseren henter ny fil etter en opplasting
 * i stedet for å bruke en gammel kopi fra hurtigminnet.
 */
function asset(string $path): string
{
    $mtime = @filemtime(__DIR__ . '/../' . $path);
    return $mtime ? $path . '?v=' . $mtime : $path;
}

function page_foot(array $scripts = []): void
{
    ?>
  <footer class="foot meta">
    <span>RingQSO.no driftes av <a href="https://www.qrz.com/db/LB7PJ" rel="noopener">LB7PJ</a> · Kontakt: <a href="mailto:ringqso@johansenutvikling.no">ringqso@johansenutvikling.no</a> · Tider vises i norsk tid</span>
  </footer>
</div>
<script src="<?= h(asset('assets/topp.js')) ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="<?= h(asset($s)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

function flash(string $msg): void
{
    $_SESSION['flash'] = $msg;
}

/** Kort for én gjennomføring av en ring (forside, kalender). */
/** $cond: forventede forhold fra conditions_for() (bare dagens ringer på forsiden). */
function ring_card(array $o, bool $showDate = false, ?array $cond = null): void
{
    $day = new DateTimeImmutable($o['date']);
    ?>
  <a class="ring-card status-<?= h($o['status']) ?>" href="ring.php?id=<?= (int)$o['id'] ?>&amp;dato=<?= h($o['date']) ?>">
    <span class="lbl"><?= $showDate ? h(format_day($day)) . ' · ' : '' ?><?= h(hm($o['time'])) ?> · <?= h(STATUS_LABEL[$o['status']]) ?></span>
    <span class="best"><?= h($o['name']) ?></span>
    <span class="sub"><?= h(format_freq($o['freq_mhz'])) ?> · <?= h($o['mode']) ?></span>
    <?php if ($cond): ?><span class="cond r<?= (int)$cond['rating'] ?>" title="<?= h(conditions_title($cond)) ?>"><i aria-hidden="true"></i><?= h(conditions_text($cond)) ?></span><?php endif; ?>
    <?php if ($o['notes'] !== '' && $o['status'] !== 'avsluttet'): ?><span class="notes-txt"><?= h($o['notes']) ?></span><?php endif; ?>
  </a>
<?php
}

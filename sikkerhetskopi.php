<?php
// Sikkerhetskopi: administratoren ser de automatiske kopiene av databasen og laster dem ned.
// Kopiene tas av maybe_daily_backup() (inc/backup.php) ved første sidevisning etter midnatt.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();
if (!is_admin($u)) {
    http_response_code(403);
    page_head('Sikkerhetskopi');
    echo '<p class="err">Bare administratorer har tilgang til denne siden.</p>';
    page_foot();
    exit;
}

if (isset($_GET['last'])) {
    $path = backup_path((string)$_GET['last']);
    if ($path === null) {
        http_response_code(404);
        page_head('Sikkerhetskopi');
        echo '<p class="err">Fant ikke kopien. Den kan være slettet fordi den var eldre enn de ' . BACKUP_KEEP . ' nyeste.</p>';
        page_foot();
        exit;
    }
    session_write_close();
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ta_kopi'])) {
    require_csrf();
    @set_time_limit(300);
    try {
        $file = backup_run(true);
        flash($file ? 'Ny sikkerhetskopi er tatt.' : 'En kopi blir tatt akkurat nå. Last siden på nytt om litt.');
    } catch (Throwable $e) {
        error_log('RingQSO: sikkerhetskopi: ' . $e->getMessage());
        flash('Kopien feilet: ' . $e->getMessage());
    }
    redirect('sikkerhetskopi.php');
}

$list = backup_list();
$status = backup_status();
$fmt = fn(int $t) => (new DateTimeImmutable('@' . $t))->setTimezone(local_tz())->format('d.m.Y H:i');

page_head('Sikkerhetskopi', 'brukere');
?>
  <section class="place">
    <h2>Sikkerhetskopi</h2>
    <span class="meta">Hele databasen kopieres automatisk ved første besøk på siden etter midnatt. De <?= BACKUP_KEEP ?> nyeste kopiene beholdes. Bare administratorer ser denne siden.</span>
    <form method="post" class="inline">
      <?= csrf_field() ?>
      <button type="submit" name="ta_kopi" value="1" class="ghost">Ta kopi nå</button>
    </form>
  </section>

  <?php if (!empty($status['last_error'])): ?>
    <p class="err">Siste forsøk<?= !empty($status['last_try']) ? ' ' . h($fmt((int)$status['last_try'])) : '' ?> feilet: <?= h($status['last_error']) ?></p>
  <?php endif; ?>

  <?php if (!$list): ?>
    <p class="empty">Ingen kopier ennå. Den første tas ved neste sidevisning etter midnatt, eller trykk <b>Ta kopi nå</b>.</p>
  <?php else: ?>
  <section class="panel">
    <div class="scroll">
      <table class="plist">
        <thead><tr><th>Dato</th><th>Klokka</th><th>Størrelse</th><th class="act"></th></tr></thead>
        <tbody>
        <?php foreach ($list as $b): ?>
          <tr>
            <th class="mono"><?= h((new DateTimeImmutable($b['date']))->format('d.m.Y')) ?></th>
            <td class="mono"><?= h((new DateTimeImmutable('@' . $b['mtime']))->setTimezone(local_tz())->format('H:i')) ?></td>
            <td class="mono"><?= h(backup_human_size($b['size'])) ?></td>
            <td class="act"><a class="btn mini ghost" href="sikkerhetskopi.php?last=<?= h(rawurlencode($b['file'])) ?>">Last ned</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <section class="panel">
    <div class="pad">
      <p class="hint">Kopiene ligger på samme server som siden. Last ned en kopi innimellom, og alltid før du flytter til et nytt webhotell.
        Fila er en gzip-komprimert SQL-fil som kan importeres med phpMyAdmin, eller med <code>gunzip -c fil.sql.gz | mysql databasenavn</code>.
        Den inneholder brukernes e-post, passord-hasher og krypterte QRZ.com-passord, så den må oppbevares trygt.
        QRZ.com-passordene kan bare leses igjen med samme <code>secret_key</code> (eller samme databasepassord og -adresse hvis den er tom) i config.php.</p>
    </div>
  </section>
<?php
page_foot();

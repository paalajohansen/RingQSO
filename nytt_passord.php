<?php
// Velg nytt passord fra en engangslenke sendt av glemt.php.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$reset = preg_match('/^[a-f0-9]{64}$/', $token)
    ? q('SELECT r.id, r.user_id, u.callsign FROM password_resets r JOIN users u ON u.id = r.user_id
         WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > ?', [hash('sha256', $token), now_utc()])->fetch()
    : false;

$errors = [];
if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $password = (string)($_POST['password'] ?? '');
    if (!valid_password($password)) {
        $errors[] = 'Passordet må ha minst 8 tegn.';
    } elseif ($password !== (string)($_POST['password2'] ?? '')) {
        $errors[] = 'Passordene er ikke like.';
    } else {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
        // Lenken kan bare brukes én gang, og andre lenker til samme bruker slutter å virke.
        q('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [now_utc(), $reset['user_id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$reset['user_id'];
        flash('Passordet er endret, og du er logget inn.');
        redirect('mine.php');
    }
}

page_head('Nytt passord', 'logginn');
?>
  <section class="panel form-panel">
    <div class="panel-head"><h2>Nytt passord</h2></div>
    <?php if (!$reset): ?>
      <div class="stack pad">
        <p>Lenken er utløpt eller allerede brukt.</p>
        <div class="row"><a class="btn" href="glemt.php">Be om en ny lenke</a></div>
      </div>
    <?php else: ?>
      <form method="post" class="stack pad">
        <?= csrf_field() ?>
        <input type="hidden" name="t" value="<?= h($token) ?>">
        <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>
        <p>Velg nytt passord for <b><?= h($reset['callsign']) ?></b>.</p>
        <input type="text" name="username" value="<?= h($reset['callsign']) ?>" autocomplete="username" hidden>
        <label>Nytt passord (minst 8 tegn)<input type="password" name="password" autocomplete="new-password" required minlength="8"></label>
        <label>Gjenta passord<input type="password" name="password2" autocomplete="new-password" required minlength="8"></label>
        <div class="row"><button type="submit">Lagre passord</button></div>
      </form>
    <?php endif; ?>
  </section>
<?php
page_foot();

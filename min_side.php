<?php
// Min side: navn, e-post og passordbytte for innlogget bruker.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$u = require_login();
$row = q('SELECT name, email, password_hash FROM users WHERE id = ?', [$u['id']])->fetch();

$errors = [];
$f = ['name' => $row['name'], 'email' => $row['email'] ?? ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (isset($_POST['profil'])) {
        $f['name'] = trim((string)($_POST['name'] ?? ''));
        $f['email'] = trim((string)($_POST['email'] ?? ''));
        if (mb_strlen($f['name']) > 80) $errors[] = 'Navnet kan være høyst 80 tegn.';
        if (!valid_email($f['email'])) $errors[] = 'Skriv en gyldig e-postadresse.';
        if (!$errors) {
            q('UPDATE users SET name = ?, email = ? WHERE id = ?', [$f['name'], $f['email'], $u['id']]);
            flash('Lagret.');
            redirect('min_side.php');
        }
    } elseif (isset($_POST['passord'])) {
        $new = (string)($_POST['password'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), $row['password_hash'])) $errors[] = 'Nåværende passord er feil.';
        elseif (!valid_password($new)) $errors[] = 'Det nye passordet må ha minst 8 tegn.';
        elseif ($new !== (string)($_POST['password2'] ?? '')) $errors[] = 'De nye passordene er ikke like.';
        if (!$errors) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            flash('Passordet er endret.');
            redirect('min_side.php');
        }
    }
}

page_head('Min side', 'min_side');
?>
  <section class="place"><h2><?= h($u['callsign']) ?></h2><span class="meta">Min side</span></section>
  <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>
  <?php if (!$row['email']): ?>
    <p class="flash">Legg inn e-postadressen din, så kan du få en lenke for å velge nytt passord hvis du glemmer det.</p>
  <?php endif; ?>

  <section class="panel form-panel">
    <div class="panel-head"><h2>Om deg</h2></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <label>Navn<input type="text" name="name" value="<?= h($f['name']) ?>" maxlength="80" autocomplete="name"></label>
      <label>E-post<input type="email" name="email" value="<?= h($f['email']) ?>" maxlength="190" autocomplete="email" required>
        <span class="hint">Brukes bare til å sende lenke når du har glemt passordet. Den vises ikke for andre.</span></label>
      <div class="row"><button type="submit" name="profil" value="1">Lagre</button></div>
    </form>
  </section>

  <section class="panel form-panel">
    <div class="panel-head"><h2>Bytt passord</h2></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <input type="text" name="username" value="<?= h($u['callsign']) ?>" autocomplete="username" hidden>
      <label>Nåværende passord<input type="password" name="current" autocomplete="current-password" required></label>
      <label>Nytt passord (minst 8 tegn)<input type="password" name="password" autocomplete="new-password" required minlength="8"></label>
      <label>Gjenta nytt passord<input type="password" name="password2" autocomplete="new-password" required minlength="8"></label>
      <div class="row"><button type="submit" name="passord" value="1">Bytt passord</button></div>
    </form>
  </section>
<?php
page_foot();

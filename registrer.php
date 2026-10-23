<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$errors = [];
$callsign = '';
$name = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $callsign = normalize_callsign((string)($_POST['callsign'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');

    if (!valid_callsign($callsign)) {
        $errors[] = 'Skriv et gyldig kallesignal, for eksempel LA1ABC.';
    }
    if (mb_strlen($name) > 80) {
        $errors[] = 'Navnet kan være høyst 80 tegn.';
    }
    if (!valid_email($email)) {
        $errors[] = 'Skriv en gyldig e-postadresse. Den trengs hvis du glemmer passordet.';
    }
    if (!valid_password($password)) {
        $errors[] = 'Passordet må ha minst 8 tegn.';
    }
    if ($password !== $password2) {
        $errors[] = 'Passordene er ikke like.';
    }
    if (!$errors && q('SELECT 1 FROM users WHERE callsign = ?', [$callsign])->fetchColumn()) {
        $errors[] = 'Kallesignalet er allerede registrert.';
    }
    if (!$errors) {
        q('INSERT INTO users (callsign, name, email, password_hash) VALUES (?, ?, ?, ?)', [$callsign, $name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)db()->lastInsertId();
        flash("Velkommen, $callsign!");
        redirect('mine.php');
    }
}

page_head('Registrer deg', 'logginn');
?>
  <section class="panel form-panel">
    <div class="panel-head"><h2>Ny bruker</h2></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>
      <label>Kallesignal (brukernavn)<input type="text" name="callsign" value="<?= h($callsign) ?>" autocomplete="username" autocapitalize="characters" required maxlength="16"></label>
      <label>Navn (valgfritt)<input type="text" name="name" value="<?= h($name) ?>" maxlength="80" autocomplete="name"></label>
      <label>E-post<input type="email" name="email" value="<?= h($email) ?>" maxlength="190" autocomplete="email" required>
        <span class="hint">Brukes bare hvis du glemmer passordet. Den vises ikke for andre.</span></label>
      <label>Passord (minst 8 tegn)<input type="password" name="password" autocomplete="new-password" required minlength="8"></label>
      <label>Gjenta passord<input type="password" name="password2" autocomplete="new-password" required minlength="8"></label>
      <div class="row"><button type="submit">Registrer</button><a href="logginn.php">Har du bruker? Logg inn</a></div>
    </form>
  </section>
<?php
page_foot();

<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/throttle.php';

$next = $_GET['neste'] ?? $_POST['neste'] ?? 'index.php';
// Bare lokale adresser, så innloggingen ikke kan sende folk videre til andre nettsteder.
if (!is_string($next) || !preg_match('#^[a-z_]+\.php(\?[A-Za-z0-9=&_%.\-]*)?$#', $next)) {
    $next = 'index.php';
}

$error = '';
$callsign = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $callsign = normalize_callsign((string)($_POST['callsign'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $keys = throttle_keys('login', $callsign);
    // Mens ventetiden løper, sjekkes ikke passordet i det hele tatt, og forsøket teller ikke som ny feil.
    $wait = throttle_wait($keys);
    $user = $wait ? false : q('SELECT id, password_hash FROM users WHERE callsign = ?', [$callsign])->fetch();
    if ($user && password_verify($password, $user['password_hash'])) {
        throttle_reset(['cs' => $keys['cs']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        redirect($next);
    }
    usleep(400000);
    if (!$wait) {
        throttle_fail($keys);
        $wait = throttle_wait($keys);
        $error = 'Feil kallesignal eller passord.' . ($wait ? ' ' . throttle_message($wait) : '');
    } else {
        $error = throttle_message($wait);
    }
}

page_head('Logg inn', 'logginn');
?>
  <section class="panel form-panel">
    <div class="panel-head"><h2>Logg inn</h2></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <input type="hidden" name="neste" value="<?= h($next) ?>">
      <?php if ($error): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
      <label>Kallesignal<input type="text" name="callsign" value="<?= h($callsign) ?>" autocomplete="username" autocapitalize="characters" required></label>
      <label>Passord<input type="password" name="password" autocomplete="current-password" required></label>
      <div class="row"><button type="submit">Logg inn</button><a href="glemt.php">Glemt passord?</a><a href="registrer.php">Ny bruker? Registrer deg</a></div>
    </form>
  </section>
<?php
page_foot();

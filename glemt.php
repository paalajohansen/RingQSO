<?php
// Glemt passord: sender en engangslenke til e-postadressen som hører til kallesignalet.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/throttle.php';

const RESET_TTL_MINUTES = 60;
const RESET_MAX_PER_HOUR = 3;

$sent = false;
$error = '';
$callsign = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $callsign = normalize_callsign((string)($_POST['callsign'] ?? ''));
    // Hver bestilling teller per IP-adresse, så ingen kan prøve kallesignal etter kallesignal i høyt tempo.
    $keys = throttle_keys('glemt', null);
    $wait = throttle_wait($keys);
    if ($wait) {
        $error = throttle_message($wait);
    } else {
        throttle_fail($keys);
        $user = q('SELECT id, callsign, email FROM users WHERE callsign = ?', [$callsign])->fetch();
        if ($user && $user['email']) {
            $recent = (int)q('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > ?',
                [$user['id'], gmdate('Y-m-d H:i:s', time() - 3600)])->fetchColumn();
            if ($recent < RESET_MAX_PER_HOUR) {
                $token = bin2hex(random_bytes(32));
                q('INSERT INTO password_resets (user_id, token_hash, created_at, expires_at) VALUES (?, ?, ?, ?)',
                    [$user['id'], hash('sha256', $token), now_utc(), gmdate('Y-m-d H:i:s', time() + RESET_TTL_MINUTES * 60)]);
                $link = site_url('nytt_passord.php?t=' . $token);
                send_mail($user['email'], 'Nytt passord på RingQSO',
                    "Hei {$user['callsign']}!\n\n"
                    . "Noen (forhåpentligvis du) har bedt om å få velge nytt passord på RingQSO.\n"
                    . "Åpne lenken under innen " . RESET_TTL_MINUTES . " minutter for å velge et nytt passord:\n\n"
                    . "$link\n\n"
                    . "Har du ikke bedt om dette, kan du se bort fra e-posten. Passordet ditt er ikke endret.\n\n"
                    . "73 fra RingQSO\n");
            }
        }
        // Samme svar uansett, så siden ikke røper hvilke kallesignaler som finnes eller har e-post.
        $sent = true;
        usleep(300000);
    }
}

page_head('Glemt passord', 'logginn');
?>
  <section class="panel form-panel">
    <div class="panel-head"><h2>Glemt passord</h2></div>
    <?php if ($sent): ?>
      <div class="stack pad">
        <p>Hvis <?= h($callsign) ?> har en e-postadresse registrert, har vi sendt en lenke dit. Den virker i <?= RESET_TTL_MINUTES ?> minutter. Sjekk også søppelposten.</p>
        <p class="hint">Har du ikke lagt inn e-post på brukeren din, kan ikke passordet tilbakestilles her. Ta kontakt med den som drifter RingQSO.</p>
        <div class="row"><a href="logginn.php">Tilbake til innlogging</a></div>
      </div>
    <?php else: ?>
      <form method="post" class="stack pad">
        <?= csrf_field() ?>
        <?php if ($error): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
        <p>Skriv kallesignalet ditt, så sender vi en lenke for å velge nytt passord til e-postadressen du har registrert.</p>
        <label>Kallesignal<input type="text" name="callsign" value="<?= h($callsign) ?>" autocomplete="username" autocapitalize="characters" required></label>
        <div class="row"><button type="submit">Send lenke</button><a href="logginn.php">Avbryt</a></div>
      </form>
    <?php endif; ?>
  </section>
<?php
page_foot();

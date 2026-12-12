<?php
// Min side: navn, e-post, eget navn og QTH i ringene, passordbytte og QRZ.com-innlogging for innlogget bruker.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/qrz.php';
require __DIR__ . '/inc/avstand.php';
require __DIR__ . '/inc/api_keys.php';

$u = require_login();
// Eget navn og QTH (migrering 011). Mangler kolonnene, vises Min side som før, uten den boksen.
$own = has_own_fields();
// Gridlokator til avstand i km på ringsiden (migrering 018).
$loc = has_locator_field();
$row = q('SELECT name, email, password_hash, qrz_user' . ($own ? ', own_name, own_qth' : ", NULL AS own_name, NULL AS own_qth")
    . ($loc ? ', locator' : ', NULL AS locator') . ' FROM users WHERE id = ?', [$u['id']])->fetch();

$errors = [];
$f = ['name' => $row['name'], 'email' => $row['email'] ?? '', 'qrz_user' => $row['qrz_user'] ?? '',
    'own_name' => $row['own_name'] ?? '', 'own_qth' => $row['own_qth'] ?? '', 'locator' => $row['locator'] ?? ''];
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
    } elseif (isset($_POST['eget']) && $own) {
        $f['own_name'] = trim((string)($_POST['own_name'] ?? ''));
        $f['own_qth'] = trim((string)($_POST['own_qth'] ?? ''));
        $f['locator'] = trim((string)($_POST['locator'] ?? ''));
        if (mb_strlen($f['own_name']) > 80) $errors[] = 'Navnet kan være høyst 80 tegn.';
        if (mb_strlen($f['own_qth']) > 80) $errors[] = 'QTH kan være høyst 80 tegn.';
        if ($loc && $f['locator'] !== '') {
            $norm = normalize_locator($f['locator']);
            if ($norm === '') $errors[] = 'Skriv gridlokatoren med 4, 6 eller 8 tegn, for eksempel JP99 eller JO59jw.';
            else $f['locator'] = $norm;
        }
        if (!$errors) {
            q('UPDATE users SET own_name = ?, own_qth = ? WHERE id = ?',
                [$f['own_name'] === '' ? null : $f['own_name'], $f['own_qth'] === '' ? null : $f['own_qth'], $u['id']]);
            if ($loc) {
                q('UPDATE users SET locator = ? WHERE id = ?', [$f['locator'] === '' ? null : $f['locator'], $u['id']]);
                forget_positions();
            }
            flash($f['own_name'] === '' && $f['own_qth'] === ''
                ? 'Lagret. Navn og QTH hentes nå fra QRZ.com eller Nkom-lista som vanlig.'
                : 'Lagret. Ringlederne får nå dette når de skriver kallesignalet ditt.');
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
    } elseif (isset($_POST['qrz'])) {
        $f['qrz_user'] = trim((string)($_POST['qrz_user'] ?? ''));
        $pass = (string)($_POST['qrz_pass'] ?? '');
        if (!qrz_available()) $errors[] = 'Serveren mangler støtte for kryptering (OpenSSL) eller XML, så QRZ.com kan ikke brukes.';
        elseif ($f['qrz_user'] === '' || $pass === '') $errors[] = 'Skriv både brukernavn og passord til QRZ.com.';
        elseif (mb_strlen($f['qrz_user']) > 40) $errors[] = 'Brukernavnet kan være høyst 40 tegn.';
        if (!$errors) {
            // Test innloggingen før den lagres, så man får beskjed med en gang hvis noe er feil.
            try {
                $session = qrz_login($f['qrz_user'], $pass);
                q('UPDATE users SET qrz_user = ?, qrz_pass_enc = ?, qrz_session = ? WHERE id = ?',
                    [$f['qrz_user'], qrz_encrypt($pass), $session, $u['id']]);
                unset($_SESSION['qrz_cache']);
                flash('QRZ.com er koblet til. Navn og QTH fylles nå inn automatisk når du skriver et kallesignal i ringlista.');
                redirect('min_side.php');
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
    } elseif (isset($_POST['slett_bruker'])) {
        // Bekreftes to ganger i nettleseren før skjemaet sendes. Ringer, deltakerlister og rapporter beholdes.
        if (($_POST['bekreft'] ?? '') !== 'SLETT') {
            $errors[] = 'Brukeren ble ikke slettet.';
        } else {
            try {
                delete_user((int)$u['id'], $u['callsign']);
                $_SESSION = [];
                session_regenerate_id(true);
                flash('Brukeren ' . $u['callsign'] . ' er slettet. Ringer og logger er beholdt.');
                redirect('index.php');
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
    } elseif (isset($_POST['api_ny']) && api_keys_ready()) {
        $keyName = trim((string)($_POST['api_navn'] ?? ''));
        if ($keyName === '') $errors[] = 'Gi nøkkelen et navn, for eksempel tjenesten den skal brukes i.';
        elseif (mb_strlen($keyName) > 60) $errors[] = 'Navnet kan være høyst 60 tegn.';
        elseif (count(api_keys_for((int)$u['id'])) >= API_KEYS_MAX) $errors[] = 'Du kan ha høyst ' . API_KEYS_MAX . ' API-nøkler. Slett en du ikke bruker.';
        if (!$errors) {
            // Nøkkelen vises bare én gang, rett etter at den er laget.
            $_SESSION['ny_api_nokkel'] = api_key_create((int)$u['id'], $keyName);
            redirect('min_side.php#api');
        }
    } elseif (isset($_POST['api_slett']) && api_keys_ready()) {
        api_key_delete((int)$u['id'], (int)$_POST['api_slett']);
        flash('API-nøkkelen er slettet. Tjenester som brukte den, kommer ikke inn lenger.');
        redirect('min_side.php#api');
    } elseif (isset($_POST['qrz_fjern'])) {
        q('UPDATE users SET qrz_user = NULL, qrz_pass_enc = NULL, qrz_session = NULL WHERE id = ?', [$u['id']]);
        unset($_SESSION['qrz_cache']);
        flash('QRZ.com-innloggingen er fjernet.');
        redirect('min_side.php');
    }
}

$apiReady = api_keys_ready();
$apiKeys = $apiReady ? api_keys_for((int)$u['id']) : [];
$newKey = $_SESSION['ny_api_nokkel'] ?? null;
unset($_SESSION['ny_api_nokkel']);
$utcLocal = fn(?string $t) => $t === null ? 'aldri' : (new DateTimeImmutable($t . ' UTC'))->setTimezone(local_tz())->format('d.m.Y H:i');

page_head('Min side', 'min_side');
?>
  <section class="place"><h2><?= h($u['callsign']) ?></h2><span class="meta">Min side</span></section>
  <?php if (!empty($GLOBALS['MIGRATE_ERROR']) && is_admin($u)): ?>
    <p class="err">Databaseoppdateringen feilet (bare administratorer ser dette): <?= h($GLOBALS['MIGRATE_ERROR']) ?></p>
  <?php endif; ?>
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

  <?php if ($own): ?>
  <section class="panel form-panel">
    <div class="panel-head"><h2>Navn og QTH i ringene</h2><?php if ($row['own_name'] || $row['own_qth']): ?><span class="meta">I bruk</span><?php endif; ?></div>
    <form method="post" class="stack pad">
      <?= csrf_field() ?>
      <p class="hint">Når en ringleder skriver kallesignalet ditt (også med /P, /M o.l.), fylles navn og QTH vanligvis inn fra QRZ.com eller kallesignallista til Nkom. Fyller du ut feltene her, brukes de i stedet. Nyttig når du er portabel eller på reise. La et felt stå tomt for å bruke vanlig oppslag for det feltet.</p>
      <label>Navn<input type="text" name="own_name" value="<?= h($f['own_name']) ?>" maxlength="80" autocomplete="off"></label>
      <label>QTH<input type="text" name="own_qth" value="<?= h($f['own_qth']) ?>" maxlength="80" autocomplete="off"></label>
      <?php if ($loc): ?>
      <label>Gridlokator<input type="text" name="locator" value="<?= h($f['locator']) ?>" maxlength="10" placeholder="f.eks. JO59jw" autocapitalize="characters" autocomplete="off" spellcheck="false">
        <span class="hint">Endrer ikke QTH i deltakerlisten. Gridlokatoren brukes til å beregne bølgeutbredelsen mellom deg og de andre deltakerne på ringsiden: avstand, retning, utstrålingsvinkel og QSO-sjanse. Står feltet tomt, brukes postnummeret ditt i kallesignallista til Nkom.</span></label>
      <?php endif; ?>
      <div class="row"><button type="submit" name="eget" value="1">Lagre</button></div>
    </form>
  </section>
  <?php endif; ?>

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

  <section class="panel form-panel">
    <div class="panel-head"><h2>QRZ.com</h2><?php if ($row['qrz_user']): ?><span class="meta">Koblet til som <?= h($row['qrz_user']) ?></span><?php endif; ?></div>
    <form method="post" class="stack pad" autocomplete="off">
      <?= csrf_field() ?>
      <p class="hint">Med din egen innlogging til QRZ.com fylles navn og QTH inn automatisk når du legger til et kallesignal i ringlista. Du kan fortsatt endre feltene selv. Passordet lagres kryptert og vises ikke for noen. Fullt navn og adresse krever et XML-abonnement hos QRZ.com. Uten QRZ.com hentes navn og QTH fra kallesignallista til Nkom.</p>
      <label>Brukernavn på QRZ.com<input type="text" name="qrz_user" value="<?= h($f['qrz_user']) ?>" maxlength="40" autocapitalize="characters" autocomplete="off" required></label>
      <label>Passord på QRZ.com<input type="password" name="qrz_pass" autocomplete="new-password" required>
        <?php if ($row['qrz_user']): ?><span class="hint">Skriv passordet på nytt for å endre innloggingen.</span><?php endif; ?></label>
      <div class="row">
        <button type="submit" name="qrz" value="1"><?= $row['qrz_user'] ? 'Lagre' : 'Koble til' ?></button>
      </div>
    </form>
    <?php if ($row['qrz_user']): ?>
    <form method="post" class="pad">
      <?= csrf_field() ?>
      <button type="submit" name="qrz_fjern" value="1" class="ghost">Fjern QRZ.com</button>
    </form>
    <?php endif; ?>
  </section>

  <?php if ($apiReady): ?>
  <section class="panel form-panel" id="api">
    <div class="panel-head"><h2>API-nøkler</h2><?php if ($apiKeys): ?><span class="meta"><?= count($apiKeys) ?> i bruk</span><?php endif; ?></div>
    <div class="stack pad">
      <p class="hint">Med en API-nøkkel kan andre programmer og tjenester lese ringene og styre dem for deg, for eksempel starte og avslutte ringer og sjekke inn deltakere. Nøkkelen kan gjøre det samme som du kan på siden, så behandle den som et passord. Se <a href="manual.php#api">API i brukermanualen</a>.</p>
      <?php if ($newKey): ?>
        <div class="flash">
          <p><b>Ny nøkkel:</b> kopier den nå. Den vises ikke igjen.</p>
          <p><code class="api-key" id="nyNokkel"><?= h($newKey) ?></code> <button type="button" class="mini ghost" id="kopierNokkel">Kopier</button></p>
        </div>
        <script>
          document.getElementById('kopierNokkel').addEventListener('click', function () {
            var b = this;
            navigator.clipboard.writeText(document.getElementById('nyNokkel').textContent).then(function () { b.textContent = 'Kopiert'; });
          });
        </script>
      <?php endif; ?>
      <?php if ($apiKeys): ?>
        <table class="api-keys">
          <thead><tr><th>Navn</th><th>Nøkkel</th><th>Laget</th><th>Sist brukt</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($apiKeys as $k): ?>
            <tr>
              <td><?= h($k['name']) ?></td>
              <td><code><?= h($k['prefix']) ?>…</code></td>
              <td><?= h($utcLocal($k['created_at'])) ?></td>
              <td><?= h($utcLocal($k['last_used_at'])) ?></td>
              <td>
                <form method="post" onsubmit="return confirm('Slette nøkkelen «' + <?= h(json_encode($k['name'])) ?> + '»? Tjenester som bruker den, kommer ikke inn lenger.');">
                  <?= csrf_field() ?>
                  <button type="submit" name="api_slett" value="<?= (int)$k['id'] ?>" class="mini ghost">Slett</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
      <form method="post" class="stack" autocomplete="off">
        <?= csrf_field() ?>
        <label>Navn på ny nøkkel<input type="text" name="api_navn" maxlength="60" placeholder="f.eks. RingSDR" required></label>
        <div class="row"><button type="submit" name="api_ny" value="1">Lag nøkkel</button></div>
      </form>
    </div>
  </section>
  <?php endif; ?>

  <section class="panel form-panel">
    <div class="panel-head"><h2>Slett bruker</h2></div>
    <form method="post" class="stack pad" id="slett-bruker">
      <?= csrf_field() ?>
      <p class="hint">Sletter brukeren <?= h($u['callsign']) ?> med navn, e-post, passord og QRZ.com-innlogging. Ringer, deltakerlister, rapporter og logger blir liggende. Ringer du har laget, kan fortsatt ledes av <?= h($u['callsign']) ?> og de godkjente ringlederne hvis du registrerer deg på nytt. Sletting kan ikke angres.</p>
      <input type="hidden" name="bekreft" value="">
      <div class="row"><button type="submit" name="slett_bruker" value="1" class="danger solid">Slett brukeren min</button></div>
    </form>
  </section>
  <script>
    document.getElementById('slett-bruker').addEventListener('submit', function (e) {
      var cs = <?= json_encode($u['callsign']) ?>;
      if (!confirm('Vil du slette brukeren ' + cs + '? Ringer og logger beholdes, men selve brukeren forsvinner.')
          || !confirm('Er du helt sikker? Brukeren ' + cs + ' slettes for godt, og det kan ikke angres.')) {
        e.preventDefault();
        return;
      }
      this.elements.bekreft.value = 'SLETT';
    });
  </script>
<?php
page_foot();

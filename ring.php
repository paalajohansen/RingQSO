<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$ring = find_ring((int)($_GET['id'] ?? 0));
$date = $_GET['dato'] ?? null;
if ($ring && !valid_ymd($date)) {
    // Uten dato: neste gang ringen holdes, ellers siste gang den ble holdt.
    $date = next_date($ring) ?? q('SELECT MAX(date) FROM ring_sessions WHERE ring_id = ?', [$ring['id']])->fetchColumn() ?: null;
}
$occ = ($ring && $date) ? occurrence($ring, $date) : null;
if (!$occ) {
    http_response_code(404);
    page_head('Fant ikke ringen');
    echo '<p class="empty">' . ($ring ? h($ring['name']) . ' holdes ikke denne dagen.' . (($pause = format_pause($ring)) ? ' ' . h($pause) . '.' : '') : 'Fant ikke ringen.') . ' <a href="kalender.php">Til kalenderen</a></p>';
    page_foot();
    exit;
}
$user = current_user();
$leader = can_lead($ring, $user);
$day = new DateTimeImmutable($date);
$leaders = ring_leaders((int)$ring['id']);
require_once __DIR__ . '/inc/kopa.php';
// KOPA: loggeaktivitet med operatører i stedet for ringledere, logging som «Kun innsjekk», poeng og rekrutter.
$kopa = is_kopa($ring);
$checkinOnly = !empty($ring['checkin_only']) || $kopa;
$word = $kopa ? 'aktiviteten' : 'ringen';
$freq = occurrence_freq($ring, $occ);
$moved = freq_moved($ring, $occ);
// Egen stasjon (effekt og antenne) for båndet til ringen, til QSO-sjansen. Bare for innloggede og bare på amatørbånd.
$station = null;
if ($user) {
    require_once __DIR__ . '/inc/stasjon.php';
    $band = adif_band((float)$freq);
    // Ikke over 75 MHz: QSO-sjansen fra Radiovær gjelder HF og 6 m/4 m, ikke VHF/UHF.
    $station = ($band !== '' && (float)$freq <= 75) ? station_for((int)$user['id'], $band) : null;
    // Gridlokatoren hentes fra Min side. Er den tom der, kan den skrives inn her og lagres på Min side.
    require_once __DIR__ . '/inc/avstand.php';
    $myLocator = ($station && has_locator_field()) ? (string)q('SELECT locator FROM users WHERE id = ?', [$user['id']])->fetchColumn() : null;
}

page_head($ring['name']);
?>
  <section class="ring-head">
    <div class="place">
      <h2><?= h($ring['name']) ?></h2>
      <span class="badge status-<?= h($occ['status']) ?>" id="status"><?= h(STATUS_LABEL[$occ['status']]) ?></span>
      <span class="badge viewers" id="viewers" hidden title="Antall som har denne ringsiden åpen akkurat nå, deg selv medregnet"></span>
    </div>
    <div class="facts">
      <div><span class="lbl">Frekvens</span><span class="big" id="freq"><?= h(format_freq($freq)) ?></span><span class="sub freq-moved" id="freqMoved"<?= $moved ? '' : ' hidden' ?>>Flyttet fra <span id="ringFreq"><?= h(format_freq($ring['freq_mhz'])) ?></span></span></div>
      <div><span class="lbl">Modus</span><span class="big"><?= h($ring['mode']) ?></span></div>
      <div><span class="lbl"><a href="kalender.php?d=<?= h($date) ?>"><?= h(ucfirst(format_day($day))) ?></a></span><span class="big">kl. <?= h(hm($occ['start_time'])) ?></span></div>
      <div><span class="lbl">Fast</span><span class="sub"><?= $ring['one_day'] ? 'Nei, bare denne dagen' : h(format_weekly($ring)) ?><?= ($pause = format_pause($ring)) ? ' · ' . h(lcfirst($pause)) : '' ?><?= $kopa ? ' · KOPA' : ($checkinOnly ? ' · kun innsjekk' : '') ?></span></div>
      <div><span class="lbl"><?= $kopa ? 'Operatør' : 'Ringleder' ?></span><span class="sub"><?= h(implode(', ', array_merge(array_filter([$ring['owner_callsign']]), $leaders))) ?></span></div>
      <div><span class="lbl">Statistikk</span><span class="sub"><a href="<?= $kopa ? 'kopa.php' : 'statistikk.php?id=' . (int)$ring['id'] ?>"><?= $kopa ? 'KOPA-poeng' : 'Se tallene' ?></a></span></div>
      <div class="listen" id="listen" hidden>
        <span class="lbl">Live SDR</span>
        <span class="listen-btns">
          <button type="button" class="ghost mini" id="listenBtn" aria-pressed="false" hidden title="Hør ringen live fra RingSDR">Lytt</button>
          <button type="button" class="ghost mini pick" id="listenPick" aria-haspopup="menu" aria-expanded="false" aria-label="Velg mottaker" hidden>▾</button>
          <span class="listen-menu" id="listenMenu" role="menu" hidden></span>
        </span>
        <span class="listen-status" id="listenStatus" aria-live="polite"></span>
        <audio id="lyd" preload="none"></audio>
      </div>
    </div>
    <?php if ($ring['notes'] !== '' && $occ['status'] !== 'avsluttet'): ?><p class="ring-notes"><?= nl2br(h($ring['notes'])) ?></p><?php endif; ?>
  </section>

  <section class="ring-message when-open" id="ringMessage"<?= ($occ['message'] ?? '') === '' ? ' hidden' : '' ?> aria-live="polite">
    <span class="lbl">Beskjed fra ringleder</span>
    <p id="ringMessageText"><?= h((string)($occ['message'] ?? '')) ?></p>
  </section>

  <?php if ($leader): ?>
  <form class="add message-form when-open" id="messageForm" method="post" autocomplete="off">
    <input type="text" name="message" maxlength="200" value="<?= h((string)($occ['message'] ?? '')) ?>" placeholder="Beskjed til alle som ser ringen, f.eks. «Ringen flyttes til 3,650»" aria-label="Beskjed fra ringleder">
    <button type="submit">Vis beskjed</button>
    <button type="button" class="ghost" id="messageClear">Fjern</button>
    <span class="hint">Vises for alle under ringinformasjonen til du fjerner den eller avslutter ringen.</span>
  </form>
  <?php endif; ?>

  <?php if ($leader): ?>
  <form class="add freq-form" id="freqForm" method="post" autocomplete="off">
    <label class="lbl" for="freqInput">Frekvens denne dagen</label>
    <input type="text" name="freq" id="freqInput" class="freq" data-freq data-mode="<?= h($ring['mode']) ?>" data-warn="freqWarn" inputmode="decimal" maxlength="12" value="<?= h(freq_input($freq)) ?>" placeholder="<?= h(freq_input($ring['freq_mhz'])) ?>" aria-label="Frekvens i MHz denne dagen">
    <span class="unit">MHz</span>
    <button type="submit">Bytt frekvens</button>
    <button type="button" class="ghost" id="freqReset"<?= $moved ? '' : ' hidden' ?>>Tilbake til <?= h(format_freq($ring['freq_mhz'])) ?></button>
    <p class="freq-warn" id="freqWarn" hidden role="status"></p>
    <span class="hint">Hvis frekvensen er opptatt. Gjelder bare <?= h(format_day($day)) ?> og vises for alle som ser ringen, i kalenderen og i loggen. Den faste frekvensen endres under Endre.</span>
  </form>
  <?php endif; ?>

  <section class="now-speaking" id="speaking" hidden aria-live="polite">
    <span class="lbl">Prater nå</span>
    <span class="best" id="speakingCall"></span>
    <span class="sub" id="speakingInfo"></span>
  </section>

  <?php if ($station || ($kopa && $leader)): ?>
  <section class="panel station" id="stationPanel">
    <div class="panel-head">
      <h2>Din stasjon <span class="meta"><?= $station ? h($station['band']) . ' · ' : '' ?><?= h($ring['mode']) ?></span></h2>
      <span class="hint" id="stationStatus" role="status"><?= $station ? ($station['saved'] ? 'Lagret for ' . h($station['band']) : 'Ikke lagret ennå, standardvalg') : '' ?></span>
    </div>
    <?php if ($kopa && $leader): ?>
    <!-- KOPA: klubbstasjonen, den ansvarlige operatøren og rekrutten som kjører nå. Lagres for denne dagen. -->
    <form class="add station-form kopa-form pad" id="kopaForm" autocomplete="off">
      <label>Klubbkallesignal<input type="text" name="club" maxlength="16" value="<?= h((string)($occ['kopa_club'] ?? '')) ?>" placeholder="f.eks. LA1K" autocapitalize="characters" spellcheck="false"></label>
      <label>Ansvarlig operatør<input type="text" name="operator" maxlength="16" value="<?= h((string)($occ['kopa_operator'] ?? '')) ?>" placeholder="<?= h($user['callsign']) ?>" autocapitalize="characters" spellcheck="false"></label>
      <label class="recruit">Rekrutt<input type="text" name="recruit" maxlength="80" value="<?= h((string)($occ['kopa_recruit'] ?? '')) ?>" placeholder="Navnet på rekrutten som kjører nå"></label>
      <span class="hint">Klubbkallesignalet blir stasjonskallesignal og den ansvarlige operatøren operatør i loggen. Rekrutten føres på hver kontakt som logges, til du bytter navn. Poeng: 1 per 10 km fra klubbstasjonen (minst 1) ganger 1 (LA1ABC), 2 (/M), 3 (/P og /MM) eller 4 (/AM). Klubbkallesignalet får <?= kopa_num(KOPA_CLUB_POINTS) ?> poeng per aktivitet og den ansvarlige operatøren <?= kopa_num(KOPA_OPERATOR_POINTS_PER_QUARTER) ?> per påbegynte kvarter fra første kontakt.</span>
    </form>
    <p class="err pad" id="kopaErr" hidden></p>
    <?php endif; ?>
    <?php if ($station): ?>
    <form class="add station-form pad" id="stationForm" autocomplete="off">
      <label>Effekt<span class="unit-wrap"><input type="number" name="power_w" min="1" max="<?= STATION_MAX_W ?>" step="1" inputmode="numeric" value="<?= (int)$station['power_w'] ?>" required> <span class="unit">W</span></span></label>
      <label>Antenne<select name="antenna">
        <?php foreach (STATION_ANTENNAS as $key => [$label, $dbi]): ?>
        <option value="<?= h($key) ?>" data-dbi="<?= h(number_format($dbi, 1, ',', '')) ?>"<?= $station['antenna'] === $key ? ' selected' : '' ?>><?= h($label) ?> (<?= h(number_format($dbi, 1, ',', '')) ?> dBi)</option>
        <?php endforeach; ?>
        <option value="tilpasset"<?= $station['antenna'] === 'tilpasset' ? ' selected' : '' ?>>Tilpasset …</option>
      </select></label>
      <label>Støygulv<select name="smeter" title="Bakgrunnsstøyen på S-meteret, lest av med antennen tilkoblet på en ledig frekvens">
        <option value=""<?= $station['smeter'] === null ? ' selected' : '' ?>>Ikke oppgitt</option>
        <?php for ($i = 1; $i <= 9; $i++): ?><option value="<?= $i ?>"<?= $station['smeter'] === $i ? ' selected' : '' ?>>S<?= $i ?></option><?php endfor; ?>
      </select></label>
      <?php if ($myLocator !== null): ?>
      <label class="locator">Gridlokator<input type="text" name="locator" maxlength="10" value="<?= h($myLocator) ?>" placeholder="f.eks. JO59jw" autocapitalize="characters" spellcheck="false"<?= $myLocator !== '' ? ' readonly title="Hentet fra Min side. Endres der."' : ' title="Lagres på Min side første gang"' ?>></label>
      <?php endif; ?>
      <label class="gain"<?= $station['antenna'] === 'tilpasset' ? '' : ' hidden' ?>>Forsterkning<span class="unit-wrap"><input type="text" name="gain_dbi" inputmode="decimal" maxlength="5" value="<?= $station['gain_dbi'] === null ? '' : h(number_format($station['gain_dbi'], 1, ',', '')) ?>" placeholder="2,1"> <span class="unit">dBi</span></span></label>
      <?php if ($myLocator !== null): ?>
      <span class="hint">Gridlokatoren endrer ikke QTH i deltakerlisten. Den brukes til å beregne bølgeutbredelsen mellom deg og de andre deltakerne.</span>
      <?php endif; ?>
    </form>
    <p class="err pad" id="stationErr" hidden></p>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($leader): ?>
  <section class="panel leader" id="leaderPanel">
    <div class="panel-head">
      <h2><?= $kopa ? 'Operatør' : 'Ringleder' ?></h2>
      <div class="row">
        <button type="button" data-act="start" class="when-planlagt">Start <?= $word ?></button>
        <?php if (!$kopa): ?>
        <button type="button" data-act="next" class="when-aktiv">Neste</button>
        <button type="button" data-act="silence" class="ghost when-aktiv">Ingen prater</button>
        <?php endif; ?>
        <button type="button" data-act="end" class="ghost when-aktiv">Avslutt <?= $word ?></button>
        <button type="button" data-act="reopen" class="ghost when-avsluttet"><?= $kopa ? 'Start igjen' : 'Åpne igjen' ?></button>
        <a class="btn ghost" href="ring_rediger.php?id=<?= (int)$ring['id'] ?>">Endre</a>
      </div>
    </div>
    <!-- Vises mens «Avslutt ringen» venter på QSO-sjansen fra Radiovær (inc/propagasjon.php), forsvinner når ringen er avsluttet. -->
    <p class="busy pad" id="endBusy" role="status" hidden><span class="spinner" aria-hidden="true"></span><?= ucfirst($word) ?> avsluttes … Venter på API-kall til Radiovær.</p>
    <?php if ($checkinOnly): ?>
    <!-- Kun innsjekk: kallesignal og rapport sendt/mottatt på første linje, navn og QTH på linja under. -->
    <form class="add checkin pad when-open" id="addForm" autocomplete="off">
      <div class="checkin-row">
        <label class="call">Kallesignal<input type="text" name="callsign" required autocapitalize="characters"></label>
        <label>Sendt<input type="text" name="sent" class="rst" inputmode="numeric" maxlength="8" placeholder="59"></label>
        <label>Mottatt<input type="text" name="rcvd" class="rst" inputmode="numeric" maxlength="8" placeholder="59"></label>
      </div>
      <div class="checkin-row">
        <input type="text" name="name" placeholder="Navn" aria-label="Navn">
        <input type="text" name="qth" placeholder="QTH" aria-label="QTH">
        <button type="submit">Legg til</button>
        <?php if (!$kopa): ?><button type="submit" class="ghost" data-qrt="1" title="Legg til og marker som QRT med en gang">Inn/ut</button><?php endif; ?>
      </div>
    </form>
    <?php else: ?>
    <form class="add pad when-open" id="addForm" autocomplete="off">
      <input type="text" name="callsign" placeholder="Kallesignal" aria-label="Kallesignal" required autocapitalize="characters">
      <input type="text" name="name" placeholder="Navn" aria-label="Navn">
      <input type="text" name="qth" placeholder="QTH" aria-label="QTH">
      <button type="submit">Legg til</button>
      <button type="submit" class="ghost" data-qrt="1" title="Legg til og marker som QRT med en gang">Inn/ut</button>
    </form>
    <?php endif; ?>
    <?php if ($occ['status'] === 'planlagt' && !can_start_now($occ)): ?>
    <p class="hint pad when-planlagt"><?= h(wrong_day_message($occ)) ?></p>
    <?php endif; ?>
    <p class="hint pad" id="qrzInfo" hidden></p>
    <p class="err pad" id="leaderErr" hidden></p>
  </section>
  <?php endif; ?>

  <section class="panel" id="partPanel">
    <div class="panel-head">
      <h2>Deltakere <span class="meta" id="count"></span><?php if ($user): ?> <button type="button" class="mini ghost widen" id="widen" aria-pressed="false" title="Gjør tabellen bredere og vis avstand, azimut, utstrålingsvinkel og sannsynlighet for QSO">Utvid</button><?php endif; ?></h2>
      <?php if ($user): ?>
      <div class="legend when-open">Rapportene du skriver er bare synlige for deg.<?= $kopa ? ' Samme kallesignal kan logges flere ganger, én gang for hver rekrutt.' : ' Notatene blir bare i denne nettleserfanen og slettes når du forlater siden.' ?></div>
      <div class="legend when-avsluttet">Rapportene du skrev er bare synlige for deg. <a href="rapporter.php">Alle dine tidligere aktiviteter</a></div>
      <?php else: ?>
      <div class="legend when-open"><a href="logginn.php?neste=<?= urlencode('ring.php?' . ($_SERVER['QUERY_STRING'] ?? '')) ?>">Logg inn</a> for å skrive rapporter til loggen.<?= $kopa ? '' : ' Notatene blir bare i denne nettleserfanen og slettes når du forlater siden.' ?></div>
      <?php endif; ?>
    </div>
    <div class="scroll"><table class="plist" id="plist"></table></div>
    <p class="empty pad" id="noParticipants" hidden>Ingen deltakere ennå.</p>
    <?php if ($user): ?>
    <p class="hint pad wide-only" id="wideInfo">Utstrålingsvinkelen er den beste vinkelen over horisonten for å nå stasjonen med ett eller to hopp på frekvensen til ringen, regnet ut av <a href="https://johansenutvikling.no/radiovaer/" target="_blank" rel="noopener">Radiovær</a> <span id="wideWhen">med lagene i ionosfæren nå</span>. MUF er den høyeste frekvensen som når fram. QSO er sjansen i prosent for å få gjennomført en QSO, med stasjonen din over, modusen til ringen og motstasjonens lagrede stasjon (ellers 100 W og dipol). Hold musen over en verdi for mer.</p>
    <?php endif; ?>
  </section>

  <section class="panel when-avsluttet" id="logPanel">
    <div class="panel-head"><h2>Last ned loggen</h2></div>
    <?php if ($user): ?>
    <form class="add pad" method="get" action="logg.php" id="logForm">
      <input type="hidden" name="id" value="<?= (int)$ring['id'] ?>">
      <input type="hidden" name="dato" value="<?= h($date) ?>">
      <button type="submit">Last ned ADIF</button>
      <button type="submit" formaction="deltakerliste.php">Last ned deltakerliste</button>
      <span class="hint" id="logHint">Loggen inneholder alle deltakerne, med rapportene du skrev. Uten rapport blir feltene blanke.</span>
    </form>
    <?php else: ?>
    <p class="pad"><a href="logginn.php?neste=<?= urlencode('ring.php?' . ($_SERVER['QUERY_STRING'] ?? '')) ?>">Logg inn</a> for å laste ned loggen som ADIF.</p>
    <?php endif; ?>
  </section>

<?php
$lookup = false;
if ($leader) {
    require_once __DIR__ . '/inc/nkom.php';
    $hasQrz = (bool)q('SELECT qrz_pass_enc IS NOT NULL FROM users WHERE id = ?', [$user['id']])->fetchColumn();
    // Uten QRZ.com og Nkom-liste slås det likevel opp, for navn og QTH som deltakerne har fylt ut på Min side.
    $lookup = $hasQrz ? 'qrz' : (nkom_available() ? 'nkom' : 'egen');
}
?>
<script>
window.RING = <?= json_encode([
    'id' => (int)$ring['id'],
    'date' => $date,
    // Ringen kan startes fra dette tidspunktet (millisekunder) og ut dagen den holdes, ellers vises feilmeldingen.
    'earliestStart' => earliest_start($occ)->getTimestamp() * 1000,
    'wrongDay' => wrong_day_message($occ),
    'pastDay' => 'Ringen var satt opp for ' . format_day($day) . ' kl. ' . hm($occ['start_time']) . ' og kan ikke startes nå.',
    // Planlagt start (millisekunder). RingSDR-strømmen går fra 5 minutter før, til Lytt-knappen.
    'startAt' => (new DateTimeImmutable($occ['date'] . ' ' . $occ['start_time'], local_tz()))->getTimestamp() * 1000,
    'mhz' => (float)$freq,
    'tz' => local_tz()->getName(),
    'csrf' => csrf_token(),
    'status' => $occ['status'],
    'me' => $user ? $user['callsign'] : null,
    // På tale (SSB, AM, FM) skrives 5915 om til 59+15 når rapportfeltet forlates eller man trykker Enter.
    'phone' => in_array($ring['mode'], ['SSB', 'AM', 'FM'], true),
    // Navn og QTH slås opp for ringledere: det deltakeren selv har fylt ut på Min side, ellers fra QRZ.com
    // hvis ringlederen har lagt inn egen QRZ-innlogging, ellers fra Nkom-lista.
    'qrz' => $lookup,
    'nkomDate' => $lookup === 'nkom' ? nkom_date() : '',
    // Til QSO-sjansen: modus fra ringen og egen stasjon (effekt, antenne, dBi) for båndet.
    'mode' => $ring['mode'],
    'apiMode' => $station ? station_api_mode($ring['mode']) : null,
    // Båndbredden støygulvet leses av i (CW-filter på CW-ringer), sendes som smeter_bw.
    'smeterBw' => $station ? station_smeter_bw($ring['mode']) : null,
    'station' => $station,
    // KOPA: poengkolonne og rekrutt i stedet for notat, ingen prater/QRT/ropert.
    'kopa' => $kopa,
    'word' => $word,
], JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php
page_foot(['assets/frekvens.js', 'assets/ring.js', 'assets/lytt.js']);

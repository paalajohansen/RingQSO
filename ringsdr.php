<?php
// Status for RingSDR: hvilke ringer som strømmes nå, og hvordan mottakerne hører dem (SNR, forsinkelse, lyttere).
// Selve tallene hentes i nettleseren fra https://sdr.ringqso.no/status/ringsdr-status.json (assets/ringsdr.js).
// Her legger vi bare ved ringene fra i går til i morgen, så frekvensen kan kobles til navnet på ringen.
// ?demo=1 viser eksempeldata, til test når ingen ring går.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$today = new DateTimeImmutable(today_local());
$rings = [];
foreach (occurrences_range($today->modify('-1 day')->format('Y-m-d'), $today->modify('+1 day')->format('Y-m-d')) as $list) {
    foreach ($list as $o) {
        $rings[] = [
            'khz' => round((float)$o['freq_mhz'] * 1000, 1),
            'name' => $o['name'],
            'url' => 'ring.php?id=' . (int)$o['id'] . '&dato=' . $o['date'],
            'status' => $o['status'],
            'startAt' => (new DateTimeImmutable($o['date'] . ' ' . $o['time'], local_tz()))->getTimestamp() * 1000,
        ];
    }
}

page_head('RingSDR', 'statistikk');
?>
  <section class="place">
    <h2>RingSDR</h2>
    <span class="meta">Mottakerne som lytter på ringene akkurat nå. Oppdateres hvert 5. sekund.</span>
    <a class="btn ghost" href="statistikk.php">Til statistikken</a>
  </section>

  <p class="meta sdr-updated" id="sdrUpdated" aria-live="polite">Henter status …</p>
  <div class="sdr-rings" id="sdrRings"></div>

  <p class="legend">SNR er signal/støy hos mottakeren. Forsinkelse er omtrent hvor langt bak lytteren ligger. «Auto» bruker den mottakeren som er merket «I bruk».</p>
<script>window.RINGSDR = <?= json_encode(['rings' => $rings, 'demo' => isset($_GET['demo'])], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php
page_foot(['assets/ringsdr.js']);

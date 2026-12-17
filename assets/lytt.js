// Lytt-knappen på ringsiden: spiller live lyd fra RingSDR (https://sdr.ringqso.no/<frekvens i kHz>.mp3).
// RingSDR lager en strøm for ringer mellom 1 og 30 MHz, fra 5 minutter før planlagt start (eller når ringen
// startes) til ringen avsluttes. Knappen vises når status-json.xsl sier at strømmen er live (sjekkes høyst hvert
// 30. sekund, fra en time før start). Strømmen kan komme tidligere enn 5 minutter før; da vises knappen også. RingSDR-spilleren holder forsinkelsen på rundt 1 sekund med fetch og
// Media Source Extensions; på iPhone uten MSE spiller den adressen direkte og ligger lenger bak.
// Bare én ring spilles om gangen, også på tvers av faner: starter du en ny, stoppes den forrige.
(function () {
  'use strict';
  const R = window.RING;
  const box = document.getElementById('listen');
  if (!R || !box) return;

  const SDR = 'https://sdr.ringqso.no/';
  const EARLY = 5 * 60 * 1000;       // strømmen skal gå fra 5 minutter før planlagt start
  const LOOK = 60 * 60 * 1000;       // men sjekk fra en time før, i tilfelle RingSDR starter den tidligere
  const CHECK_EVERY = 30 * 1000;     // status-json.xsl høyst hvert 30. sekund per besøkende
  // Når ringen startes (eller frekvensen endres) mens siden er åpen, tar det litt tid før RingSDR har strømmen
  // oppe. Så lenge vises knappen med «Venter på strømmen …», og spilleren prøver igjen til den kommer, i stedet
  // for at knappen først dukker opp ved neste statussjekk (opptil 30 sekunder senere).
  const WAIT = 2 * 60 * 1000;
  const btn = document.getElementById('listenBtn');
  const out = document.getElementById('listenStatus');
  const audio = document.getElementById('lyd');
  const now = () => (window.siteNow ? window.siteNow().getTime() : Date.now());

  let status = R.status;
  let mhz = R.mhz;
  let player = null;     // RingSDRSpiller mens vi spiller
  let playingKhz = null;
  let live = null;       // true/false fra siste sjekk, null = ikke sjekket eller sjekken feilet
  let checkedAt = 0;
  let checking = false;
  let scriptState = '';  // '', 'laster', 'ok', 'feil'
  let lagTimer = null;
  let note = '';         // siste melding etter stopp (frakoblet osv.)
  let waitUntil = 0;     // til da regnes «ikke live» som «ikke live ennå»
  let wasInWindow = null;
  let lastKhz = null;

  const khz = () => Math.round(mhz * 1000);
  const streamUrl = (k) => SDR + k + '.mp3';

  // Kan ringen ha en strøm nå? (1–30 MHz, ikke avsluttet, startet eller starter innen `before` ms.)
  function eligible(before) {
    if (!(mhz >= 1 && mhz <= 30)) return false;
    if (status === 'avsluttet') return false;
    if (status === 'aktiv') return true;
    return now() >= R.startAt - (before || LOOK);
  }
  // Skal strømmen være der nå? (startet, eller starter innen 5 minutter)
  const inWindow = () => eligible(EARLY);

  function loadScript() {
    if (scriptState) return;
    scriptState = 'laster';
    const s = document.createElement('script');
    s.src = SDR + 'ringsdr-spiller.js';
    s.onload = () => { scriptState = window.RingSDRSpiller ? 'ok' : 'feil'; update(); };
    s.onerror = () => { scriptState = 'feil'; update(); };
    document.head.appendChild(s);
  }

  // Er strømmen for frekvensen live? Icecast gir én kilde som objekt, flere som liste.
  function checkLive() {
    if (checking || document.hidden) return;
    if (checkedAt && now() - checkedAt < CHECK_EVERY) return; // aldri oftere enn hvert 30. sekund
    checking = true;
    checkedAt = now();
    fetch(SDR + 'status-json.xsl', { cache: 'no-store' })
      .then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then((j) => {
        let src = (j && j.icestats && j.icestats.source) || [];
        if (!Array.isArray(src)) src = [src];
        const path = '/' + khz() + '.mp3';
        live = src.some((s) => {
          try { return new URL(s.listenurl).pathname === path; } catch (e) { return false; }
        });
        if (live) waitUntil = 0; // er strømmen først oppe, betyr «ikke live» senere at den er borte
      })
      // Kan vi ikke lese statusen, viser vi knappen likevel og lar spilleren prøve.
      .catch(() => { live = null; })
      .finally(() => { checking = false; update(); });
  }

  // Statusen står under knappen og skal være kort, så boksen får plass på samme linje som resten av ringinformasjonen.
  // Bare det før første komma eller parentes vises; hele teksten ligger i title (holder musen over).
  function setStatus(text, cls, title) {
    const m = text.match(/^(.*?)(?:, | \()/);
    out.textContent = m ? m[1] : text;
    out.title = title || (m ? text : '');
    out.className = 'listen-status' + (cls ? ' ' + cls : '');
  }

  function showLag() {
    if (!player) return;
    const lag = player.etterslep();
    if (audio.paused || !(lag > 0)) return;
    setStatus(lag.toFixed(1).replace('.', ',') + ' s bak', 'on');
  }

  function start() {
    if (player || scriptState !== 'ok') return;
    stopOthers();
    note = '';
    playingKhz = khz();
    btn.textContent = 'Stopp';
    btn.classList.add('on');
    btn.setAttribute('aria-pressed', 'true');
    setStatus('Kobler til …');
    player = new window.RingSDRSpiller(audio, streamUrl(playingKhz), {
      onstatus: (s) => {
        if (!player) return;
        if (s.indexOf('kobler til') === 0) {
          setStatus('Kobler til …');
          // Kanskje strømmen er borte (ringen er avsluttet): sjekk når 30 sekunder er gått.
          checkLive();
        } else if (s.indexOf('spiller') === 0) {
          setStatus(s.indexOf('enkel') > 0 ? 'Spiller (mer forsinkelse)' : 'Spiller', 'on');
        }
      },
    });
    player.start(); // må skje i klikket, ellers stopper nettleseren lyden
    clearInterval(lagTimer);
    lagTimer = setInterval(showLag, 1000);
  }

  function stop(why) {
    clearInterval(lagTimer); lagTimer = null;
    if (player) { const p = player; player = null; p.stopp(); }
    playingKhz = null;
    note = why || '';
    btn.textContent = 'Lytt';
    btn.classList.remove('on');
    btn.setAttribute('aria-pressed', 'false');
    update();
  }

  // Bare én ring om gangen: si fra til andre faner når vi starter, og stopp når en annen fane starter.
  const tab = Math.random().toString(36).slice(2);
  const chan = 'BroadcastChannel' in window ? new BroadcastChannel('ringqso-lytt') : null;
  function stopOthers() {
    const msg = { tab, ring: R.id, t: Date.now() };
    if (chan) chan.postMessage(msg);
    else try { localStorage.setItem('ringqso.lytt', JSON.stringify(msg)); } catch (e) { /* privat modus */ }
  }
  function onOther(msg) { if (msg && msg.tab !== tab && player) stop('Stoppet, du lytter i en annen fane'); }
  if (chan) chan.onmessage = (e) => onOther(e.data);
  window.addEventListener('storage', (e) => {
    if (e.key === 'ringqso.lytt' && e.newValue) try { onOther(JSON.parse(e.newValue)); } catch (err) { /* */ }
  });

  function update() {
    const el = eligible();
    const win = inWindow();
    // Ringen ble aktuell (startet, eller 5 minutter før start) eller flyttet mens siden var åpen: vent på strømmen.
    if (win && wasInWindow !== null && (!wasInWindow || khz() !== lastKhz)) { waitUntil = now() + WAIT; if (khz() !== lastKhz) live = null; }
    // Første gang: en planlagt ring innen 5 minutter har kanskje ikke fått strømmen ennå.
    if (win && wasInWindow === null && status === 'planlagt') waitUntil = now() + WAIT;
    wasInWindow = win;
    lastKhz = khz();
    const waiting = live === false && now() < waitUntil;
    if (!el) {
      if (player) stop(status === 'avsluttet' ? 'Frakoblet, ringen er avsluttet' : 'Frakoblet');
      box.hidden = !note;
      btn.hidden = true;
      if (note) setStatus(note);
      return;
    }
    loadScript();
    checkLive();
    if (player) {
      if (khz() !== playingKhz) stop('Frakoblet, ringen flyttet til ny frekvens. Trykk Lytt igjen.');
      else if (live === false && !waiting) stop('Frakoblet, strømmen er borte');
      if (player) return;
    }
    // Før vinduet på 5 minutter vises knappen bare når strømmen faktisk er live.
    const show = scriptState === 'ok' && (live === true || (win && (live === null || waiting)));
    box.hidden = !show && !note;
    btn.hidden = !show;
    if (note && !(waiting && /^Frakoblet/.test(note))) setStatus(note);
    else if (show && !live && waiting) setStatus('Venter …', '', 'Venter på strømmen fra RingSDR');
    else setStatus('');
  }

  btn.addEventListener('click', () => { if (player) stop(''); else start(); });
  // Ringsiden henter status hvert 5. sekund; da får vi med oss start, avslutning og ny frekvens.
  document.addEventListener('ring:state', (e) => {
    const s = e.detail;
    if (!s) return;
    status = s.status;
    if (typeof s.mhz === 'number' && s.mhz > 0) mhz = s.mhz;
    update();
  });
  // Planlagte ringer: knappen dukker opp 5 minutter før start selv om ingenting annet endrer seg. Statussjekken
  // skjer fortsatt høyst hvert 30. sekund (checkLive), men oppdateres her hvert 5., så den kommer i tide.
  setInterval(() => { if (!document.hidden) update(); }, 5000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) update(); });
  audio.addEventListener('playing', () => { if (player && !out.classList.contains('on')) setStatus('Spiller', 'on'); });
  update();
})();

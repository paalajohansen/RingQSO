// Lytt-knappen på ringsiden: spiller live lyd fra RingSDR (https://sdr.ringqso.no/<frekvens i kHz>.mp3).
// RingSDR lager en strøm for ringer mellom 1 og 30 MHz, fra 5 minutter før planlagt start (eller når ringen
// startes) til ringen avsluttes. Knappen vises når status-json.xsl sier at strømmen er live (sjekkes høyst hvert
// 30. sekund, fra en time før start). Strømmen kan komme tidligere enn 5 minutter før; da vises knappen også. RingSDR-spilleren holder forsinkelsen på rundt 1 sekund med fetch og
// Media Source Extensions; på iPhone uten MSE spiller den adressen direkte og ligger lenger bak.
// Bare én ring spilles om gangen, også på tvers av faner: starter du en ny, stoppes den forrige.
// Har ringen flere mottakere (strømmer som 3686-lb7pj.mp3), vises en liten ▾-knapp ved Lytt med valget
// «Auto» (mikseren, beste mottaker) eller én mottaker (minst forsinkelse). Valget huskes i localStorage
// under samme nøkkel som RingSDRs egen knapp (ringsdr-valg: "auto" eller kallesignalet med små bokstaver).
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
  const pickBtn = document.getElementById('listenPick');
  const menu = document.getElementById('listenMenu');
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
  let receivers = [];    // [{ call: 'LB7PJ', mount: '3686-lb7pj.mp3' }] fra siste sjekk
  let choice = 'auto';   // 'auto' eller kallesignalet med små bokstaver (som i mount-navnet)
  try { choice = localStorage.getItem('ringsdr-valg') || 'auto'; } catch (e) { /* privat modus */ }

  // Navnet RingSDR bruker: kHz, med desimaler bare når de trengs (3686, 3686.5).
  function khz() {
    const hz = Math.round(mhz * 1e6);
    const k = Math.floor(hz / 1000), rest = hz % 1000;
    return rest ? (k + '.' + String(rest).padStart(3, '0')).replace(/0+$/, '') : String(k);
  }
  const streamUrl = (m) => SDR + m;
  // Strømmen som skal spilles: valgt mottaker hvis den sender, ellers Auto (mikseren).
  function chosenMount() {
    const r = choice !== 'auto' && receivers.find((x) => x.mount === khz() + '-' + choice + '.mp3');
    return r ? r.mount : khz() + '.mp3';
  }
  let playingMount = null;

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
        const mounts = src.map((s) => { try { return new URL(s.listenurl).pathname.slice(1); } catch (e) { return ''; } });
        live = mounts.includes(khz() + '.mp3');
        const pre = khz() + '-';
        receivers = mounts
          .filter((m) => m.startsWith(pre) && /^[a-z0-9_]+\.mp3$/.test(m.slice(pre.length)))
          .sort()
          .map((m) => ({ call: m.slice(pre.length, -4).toUpperCase().replace(/_/g, '/'), mount: m }));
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
    playingMount = chosenMount();
    btn.textContent = 'Stopp';
    btn.classList.add('on');
    btn.setAttribute('aria-pressed', 'true');
    setStatus('Kobler til …');
    player = new window.RingSDRSpiller(audio, streamUrl(playingMount), {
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
    playingMount = null;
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
    if (win && wasInWindow !== null && (!wasInWindow || khz() !== lastKhz)) { waitUntil = now() + WAIT; if (khz() !== lastKhz) { live = null; receivers = []; } }
    // Første gang: en planlagt ring innen 5 minutter har kanskje ikke fått strømmen ennå.
    if (win && wasInWindow === null && status === 'planlagt') waitUntil = now() + WAIT;
    wasInWindow = win;
    lastKhz = khz();
    const waiting = live === false && now() < waitUntil;
    if (!el) {
      if (player) stop(status === 'avsluttet' ? 'Frakoblet, ringen er avsluttet' : 'Frakoblet');
      box.hidden = !note;
      btn.hidden = true;
      showPick(false);
      if (note) setStatus(note);
      return;
    }
    loadScript();
    checkLive();
    if (player) {
      if (khz() !== playingKhz) stop('Frakoblet, ringen flyttet til ny frekvens. Trykk Lytt igjen.');
      else if (live === false && !waiting) stop('Frakoblet, strømmen er borte');
      else if (live && playingMount !== khz() + '.mp3' && !receivers.some((x) => x.mount === playingMount)) stop('Frakoblet, mottakeren sender ikke lenger. Velg Auto eller en annen.');
      if (player) { showPick(true); return; }
    }
    // Før vinduet på 5 minutter vises knappen bare når strømmen faktisk er live.
    const show = scriptState === 'ok' && (live === true || (win && (live === null || waiting)));
    box.hidden = !show && !note;
    btn.hidden = !show;
    showPick(show);
    if (note && !(waiting && /^Frakoblet/.test(note))) setStatus(note);
    else if (show && !live && waiting) setStatus('Venter …', '', 'Venter på strømmen fra RingSDR');
    else setStatus('');
  }

  // ---- Valg av mottaker ----
  function showPick(show) {
    pickBtn.hidden = !(show && receivers.length > 0);
    if (pickBtn.hidden) closeMenu();
    const auto = chosenMount() === khz() + '.mp3';
    pickBtn.classList.toggle('on', !auto);
    pickBtn.title = 'Mottaker: ' + (auto ? 'Auto (beste mottaker)' : choice.toUpperCase().replace(/_/g, '/'));
  }
  // SNR og hvilken mottaker Auto bruker nå, fra RingSDRs statusfil. Hentes bare når menyen åpnes, høyst hvert 5. sekund.
  let info = null, infoAt = 0;
  function fetchInfo() {
    if (Date.now() - infoAt < 5000) return Promise.resolve(info);
    infoAt = Date.now();
    return fetch(SDR + 'status/ringsdr-status.json', { cache: 'no-store' })
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => {
        const ring = j && Array.isArray(j.rings) ? j.rings.find((x) => x && String(x.freq_khz) === khz()) : null;
        info = ring || null;
        return info;
      })
      .catch(() => info);
  }
  function option(value, label, sub) {
    const b = document.createElement('button');
    b.type = 'button';
    b.setAttribute('role', 'menuitemradio');
    const on = value === 'auto' ? chosenMount() === khz() + '.mp3' : chosenMount() === khz() + '-' + value + '.mp3';
    b.setAttribute('aria-checked', on ? 'true' : 'false');
    b.className = on ? 'on' : '';
    b.append(label);
    if (sub) { const sm = document.createElement('small'); sm.textContent = sub; b.append(sm); }
    b.addEventListener('click', () => pick(value));
    return b;
  }
  function renderMenu() {
    const byCall = {};
    ((info && info.receivers) || []).forEach((r) => { if (r && r.call) byCall[String(r.call).toUpperCase()] = r; });
    const sel = info && info.selected ? String(info.selected).toUpperCase() : '';
    menu.replaceChildren(
      option('auto', 'Auto', sel ? 'bruker ' + sel + ' nå' : 'beste mottaker'),
      ...receivers.map((r) => {
        const x = byCall[r.call] || {};
        const bits = [];
        if (typeof x.snr_db === 'number') bits.push(x.snr_db.toFixed(0) + ' dB');
        if (x.usable === false) bits.push('henger etter');
        else bits.push('minst forsinkelse');
        return option(r.mount.slice(khz().length + 1, -4), r.call, bits.join(' · '));
      })
    );
  }
  function openMenu() {
    renderMenu();
    menu.hidden = false;
    pickBtn.setAttribute('aria-expanded', 'true');
    fetchInfo().then(() => { if (!menu.hidden) renderMenu(); });
  }
  function closeMenu() {
    if (menu.hidden) return;
    menu.hidden = true;
    pickBtn.setAttribute('aria-expanded', 'false');
  }
  function pick(value) {
    choice = value;
    try { localStorage.setItem('ringsdr-valg', value); } catch (e) { /* privat modus */ }
    closeMenu();
    // Spiller vi, byttes strømmen med en gang (klikket i menyen er brukerhandlingen nettleseren krever).
    if (player && chosenMount() !== playingMount) { stop(''); start(); }
    showPick(true);
  }
  pickBtn.addEventListener('click', (e) => { e.stopPropagation(); if (menu.hidden) openMenu(); else closeMenu(); });
  document.addEventListener('click', (e) => { if (!menu.hidden && !menu.contains(e.target)) closeMenu(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeMenu(); });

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

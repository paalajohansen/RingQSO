// Ringsiden: henter status jevnlig, viser deltakere og hvem som prater, lagrer egne rapporter og ringleder-handlinger.
// Notatene ved hver deltaker finnes bare i minnet her og forsvinner når man forlater siden.
(function () {
  const R = window.RING;
  const $ = (id) => document.getElementById(id);
  const table = $('plist');
  let state = null;
  let signature = '';
  let timer = null;
  const notes = new Map();
  // Sendt- og Mottatt-rapportene for hver deltaker i ringen, eldste først (api.php: reports[pid].hist.sent/rcvd).
  // Nøkkelen er «pid:felt», for eksempel «12:sent».
  const hist = new Map();
  const histKey = (inp) => inp.dataset.pid + ':' + inp.dataset.field;
  const setHist = (pid, h) => ['sent', 'rcvd'].forEach((f) => hist.set(pid + ':' + f, (h && h[f]) || []));
  let editing = null; // deltakeren ringlederen retter navn og QTH på nå
  // Tilfeldig nøkkel for denne fanen (fra topp.js), bare til seertellerne. Den knyttes ikke til hvem du er.
  const viewer = window.SEER || Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
  let viewerTimer = null;

  // Selve kallesignalet uten prefiks og suffiks, som base_callsign() i PHP.
  const baseCall = (cs) => String(cs || '').replace(/\s+/g, '').toUpperCase().split('/').sort((a, b) => b.length - a.length)[0];
  // Avstand i km og azimut fra den innloggede brukeren, til høyre for kallesignalet. Kommer bare når begge posisjonene er kjent.
  // Under 1 km gir retningen ingen mening, så da vises bare avstanden.
  const kmTag = (p) => {
    if (typeof p.km !== 'number') return null;
    const az = typeof p.az === 'number' && p.km >= 1 ? ' · ' + p.az + '° az' : '';
    return el('small', { class: 'km', title: 'Avstand og retning (azimut) fra deg' }, (p.km < 1 ? '< 1' : String(p.km)) + ' km' + az);
  };
  // Kallesignalet som lenke til QRZ.com-siden i ny fane (uten prefiks og suffiks, f.eks. /P).
  const qrzLink = (cs) => el('a', { class: 'qrz', href: 'https://www.qrz.com/db/' + encodeURIComponent(baseCall(cs)),
    target: '_blank', rel: 'noopener', title: 'Åpne ' + baseCall(cs) + ' på QRZ.com' }, el('b', {}, cs));
  function ownCall() {
    return R.me || '';
  }

  // «Utvid»: bredere tabell med avstand, azimut, utstrålingsvinkel for ett og to hopp og MUF til hver deltaker.
  // Vinklene hentes fra Radiovær sitt åpne API (angle.php) i nettleseren, med egen posisjon fra api.php og avstand/azimut.
  // Valget huskes i nettleseren. På smale skjermer scroller man sidelengs i den brede tabellen.
  const ANGLE_API = 'https://johansenutvikling.no/radiovaer/api/v1/angle.php';
  const wideBtn = $('widen');
  let wideWanted = false;
  try { wideWanted = localStorage.getItem('ringqso.utvid') === '1'; } catch (e) { /* privat modus */ }
  const isWide = () => Boolean(wideBtn) && wideWanted;
  function applyWide() {
    const on = isWide();
    $('partPanel').classList.toggle('wide', on);
    if (wideBtn) {
      wideBtn.textContent = on ? 'Smal' : 'Utvid';
      wideBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
      wideBtn.title = on ? 'Gjør tabellen smal igjen' : 'Gjør tabellen bredere og vis avstand, azimut og utstrålingsvinkel';
    }
    if (state) { signature = ''; render(state); }
  }
  if (wideBtn) {
    wideBtn.addEventListener('click', () => {
      wideWanted = !isWide();
      try { localStorage.setItem('ringqso.utvid', wideWanted ? '1' : '0'); } catch (e) { /* privat modus */ }
      applyWide();
    });
  }

  // Svar fra Radiovær per avstand/azimut/frekvens/tid, så samme deltaker ikke spørres på nytt hvert 5. sekund.
  // Lagres i sessionStorage i en time (Radiovær oppdaterer lagene én gang i timen).
  const angles = new Map();
  const angleQueue = [];
  let angleBusy = 0;
  const hourStamp = () => new Date().toISOString().slice(0, 13);
  // Mens ringen pågår, hentes ferske tall fra Radiovær for den som blir prater: tidspunktet stasjonen ble prater
  // går inn i nøkkelen i stedet for timen, så svaret ikke tas fra hurtigbufferen. Før start brukes starttiden.
  const freshAt = new Map();
  let lastSpeaker = null;
  // Stasjonsparametrene til QSO-sjansen (link.reliability): din stasjon fra «Din stasjon», modusen til ringen og
  // motstasjonens lagrede stasjon på båndet (p.st). Uten lagret motstasjon regner Radiovær med 100 W og 2 dBi.
  function stationParams(p) {
    const q = {};
    const st = R.station;
    if (!st) return q;
    q.link = '1';
    if (R.apiMode) q.mode = R.apiMode;
    q.power = st.power_w;
    // Antenner Radiovær ikke kjenner (tilpasset, windom, fullbølge loop) sendes som forsterkning i dBi.
    if (st.api_antenna) q.antenna = st.api_antenna; else if (st.dbi !== null && st.dbi !== undefined) q.gain = st.dbi;
    // Støygulvet på S-meteret (S1–S9), hvis det er oppgitt i «Din stasjon». CW-ringer leses av i CW-filter.
    if (st.smeter) { q.smeter = 'S' + st.smeter; if (R.smeterBw) q.smeter_bw = R.smeterBw; }
    if (p.st) {
      q.to_power = p.st.power;
      if (p.st.antenna) q.to_antenna = p.st.antenna; else q.to_gain = p.st.gain;
      if (p.st.smeter) { q.to_smeter = 'S' + p.st.smeter; if (R.smeterBw) q.to_smeter_bw = R.smeterBw; }
    }
    return q;
  }
  function angleKey(s, p) {
    return [s.from.lat, s.from.lon, p.km, p.az, s.mhz, s.angleTime || freshAt.get(p.id) || hourStamp(), new URLSearchParams(stationParams(p))].join('|');
  }
  // Avsluttet ring (s.snap): svaret fra Radiovær for tidspunktet ringen ble avsluttet, lagret i databasen (p.ang).
  // Det som mangler, hentes av serveren (fillSnapshot) så lenge Radiovær kan regne for det tidspunktet (72 timer).
  function snapAngle(s, p) {
    if (typeof p.km !== 'number' || !(s.mhz > 0)) return null;
    if (p.km < 10) return { short: true };
    if (p.ang) return p.ang.modes ? p.ang : { error: p.ang.error || 'Fikk ikke svar fra Radiovær' };
    if (s.snap.fill) return { loading: true };
    return { error: 'Ble ikke lagret da ringen ble avsluttet' };
  }
  function angleFor(s, p) {
    if (s.snap) return snapAngle(s, p);
    if (!s.from || typeof p.km !== 'number' || typeof p.az !== 'number' || !(s.mhz > 0)) return null;
    if (p.km < 10) return { short: true };
    const key = angleKey(s, p);
    if (angles.has(key)) return angles.get(key);
    try {
      const saved = sessionStorage.getItem('vinkel:' + key);
      if (saved) { const v = JSON.parse(saved); angles.set(key, v); return v; }
    } catch (e) { /* ingen lagring */ }
    const q = new URLSearchParams(Object.assign({ lat: s.from.lat, lon: s.from.lon, km: p.km, az: p.az, mhz: s.mhz }, stationParams(p)));
    if (s.angleTime) q.set('time', s.angleTime);
    angles.set(key, { loading: true });
    angleQueue.push({ key, url: ANGLE_API + '?' + q });
    pumpAngles();
    return angles.get(key);
  }
  function pumpAngles() {
    while (angleBusy < 3 && angleQueue.length) {
      const job = angleQueue.shift();
      angleBusy++;
      fetch(job.url)
        .then((r) => r.json())
        .then((j) => {
          const v = Array.isArray(j.modes) ? { modes: j.modes, best: j.best || null, link: j.link || null, station: j.station || null } : { error: j.error || 'Fikk ikke svar' };
          angles.set(job.key, v);
          if (v.modes) { try { sessionStorage.setItem('vinkel:' + job.key, JSON.stringify(v)); } catch (e) { /* full */ } }
        })
        .catch(() => { angles.set(job.key, { error: 'Fikk ikke kontakt med Radiovær' }); })
        .finally(() => { angleBusy--; fillAngles(); pumpAngles(); });
    }
  }
  const num = (x, d) => Number(x).toFixed(d).replace('.', ',');
  // Den beste vinkelen med et bestemt antall hopp: Radiovær sitt beste valg hvis det har like mange hopp,
  // ellers F2 før F1 og E. Gir [tekst, forklaring].
  function hopText(v, hops) {
    if (!v) return ['', 'Mangler posisjon til deg eller deltakeren. Legg inn gridlokator på Min side.'];
    if (v.short) return ['', 'For kort avstand til å regne ut en vinkel'];
    if (v.loading) return ['…', 'Henter fra Radiovær'];
    if (v.error) return ['', v.error];
    const rows = v.modes.filter((m) => m.hops === hops);
    const ok = rows.filter((m) => m.status === 'ok' && typeof m.elevation === 'number');
    if (!ok.length) {
      if (!rows.length) return ['', 'Ikke mulig med ' + hops + ' hopp på denne avstanden'];
      const why = rows.map((m) => m.layer + ': ' + (m.status === 'screened' ? 'skjermet av et lavere lag' : 'frekvensen går gjennom laget')
        + (typeof m.muf === 'number' ? ' (MUF ' + num(m.muf, 1) + ' MHz)' : '')).join('\n');
      return ['', 'Når ikke fram med ' + hops + ' hopp\n' + why];
    }
    const order = { F2: 0, F1: 1, E: 2 };
    const b = v.best;
    const pick = (b && b.hops === hops && b.status === 'ok' && ok.find((m) => m.layer === b.layer))
      || ok.slice().sort((x, y) => (order[x.layer] ?? 3) - (order[y.layer] ?? 3))[0];
    const tip = ok.map((m) => m.layer + '-laget: ' + num(m.elevation, 1) + '°, reflekteres i ' + m.virtual_height + ' km høyde, MUF ' + num(m.muf, 1) + ' MHz').join('\n');
    return [num(pick.elevation, 0) + '° ' + pick.layer, tip];
  }
  function mufText(v) {
    if (!v || !v.modes) return ['', ''];
    const m = v.modes.filter((x) => typeof x.muf === 'number').sort((x, y) => y.muf - x.muf)[0];
    if (!m) return ['', ''];
    const when = state && state.snap ? snapNote() : state && state.angleTime ? 'Ventet ved starttiden ' + angleTimeText() + ' (ikke nå)' : 'Nå';
    return [num(m.muf, 1), 'Høyeste brukbare frekvens på strekningen (' + m.layer + '-laget, ' + m.hops + ' hopp)\n' + when];
  }
  // Ekstra kolonner i bred tabell. Vinkel og MUF fylles inn når svaret fra Radiovær kommer.
  function wideHead() {
    return [el('th', { class: 'x num' }, 'Avstand'), el('th', { class: 'x num' }, 'Azimut'),
      el('th', { class: 'x num', title: 'Utstrålingsvinkel med ett hopp' }, '1 hopp'),
      el('th', { class: 'x num', title: 'Utstrålingsvinkel med to hopp' }, '2 hopp'),
      el('th', { class: 'x num', title: 'Høyeste brukbare frekvens (MHz)' }, 'MUF'),
      el('th', { class: 'x num', title: 'Sannsynligheten for vellykket QSO med effekten og antennen under «Din stasjon» og modusen til ringen' }, 'QSO')];
  }
  function wideCells(s, p, self) {
    if (self) return [0, 1, 2, 3, 4, 5].map(() => el('td', { class: 'x num' }));
    const has = typeof p.km === 'number';
    return [
      el('td', { class: 'x num', title: has ? 'Avstand fra deg' : 'Mangler posisjon til deg eller deltakeren' }, has ? (p.km < 1 ? '< 1' : p.km) + ' km' : '–'),
      has && typeof p.az === 'number' && p.km >= 1 ? el('td', { class: 'x num', title: 'Retning fra deg, i grader fra nord' }, p.az + '°') : el('td', { class: 'x num' }, '–'),
      el('td', { class: 'x num', 'data-angle': '1', 'data-pid': p.id }),
      el('td', { class: 'x num', 'data-angle': '2', 'data-pid': p.id }),
      el('td', { class: 'x num', 'data-angle': 'muf', 'data-pid': p.id }),
      // Sjansen for vellykket QSO (circuit reliability) fra Radiovær, fylles inn sammen med vinklene.
      el('td', { class: 'x num', 'data-rel': '1', 'data-pid': p.id }),
    ];
  }
  // QSO-sjansen i prosent fra Radiovær (link.reliability), med forklaring. Gir [tekst, forklaring, nivå].
  function relText(v, p) {
    if (!v) return ['', 'Mangler posisjon til deg eller deltakeren. Legg inn gridlokator på Min side.', ''];
    if (v.short) return ['', 'For nær til å regne ut', ''];
    if (v.loading) return ['…', 'Henter fra Radiovær', ''];
    if (v.error) return ['', v.error, ''];
    const l = v.link;
    if (!l) return ['', 'Radiovær ga ingen sjanse for QSO', ''];
    if (typeof l.reliability !== 'number') {
      // Avsluttet ring: Radiovær regner ikke QSO-sjansen for timer som har passert, så den ble ikke hentet i tide.
      if (state && state.snap && /bare fra nå/.test(l.reason || '')) return ['', 'QSO-sjansen ble ikke lagret: Radiovær regner den bare fra nå og framover, og den ble ikke hentet like etter at ringen ble avsluttet.', ''];
      return ['', l.reason || 'Radiovær regner ikke på denne frekvensen nå', ''];
    }
    const ratings = ['stengt', 'svakt', 'godt', 'meget godt'];
    const lines = ['Sjanse for vellykket QSO på ' + l.band + ': ' + l.reliability + ' %'];
    if (typeof l.snr === 'number') lines.push('Signal/støy ' + num(l.snr, 1) + ' dB-Hz, krav ' + num(l.snr_required, 0) + ' dB-Hz' + (R.apiMode ? ' for ' + R.mode : ''));
    if (typeof l.rating === 'number') lines.push('Prognose: ' + (ratings[l.rating] || l.rating) + (typeof l.p_open === 'number' ? ', båndet går ' + l.p_open + ' % av gangene' : ''));
    const st = state && state.snap ? state.snap.station : R.station;
    if (st) lines.push('Du: ' + st.power_w + ' W, ' + num(st.dbi ?? 2, 1) + ' dBi' + (st.smeter ? ', støygulv S' + st.smeter : ''));
    lines.push(p.st ? p.callsign + ': ' + p.st.power + ' W, ' + num(p.st.gain, 1) + ' dBi' + (p.st.smeter ? ', støygulv S' + p.st.smeter : '') + ' (lagret)' : p.callsign + ': antatt 100 W og dipol');
    if (l.es) lines.push('Sporadisk E bidrar');
    if (state && state.snap) lines.push(snapNote());
    return [l.reliability + ' %', lines.join('\n'), l.reliability >= 70 ? 'rel-hi' : l.reliability < 30 ? 'rel-lo' : ''];
  }
  function fillAngles() {
    if (!state || !isWide()) return;
    const byId = new Map(state.participants.map((p) => [String(p.id), p]));
    table.querySelectorAll('td[data-rel]').forEach((td) => {
      const p = byId.get(td.dataset.pid);
      if (!p) return;
      const [txt, tip, level] = relText(angleFor(state, p), p);
      td.textContent = txt || '–';
      td.title = tip;
      td.classList.toggle('rel-hi', level === 'rel-hi');
      td.classList.toggle('rel-lo', level === 'rel-lo');
    });
    table.querySelectorAll('td[data-angle]').forEach((td) => {
      const p = byId.get(td.dataset.pid);
      if (!p) return;
      const v = angleFor(state, p);
      const [txt, tip] = td.dataset.angle === 'muf' ? mufText(v) : hopText(v, Number(td.dataset.angle));
      td.textContent = txt || '–';
      td.title = tip;
      if (td.dataset.angle === 'muf') {
        const low = Boolean(txt) && state.mhz > Math.max(...v.modes.map((m) => m.muf || 0));
        td.classList.toggle('low', low);
        if (low) td.title += '\nLavere enn frekvensen til ringen, så signalet går gjennom ionosfæren';
      }
    });
  }

  // Dagens dato (ÅÅÅÅ-MM-DD) i norsk tid etter sidens klokke, ikke maskinens.
  function siteToday() {
    const d = window.siteNow ? window.siteNow() : new Date();
    try {
      const p = {};
      new Intl.DateTimeFormat('en-GB', { timeZone: R.tz, year: 'numeric', month: '2-digit', day: '2-digit' })
        .formatToParts(d).forEach((x) => { p[x.type] = x.value; });
      return p.year + '-' + p.month + '-' + p.day;
    } catch (e) {
      return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
  }

  function api(action, data) {
    const body = new URLSearchParams(Object.assign({ action, ring: R.id, dato: R.date, csrf: R.csrf }, data || {}));
    return fetch('api.php', { method: 'POST', body, headers: { 'X-CSRF': R.csrf } })
      .then((r) => r.json().then((j) => { if (!r.ok) throw new Error(j.error || 'Noe gikk galt.'); return j; }));
  }

  function url(action) {
    return 'api.php?ring=' + R.id + '&dato=' + R.date + '&action=' + action + '&seer=' + viewer;
  }

  function showViewers(n) {
    if (typeof n !== 'number') return;
    const v = $('viewers');
    v.textContent = n + ' ser på';
    v.hidden = n < 1;
  }

  // Avsluttede ringer hentes ikke lenger, så da sier fanen bare fra at den fortsatt er åpen.
  function pingViewers() {
    return fetch(url('seere'), { cache: 'no-store' }).then((r) => r.json()).then((j) => showViewers(j.viewers)).catch(() => {});
  }

  function load() {
    return fetch(url('state'), { cache: 'no-store' })
      .then((r) => r.json())
      .then(render)
      .catch(() => {});
  }

  function el(tag, attrs, ...kids) {
    const e = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (k === 'class') e.className = v;
      else if (k.startsWith('data-')) e.setAttribute(k, v);
      else e[k] = v;
    }
    for (const k of kids) if (k != null) e.append(k);
    return e;
  }

  // Når ringen ble avsluttet, i norsk tid, til forklaringen på øyeblikksbildet.
  function snapNote() {
    const t = state && state.snap && state.snap.time;
    if (!t) return 'Fra da ringen ble avsluttet';
    let when = t;
    try {
      when = new Intl.DateTimeFormat('nb-NO', { timeZone: R.tz, day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(t));
    } catch (e) { /* gammel nettleser */ }
    return 'Fra da ringen ble avsluttet (' + when + ')';
  }
  // Planlagt ring: vinkler, MUF og QSO-sjanse regnes for starttiden, ikke nå. Gir f.eks. «kl. 16:00» i norsk tid.
  function angleTimeText() {
    const t = state && state.angleTime;
    if (!t) return '';
    try {
      return 'kl. ' + new Intl.DateTimeFormat('nb-NO', { timeZone: R.tz, hour: '2-digit', minute: '2-digit' }).format(new Date(t));
    } catch (e) { return t; }
  }
  // Ber serveren hente det som mangler i øyeblikksbildet fra Radiovær og lagre det. Høyst noen runder per sidevisning.
  let snapRounds = 0;
  let snapBusy = false;
  function fillSnapshot(s) {
    if (!s.snap || !s.snap.fill || snapBusy || snapRounds >= 5) return;
    snapBusy = true;
    snapRounds++;
    api('propagation')
      .then((j) => { snapBusy = false; render(j); })
      .catch(() => { snapBusy = false; });
  }

  function render(s) {
    if (!s || s.error) return;
    const prevStatus = state && state.status;
    state = s;
    document.dispatchEvent(new CustomEvent('ring:state', { detail: s })); // til Lytt-knappen (lytt.js)
    document.body.dataset.status = s.status;
    const badge = $('status');
    badge.textContent = s.statusLabel;
    badge.className = 'badge status-' + s.status;
    showViewers(s.viewers);
    $('count').textContent = s.participants.length ? '(' + s.participants.length + ')' : '';
    $('noParticipants').hidden = s.participants.length > 0;

    const open = s.status !== 'avsluttet';
    const sig = s.status + '|' + s.leader + '|' + s.participants.map((p) => p.id + ':' + p.callsign + ':' + (p.name || '') + ':' + (p.qth || '') + ':' + (p.qrt ? 1 : 0) + ':' + (p.hand ? 1 : 0) + ':' + (p.km ?? '') + ':' + (p.az ?? '') + ':' + (p.st ? p.st.power + '/' + (p.st.antenna || p.st.gain) + '/' + (p.st.smeter || '') : '') + ':' + (p.points ?? '') + ':' + (p.recruit ?? '')).join(',') + '|' + baseCall(ownCall()) + '|' + (isWide() ? 'w' : '') + '|' + (s.mhz || '') + '|' + (s.from ? s.from.lat + ',' + s.from.lon : '') + '|' + (s.angleTime || '') + '|' + (s.snap ? 's' + (s.snap.fill ? 'f' : '') + s.participants.map((p) => (p.ang ? 1 : 0)).join('') : '');
    // Mens ringlederen retter navn og QTH, bygges ikke tabellen om; det skjer når man lagrer eller avbryter.
    if (editing !== null && !s.participants.some((p) => p.id === editing)) editing = null;
    if (sig !== signature && editing === null) {
      signature = sig;
      buildTable(s, open);
      fillAngles();
    }

    showMessage(s.message || '', open);
    showKopa(s);
    showFreq(s);

    // Hvem prater nå
    const cur = s.participants.find((p) => p.id === s.current);
    $('speaking').hidden = !(open && cur);
    if (cur) {
      $('speakingCall').textContent = cur.callsign;
      $('speakingInfo').textContent = [cur.name, cur.qth].filter(Boolean).join(' · ');
    }
    table.querySelectorAll('tr[data-id]').forEach((tr) => {
      tr.classList.toggle('speaking', open && Number(tr.dataset.id) === s.current);
    });
    // Ny prater i en ring som pågår: hent vinkler, MUF og QSO-sjanse på nytt for nå.
    if (s.status === 'aktiv' && !s.snap && cur && s.current !== lastSpeaker) {
      freshAt.set(cur.id, new Date().toISOString().slice(0, 16));
      fillAngles();
    }
    lastSpeaker = s.status === 'aktiv' ? s.current : null;

    // Fyll inn egne rapporter uten å overskrive det man holder på å skrive.
    if (open && s.reports) {
      table.querySelectorAll('input[data-field]').forEach((inp) => {
        if (inp === document.activeElement || inp.dataset.dirty) return;
        const r = s.reports[inp.dataset.pid];
        inp.value = r ? r[inp.dataset.field] : '';
      });
      table.querySelectorAll('input[data-field]').forEach((inp) => {
        const r = s.reports[inp.dataset.pid];
        setHist(inp.dataset.pid, r && r.hist);
        showTrend(inp);
      });
    }

    if (!open && $('logHint')) {
      $('logHint').textContent = s.hasLog
        ? 'Loggen inneholder alle deltakerne, med rapportene du skrev. Uten rapport blir feltene blanke.'
        : 'Det var ingen andre deltakere i denne ringen, så loggen blir tom.';
    }

    fillSnapshot(s);
    if ($('wideWhen')) {
      $('wideWhen').textContent = s.snap ? 'med lagene i ionosfæren da ringen ble avsluttet, og lagret'
        : s.angleTime ? 'med lagene i ionosfæren slik de ventes ved starttiden ' + angleTimeText() + ', ikke nå'
          : s.status === 'aktiv' ? 'med lagene i ionosfæren nå, hentet på nytt hver gang en stasjon blir prater' : 'med lagene i ionosfæren nå';
    }

    // Avsluttet ring endrer seg ikke, så vi slutter å spørre.
    if (!open) stop(); else if (!timer) startPolling();
    if (prevStatus && prevStatus !== s.status && !open) window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  // Beskjed fra ringlederen til alle som ser ringen. Bare mens ringen ikke er avsluttet.
  const msgForm = $('messageForm');
  function showMessage(text, open) {
    $('ringMessage').hidden = !(open && text);
    $('ringMessageText').textContent = text;
    // Ringlederens felt følger med (en annen ringleder kan ha endret), men ikke mens man skriver i det.
    if (msgForm) {
      const inp = msgForm.message;
      if (inp !== document.activeElement && !inp.dataset.dirty) inp.value = text;
    }
  }
  function sendMessage(text) {
    leaderError('');
    api('message', { message: text })
      .then((s) => { delete msgForm.message.dataset.dirty; msgForm.message.value = s.message || ''; render(s); })
      .catch((err) => leaderError(err.message));
  }
  if (msgForm) {
    msgForm.message.addEventListener('input', () => { msgForm.message.dataset.dirty = '1'; });
    msgForm.addEventListener('submit', (e) => { e.preventDefault(); sendMessage(msgForm.message.value); });
    $('messageClear').addEventListener('click', () => sendMessage(''));
  }

  // Frekvensen denne dagen. Ringlederen kan flytte ringen litt opp eller ned hvis den faste frekvensen er opptatt.
  const freqForm = $('freqForm');
  function showFreq(s) {
    if (!s.freq) return;
    $('freq').textContent = s.freq;
    $('freqMoved').hidden = !s.ringFreq;
    if (s.ringFreq) $('ringFreq').textContent = s.ringFreq;
    if (freqForm) {
      $('freqReset').hidden = !s.ringFreq;
      const inp = freqForm.freq;
      if (inp !== document.activeElement && !inp.dataset.dirty) inp.value = s.freqValue;
    }
  }
  function sendFreq(text) {
    leaderError('');
    api('freq', { freq: text })
      .then((s) => { delete freqForm.freq.dataset.dirty; freqForm.freq.value = s.freqValue || ''; render(s); })
      .catch((err) => leaderError(err.message));
  }
  if (freqForm) {
    freqForm.freq.addEventListener('input', () => { freqForm.freq.dataset.dirty = '1'; });
    freqForm.addEventListener('submit', (e) => { e.preventDefault(); sendFreq(freqForm.freq.value); });
    $('freqReset').addEventListener('click', () => sendFreq(''));
  }

  // «Din stasjon»: effekt og antenne for båndet til ringen. Lagres automatisk (litt forsinket mens man skriver),
  // og R.station oppdateres så QSO-sjansen kan regnes med de nye valgene.
  const stationForm = $('stationForm');
  if (stationForm) {
    const gainLabel = stationForm.querySelector('label.gain');
    const status = $('stationStatus');
    let stationTimer = null;
    const saveStation = () => {
      clearTimeout(stationTimer);
      const custom = stationForm.antenna.value === 'tilpasset';
      if (!stationForm.power_w.value || (custom && !stationForm.gain_dbi.value.trim())) return; // venter på et komplett valg
      status.textContent = 'Lagrer …';
      status.classList.remove('ok');
      api('station', { power_w: stationForm.power_w.value, antenna: stationForm.antenna.value, gain_dbi: custom ? stationForm.gain_dbi.value : '', smeter: stationForm.smeter.value })
        .then((j) => {
          R.station = j.station;
          status.textContent = 'Lagret for ' + j.station.band;
          status.classList.add('ok');
          $('stationErr').hidden = true;
          signature = ''; // tegn tabellen på nytt med de nye valgene
          if (state) render(state);
        })
        .catch((err) => { status.textContent = 'Ikke lagret'; $('stationErr').textContent = err.message; $('stationErr').hidden = false; });
    };
    const later = () => { clearTimeout(stationTimer); stationTimer = setTimeout(saveStation, 700); };
    stationForm.antenna.addEventListener('change', () => {
      const custom = stationForm.antenna.value === 'tilpasset';
      gainLabel.hidden = !custom;
      if (custom && !stationForm.gain_dbi.value) {
        stationForm.gain_dbi.focus();
        return;
      }
      saveStation();
    });
    stationForm.power_w.addEventListener('input', later);
    stationForm.gain_dbi.addEventListener('input', later);
    stationForm.addEventListener('change', (e) => { if (e.target !== stationForm.antenna && e.target.name !== 'locator') saveStation(); });
    // Gridlokator: bare når Min side ikke har noen. Lagres der første gang, og er deretter låst her (endres på Min side).
    const loc = stationForm.locator;
    if (loc && !loc.readOnly) {
      const saveLocator = () => {
        const v = loc.value.trim();
        if (!v || loc.readOnly) return;
        api('locator', { locator: v })
          .then((j) => {
            loc.value = j.locator;
            loc.readOnly = true;
            loc.title = 'Hentet fra Min side. Endres der.';
            status.textContent = 'Gridlokator lagret';
            status.classList.add('ok');
            $('stationErr').hidden = true;
            load(); // avstand, azimut og QSO regnes nå fra den nye posisjonen
          })
          .catch((err) => { $('stationErr').textContent = err.message; $('stationErr').hidden = false; });
      };
      loc.addEventListener('change', saveLocator);
      loc.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); saveLocator(); } });
    }
    stationForm.addEventListener('submit', (e) => { e.preventDefault(); if (document.activeElement !== stationForm.locator) saveStation(); });
  }

  function buildTable(s, open) {
    table.textContent = '';
    if (!s.participants.length) return;
    const me = baseCall(ownCall());
    if (!open) {
      // Avsluttet ring: innloggede ser rapportene de skrev, men kan ikke endre dem.
      const showReports = Boolean(R.me);
      const reports = s.reports || {};
      // Ringlederen kan rette navn og QTH på alle, en innlogget deltaker på seg selv.
      const actCol = s.leader || s.participants.some((p) => isSelf(p, me));
      const wide = isWide();
      if (wide && s.snap) table.append(el('caption', { class: 'snap-note' }, snapNote() + '. Avstand, azimut, vinkler, MUF og QSO-sjanse er lagret og endres ikke.'));
      if (showReports || actCol || wide) {
        table.append(el('thead', {}, el('tr', {}, el('th', { class: 'n' }, '#'), el('th', {}, 'Deltaker'), pointsHead(), ...(wide ? wideHead() : []),
          showReports ? el('th', {}, 'Sendt') : null, showReports ? el('th', {}, 'Mottatt') : null, recruitHead(),
          actCol ? el('th', { class: 'act' }, '') : null)));
      }
      const tb = el('tbody');
      s.participants.forEach((p, i) => {
        const self = isSelf(p, me);
        const r = reports[p.id] || {};
        const cell = (v) => el('td', { class: 'rst-txt' }, v || '–');
        tb.append(el('tr', { 'data-id': p.id }, el('td', { class: 'n' }, String(i + 1)),
          editing === p.id ? editCell(p) : el('th', {}, qrzLink(p.callsign), wide ? null : kmTag(p), (p.name || p.qth) ? el('small', {}, [p.name, p.qth].filter(Boolean).join(' · ')) : null),
          pointsCell(p), ...(wide ? wideCells(s, p, self) : []),
          showReports ? (self ? el('td', {}) : cell(r.sent)) : null,
          showReports ? (self ? el('td', {}, el('span', { class: 'hint' }, 'Deg')) : cell(r.rcvd)) : null,
          recruitCell(p, s.leader),
          actCol ? el('td', { class: 'act' }, (s.leader || self) ? editButton(p) : null) : null));
      });
      table.append(tb);
      return;
    }
    // Bare innloggede skriver rapporter; gjester får bare notatfeltet.
    const canReport = Boolean(R.me);
    const wide = isWide();
    const head = el('tr', {}, el('th', { class: 'n' }, '#'), el('th', {}, 'Deltaker'), pointsHead(), ...(wide ? wideHead() : []),
      canReport ? el('th', {}, 'Sendt') : null, canReport ? el('th', {}, 'Mottatt') : null, R.kopa ? recruitHead() : el('th', {}, 'Notat'));
    // Ringlederen styrer alle rader. En innlogget deltaker får QRT og Navn/QTH på sin egen rad.
    const actCol = s.leader || (!R.kopa && s.participants.some((p) => isSelf(p, me)));
    if (actCol) head.append(el('th', { class: 'act' }, ''));
    table.append(el('thead', {}, head));
    const tb = el('tbody');
    s.participants.forEach((p, i) => {
      const self = isSelf(p, me);
      const who = editing === p.id ? editCell(p) : el('th', {}, qrzLink(p.callsign), wide ? null : kmTag(p), R.kopa ? null : handButton(p, self), p.qrt ? el('span', { class: 'tag-qrt' }, 'QRT') : null,
        (p.name || p.qth) ? el('small', {}, [p.name, p.qth].filter(Boolean).join(' · ')) : null);
      // Ingen rapport for seg selv, men notatfeltet finnes på alle rader.
      const tr = el('tr', { 'data-id': p.id, class: p.qrt ? 'qrt' : '' }, el('td', { class: 'n' }, String(i + 1)), who,
        pointsCell(p), ...(wide ? wideCells(s, p, self) : []),
        canReport ? el('td', { class: 'rst-cell' }, self ? null : rstInput(p, 'sent'), self ? null : trendButton(p, 'sent')) : null,
        canReport ? el('td', { class: 'rst-cell' }, self ? el('span', { class: 'hint' }, 'Deg') : rstInput(p, 'rcvd'), self ? null : trendButton(p, 'rcvd')) : null,
        R.kopa ? recruitCell(p, s.leader) : el('td', {}, noteInput(p)));
      if (s.leader) {
        tr.append(el('td', { class: 'act' },
          p.qrt || R.kopa ? null : el('button', { type: 'button', class: 'mini', 'data-act': 'speak', 'data-pid': p.id, title: 'Sett som den som prater nå' }, 'Prater'),
          R.kopa ? null : qrtButton(p),
          editButton(p),
          el('button', { type: 'button', class: 'mini ghost', 'data-act': 'move', 'data-dir': 'up', 'data-pid': p.id, title: 'Flytt opp', ariaLabel: 'Flytt opp' }, '↑'),
          el('button', { type: 'button', class: 'mini ghost', 'data-act': 'move', 'data-dir': 'down', 'data-pid': p.id, title: 'Flytt ned', ariaLabel: 'Flytt ned' }, '↓'),
          el('button', { type: 'button', class: 'mini ghost', 'data-act': 'remove', 'data-pid': p.id, title: 'Fjern fra listen', ariaLabel: 'Fjern ' + p.callsign }, '✕')));
      } else if (actCol) {
        tr.append(self ? el('td', { class: 'act' }, qrtButton(p), editButton(p)) : el('td', { class: 'act' }));
      }
      tb.append(tr);
    });
    table.append(tb);
  }

  // KOPA: poeng for hver kontakt etter kallesignalet, og rekrutten som kjørte den i stedet for notatet.
  // Bare ringledere (operatører) kan endre rekrutten.
  const pointsHead = () => (R.kopa ? el('th', { class: 'num', title: 'Poeng for kontakten: 1 per 10 km fra klubbstasjonen (minst 1) ganger 1, 2 (/M), 3 (/P, /MM) eller 4 (/AM)' }, 'Poeng') : null);
  const pointsCell = (p) => (R.kopa ? el('td', { class: 'num mono', title: p.pointsInfo || '' }, String(p.points ?? '')) : null);
  const recruitHead = () => (R.kopa ? el('th', {}, 'Rekrutt') : null);
  function recruitCell(p, leader) {
    if (!R.kopa) return null;
    if (!leader) return el('td', {}, p.recruit || '–');
    return el('td', {}, el('input', { type: 'text', class: 'note recruit', maxLength: 80, value: p.recruit || '', placeholder: 'Rekrutt',
      ariaLabel: 'Rekrutt ved kontakten med ' + p.callsign, 'data-recruit': p.id }));
  }
  table.addEventListener('change', (e) => {
    const inp = e.target.closest('input[data-recruit]');
    if (!inp) return;
    api('recruit', { pid: inp.dataset.recruit, recruit: inp.value })
      .then((s) => { const row = inp.closest('tr'); row.classList.add('saved'); setTimeout(() => row.classList.remove('saved'), 900); render(s); })
      .catch((err) => leaderError(err.message));
  });

  // KOPA: klubbkallesignal, ansvarlig operatør og rekrutten som kjører nå («Din stasjon»). Lagres når et felt endres.
  const kopaForm = $('kopaForm');
  function showKopa(s) {
    if (!kopaForm || !s.kopa) return;
    ['club', 'operator', 'recruit'].forEach((k) => {
      const inp = kopaForm[k];
      if (inp !== document.activeElement && !inp.dataset.dirty) inp.value = s.kopa[k] || '';
    });
  }
  if (kopaForm) {
    kopaForm.addEventListener('input', (e) => { if (e.target.name) e.target.dataset.dirty = '1'; });
    kopaForm.addEventListener('change', (e) => {
      const inp = e.target;
      if (!inp.name) return;
      if (inp.name !== 'recruit') inp.value = inp.value.replace(/\s+/g, '').toUpperCase();
      $('kopaErr').hidden = true;
      api('kopa', { [inp.name]: inp.value })
        .then((s) => { delete inp.dataset.dirty; render(s); })
        .catch((err) => { $('kopaErr').textContent = err.message; $('kopaErr').hidden = false; });
    });
    kopaForm.addEventListener('submit', (e) => e.preventDefault());
  }

  function isSelf(p, me) {
    return me !== '' && baseCall(p.callsign) === me;
  }

  // Ropert: deltakeren ber om ordet på sin egen rad. Ringlederen ser den blinke hos dem som har bedt om ordet
  // og trykker for å slå den av. Andre deltakere får ikke vite om den (serveren sender den ikke).
  const MEGAPHONE = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
    + '<path d="M3 10v4a1 1 0 0 0 1 1h3l7 4V5L7 9H4a1 1 0 0 0-1 1z"/><path d="M7 15l1.5 4.5a1 1 0 0 0 1 .5H11"/><path d="M18 8.5a5 5 0 0 1 0 7"/></svg>';
  function handButton(p, self) {
    if (p.qrt || (!self && !p.hand)) return null;
    let title;
    if (self) title = p.hand ? 'Du har bedt om ordet. Trykk for å angre.' : 'Be om ordet for å komme med en kommentar';
    else title = p.callsign + ' ber om ordet. Trykk for å slå av.';
    const b = el('button', { type: 'button', class: 'hand' + (p.hand ? ' on' : '') + (p.hand && !self ? ' blink' : ''),
      'data-act': 'hand', 'data-pid': p.id, title, ariaLabel: title, ariaPressed: String(Boolean(p.hand)) });
    b.innerHTML = MEGAPHONE;
    return b;
  }

  function qrtButton(p) {
    return el('button', { type: 'button', class: 'mini ghost', 'data-act': 'qrt', 'data-pid': p.id,
      title: p.qrt ? p.callsign + ' er QRV igjen og blir med i ringen' : p.callsign + ' går QRT og blir hoppet over videre' }, p.qrt ? 'QRV' : 'QRT');
  }

  function editButton(p) {
    return el('button', { type: 'button', class: 'mini ghost', 'data-act': 'edit', 'data-pid': p.id,
      title: 'Endre navn og QTH for ' + p.callsign }, 'Navn/QTH');
  }

  // Skjema i deltakercellen der ringlederen retter navn og QTH.
  function editCell(p) {
    const form = el('form', { class: 'edit-who', 'data-pid': p.id },
      el('b', {}, p.callsign),
      el('input', { type: 'text', name: 'name', value: p.name || '', placeholder: 'Navn', maxLength: 80, ariaLabel: 'Navn for ' + p.callsign }),
      el('input', { type: 'text', name: 'qth', value: p.qth || '', placeholder: 'QTH', maxLength: 80, ariaLabel: 'QTH for ' + p.callsign }),
      el('button', { type: 'submit', class: 'mini' }, 'Lagre'),
      el('button', { type: 'button', class: 'mini ghost', 'data-edit-cancel': '1' }, 'Avbryt'));
    return el('th', {}, form);
  }

  // Bygg tabellen på nytt med en gang (render() venter mens noen redigeres).
  function rebuild() {
    signature = '';
    if (!state) return;
    if (editing === null) return render(state);
    const open = state.status !== 'avsluttet';
    buildTable(state, open);
    table.querySelectorAll('tr[data-id]').forEach((tr) => {
      tr.classList.toggle('speaking', open && Number(tr.dataset.id) === state.current);
    });
  }

  function startEdit(pid) {
    editing = pid;
    rebuild();
    const inp = table.querySelector('form.edit-who input[name="name"]');
    if (inp) { inp.focus(); inp.select(); }
  }

  function stopEdit() {
    editing = null;
    rebuild();
  }

  table.addEventListener('submit', (e) => {
    const form = e.target.closest('form.edit-who');
    if (!form) return;
    e.preventDefault();
    leaderError('');
    api('edit', { pid: form.dataset.pid, name: form.querySelector('[name="name"]').value, qth: form.querySelector('[name="qth"]').value })
      .then((s) => { editing = null; signature = ''; render(s); })
      .catch((err) => leaderError(err.message));
  });
  table.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && e.target.closest('form.edit-who')) stopEdit();
  });

  function rstInput(p, field) {
    return el('input', {
      type: 'text', class: 'rst', inputMode: 'numeric', maxLength: 8, placeholder: '59',
      ariaLabel: (field === 'sent' ? 'Rapport sendt til ' : 'Rapport mottatt fra ') + p.callsign,
      'data-pid': p.id, 'data-field': field,
    });
  }

  // Pilen ved rapportfeltet (se showTrend), skjult til det finnes en ny rapport å sammenligne.
  const trendButton = (p, field) => el('button', { type: 'button', class: 'trend', 'data-trend': p.id + ':' + field, hidden: true });

  // Poeng for en rapport, høyere er bedre: R, så S, så +dB, så T. Tåler 57, 59, 599, 59+10 og 5/9.
  // Samme regning som rst_score() i inc/rapport_beste.php, der den beste rapporten lagres når ringen avsluttes.
  function rstScore(v) {
    const m = String(v || '').toUpperCase().replace(/[\s/]/g, '').match(/^([1-5])([0-9])([1-9])?(?:\+(\d{1,2}))?/);
    if (!m) return null;
    return Number(m[1]) * 10000 + Number(m[2]) * 1000 + Number(m[4] || 0) * 10 + Number(m[3] || 0);
  }

  // Liten pil ved Sendt- og Mottatt-feltet når samme deltaker har fått (eller gitt) en ny rapport:
  // ▲ når den nye er bedre enn forrige, ▼ når den er dårligere. Trykk på pilen viser alle rapportene.
  function showTrend(inp) {
    const tag = table.querySelector('[data-trend="' + histKey(inp) + '"]');
    if (!tag) return;
    const list = hist.get(histKey(inp)) || [];
    const last = list[list.length - 1];
    const prev = list[list.length - 2];
    const now = last && last.rst === inp.value ? rstScore(last.rst) : null;
    const before = prev ? rstScore(prev.rst) : null;
    const dir = now === null || before === null || now === before ? '' : (now > before ? 'up' : 'down');
    tag.hidden = !dir;
    tag.className = 'trend' + (dir ? ' ' + dir : '');
    tag.textContent = dir === 'up' ? '▲' : dir === 'down' ? '▼' : '';
    tag.title = dir ? (dir === 'up' ? 'Bedre' : 'Dårligere') + ' enn forrige rapport (' + prev.rst + '). Trykk for å se alle.' : '';
    tag.ariaLabel = tag.title;
  }

  // Høyreklikk (langt trykk på mobil) på Sendt- eller Mottatt-feltet: liste over alle rapportene gitt til (eller fått fra) deltakeren,
  // med ✕ for å slette en som ble feilregistrert. Den beste lagres når ringen avsluttes.
  let histPop = null;
  function closeHist() { if (histPop) { histPop.remove(); histPop = null; } }
  function hhmm(iso) {
    const d = new Date(iso);
    return isNaN(d) ? '' : d.toLocaleTimeString('nb-NO', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Oslo' });
  }
  function openHist(inp) {
    closeHist();
    const pid = inp.dataset.pid;
    const rcvd = inp.dataset.field === 'rcvd';
    const list = hist.get(histKey(inp)) || [];
    const row = inp.closest('tr');
    const call = row ? row.querySelector('th') : null;
    const scores = list.map((h) => rstScore(h.rst));
    const top = Math.max(...scores.filter((x) => x !== null), -1);
    const bestIdx = scores.indexOf(top);
    const ul = el('ul');
    list.slice().reverse().forEach((h) => {
      const best = list.indexOf(h) === bestIdx && list.length > 1;
      ul.append(el('li', {}, el('span', { class: 'rst-txt' }, h.rst), el('small', {}, hhmm(h.at)),
        best ? el('span', { class: 'tag-best', title: 'Denne lagres når ringen avsluttes' }, 'Beste') : null,
        el('button', { type: 'button', class: 'mini ghost', 'data-hist-del': h.id, 'data-pid': pid, 'data-field': inp.dataset.field, title: 'Slett rapporten', ariaLabel: 'Slett rapporten ' + h.rst }, '✕')));
    });
    const cs = call && call.querySelector('a') ? call.querySelector('a').textContent : '';
    const head = rcvd ? 'Rapporter mottatt' + (cs ? ' fra ' + cs : '') : 'Rapporter gitt' + (cs ? ' til ' + cs : '');
    histPop = el('div', { class: 'hist-pop', role: 'dialog', ariaLabel: head },
      el('b', {}, head),
      list.length ? ul : el('p', { class: 'hint' }, 'Ingen rapporter ennå.'),
      list.length > 1 ? el('p', { class: 'hint' }, 'Den beste lagres når ringen avsluttes.') : null);
    document.body.append(histPop);
    const r = inp.getBoundingClientRect();
    const w = histPop.offsetWidth;
    histPop.style.top = (window.scrollY + r.bottom + 4) + 'px';
    histPop.style.left = Math.max(8, Math.min(window.scrollX + r.left, window.scrollX + document.documentElement.clientWidth - w - 8)) + 'px';
  }
  table.addEventListener('contextmenu', (e) => {
    const inp = e.target.closest('input[data-field]');
    if (!inp) return;
    e.preventDefault();
    openHist(inp);
  });
  // iOS gir ingen contextmenu ved langt trykk, så det måles selv.
  let pressTimer = null;
  table.addEventListener('touchstart', (e) => {
    const inp = e.target.closest('input[data-field]');
    if (!inp) return;
    pressTimer = setTimeout(() => { pressTimer = null; openHist(inp); }, 600);
  }, { passive: true });
  ['touchend', 'touchmove', 'touchcancel'].forEach((t) => table.addEventListener(t, () => { clearTimeout(pressTimer); pressTimer = null; }, { passive: true }));
  table.addEventListener('click', (e) => {
    const b = e.target.closest('button[data-trend]');
    if (!b) return;
    const [pid, field] = b.dataset.trend.split(':');
    const inp = table.querySelector('input[data-field="' + field + '"][data-pid="' + pid + '"]');
    if (inp) openHist(inp);
  });
  document.addEventListener('click', (e) => {
    const del = e.target.closest('[data-hist-del]');
    if (del) {
      api('report_delete', { pid: del.dataset.pid, hid: del.dataset.histDel })
        .then((s) => {
          const inp = table.querySelector('input[data-field="' + del.dataset.field + '"][data-pid="' + del.dataset.pid + '"]');
          render(s);
          if (inp && s.reports) {
            const r = s.reports[del.dataset.pid];
            inp.value = r ? r[inp.dataset.field] : '';
            delete inp.dataset.dirty;
            setHist(del.dataset.pid, r && r.hist);
            showTrend(inp);
            openHist(inp);
          }
        })
        .catch((err) => alert(err.message));
      return;
    }
    if (histPop && !histPop.contains(e.target) && !e.target.closest('button[data-trend]')) closeHist();
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeHist(); });

  function noteInput(p) {
    return el('input', {
      type: 'text', class: 'note', maxLength: 200, value: notes.get(p.id) || '',
      ariaLabel: 'Notat om ' + p.callsign, 'data-note': p.id,
    });
  }

  // På tale-ringer (SSB, AM, FM) blir 5915 til 59+15 (og 595 til 59+5) når man forlater rapportfeltet eller trykker Enter.
  // Gjelder 59 fulgt av 5–99 dB.
  // Andre moduser endres ikke, så 599 på CW og DMR blir stående (bortsett fra bare «+10», som blir 59+10 overalt). Gjelder både listen og Legg til-feltene.
  // Lytter i capture-fasen, så verdien er ferdig formatert før den lagres eller skjemaet sendes.
  function fmtRst(inp) {
    if (!inp || !inp.classList.contains('rst')) return;
    // Bare «+10», «+15» osv. betyr 59+10, 59+15 (alle moduser).
    const plus = inp.value.trim().match(/^\+\s*(\d{1,2})$/);
    if (plus) inp.value = '59+' + plus[1];
    // Bare ett siffer, med eller uten pluss bak: «8» blir 58, «9+10» blir 59+10 (alle moduser).
    const one = inp.value.trim().match(/^([1-9])(?:\s*\+\s*(\d{0,2}))?$/);
    if (one) inp.value = '5' + one[1] + (one[2] !== undefined ? '+' + one[2] : '');
    if (!R.phone) return;
    const m = inp.value.trim().match(/^59\s*\+?\s*([5-9]|[1-9]\d)$/);
    if (m) inp.value = '59+' + m[1];
  }
  document.addEventListener('change', (e) => fmtRst(e.target), true);
  document.addEventListener('keydown', (e) => { if (e.key === 'Enter') fmtRst(e.target); }, true);

  // Lagre rapport når man forlater feltet. Notater lagres bare i minnet.
  table.addEventListener('input', (e) => {
    if (e.target.dataset.note) notes.set(Number(e.target.dataset.note), e.target.value);
    if (e.target.dataset.field) e.target.dataset.dirty = '1';
  });
  table.addEventListener('change', (e) => {
    const inp = e.target;
    if (!inp.dataset.field) return;
    const row = inp.closest('tr');
    const sent = row.querySelector('[data-field="sent"]');
    const rcvd = row.querySelector('[data-field="rcvd"]');
    api('report', { pid: inp.dataset.pid, sent: sent.value, rcvd: rcvd.value })
      .then((j) => {
        // Om Sendt- og Mottatt-rapporten kom fram til Radiovær (se inc/radiovaer_rapport.php). Bare i konsollen.
        Object.entries(j.radiovaer || {}).forEach(([k, v]) => console.info('Radiovær (' + (k === 'rcvd' ? 'mottatt' : 'sendt') + '):',
          v.sendt ? 'sendt' : 'ikke sendt', v.kode || '', v.melding || ''));
        delete sent.dataset.dirty; delete rcvd.dataset.dirty;
        if (j.hist) { setHist(sent.dataset.pid, j.hist); showTrend(sent); showTrend(rcvd); }
        row.classList.add('saved'); setTimeout(() => row.classList.remove('saved'), 900);
      })
      .catch((err) => alert(err.message));
  });

  // Ringleder-knapper
  function leaderError(msg) {
    const p = $('leaderErr');
    if (!p) return alert(msg);
    p.textContent = msg; p.hidden = !msg;
  }
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-edit-cancel]')) return stopEdit();
    const b = e.target.closest('button[data-act]');
    if (!b) return;
    const act = b.dataset.act;
    if (act === 'edit') return startEdit(Number(b.dataset.pid));
    if (act === 'end' && !confirm(R.kopa ? 'Avslutte aktiviteten? Poengene lagres, og du kan starte den igjen senere.' : 'Avslutte ringen? Etterpå vises bare kallesignalene, og alle kan laste ned loggen sin.')) return;
    if (act === 'remove' && !confirm('Fjerne deltakeren fra listen?')) return;
    // En ring kan bare startes på dagen den holdes, eller fra en time før starttid. «Prater» starter også en planlagt ring.
    if (act === 'start' || (act === 'speak' && state && state.status === 'planlagt')) {
      const now = window.siteNow ? window.siteNow().getTime() : Date.now();
      if (siteToday() > R.date) return leaderError(R.pastDay);
      if (now < R.earliestStart) return leaderError(R.wrongDay);
    }
    leaderError('');
    // «Avslutt ringen» henter QSO-sjansen fra Radiovær før svaret, så det kan ta noen sekunder. Vis det mens vi venter.
    const busy = act === 'end' ? $('endBusy') : null;
    if (busy) { busy.hidden = false; b.disabled = true; }
    api(act, { pid: b.dataset.pid || '', dir: b.dataset.dir || '' }).then(render).catch((err) => leaderError(err.message))
      .finally(() => { if (busy) { busy.hidden = true; b.disabled = false; } });
  });

  const addForm = $('addForm');
  if (addForm) {
    let addQrt = false; // husker om «Inn/ut» ble trykket (for nettlesere uten e.submitter)
    addForm.addEventListener('click', (e) => { if (e.target.closest('button[type="submit"]')) addQrt = !!e.target.closest('[data-qrt]'); });
    addForm.addEventListener('keydown', (e) => { if (e.key === 'Enter') addQrt = false; });
    let adding = false;
    addForm.addEventListener('submit', (e) => {
      e.preventDefault();
      if (adding) return;
      // «Inn/ut» legger til på samme måte, men markerer stasjonen som QRT med en gang.
      const qrt = e.submitter ? e.submitter.dataset.qrt : addQrt;
      addQrt = false;
      leaderError('');
      adding = true;
      // Enter, Legg til og Inn/ut venter på oppslaget av navn og QTH (høyst 5 s) før deltakeren legges til.
      qrzWait()
        .then(() => {
          const fd = new FormData(addForm);
          if (qrt) fd.set('qrt', '1');
          return api('add', Object.fromEntries(fd));
        })
        .then((s) => { addForm.reset(); qrzReset(); addForm.callsign.focus(); render(s); })
        .catch((err) => leaderError(err.message))
        .finally(() => { adding = false; });
    });
  }

  // Fyll inn navn og QTH når ringlederen har skrevet et kallesignal og forlater feltet: fra deltakerens
  // egne felt på Min side, ellers fra QRZ.com (R.qrz === 'qrz') eller Nkom-lista (R.qrz === 'nkom').
  // Oppslaget gjøres ikke mens man skriver, så det aldri gjøres på et ufullstendig kallesignal.
  // Felt man har skrevet i selv, overskrives ikke.
  let qrzLast = '';
  let qrzPending = null; // { cs, p }: oppslaget som pågår
  const csNorm = () => addForm.callsign.value.replace(/\s+/g, '').toUpperCase();
  function qrzReset() {
    qrzLast = '';
    const info = $('qrzInfo');
    if (info) info.hidden = true;
    if (addForm) ['name', 'qth'].forEach((k) => { delete addForm[k].dataset.auto; delete addForm[k].dataset.manual; });
  }
  function qrzLookup() {
    const cs = csNorm();
    if (qrzPending && qrzPending.cs === cs) return qrzPending.p;
    if (cs === qrzLast || !/^[A-Z0-9\/]{3,16}$/.test(cs) || !/[0-9]/.test(cs) || !/[A-Z]/.test(cs)) return Promise.resolve();
    qrzLast = cs;
    const info = $('qrzInfo');
    const p = fetch('qrz.php?kall=' + encodeURIComponent(cs), { headers: { 'X-CSRF': R.csrf }, cache: 'no-store' })
      .then((r) => r.json())
      .then((j) => {
        if (csNorm() !== cs) return; // man har endret kallesignalet igjen
        info.hidden = false;
        const hit = !j.error && j.found;
        // Fjern det som ble hentet for et tidligere kallesignal, men aldri det man har skrevet selv.
        ['name', 'qth'].forEach((k) => {
          const inp = addForm[k];
          if (inp.dataset.manual || (!hit && !inp.dataset.auto)) return;
          inp.value = hit ? (j[k] || '') : '';
          if (hit) inp.dataset.auto = '1'; else delete inp.dataset.auto;
        });
        if (j.error) { info.textContent = j.error; return; }
        const src = j.source === 'nkom' ? 'kallesignallista fra Nkom' + (R.nkomDate ? ' (' + R.nkomDate + ')' : '') : 'QRZ.com';
        if (!j.found && j.source === 'egen') { info.hidden = true; return; }
        if (!j.found) { info.textContent = cs + (j.source === 'nkom' ? ' står ikke i ' : ' finnes ikke på ') + src + '.'; return; }
        // own: feltene deltakeren selv har fylt ut på Min side, som går foran QRZ.com og Nkom.
        const own = j.own || [];
        const mine = 'Min side til ' + (j.own_callsign || cs);
        let from;
        if (own.length === 2) from = 'Navn og QTH er hentet fra ' + mine + '.';
        else if (own.length && j.source === 'egen') from = (own[0] === 'name' ? 'Navnet' : 'QTH') + ' er hentet fra ' + mine + '.';
        else if (own.length) from = (own[0] === 'name' ? 'Navnet' : 'QTH') + ' er hentet fra ' + mine + ', ' + (own[0] === 'name' ? 'QTH' : 'navnet') + ' fra ' + src + '.';
        else from = 'Navn og QTH er hentet fra ' + src + '.';
        info.textContent = from + ' Du kan endre dem før du legger til.';
      })
      .catch(() => {})
      .finally(() => { if (qrzPending && qrzPending.p === p) qrzPending = null; });
    qrzPending = { cs, p };
    return p;
  }
  // Brukes når deltakeren legges til: gjør oppslaget hvis det ikke er gjort, og vent på det.
  function qrzWait() {
    if (!R.qrz) return Promise.resolve();
    return Promise.race([qrzLookup(), new Promise((res) => setTimeout(res, 5000))]);
  }
  if (addForm && R.qrz) {
    // Endres kallesignalet etter et oppslag, fjernes det som ble hentet, så det ikke blir stående
    // feil til feltet forlates. Det man har skrevet selv i navn/QTH, blir stående.
    addForm.callsign.addEventListener('input', () => {
      if (!qrzLast || csNorm() === qrzLast) return;
      qrzLast = '';
      const info = $('qrzInfo');
      if (info) info.hidden = true;
      ['name', 'qth'].forEach((k) => {
        const inp = addForm[k];
        if (inp.dataset.auto && !inp.dataset.manual) { inp.value = ''; delete inp.dataset.auto; }
      });
    });
    addForm.callsign.addEventListener('change', qrzLookup);
    addForm.callsign.addEventListener('blur', qrzLookup);
    ['name', 'qth'].forEach((k) => addForm[k].addEventListener('input', () => {
      if (addForm[k].value) addForm[k].dataset.manual = '1'; else delete addForm[k].dataset.manual;
    }));
  }

  function startPolling() {
    clearInterval(viewerTimer); viewerTimer = null;
    timer = setInterval(() => { if (!document.hidden) load(); }, 5000);
  }
  function stop() {
    clearInterval(timer); timer = null;
    if (!viewerTimer) viewerTimer = setInterval(() => { if (!document.hidden) pingViewers(); }, 20000);
  }
  document.addEventListener('visibilitychange', () => {
    if (document.hidden || !state) return;
    if (state.status !== 'avsluttet') load(); else pingViewers();
  });
  // Tell ikke med fanen lenger når den lukkes.
  window.addEventListener('pagehide', () => { fetch(url('forlat'), { keepalive: true, cache: 'no-store' }).catch(() => {}); });
  window.addEventListener('pageshow', (e) => { if (e.persisted) { if (state && state.status === 'avsluttet') pingViewers(); else load(); } });

  document.body.dataset.status = R.status;
  applyWide();
  load();
})();

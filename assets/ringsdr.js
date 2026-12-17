// Statussiden for RingSDR (ringsdr.php): henter https://sdr.ringqso.no/status/ringsdr-status.json hvert 5. sekund
// mens siden er synlig, og viser én boks per ring som strømmes, med mottakerne sortert etter SNR.
// Fila er statisk med CORS *, så ingenting går via vår server. Aldri oftere enn hvert 2. sekund.
// Alle felt i fila kan mangle eller være null. Boksene lages én gang per frekvens og oppdateres på stedet,
// så playknappen (ringsdr-knapp.js) ikke blir laget på nytt og stopper lyden.
(function () {
  'use strict';
  const CFG = window.RINGSDR || { rings: [] };
  const URL_STATUS = 'https://sdr.ringqso.no/status/ringsdr-status.json';
  const URL_KNAPP = 'https://sdr.ringqso.no/ringsdr-knapp.js';
  const EVERY = 5000;      // hent hvert 5. sekund
  const MIN_GAP = 2000;    // men aldri oftere enn hvert 2. sekund
  const STALE = 30000;     // eldre enn 30 s: mikseren svarer ikke

  const list = document.getElementById('sdrRings');
  const upd = document.getElementById('sdrUpdated');
  if (!list || !upd) return;
  const now = () => (window.siteNow ? window.siteNow().getTime() : Date.now());

  const DEMO = {
    updated: null, delay_s: 1.5,
    rings: [{
      freq_khz: '3686', mount: '3686.mp3', live: true, mixed: true, selected: 'LB7PJ', listeners: 2, listen_delay_s: 2.2,
      receivers: [
        { call: 'LB7PJ', mount: '3686-lb7pj.mp3', timecode: true, snr_db: 25.5, lag_s: 0.49, usable: true, selected: true, listeners: 1, listen_delay_s: 1.2 },
        { call: 'LA1ABC', mount: '3686-la1abc.mp3', timecode: true, snr_db: 11.2, lag_s: 0.8, usable: true, selected: false, listeners: 0, listen_delay_s: 1.6 },
        { call: 'LA9XYZ', mount: '3686-la9xyz.mp3', timecode: true, snr_db: 3.4, lag_s: 6.1, usable: false, selected: false, listeners: 1, listen_delay_s: null },
        { call: 'LB2QQ', mount: '3686-lb2qq.mp3', timecode: false, snr_db: null, lag_s: null, usable: true, selected: false, listeners: null, listen_delay_s: null },
      ],
    }, {
      freq_khz: '7055.5', mount: '7055.5.mp3', live: true, mixed: false, selected: 'LB7PJ', listeners: 0, listen_delay_s: 1.4, receivers: [],
    }],
  };

  const el = (tag, cls, text) => {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  };
  const num = (x) => (typeof x === 'number' && isFinite(x) ? x : null);
  const dec = (x, d) => x.toFixed(d).replace('.', ',');
  const secs = (x) => (num(x) === null ? '–' : 'ca. ' + dec(x, 1) + ' s');
  const count = (x) => (num(x) === null ? '–' : String(x));

  // 3686 → «3,686 MHz», 7055.5 → «7,0555 MHz» (samme regel som freq_input() i PHP).
  function freqText(khz) {
    const mhz = Math.round(khz * 10) / 10000;
    const s = mhz.toFixed(4).replace(/0$/, '');
    return s.replace('.', ',') + ' MHz';
  }

  // Ringen i planen på denne frekvensen: helst en som pågår, ellers den som starter nærmest nå.
  function ringFor(khz) {
    const t = now();
    let best = null;
    for (const r of CFG.rings || []) {
      if (Math.abs(r.khz - khz) > 0.05 || r.status === 'avsluttet') continue;
      const score = r.status === 'aktiv' ? -1 : Math.abs(r.startAt - t);
      if (!best || score < best.score) best = { r, score };
    }
    return best && best.r;
  }

  // Én boks per frekvens, laget én gang og oppdatert på stedet.
  const boxes = new Map();
  let knappLoaded = false;

  function makeBox(key, khz) {
    const box = el('section', 'panel sdr-ring');
    const head = el('div', 'panel-head');
    const title = el('div', 'sdr-title');
    const name = el('h2');
    const freq = el('span', 'meta');
    title.append(name, freq);
    const play = el('span', 'sdr-play');
    const knapp = el('span');
    knapp.setAttribute('data-ringsdr', key);
    play.append(knapp);
    head.append(title, play);
    const facts = el('div', 'sdr-facts pad');
    const wrap = el('div', 'scroll');
    box.append(head, facts, wrap);
    return { box, name, freq, facts, wrap, khz };
  }

  function fact(label, value, sub) {
    const d = el('div');
    d.append(el('span', 'lbl', label), el('span', 'big', value));
    if (sub) d.append(el('span', 'sub', sub));
    return d;
  }

  function snrCell(snr) {
    const td = el('td', 'x snr');
    const v = num(snr);
    if (v === null) {
      td.textContent = '–';
      return td;
    }
    const bar = el('span', 'snr-bar ' + (v < 6 ? 'low' : v <= 15 ? 'mid' : 'high'));
    const fill = el('span');
    fill.style.width = Math.max(0, Math.min(100, (v / 40) * 100)) + '%';
    bar.append(fill);
    td.append(bar, el('span', 'snr-v', dec(v, 1) + ' dB'));
    td.title = 'Signal/støy hos mottakeren (stolpen går fra 0 til 40 dB)';
    return td;
  }

  function receiverTable(recs) {
    const sorted = recs.filter((r) => r && typeof r === 'object')
      .sort((a, b) => (num(b.snr_db) ?? -Infinity) - (num(a.snr_db) ?? -Infinity));
    const t = el('table', 'plist sdr-recv');
    const hr = el('tr');
    for (const [h, c, short] of [['Mottaker', ''], ['SNR', ''], ['Forsinkelse', 'num', 'Fors.'], ['Lyttere', 'num']]) {
      const th = el('th', c);
      th.scope = 'col';
      if (short) {
        th.title = h;
        th.append(el('span', 'long', h), el('span', 'short', short));
      } else {
        th.textContent = h;
      }
      hr.append(th);
    }
    t.append(el('thead'));
    t.tHead.append(hr);
    const tb = el('tbody');
    for (const r of sorted) {
      const tr = el('tr');
      const stuck = r.usable === false;
      if (stuck) tr.className = 'stuck';
      if (r.selected === true) tr.classList.add('in-use');
      const th = el('th');
      th.scope = 'row';
      th.append(el('b', null, r.call || '?'));
      if (r.selected === true) th.append(el('span', 'tag-use', 'I bruk'));
      if (stuck) th.append(el('span', 'tag-warn', 'Henger etter'));
      if (r.timecode === false) th.append(el('span', 'tag-warn', 'Venter på tidskode'));
      tr.append(th, snrCell(r.snr_db));
      const delay = el('td', 'x num', num(r.listen_delay_s) === null ? '–' : dec(r.listen_delay_s, 1) + ' s');
      if (num(r.lag_s) !== null) delay.title = 'Mottakeren ligger ' + dec(r.lag_s, 2) + ' s bak mikseren';
      tr.append(delay, el('td', 'x num', count(r.listeners)));
      tb.append(tr);
    }
    t.append(tb);
    return t;
  }

  function fillBox(b, ring) {
    const plan = ringFor(b.khz);
    b.name.textContent = '';
    if (plan) {
      const a = el('a', null, plan.name);
      a.href = plan.url;
      b.name.append(a);
    } else {
      b.name.textContent = freqText(b.khz);
    }
    b.freq.textContent = plan ? freqText(b.khz) : 'Ingen ring i planen på denne frekvensen';

    b.facts.replaceChildren(
      fact('Lyttere', count(ring.listeners)),
      fact('Valgt mottaker', ring.selected ? String(ring.selected) : '–'),
      fact('Auto', num(ring.listen_delay_s) === null ? '–' : secs(ring.listen_delay_s) + ' forsinkelse'),
    );
    if (ring.live === false) b.facts.append(el('p', 'sdr-note', 'Strømmen er ikke live akkurat nå.'));

    const recs = Array.isArray(ring.receivers) ? ring.receivers : [];
    if (ring.mixed === false || !recs.length) {
      b.wrap.replaceChildren(el('p', 'empty pad', ring.mixed === false
        ? 'Én mottaker uten mikser' + (ring.selected ? ' (' + ring.selected + ').' : '.')
        : 'Ingen mottakere meldt inn ennå.'));
    } else {
      b.wrap.replaceChildren(receiverTable(recs));
    }
  }

  function loadKnapp() {
    if (knappLoaded) return;
    knappLoaded = true;
    const s = document.createElement('script');
    s.src = URL_KNAPP;
    s.defer = true;
    document.body.appendChild(s);
  }

  // Melding i stedet for boksene. Ved feil eller gammel status skjules boksene bare (keep), så en lytter som
  // spiller ikke mister knappen om mikseren hikker et øyeblikk. Ingen ringer: boksene fjernes.
  const msg = el('p', 'empty');
  msg.hidden = true;
  list.append(msg);
  function showMessage(text, keep) {
    for (const [key, b] of boxes) {
      if (keep) {
        b.box.hidden = true;
      } else {
        b.box.remove();
        boxes.delete(key);
      }
    }
    msg.textContent = text;
    msg.hidden = false;
  }

  function render(j) {
    const updated = j && j.updated ? Date.parse(j.updated) : NaN;
    if (!CFG.demo && (!isFinite(updated) || now() - updated > STALE)) {
      upd.textContent = isFinite(updated) ? 'Sist oppdatert ' + new Date(updated).toLocaleString('nb-NO', { dateStyle: 'short', timeStyle: 'medium' }) : '';
      showMessage('Mikseren svarer ikke. Statusen er eldre enn 30 sekunder.', true);
      return;
    }
    upd.textContent = CFG.demo ? 'Eksempeldata (ingen ekte status)' : 'Oppdatert ' + new Date(updated).toLocaleTimeString('nb-NO');

    const rings = (Array.isArray(j.rings) ? j.rings : []).filter((r) => r && r.freq_khz != null && isFinite(parseFloat(r.freq_khz)));
    if (!rings.length) {
      showMessage('Ingen ringer strømmes nå. Mottakerne starter 60 minutter før en ring.');
      return;
    }
    msg.hidden = true;

    const seen = new Set();
    rings.sort((a, b) => parseFloat(a.freq_khz) - parseFloat(b.freq_khz));
    for (const r of rings) {
      const key = String(r.freq_khz).trim();
      seen.add(key);
      let b = boxes.get(key);
      if (!b) {
        b = makeBox(key, parseFloat(key));
        boxes.set(key, b);
        // ringsdr-knapp.js finner knappene bare når det lastes. Kommer en ny ring etterpå, gir vi en lenke
        // som laster siden på nytt (gjøres ikke automatisk, så ingen som lytter blir avbrutt).
        if (knappLoaded) {
          const a = el('a', 'btn mini ghost', 'Last inn på nytt for å lytte');
          a.href = location.href;
          b.box.querySelector('.sdr-play').replaceChildren(a);
        }
      }
      fillBox(b, r);
      b.box.hidden = false;
      list.append(b.box); // flytter eksisterende boks uten å lage den på nytt, så rekkefølgen følger frekvensen
    }
    for (const [key, b] of boxes) {
      if (!seen.has(key)) {
        b.box.remove();
        boxes.delete(key);
      }
    }
    loadKnapp();
  }

  let lastFetch = 0;
  let busy = false;
  let timer = null;

  function poll() {
    clearTimeout(timer);
    timer = null;
    if (document.hidden) return;
    const wait = lastFetch + MIN_GAP - Date.now();
    if (wait > 0) {
      timer = setTimeout(poll, wait);
      return;
    }
    if (busy) return;
    busy = true;
    lastFetch = Date.now();
    const p = CFG.demo
      ? Promise.resolve(Object.assign({}, DEMO, { updated: new Date(now()).toISOString() }))
      : fetch(URL_STATUS, { cache: 'no-store' }).then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
    p.then(render, () => {
      upd.textContent = 'Får ikke kontakt med RingSDR. Prøver igjen …';
      showMessage('Får ikke hentet statusen fra RingSDR.', true);
    }).finally(() => {
      busy = false;
      if (!document.hidden) timer = setTimeout(poll, EVERY);
    });
  }

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      clearTimeout(timer);
      timer = null;
    } else if (!timer && !busy) {
      poll();
    }
  });
  poll();
})();

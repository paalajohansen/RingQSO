// Ringsiden: henter status jevnlig, viser deltakere og hvem som prater, lagrer egne rapporter og ringleder-handlinger.
(function () {
  const R = window.RING;
  const $ = (id) => document.getElementById(id);
  const table = $('plist');
  let state = null;
  let signature = '';
  let timer = null;

  function api(action, data) {
    const body = new URLSearchParams(Object.assign({ action, ring: R.id, dato: R.date, csrf: R.csrf }, data || {}));
    return fetch('api.php', { method: 'POST', body, headers: { 'X-CSRF': R.csrf } })
      .then((r) => r.json().then((j) => { if (!r.ok) throw new Error(j.error || 'Noe gikk galt.'); return j; }));
  }

  function load() {
    return fetch('api.php?ring=' + R.id + '&dato=' + R.date + '&action=state', { cache: 'no-store' })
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

  function render(s) {
    if (!s || s.error) return;
    const prevStatus = state && state.status;
    state = s;
    document.body.dataset.status = s.status;
    const badge = $('status');
    badge.textContent = s.statusLabel;
    badge.className = 'badge status-' + s.status;
    $('count').textContent = s.participants.length ? '(' + s.participants.length + ')' : '';
    $('noParticipants').hidden = s.participants.length > 0;

    const open = s.status !== 'avsluttet';
    const sig = s.status + '|' + s.leader + '|' + s.participants.map((p) => p.id + ':' + p.callsign + ':' + (p.name || '') + ':' + (p.qth || '')).join(',');
    if (sig !== signature) {
      signature = sig;
      buildTable(s, open);
    }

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

    // Fyll inn egne rapporter uten å overskrive det man holder på å skrive.
    if (open && s.reports) {
      table.querySelectorAll('input[data-field]').forEach((inp) => {
        if (inp === document.activeElement || inp.dataset.dirty) return;
        const r = s.reports[inp.dataset.pid];
        inp.value = r ? r[inp.dataset.field] : '';
      });
    }

    if (!open) {
      $('logHint').textContent = s.hasReports
        ? 'Loggen inneholder deltakerne du skrev rapport for, klar til import i loggeprogrammet ditt.'
        : 'Du skrev ingen rapporter i denne ringen fra denne nettleseren, så loggen blir tom.';
    }

    // Avsluttet ring endrer seg ikke, så vi slutter å spørre.
    if (!open) stop(); else if (!timer) startPolling();
    if (prevStatus && prevStatus !== s.status && !open) window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function buildTable(s, open) {
    table.textContent = '';
    if (!s.participants.length) return;
    if (!open) {
      const tb = el('tbody');
      s.participants.forEach((p, i) => tb.append(el('tr', { 'data-id': p.id }, el('td', { class: 'n' }, String(i + 1)), el('th', {}, el('b', {}, p.callsign)))));
      table.append(tb);
      return;
    }
    const head = el('tr', {}, el('th', { class: 'n' }, '#'), el('th', {}, 'Deltaker'), el('th', {}, 'Sendt'), el('th', {}, 'Mottatt'));
    if (s.leader) head.append(el('th', { class: 'act' }, ''));
    table.append(el('thead', {}, head));
    const tb = el('tbody');
    s.participants.forEach((p, i) => {
      const who = el('th', {}, el('b', {}, p.callsign), (p.name || p.qth) ? el('small', {}, [p.name, p.qth].filter(Boolean).join(' · ')) : null);
      const tr = el('tr', { 'data-id': p.id }, el('td', { class: 'n' }, String(i + 1)), who,
        el('td', {}, rstInput(p, 'sent')), el('td', {}, rstInput(p, 'rcvd')));
      if (s.leader) {
        tr.append(el('td', { class: 'act' },
          el('button', { type: 'button', class: 'mini', 'data-act': 'speak', 'data-pid': p.id, title: 'Sett som den som prater nå' }, 'Prater'),
          el('button', { type: 'button', class: 'mini ghost', 'data-act': 'move', 'data-dir': 'up', 'data-pid': p.id, title: 'Flytt opp', ariaLabel: 'Flytt opp' }, '↑'),
          el('button', { type: 'button', class: 'mini ghost', 'data-act': 'move', 'data-dir': 'down', 'data-pid': p.id, title: 'Flytt ned', ariaLabel: 'Flytt ned' }, '↓'),
          el('button', { type: 'button', class: 'mini ghost', 'data-act': 'remove', 'data-pid': p.id, title: 'Fjern fra listen', ariaLabel: 'Fjern ' + p.callsign }, '✕')));
      }
      tb.append(tr);
    });
    table.append(tb);
  }

  function rstInput(p, field) {
    return el('input', {
      type: 'text', class: 'rst', inputMode: 'numeric', maxLength: 8, placeholder: '59',
      ariaLabel: (field === 'sent' ? 'Rapport sendt til ' : 'Rapport mottatt fra ') + p.callsign,
      'data-pid': p.id, 'data-field': field,
    });
  }

  // Lagre rapport når man forlater feltet.
  table.addEventListener('input', (e) => { if (e.target.dataset.field) e.target.dataset.dirty = '1'; });
  table.addEventListener('change', (e) => {
    const inp = e.target;
    if (!inp.dataset.field) return;
    const row = inp.closest('tr');
    const sent = row.querySelector('[data-field="sent"]');
    const rcvd = row.querySelector('[data-field="rcvd"]');
    api('report', { pid: inp.dataset.pid, sent: sent.value, rcvd: rcvd.value })
      .then(() => {
        delete sent.dataset.dirty; delete rcvd.dataset.dirty;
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
    const b = e.target.closest('button[data-act]');
    if (!b) return;
    const act = b.dataset.act;
    if (act === 'end' && !confirm('Avslutte ringen? Etterpå vises bare kallesignalene, og alle kan laste ned loggen sin.')) return;
    if (act === 'remove' && !confirm('Fjerne deltakeren fra listen?')) return;
    leaderError('');
    api(act, { pid: b.dataset.pid || '', dir: b.dataset.dir || '' }).then(render).catch((err) => leaderError(err.message));
  });

  const addForm = $('addForm');
  if (addForm) {
    addForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const fd = new FormData(addForm);
      leaderError('');
      api('add', Object.fromEntries(fd)).then((s) => { addForm.reset(); addForm.callsign.focus(); render(s); })
        .catch((err) => leaderError(err.message));
    });
  }

  // Gjester: husk eget kallesignal til loggen.
  const myCall = $('myCall');
  if (myCall) {
    try { myCall.value = localStorage.getItem('ringqso.mittKall') || ''; } catch (_) {}
    myCall.addEventListener('change', () => { try { localStorage.setItem('ringqso.mittKall', myCall.value.trim().toUpperCase()); } catch (_) {} });
  }

  function startPolling() { timer = setInterval(() => { if (!document.hidden) load(); }, 5000); }
  function stop() { clearInterval(timer); timer = null; }
  document.addEventListener('visibilitychange', () => { if (!document.hidden && state && state.status !== 'avsluttet') load(); });

  document.body.dataset.status = R.status;
  load();
})();

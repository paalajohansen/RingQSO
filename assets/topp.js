// Toppen på alle sider: tikkende klokker (lokal tid, UTC og dato, etter riktig tid fra serveren) og hvor mange som er inne på siden akkurat nå.
// Fanen har en tilfeldig nøkkel som ikke knyttes til hvem du er. Den beholdes mens man går mellom sidene i samme fane.
(function () {
  const $ = (id) => document.getElementById(id);
  const random = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
  let viewer = null;
  try { viewer = sessionStorage.getItem('ringqso-seer'); } catch (e) { /* lagring kan være blokkert */ }
  if (!/^[0-9a-f]{32}$/.test(viewer || '')) {
    viewer = random();
    try { sessionStorage.setItem('ringqso-seer', viewer); } catch (e) { /* greit uten */ }
  }
  window.SEER = viewer;

  // Klokkene går etter riktig tid fra serveren (som er synket mot NTP), ikke etter klokka på maskinen din.
  // Vi måler hvor mye maskinens klokke avviker fra serveren, og legger avviket til. Den målingen med kortest
  // svartid er den sikreste, så vi tar et par prøver og beholder den beste. Uten svar vises maskinens tid.
  const two = (n) => String(n).padStart(2, '0');
  let skew = 0;          // millisekunder: riktig tid minus maskinens tid
  let bestRtt = Infinity;
  let tz = null;
  let localFmt = null;
  const dateOpts = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
  let dateFmt = new Intl.DateTimeFormat('nb-NO', dateOpts);
  const now = () => new Date(Date.now() + skew);
  window.siteNow = now; // ringsiden bruker sidens tid for å vite hvilken dag det er

  function sample() {
    const t0 = Date.now();
    return fetch('tid.php', { cache: 'no-store' }).then((r) => r.json()).then((j) => {
      const t1 = Date.now();
      const rtt = t1 - t0;
      if (typeof j.now !== 'number' || rtt < 0 || rtt > 5000) return;
      if (j.tz && j.tz !== tz) {
        try {
          localFmt = new Intl.DateTimeFormat('nb-NO', { timeZone: j.tz, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
          dateFmt = new Intl.DateTimeFormat('nb-NO', Object.assign({ timeZone: j.tz }, dateOpts));
          tz = j.tz;
        } catch (e) { /* ukjent tidssone: bruk maskinens */ }
      }
      if (rtt <= bestRtt) { bestRtt = rtt; skew = j.now + rtt / 2 - t1; }
    }).catch(() => {});
  }
  let lastSync = 0;
  function sync() {
    if (Date.now() - lastSync < 60000) return;
    lastSync = Date.now();
    bestRtt = Infinity; // Ny runde: maskinens klokke kan ha flyttet seg siden sist.
    sample().then(sample).then(sample).then(() => { showSkew(); restart(); });
  }
  // Linja under klokkene: hvor mange millisekunder maskinen går foran (+) eller etter (−) serveren.
  const msFmt = new Intl.NumberFormat('nb-NO', { maximumFractionDigits: 0 });
  function showSkew() {
    if (!isFinite(bestRtt)) return;
    const ms = Math.round(-skew);
    const sign = ms > 0 ? '+' : ms < 0 ? '−' : '±';
    $('skew').textContent = sign + msFmt.format(Math.abs(ms)) + ' ms (±' + msFmt.format(Math.ceil(bestRtt / 2)) + ')';
    $('skewLine').hidden = false;
  }

  function tick() {
    const d = now();
    $('clockLocal').textContent = localFmt ? localFmt.format(d)
      : two(d.getHours()) + ':' + two(d.getMinutes()) + ':' + two(d.getSeconds());
    $('clockUtc').textContent = two(d.getUTCHours()) + ':' + two(d.getUTCMinutes()) + ':' + two(d.getUTCSeconds());
    // Datoen i norsk tid etter samme klokke, f.eks. «lørdag 28. november 2026». Skiftes ved midnatt.
    const date = dateFmt.format(d).replace(',', '');
    if ($('clockDate').textContent !== date) $('clockDate').textContent = date;
  }
  // Tikk rett etter hvert sekundskifte i riktig tid. Timeren startes på nytt etter hver synk, så den treffer skiftet.
  let timer = null;
  function restart() {
    clearTimeout(timer);
    tick();
    const loop = () => { tick(); timer = setTimeout(loop, 1000 - (now().getTime() % 1000) + 5); };
    timer = setTimeout(loop, 1000 - (now().getTime() % 1000) + 5);
  }
  restart();
  sync();
  setInterval(() => { if (!document.hidden) sync(); }, 10 * 60 * 1000 + 1000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) sync(); });

  const url = 'aktive.php?seer=' + viewer;
  function ping() {
    fetch(url, { cache: 'no-store' }).then((r) => r.json()).then((j) => {
      if (typeof j.active !== 'number') return;
      $('activeCount').textContent = String(j.active);
      $('active').hidden = j.active < 1;
    }).catch(() => {});
  }
  ping();
  setInterval(() => { if (!document.hidden) ping(); }, 20000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) ping(); });
  // Tell ikke med fanen lenger når den lukkes eller man går videre. Neste side sier fra igjen med en gang.
  window.addEventListener('pagehide', () => { fetch(url + '&forlat=1', { keepalive: true, cache: 'no-store' }).catch(() => {}); });
  window.addEventListener('pageshow', (e) => { if (e.persisted) ping(); });
})();

// Toppen på alle sider: tikkende klokker (lokal tid og UTC) og hvor mange som er inne på siden akkurat nå.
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

  const two = (n) => String(n).padStart(2, '0');
  function tick() {
    const d = new Date();
    $('clockLocal').textContent = two(d.getHours()) + ':' + two(d.getMinutes()) + ':' + two(d.getSeconds());
    $('clockUtc').textContent = two(d.getUTCHours()) + ':' + two(d.getUTCMinutes()) + ':' + two(d.getUTCSeconds());
  }
  tick();
  setTimeout(() => { tick(); setInterval(tick, 1000); }, 1000 - new Date().getMilliseconds());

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

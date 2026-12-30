// Forsiden henter seg selv på nytt med jevne mellomrom, og med en gang når fanen blir synlig igjen,
// så dagens og kommende ringer (status, frekvens, nye ringer) holder seg oppdatert uten F5.
// Bare innholdet mellom toppen og bunnteksten byttes ut; klokker og meny står urørt.
(() => {
  const EVERY = 60 * 1000;       // fast oppfrisking mens fanen er synlig
  const MIN_GAP = 15 * 1000;     // ikke oftere enn dette når fanen blir aktiv igjen
  const top = document.querySelector('header.top');
  const foot = document.querySelector('footer.foot');
  if (!top || !foot) return;
  let last = Date.now();
  let busy = false;

  const between = (root) => {
    const out = [];
    const t = root.querySelector('header.top');
    const f = root.querySelector('footer.foot');
    if (!t || !f || t.parentNode !== f.parentNode) return null;
    for (let n = t.nextSibling; n && n !== f; n = n.nextSibling) out.push(n);
    return out;
  };

  async function refresh() {
    if (busy) return;
    busy = true;
    try {
      const res = await fetch(location.pathname + location.search, {
        cache: 'no-store', credentials: 'same-origin',
      });
      if (!res.ok) return;
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      const fresh = between(doc);
      if (!fresh) return;
      last = Date.now();
      // Behold en eventuell flash-melding som allerede vises.
      between(document).forEach((n) => { if (!(n.classList && n.classList.contains('flash'))) n.remove(); });
      fresh.forEach((n) => { if (!(n.classList && n.classList.contains('flash'))) foot.before(document.importNode(n, true)); });
    } catch (e) {
      // Nett borte e.l.: prøv igjen neste gang.
    } finally {
      busy = false;
    }
  }

  setInterval(() => { if (!document.hidden) refresh(); }, EVERY);
  const wake = () => { if (!document.hidden && Date.now() - last > MIN_GAP) refresh(); };
  document.addEventListener('visibilitychange', wake);
  window.addEventListener('focus', wake);
  window.addEventListener('pageshow', (e) => { if (e.persisted) refresh(); });
})();

// Retter frekvensfelt (input[data-freq]) når man går ut av feltet: 3.725 blir 3,725, og en frekvens skrevet
// i kHz eller Hz (3725, 145500, 3.725.000) blir MHz når det bare passer med et bånd slik.
// Samme regler som parse_freq() i inc/bootstrap.php, som også retter på serveren.
(function () {
  'use strict';
  const BANDS = [
    [0.1357, 0.1378], [0.472, 0.479], [1.81, 2.0], [3.5, 3.8], [5.25, 5.45], [7.0, 7.3], [10.1, 10.15],
    [14.0, 14.35], [18.068, 18.168], [21.0, 21.45], [24.89, 24.99], [26.96, 27.41], [28.0, 29.7],
    [50.0, 54.0], [69.9, 70.5], [144.0, 148.0], [430.0, 440.0], [446.0, 446.2], [1240.0, 1300.0],
    [2300.0, 2450.0], [3400.0, 3475.0], [5650.0, 5850.0], [10000.0, 10500.0], [24000.0, 24250.0],
  ];
  const inBand = (f) => BANDS.some(([lo, hi]) => f >= lo - 1e-9 && f <= hi + 1e-9);

  function parse(text) {
    let t = text.trim().replace(/\s*(mhz|khz|hz)\s*$/i, '').replace(/\s+/g, '');
    t = (t.match(/[.,]/g) || []).length > 1 ? t.replace(/[.,]/g, '') : t.replace(',', '.');
    if (!/^\d+(\.\d+)?$/.test(t)) return null;
    let f = parseFloat(t);
    const keep = inBand(f) && !(f >= 10000 && inBand(f / 1000));
    if (!keep) {
      for (const div of [1000, 1000000]) {
        if (inBand(f / div)) { f /= div; break; }
      }
    }
    f = Math.round(f * 10000) / 10000;
    return f > 0 && f <= 300000 ? f : null;
  }

  const format = (f) => f.toFixed(4).replace(/\.?0+$/, '').replace('.', ',');

  document.querySelectorAll('input[data-freq]').forEach((inp) => {
    inp.addEventListener('change', () => {
      const f = parse(inp.value);
      if (f === null) return; // serveren gir feilmeldingen
      const v = format(f);
      if (v !== inp.value) {
        inp.value = v;
        inp.dispatchEvent(new Event('input', { bubbles: true }));
      }
    });
  });
  window.parseFreq = parse;
})();

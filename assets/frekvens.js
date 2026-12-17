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

  // Amatørbåndene i Norge (Nkom) i MHz. 60 m varierer fra land til land; i Norge 5260–5410 kHz, for advarsel når ringen ligger for nær en båndgrense.
  const HAM = [
    ['160 m', 1.81, 2.0], ['80 m', 3.5, 3.8], ['60 m', 5.26, 5.41], ['40 m', 7.0, 7.2], ['30 m', 10.1, 10.15],
    ['20 m', 14.0, 14.35], ['17 m', 18.068, 18.168], ['15 m', 21.0, 21.45], ['12 m', 24.89, 24.99], ['10 m', 28.0, 29.7],
    ['6 m', 50.0, 52.0], ['4 m', 69.9, 70.5], ['2 m', 144.0, 146.0], ['70 cm', 432.0, 438.0], ['23 cm', 1240.0, 1300.0],
  ];
  // Hvor langt (kHz) signalet kan nå fra frekvensen man står på. SSB regnes med inntil 6 kHz båndbredde, og
  // siden man ikke vet om det er øvre eller nedre sidebånd, kan det gå 6 kHz til begge sider.
  const REACH = { SSB: 6, AM: 6, FM: 8, DMR: 6.25, 'D-STAR': 6.25, C4FM: 6.25, FT8: 3, RTTY: 1, CW: 0.5 };
  const fmtKhz = (k) => (Math.round(k * 10) / 10).toString().replace('.', ',');

  function bandWarning(f, mode) {
    const band = HAM.find(([, lo, hi]) => f >= lo - 1e-9 && f <= hi + 1e-9);
    if (!band) return 'Frekvensen ligger utenfor amatørbåndene. Sjekk at den er riktig.';
    const reach = REACH[mode] ?? 3;
    const [name, lo, hi] = band;
    const toLo = (f - lo) * 1000;
    const toHi = (hi - f) * 1000;
    const near = toLo < toHi ? ['nedre', toLo, lo] : ['øvre', toHi, hi];
    if (near[1] >= reach) return '';
    return `Frekvensen ligger bare ${fmtKhz(near[1])} kHz fra ${near[0]} grense for ${name} (${format(near[2])} MHz). `
      + `${mode} kan bruke inntil ${fmtKhz(reach)} kHz til hver side, så noen stasjoner kan komme utenfor båndet. `
      + `Velg gjerne en frekvens minst ${fmtKhz(reach)} kHz innenfor.`;
  }

  // Alltid tre desimaler (28,550), en fjerde bare når den er brukt (7,0455). Samme regel som freq_input() i PHP.
  const format = (f) => f.toFixed(4).replace(/(\.\d{3})0$/, '$1').replace('.', ',');

  document.querySelectorAll('input[data-freq]').forEach((inp) => {
    const warnEl = inp.dataset.warn ? document.getElementById(inp.dataset.warn) : null;
    const modeSel = inp.dataset.modeFrom && inp.form ? inp.form.elements[inp.dataset.modeFrom] : null;
    const mode = () => (modeSel ? modeSel.value : inp.dataset.mode) || 'SSB';
    // Bare en advarsel: ringen kan likevel lagres.
    function warn() {
      if (!warnEl) return;
      const f = parse(inp.value);
      const msg = f === null ? '' : bandWarning(f, mode());
      warnEl.textContent = msg;
      warnEl.hidden = !msg;
    }
    inp.addEventListener('change', () => {
      const f = parse(inp.value);
      if (f !== null) { // ellers gir serveren feilmeldingen
        const v = format(f);
        if (v !== inp.value) {
          inp.value = v;
          inp.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }
      warn();
    });
    inp.addEventListener('input', warn);
    if (modeSel) modeSel.addEventListener('change', warn);
    warn();
  });
  window.parseFreq = parse;
  window.bandWarning = bandWarning;
})();

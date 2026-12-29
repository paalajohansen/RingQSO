// Ny aktivitet: når KOPA krysses av, holdes den én dag, og navnet fylles ut som «KOPA <sted> <dd.mm.åå>»
// så lenge man ikke har skrevet et eget navn. Notatet får standardteksten hvis det er tomt.
(function () {
  const form = document.querySelector('form input[name="kopa"]') && document.querySelector('form input[name="kopa"]').form;
  if (!form) return;
  const kopa = form.kopa;
  const place = form.kopa_place;
  const name = form.name;
  const date = form.valid_from;
  const NOTES = 'Kom Og Prøv Amatørradio. Rekrutteringsaktivitet.';
  let last = '';
  const auto = () => {
    const m = String(date.value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return ['KOPA', place.value.trim(), m ? m[3] + '.' + m[2] + '.' + m[1].slice(2) : ''].filter(Boolean).join(' ');
  };
  const isAuto = () => name.value.trim() === '' || name.value === last;
  function fill() {
    if (!kopa.checked || !isAuto()) return;
    last = auto();
    name.value = last;
  }
  // Et eksisterende KOPA-navn som følger mønsteret, kan fortsatt fylles ut på nytt.
  if (kopa.checked && /^KOPA\b/.test(name.value)) {
    const m = name.value.match(/^KOPA\s+(.*?)\s*(\d{2}\.\d{2}\.\d{2})?$/);
    if (m && m[2]) { place.value = m[1] || ''; last = name.value; }
  }
  kopa.addEventListener('change', () => {
    if (kopa.checked) {
      const one = form.querySelector('input[name="repeat"][value="en"]');
      if (one) one.checked = true;
      if (!form.notes.value.trim()) form.notes.value = NOTES;
      fill();
    } else if (name.value === last) {
      name.value = '';
      last = '';
      if (form.notes.value === NOTES) form.notes.value = '';
    }
  });
  place.addEventListener('input', fill);
  date.addEventListener('input', fill);
  date.addEventListener('change', fill);
})();

import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

const html = readFileSync(new URL('./screen.html', import.meta.url), 'utf8');
const js   = readFileSync(new URL('../../assets/admin.js', import.meta.url), 'utf8');

// The same coefficients the server uses, asked for rather than copied.
const model = JSON.parse(execFileSync('php', [new URL('./dump-model.php', import.meta.url).pathname.slice(1)], { encoding: 'utf8' }));

const dom = new JSDOM(html, { runScripts: 'outside-only' });
const { window } = dom;

window.oxycatalogModel = {
  estimate: model,
  memoryMb: 256,
  inUseMb: 60,
  strings: {
    summary: 'About %1$s rows, %2$s pages, %3$s seconds, and it needs about %4$s MB.',
    nothing: 'Nothing selected yet.',
    tooBig: 'This is more than this site allows.',
  },
};

window.eval(js);

const line = () => window.document.querySelector('.oxycatalog-estimate-line').textContent;
const box  = () => window.document.getElementById('oxycatalog-estimate');
const tick = (value, on = true) => {
  const el = window.document.querySelector(`input[name="category_ids[]"][value="${value}"]`);
  el.checked = on;
  el.dispatchEvent(new window.Event('change', { bubbles: true }));
};
const setImages = (on) => {
  const el = window.document.querySelector('.oxycatalog-images');
  el.checked = on;
  el.dispatchEvent(new window.Event('change', { bubbles: true }));
};

let failures = 0;
const check = (label, got, want) => {
  const ok = String(got).includes(String(want));
  console.log(`${ok ? 'ok  ' : 'FAIL'} ${label}\n       atteso "${want}"\n       ottenuto "${got}"`);
  if (!ok) failures++;
};

// Nothing ticked = the whole shop. Counts seeded: 34+18+25+12+4 = 93.
check('niente spuntato conta tutto il negozio', line(), 'About 93 rows');

// 'Includi sottocategorie' e' attivo di default, quindi spuntare Martelli (34)
// prende anche Martelli da carpentiere (18).
tick('11');
check('una categoria porta con se la sua sottocategoria', line(), 'About 52 rows');

// include_children is on by default, so ticking the parent takes the children.
tick('11', false);
tick('10');
const ticked = [...window.document.querySelectorAll('input[name="category_ids[]"]')]
  .filter(b => b.checked).map(b => b.value);
// In ordine di documento, non di id: Cacciaviti viene prima di Martelli.
check('spuntare il padre spunta i figli', ticked.join(','), '10,13,11,12');
check('e conta 34+18+25', line(), 'About 77 rows');

setImages(false);
check('senza foto le pagine calano', line(), '4 pages');
setImages(true);
check('con foto le pagine risalgono', line(), '6 pages');

// ── I due bottoni ────────────────────────────────────────────────────────────

const press = (on) => {
  const b = window.document.querySelector(`button[data-oxycatalog-tick="${on ? '1' : '0'}"]`);
  b.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
};
const tickedCount = () =>
  [...window.document.querySelectorAll('input[name="category_ids[]"]')].filter(b => b.checked).length;

// Dentro un modulo un <button> senza tipo invia: premerlo farebbe partire la
// generazione di un catalogo invece di spuntare le caselle.
[...window.document.querySelectorAll('button[data-oxycatalog-tick]')].forEach((b, i) => {
  check(`il bottone ${i} non invia il modulo`, b.getAttribute('type'), 'button');
});

press(true);
check('«spunta tutte» le spunta tutte', tickedCount(), 7);
check('e la stima si aggiorna da sola', line(), 'About 93 rows');

press(false);
check('«togli tutte» non ne lascia nessuna', tickedCount(), 0);
// Non e' un caso limite dimenticato: la schermata dice «non spuntare niente per
// stampare tutto il negozio», quindi zero spunte deve dare lo stesso numero di
// tutte spuntate. Se un giorno desse «niente selezionato», sarebbe una bugia.
check('e senza spunte si torna a tutto il negozio', line(), 'About 93 rows');


// Now something that does not fit: 5000 rows with pictures on a 256 MB host.
const first = window.document.querySelector('input[name="category_ids[]"]');
first.dataset.count = '5000';
[...window.document.querySelectorAll('input[name="category_ids[]"]')].forEach((b, i) => { b.checked = i === 0; });
first.dispatchEvent(new window.Event('change', { bubbles: true }));
check('una selezione troppo grande avverte', line(), 'more than this site allows');
check('e la casella diventa rossa', box().className, 'is-too-big');

console.log(failures ? `\n${failures} controlli falliti` : '\nTutti i controlli passati');
process.exit(failures ? 1 : 0);

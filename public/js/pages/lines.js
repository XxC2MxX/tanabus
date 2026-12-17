// Page « Lignes » : liste groupée par exploitant, avec recherche instantanée.
import { api } from '../api.js';
import { t } from '../fr.js';
import { h, clear, icon, badge, showLoading, showError, showEmpty } from '../ui.js';
import { initShell } from '../shell.js';

const norm = (s) => (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
let lines = [];

const title = (l) => (l.origin && l.destination ? `${l.origin} → ${l.destination}` : l.label);
const dirLabel = (d) => (d === 'aller' ? t.lines.forward : d === 'retour' ? t.lines.backward : t.lines.unknown);

function render(q = '') {
  const list = document.getElementById('list');
  const n = norm(q).trim();
  const shown = n ? lines.filter((l) => norm(`${l.number} ${l.label} ${l.operator}`).includes(n)) : lines;
  document.getElementById('count').textContent = t.lines.count(shown.length);
  if (!shown.length) return showEmpty(list, t.lines.empty, t.lines.emptyText);

  const groups = new Map();
  for (const l of shown) { const k = l.operator || t.lines.others; (groups.get(k) || groups.set(k, []).get(k)).push(l); }
  const keys = [...groups.keys()].sort((a, b) => (a === t.lines.others) - (b === t.lines.others) || a.localeCompare(b, 'fr'));
  clear(list).append(...keys.map((k) => h('section', { 'aria-label': k },
    h('h2', { class: 'group-title' }, h('span', {}, k), h('span', {}, t.lines.count(groups.get(k).length))),
    h('div', { class: 'rows' }, groups.get(k).map((l) => h('a', { class: 'row', href: `ligne.html?id=${l.id}` },
      badge(l.number),
      h('span', { class: 'row__main' }, h('span', { class: 'row__title' }, title(l)), h('span', { class: 'row__sub' }, `${dirLabel(l.direction)} · ${t.lines.stops(l.stops_count)}`)),
      h('span', { class: 'row__end' }, icon('chev'))))))));
}

async function load() {
  const list = document.getElementById('list');
  showLoading(list, 6);
  try { lines = await api.lines(); render(document.getElementById('q').value); }
  catch (e) { showError(list, e.message, load); }
}
initShell();
document.getElementById('q').addEventListener('input', (e) => render(e.target.value));
load();

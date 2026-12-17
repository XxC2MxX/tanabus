// Page « Itinéraire » : recherche (autocomplétion), résultats, détail du trajet et carte.
import { api } from '../api.js';
import { t } from '../fr.js';
import { h, clear, icon, badge, formatDuration, formatDistance, minutes, debounce, showLoading, showError, showEmpty, toast, lineColor } from '../ui.js';
import { initShell } from '../shell.js';
import { getUser } from '../auth.js';
import { createMap, layer, fit, showMe, drawItinerary, pickPoint, locate } from '../map.js';
import { initSheet } from '../sheet.js';

const $ = (id) => document.getElementById(id);
const isMobile = () => matchMedia('(max-width: 899.98px)').matches;
const state = { from: null, to: null, active: 'from', data: null, itins: [], selected: 0, view: 'idle', maxRides: 3 };
let map, routeLayer, picksLayer, meLayer, sheetCtl, cancelPick = null, popular = [];
const body = () => $('sheet-body');

/* ---------- Points de départ / d'arrivée ---------- */
const fromStation = (s) => ({ kind: 'station', id: s.id, name: s.name, lat: s.lat, lon: s.lon });
const params = (p, key) => (p.kind === 'station' ? { [key]: p.id } : { [`${key}_lat`]: p.lat, [`${key}_lon`]: p.lon });

async function fromUrl(key) {
  const q = new URLSearchParams(location.search);
  try {
    if (q.get(key)) return fromStation(await api.station(q.get(key)));
    if (q.get(key + '_lat') && q.get(key + '_lon')) return { kind: 'point', name: t.home.pickedPoint, lat: +q.get(key + '_lat'), lon: +q.get(key + '_lon') };
  } catch { /* lien invalide : on ignore */ }
  return null;
}
const syncUrl = () => history.replaceState(null, '', '?' + new URLSearchParams({ ...params(state.from, 'from'), ...params(state.to, 'to') }));

function setEndpoint(field, ep, { go = true } = {}) {
  state[field] = ep;
  $('in-' + field).value = ep ? ep.name : '';
  closeLists();
  drawPicks();
  if (!ep) return;
  const other = field === 'from' ? 'to' : 'from';
  state.active = other;
  if (go && state.from && state.to) search();
  else if (go) $('in-' + other).focus();
}

function drawPicks() {
  picksLayer.clearLayers();
  const pts = [];
  for (const [f, cls] of [['from', 'pin-from'], ['to', 'pin-to']]) {
    const p = state[f];
    if (!p) continue;
    L.marker([p.lat, p.lon], { icon: L.divIcon({ className: '', html: `<span class="pin ${cls}"></span>`, iconSize: [20, 20], iconAnchor: [10, 10] }), title: p.name }).addTo(picksLayer);
    pts.push([p.lat, p.lon]);
  }
  if (state.view !== 'results' && state.view !== 'detail' && pts.length) fit(map, pts, pad());
}

const pad = () => (isMobile() ? { top: 200, bottom: $('sheet').offsetHeight + 24 } : {});

/* ---------- Autocomplétion ---------- */
function makeCombo(field) {
  const input = $('in-' + field), list = $('list-' + field);
  let entries = [], active = -1, seq = 0;

  const actions = () => [
    { kind: 'action', label: t.home.myPosition, ic: 'locate', run: () => useMyPosition(field) },
    { kind: 'action', label: t.home.pickOnMap, ic: 'pin', run: () => startPick(field) },
  ];
  const render = (title, items) => {
    entries = items; active = -1; clear(list);
    if (title) list.append(h('div', { class: 'suggest__title', role: 'presentation' }, title));
    if (!items.length) list.append(h('div', { class: 'suggest__title', role: 'presentation' }, t.home.noSuggestion));
    items.forEach((e, i) => list.append(h('div', { role: 'option', id: `opt-${field}-${i}`, 'aria-selected': 'false', onClick: () => choose(e) },
      icon(e.kind === 'action' ? e.ic : 'pin'),
      h('span', { class: 'suggest__name' }, e.kind === 'action' ? e.label : e.station.name),
      e.kind === 'station' && e.station.lines.length ? h('span', { class: 'suggest__hint' }, e.station.lines.slice(0, 3).join(' · ')) : null)));
    list.hidden = false; input.setAttribute('aria-expanded', 'true'); $('floating').classList.add('floating--open');
  };
  const choose = (e) => { if (e.kind === 'action') e.run(); else setEndpoint(field, fromStation(e.station)); };
  const mark = (i) => {
    active = (i + entries.length) % entries.length;
    list.querySelectorAll('[role=option]').forEach((o, k) => o.setAttribute('aria-selected', String(k === active)));
    input.setAttribute('aria-activedescendant', `opt-${field}-${active}`);
    list.querySelector(`#opt-${field}-${active}`)?.scrollIntoView({ block: 'nearest' });
  };
  const showDefault = () => render(t.home.suggestions, [...actions(), ...popular.map((s) => ({ kind: 'station', station: s }))]);
  const query = debounce(async (q) => {
    const my = ++seq;
    try { const res = await api.stations(q, 8); if (my === seq) render(null, res.map((s) => ({ kind: 'station', station: s }))); }
    catch (e) { if (my === seq) { clear(list).append(h('div', { class: 'suggest__title', role: 'alert' }, e.message)); list.hidden = false; } }
  }, 180);

  input.addEventListener('focus', () => { state.active = field; input.value.trim() ? query(input.value.trim()) : showDefault(); input.select(); });
  input.addEventListener('input', () => { state[field] = null; const q = input.value.trim(); q ? query(q) : showDefault(); });
  input.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown' && entries.length) { e.preventDefault(); list.hidden ? showDefault() : mark(active + 1); }
    else if (e.key === 'ArrowUp' && entries.length) { e.preventDefault(); mark(active - 1); }
    else if (e.key === 'Enter') { e.preventDefault(); if (active >= 0 && !list.hidden) choose(entries[active]); else if (!list.hidden && entries[0] && entries[0].kind === 'station' && input.value.trim()) choose(entries[0]); else search(); }
    else if (e.key === 'Escape') closeLists();
  });
  input.addEventListener('blur', () => setTimeout(() => { if (!document.activeElement || !$('floating').contains(document.activeElement)) closeLists(); }, 120));
  list.addEventListener('pointerdown', (e) => e.preventDefault()); // garde le focus dans le champ
}
function closeLists() {
  for (const f of ['from', 'to']) { $('list-' + f).hidden = true; $('in-' + f).setAttribute('aria-expanded', 'false'); $('in-' + f).removeAttribute('aria-activedescendant'); }
  $('floating').classList.remove('floating--open');
}

/* ---------- Ma position / Choisir sur la carte ---------- */
async function useMyPosition(field = state.active) {
  closeLists();
  try {
    const p = await locate();
    showMe(meLayer, p);
    map.setView([p.lat, p.lon], 16);
    setEndpoint(field, { kind: 'point', name: t.home.myPosition, lat: p.lat, lon: p.lon });
  } catch (e) { toast(t.nearby[e.code] || t.errors.generic, 'error'); }
}
function startPick(field = state.active) {
  closeLists(); stopPick();
  $('btn-pick').setAttribute('aria-pressed', 'true');
  document.querySelector('.map-page').append(h('div', { class: 'map-hint', id: 'map-hint', role: 'status' }, t.home.pickHint(field)));
  if (isMobile()) sheetCtl.set('peek');
  cancelPick = pickPoint(map, (p) => { stopPick(); setEndpoint(field, { kind: 'point', name: t.home.pickedPoint, lat: p.lat, lon: p.lon }); });
}
function stopPick() {
  cancelPick?.(); cancelPick = null; $('map-hint')?.remove(); $('btn-pick')?.setAttribute('aria-pressed', 'false');
}

/* ---------- Recherche ---------- */
async function search(maxRides = 3) {
  if (!state.from || !state.to) { toast(t.home.needBoth, 'error'); return; }
  closeLists(); stopPick();
  state.maxRides = maxRides; state.view = 'loading';
  sheetCtl.set('half');
  showLoading(body(), 3);
  $('live').textContent = t.home.searching;
  try {
    const data = await api.itinerary({ ...params(state.from, 'from'), ...params(state.to, 'to'), max_rides: maxRides });
    state.data = data; state.itins = data.itineraries; state.selected = 0;
    syncUrl();
    if (!state.itins.length) return renderNone();
    renderResults(); drawSelected();
    $('live').textContent = t.home.results(state.itins.length);
  } catch (e) {
    state.view = 'error'; routeLayer.clearLayers();
    showError(body(), e.message, () => search(maxRides));
  }
}
function renderNone() {
  state.view = 'results'; routeLayer.clearLayers();
  showEmpty(body(), t.home.none, t.home.noneText(state.maxRides),
    state.maxRides < 4 ? h('button', { class: 'btn btn--ghost', type: 'button', onClick: () => search(4) }, t.home.tryMore) : null);
}
const drawSelected = () => { const pts = drawItinerary(routeLayer, state.itins[state.selected]); fit(map, pts, pad()); };

const walkMin = (it) => it.legs.filter((l) => l.type === 'walk').reduce((a, l) => a + l.duration_s, 0);
const subline = (it) => {
  const ride = it.legs.find((l) => l.type === 'ride');
  const parts = [it.rides === 1 ? `1 bus · ${t.leg.stops(ride.stops_count)}` : t.leg.transfers(it.transfers)];
  if (walkMin(it) >= 30) parts.push(t.leg.walk_(minutes(walkMin(it)) + ' min'));
  return parts.join(' · ');
};

function actions() {
  return h('div', { style: 'display:flex;gap:8px' },
    h('button', { class: 'icon-btn', type: 'button', 'aria-label': t.home.favorite, title: t.home.favorite, onClick: addFavorite }, icon('star')),
    h('button', { class: 'icon-btn', type: 'button', 'aria-label': t.home.share, title: t.home.share, onClick: copyLink }, icon('share')));
}

function renderResults() {
  state.view = 'results';
  const head = h('div', { style: 'display:flex;align-items:center;justify-content:space-between;gap:8px' },
    h('h2', { tabindex: '-1', id: 'res-title' }, t.home.results(state.itins.length)), actions());
  const cards = state.itins.map((it, i) => h('button', { class: `card result${i === 0 && state.itins.length > 1 ? ' result--best' : ''}`, type: 'button', 'aria-pressed': String(i === state.selected), onClick: () => { state.selected = i; renderDetail(); drawSelected(); } },
    h('div', { class: 'result__time' }, h('b', {}, String(Math.max(1, Math.ceil(it.duration_s / 60)))), h('span', {}, t.fmt.min)),
    h('div', { class: 'result__main' },
      i === 0 && state.itins.length > 1 ? h('span', { class: 'result__tag' }, t.home.fastest) : null,
      h('div', { class: 'result__chain' }, it.lines.flatMap((n, k) => [k ? h('span', { class: 'result__sep', 'aria-hidden': 'true' }, icon('chev')) : null, badge(n)])),
      h('p', { class: 'result__sub' }, subline(it))),
    icon('chev')));
  clear(body()).append(head, ...cards, h('p', { class: 'muted', style: 'font-size:var(--text-xs)' }, t.home.estimate));
  $('res-title').focus({ preventScroll: true });
}

function step({ node, color, title, sub, extra, last, walk }) {
  return h('div', { class: 'step', style: color ? `--c:${color}` : null },
    h('div', { class: 'step__rail', 'aria-hidden': 'true' }, node, last ? null : h('i', { class: walk ? 'walk' : '' })),
    h('div', { class: 'step__body' }, h('div', { class: 'step__title' }, title), sub ? h('div', { class: 'step__sub' }, sub) : null, extra || null));
}
function stepsFor(it) {
  const out = [];
  it.legs.forEach((leg, i) => {
    const lastLeg = i === it.legs.length - 1;
    if (leg.type === 'walk') {
      out.push(step({ node: h('span', { class: 'node-walk' }), walk: true, title: t.leg.walk(minutes(leg.duration_s), formatDistance(leg.distance_m), leg.to.name) }));
      return;
    }
    const c = lineColor(leg.line.number);
    const dest = leg.line.label.includes('→') ? leg.line.label.split('→').pop().trim() : '';
    out.push(step({ color: c, node: h('span', { class: 'node-board' }), title: [t.leg.board, badge(leg.line.number), `${t.leg.at} ${leg.from.name}`],
      sub: [dest ? `${t.leg.direction} ${dest}` : null, t.leg.wait(minutes(leg.wait_s))].filter(Boolean).join(' · ') }));
    const mid = leg.stops.slice(1, -1).map((s) => s.name);
    out.push(step({ color: c, node: h('span', { class: 'node-stop' }),
      title: mid.length ? h('details', {}, h('summary', {}, t.leg.showStops(leg.stops_count)), h('ul', { class: 'stoplist' }, mid.map((n) => h('li', {}, n)))) : t.leg.stops(leg.stops_count) }));
    out.push(step({ color: c, node: h('span', { class: lastLeg ? 'node-end' : 'node-stop' }), title: t.leg.alight(leg.to.name), last: lastLeg }));
  });
  if (it.legs[it.legs.length - 1].type === 'walk') out.push(step({ node: h('span', { class: 'node-end' }), title: `${t.leg.arrive} : ${it.legs[it.legs.length - 1].to.name}`, last: true }));
  return out;
}
function renderDetail() {
  state.view = 'detail';
  const it = state.itins[state.selected];
  const head = h('div', { style: 'display:flex;align-items:center;justify-content:space-between;gap:8px' },
    h('button', { class: 'btn btn--link', type: 'button', onClick: () => { renderResults(); routeLayer.clearLayers(); drawSelected(); } }, icon('back'), t.home.back), actions());
  clear(body()).append(head,
    h('div', { style: 'display:flex;align-items:baseline;gap:10px;flex-wrap:wrap' }, h('h2', { class: 'num', id: 'det-title', tabindex: '-1', style: 'font-size:var(--text-2xl);font-weight:700' }, formatDuration(it.duration_s)),
      h('span', { class: 'muted' }, subline(it))),
    h('div', { class: 'card steps' }, stepsFor(it)),
    isMobile() ? h('button', { class: 'btn btn--block', type: 'button', onClick: () => { sheetCtl.set('peek'); drawSelected(); } }, t.home.showMap) : null,
    h('p', { class: 'muted', style: 'font-size:var(--text-xs)' }, t.home.estimate));
  $('det-title').focus({ preventScroll: true });
}

/* ---------- Favoris, partage ---------- */
async function addFavorite() {
  if (state.from?.kind !== 'station' || state.to?.kind !== 'station') return toast(t.home.favoriteStations, 'info');
  if (!(await getUser())) return toast(t.home.favoriteLogin, 'error');
  try { await api.addFavorite(state.from.id, state.to.id); toast(t.home.favoriteDone, 'success'); } catch (e) { toast(e.message, 'error'); }
}
async function copyLink() {
  try {
    if (navigator.clipboard) await navigator.clipboard.writeText(location.href);
    else { const ta = h('textarea', { style: 'position:fixed;opacity:0' }); ta.value = location.href; document.body.append(ta); ta.select(); document.execCommand('copy'); ta.remove(); }
    toast(t.home.copied, 'success');
  } catch { toast(t.home.copyFail, 'error'); }
}

/* ---------- Écran d'accueil du panneau ---------- */
async function renderIdle() {
  state.view = 'idle';
  const wrap = clear(body());
  const user = await getUser();
  if (user) {
    try {
      const rec = (await api.recents()).slice(0, 4);
      if (rec.length) wrap.append(h('div', {}, h('div', { class: 'section-title' }, t.home.recents),
        h('div', { class: 'rows' }, rec.map((r) => h('button', { class: 'row', type: 'button', onClick: () => { setEndpoint('from', fromStation(r.departure), { go: false }); setEndpoint('to', fromStation(r.destination)); } },
          h('span', { class: 'row__icon' }, icon('clock')), h('span', { class: 'row__main' }, h('span', { class: 'row__title' }, `${r.departure.name} → ${r.destination.name}`)), h('span', { class: 'row__end' }, icon('chev')))))));
    } catch { /* l'historique est facultatif */ }
  }
  wrap.append(h('div', {}, h('div', { class: 'section-title' }, t.home.popular),
    h('div', { class: 'rows' }, popular.map((s) => h('button', { class: 'row', type: 'button', onClick: () => setEndpoint(state.active, fromStation(s)) },
      h('span', { class: 'row__icon' }, icon('pin')), h('span', { class: 'row__main' }, h('span', { class: 'row__title' }, s.name)),
      h('span', { class: 'row__end' }, s.lines.slice(0, 3).map((n) => badge(n, true))))))));
}

/* ---------- Démarrage ---------- */
async function init() {
  initShell();
  $('swap').append(icon('swap'));
  $('chips').append(
    h('button', { class: 'chip', type: 'button', id: 'btn-me', onClick: () => useMyPosition() }, icon('locate'), t.home.myPosition),
    h('button', { class: 'chip', type: 'button', id: 'btn-pick', 'aria-pressed': 'false', onClick: () => ($('btn-pick').getAttribute('aria-pressed') === 'true' ? stopPick() : startPick()) }, icon('pin'), t.home.pickOnMap));
  map = createMap($('map'));
  routeLayer = layer(map); picksLayer = layer(map); meLayer = layer(map);
  sheetCtl = initSheet($('sheet'), $('sheet-handle'));
  document.addEventListener('sheet:resize', () => map.invalidateSize());
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') stopPick(); });
  $('search-form').addEventListener('submit', (e) => { e.preventDefault(); search(); });
  $('swap').addEventListener('click', () => { [state.from, state.to] = [state.to, state.from]; $('in-from').value = state.from?.name ?? ''; $('in-to').value = state.to?.name ?? ''; drawPicks(); if (state.from && state.to) search(); });
  makeCombo('from'); makeCombo('to');

  showLoading(body(), 2);
  try { popular = await api.stations('', 6); } catch (e) { showError(body(), e.message, init); return; }
  const [f, tt] = await Promise.all([fromUrl('from'), fromUrl('to')]);
  if (f) setEndpoint('from', f, { go: false });
  if (tt) setEndpoint('to', tt, { go: false });
  if (state.from && state.to) search(); else { await renderIdle(); if (!isMobile()) $('in-' + (state.from ? 'to' : 'from')).focus({ preventScroll: true }); }
}
init();

// Page « Près de moi » : stations autour de la position (ou d'un point touché sur la carte).
import { api } from '../api.js';
import { t } from '../fr.js';
import { h, clear, icon, badge, formatDistance, showLoading, showError, showEmpty, toast } from '../ui.js';
import { initShell } from '../shell.js';
import { createMap, layer, fit, showMe, showStations, locate } from '../map.js';
import { initSheet } from '../sheet.js';

const $ = (id) => document.getElementById(id);
let map, stationsLayer, meLayer, circle, sheetCtl, center = null, radius = 500;

function renderControls() {
  clear($('floating')).append(h('div', { class: 'card card--float', style: 'padding:14px 16px;display:flex;flex-direction:column;gap:10px' },
    h('h1', { style: 'font-size:var(--text-lg)' }, t.nearby.title),
    h('p', { class: 'muted', style: 'font-size:var(--text-sm)' }, t.nearby.intro),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
      h('button', { class: 'btn', style: 'min-height:44px', type: 'button', id: 'btn-locate', onClick: useMyPosition }, icon('locate'), t.nearby.locate)),
    h('div', { role: 'group', 'aria-label': t.nearby.radius, style: 'display:flex;gap:8px;flex-wrap:wrap' },
      [300, 500, 1000].map((r) => h('button', { class: 'chip', style: 'box-shadow:none;border:1px solid var(--rule)', type: 'button', 'aria-pressed': String(r === radius), onClick: () => { radius = r; renderControls(); if (center) refresh(); } }, formatDistance(r)))),
    h('p', { class: 'muted', style: 'font-size:var(--text-xs)' }, t.nearby.tapMap)));
}

async function useMyPosition() {
  const btn = $('btn-locate'); btn.disabled = true;
  toast(t.nearby.locating);
  try { const p = await locate(); setCenter(p, true); }
  catch (e) { toast(t.nearby[e.code] || t.errors.generic, 'error'); }
  finally { btn.disabled = false; }
}

function setCenter(p, isMe = false) {
  center = p;
  showMe(meLayer, p);
  if (isMe) map.setView([p.lat, p.lon], 16);
  refresh();
}

async function refresh() {
  const body = $('sheet-body');
  showLoading(body, 3);
  circle?.remove(); circle = L.circle([center.lat, center.lon], { radius, color: '#2563EB', weight: 2, fillOpacity: 0.06 }).addTo(map);
  try {
    const list = await api.nearby(center.lat, center.lon, radius, 15);
    showStations(stationsLayer, list);
    fit(map, [[center.lat, center.lon], ...list.map((s) => [s.lat, s.lon])], matchMedia('(max-width: 899.98px)').matches ? { top: 220, bottom: $('sheet').offsetHeight + 24 } : {});
    if (!list.length) return showEmpty(body, t.nearby.none, t.nearby.noneText);
    clear(body).append(h('div', { class: 'rows' }, list.map((s) => h('div', { class: 'row', style: 'align-items:flex-start;flex-wrap:wrap' },
      h('span', { class: 'row__icon' }, icon('pin')),
      h('span', { class: 'row__main' }, h('span', { class: 'row__title' }, s.name), h('span', { class: 'row__sub' }, t.nearby.distance(formatDistance(s.distance_m))),
        h('span', { class: 'badges', style: 'margin-top:6px' }, s.lines.slice(0, 6).map((n) => badge(n, true))),
        h('span', { class: 'stop-actions' },
          h('a', { class: 'btn btn--ghost', style: 'min-height:40px', href: `index.html?from=${s.id}` }, t.nearby.depart),
          h('a', { class: 'btn btn--ghost', style: 'min-height:40px', href: `index.html?to=${s.id}` }, t.nearby.arrive)))))));
  } catch (e) { showError(body, e.message, refresh); }
}

initShell();
renderControls();
map = createMap($('map'));
stationsLayer = layer(map); meLayer = layer(map);
sheetCtl = initSheet($('sheet'), $('sheet-handle'));
document.addEventListener('sheet:resize', () => map.invalidateSize());
map.on('click', (e) => setCenter({ lat: +e.latlng.lat.toFixed(6), lon: +e.latlng.lng.toFixed(6) }));
showEmpty($('sheet-body'), t.nearby.title, t.nearby.intro);

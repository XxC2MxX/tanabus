// Page « Ligne » : tracé sur la carte, arrêts dans l'ordre, sens aller/retour.
import { api } from '../api.js';
import { t } from '../fr.js';
import { h, clear, icon, badge, formatDistance, showLoading, showError, lineColor } from '../ui.js';
import { initShell } from '../shell.js';
import { createMap, layer, fit, drawLine } from '../map.js';
import { initSheet } from '../sheet.js';

const $ = (id) => document.getElementById(id);
const id = new URLSearchParams(location.search).get('id');
let map, group, sheetCtl, current;

async function load() {
  const body = $('sheet-body');
  showLoading(body, 4);
  try {
    if (!/^\d+$/.test(id || '')) throw Object.assign(new Error(t.line.notFound), { status: 404 });
    const [line, all] = await Promise.all([api.line(id), api.lines()]);
    current = line;
    document.title = `Ligne ${line.number} — TanaBus`;
    renderHeader(line);
    renderBody(line, all.filter((l) => l.number === line.number));
    const pts = drawLine(group, line.path, line.stops, line.number, (s) => selectStop(s));
    fit(map, pts, matchMedia('(max-width: 899.98px)').matches ? { top: 120, bottom: $('sheet').offsetHeight + 24 } : {});
    $('live').textContent = `Ligne ${line.number}, ${t.lines.stops(line.stops_count)}`;
  } catch (e) {
    showError(body, e.message, e.status === 404 ? null : load);
    if (e.status === 404) body.append(h('a', { class: 'btn btn--ghost', href: 'lignes.html' }, t.line.backToLines));
  }
}

function renderHeader(line) {
  const title = line.origin && line.destination ? `${line.origin} → ${line.destination}` : line.label;
  clear($('floating')).append(h('div', { class: 'card card--float', style: 'display:flex;align-items:center;gap:12px;padding:10px 12px' },
    h('a', { class: 'icon-btn', href: 'lignes.html', 'aria-label': t.line.backToLines }, icon('back')),
    badge(line.number),
    h('div', { style: 'min-width:0;flex:1' }, h('h1', { style: 'font-size:var(--text-md);font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap' }, title),
      line.operator ? h('p', { class: 'muted', style: 'font-size:var(--text-sm)' }, line.operator) : null)));
}

function renderBody(line, variants) {
  const body = clear($('sheet-body'));
  if (variants.length > 1) {
    body.append(h('nav', { 'aria-label': t.line.directions }, h('div', { class: 'segmented' }, variants.map((v) =>
      h('a', { href: `ligne.html?id=${v.id}`, 'aria-current': String(v.id === line.id) }, v.direction === 'aller' ? t.lines.forward : v.direction === 'retour' ? t.lines.backward : (v.destination ? `→ ${v.destination}` : t.lines.unknown))))));
  }
  body.append(h('p', { class: 'muted' }, [t.lines.stops(line.stops_count), formatDistance(line.total_distance_m), line.operator].filter(Boolean).join(' · ')));

  const color = lineColor(line.number);
  body.append(h('ol', { class: 'steps card', style: `list-style:none;margin:0;--c:${color}`, 'aria-label': t.line.stopsTitle(line.stops_count) }, line.stops.map((s, i) => {
    const last = i === line.stops.length - 1;
    return h('li', { class: 'step', id: `stop-${s.order}` },
      h('div', { class: 'step__rail', 'aria-hidden': 'true' }, h('span', { class: i === 0 ? 'node-board' : last ? 'node-end' : 'node-stop' }), last ? null : h('i', {})),
      h('div', { class: 'step__body' },
        h('button', { class: 'stop-btn', type: 'button', onClick: () => selectStop(s) }, s.name),
        h('div', { class: 'step__sub' }, i === 0 ? t.line.stops.slice(0, 0) + '0 m' : formatDistance(s.distance_from_start_m)),
        h('div', { class: 'stop-actions', id: `act-${s.order}`, hidden: true },
          h('a', { class: 'btn btn--ghost', style: 'min-height:40px', href: `index.html?from=${s.station_id}` }, t.line.startFrom),
          h('a', { class: 'btn btn--ghost', style: 'min-height:40px', href: `index.html?to=${s.station_id}` }, t.line.goTo))));
  })));
}

function selectStop(s) {
  document.querySelectorAll('.stop-actions').forEach((n) => (n.hidden = true));
  document.querySelectorAll('.stop-btn').forEach((n) => n.removeAttribute('aria-current'));
  const row = document.getElementById(`stop-${s.order}`);
  row.querySelector('.stop-actions').hidden = false;
  row.querySelector('.stop-btn').setAttribute('aria-current', 'true');
  row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  const z = Math.max(map.getZoom(), 16);
  if (map.getSize().x) map.flyTo([s.lat, s.lon], z, { duration: 0.6 }); else map.setView([s.lat, s.lon], z);
}

initShell();
map = createMap($('map'));
group = layer(map);
sheetCtl = initSheet($('sheet'), $('sheet-handle'));
document.addEventListener('sheet:resize', () => map.invalidateSize());
load();

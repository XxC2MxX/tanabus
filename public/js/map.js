// Enveloppe Leaflet (la bibliothèque est chargée en local : vendor/leaflet/leaflet.js).
import { lineColor } from './ui.js';

const CENTER = [-18.9100, 47.5250]; // Analakely
const css = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
const pinIcon = (cls, size = 20, extra = '') => L.divIcon({ className: '', html: `<span class="pin ${cls}" style="${extra}"></span>`, iconSize: [size, size], iconAnchor: [size / 2, size / 2] });
const ll = (p) => [p.lat, p.lon];

export function createMap(el) {
  const map = L.map(el, { zoomControl: false, attributionControl: true }).setView(CENTER, 13);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
  if (matchMedia('(min-width: 900px)').matches) L.control.zoom({ position: 'bottomright' }).addTo(map);
  return map;
}
export const layer = (map) => L.layerGroup().addTo(map);

export function fit(map, points, pad = {}) {
  if (!points.length) return;
  map.fitBounds(L.latLngBounds(points), { paddingTopLeft: [pad.left ?? 24, pad.top ?? 24], paddingBottomRight: [pad.right ?? 24, pad.bottom ?? 24], maxZoom: 16 });
}

export function showMe(group, p) { group.clearLayers(); L.marker(ll(p), { icon: pinIcon('pin-me', 18), interactive: false, keyboard: false }).addTo(group); }

export function showStations(group, stations, onPick) {
  group.clearLayers();
  for (const s of stations) {
    const m = L.marker([s.lat, s.lon], { icon: pinIcon('pin-stop', 16), title: s.name, keyboard: true }).addTo(group);
    m.bindTooltip(s.name, { direction: 'top', offset: [0, -8] });
    if (onPick) m.on('click', () => onPick(s));
  }
}

/** Tracé d'une ligne avec ses arrêts. Retourne les points pour cadrer la vue. */
export function drawLine(group, path, stops, number, onStop) {
  group.clearLayers();
  const color = lineColor(number);
  L.polyline(path, { color: '#fff', weight: 10, opacity: 0.95, lineCap: 'round', lineJoin: 'round' }).addTo(group);
  L.polyline(path, { color, weight: 6, lineCap: 'round', lineJoin: 'round' }).addTo(group);
  stops.forEach((s, i) => {
    const end = i === 0 || i === stops.length - 1;
    const m = L.marker([s.lat, s.lon], { icon: i === 0 ? pinIcon('pin-from', 20) : i === stops.length - 1 ? pinIcon('pin-to', 20) : pinIcon('pin-stop', 14, `--c:${color}`), title: s.name, zIndexOffset: end ? 500 : 0 }).addTo(group);
    m.bindTooltip(`${s.order}. ${s.name}`, { direction: 'top', offset: [0, -8] });
    if (onStop) m.on('click', () => onStop(s));
  });
  return path;
}

/** Itinéraire : bus en couleur, marche en pointillés, départ/arrivée/correspondances. */
export function drawItinerary(group, itin) {
  group.clearLayers();
  const pts = [];
  const legs = itin.legs;
  legs.forEach((leg, i) => {
    if (leg.type === 'ride') {
      const path = leg.stops.map(ll);
      L.polyline(path, { color: '#fff', weight: 10, opacity: 0.95, lineCap: 'round', lineJoin: 'round' }).addTo(group);
      const poly = L.polyline(path, { color: lineColor(leg.line.number), weight: 6, lineCap: 'round', lineJoin: 'round', className: 'route-line' }).addTo(group);
      poly.getElement()?.setAttribute('pathLength', '1');
      pts.push(...path);
    } else {
      const path = [ll(leg.from), ll(leg.to)];
      L.polyline(path, { color: css('--line-walk') || '#9AA5B5', weight: 4, dashArray: '2 8', lineCap: 'round' }).addTo(group);
      pts.push(...path);
    }
    if (i > 0 && leg.type === 'ride' && legs[i - 1].type === 'ride') {
      L.marker(ll(leg.from), { icon: pinIcon('pin-transfer', 16) }).bindTooltip(`Correspondance : ${leg.from.name}`, { direction: 'top' }).addTo(group);
    }
  });
  const first = legs[0].from, last = legs[legs.length - 1].to;
  L.marker(ll(first), { icon: pinIcon('pin-from', 20), zIndexOffset: 600 }).bindTooltip(first.name, { direction: 'top', offset: [0, -8] }).addTo(group);
  L.marker(ll(last), { icon: pinIcon('pin-to', 20), zIndexOffset: 600 }).bindTooltip(last.name, { direction: 'top', offset: [0, -8] }).addTo(group);
  return pts;
}

/** Mode « choisir sur la carte » : un clic renvoie le point. Retourne une fonction d'annulation. */
export function pickPoint(map, onPick) {
  map.getContainer().classList.add('map-crosshair');
  const handler = (e) => { cancel(); onPick({ lat: +e.latlng.lat.toFixed(6), lon: +e.latlng.lng.toFixed(6) }); };
  const cancel = () => { map.off('click', handler); map.getContainer().classList.remove('map-crosshair'); };
  map.on('click', handler);
  return cancel;
}

/** Géolocalisation : erreurs normalisées ('denied' | 'unavailable' | 'timeout' | 'unsupported'). */
export function locate() {
  return new Promise((resolve, reject) => {
    if (!navigator.geolocation) return reject(Object.assign(new Error('unsupported'), { code: 'unsupported' }));
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ lat: p.coords.latitude, lon: p.coords.longitude }),
      (e) => reject(Object.assign(new Error(e.message), { code: e.code === 1 ? 'denied' : e.code === 3 ? 'timeout' : 'unavailable' })),
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 },
    );
  });
}

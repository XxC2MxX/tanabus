// Petits utilitaires d'interface : construction DOM sûre (pas d'innerHTML avec des données), badges, états, formats.
import { t } from './fr.js';

const SVG = 'http://www.w3.org/2000/svg';
const ICONS = {
  search: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>', lines: '<path d="M4 6h16M4 12h16M4 18h10"/>',
  pin: '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
  route: '<circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
  star: '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>', user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
  swap: '<path d="M7 4v14M7 18l-3-3M7 18l3-3M17 20V6M17 6l-3 3M17 6l3 3"/>', locate: '<circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', chev: '<path d="M9 5l7 7-7 7"/>', back: '<path d="M15 5l-7 7 7 7"/>', trash: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
  share: '<circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M8.2 10.8l7.6-3.6M8.2 13.2l7.6 3.6"/>', alert: '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5v.5"/>',
  sliders: '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>', check: '<path d="M5 12.5l4.5 4.5L19 7"/>',
  walk: '<circle cx="13" cy="4" r="2"/><path d="M9 21l3-7M12 14l-1-5 4 2 2 3M11 9l-3 3"/>', bus: '<rect x="4" y="3" width="16" height="14" rx="3"/><path d="M4 11h16M8 21v-4M16 21v-4"/>',
};

export function icon(name) {
  const s = document.createElementNS(SVG, 'svg');
  s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor');
  s.setAttribute('stroke-width', '2'); s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.setAttribute('aria-hidden', 'true');
  s.innerHTML = ICONS[name] || ''; // contenu constant interne, jamais des données
  return s;
}

/** h('div', {class:'x', onClick: fn}, 'texte', autreNoeud) */
export function h(tag, props = {}, ...kids) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(props || {})) {
    if (v === null || v === undefined || v === false) continue;
    if (k === 'class') el.className = v;
    else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2).toLowerCase(), v);
    else if (v === true) el.setAttribute(k, '');
    else el.setAttribute(k, v);
  }
  el.append(...kids.flat(Infinity).filter((c) => c !== null && c !== undefined && c !== false));
  return el;
}
export const clear = (el) => { el.replaceChildren(); return el; };

/** Couleur d'une ligne : stable pour un même numéro (parmi les 4 couleurs du design system). */
export const lineIndex = (number) => 1 + ([...String(number)].reduce((a, c) => a + c.charCodeAt(0), 0) % 4);
export const lineColor = (number) => getComputedStyle(document.documentElement).getPropertyValue('--line-' + lineIndex(number)).trim();
export const badge = (number, small = false) => h('span', { class: `badge badge--${lineIndex(number)}${small ? ' badge--sm' : ''}` }, number);
export const badges = (numbers, max = 4) => h('span', { class: 'badges' }, numbers.slice(0, max).map((n) => badge(n, true)), numbers.length > max ? h('span', { class: 'muted' }, `+${numbers.length - max}`) : null);

export const minutes = (s) => Math.max(1, Math.round(s / 60));
export function formatDuration(s) {
  const m = Math.max(1, Math.ceil(s / 60));
  return m < 60 ? `${m} ${t.fmt.min}` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}`;
}
export const formatDistance = (m) => (m < 1000 ? `${Math.max(10, Math.round(m / 10) * 10)} m` : `${(m / 1000).toFixed(1).replace('.', ',')} km`);

export const debounce = (fn, ms = 200) => { let id; return (...a) => { clearTimeout(id); id = setTimeout(() => fn(...a), ms); }; };

/** États standard d'un conteneur */
export function showLoading(el, count = 3) { clear(el).append(h('div', { role: 'status', 'aria-label': t.errors.loading }, Array.from({ length: count }, () => h('div', { class: 'skeleton', style: 'margin-bottom:12px' })))); }
export function showError(el, message, retry) {
  clear(el).append(h('div', { class: 'state', role: 'alert' }, icon('alert'), h('h3', {}, message), retry ? h('button', { class: 'btn btn--ghost', type: 'button', onClick: retry }, t.errors.retry) : null));
}
export function showEmpty(el, title, text, action) {
  clear(el).append(h('div', { class: 'state' }, icon('search'), h('h3', {}, title), text ? h('p', {}, text) : null, action || null));
}

let toastBox;
export function toast(message, type = 'info') {
  toastBox ||= document.body.appendChild(h('div', { class: 'toasts', 'aria-live': 'polite' }));
  const el = toastBox.appendChild(h('div', { class: `toast toast--${type}`, role: type === 'error' ? 'alert' : 'status' }, message));
  setTimeout(() => el.remove(), 3800);
}

/** Affiche les erreurs de validation d'un formulaire (champs + message global). */
export function applyFormErrors(form, err) {
  form.querySelectorAll('.field__error, .form-error').forEach((n) => n.remove());
  form.querySelectorAll('[aria-invalid]').forEach((n) => n.removeAttribute('aria-invalid'));
  let placed = false;
  for (const [name, msg] of Object.entries(err.fields || {})) {
    const input = form.elements[name];
    if (!input) continue;
    input.setAttribute('aria-invalid', 'true');
    const id = `err-${name}-${Math.random().toString(36).slice(2, 6)}`;
    input.setAttribute('aria-describedby', id);
    input.closest('.field').append(h('p', { class: 'field__error', id }, msg));
    if (!placed) { input.focus(); placed = true; }
  }
  if (!placed) form.prepend(h('p', { class: 'form-error', role: 'alert' }, err.message));
}

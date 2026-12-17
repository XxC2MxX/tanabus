// Page « Paramètres » : choix du thème (aperçu en direct, enregistré sur l'appareil).
import { t } from '../fr.js';
import { h, icon, toast } from '../ui.js';
import { initShell } from '../shell.js';
import { THEMES } from '../themes-data.js';

const nuit = THEMES.find((x) => x.id === 'nuit'), reseau = THEMES.find((x) => x.id === 'reseau');
const OPTIONS = [{ id: 'auto', name: t.settings.auto, blurb: t.settings.autoText, auto: true }, ...THEMES];

function preview(o) {
  const v = o.auto ? reseau : o;
  const vars = `--p:${v.paper};--s:${v.surface};--i:${v.ink};--b:${v.primary};--a:${v.accent}` + (o.auto ? `;--p2:${nuit.paper}` : '');
  return h('span', { class: `theme-preview${o.auto ? ' theme-preview--auto' : ''}`, style: vars, 'aria-hidden': 'true' },
    h('span', { class: 'tp-card' }, h('i'), h('i')), h('span', { class: 'tp-dots' }, h('b'), h('b')));
}

function render() {
  const current = window.TanaTheme.pref();
  const box = document.getElementById('themes');
  box.replaceChildren(...OPTIONS.map((o) => h('label', { class: 'theme-card' },
    h('input', { class: 'sr-only', type: 'radio', name: 'theme', value: o.id, checked: o.id === current, onChange: () => choose(o) }),
    h('span', { class: 'theme-card__body' }, preview(o),
      h('span', { class: 'theme-card__title' }, o.name, h('span', { class: 'theme-card__check' }, icon('check'))),
      h('span', { class: 'theme-card__blurb' }, o.blurb),
      o.auto ? null : h('span', { class: 'theme-card__tag' }, o.dark ? t.settings.dark : t.settings.light)))));
}

function choose(o) {
  window.TanaTheme.set(o.id);
  const msg = t.settings.applied(o.name);
  document.getElementById('live').textContent = msg;
  toast(msg, 'success');
}

initShell();
render();

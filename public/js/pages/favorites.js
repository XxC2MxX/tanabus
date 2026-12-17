// Page « Favoris » : favoris et trajets récents (connexion requise).
import { api } from '../api.js';
import { t } from '../fr.js';
import { h, clear, icon, showLoading, showError, showEmpty, toast } from '../ui.js';
import { initShell } from '../shell.js';
import { getUser } from '../auth.js';

const content = document.getElementById('content');
const link = (r) => `index.html?from=${r.departure.id}&to=${r.destination.id}`;

function row(r, ic, onDelete, extraLabel) {
  const el = h('div', { class: 'row' },
    h('a', { class: 'row__link', href: link(r) }, h('span', { class: 'row__icon' }, icon(ic)),
      h('span', { class: 'row__main' }, h('span', { class: 'row__title' }, `${r.departure.name} → ${r.destination.name}`))),
    h('button', { class: 'icon-btn', type: 'button', 'aria-label': `${t.fav.remove} : ${r.departure.name} → ${r.destination.name}`, onClick: async (ev) => {
      ev.currentTarget.disabled = true;
      try { await onDelete(r.id); el.remove(); toast(t.fav.removed); } catch (e) { ev.currentTarget.disabled = false; toast(e.message, 'error'); }
    } }, icon('trash')));
  return el;
}

async function load() {
  showLoading(content, 4);
  const user = await getUser(true);
  if (!user) {
    return showEmpty(content, t.fav.loginTitle, t.fav.loginText, h('a', { class: 'btn', href: 'compte.html?next=favoris.html' }, t.nav.login));
  }
  try {
    const [favs, recents] = await Promise.all([api.favorites(), api.recents()]);
    clear(content).append(
      h('section', { 'aria-labelledby': 'h-fav' }, h('h2', { id: 'h-fav', class: 'section-title' }, t.fav.title),
        favs.length ? h('div', { class: 'card', style: 'padding:0 16px' }, h('div', { class: 'rows' }, favs.map((f) => row(f, 'star', api.deleteFavorite))))
          : h('div', { class: 'state' }, h('h3', {}, t.fav.emptyFav), h('p', {}, t.fav.emptyFavText), h('a', { class: 'btn btn--ghost', href: 'index.html' }, t.nav.route))),
      h('section', { 'aria-labelledby': 'h-rec' }, h('h2', { id: 'h-rec', class: 'section-title' }, h('span', {}, t.fav.recents),
        recents.length ? h('button', { class: 'btn btn--link', type: 'button', onClick: async () => { if (!confirm(t.fav.confirmClear)) return; try { await api.clearRecents(); toast(t.fav.cleared); load(); } catch (e) { toast(e.message, 'error'); } } }, t.fav.clear) : null),
        recents.length ? h('div', { class: 'card', style: 'padding:0 16px' }, h('div', { class: 'rows' }, recents.map((r) => row(r, 'clock', api.deleteRecent))))
          : h('p', { class: 'muted' }, t.fav.emptyRecents)));
  } catch (e) { showError(content, e.message, load); }
}
initShell();
load();

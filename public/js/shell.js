// Navigation commune : barre du haut (bureau) et barre d'onglets (mobile).
import { t } from './fr.js';
import { h, icon } from './ui.js';
import { getUser, onUserChange } from './auth.js';

const ITEMS = [
  { id: 'lines', href: 'lignes.html', label: t.nav.lines, icon: 'lines' },
  { id: 'nearby', href: 'proche.html', label: t.nav.nearby, icon: 'pin' },
  { id: 'route', href: 'index.html', label: t.nav.route, icon: 'route', primary: true },
  { id: 'favorites', href: 'favoris.html', label: t.nav.favorites, icon: 'star' },
  { id: 'account', href: 'compte.html', label: t.nav.account, icon: 'user' },
];

export async function initShell() {
  const page = document.body.dataset.page;
  const top = document.getElementById('topbar');
  const tabs = document.getElementById('tabbar');

  if (top) {
    const userLink = h('a', { class: 'btn btn--ghost topbar__user', href: 'compte.html' }, t.nav.login);
    top.append(
      h('a', { class: 'brand', href: 'index.html' }, h('span', { class: 'brand__mark', 'aria-hidden': 'true' }, 'T'), t.brand),
      h('nav', { class: 'topnav', 'aria-label': t.nav.main },
        [ITEMS[2], ITEMS[0], ITEMS[1], ITEMS[3]].map((i) => h('a', { href: i.href, 'aria-current': i.id === page ? 'page' : null }, i.label))),
      h('a', { class: 'icon-btn', href: 'parametres.html', 'aria-label': t.settings.nav, title: t.settings.nav }, icon('sliders')),
      userLink,
    );
    const render = (u) => { userLink.textContent = u ? u.name : t.nav.login; };
    onUserChange(render);
    getUser().then(render);
  }
  if (tabs) {
    tabs.setAttribute('aria-label', t.nav.main);
    tabs.append(...ITEMS.map((i) => {
      const inner = [icon(i.icon), h('span', {}, i.label)];
      return h('a', { class: `tab${i.primary ? ' tab--primary' : ''}`, href: i.href, 'aria-current': i.id === page ? 'page' : null },
        i.primary ? h('span', { class: 'tab__tile' }, inner) : inner);
    }));
  }
}

// Page « Compte » : connexion, inscription, profil, mot de passe, suppression.
import { api } from '../api.js';
import { t } from '../fr.js';
import { h, clear, icon, toast, applyFormErrors } from '../ui.js';
import { initShell } from '../shell.js';
import { getUser, setUser } from '../auth.js';

const content = document.getElementById('content');
const title = document.getElementById('title');

// Redirection après connexion : uniquement vers une page du site (évite les redirections vers un autre domaine)
const nextPage = () => { const n = new URLSearchParams(location.search).get('next') || ''; return /^[a-z0-9-]+\.html$/i.test(n) ? n : 'index.html'; };

const field = (name, label, type = 'text', extra = {}) => h('div', { class: 'field' }, h('label', { for: `f-${name}` }, label), h('input', { id: `f-${name}`, name, type, required: true, autocomplete: extra.autocomplete, minlength: extra.minlength, maxlength: extra.maxlength }), extra.help ? h('p', { class: 'field__help' }, extra.help) : null);
const data = (form) => Object.fromEntries(new FormData(form));

/** Envoie un formulaire en gérant l'état « en cours » et les erreurs de l'API. */
function submit(form, action) {
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('button[type=submit]'); btn.disabled = true;
    try { await action(data(form)); } catch (err) { applyFormErrors(form, err); } finally { btn.disabled = false; }
  });
  return form;
}

function guestView() {
  title.textContent = t.account.title;
  const login = submit(h('form', { class: 'form', novalidate: true, 'aria-label': t.account.login },
    field('email', t.account.email, 'email', { autocomplete: 'email' }), field('password', t.account.password, 'password', { autocomplete: 'current-password' }),
    h('button', { class: 'btn btn--block', type: 'submit' }, t.account.loginBtn)), async (d) => {
    const r = await api.login({ email: d.email, password: d.password }); setUser(r.user); location.href = nextPage();
  });
  const register = submit(h('form', { class: 'form', novalidate: true, hidden: true, 'aria-label': t.account.register },
    field('name', t.account.name, 'text', { autocomplete: 'name', maxlength: 100 }), field('email', t.account.email, 'email', { autocomplete: 'email' }),
    field('password', t.account.password, 'password', { autocomplete: 'new-password', minlength: 8, help: t.account.minPassword }),
    h('button', { class: 'btn btn--block', type: 'submit' }, t.account.registerBtn)), async (d) => {
    const r = await api.register({ name: d.name, email: d.email, password: d.password }); setUser(r.user); toast(t.account.created, 'success'); setTimeout(() => (location.href = nextPage()), 500);
  });
  const tab = (label, form, selected) => h('button', { type: 'button', role: 'tab', 'aria-selected': String(selected), onClick: (ev) => {
    for (const b of ev.currentTarget.parentElement.children) b.setAttribute('aria-selected', String(b === ev.currentTarget));
    login.hidden = form !== login; register.hidden = form !== register;
  } }, label);
  clear(content).append(h('div', { class: 'segmented', role: 'tablist' }, tab(t.account.login, login, true), tab(t.account.register, register, false)), h('div', { class: 'card', style: 'padding:20px' }, login, register));
}

function userView(user) {
  title.textContent = t.account.welcome(user.name);
  const emailPw = h('div', { class: 'field', hidden: true }, h('label', { for: 'f-current_password' }, t.account.currentPassword), h('input', { id: 'f-current_password', name: 'current_password', type: 'password', autocomplete: 'current-password' }), h('p', { class: 'field__help' }, t.account.emailNeedsPassword));
  const profile = submit(h('form', { class: 'form', novalidate: true, 'aria-label': t.account.profile },
    field('name', t.account.name, 'text', { autocomplete: 'name', maxlength: 100 }), field('email', t.account.email, 'email', { autocomplete: 'email' }), emailPw,
    h('button', { class: 'btn', type: 'submit' }, t.account.saveProfile)), async (d) => {
    const r = await api.updateProfile({ name: d.name, email: d.email, current_password: d.current_password || undefined });
    setUser(r.user); toast(t.account.saved, 'success'); userView(r.user);
  });
  profile.elements.name.value = user.name; profile.elements.email.value = user.email;
  profile.elements.email.addEventListener('input', () => { emailPw.hidden = profile.elements.email.value.trim().toLowerCase() === user.email; });

  const pw = submit(h('form', { class: 'form', novalidate: true, 'aria-label': t.account.changePassword },
    field('current_password', t.account.currentPassword, 'password', { autocomplete: 'current-password' }),
    field('new_password', t.account.newPassword, 'password', { autocomplete: 'new-password', minlength: 8, help: t.account.minPassword }),
    h('button', { class: 'btn', type: 'submit' }, t.account.savePassword)), async (d) => {
    await api.changePassword({ current_password: d.current_password, new_password: d.new_password }); pw.reset(); toast(t.account.passwordChanged, 'success');
  });

  const delPw = h('input', { id: 'f-del', name: 'password', type: 'password', required: true, autocomplete: 'current-password' });
  const dialog = h('dialog', { 'aria-labelledby': 'del-title' }, submit(h('form', { class: 'form', method: 'dialog', novalidate: true },
    h('h2', { id: 'del-title' }, t.account.danger), h('p', { class: 'muted' }, t.account.dangerText),
    h('div', { class: 'field' }, h('label', { for: 'f-del' }, t.account.password), delPw),
    h('div', { style: 'display:flex;gap:8px;justify-content:flex-end' },
      h('button', { class: 'btn btn--ghost', type: 'button', onClick: () => dialog.close() }, t.account.cancel),
      h('button', { class: 'btn btn--danger', type: 'submit' }, t.account.confirmDelete))), async (d) => {
    await api.deleteAccount(d.password); setUser(null); dialog.close(); toast(t.account.deleted); guestView();
  }));

  clear(content).append(
    h('div', { class: 'card', style: 'padding:20px' }, h('h2', { style: 'margin-bottom:12px' }, t.account.profile), profile),
    h('div', { class: 'card', style: 'padding:20px' }, h('h2', { style: 'margin-bottom:12px' }, t.account.changePassword), pw),
    h('div', { style: 'display:flex;gap:12px;flex-wrap:wrap' },
      h('button', { class: 'btn btn--ghost', type: 'button', onClick: async () => { try { await api.logout(); setUser(null); toast(t.account.loggedOut); guestView(); } catch (e) { toast(e.message, 'error'); } } }, t.account.logout),
      h('button', { class: 'btn btn--link', style: 'color:var(--danger)', type: 'button', onClick: () => dialog.showModal() }, t.account.danger)),
    dialog);
}

initShell();
getUser(true).then((u) => (u ? userView(u) : guestView()));

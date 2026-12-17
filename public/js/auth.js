// Utilisateur courant (une seule requête /auth/me par page).
import { api } from './api.js';

let current;           // undefined = pas encore chargé
const listeners = new Set();

export async function getUser(force = false) {
  if (current === undefined || force) {
    try { current = (await api.me()).user; } catch { current = null; }
  }
  return current;
}
export const setUser = (u) => { current = u; listeners.forEach((fn) => fn(u)); };
export const onUserChange = (fn) => listeners.add(fn);

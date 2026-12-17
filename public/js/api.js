// Client de l'API TanaBus : fetch + jeton CSRF + erreurs normalisées. Aucune donnée simulée.
import { t } from './fr.js';

let BASE = 'api';
let csrf = null;
export const setBase = (b) => { BASE = b.replace(/\/$/, ''); csrf = null; };

export class ApiError extends Error {
  constructor(status, code, message, fields = null) {
    super(message); this.status = status; this.code = code; this.fields = fields;
  }
}

async function getCsrf() {
  if (!csrf) csrf = (await call('GET', '/auth/csrf')).csrf_token;
  return csrf;
}

async function call(method, path, { query, body } = {}, retried = false) {
  const qs = query ? '?' + new URLSearchParams(Object.entries(query).filter(([, v]) => v !== undefined && v !== null && v !== '')) : '';
  const headers = { Accept: 'application/json' };
  if (method !== 'GET') {
    headers['Content-Type'] = 'application/json';
    headers['X-CSRF-Token'] = await getCsrf();
  }
  let res;
  try {
    res = await fetch(BASE + path + qs, { method, headers, body: body !== undefined ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
  } catch {
    throw new ApiError(0, 'network', t.errors.network);
  }
  const json = await res.json().catch(() => null);
  if (!res.ok) {
    const e = json && json.error;
    if (res.status === 403 && e && e.code === 'csrf' && !retried) { csrf = null; return call(method, path, { query, body }, true); }
    throw new ApiError(res.status, e ? e.code : 'http_' + res.status, (e && (t.errors[e.code] || e.message)) || t.errors.generic, e && e.fields ? e.fields : null);
  }
  return json ? json.data : null;
}

const session = (data) => { if (data && data.csrf_token) csrf = data.csrf_token; return data; };

export const api = {
  stats: () => call('GET', '/stats'),
  stations: (q = '', limit = 8) => call('GET', '/stations', { query: { q, limit } }),
  station: (id) => call('GET', `/stations/${id}`),
  nearby: (lat, lon, radius = 500, limit = 12) => call('GET', '/stations/nearby', { query: { lat, lon, radius, limit } }),
  lines: () => call('GET', '/lines'),
  line: (id) => call('GET', `/lines/${id}`),
  itinerary: (query) => call('GET', '/itinerary', { query }),
  me: () => call('GET', '/auth/me'),
  register: async (b) => session(await call('POST', '/auth/register', { body: b })),
  login: async (b) => session(await call('POST', '/auth/login', { body: b })),
  logout: async () => { const r = await call('POST', '/auth/logout'); csrf = null; return r; },
  updateProfile: (b) => call('PATCH', '/auth/profile', { body: b }),
  changePassword: async (b) => session(await call('POST', '/auth/password', { body: b })),
  deleteAccount: async (password) => { const r = await call('DELETE', '/auth/account', { body: { password } }); csrf = null; return r; },
  favorites: () => call('GET', '/favorites'),
  addFavorite: (from, to) => call('POST', '/favorites', { body: { departure_station_id: from, destination_station_id: to } }),
  deleteFavorite: (id) => call('DELETE', `/favorites/${id}`),
  recents: () => call('GET', '/recent'),
  deleteRecent: (id) => call('DELETE', `/recent/${id}`),
  clearRecents: () => call('DELETE', '/recent'),
};

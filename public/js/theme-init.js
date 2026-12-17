// GÉNÉRÉ par tools/build_themes.py. Script classique chargé dans le <head> : applique le thème avant l'affichage (pas de flash).
(function () {
  var KEY = 'tanabus.theme', IDS = ["reseau", "nuit", "ocean", "laterite", "riziere", "jacaranda", "crepuscule", "minuit", "contraste"], root = document.documentElement;
  function pref() { try { var v = localStorage.getItem(KEY); return v === 'auto' || IDS.indexOf(v) > -1 ? v : 'auto'; } catch (e) { return 'auto'; } }
  function resolve(p) { return p === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'nuit' : 'reseau') : p; }
  function meta() { var m = document.querySelector('meta[name="theme-color"]'); if (m) m.setAttribute('content', getComputedStyle(root).getPropertyValue('--paper').trim() || m.content); }
  function apply(p) { root.setAttribute('data-theme', resolve(p)); if (document.readyState !== 'loading') meta(); }
  window.TanaTheme = { pref: pref, ids: IDS, set: function (p) { try { localStorage.setItem(KEY, p); } catch (e) {} apply(p); } };
  apply(pref());
  document.addEventListener('DOMContentLoaded', meta);
  var mq = matchMedia('(prefers-color-scheme: dark)');
  (mq.addEventListener ? mq.addEventListener.bind(mq, 'change') : mq.addListener.bind(mq))(function () { if (pref() === 'auto') apply('auto'); });
})();

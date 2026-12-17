#!/usr/bin/env python3
"""Génère les thèmes de TanaBus à partir d'une seule source (ce fichier) :
  - public/css/themes.css      (variables CSS de chaque thème)
  - public/js/themes-data.js   (catalogue pour la page Paramètres)
  - public/js/theme-init.js    (script exécuté avant l'affichage : pas de flash au chargement)
et vérifie les contrastes WCAG de chaque thème (le script s'arrête avec une erreur si un seuil n'est pas respecté).

Usage : python3 tools/build_themes.py
"""
import json, os, sys

ROOT = os.path.join(os.path.dirname(__file__), '..', 'public')
LIGHT = dict(onBlue='#FFFFFF', onDanger='#FFFFFF', onSuccess='#FFFFFF', danger='#B42318', success='#15803D', walk='#9AA5B5', mapFilter='none')
DARK_FILTER = 'invert(1) hue-rotate(180deg) brightness(.92) contrast(.9)'
DARK = dict(danger='#FF8A80', success='#4ADE80', onDanger='#0B1B33', onSuccess='#0B1B33', walk='#6C7B93', mapFilter=DARK_FILTER)

def theme(id, name, blurb, dark, **kw):
    t = dict(LIGHT if not dark else DARK); t.update(kw)
    t.update(id=id, name=name, blurb=blurb, dark=dark)
    return t

THEMES = [
    theme('reseau', 'Plan de réseau', "Le thème d'origine : papier chaud et encre bleu nuit.", False,
          paper='#F6F4EE', surface='#FFFFFF', ink='#0B1B33', muted='#475569', rule='#D9D5C9', blue='#2563EB', blueTint='#E8EEFC', blueStrong='#1D4ED8', orange='#C2410C', mapBg='#EFEBDD'),
    theme('nuit', 'Nuit', 'Bleu profond, reposant le soir.', True,
          paper='#0A1424', surface='#13233B', ink='#F2F4F8', muted='#A8B3C5', rule='#2A3B57', blue='#6B9BFF', blueTint='#1B2F57', blueStrong='#9DBBFF', orange='#C2410C', onBlue='#0A1424', mapBg='#162338'),
    theme('ocean', 'Océan Indien', 'Bleus clairs et corail, comme la côte.', False,
          paper='#EEF5F8', surface='#FFFFFF', ink='#0A2540', muted='#3F5A70', rule='#CBDDE6', blue='#0369A1', blueTint='#DDEEF7', blueStrong='#075985', orange='#BE123C', mapBg='#E3EEF2'),
    theme('laterite', 'Terre rouge', 'Brique de la latérite et vert de rizière.', False,
          paper='#F2DFD0', surface='#FFF9F4', ink='#2A1710', muted='#6B4A3A', rule='#DDC4AE', blue='#9A3412', blueTint='#F5D9C6', blueStrong='#7C2D12', orange='#166534', mapBg='#EBD8C6'),
    theme('riziere', 'Rizière', 'Verts frais et accent ambre.', False,
          paper='#F0F5EC', surface='#FFFFFF', ink='#11291A', muted='#44604C', rule='#CFDCC9', blue='#166534', blueTint='#DCEFD9', blueStrong='#14532D', orange='#B45309', mapBg='#E6EEDF'),
    theme('jacaranda', 'Jacaranda', 'Violets clairs, inspirés des jacarandas de la ville.', False,
          paper='#F6F2FA', surface='#FFFFFF', ink='#241942', muted='#5B4C7A', rule='#DDD3EA', blue='#6D28D9', blueTint='#EAE0F8', blueStrong='#5B21B6', orange='#BE185D', mapBg='#EDE7F3'),
    theme('crepuscule', 'Crépuscule', 'Violet profond et accents rose.', True,
          paper='#17121F', surface='#231B30', ink='#F3EEFA', muted='#B5A8C9', rule='#3A2F4D', blue='#B69CFF', blueTint='#34285A', blueStrong='#CDBBFF', orange='#BE185D', onBlue='#17121F', mapBg='#1D1629'),
    theme('minuit', 'Minuit', 'Noir pur : sobre, et économe sur un écran OLED.', True,
          paper='#000000', surface='#0D0D12', ink='#F4F4F6', muted='#A1A1AA', rule='#2A2A33', blue='#7CA9FF', blueTint='#14213D', blueStrong='#A9C5FF', orange='#C2410C', onBlue='#000000', mapBg='#0B0B0F'),
    theme('contraste', 'Contraste élevé', 'Noir sur blanc, bordures nettes, lisibilité maximale.', False,
          paper='#FFFFFF', surface='#FFFFFF', ink='#000000', muted='#333333', rule='#000000', blue='#0033CC', blueTint='#E6ECFF', blueStrong='#002299', orange='#A93A00', danger='#B00020', success='#006B2E', walk='#595959', mapBg='#F2F2F2'),
]
LINES = ['#2563EB', '#C2410C', '#0E7490', '#7E22CE']   # couleurs de lignes : identiques dans tous les thèmes

def lum(h):
    h = h.lstrip('#'); c = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    c = [x / 12.92 if x <= .03928 else ((x + .055) / 1.055) ** 2.4 for x in c]
    return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]
def ratio(a, b):
    x, y = sorted((lum(a), lum(b)), reverse=True); return (x + .05) / (y + .05)

def checks(t):
    return [
        ('texte / fond', t['ink'], t['paper'], 7), ('texte / carte', t['ink'], t['surface'], 7),
        ('texte secondaire / fond', t['muted'], t['paper'], 4.5), ('texte secondaire / carte', t['muted'], t['surface'], 4.5),
        ('lien / fond', t['blueStrong'], t['paper'], 4.5), ('lien / carte', t['blueStrong'], t['surface'], 4.5),
        ('lien / teinte', t['blueStrong'], t['blueTint'], 4.5), ('texte / teinte', t['ink'], t['blueTint'], 4.5),
        ('couleur principale (graphique) / carte', t['blue'], t['surface'], 3), ('couleur principale (graphique) / fond', t['blue'], t['paper'], 3),
        ('texte sur couleur principale', t['onBlue'], t['blue'], 4.5),
        ('bouton : blanc / couleur d\'action', '#FFFFFF', t['orange'], 4.5), ('couleur d\'action (graphique) / fond', t['orange'], t['paper'], 3),
        ('erreur / fond', t['danger'], t['paper'], 4.5), ('erreur / carte', t['danger'], t['surface'], 4.5),
        ('texte sur erreur', t['onDanger'], t['danger'], 4.5), ('texte sur succès', t['onSuccess'], t['success'], 4.5),
    ]

bad = 0
print(f"{'thème':<16}{'pire contraste':>16}   détail")
for t in THEMES:
    res = [(ratio(f, b), m, n) for n, f, b, m in checks(t)]
    worst = min(res, key=lambda r: r[0] / r[1])
    fails = [r for r in res if r[0] < r[1]]
    print(f"{t['name']:<16}{worst[0]:>14.2f}:1   {worst[2]} (min {worst[1]})" + ('   << ÉCHEC' if fails else ''))
    for r in fails:
        bad += 1; print(f"    ECHEC {r[2]} : {r[0]:.2f} < {r[1]}")
for i, c in enumerate(LINES, 1):
    r = ratio('#FFFFFF', c)
    if r < 4.5: bad += 1; print(f'ECHEC ligne {i} : blanc / {c} = {r:.2f}')
if bad:
    sys.exit(f'{bad} contraste(s) insuffisant(s)')

def css_vars(t):
    m = [('ink', 'ink'), ('ink-muted', 'muted'), ('paper', 'paper'), ('surface', 'surface'), ('rule', 'rule'), ('blue', 'blue'), ('blue-tint', 'blueTint'), ('blue-strong', 'blueStrong'),
         ('orange', 'orange'), ('danger', 'danger'), ('success', 'success'), ('line-walk', 'walk'), ('on-blue', 'onBlue'), ('on-danger', 'onDanger'), ('on-success', 'onSuccess'),
         ('map-bg', 'mapBg'), ('map-filter', 'mapFilter'), ('focus', 'ink')]
    return '\n'.join(f'  --{c}: {t[k]};' for c, k in m) + f"\n  color-scheme: {'dark' if t['dark'] else 'light'};"

out = ['/* GÉNÉRÉ par tools/build_themes.py : ne pas modifier à la main. */']
for t in THEMES:
    out.append(f'/* {t["name"]} — {t["blurb"]} */\n:root[data-theme="{t["id"]}"] {{\n{css_vars(t)}\n}}')
out.append('''
/* Contraste élevé : bordures plus marquées */
:root[data-theme="contraste"] .btn--ghost, :root[data-theme="contraste"] .icon-btn, :root[data-theme="contraste"] .chip { border: 2px solid #000; box-shadow: none; }
:root[data-theme="contraste"] .card, :root[data-theme="contraste"] .field input { border-width: 2px; }''')
open(os.path.join(ROOT, 'css', 'themes.css'), 'w', encoding='utf-8').write('\n'.join(out) + '\n')

catalog = [dict(id=t['id'], name=t['name'], blurb=t['blurb'], dark=t['dark'], paper=t['paper'], surface=t['surface'], ink=t['ink'], primary=t['blue'], accent=t['orange']) for t in THEMES]
open(os.path.join(ROOT, 'js', 'themes-data.js'), 'w', encoding='utf-8').write(
    '// GÉNÉRÉ par tools/build_themes.py : ne pas modifier à la main.\nexport const THEMES = ' + json.dumps(catalog, ensure_ascii=False, indent=2) + ';\n')
ids = json.dumps([t['id'] for t in THEMES])
open(os.path.join(ROOT, 'js', 'theme-init.js'), 'w', encoding='utf-8').write('''// GÉNÉRÉ par tools/build_themes.py. Script classique chargé dans le <head> : applique le thème avant l'affichage (pas de flash).
(function () {
  var KEY = 'tanabus.theme', IDS = %s, root = document.documentElement;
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
''' % ids)
print('\nFichiers écrits : themes.css, themes-data.js, theme-init.js')

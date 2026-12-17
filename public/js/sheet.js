// Panneau du bas déplaçable (mobile) : 3 hauteurs (réduit, moyen, grand), glisser ou toucher la poignée.
export function initSheet(sheet, handle) {
  const H = () => window.innerHeight;
  const sizes = () => ({ peek: 150, half: Math.round(H() * 0.44), full: Math.round(H() * 0.78) });
  let state = 'half';
  const apply = (s) => { state = s; sheet.style.setProperty('--sheet-h', sizes()[s] + 'px'); document.dispatchEvent(new CustomEvent('sheet:resize')); };
  const order = ['half', 'full', 'peek'];
  handle.addEventListener('click', () => apply(order[(order.indexOf(state) + 1) % order.length]));
  let startY = 0, startH = 0, moved = false;
  handle.addEventListener('pointerdown', (e) => { startY = e.clientY; startH = sheet.offsetHeight; moved = false; handle.setPointerCapture(e.pointerId); sheet.classList.add('sheet--dragging'); });
  handle.addEventListener('pointermove', (e) => {
    if (!handle.hasPointerCapture(e.pointerId)) return;
    const dy = startY - e.clientY; if (Math.abs(dy) > 4) moved = true;
    sheet.style.setProperty('--sheet-h', Math.max(110, Math.min(H() - 140, startH + dy)) + 'px');
  });
  handle.addEventListener('pointerup', (e) => {
    sheet.classList.remove('sheet--dragging');
    if (!moved) return;
    e.preventDefault();
    const h = sheet.offsetHeight, s = sizes();
    apply(Object.keys(s).sort((a, b) => Math.abs(s[a] - h) - Math.abs(s[b] - h))[0]);
    handle.addEventListener('click', (ev) => ev.stopImmediatePropagation(), { once: true, capture: true });
  });
  window.addEventListener('resize', () => apply(state));
  apply(state);
  return { set: apply, get: () => state };
}

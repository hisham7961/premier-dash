/** The fitting room by itself, for whoever makes it: `look/wardrobe.html?cast=w06&cloth=navy&accent=sand&light=dark`. Never part of the product. */
import { openWardrobe } from '../wardrobe.js';

const asked = new URLSearchParams(location.search);
let clock = 0;
let wanted = null;
window.requestAnimationFrame = (fn) => { wanted = fn; return 1; };
window.cancelAnimationFrame = () => { wanted = null; };
performance.now = () => clock;
/** Time goes on when it is told to, the same on every machine. */
window.tick = (ms = 33) => { clock += ms; const fn = wanted; wanted = null; fn?.(clock); };
const canvas = document.getElementById('one');
const get = canvas.getContext.bind(canvas);
canvas.getContext = (kind, how) => get(kind, { ...how, preserveDrawingBuffer: true });
window.office = { stage: null };
window.pump = setInterval(() => window.tick(16), 60);
window.wardrobe = openWardrobe(canvas, {
    look: { cast: asked.get('cast') ?? 'm01', ...(asked.get('cloth') ? { cloth: asked.get('cloth') } : {}), ...(asked.get('accent') ? { accent: asked.get('accent') } : {}) },
    being: asked.get('being') ?? 'ai', light: asked.get('light') ?? 'light', motion: asked.get('motion') ?? 'full', view: asked.get('view') ?? 'whole',
    onReady() { window.isReady = true; }, onTrouble(what) { window.trouble = what; },
});

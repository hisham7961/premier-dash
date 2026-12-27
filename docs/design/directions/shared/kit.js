/* What the three directions share and none of them designs: language, theme, figures as text, icons, and what the frame around them says. */
(() => {
  const root = document.documentElement, heard = new Set();
  const [lang, theme, page] = location.hash.slice(1).split('-');
  const state = { lang: lang === 'en' ? 'en' : 'ar', theme: theme === 'dark' ? 'dark' : theme === 'light' ? 'light' : (window.PD_THEME || 'light'), page: page || 'home', scope: 'all', period: 'month' };
  const dress = () => { root.lang = state.lang; root.dir = state.lang === 'ar' ? 'rtl' : 'ltr'; root.dataset.theme = state.theme; };
  const say = (what) => heard.forEach((f) => f(state, what));
  /** Change one or more of lang, theme, page, scope, period. Listeners get (state, names changed). */
  const set = (next) => { const what = Object.keys(next).filter((k) => state[k] !== next[k]); if (!what.length) return; Object.assign(state, next); dress(); say(what); if (what.includes('page')) parent.postMessage({ pd: 'page', page: state.page }, '*'); };
  addEventListener('message', (e) => { if (e.source === parent && e.data?.pd === 'set') { const { lang: l, theme: t, page: p } = e.data; set({ ...(l && { lang: l }), ...(t && { theme: t }), ...(p && { page: p }) }); } });
  dress();

  const still = matchMedia('(prefers-reduced-motion: reduce)');
  const t = (x) => (x && typeof x === 'object' ? x[state.lang] : x);
  const esc = (x) => String(x).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const made = {}; // one formatter for each number of places, kept: making one costs more than using it
  const digits = (n, d) => (made[d] ??= new Intl.NumberFormat('en-US', { minimumFractionDigits: d, maximumFractionDigits: d })).format(Math.abs(n));
  const sign = (n) => (n < 0 ? '−' : '');
  /** A figure is a run of its own: digits read left to right in both languages, and the minus stays before them. */
  const run = (text, cls = '') => `<bdi dir="ltr" class="n ${cls}">${text}</bdi>`;
  const missing = () => t({ ar: 'غير متاح', en: 'Not available' });
  const places = { KWD: 3, BHD: 3, AED: 2 };
  const fmt = {
    run, missing,
    /** In full, with its currency: 1,744,917.226 KWD */
    money: (n, c = PD.currency, bare = false) => (n === null || n === undefined ? `<span class="na">${missing()}</span>` : run(`${sign(n)}${digits(n, places[c] ?? 2)}${bare ? '' : ` <span class="cur">${c}</span>`}`)),
    /** Short, for tight places: 1.74M KWD */
    short: (n, c = PD.currency, bare = false) => { if (n === null || n === undefined) return `<span class="na">${missing()}</span>`; const a = Math.abs(n), [d, u] = a >= 1e6 ? [1e6, 'M'] : a >= 1e3 ? [1e3, 'K'] : [1, '']; return run(`${sign(n)}${digits(n / d, a >= 1e6 ? 2 : a >= 1e5 ? 0 : a >= 1e3 ? 1 : 0)}${u}${bare ? '' : ` <span class="cur">${c}</span>`}`); },
    plain: (n) => { const a = Math.abs(n), [d, u] = a >= 1e6 ? [1e6, 'M'] : a >= 1e3 ? [1e3, 'K'] : [1, '']; return `${sign(n)}${digits(n / d, a >= 1e6 ? 1 : 0)}${u}`; }, // for the axis of a chart
    count: (n) => run(n.toLocaleString('en-US')),
    share: (n, d = 1) => (n === null || n === undefined ? `<span class="na">${missing()}</span>` : run(`${sign(n)}${digits(n * 100, d)}%`)),
    /** A change carries a shape, a sign and a colour. `good` says whether up is good. */
    change: (n, good = 1) => (n === null || n === undefined ? `<span class="na">${missing()}</span>` : `<span class="ch ${n === 0 ? '' : n * good > 0 ? 'up' : 'down'}">${run(`${n > 0 ? '▲ +' : n < 0 ? '▼ −' : ''}${digits(n * 100, 1)}%`)}</span>`),
    day: (d, o = { day: 'numeric', month: 'long' }) => new Intl.DateTimeFormat(state.lang === 'ar' ? 'ar-KW-u-nu-latn-ca-gregory' : 'en-GB', { timeZone: 'UTC', ...o }).format(d),
    month: (d, o = { month: 'short' }) => new Intl.DateTimeFormat(state.lang === 'ar' ? 'ar-KW-u-nu-latn-ca-gregory' : 'en-GB', { timeZone: 'UTC', ...o }).format(d),
  };
  /** An icon of Lucide by its name; `mirror` for those that point along the reading direction. */
  const icon = (name, o = {}) => `<svg class="i${o.mirror ? ' mirror' : ''}" viewBox="0 0 24 24" width="${o.size || 20}" height="${o.size || 20}" fill="none" stroke="currentColor" stroke-width="${o.stroke || 1.75}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${window.PD_ICONS[name] || (console.error('no icon', name), '')}</svg>`;

  /** From the figure that stood there to the new one, never from zero, in 240 ms or less; the true text stands at once for whoever reads it aloud. */
  const roll = (el, to, write, ms = 240) => {
    const from = el._at; el._at = to; cancelAnimationFrame(el._f);
    if (from === undefined || from === null || to === null || from === to || still.matches) { el.innerHTML = write(to); el.removeAttribute('aria-label'); return; }
    const start = performance.now(), end = document.createElement('i'); end.innerHTML = write(to); el.setAttribute('aria-label', end.textContent);
    const step = (now) => { const p = Math.min(1, (now - start) / ms), e = 1 - (1 - p) ** 3; el.innerHTML = write(p === 1 ? to : from + (to - from) * e); if (p < 1) el._f = requestAnimationFrame(step); };
    el._f = requestAnimationFrame(step);
  };
  /** Colours of the direction, read from its own tokens, for what draws on a canvas. */
  const css = (name) => getComputedStyle(root).getPropertyValue(name).trim();
  window.kit = { state, set, on: (f) => { heard.add(f); }, t, esc, fmt, icon, roll, css, still: () => still.matches, buzz: (ms = 8) => { try { navigator.vibrate?.(ms); } catch { /* a machine without it */ } } };
})();

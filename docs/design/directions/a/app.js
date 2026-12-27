/* The Ledger: what its web and its phone share. Words worked out from the books, figures, drawings, decisions, and the few movements. */
(() => {
  const { PD, kit } = window, { t, fmt, icon, esc, state } = kit, rtl = () => state.lang === 'ar';
  const L = (ar, en) => (rtl() ? ar : en), sum = (l, f) => l.reduce((a, x) => a + f(x), 0);
  const EASE = 'cubic-bezier(.2,.7,.2,1)';
  const A = window.A = { L, EASE, ui: { open: {}, cust: undefined, filter: 'all', q: '', sort: 'days', down: true, days: 90, agent: null, step: null }, decided: new Map(), source: { state: 'failed', at: null, tries: 0 } };

  /* ---------- figures ---------- */
  const KWD = PD.currency, places = { KWD: 3, BHD: 3, AED: 2 };
  const parts = (n, c) => { const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: places[c], maximumFractionDigits: places[c] }), at = s.indexOf('.'); return [(n < 0 ? '−' : '') + s.slice(0, at), s.slice(at)]; };
  const W = {
    money: (n) => fmt.money(n), bare: (n) => fmt.money(n, KWD, true), short: (n) => fmt.short(n), share: (n) => fmt.share(n), count: (n) => fmt.count(Math.round(n)),
    /** The lead of a page: the whole part large, the fraction and the currency small. */
    big: (n) => { if (n === null) return `<span class="na">${fmt.missing()}</span>`; const [a, b] = parts(n, KWD); return fmt.run(`${a}<span class="fr">${b}</span> <span class="cur">${KWD}</span>`); },
  };
  /** A cell of a column of money: the points stand on one line whatever the currency, because short fractions are filled up invisibly. */
  const cell = (n, c = KWD, code = false) => { if (n === null || n === undefined) return `<span class="na">${fmt.missing()}</span>`; const [a, b] = parts(n, c); return fmt.run(`${a}${b}${places[c] < 3 ? '<span class="pad">0</span>' : ''}${code ? ` <span class="cur">${c}</span>` : ''}`); };
  /** A figure that goes from its old value to its new one. */
  const fig = (key, v, w = 'money') => `<span class="fig" data-fig="${key}" data-v="${v ?? ''}" data-w="${w}">${W[w](v)}</span>`;
  const seen = new Map(), geo = new Map(), rects = new Map();
  const settle = (host) => {
    host.querySelectorAll('[data-fig]').forEach((el) => { const k = el.dataset.fig, v = el.dataset.v === '' ? null : +el.dataset.v, was = seen.get(k); seen.set(k, v); if (was !== undefined && was !== null && v !== null && was !== v) { el._at = was; kit.roll(el, v, W[el.dataset.w]); } });
    host.querySelectorAll('[data-geo]').forEach((el) => { const k = el.dataset.geo, to = el.style.transform, was = geo.get(k); geo.set(k, to); if (was && was !== to && !kit.still()) el.animate([{ transform: was }, { transform: to }], { duration: 240, easing: EASE }); });
  };
  const settleRects = (el, move) => el.querySelectorAll('[data-r]').forEach((r) => {
    const g = (a) => +r.getAttribute(a), k = r.dataset.r, b = { x: g('x'), y: g('y'), w: g('width'), h: g('height') }, a = rects.get(k); rects.set(k, b);
    if (move && a && !kit.still() && (a.h !== b.h || a.y !== b.y)) r.animate([{ transform: `translate(${a.x - b.x}px,${a.y - b.y}px) scale(1,${b.h ? a.h / b.h : 1})` }, { transform: 'none' }], { duration: 240, easing: EASE });
  });

  /* ---------- what the books say, in words ---------- */
  const per = () => PD.periods.find((p) => p.id === state.period), name = (id) => (id === 'all' ? L('المجموعة', 'the group') : t(PD.company(id).short));
  const words = ['صفر', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة'], words2 = ['No', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten'];
  const N = (n) => (rtl() ? words : words2)[n] ?? String(n), pct = (x, d = 0) => fmt.run(`${Math.abs(x * 100).toFixed(d)}%`);
  const and = (l) => (rtl() ? l.join(' و') : l.length > 1 ? `${l.slice(0, -1).join(', ')} and ${l.at(-1)}` : l[0] ?? '');
  /** Like beside like: a company whose costs have not arrived is left out of both sides. Null where nothing complete is left. */
  A.like = (scope = state.scope, period = state.period) => {
    const f = PD.figures(scope, period), ids = scope === 'all' ? PD.companies.map((c) => c.id) : [scope], out = ids.filter((id) => f.now.missing.includes(id)), all = ids.filter((id) => !out.includes(id)).map((id) => PD.figures(id, period));
    if (!all.length) return { out, get: () => null, change: () => null };
    const pick = (x, k) => (k in x.spent ? x.spent[k] : x[k]), get = (side, k) => sum(all, (x) => pick(x[side], k));
    return { out, get, change: (k) => { const b = get('before', k), n = get('now', k); return b > 0 && n >= 0 ? n / b - 1 : null; } };
  };
  /** The name of the period inside a line, and what the profit of a period lacks. */
  A.pn = () => { const n = t(per().name); return rtl() || state.period === 'month' ? n : n[0].toLowerCase() + n.slice(1); };
  A.lack = (scope = state.scope) => { const f = PD.figures(scope, state.period).now; if (!f.missing.length || f.net === null) return ''; const d = and(f.missing.map(name)); return state.period === 'month' ? L(`بلا ${d}`, `without ${d}`) : scope === 'all' ? L(`بلا ديسمبر في ${d}`, `without December at ${d}`) : L('بلا ديسمبر', 'without December'); };
  const against = () => L(`عن ${t(per().before)}`, `on ${t(per().before)}`);
  const without = (out) => (out.length ? L(`بلا ${and(out.map(name))} في الفترتين`, `without ${and(out.map(name))} on both sides`) : '');
  const say = A.say = {
    home() {
      const f = PD.figures(state.scope, state.period), c = f.change('revenue'), p = f.now.revenue / f.now.plan - 1, up = c > 0, over = p >= 0;
      return L(`إيرادات ${name(state.scope)} ${up ? 'أعلى' : 'أدنى'} من ${t(per().before)}، ${up === over ? 'وهي' : 'لكنها'} ${over ? 'فوق' : 'دون'} الخطة بنسبة ${pct(p)}`,
        `Revenue of ${name(state.scope)} is ${up ? 'above' : 'below'} ${t(per().before)}, ${up === over ? 'and' : 'but'} ${pct(p)} ${over ? 'over' : 'short of'} plan`);
    },
    finance() {
      const f = PD.figures(state.scope, state.period).now, w = name(state.scope); if (f.net === null) return L(`ربح ${w} في ${t(per().name)} لا يُعرف بعد: تكاليفها لم تصل`, `The profit of ${w} for ${t(per().name)} is not known yet: its costs have not arrived`);
      const r = (x) => fmt.run((x * 100).toFixed(1));
      return f.net >= 0 ? L(`بقي ${r(f.margin)} من كل 100 دينار إيراد، وأخذت تكلفة المبيعات ${r(f.cost / f.knownRevenue)}`, `Of every 100 dinars of revenue ${r(f.margin)} were left; the cost of sales took ${r(f.cost / f.knownRevenue)}`)
        : L(`أنفقت ${w} ${r(1 - f.margin)} مقابل كل 100 دينار دخلت`, `${w} spent ${r(1 - f.margin)} for every 100 dinars it earned`);
    },
    asks(n, first) { if (!n) return L('لا شيء ينتظرك', 'Nothing waits for you'); const d = first ? L(`، أولها ${t(first.due)}`, `, the first ${t(first.due).toLowerCase()}`) : ''; return n === 1 ? L('أمر واحد ينتظرك', 'One matter waits for you') : n === 2 ? L(`أمران ينتظرانك${d}`, `Two matters wait for you${d}`) : L(`${N(n)} أمور تنتظرك${d}`, `${N(n)} matters wait for you${d}`); },
    companies() { const r = PD.companies.map((c) => [c.id, PD.figures(c.id, state.period).now]), over = r.filter(([, x]) => x.revenue >= x.plan).map(([id]) => name(id)), under = r.filter(([, x]) => x.revenue < x.plan).map(([id]) => name(id)); return !under.length ? L('الشركات الأربع فوق خطتها', 'All four companies are over plan') : !over.length ? L('الشركات الأربع دون خطتها', 'All four companies are short of plan') : L(`${and(over)} فوق الخطة، و${and(under)} دونها`, `${and(over)} over plan, ${and(under)} short of it`); },
    cash() { const l = PD.cashAhead(state.scope), low = l.reduce((a, x) => (x.low < a.low ? x : a)), now = PD.cashOf(state.scope).at(-1).balance; return L(`في أضعف التوقع يبقى ${fmt.short(low.low)} في ${fmt.day(low.day)}، والرصيد اليوم ${fmt.short(now)}`, `At the weakest of the forecast ${fmt.short(low.low)} is left on ${fmt.day(low.day)}; today there is ${fmt.short(now)}`); },
    flow() { const l = PD.cashOf(state.scope).slice(-30), d = sum(l, (x) => x.in) + sum(l, (x) => x.out); return L(`دخل في 30 يومًا ${d > 0 ? 'أكثر' : 'أقل'} مما خرج`, `${d > 0 ? 'More' : 'Less'} came in than went out in 30 days`); },
    gap(plans) { const w = plans.reduce((a, x) => (x.v - x.p < a.v - a.p ? x : a)), g = fmt.short(w.p - w.v); return w.v < w.p ? L(`${w.n} أبعد ما يكون عن الخطة: ينقص${state.scope === 'all' ? 'ها' : 'ه'} ${g}`, `${w.n} is furthest from plan: ${g} short`) : L('لا أحد دون الخطة', 'Nobody is short of plan'); },
    best(last) { const b = PD.course(state.scope).slice(-last).filter((r) => r.net !== null).reduce((a, r) => (r.net > a.net ? r : a)), m = fmt.month(b.month, { month: 'long', year: 'numeric' }); return b.net > 0 ? L(`أعلى ربح في ${last} شهرًا: ${fmt.short(b.net)} في ${m}`, `The best profit in ${last} months: ${fmt.short(b.net)} in ${m}`) : L(`لا ربح في ${last} شهرًا`, `No profit in ${last} months`); },
    late(list) { const l = [...list].sort((a, b) => b.late - a.late), all = sum(l, (c) => c.late); let k = 0, s = 0; while (k < l.length && s < all * 0.6) s += l[k++].late; if (!all) return L('لا مبلغ متأخر', 'Nothing is late'); if (k === l.length) return L('المتأخر موزع على العملاء كلهم', 'What is late is spread over all customers'); return k === 1 ? L(`عميل واحد يحمل ${pct(s / all)} من المتأخر`, `One customer holds ${pct(s / all)} of what is late`) : k === 2 ? L(`عميلان يحملان ${pct(s / all)} من المتأخر`, `Two customers hold ${pct(s / all)} of what is late`) : L(`${N(k)} عملاء من ${fmt.count(l.length)} يحملون ${pct(s / all)} من المتأخر`, `${N(k)} customers of ${fmt.count(l.length)} hold ${pct(s / all)} of what is late`); },
    agents() { const by = (s) => PD.agents.filter((a) => a.state === s).map((a) => t(a.name)), w = by('working').length, y = by('waiting'), s = by('stuck'); return L(`${N(w)} وكلاء يعملون، و${and(y)} ينتظرك، و${and(s)} متوقف`, `${N(w)} agents are working, ${and(y)} waits for you, ${and(s)} has stopped`); },
  };
  A.asks = () => PD.asks.filter((a) => !A.decided.has(a.id) && (state.scope === 'all' || !a.company || a.company === state.scope));
  A.customers = () => PD.customers.filter((c) => state.scope === 'all' || c.company === state.scope);
  /** A change with its shape and sign; it takes colour only from three per cent on, so that what is usual stays quiet. */
  A.chg = (n, good = 1) => (n === null || n === undefined || Math.abs(n) >= 0.03 ? fmt.change(n, good) : `<span class="calm">${fmt.change(n, good)}</span>`);
  /** A cost is worth a colour only when it ran ahead of the revenue it serves, or fell behind it, by three points. */
  A.costChg = (n, rev) => (n === null || n === undefined || rev === null ? fmt.change(n, -1) : Math.abs(n - rev) < 0.03 ? `<span class="calm">${fmt.change(n, -1)}</span>` : `<span class="${n > rev ? 'more' : 'less'}">${fmt.change(n, -1)}</span>`);
  A.long = (n) => (n !== null && Math.abs(n) >= 1e6 ? ' long' : '') + (n !== null && Math.abs(n) >= 1e7 ? ' longer' : '');
  A.c = () => L('، ', ', ');
  Object.assign(A, { W, cell, fig, settle, settleRects, per, name, N, pct, and, against, without, sum, KWD, own: (n, c) => cell(n === null ? null : n / c.rate, c.currency, true) });

  /* ---------- marks: a state is a word and a shape ---------- */
  const shape = { working: '<circle cx="5" cy="5" r="3.6" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="5" cy="5" r="1.4" fill="currentColor"/>', waiting: '<path d="M5 1 9 5 5 9 1 5Z" fill="currentColor"/>', stuck: '<rect x="1.2" y="1.2" width="7.6" height="7.6" fill="currentColor"/>', free: '<path d="M1 5h8" stroke="currentColor" stroke-width="1.8"/>', late: '<rect x="1.2" y="1.2" width="7.6" height="7.6" fill="currentColor"/>', watch: '<path d="M5 1 9 8.6H1Z" fill="none" stroke="currentColor" stroke-width="1.5"/>', fine: '' };
  const mark = (k) => (shape[k] ? `<svg class="mk" viewBox="0 0 10 10" width="10" height="10" aria-hidden="true">${shape[k]}</svg>` : '');
  const custState = { late: { ar: 'متأخر', en: 'Late' }, watch: { ar: 'يُراقَب', en: 'Watched' }, fine: { ar: 'منتظم', en: 'Regular' } };
  A.st = (k) => `<span class="st st-${k}">${mark(k)}${t(PD.agentStates[k] || custState[k])}</span>`; A.custState = custState; A.mark = mark;

  /* ---------- small drawings in HTML ---------- */
  /** One ruled bar: what is not due is open, then each step darker and denser. */
  A.aging = (values, key, o = {}) => { const all = sum(values, (x) => x) || 1; let at = 0; return `<span class="ag" aria-hidden="true">${values.map((v, i) => { const w = v / all, h = `<i class="ag${i}" data-geo="${key}-${i}" style="transform:translateX(${(at * 100).toFixed(3)}%) scaleX(${w.toFixed(5)})"></i>`; at += w; return h; }).join('')}</span>${o.bare ? '' : `<span class="sr">${PD.agingOf('all').map((x, i) => `${t(x.name)}: ${fmt.short(values[i])}`).join(A.c())}</span>`}`; };
  /** Plan and actual on one rail: the actual is the bar, the plan is the stroke across it. */
  A.bullet = (v, plan, max, key) => `<span class="bu" aria-hidden="true"><i class="bu-v${v < plan ? ' under' : ''}" data-geo="${key}-v" style="transform:scaleX(${(v / max).toFixed(5)})"></i><b data-geo="${key}-p" style="transform:translateX(${((plan / max) * 100).toFixed(3)}%)"></b></span>`;
  /** Each stroke is one piece of work; those not done yet are short. */
  A.tally = (a, w = 132) => { const s = Math.min(6, w / a.of), d = (from, to, y) => Array.from({ length: to - from }, (_, i) => `M${((from + i + 0.5) * s).toFixed(1)} ${y}V14`).join(''); return `<svg class="ty" viewBox="0 0 ${w} 15" width="${w}" height="15" aria-hidden="true"><path d="${d(0, a.done, 1)}"/><path class="rest" d="${d(a.done, a.of, 9)}"/></svg>`; };
  A.srTable = (cap, head, rows) => `<div class="sr"><table><caption>${cap}</caption><thead><tr>${head.map((h) => `<th scope="col">${h}</th>`).join('')}</tr></thead><tbody>${rows.map((r) => `<tr>${r.map((c, i) => (i ? `<td>${c}</td>` : `<th scope="row">${c}</th>`)).join('')}</tr>`).join('')}</tbody></table></div>`;

  /* ---------- drawings in SVG: time runs from left to right in both languages ---------- */
  const cxs = new Map();
  A.cx = (id, h, draw, cls = '') => { cxs.set(id, draw); return `<div class="cx ${cls}" data-cx="${id}" style="height:${h}px"></div>`; };
  A.drawAll = (host, move = false) => host.querySelectorAll('[data-cx]').forEach((el) => { if (el.clientWidth) cxs.get(el.dataset.cx)?.(el, move); });
  /** Text placed by its left, middle or right edge as seen, in whichever language. */
  const tx = (x, y, s, a = 'l', cls = '') => `<text x="${x.toFixed(1)}" y="${y.toFixed(1)}" class="${cls}" direction="${rtl() ? 'rtl' : 'ltr'}" text-anchor="${a === 'm' ? 'middle' : (a === 'l') === rtl() ? 'end' : 'start'}">${s}</text>`;
  const num = (x, y, s, a = 'l', cls = '') => `<text x="${x.toFixed(1)}" y="${y.toFixed(1)}" class="${cls}" direction="ltr" text-anchor="${a === 'm' ? 'middle' : a === 'l' ? 'start' : 'end'}">${s}</text>`;
  A.tx = tx; A.num = num;
  const ticks = (lo, hi, n = 3) => { const raw = (hi - lo) / n, p = 10 ** Math.floor(Math.log10(raw)), st = [1, 2, 2.5, 5, 10].map((m) => m * p).find((s) => s >= raw); const l = []; for (let v = Math.ceil(lo / st) * st; v <= hi + 1e-6; v += st) l.push(Math.abs(v) < 1e-9 ? 0 : v); return l; };
  const hatch = (id, cls, gap = 5) => `<pattern id="${id}" width="${gap}" height="${gap}" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><path d="M0 0V${gap}" class="${cls}"/></pattern>`;
  /** A hair line that follows the pointer, a finger or the arrow keys, and says what stands there; Enter or a click opens the records under it. */
  const probe = (el, { n, at, top = 0, bottom, html, plain, open, label, start = n - 1, outside }) => {
    const svg = el.querySelector('svg'), ns = 'http://www.w3.org/2000/svg', line = document.createElementNS(ns, 'path'), box = document.createElement('div'), live = document.createElement('span');
    line.setAttribute('class', 'pr-l'); svg.append(line); box.className = 'pr-b'; live.className = 'sr'; live.setAttribute('aria-live', 'polite'); el.append(live); if (!outside) el.append(box);
    let i = -1, down = null;
    const show = (k) => {
      if (k === i) return; i = k; el.classList.toggle('on', k >= 0); if (outside) outside(k); if (k < 0) return;
      const x = Math.round(at(k)) + 0.5; line.setAttribute('d', `M${x} ${top}V${typeof bottom === 'function' ? bottom(k) : bottom}`);
      if (!outside) { box.innerHTML = html(k); const w = box.offsetWidth, W2 = el.clientWidth; box.style.transform = `translate(${Math.round(x + 10 + w > W2 ? Math.max(0, x - w - 10) : x + 10)}px,${top}px)`; }
    };
    const near = (e) => { const x = e.clientX - svg.getBoundingClientRect().left; let b = 0, d = 1e9; for (let k = 0; k < n; k++) { const q = Math.abs(at(k) - x); if (q < d) { d = q; b = k; } } return b; };
    el.tabIndex = 0; el.setAttribute('role', 'group'); el.setAttribute('aria-label', `${label}. ${L('الأسهم للتنقل، وEnter لفتح السجلات', 'Arrows to move, Enter to open the records')}`);
    el.onpointerdown = (e) => { down = { x: e.clientX, y: e.clientY }; show(near(e)); };
    el.onpointermove = (e) => { if (e.pointerType === 'mouse' || down) show(near(e)); };
    el.onpointerleave = (e) => { down = null; if (e.pointerType === 'mouse' && document.activeElement !== el) show(-1); };
    el.onpointercancel = () => { down = null; };
    el.onclick = (e) => { const still = !down || Math.abs(e.clientX - down.x) < 8; down = null; if (still && open && i >= 0) open(i); };
    el.onblur = () => show(-1);
    el.onkeydown = (e) => { const d = { ArrowLeft: -1, ArrowRight: 1, PageUp: -7, PageDown: 7 }[e.key]; if (d) { e.preventDefault(); show(Math.max(0, Math.min(n - 1, (i < 0 ? start : i + d)))); live.textContent = plain(i); } else if (e.key === 'Enter' && open && i >= 0) { e.preventDefault(); open(i); } };
    return show;
  };
  A.probe = probe;

  const monthName = (m) => fmt.month(m, { month: 'long', year: 'numeric' });
  /** Months as columns. The chosen period is solid, the one it is compared with darker than the rest, the plan a stroke, an incomplete month hatched. */
  A.course = (o) => (el, move) => {
    const all = PD.course(o.scope).slice(-(o.last || 24)), n = PD.periods.find((p) => p.id === o.period).months, v = (r) => r[o.of], pd = el.closest('.full') ? 14 : 0, W1 = el.clientWidth, H = el.clientHeight, gx = o.tiny ? 0 : 34 + pd, b = o.tiny ? 0 : 22, tp = o.plan && !o.tiny ? 20 : 8;
    const vals = all.flatMap((r) => [v(r) ?? 0, o.plan ? r.plan : 0]), hi = o.max ?? Math.max(...vals, 0), lo = Math.min(...vals, 0), y = (x) => tp + (1 - (x - lo) / (hi - lo)) * (H - b - tp), step = (W1 - gx - pd) / all.length, w = Math.max(3, Math.round(step * (o.tiny ? 0.54 : 0.44))), x = (i) => gx + step * (i + 0.5), id = `h-${o.key}`, len = all.length;
    const cls = (i) => (i >= len - n ? 'c-now' : i >= len - 2 * n ? 'c-was' : 'c-old');
    const grid = o.tiny ? '' : ticks(lo, hi, 4).map((k) => `<path class="${k ? 'gr' : 'gr0'}" d="M0 ${Math.round(y(k)) + 0.5}H${W1}"/>${num(pd, y(k) - 4, fmt.plain(k), 'l', 'ax')}`).join('');
    const bars = all.map((r, i) => { const q = v(r), bx = Math.round(x(i) - w / 2); if (q === null) return `<path class="gap" d="M${bx} ${Math.round(y(0)) - 7}h${w}v7h${-w}z"/>`; const y0 = y(Math.max(q, 0)), y1 = y(Math.min(q, 0)), part = r.partial && o.of !== 'revenue'; return `<rect data-r="${o.key}-${i}" class="${cls(i)}${q < 0 ? ' neg' : ''}" ${part ? `style="fill:url(#${id})"` : ''} x="${bx}" y="${y0.toFixed(1)}" width="${w}" height="${Math.max(1, y1 - y0).toFixed(1)}"/>`; }).join('');
    const plans = o.plan ? `<path class="pl" d="${all.map((r, i) => `M${(x(i) - step * 0.42).toFixed(1)} ${Math.round(y(r.plan)) + 0.5}h${(step * 0.84).toFixed(1)}`).join('')}"/>` : '';
    const every = o.every || 3, names = o.tiny ? '' : all.map((r, i) => ((i % every) ? '' : tx(x(i) - w / 2, H - 5, `${fmt.month(r.month)}${r.month.getUTCMonth() ? '' : ` ${r.month.getUTCFullYear()}`}`, 'l', 'ax'))).join('');
    const free = all.findLastIndex((r) => r.plan > v(r)), tag = o.plan && !o.tiny && free >= 0 ? tx(Math.min(W1 - pd, x(free) + step * 0.42), y(all[free].plan) - 7, L('الخطة', 'Plan'), 'r', 'dl') : '';
    el.innerHTML = `<svg width="${W1}" height="${H}" aria-hidden="true"><defs>${hatch(id, 'hx', 4)}</defs>${grid}${bars}${lo < 0 ? `<path class="gr0" d="M${gx} ${Math.round(y(0)) + 0.5}H${W1}"/>` : ''}${plans}${names}${tag}${o.pin >= 24 - len ? `<path class="pin" d="M${Math.round(x(o.pin - 24 + len))} ${H - b + 2}V${H + 24}"/>` : ''}</svg>${o.sr === false ? '' : A.srTable(o.label, [L('الشهر', 'Month'), o.name, L('الخطة', 'Plan')], all.slice(-12).map((r) => [monthName(r.month), fmt.short(v(r)), fmt.short(r.plan)]))}`;
    settleRects(el, move); if (o.tiny) return;
    probe(el, { n: len, at: x, top: 0, bottom: H - b, label: o.label, outside: o.outside && ((k) => o.outside(k < 0 ? null : all[k], k)), open: o.open && ((k) => o.open(24 - len + k)), plain: (k) => `${monthName(all[k].month)}: ${v(all[k]) === null ? fmt.missing() : `${fmt.plain(v(all[k]))} KWD`}`,
      html: (k) => `<b>${monthName(all[k].month)}</b><span>${o.name} ${fmt.short(v(all[k]))}</span>${o.plan ? `<span>${L('الخطة', 'Plan')} ${fmt.short(all[k].plan)}</span>` : ''}${all[k].partial && o.of !== 'revenue' ? `<span class="quiet">${L('بلا تكاليف دانة', 'without the costs of Dana')}</span>` : ''}` });
  };

  /** Cash: the balance above, what came in and went out by day below, and the weeks ahead as a ruled range on the same scale of time. */
  A.cash = (o) => (el, move) => {
    const past = PD.cashOf(o.scope, o.days), ahead = o.weeks ? PD.cashAhead(o.scope).slice(0, o.weeks) : [], pd = el.closest('.full') ? 14 : 0, W1 = el.clientWidth, H = el.clientHeight, gx = 50 + pd, last = past.at(-1), span = o.days + ahead.length * 7, px = (W1 - gx - 4 - pd) / span, x = (d) => gx + (d + 0.5) * px, id = `h-${o.key}`;
    const mid = Math.round(H * (o.split || 0.56)), xb = H - 20, bal = [...past.map((d) => d.balance), ...ahead.flatMap((d) => [d.low, d.high])], pad = (Math.max(...bal) - Math.min(...bal)) * 0.08, hi = Math.max(...bal) + pad, lo = Math.min(...bal) - pad, y = (v) => 14 + (1 - (v - lo) / (hi - lo)) * (mid - 26);
    const mi = Math.max(...past.map((d) => d.in)), mo = Math.max(...past.map((d) => -d.out)), k = (xb - mid - 12) / (mi + mo), z = Math.round(mid + 6 + mi * k), w = Math.max(1.5, Math.min(12, px * 0.62)), ax = (i) => x(o.days - 1 + (i + 1) * 7), tdy = Math.round(x(o.days - 0.5)) + 0.5;
    const line = past.map((d, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(d.balance).toFixed(1)}`).join(''), cols = (s) => past.map((d, i) => { const v = d[s]; if (!v) return ''; const h = Math.abs(v) * k; return `M${(x(i) - w / 2).toFixed(1)} ${s === 'in' ? (z - h).toFixed(1) : z + 1}h${w.toFixed(1)}v${h.toFixed(1)}h${(-w).toFixed(1)}z`; }).join('');
    const from = `${x(o.days - 1).toFixed(1)} ${y(last.balance).toFixed(1)}`, area = ahead.length ? `M${from}${ahead.map((d, i) => `L${ax(i).toFixed(1)} ${y(d.high).toFixed(1)}`).join('')}${[...ahead].reverse().map((d, i) => `L${ax(ahead.length - 1 - i).toFixed(1)} ${y(d.low).toFixed(1)}`).join('')}Z` : '', midl = ahead.length ? `M${from}${ahead.map((d, i) => `L${ax(i).toFixed(1)} ${y(d.mid).toFixed(1)}`).join('')}` : '';
    const every = o.days > 40 ? (W1 < 500 ? 42 : 14) : (W1 < 500 ? 10 : 5), days = past.map((d, i) => ((o.days - 1 - i) % every || (ahead.length && i === o.days - 1) ? '' : `<path class="gr" d="M${Math.round(x(i)) + 0.5} ${xb}v4"/>${tx(x(i), H - 2, fmt.day(d.day, { day: 'numeric', month: 'short' }), i === 0 ? 'l' : i === o.days - 1 ? 'r' : 'm', 'ax')}`)).join(''), e2 = W1 < 500 ? 6 : 2, weeks = ahead.map((d, i) => ((i + 1) % e2 ? '' : `<path class="gr" d="M${Math.round(ax(i)) + 0.5} ${xb}v4"/>${tx(ax(i), H - 2, fmt.day(d.day, { day: 'numeric', month: 'short' }), i === ahead.length - 1 ? 'r' : 'm', 'ax')}`)).join('');
    const end = ahead.at(-1);
    el.innerHTML = `<svg width="${W1}" height="${H}" aria-hidden="true"><defs>${hatch(id, 'hx', 5)}</defs>
      ${ticks(lo, hi, 3).map((v) => `<path class="gr" d="M0 ${Math.round(y(v)) + 0.5}H${W1}"/>${num(pd, y(v) - 4, fmt.plain(v), 'l', 'ax')}`).join('')}
      ${area ? `<path d="${area}" style="fill:url(#${id})"/><path class="fe" d="${area}"/><path class="fm" d="${midl}"/>` : ''}<path class="ba" d="${line}"/><circle class="bd" cx="${x(o.days - 1).toFixed(1)}" cy="${y(last.balance).toFixed(1)}" r="3.5"/>
      <path class="ci" d="${cols('in')}"/><path class="co" d="${cols('out')}"/><path class="gr0" d="M${gx} ${z + 0.5}H${ahead.length ? tdy : W1}"/>
      ${num(pd, z - 6, fmt.plain(mi), 'l', 'ax')}${num(pd, z + 16, `−${fmt.plain(mo)}`, 'l', 'ax')}
      ${ahead.length ? `<path class="td" d="M${tdy} 0V${xb}"/>${tx(tdy - 6, 11, L('اليوم', 'Today'), 'r', 'dl')}${tx(tdy + 6, 11, L('توقع', 'Forecast'), 'l', 'dl')}${o.only ? tx((tdy + W1 - pd) / 2, (mid + xb) / 2 + 8, W1 < 420 ? L('التوقع للرصيد وحده', 'Balance only') : L('التوقع للرصيد وحده', 'Only the balance is forecast'), 'm', 'ax') : ''}` : ''}
      ${o.labels === false ? '' : `${tx(gx + 2, Math.min(...past.filter((d, i) => x(i) < gx + 60).map((d) => y(d.balance))) - 8, L('الرصيد', 'Balance'), 'l', 'dl')}`}${days}${weeks}${o.pin >= 0 ? `<path class="pin" d="M${Math.round(o.pin < o.days ? x(o.pin) : ax(o.pin - o.days))} ${xb + 2}V${H + 30}"/>` : ''}</svg>
      ${A.srTable(L('الرصيد والداخل والخارج، آخر 14 يومًا', 'Balance, in and out, last 14 days'), [L('اليوم', 'Day'), L('داخل', 'In'), L('خارج', 'Out'), L('الرصيد', 'Balance')], past.slice(-14).map((d) => [fmt.day(d.day), fmt.short(d.in), fmt.short(d.out), fmt.short(d.balance)]))}${end ? A.srTable(L('التوقع بالأسبوع', 'Forecast by week'), [L('الأسبوع', 'Week'), L('الأدنى', 'Low'), L('الأوسط', 'Middle'), L('الأعلى', 'High')], ahead.map((d) => [fmt.day(d.day), fmt.short(d.low), fmt.short(d.mid), fmt.short(d.high)])) : ''}`;
    if (move && !kit.still()) el.querySelectorAll('.ba,.fm,.fe,.ci,.co,.bd').forEach((p) => p.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 }));
    const np = past.length, at = (i) => (i < np ? x(i) : ax(i - np)), day = (i) => fmt.day(i < np ? past[i].day : ahead[i - np].day, { weekday: 'long', day: 'numeric', month: 'long' });
    probe(el, { n: np + ahead.length, at, start: np - 1, top: 16, bottom: (i) => (i < np ? xb : mid + 4), label: L('النقد', 'Cash'), open: o.open, outside: o.outside && ((i) => o.outside(i < 0 ? null : i < np ? past[i] : ahead[i - np], i)),
      plain: (i) => (i < np ? `${day(i)}: ${L('الرصيد', 'balance')} ${fmt.plain(past[i].balance)} KWD` : `${day(i)}: ${L('توقع بين', 'forecast between')} ${fmt.plain(ahead[i - np].low)} ${L('و', 'and')} ${fmt.plain(ahead[i - np].high)} KWD`),
      html: (i) => (i < np ? `<b>${day(i)}</b><span>${L('الرصيد', 'Balance')} ${fmt.short(past[i].balance)}</span><span>${L('دخل', 'In')} ${fmt.short(past[i].in)}</span><span>${L('خرج', 'Out')} ${fmt.short(past[i].out)}</span>` : `<b>${day(i)}${A.c()}${L('توقع', 'forecast')}</b><span>${L('الأوسط', 'Middle')} ${fmt.short(ahead[i - np].mid)}</span><span>${L('بين', 'Between')} ${fmt.short(ahead[i - np].low, KWD, true)} ${L('و', 'and')} ${fmt.short(ahead[i - np].high)}</span>`) });
  };

  /** Who hands work to whom. It runs along the reading, so in Arabic from right to left; `deep` turns it from above to below for the phone. */
  A.hand = (o) => (el) => {
    const W1 = el.clientWidth, H = el.clientHeight, cols = [['odoo', 'bank', 'ads'], ['faris', 'rania', 'huda', 'layan'], ['salem', 'omar']], links = PD.handoffs.map(([a, b, n]) => ({ a, b, n })), size = {}, deep = o.deep, along = deep ? H : W1, across = deep ? W1 : H;
    const got = (id) => sum(links.filter((l) => l.b === id), (l) => l.n), gave = (id) => sum(links.filter((l) => l.a === id), (l) => l.n); cols.flat().forEach((id) => { size[id] = Math.max(got(id), gave(id)); });
    const top = deep ? 0 : 22, gap = deep ? 14 : 30, k = Math.min(...cols.map((c) => (across - top - gap * (c.length - (deep ? 1 : 0))) / sum(c, (id) => size[id]))), pos = {}, u = o.at || [0, 0.34, 0.68, 1];
    cols.forEach((c, ci) => { const tall = sum(c, (id) => size[id] * k) + gap * (c.length - 1), room = across - top; let q = top + (ci === 2 ? room * (deep ? 0.2 : 0.22) : (room - tall) / 2); const g = ci === 2 ? Math.max(gap, room * 0.12) : c.length > 1 && !deep ? (room - sum(c, (id) => size[id] * k)) / (c.length - 0.4) : gap; if (ci !== 2 && !deep) q = top; if (deep && ci < 2) q = 0; const gg = deep && ci < 2 ? (across - sum(c, (id) => size[id] * k)) / (c.length - 1) : g; c.forEach((id) => { pos[id] = { c: ci, q, h: size[id] * k, i: 0, o: 0 }; q += size[id] * k + gg; }); });
    const ends = o.ends || (() => ({ faris: 0.1, salem: 0.45, omar: 0.8 })), e = ends(across), order = Object.keys(pos).concat('you');
    const m = 5, X = (c) => { const p = (c === 3 ? along - 1 : u[c] * along); return p; }, flip = !deep && rtl(), P = (a, c) => (deep ? `${c.toFixed(1)} ${a.toFixed(1)}` : `${(flip ? W1 - a : a).toFixed(1)} ${c.toFixed(1)}`);
    links.sort((l, r) => order.indexOf(l.b) - order.indexOf(r.b)); const outs = links.map((l) => { const A1 = pos[l.a], r = { ...l, y0: A1.q + A1.o, h: l.n * k }; A1.o += r.h; return r; });
    outs.sort((l, r) => order.indexOf(l.a) - order.indexOf(r.a)).forEach((l) => { const B = pos[l.b]; if (B) { l.y1 = B.q + B.i; B.i += l.h; l.x1 = X(B.c); } else { l.y1 = e[l.a] - l.h / 2; l.x1 = X(3); } l.x0 = X(pos[l.a].c) + m; });
    const bands = outs.map((l) => { const c = (l.x0 + l.x1) / 2, edge = (d) => `M${P(l.x0, l.y0 + d)}C${P(c, l.y0 + d)} ${P(c, l.y1 + d)} ${P(l.x1, l.y1 + d)}`, back = `L${P(l.x1, l.y1 + l.h)}C${P(c, l.y1 + l.h)} ${P(c, l.y0 + l.h)} ${P(l.x0, l.y0 + l.h)}Z`; const lx = l.x0 + (l.x1 - l.x0) * (l.b === 'you' ? 0.9 : 0.14), f = l.b === 'you' ? 0.97 : 0.04, ly = l.y0 + (l.y1 - l.y0) * f + l.h / 2; const [px, py] = P(lx, ly).split(' ').map(Number);
      return `<g class="ln${l.b === 'you' ? ' me' : ''}" data-a="${l.a}" data-b="${l.b}"><path class="lf" d="${edge(0)}${back}"/><path class="le" d="${edge(0)}${edge(l.h)}"/>${deep ? num(px, py + 4, l.n, 'm', 'ln-n') : num(px, py + 4, l.n, 'm', 'ln-n')}</g>`; }).join('');
    const nodes = cols.flat().map((id) => { const p = pos[id], a = PD.agent(id), nm = t((a || PD.sources.find((s) => s.id === id)).name), x0 = X(p.c); const r = deep ? `x="${p.q.toFixed(1)}" y="${x0}" width="${p.h.toFixed(1)}" height="${m}"` : `x="${(flip ? W1 - x0 - m : x0).toFixed(1)}" y="${p.q.toFixed(1)}" width="${m}" height="${p.h.toFixed(1)}"`;
      const label = deep ? tx(Math.min(across - 2, Math.max(2, p.q + p.h / 2)), x0 - (id === 'bank' ? 26 : 7), nm, p.q < 6 ? 'l' : p.q + p.h > across - 6 ? 'r' : 'm', 'nd') : tx(flip ? W1 - x0 : x0, p.q - 8, nm, flip ? 'r' : 'l', 'nd'); return `<g class="no${a ? ` s-${a.state}` : ' src'}" data-n="${id}"><rect ${r}/>${label}</g>`; }).join('');
    el.innerHTML = `<svg width="${W1}" height="${H}" aria-hidden="true">${bands}${nodes}</svg>${A.srTable(L('من يسلّم العمل لمن', 'Who hands work to whom'), [L('من', 'From'), L('إلى', 'To'), L('أعمال اليوم', 'Pieces today')], PD.handoffs.map(([a, b, n]) => [t((PD.agent(a) || PD.sources.find((s) => s.id === a)).name), b === 'you' ? L('أنت', 'You') : t(PD.agent(b).name), n]))}`;
    A.lightHand = (id) => { el.classList.toggle('dim', !!id); el.querySelectorAll('.ln').forEach((g) => g.classList.toggle('lit', g.dataset.a === id || g.dataset.b === id)); el.querySelectorAll('.no').forEach((g) => g.classList.toggle('lit', g.dataset.n === id || links.some((l) => (l.a === id && l.b === g.dataset.n) || (l.b === id && l.a === g.dataset.n)))); };
    el.onpointerover = (ev) => A.lightHand(ev.target.closest('[data-n]')?.dataset.n || null); el.onpointerleave = () => A.lightHand(null);
  };

  /* ---------- the records under a point ---------- */
  const scopeIds = () => (state.scope === 'all' ? PD.companies : [PD.company(state.scope)]);
  A.recordsOf = (kind, i, days) => {
    const cs = scopeIds();
    if (kind === 'month') { const rows = cs.map((c) => [c, PD.course(c.id)[i]]), all = PD.course(state.scope)[i]; return { title: `${L('سجلات', 'Records of')} ${monthName(all.month)}`, head: [L('الإيرادات', 'Revenue'), L('التكلفة', 'Cost'), L('المصروفات', 'Expenses'), L('صافي الربح', 'Net profit')], rows: rows.map(([c, r]) => [t(c.name), r.revenue, r.cost, r.expenses, r.net]), foot: rows.length > 1 && [L('المجموعة', 'The group'), all.revenue, all.cost, all.expenses, all.net], note: all.partial ? L('تكاليف دانة لم تصل، فالمجاميع بدونها.', 'The costs of Dana have not arrived; the sums are without them.') : '' }; }
    const past = PD.cashOf(state.scope, days);
    if (i < past.length) { const d = past[i]; return { title: `${L('حركة', 'Movements of')} ${fmt.day(d.day, { weekday: 'long', day: 'numeric', month: 'long' })}`, head: [L('دخل', 'In'), L('خرج', 'Out'), L('الرصيد', 'Balance')], rows: cs.map((c) => { const r = PD.cashOf(c.id, days)[i]; return [t(c.name), r.in, r.out, r.balance]; }), foot: cs.length > 1 && [L('المجموعة', 'The group'), d.in, d.out, d.balance], note: d.in || d.out ? '' : L('يوم جمعة: لا حركة.', 'A Friday: nothing moved.') }; }
    const w = i - past.length, d = PD.cashAhead(state.scope)[w]; return { title: `${L('توقع', 'Forecast for')} ${fmt.day(d.day)}`, head: [L('الأدنى', 'Low'), L('الأوسط', 'Middle'), L('الأعلى', 'High')], rows: cs.map((c) => { const r = PD.cashAhead(c.id)[w]; return [t(c.name), r.low, r.mid, r.high]; }), foot: cs.length > 1 && [L('المجموعة', 'The group'), d.low, d.mid, d.high], note: L('توقع محسوب من آخر 90 يومًا، وليس حركة وقعت.', 'A forecast worked out from the last 90 days, not something that happened.') };
  };
  A.recordsTable = (r) => `<table class="led"><thead><tr><th scope="col">${L('الشركة', 'Company')}</th>${r.head.map((h) => `<th scope="col" class="num">${h} <span class="cur">KWD</span></th>`).join('')}</tr></thead><tbody>${r.rows.map((x) => `<tr><th scope="row">${x[0]}</th>${x.slice(1).map((v) => `<td class="num">${cell(v)}</td>`).join('')}</tr>`).join('')}</tbody>${r.foot ? `<tfoot><tr><th scope="row">${r.foot[0]}</th>${r.foot.slice(1).map((v) => `<td class="num">${cell(v)}</td>`).join('')}</tr></tfoot>` : ''}</table>${r.note ? `<p class="note">${r.note}</p>` : ''}`;

  /* ---------- the record of a customer, the same on the desk and in the pocket ---------- */
  A.record = (c) => {
    const co = PD.company(c.company), hi = Math.max(...c.course), inv = PD.invoicesOf(c), ask = A.asks().find((a) => a.id === 'pay'), names = PD.agingOf('all'), wait = c.state === 'late' && ask;
    return `<p class="owes">${fig('cust-owed', c.owed, 'big')}</p><p class="cmp">${c.state === 'fine' ? `<span class="quiet">${L('منتظم', 'Regular')}</span>` : A.st(c.state)} <span class="quiet">${L(`اشترى ${fmt.short(c.bought)} في 12 شهرًا`, `Bought ${fmt.short(c.bought)} in 12 months`)}</span></p>
      ${wait ? `<div class="wait"><p>${L('رسالة تذكير جاهزة وتنتظر موافقتك.', 'A reminder is ready and waits for your approval.')}</p><button class="b main" data-act="yes" data-id="pay" data-k="y-cust">${L('راجع الرسائل', 'Review the reminders')}</button></div>` : ''}
      <h3>${L('مشترياته بالشهر', 'Purchases by month')}</h3>${A.cx('cust-course', 104, custCourse(c, hi), 'cc')}
      <h3>${L('أعمار ما عليه', 'The age of what is owed')}</h3><table class="ages"><tbody>${names.map((a, i) => `<tr><th scope="row">${t(a.name)}</th><td><span class="ag one" aria-hidden="true"><i class="ag${i}" data-geo="ca-${i}" style="transform:scaleX(${(c.aging[i] / c.owed).toFixed(5)})"></i></span></td><td class="num">${cell(c.aging[i])}</td></tr>`).join('')}</tbody></table>
      <h3>${L('الفواتير المفتوحة', 'Open invoices')}</h3><table><tbody>${inv.map((x) => `<tr><th scope="row">${fmt.run(x.no, 'id')}</th><td>${x.late ? `${L('تأخرت', 'Late')} ${fmt.count(x.late)} ${L('يومًا', 'days')}` : `<span class="quiet">${L('تستحق', 'Due')} ${fmt.day(x.due)}</span>`}</td><td class="num">${cell(x.value)}</td></tr>`).join('')}</tbody></table>
      <h3>${L('الأثر', 'Trail')}</h3><ol class="trail">${A.trail(c).map((x) => `<li><time>${fmt.day(x.day, { day: 'numeric', month: 'short' })}</time><span>${x.text}</span></li>`).join('')}</ol>`;
  };
  const custCourse = (c, hi) => (el, move) => {
    const w = el.clientWidth, h = el.clientHeight, b = 20, step = w / 12, ms = PD.course('all').slice(-12).map((r) => r.month), x = (i) => step * (i + 0.5);
    el.innerHTML = `<svg width="${w}" height="${h}" aria-hidden="true"><path class="gr0" d="M0 ${h - b + 0.5}H${w}"/>${c.course.map((v, i) => { const t1 = (v / hi) * (h - b - 6); return `<rect data-r="cc-${i}" class="${i === 11 ? 'c-now' : 'c-old'}" x="${Math.round(x(i) - 5)}" y="${(h - b - t1).toFixed(1)}" width="10" height="${t1.toFixed(1)}"/>`; }).join('')}${ms.map((m, i) => (i % 3 ? '' : A.tx(x(i) - 5, h - 4, fmt.month(m), 'l', 'ax'))).join('')}</svg>${A.srTable(L('المشتريات بالشهر', 'Purchases by month'), [L('الشهر', 'Month'), L('المبلغ', 'Amount')], c.course.map((v, i) => [fmt.month(ms[i], { month: 'long' }), fmt.short(v)]))}`;
    settleRects(el, move); probe(el, { n: 12, at: x, top: 0, bottom: h - b, label: L('المشتريات بالشهر', 'Purchases by month'), plain: (i) => `${fmt.month(ms[i], { month: 'long' })}: ${fmt.plain(c.course[i])} KWD`, html: (i) => `<b>${fmt.month(ms[i], { month: 'long', year: 'numeric' })}</b><span>${fmt.money(c.course[i])}</span>` });
  };

  /* ---------- the statement ---------- */
  const lineOf = (id, x) => { if (x.net === null && id !== 'revenue' && id !== 'lacking') return null; return id === 'revenue' ? x.revenue : id === 'lacking' ? -(x.revenue - x.knownRevenue) : id === 'gross' ? x.gross : id === 'net' ? x.net : id === 'cost' ? -x.cost : -x.spent[id]; };
  /** Each step with where its bar starts and ends, as parts of the whole width, and the parts the companies have in it. */
  A.statement = () => {
    const st = PD.steps(state.scope, state.period); if (!st) return null; let run = 0; const f = PD.figures(state.scope, state.period).now, lk = A.like();
    const rows = st.map((s) => { const from = s.total ? 0 : run, to = s.total ? s.value : run + s.value; run = to; return { ...s, from, to }; }), hi = Math.max(...rows.map((r) => Math.max(r.from, r.to))), lo = Math.min(0, ...rows.map((r) => r.to)), X = (v) => (v - lo) / (hi - lo);
    rows.forEach((r) => { r.x = X(Math.min(r.from, r.to)); r.w = X(Math.max(r.from, r.to)) - r.x; r.end = X(r.to); r.share = r.id === 'revenue' || r.id === 'lacking' ? null : r.value / f.knownRevenue; r.change = r.id === 'lacking' ? null : lk.change(r.id); r.good = r.total ? 1 : -1;
      if (state.scope === 'all') { let at = r.from; r.parts = PD.companies.map((c) => { const v = lineOf(r.id, PD.figures(c.id, state.period).now); if (!v) return { c, v: r.id === 'lacking' ? 0 : v, x: 0, w: 0 }; const a = at, b = at + v; at = b; return { c, v, x: X(Math.min(a, b)), w: X(Math.max(a, b)) - X(Math.min(a, b)), change: r.id === 'lacking' ? null : A.like(c.id).change(r.id) }; }).filter((p) => p.v !== 0); } });
    return { rows, zero: X(0), lk };
  };

  /* ---------- movement: what became what ---------- */
  /** Where every keyed row and section stands now; after the change each goes from its old place to its new one, and only by transform. */
  const places0 = (host) => new Map([...host.querySelectorAll('[data-f]')].map((e) => [e.dataset.f, e.getBoundingClientRect().top + scrollY]));
  A.flip = (host, change, ms = 200) => {
    const was = places0(host); change(); if (kit.still()) return; const moved = new Map();
    host.querySelectorAll('[data-f]').forEach((e) => { const r = e.getBoundingClientRect(), old = was.get(e.dataset.f), up = e.parentElement.closest('[data-f]'); if (old === undefined) { moved.set(e, 0); if (r.top < innerHeight) e.animate([{ opacity: 0 }, { opacity: 1 }], { duration: ms, easing: 'ease-out' }); return; } const d = old - (r.top + scrollY); moved.set(e, d); const own = d - (moved.get(up) || 0); if (Math.abs(own) > 0.5 && r.top < innerHeight + 400 && r.bottom > -400) e.animate([{ transform: `translateY(${own}px)` }, { transform: 'none' }], { duration: ms, easing: EASE }); });
  };
  /** A rule that goes under the chosen tab: one mark, moved and stretched. */
  A.rule = (box, move = true) => { const on = box.querySelector('[aria-selected="true"],[aria-current="page"],[aria-pressed="true"]'); let r = box.querySelector(':scope > .rl'); if (!r) { r = document.createElement('i'); r.className = 'rl'; box.append(r); } if (!on) { r.style.opacity = 0; return; } const tall = box.dataset.rule === 'tall', a = box.getBoundingClientRect(), b = on.getBoundingClientRect(), to = tall ? `translateY(${b.top - a.top + box.scrollTop}px) scaleY(${b.height})` : `translateX(${b.left - a.left + box.scrollLeft}px) scaleX(${b.width})`, was = r.style.transform; r.style.opacity = 1; r.style.transform = to; if (move && was && was !== to && !kit.still()) r.animate([{ transform: was }, { transform: to }], { duration: 200, easing: EASE }); };

  /* ---------- floating things: dialog, panel, sheet ---------- */
  let backTo = null;
  A.focusKey = (k) => (k ? document.querySelector(`[data-k="${CSS.escape(k)}"]`) : null);
  A.modal = (cls, label, html, o = {}) => {
    const d = document.createElement('dialog'), before = document.activeElement; if (!document.querySelector('dialog[open]')) backTo = before?.dataset?.k || null; const key = backTo;
    d.className = cls; d.setAttribute('aria-label', label); d.innerHTML = html; document.body.append(d); d.showModal();
    d.shut = () => new Promise((done) => { if (d._out) return; d._out = true; const end = () => { d.close(); d.remove(); if (document.activeElement === document.body || !document.activeElement) (before?.isConnected ? before : A.focusKey(key))?.focus({ preventScroll: true }); o.closed?.(); done(); }; if (kit.still()) return end(); d.classList.add('out'); setTimeout(end, 130); });
    d.addEventListener('cancel', (e) => { e.preventDefault(); d.shut(); }); d.addEventListener('click', (e) => { if (e.target === d || e.target.closest('[data-shut]')) d.shut(); }); return d;
  };

  /* ---------- deciding, undoing, trying again ---------- */
  const evidence = () => PD.lateAll.map((c) => ({ c, inv: PD.invoicesOf(c).find((x) => x.late > 90) }));
  A.evidence = evidence;
  A.effect = (a, yes) => {
    if (!yes) return { title: L(`ترفض: ${t(a.title)}؟`, `Refuse: ${t(a.title)}?`), text: L(`لا يحدث شيء خارج النظام، ويعود العمل إلى ${t(PD.agent(a.who).name)} مع سببك.`, `Nothing happens outside, and the work goes back to ${t(PD.agent(a.who).name)} with your reason.`), act: L('ارفض وأعد العمل', 'Refuse and send back'), done: L('رُفض وعاد العمل إلى صاحبه', 'Refused and sent back') };
    if (a.id === 'pay') return { title: L('ترسل رسائل التذكير الثلاث؟', 'Send the three reminders?'), text: L('يرسل سالم رسالة إلى كل عميل من هؤلاء، وتُكتب في سجله باسمك.', 'Salem sends one message to each of these customers, and it is written in their record under your name.'), act: L('أرسل الرسائل الثلاث', 'Send the three reminders'), done: L('أُرسلت 3 رسائل تذكير', '3 reminders sent') };
    if (a.id === 'bill') return { title: L('تعتمد الدفعة لمورد الشاحنات؟', 'Approve the payment to the truck supplier?'), text: L('تخرج الدفعة من حساب نخيل غدًا. قبل ذلك يمكنك التراجع.', 'The payment leaves the account of Nakheel tomorrow. Until then you can take it back.'), act: L('اعتمد الدفعة', 'Approve the payment'), done: L('اعتُمدت الدفعة', 'Payment approved') };
    return { title: L('تعتمد مسودة الإقرار؟', 'Approve the draft of the return?'), text: L('تبقى المسودة لدى هدى، وتُقدَّم في موعدها بعد 9 أيام.', 'The draft stays with Huda and is filed when it is due, in 9 days.'), act: L('اعتمد المسودة', 'Approve the draft'), done: L('اعتُمدت المسودة', 'Draft approved') };
  };
  A.evidenceTable = (a) => (a.id === 'pay' ? `<table class="led"><thead><tr><th scope="col">${L('العميل', 'Customer')}</th><th scope="col">${L('الفاتورة', 'Invoice')}</th><th scope="col" class="num">${L('أيام التأخر', 'Days late')}</th><th scope="col" class="num">${L('المبلغ', 'Amount')} <span class="cur">KWD</span></th></tr></thead><tbody>${evidence().map(({ c, inv }) => `<tr><th scope="row">${t(c.name)}</th><td>${fmt.run(inv.no, 'id')}</td><td class="num">${fmt.count(inv.late)}</td><td class="num">${cell(inv.value)}</td></tr>`).join('')}</tbody><tfoot><tr><th scope="row" colspan="3">${L('المجموع', 'Total')}</th><td class="num">${cell(a.amount)}</td></tr></tfoot></table>`
    : `<dl class="kv"><div><dt>${L('المبلغ', 'Amount')}</dt><dd>${fmt.money(a.amount)}</dd></div>${a.company ? `<div><dt>${L('الشركة', 'Company')}</dt><dd>${t(PD.company(a.company).name)}</dd></div>` : ''}<div><dt>${L('أعدّه', 'Prepared by')}</dt><dd>${t(PD.agent(a.who).name)}${A.c()}${t(PD.agent(a.who).job)}</dd></div><div><dt>${L('السبب', 'Reason')}</dt><dd>${t(a.why)}</dd></div></dl>`);
  A.askHTML = (a, yes) => { const e = A.effect(a, yes); return `<div class="dg"><h2>${e.title}</h2><p>${e.text}</p>${yes ? A.evidenceTable(a) : `<label class="fld"><span>${L('السبب، إن شئت', 'Reason, if you wish')}</span><textarea rows="3" maxlength="300" ${matchMedia("(pointer:coarse)").matches ? "" : "autofocus"}></textarea></label>`}<div class="bs"><button class="b ${yes ? 'main' : 'no'}" data-yes ${yes ? 'autofocus' : ''}>${e.act}</button><button class="b" data-shut>${L('رجوع', 'Back')}</button></div></div>`; };
  A.decide = (id, yes) => { const a = PD.asks.find((x) => x.id === id); A.decided.set(id, yes); kit.buzz(); A.redraw('list'); A.toast(A.effect(a, yes).done, () => { A.decided.delete(id); A.redraw('list'); }); };
  let bread;
  A.toast = (text, undo) => {
    bread?.remove(); const b = bread = document.createElement('div'); b.className = 'toast'; b.setAttribute('role', 'status'); b.innerHTML = `<span>${text}</span>${undo ? `<button class="b" data-undo>${icon('undo-2', { size: 16 })}${L('تراجع', 'Undo')}</button>` : ''}<i></i>`; document.body.append(b);
    const ms = undo ? 7000 : 3200, off = () => { if (!b.isConnected) return; b.classList.add('out'); setTimeout(() => b.remove(), 140); }; let tm = setTimeout(off, ms); if (undo && !kit.still()) b.querySelector('i').animate([{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }], { duration: ms });
    b.onpointerenter = () => clearTimeout(tm); b.onpointerleave = () => { tm = setTimeout(off, 2500); }; const u = b.querySelector('[data-undo]'); if (u) u.onclick = () => { off(); undo(); };
  };
  const hm = (d) => d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
  A.freshAt = hm(new Date());
  /** The source of Dana: it does not answer, says so, and is asked again by whoever reads. */
  A.sourceHTML = () => { const s = A.source; return s.state === 'trying' ? `<span class="st st-try"><i class="run"></i>${L('يسأل مصدر دانة…', 'Asking the source of Dana…')}</span>` : `<span>${mark('watch')} ${s.tries ? L(`لم يجب مصدر دانة، جُرّب ${fmt.run(s.at)}. الربح محسوب بدونها.`, `The source of Dana did not answer at ${fmt.run(s.at)}. The profit is worked out without it.`) : L('تكاليف دانة لشهر ديسمبر لم تصل. الربح محسوب بدونها.', 'The December costs of Dana have not arrived. The profit is worked out without them.')}</span><button class="b lk" data-act="retry" data-k="retry">${L('أعد المحاولة', 'Try again')}</button>`; };
  A.retry = () => { const s = A.source; if (s.state === 'trying') return; const put = () => document.querySelectorAll('[data-source]').forEach((e) => { const f = e.contains(document.activeElement); e.innerHTML = A.sourceHTML(); if (f) e.querySelector('button')?.focus(); }); s.state = 'trying'; document.querySelectorAll('[data-source]').forEach((e) => { e.innerHTML = A.sourceHTML(); }); setTimeout(() => { s.state = 'failed'; s.tries++; s.at = hm(new Date()); put(); document.querySelectorAll('[data-source]').forEach((e) => !kit.still() && e.animate([{ opacity: 0.2 }, { opacity: 1 }], { duration: 180 })); }, 1200); };
  A.refresh = (host, after) => { if (host.getAttribute('aria-busy') === 'true') return; host.setAttribute('aria-busy', 'true'); setTimeout(() => { host.removeAttribute('aria-busy'); A.freshAt = hm(new Date()); after(); }, 800); };

  /* ---------- finding ---------- */
  A.pages = [['home', L2('اليوم', 'Today'), 'house'], ['finance', L2('القائمة والنقد', 'Statement and cash'), 'landmark'], ['customers', L2('العملاء', 'Customers'), 'users'], ['agents', L2('المناوبة', 'Duty roster'), 'bot']];
  function L2(ar, en) { return { ar, en }; }
  const flat = (s) => s.toLowerCase().replace(/[ً-ْٰـ]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').trim();
  A.flat = flat; const hit = (q, ...l) => l.some((x) => flat(x).includes(q));
  A.find = (text) => { const q = flat(text); const out = []; const add = (kind, l) => l.length && out.push([kind, l]);
    add(L('الصفحات', 'Pages'), A.pages.filter(([, n]) => !q || hit(q, n.ar, n.en)).map(([id, n]) => ({ kind: 'page', id, name: t(n) })));
    add(L('الشركات', 'Companies'), PD.companies.filter((c) => !q || hit(q, c.name.ar, c.name.en)).map((c) => ({ kind: 'scope', id: c.id, name: t(c.name), side: t(c.place) })));
    add(L('العملاء', 'Customers'), PD.customers.filter((c) => (q ? hit(q, c.name.ar, c.name.en, c.id) : c.state === 'late')).slice(0, 7).map((c) => ({ kind: 'cust', id: c.id, name: t(c.name), side: fmt.short(c.owed) }))); return out; };
  A.filtered = () => { const q = flat(A.ui.q), l = A.customers().filter((c) => (A.ui.filter === 'all' || c.state === A.ui.filter) && (!q || hit(q, c.name.ar, c.name.en, c.id))), k = A.ui.sort, v = (c) => (k === 'name' ? t(c.name) : c[k]); return l.sort((a, b) => (k === 'name' ? v(a).localeCompare(v(b), state.lang) : v(a) - v(b)) * (A.ui.down ? -1 : 1)); };
  /** What is known of a customer, latest first. Nothing here that is not in the books. */
  A.trail = (c) => { const l = PD.invoicesOf(c).filter((x) => x.late).map((x) => ({ day: x.due, text: `${L('حلّ موعد', 'Fell due:')} ${fmt.run(x.no, 'id')}` })); l.push({ day: c.last, text: L('آخر شراء', 'Last purchase') }); if (c.state === 'late') l.push({ day: PD.today, text: A.decided.get('pay') ? L('وافقتَ على رسالة تذكير', 'You approved a reminder') : A.decided.has('pay') ? L('رفضتَ رسالة التذكير', 'You refused the reminder') : L('أعدّ سالم رسالة تذكير، وتنتظر موافقتك', 'Salem prepared a reminder; it waits for your approval') }); return l.sort((a, b) => b.day - a.day); };
})();

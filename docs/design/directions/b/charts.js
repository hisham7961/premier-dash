/* Charts with matter, drawn by ourselves. One rule of texture holds everywhere:
   solid = it happened · diagonal hatching = plan, forecast or not known · fine grooves = the one under your finger. */
(() => {
  const { app, kit, PD } = window, { state, t, fmt, icon } = kit, { $, $$, L, scrub, watch, move, srTable, clamp } = app;
  const pc = (x) => `${(x * 100).toFixed(3)}%`;
  /** From the height it had to the height it has. Only transform runs. */
  const grow = (el, was, is, origin) => { if (was && is && Math.abs(was - is) > 1) move(el, [{ transform: `scaleY(${was / is})`, transformOrigin: origin }, { transform: 'none', transformOrigin: origin }], 280); };
  const nice = (lo, hi, n = 3) => { const raw = (hi - lo) / n, p = 10 ** Math.floor(Math.log10(raw)), s = [1, 2, 2.5, 5, 10].map((x) => x * p).find((x) => x >= raw), out = []; for (let v = Math.ceil(lo / s) * s; v <= hi + 1e-6; v += s) out.push(Math.abs(v) < 1e-9 ? 0 : v); return out; };

  /** Thick columns of one measure over time. items: {v, name, tick, on, kind}. A time axis runs from left to right in both languages. */
  const columns = (el, o) => {
    watch(el); const n = o.items.length, vals = o.items.flatMap((i) => [i.v, i.goal]).filter((v) => v !== null && v !== undefined), hi = Math.max(0, ...vals), lo = Math.min(0, ...vals), span = hi - lo || 1, zero = hi / span;
    if (!el._cols || el._n !== n) { el._n = n; el.dir = 'ltr'; el.classList.add('cols'); el.style.setProperty('--n', n);
      el.innerHTML = `<div class="plot"><i class="zero"></i><i class="guide"></i>${o.items.map(() => '<span class="col"><i class="goal"></i><i class="bar"></i></span>').join('')}<div class="bub" aria-hidden="true"></div></div><div class="ticks" aria-hidden="true">${o.items.map(() => '<span></span>').join('')}</div><div class="srbox"></div>`;
      el._cols = $$('.col', el); el._ticks = $$('.ticks span', el); el._was = []; }
    const plot = $('.plot', el), H = plot.clientHeight; $('.zero', el).style.top = pc(zero);
    el._cols.forEach((c, i) => { const it = o.items[i], b = c.lastChild, unknown = it.v === null, up = unknown || it.v >= 0, h = unknown ? 0.34 * zero : Math.max(Math.abs(it.v) / span, 3 / Math.max(H, 1)), top = up ? zero - h : zero;
      c.className = `col ${it.on ? 'on' : ''} ${i === o.at ? 'at' : ''} ${unknown ? 'unknown' : ''} ${up ? '' : 'neg'} ${it.kind || ''}`; b.style.top = pc(top); b.style.height = pc(h);
      const px = h * H; if (el._was[i] && !el._skip) grow(b, el._was[i], px, up ? 'bottom' : 'top'); el._was[i] = px;
      const g = c.firstChild; g.style.display = it.goal === undefined && !it.partial ? 'none' : ''; g.classList.toggle('part', !!it.partial && it.goal === undefined); if (it.partial && it.goal === undefined) { g.style.top = `calc(${pc(top)} - 20px)`; g.style.height = '36px'; } else if (it.goal !== undefined) { const over = it.v !== null && it.v > it.goal; g.classList.toggle('passed', over); g.style.top = pc(zero - it.goal / span); g.style.height = over ? '3px' : pc(it.goal / span); }
      el._ticks[i].textContent = it.tick; el._ticks[i].className = `${it.on ? 'on' : ''} ${i === o.at ? 'at' : ''}`; });
    const bub = $('.bub', el), guide = $('.guide', el), it = o.items[o.at]; if (o.bubble === false || !it) { bub.hidden = guide.hidden = true; } else {
      const W = plot.clientWidth, y = it.v === null ? (zero - 0.34 * zero) * H : (zero - Math.max(0, it.v) / span) * H; bub.innerHTML = o.bubble ? o.bubble(it) : fmt.short(it.v, PD.currency, true); const w = bub.offsetWidth;
      const x = clamp((o.at + 0.5) / n * W - w / 2, 0, W - w); bub.style.transform = `translate(${x}px,${y - (it.partial && it.goal === undefined ? 56 : 36)}px)`; guide.hidden = it.v === null; guide.style.transform = `translateY(${y}px)`; }
    scrub(el, { n, at: o.at, label: o.label, say: (i) => { const x = o.items[i]; return `${x.name}${x.partial ? ` (${L('ناقص', 'incomplete')})` : ''}: ${x.v === null ? fmt.missing() : `${Math.round(x.v).toLocaleString('en-US')} ${PD.currency}`}`; }, pick: o.pick, open: o.open });
    const box = $('.srbox', el), tab = srTable(o.label, [L('الفترة', 'Period'), L('القيمة', 'Value')], o.items.map((x) => [x.name, x.v === null ? fmt.missing() : fmt.money(x.v)])); if (box._h !== tab) box.innerHTML = box._h = tab;
  };

  /** From revenue to net profit. The first part has its own measure; what is left as gross profit is then set under a glass, so that the small steps can be seen. It is a flow and follows the reading direction. */
  const steps = (el, list) => {
    if (!list) { el._sig = null; el.innerHTML = `<div class="hole">${icon('plug', { size: 28 })}<p><b>${L('لا يمكن حساب الربح بعد', 'The profit cannot be worked out yet')}</b><br>${L('وصل إيراد دانة لشهر ديسمبر، ولم تصل تكاليفه. اختر الربع أو السنة لترى الأشهر المعروفة.', 'The December revenue of Dana has arrived and its costs have not. Choose the quarter or the year to see the months that are known.')}</p><button class="btn" data-retry>${L('أعد المحاولة', 'Try again')}</button></div>`; return; }
    watch(el); const g = list.findIndex((s) => s.id === 'gross'), a = list.slice(0, g + 1), b = list.slice(g), sig = `${state.lang}${list.map((s) => s.id)}`;
    const place = (part) => { let run = 0; const out = part.map((s, i) => { const from = s.total ? 0 : run, to = s.total ? s.value : run + s.value; run = i === 0 || s.total ? s.value : to; return { ...s, from, to }; }), hi = Math.max(0, ...out.flatMap((x) => [x.from, x.to])), lo = Math.min(0, ...out.flatMap((x) => [x.from, x.to])); return { out, hi, lo, span: hi - lo || 1 }; };
    const A = place(a), B = place(b), col = (s, part) => `<button class="step ${s.total ? 'total' : ''} ${s.unknown ? 'unknown' : ''} ${s.id === 'net' ? 'net' : ''}" data-step="${s.id}" data-k="${part}${s.id}"><span class="shaft"><i class="bar"></i><i class="wire"></i><em></em></span><b>${({ lacking: L('بلا تكلفة معروفة', 'Costs not known'), admin: L('الإدارة', 'Admin') })[s.id] || t(s.name)}</b></button>`;
    if (el._sig !== sig) { el._sig = sig; el._was = {}; el.classList.add('steps'); el.innerHTML = `<div class="run a" style="--n:${a.length}">${a.map((s) => col(s, 'a')).join('')}</div><div class="glass" aria-hidden="true"><svg preserveAspectRatio="none" viewBox="0 0 100 100"><path/></svg><span></span></div><div class="run b" style="--n:${b.length}">${b.map((s) => col(s, 'b')).join('')}</div>`; }
    [[A, 'a'], [B, 'b']].forEach(([p, part]) => p.out.forEach((s, i) => { const c = $(`[data-k="${part}${s.id}"]`, el), shaft = $('.shaft', c), H = shaft.clientHeight, top = (p.hi - Math.max(s.from, s.to)) / p.span, h = Math.max(Math.abs(s.to - s.from) / p.span, 3 / Math.max(H, 1)), bar = $('.bar', c);
      bar.style.top = pc(top); bar.style.height = pc(h); const was = el._was[part + s.id], is = [top * H, h * H]; if (was) move(bar, [{ transform: `translateY(${was[0] - is[0]}px) scaleY(${was[1] / is[1]})`, transformOrigin: 'top' }, { transform: 'none', transformOrigin: 'top' }], 280); el._was[part + s.id] = is;
      const w = $('.wire', c), end = (p.hi - s.to) / p.span; w.style.top = pc(end); w.hidden = i === p.out.length - 1; c.classList.toggle('loss', s.id === 'net' && s.value < 0);
      const em = $('em', c); em.innerHTML = fmt.short(s.value, PD.currency, true); em.style.top = `calc(${pc(top)} - 26px)`; }));
    const G = A.out.at(-1), y1 = (A.hi - G.to) / A.span * 100, y2 = A.hi / A.span * 100, z = B.hi / B.span * 100, rtl = document.dir === 'rtl', x = (v) => (rtl ? 100 - v : v); $('.glass path', el).setAttribute('d', `M${x(0)} ${y1}L${x(100)} 0L${x(100)} ${z}L${x(0)} ${y2}Z`);
    $('.glass span', el).innerHTML = fmt.run(`×${(A.span / B.span).toFixed(1)}`);
  };

  /** The same steps for a narrow screen: one under the other, with the glass as a line between them. */
  const ladder = (el, list) => { if (!list) { el._h = null; steps(el, null); return; }
    const g = list.findIndex((s) => s.id === 'gross'), place = (part) => { let run = 0; const out = part.map((s, i) => { const from = s.total ? 0 : run, to = s.total ? s.value : run + s.value; run = i === 0 || s.total ? s.value : to; return { ...s, lo: Math.min(from, to), hi: Math.max(from, to) }; }); const hi = Math.max(0, ...out.map((x) => x.hi)), lo = Math.min(0, ...out.map((x) => x.lo)); return { out, lo, span: hi - lo || 1 }; }, A = place(list.slice(0, g + 1)), B = place(list.slice(g));
    const row = (p) => (s) => `<li><button class="step ${s.total ? 'total' : ''} ${s.unknown ? 'unknown' : ''} ${s.id === 'net' ? `net ${s.value < 0 ? 'loss' : ''}` : ''}" data-step="${s.id}"><b>${s.id === 'lacking' ? L('بلا تكلفة معروفة', 'Costs not known') : t(s.name)}</b><span class="rail"><i class="bar" style="inset-inline-start:${pc((s.lo - p.lo) / p.span)};width:max(3px,${pc((s.hi - s.lo) / p.span)})"></i></span>${fmt.short(s.value, PD.currency, true)}</button></li>`;
    const h = `<ol class="ladder">${A.out.map(row(A)).join('')}<li class="lens" aria-hidden="true"><i></i><span>${L('من هنا مكبّر', 'Enlarged from here')} ${fmt.run(`×${(A.span / B.span).toFixed(1)}`)}</span></li>${B.out.slice(1).map(row(B)).join('')}</ol>`; if (el._h !== h) { const old = el._h; el.innerHTML = el._h = h; if (old) $$('.bar', el).forEach((b) => move(b, [{ opacity: 0.25 }, { opacity: 1 }], 220)); } };

  /** How much of the plan is done: solid to where we are, hatched to the plan, the plan marked. Upright, as on a mixing desk. */
  const fader = (share, bad) => { const top = 1.25, v = Math.min(share, top); return `<span class="fader ${bad ? 'bad' : ''}" aria-hidden="true"><i class="want" style="height:${pc(1 / top)}"></i><i class="have" style="height:${pc(v / top)}"></i><i class="plan" style="bottom:${pc(1 / top)}"></i></span>`; };
  const lane = (share, bad) => { const top = 1.25, v = Math.min(share, top); return `<span class="lane ${bad ? 'bad' : ''}" aria-hidden="true"><i class="want" style="width:${pc(1 / top)}"></i><i class="have" style="width:${pc(v / top)}"></i><i class="plan" style="inset-inline-start:${pc(1 / top)}"></i></span>`; };

  /** One dot is one piece of work. */
  const dots = (a) => `<span class="dots ${a.state}" role="img" aria-label="${a.done} ${L('من', 'of')} ${a.of}">${Array.from({ length: a.of }, (_, i) => `<i class="${i < a.done ? 'd' : ''}"></i>`).join('')}</span>`;

  /** Half round, from 80 to 100 per cent, with the goal marked. The scale is written on it. */
  const gauge = (a, o = {}) => { const lo = 0.8, n = 31, R = 88, at = (v) => Math.PI * (1 - (clamp(v, lo, 1) - lo) / (1 - lo)), pt = (r, th) => [100 + r * Math.cos(th), 100 - r * Math.sin(th)], bad = a.quality < a.goal, line = (r1, r2, th, cls) => { const [x1, y1] = pt(r1, th), [x2, y2] = pt(r2, th); return `<path class="${cls}" d="M${x1.toFixed(1)} ${y1.toFixed(1)}L${x2.toFixed(1)} ${y2.toFixed(1)}"/>`; };
    const marks = Array.from({ length: n }, (_, i) => { const v = lo + (1 - lo) * i / (n - 1); return line(70, R, at(v), v <= a.quality + 1e-6 ? 'in' : 'out'); }).join(''), th = at(a.goal), [gx, gy] = pt(97, th), deg = 90 - th * 180 / Math.PI;
    return `<span class="gauge ${bad ? 'bad' : ''} ${o.cls || ''}" dir="ltr"><svg viewBox="0 0 200 112" role="img" aria-label="${L('الجودة', 'Quality')} ${Math.round(a.quality * 100)}%، ${L('الهدف', 'goal')} ${Math.round(a.goal * 100)}%">${marks}${line(62, R, th, 'aim')}<path class="goaltip" transform="translate(${gx.toFixed(1)} ${gy.toFixed(1)}) rotate(${deg.toFixed(1)})" d="M-5 -6L5 -6L0 3Z"/></svg><b>${fmt.share(a.quality, 0)}</b></span>`; };

  /** The age of what is owed: one bar in four, from quiet to late. */
  const aging = (list, o = {}) => { const all = list.reduce((s, x) => s + x, 0) || 1; return `<span class="aging ${o.cls || ''}" aria-hidden="true">${list.map((v, i) => (v ? `<i class="g${i}" style="flex-grow:${(v / all).toFixed(4)}"></i>` : '')).join('')}</span>`; };

  let uid = 0;
  const hatch = () => { const id = `h${++uid}`; return [id, `<defs><pattern id="${id}" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><path class="hatchline" d="M0 0V6"/></pattern></defs>`]; };
  /** The highest and the lowest day, written on the line itself where there is no room for an axis. */
  const tags = (days, X0, dx, Y, f, W) => { const v = days.map((d) => d.balance); return [[Math.max(...v), -8], [Math.min(...v), 16]].map(([x, off]) => { const i = v.indexOf(x); return `<text class="ax" text-anchor="middle" x="${clamp(X0 + (i + 0.5) * dx, 22, W - 22)}" y="${Y(x) + off}">${f.plain(x)}</text>`; }).join(''); };
  /** Cash: the balance in steps, one a day, and after today thirteen capsules, each from the lowest to the highest expected. Below it, on its own measure, what came in and what went out. */
  const cash = (el, o) => {
    watch(el); const past = o.show !== 'ahead', next = o.show !== 'past', days = past ? PD.cashOf(state.scope, 30) : [], weeks = next ? PD.cashAhead(state.scope) : [], W = el.clientWidth, H = el.clientHeight; if (!W || !H) return; const axis = o.axis ? 52 : 0, split = !next ? 1 : !past ? 0 : o.split ?? 0.66, X0 = axis, X1 = Math.round(axis + (W - axis) * split), gap = past && next ? o.gap ?? 14 : 0, dx = (X1 - X0) / 30, wx = Math.max(1, (W - X1 - gap) / 13);
    const lo = Math.min(...days.map((d) => d.balance), ...weeks.map((w) => w.low)), hi = Math.max(...days.map((d) => d.balance), ...weeks.map((w) => w.high)), h1 = o.flows ? Math.round(H * (o.part ?? 0.55)) : H - (o.foot ?? 0), top = o.tags ? 20 : 8, Y = (v) => top + (hi - v) / (hi - lo) * (h1 - top - (o.tags ? 20 : 6)), [id, defs] = hatch();
    let s = defs; const at = o.at;
    if (o.axis) s += nice(lo, hi, 3).map((v) => `<path class="grid" d="M${X0} ${Y(v)}H${W}"/><text class="ax" x="0" y="${Y(v) + 4}">${fmt.plain(v)}</text>`).join('');
    const max = Math.max(...days.map((d) => Math.max(d.in, -d.out))), y0 = h1 + 26, h2 = H - y0 - (o.foot ?? 0), up = Math.max(...days.map((d) => d.in)), Z = y0 + up / (up + Math.max(...days.map((d) => -d.out))) * h2, k = h2 / (up + Math.max(...days.map((d) => -d.out)));
    const bw = past ? dx : wx, picked = at !== null && at !== undefined; s += `<rect class="pickband" y="0" width="${bw}" height="${H - (o.foot ?? 0)}" rx="${Math.min(8, bw / 3)}"/>`;
    if (o.flows) { s += `<path class="grid" d="M${X0} ${Z}H${X1}"/>`; if (o.axis) s += `<text class="ax" x="0" y="${Z + 4}">0</text><text class="ax" x="0" y="${y0 + h2}">−${fmt.plain(max)}</text>`;
      days.forEach((d, i) => { const w = Math.max(3, dx * 0.62), x = X0 + i * dx + (dx - w) / 2, r = Math.min(5, w / 2); s += d.in || d.out ? `<rect class="in" x="${x}" y="${Z - d.in * k - 1}" width="${w}" height="${Math.max(2, d.in * k)}" rx="${r}"/><rect class="out" x="${x}" y="${Z + 1}" width="${w}" height="${Math.max(2, -d.out * k)}" rx="${r}"/>` : `<circle class="shut" cx="${x + w / 2}" cy="${Z}" r="2.5"/>`; }); }
    s += weeks.map((w, i) => { const cw = wx * 0.72, x = X1 + gap + i * wx + (wx - cw) / 2; return `<rect class="fc" x="${x}" y="${Y(w.high)}" width="${cw}" height="${Y(w.low) - Y(w.high)}" rx="${Math.min(7, cw / 2)}" fill="url(#${id})"/><path class="mid" d="M${x} ${Y(w.mid)}H${x + cw}"/>`; }).join('');
    if (past) s += `<path class="bal" d="${days.map((d, i) => `${i ? `H${(X0 + i * dx).toFixed(1)}V` : `M${X0} `}${Y(d.balance).toFixed(1)}`).join('')}H${X1}"/>${next ? `<path class="today" d="M${X1 + gap / 2} 0V${o.flows ? H - (o.foot ?? 0) : h1}"/>` : ''}${o.tags ? tags(days, X0, dx, Y, fmt, W) : ''}<circle class="dot" r="4.5"/>`;
    if (o.foot) { const y = H - 5, f = (d) => fmt.day(d, { day: 'numeric', month: 'short' }), tx = (x, txt, a = 'middle') => `<text class="ax" direction="${document.dir}" x="${x}" y="${y}" text-anchor="${document.dir === 'rtl' ? { start: 'end', end: 'start', middle: 'middle' }[a] : a}">${txt}</text>`;
      if (!past) s += tx(0, f(weeks[0].day), 'start') + tx(W / 2, f(weeks[6].day)) + tx(W, f(weeks[12].day), 'end'); else if (!next) s += tx(X0, f(days[0].day), 'start') + tx(W / 2, f(days[15].day)) + tx(W, L('اليوم', 'Today'), 'end'); else s += tx(X0, f(days[0].day), 'start') + (o.axis ? tx(X0 + dx * 10.5, f(days[10].day)) + tx(X0 + dx * 20.5, f(days[20].day)) : '') + tx(X1 + (o.axis ? 0 : gap / 2), L('اليوم', 'Today'), 'middle') + tx(W, f(weeks[12].day), 'end') + (o.axis && wx > 21 ? tx(X1 + gap + wx * 5.8, L('تقدير 13 أسبوعًا', '13-week forecast')) : ''); }
    let svg = $('svg', el); if (!svg) { el.dir = 'ltr'; el.innerHTML = '<svg aria-hidden="true"></svg><div class="srbox"></div>'; svg = $('svg', el); }
    /* The drawing stays; under the finger only the band and the dot move. */
    const key = s.replaceAll(id, ''), fresh = el._key !== key; if (fresh) { el._key = key; svg.setAttribute('viewBox', `0 0 ${W} ${H}`); svg.innerHTML = s; }
    const mark = $('.pickband', svg), dot = $('.dot', svg); mark.style.display = picked ? '' : 'none'; mark.setAttribute('x', (past ? X0 : X1) + (at ?? 0) * bw); if (dot) { dot.setAttribute('cx', picked ? X0 + (at + 0.5) * dx : X1); dot.setAttribute('cy', Y(days[at ?? 29].balance)); }
    if (el._scope && el._scope !== state.scope) move(svg, [{ opacity: 0.2 }, { opacity: 1 }], 220); el._scope = state.scope;
    if (o.pick && !past) scrub(el, { n: 13, at: at ?? 12, label: o.label, say: (i) => `${fmt.day(weeks[i].day)}: ${Math.round(weeks[i].low).toLocaleString('en-US')} ${L('إلى', 'to')} ${Math.round(weeks[i].high).toLocaleString('en-US')} ${PD.currency}`, pick: o.pick });
    else if (o.pick) scrub(el, { n: 30, at: at ?? 29, label: o.label, hit: (x) => (x > X1 + 4 || x < X0 - 6 ? null : clamp(Math.floor((x - X0) / dx), 0, 29)), say: (i) => `${fmt.day(days[i].day)}: ${L('الرصيد', 'balance')} ${Math.round(days[i].balance).toLocaleString('en-US')} ${PD.currency}`, pick: o.pick, open: o.open });
    if (!fresh) return; const box = $('.srbox', el), m = (v) => fmt.money(v), tab = (past ? srTable(o.label, [L('اليوم', 'Day'), L('دخل', 'In'), L('خرج', 'Out'), L('الرصيد', 'Balance')], days.map((d) => [fmt.day(d.day), m(d.in), m(d.out), m(d.balance)])) : '') + (next ? srTable(L('تقدير 13 أسبوعًا', 'Forecast of 13 weeks'), [L('الأسبوع حتى', 'Week to'), L('الأدنى', 'Lowest'), L('الأوسط', 'Middle'), L('الأعلى', 'Highest')], weeks.map((w) => [fmt.day(w.day), m(w.low), m(w.mid), m(w.high)])) : ''); if (box._h !== tab) box.innerHTML = box._h = tab;
  };

  Object.assign(app, { columns, stepsChart: steps, ladder, fader, lane, dots, gauge, aging, cashChart: cash, hatch });
})();
/* Who hands work to whom. A cable is as thick as the number of pieces that went through it today. */
(() => {
  const { app, kit, PD } = window, { fmt } = kit, { $, L, watch } = app;
  const wide = { odoo: [0, .14], bank: [0, .52], ads: [0, .98], faris: [1, .02], rania: [1, .34], huda: [1, .66], layan: [1, .98], salem: [2, .4], omar: [2, .82], you: [3, .52] };
  app.network = (el, o) => { watch(el); const W = el.clientWidth, H = el.clientHeight, tall = o.tall, rtl = document.dir === 'rtl', nw = tall ? o.nw : W < 700 ? 112 : 138, nh = tall ? 46 : 52, k = tall ? 0.62 : 0.86; if (!W) return;
    const spots = tall ? { odoo: [.18, 0], bank: [.53, 0], ads: [.85, 0], huda: [.13, 1], faris: [.38, 1], rania: [.63, 1], layan: [.88, 1], omar: [.33, 2], salem: [.7, 2], you: [.5, 3] } : wide;
    const at = (id) => { const [a, b] = spots[id]; if (tall) return [(rtl ? 1 - a : a) * W, nh / 2 + b * (H - nh) / 3]; const x = nw / 2 + a * (W - nw) / 3; return [rtl ? W - x : x, b * (H - nh) + nh / 2]; };
    const cross = tall ? 0 : 1, links = PD.handoffs.map(([a, b, n]) => ({ a, b, n, th: Math.max(2.5, n * k) })), port = {};
    ['a', 'b'].forEach((side) => Object.keys(spots).forEach((id) => { const l = links.filter((x) => x[side] === id).sort((p, q) => at(p[side === 'a' ? 'b' : 'a'])[cross] - at(q[side === 'a' ? 'b' : 'a'])[cross]); let run = -l.reduce((s, x) => s + x.th + 1.5, 0) / 2; l.forEach((x) => { port[`${side}${x.a}${x.b}`] = run + x.th / 2; run += x.th + 1.5; }); }));
    let s = ''; const lit = [], sel = o.at;
    links.forEach((l) => { const p = at(l.a), q = at(l.b), pa = port[`a${l.a}${l.b}`], pb = port[`b${l.a}${l.b}`], on = l.a === sel || l.b === sel; let d, mx, my;
      if (tall) { const x1 = p[0] + pa, y1 = p[1] + nh / 2, x2 = q[0] + pb, y2 = q[1] - nh / 2, m = (y1 + y2) / 2; d = `M${x1} ${y1}C${x1} ${m} ${x2} ${m} ${x2} ${y2}`; mx = (x1 + x2) / 2; my = m; }
      else { const f = rtl ? -1 : 1, x1 = p[0] + f * nw / 2, y1 = p[1] + pa, x2 = q[0] - f * nw / 2, y2 = q[1] + pb, m = l.a === 'faris' ? x1 + (x2 - x1) * .62 : (x1 + x2) / 2; d = `M${x1} ${y1}C${m} ${y1} ${m} ${y2} ${x2} ${y2}`; mx = (x1 + 6 * m + x2) / 8; my = (y1 + y2) / 2; }
      (on ? lit : { push: (h) => { s += h; } }).push(`<path class="cable ${on ? 'on' : 'rim'}" d="${d}" stroke-width="${l.th}"/>${on ? '' : `<path class="cable" d="${d}" stroke-width="${Math.max(0.5, l.th - 2)}"/>`}${on ? `<g class="tag"><circle cx="${mx}" cy="${my}" r="11"/><text x="${mx}" y="${my + 4}" text-anchor="middle">${l.n}</text></g>` : ''}`); });
    s += lit.join(''); if (!el._net) { el._net = 1; el.innerHTML = '<svg aria-hidden="true"></svg><div class="nodes"></div><div class="srbox"></div>'; }
    const svg = $('svg', el); svg.setAttribute('viewBox', `0 0 ${W} ${H}`); svg.innerHTML = s;
    const html = Object.keys(spots).map((id) => { const [x, y] = at(id), a = PD.agent(id), st = a && app.stateKey(a), pos = `style="width:${nw}px;height:${nh}px;transform:translate(${(x - nw / 2).toFixed(1)}px,${(y - nh / 2).toFixed(1)}px)"`, inn = id === 'you' && PD.handoffs.filter((l) => l[1] === 'you').reduce((n, l) => n + l[2], 0);
      return a ? `<button class="node ${st}" data-agent="${id}" aria-pressed="${id === sel}" ${pos}><b>${app.nodeName(id)}</b>${tall ? (st === 'stuck' || st === 'waiting' ? kit.icon(app.stateIcon[st], { size: 14 }) : '') : app.stateOf(a)}</button>` : `<span class="node ${id === 'you' ? 'you' : 'source'}" ${pos}><b>${app.nodeName(id)}</b>${inn && !tall ? `<small>${L(`وصلك ${inn} اليوم`, `${inn} reached you`)}</small>` : ''}</span>`; }).join(''), box = $('.nodes', el);
    if (el._h !== html) { const had = box.contains(document.activeElement) && document.activeElement.dataset.agent; el._h = html; box.innerHTML = html; if (had) $(`[data-agent="${had}"]`, box)?.focus(); }
    const tab = app.srTable(L('من يسلّم العمل لمن، بعدد الأعمال اليوم', 'Who hands work to whom, in pieces today'), [L('من', 'From'), L('إلى', 'To'), L('عدد', 'Pieces')], PD.handoffs.map(([a, b, n]) => [app.nodeName(a), app.nodeName(b), n])), sr = $('.srbox', el); if (sr._h !== tab) sr.innerHTML = sr._h = tab; };
})();

/* The drawings of direction C. A stream is a list of bands told by numbers only, so that any state can pass into any other. */
(() => {
  const { fmt, t, state } = kit, PD = window.PD, C = window.C, L = C.L;
  const SVG = 'http://www.w3.org/2000/svg', NUM = ['a', 'b', 'c', 'd', 'y0', 'h0', 'y1', 'h1'], ease = (p) => 1 - (1 - p) ** 3, mix = (a, b, p) => a + (b - a) * p;
  const f1 = (n) => Math.round(n * 10) / 10;
  C.make = (tag, attrs = {}, into) => { const e = document.createElementNS(SVG, tag); Object.entries(attrs).forEach(([k, v]) => e.setAttribute(k, v)); into?.append(e); return e; };
  /** One passage of numbers in at most 300 ms; under reduced motion it is there at once. */
  C.pass = (o, paint, ms = 300) => {
    cancelAnimationFrame(o._f); if (kit.still() || document.hidden) { paint(1); return; }
    const t0 = performance.now(), step = (now) => { const p = Math.min(1, Math.max(0, (now - t0) / ms)); paint(p === 1 ? 1 : ease(p)); if (p < 1) o._f = requestAnimationFrame(step); };
    paint(0); o._f = requestAnimationFrame(step);
  };

  /* The outline of a band. Straight from a to b, bent from b to c, straight from c to d. `torn` ends open; `arm` turns down at c; `fall` runs from above to below. */
  const outline = (b, X) => {
    const p = (x, y) => `${f1(X(x))} ${f1(y)}`, { a, b: q, c, d, y0, h0, y1, h1 } = b;
    if (b.kind === 'arm') { const r = 12, k = 0.5523, R = r + h0; return `M${p(a, y0)}L${p(c, y0)}C${p(c + R * k, y0)} ${p(c + R, y0 + R * (1 - k))} ${p(c + R, y0 + R)}L${p(c + R, y1)}L${p(c + r, y1)}L${p(c + r, y0 + R)}C${p(c + r, y0 + h0 + r * (1 - k))} ${p(c + r * k, y0 + h0)} ${p(c, y0 + h0)}L${p(a, y0 + h0)}Z`; }
    if (b.kind === 'join' || b.kind === 'leave') { // the phone: from the edge into the lane that runs down (c is its near side), or out of it to the edge
      const r = Math.min(12, Math.max(0, c - a)), k = 0.5523, R = r + h0, e = c + h0;
      if (b.kind === 'join') return `M${p(a, y0)}L${p(e - R, y0)}C${p(e - R + R * k, y0)} ${p(e, y0 + R * (1 - k))} ${p(e, y0 + R)}L${p(e, y1)}L${p(c, y1)}L${p(c, y0 + R)}C${p(c, y0 + h0 + r * (1 - k))} ${p(c - r + r * k, y0 + h0)} ${p(c - r, y0 + h0)}L${p(a, y0 + h0)}Z`;
      return `M${p(c, y1)}L${p(c, y0)}C${p(c, y0 + r * k)} ${p(c - r + r * k, y0 + r)} ${p(c - r, y0 + r)}L${p(a, y0 + r)}L${p(a, y0 + R)}L${p(e - R, y0 + R)}C${p(e - R + R * k, y0 + R)} ${p(e, y0 + R * k)} ${p(e, y0)}L${p(e, y1)}Z`; }
    if (b.kind === 'pipe') return `M${p(c, y0)}L${p(c + h0, y0)}L${p(c + h1, y1)}L${p(c, y1)}Z`;
    if (b.kind === 'fall') { const k = (q + c) / 2, z = (y, x) => `${f1(X(x))} ${f1(y)}`; return `M${z(a, y0)}L${z(q, y0)}C${z(k, y0)} ${z(k, y1)} ${z(c, y1)}L${z(d, y1)}L${z(d, y1 + h1)}L${z(c, y1 + h1)}C${z(k, y1 + h1)} ${z(k, y0 + h0)} ${z(q, y0 + h0)}L${z(a, y0 + h0)}Z`; }
    const k = (q + c) / 2, end = b.kind === 'torn' ? [0.18, 0.36, 0.52, 0.7, 0.86].map((s, i) => `L${p(d + (i % 2 ? 7 : -9), y1 + h1 * s)}`).join('') : '';
    return `M${p(a, y0)}L${p(q, y0)}C${p(k, y0)} ${p(k, y1)} ${p(c, y1)}L${p(d, y1)}${end}L${p(d, y1 + h1)}L${p(c, y1 + h1)}C${p(k, y1 + h1)} ${p(k, y0 + h0)} ${p(q, y0 + h0)}L${p(a, y0 + h0)}Z`;
  };
  /** Points on the middle line of a band, for a piece that travels it. `at` says where in its thickness it swims. */
  const along = (b, X, at = 0.5, n = 16) => {
    const lead = b.b - b.a, bend = b.c - b.b, tail = b.d - b.c, all = lead + bend + tail || 1, k = (b.b + b.c) / 2;
    return Array.from({ length: n + 1 }, (_, i) => { let s = i / n * all, x, y; const h = mix(b.h0, b.h1, i / n) * at;
      if (s <= lead) { x = b.a + s; y = b.y0; } else if (s <= lead + bend) { const u = (s - lead) / bend, v = 1 - u; x = v ** 3 * b.b + 3 * v * v * u * k + 3 * v * u * u * k + u ** 3 * b.c; y = (v ** 3 + 3 * v * v * u) * b.y0 + (3 * v * u * u + u ** 3) * b.y1; } else { x = b.c + s - lead - bend; y = b.y1; }
      return b.kind === 'fall' ? [X(y + h), x] : [X(x), y + h]; });
  };

  C.Flow = class {
    constructor(host, name) {
      this.host = host; host.classList.add('flow'); host.innerHTML = `<svg aria-hidden="true"><defs><pattern id="${name}-h" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="3.5" height="8"/></pattern><pattern id="${name}-r" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)" class="red"><rect width="3.5" height="8"/></pattern></defs><g></g></svg><div class="over"></div>`;
      this.name = name; this.svg = host.firstChild; this.g = this.svg.querySelector('g'); this.over = host.lastChild; this.at = new Map(); this.els = new Map(); this.labs = new Map(); this.spot = new Map();
      host.addEventListener('pointerover', (e) => { const id = e.target.closest('[data-band]')?.dataset.band; if (e.pointerType === 'mouse') this.point(id || null); });
      host.addEventListener('pointerleave', () => this.point(null));
      host.addEventListener('focusin', (e) => this.point(e.target.closest('[data-band]')?.dataset.band || null)); host.addEventListener('focusout', () => this.point(null));
    }
    /** The path that is pointed at, or chosen, stays; the rest steps back. */
    point(id) { this.over_ = id; this.light(); }
    choose(id) { this.chosen = id; this.light(); }
    light() { const id = this.over_ || this.chosen; this.host.classList.toggle('some', !!id && [...this.els.values()].some((e) => e._w?.includes(id))); this.els.forEach((e) => e.classList.toggle('on', !!id && !!e._w?.includes(id))); this.labs.forEach((e) => e.classList.toggle('on', !!id && !!e._w?.includes(id))); }
    X(x) { return C.rtl() && !this.m.fixed ? this.m.w - x : x; }
    draw(m, animate = true) {
      if (this.m && this.m.w !== m.w) this.stop(); const X = (x) => this.X(x); this.m = m; this.host.style.height = `${m.h}px`; this.svg.setAttribute('viewBox', `0 0 ${m.w} ${m.h}`); this.svg.setAttribute('width', m.w); this.svg.setAttribute('height', m.h);
      const goal = new Map(m.bands.map((b) => [b.id, b])), from = new Map(), shut = (b) => ({ ...b, y0: b.y0 + b.h0 / 2, h0: 0, y1: b.y1 + b.h1 / 2, h1: 0 });
      this.at.forEach((b, id) => { from.set(id, b); if (!goal.has(id)) goal.set(id, { ...shut(b), gone: true }); });
      goal.forEach((b, id) => {
        if (!from.has(id)) from.set(id, shut(b));
        let e = this.els.get(id); if (!e) { e = C.make('path', {}, this.g); this.els.set(id, e); }
        if (!b.gone) { e.setAttribute('class', `band ${b.cls || ''}`); e._w = b.with || [id]; e.style.fill = b.hatch ? `url(#${this.name}-${b.hatch})` : ''; if (b.do) { e.dataset.do = b.do; e.dataset.band = b.with?.[0] || id; } else { delete e.dataset.do; delete e.dataset.band; } }
      });
      m.bands.forEach((b) => this.g.append(this.els.get(b.id)));
      const seen = new Set();
      m.labels.forEach((l) => {
        seen.add(l.id); let e = this.labs.get(l.id); const tag = l.do ? 'BUTTON' : 'DIV';
        if (e && e.tagName !== tag) { e.remove(); this.labs.delete(l.id); this.spot.delete(l.id); e = null; }
        if (!e) { e = document.createElement(tag); if (l.do) e.type = 'button'; this.over.append(e); this.labs.set(l.id, e); if (animate && !kit.still()) e.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 }); }
        e.className = `lab ${l.cls || ''}`; e._w = l.with || []; if (l.do) { e.dataset.do = l.do; if (l.with) e.dataset.band = l.with[0]; } if (l.say) e.setAttribute('aria-label', l.say); else e.removeAttribute('aria-label');
        e.style.width = l.w ? `${f1(l.w)}px` : ''; e.style.height = l.h ? `${f1(l.h)}px` : ''; C.put(e, l.html);
      });
      m.labels.forEach((l) => this.over.append(this.labs.get(l.id)) );
      this.labs.forEach((e, id) => { if (!seen.has(id)) { e.remove(); this.labs.delete(id); this.spot.delete(id); } });
      const spots = new Map(m.labels.map((l) => [l.id, [this.spot.get(l.id) || [l.x, l.y], [l.x, l.y]]])), side = C.rtl() && !m.fixed ? -1 : 1;
      const paint = (p) => {
        goal.forEach((b, id) => { const s = from.get(id), n = { ...b }; if (p < 1) NUM.forEach((k) => { n[k] = mix(s[k], b[k], p); }); this.at.set(id, n); this.els.get(id).setAttribute('d', outline(n, X)); });
        spots.forEach(([a, b], id) => { const at = [mix(a[0], b[0], p), mix(a[1], b[1], p)]; this.spot.set(id, at); this.labs.get(id).style.transform = `translate(${f1(at[0] * side)}px,${f1(at[1])}px)`; });
        if (p === 1) goal.forEach((b, id) => { if (b.gone) { this.els.get(id).remove(); this.els.delete(id); this.at.delete(id); } });
      };
      if (animate && this.at.size) C.pass(this, paint); else { cancelAnimationFrame(this._f); paint(1); }
      this.light();
    }
    /** `n` pieces run a band once and are gone. They are as many as the data says. */
    run(id, n, wait = 0, { ms = 900, cls = '' } = {}) {
      const b = this.at.get(id); if (!b || !n || kit.still() || document.hidden) return 0;
      const gap = Math.min(70, 700 / n);
      for (let i = 0; i < n; i++) {
        const e = document.createElement('i'); e.className = `pc ${cls}`; e.setAttribute('aria-hidden', 'true'); this.host.append(e);
        const way = along(b, (x) => this.X(x), n === 1 ? 0.5 : 0.2 + 0.6 * ((i * 0.618) % 1));
        e.animate(way.map(([x, y], j) => ({ transform: `translate(${f1(x - 4)}px,${f1(y - 4)}px)`, opacity: j === 0 || j === way.length - 1 ? 0 : 1 })), { duration: ms, delay: wait + i * gap, easing: 'linear', fill: 'both' }).finished.then(() => e.remove(), () => e.remove());
      }
      return wait + n * gap + ms;
    }
    stop() { this.host.querySelectorAll('.pc').forEach((e) => e.remove()); }
    /** Where a band stands on the screen, for a detail that grows out of it. */
    rect(id) { const e = [...this.els.values()].find((x) => x._w?.includes(id)); return e?.getBoundingClientRect(); }
  };

  /** A course of columns, one for each month. The finger or the pointer goes along it, the arrows do too, and a press opens what lies under it.
      Time runs from left to right in both languages. data: {label, v, plan, partial, on, id} */
  C.course = (host, { data, h = 88, f = 'money', open, line, start }) => {
    let at = start ?? data.length - 1; const top = Math.max(...data.map((d) => Math.max(d.v || 0, d.plan || 0)), 0), low = Math.min(...data.map((d) => d.v || 0), 0), span = top - low || 1;
    const W = 100 / data.length, Y = (v) => (top - v) / span * h;
    host.className = 'course'; host.dir = 'ltr';
    host.innerHTML = `<p class="read" dir="${C.rtl() ? 'rtl' : 'ltr'}"></p><div class="cols" tabindex="0" role="slider" aria-label="${line}" aria-valuemin="0" aria-valuemax="${data.length - 1}" style="height:${h}px">${data.map((d, i) => { const v = d.v; return `<span class="col ${d.on === false ? 'dim' : ''} ${v === null ? 'none' : v < 0 ? 'neg' : ''} ${d.partial ? 'part' : ''}" data-i="${i}" style="inset-inline-start:${f1(W * i)}%;width:${f1(W * 100) / 100}%"><b style="top:${f1(v === null ? Y(0) - 14 : Y(Math.max(0, v)))}px;height:${f1(v === null ? 14 : Math.max(1.5, Math.abs(v) / span * h))}px"></b>${d.plan ? `<u style="top:${f1(Y(d.plan))}px"></u>` : ''}</span>`; }).join('')}<s style="top:${f1(Y(0))}px"></s></div>${C.table(line, [L('الشهر', 'Month'), L('القيمة', 'Value'), ...(data[0].plan ? [L('الخطة', 'Plan')] : [])], data.map((d) => [d.label, C.fig('', d.v, f), ...(d.plan ? [C.fig('', d.plan, f)] : [])]))}`;
    const cols = host.querySelector('.cols'), read = host.querySelector('.read'), all = [...host.querySelectorAll('.col')];
    const say = (i) => { if (all[at]) all[at].classList.remove('at'); at = i; const d = data[i]; all[i].classList.add('at'); C.put(read, `<span>${d.label}</span>${C.fig('v', d.v, f)}${d.plan ? `<span class="soft">${L('الخطة', 'plan')} ${C.fig('p', d.plan, f)}</span>` : ''}${d.partial ? `<span class="soft">${d.partial}</span>` : ''}`); cols.setAttribute('aria-valuenow', i); cols.setAttribute('aria-valuetext', read.textContent); };
    const which = (e) => { const r = cols.getBoundingClientRect(); return Math.max(0, Math.min(data.length - 1, Math.floor((e.clientX - r.left) / r.width * data.length))); };
    cols.addEventListener('pointermove', (e) => { const i = which(e); if (i !== at && (e.pointerType === 'mouse' || e.buttons)) { say(i); if (e.pointerType !== 'mouse') kit.buzz(4); } });
    cols.addEventListener('pointerdown', (e) => say(which(e)));
    cols.addEventListener('click', (e) => open?.(which(e), cols));
    cols.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') say(start ?? data.length - 1); });
    cols.addEventListener('keydown', (e) => { const s = { ArrowRight: 1, ArrowLeft: -1, ArrowUp: 1, ArrowDown: -1 }[e.key]; if (s) { e.preventDefault(); say(Math.max(0, Math.min(data.length - 1, at + s))); } else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open?.(at, cols); } });
    say(at);
  };
  /** Fills every place that asks for a course by name: net:scope, plan:scope, customer:id */
  C.courses = (root, open) => root.querySelectorAll('[data-course]').forEach((e) => {
    const [what, id] = e.dataset.course.split(':'), long = C.monthName, n = C.period().months;
    if (what === 'net') C.course(e, { h: +e.dataset.h || 72, line: L('صافي الربح لكل شهر', 'Net profit of each month'), open: (i) => open(`month:${i}`), data: PD.course(id).map((d, i) => ({ label: long(d.month), v: d.net, partial: d.partial ? (d.net === null ? L('تكاليفه لم تصل', 'costs have not arrived') : L('بلا دانة', 'without Dana')) : '', on: i >= 24 - n || !e.dataset.lead ? undefined : false })) });
    if (what === 'plan') C.course(e, { h: +e.dataset.h || 150, line: L('إيراد كل شهر بجانب خطته', 'Revenue of each month beside its plan'), open: (i) => open(`month:${i + (e.dataset.last ? 12 : 0)}`), data: PD.course(id).slice(e.dataset.last ? 12 : 0).map((d, i, l) => ({ label: long(d.month), v: d.revenue, plan: d.plan, on: i >= l.length - n ? undefined : false })) });
    if (what === 'customer') { const c = PD.customers.find((x) => x.id === id), months = PD.course('all').slice(12); C.course(e, { h: 64, line: L('ما اشتراه كل شهر', 'What they bought each month'), data: c.course.map((v, i) => ({ label: long(months[i].month), v })) }); }
  });

  /** The river of cash. The balance is its water line, what came in stands on it and what went out hangs under it, all on one scale; ahead of today its banks widen.
      `tall` lets the days run downward, for the phone. Time and amounts never turn around with the language. */
  C.River = class {
    constructor(host, tall) {
      this.host = host; this.tall = tall; host.classList.add('river'); host.dir = 'ltr';
      host.innerHTML = `<svg aria-hidden="true"><defs><pattern id="rv" width="9" height="9" patternUnits="userSpaceOnUse" patternTransform="rotate(${tall ? 135 : 45})"><rect width="9" height="9" class="wa"/><rect width="2" height="9" class="wb"/></pattern></defs>${['grid', 'bank', 'mid', 'in', 'out', 'line', 'now'].map((c) => `<path class="r-${c}"></path>`).join('')}</svg><div class="over"></div><b class="hair"></b>`;
      this.p = Object.fromEntries([...host.querySelectorAll('path')].map((e) => [e.getAttribute('class').slice(2), e])); this.svg = host.firstChild; this.over = host.querySelector('.over'); this.hair = host.lastChild;
    }
    goal(scope, days) {
      const list = PD.cashOf(scope, 90), ahead = PD.cashAhead(scope), bal = [list[0].balance - list[0].in - list[0].out, ...list.map((d) => d.balance)], seen = list.slice(-days);
      let lo = Math.min(...ahead.map((w) => w.low), ...seen.map((d, i) => bal[90 - days + i] + d.out)), hi = Math.max(...ahead.map((w) => w.high), ...seen.map((d, i) => bal[90 - days + i] + d.in)); const pad = (hi - lo) * 0.05; lo -= pad; hi += pad;
      return { n: days, lo, hi, in: list.map((d) => d.in), out: list.map((d) => -d.out), bal, low: ahead.map((w) => w.low), mid: ahead.map((w) => w.mid), high: ahead.map((w) => w.high) };
    }
    set(box, scope, days, animate = true) {
      this.box = box; this.scope = scope; this.days = days; const to = this.goal(scope, days), from = this.s;
      this.host.style.height = `${this.tall ? box.long : box.wide}px`; this.svg.setAttribute('width', this.tall ? box.wide : box.long); this.svg.setAttribute('height', this.tall ? box.long : box.wide);
      const step = 10 ** Math.floor(Math.log10((to.hi - to.lo) / 3)), unit = [1, 2, 5, 10].map((k) => k * step).find((u) => (to.hi - to.lo) / u <= (this.tall ? 4 : 6)); this.ticks = []; for (let v = Math.ceil(to.lo / unit) * unit; v < to.hi; v += unit) this.ticks.push(v);
      const list = PD.cashOf(scope, 90), marks = []; list.forEach((d, i) => { if (i < 90 - days) return; const k = d.day.getUTCDate(); if (i === 89 || (days === 30 ? k % 5 === 0 && i < 86 : (k === 1 || k === 15) && i < 84)) marks.push([i, i === 89 ? L('اليوم', 'Today') : fmt.day(d.day, { day: 'numeric', month: 'short' })]); });
      const weeks = PD.cashAhead(scope).map((w, i, l) => [i, w.day]).filter(([i, d], j, l) => j === 0 || d.getUTCMonth() !== l[j - 1][1].getUTCMonth()).map(([i, d]) => [i, fmt.month(d, { month: 'short', year: d.getUTCMonth() === 0 ? 'numeric' : undefined })]);
      this.over.innerHTML = [...this.ticks.map((v) => `<span class="tick" data-v="${v}">${fmt.run(fmt.plain(v))}</span>`), ...marks.map(([i, x]) => `<span class="when ${i === 89 ? 'now' : ''}" data-d="${i}" dir="auto">${x}</span>`), ...weeks.map(([i, x]) => `<span class="when wk" data-w="${i}" dir="auto">${x}</span>`)].join('');
      const paint = (p) => { const s = (this.s = p === 1 || !from ? to : Object.fromEntries(Object.entries(to).map(([k, v]) => [k, Array.isArray(v) ? v.map((x, i) => mix(from[k][i], x, p)) : mix(from[k], v, p)]))); this.paint(s); };
      if (animate && from) C.pass(this, paint); else paint(1);
      this.mark(this.on ?? 89);
    }
    /** Where a day, a week and an amount stand: u along time, v across it. */
    U(i) { const { from, now } = this.box; return now - (90 - i) * (now - from) / this.s.n; }
    W(i) { const { now, to } = this.box; return now + (i + 1) * (to - now) / 13; }
    V(x) { const { lo, hi } = this.s, { pad0, pad1, wide } = this.box, k = (x - lo) / (hi - lo); return this.tall ? pad0 + k * (wide - pad0 - pad1) : wide - pad1 - k * (wide - pad0 - pad1); }
    paint(s) {
      const T = this.tall, q = (u, v) => (T ? `${f1(v)} ${f1(u)}` : `${f1(u)} ${f1(v)}`), cw = this.U(1) - this.U(0), g = cw > 8 ? 1.5 : 0.6; let ins = '', outs = '', line = '';
      for (let i = Math.max(0, Math.floor(90 - s.n - 1)); i < 90; i++) { const u = this.U(i), e = u + cw, z = this.V(s.bal[i]), a = this.V(s.bal[i] + s.in[i]), b = this.V(s.bal[i] - s.out[i]); if (u < this.box.from - 1) continue;
        ins += `M${q(u, z)}L${q(u, a)}L${q(e - g, a)}L${q(e - g, z)}Z`; outs += `M${q(u, z)}L${q(u, b)}L${q(e - g, b)}L${q(e - g, z)}Z`; line += `${line ? 'L' : 'M'}${q(u, z)}L${q(e, z)}`; }
      const now = this.box.now, w0 = this.V(s.bal[90]); line += `L${q(now, w0)}`;
      const set = (k, d) => this.p[k].setAttribute('d', d);
      set('in', ins); set('out', outs); set('line', line);
      set('bank', `M${q(now, w0)}${s.high.map((x, i) => `L${q(this.W(i), this.V(x))}`).join('')}${[...s.low].reverse().map((x, i) => `L${q(this.W(12 - i), this.V(x))}`).join('')}Z`);
      set('mid', `M${q(now, w0)}${s.mid.map((x, i) => `L${q(this.W(i), this.V(x))}`).join('')}`);
      set('now', `M${q(now, this.box.pad0 - (T ? 0 : 8))}L${q(now, this.box.wide - (T ? 0 : this.box.pad1 - 6))}`);
      set('grid', this.ticks.map((v) => `M${q(this.box.from, this.V(v))}L${q(this.box.to, this.V(v))}`).join(''));
      this.over.querySelectorAll('span').forEach((e) => { const { v, d, w } = e.dataset, x = v ? this.V(+v) : (d ? this.U(+d) + cw / 2 : this.W(+w)); e.style.transform = T ? (v ? `translate(${f1(x)}px,0) translateX(-50%)` : `translate(8px,${f1(x)}px) translateY(-50%)`) : v ? `translate(12px,${f1(x)}px) translateY(-100%)` : `translate(${f1(x)}px,${this.box.wide - 22}px) translateX(-50%)`; e.style.visibility = d && this.U(+d) < this.box.from ? 'hidden' : ''; });
    }
    /** 0 to 89 are days, 90 to 102 the weeks ahead. */
    which(x, y) { const r = this.host.getBoundingClientRect(), u = this.tall ? y - r.top : x - r.left; return u <= this.box.now ? Math.max(90 - this.days, Math.min(89, Math.floor(90 - (this.box.now - u) / (this.box.now - this.box.from) * this.days))) : 90 + Math.max(0, Math.min(12, Math.round((u - this.box.now) / (this.box.to - this.box.now) * 13) - 1)); }
    mark(i) { this.on = i; this.hair.hidden = i === 89; const cw = this.U(1) - this.U(0), u = i < 90 ? this.U(i) + cw / 2 : this.W(i - 90); this.hair.style.transform = this.tall ? `translate(0,${f1(u)}px)` : `translate(${f1(u)}px,0)`; }
    facts(i) { if (i < 90) { const d = PD.cashOf(this.scope, 90)[i]; return { when: i === 89 ? L('اليوم', 'Today') : fmt.day(d.day), in: d.in, out: d.out, balance: d.balance, do: `day:${i}` }; } const w = PD.cashAhead(this.scope)[i - 90]; return { when: L(`أسبوع ${fmt.day(w.day)}`, `Week of ${fmt.day(w.day)}`), low: w.low, mid: w.mid, high: w.high, do: `week:${i - 90}` }; }
  };
  C.cashTable = (scope, days) => C.table(L(`النقد يومًا بيوم، ${PD.currency}`, `Cash day by day, ${PD.currency}`), [L('اليوم', 'Day'), L('دخل', 'In'), L('خرج', 'Out'), L('الرصيد', 'Balance')], PD.cashOf(scope, days).map((d) => [C.day(d.day), C.say(d.in), C.say(d.out), C.say(d.balance)])) + C.table(L(`ثلاثة عشر أسبوعًا، توقع، ${PD.currency}`, `Thirteen weeks, forecast, ${PD.currency}`), [L('الأسبوع', 'Week'), L('الأقل', 'Low'), L('الوسط', 'Middle'), L('الأعلى', 'High')], PD.cashAhead(scope).map((w) => [C.day(w.day), C.say(w.low), C.say(w.mid), C.say(w.high)]));

  /** Beside every drawing stands its table, for whoever listens instead of looking. */
  C.tableBy = (anchor, html) => { if (!anchor) return; let e = anchor.nextElementSibling; if (!e?.classList.contains('srt')) { e = document.createElement('div'); e.className = 'srt'; anchor.after(e); } C.put(e, html); };
  C.moneyTable = () => { const m = C.money(); return C.table(L(`مجرى المال، ${PD.currency}`, `The stream of money, ${PD.currency}`), [L('البند', 'Item'), L('المبلغ', 'Amount'), L('الجهة', 'Side')], [...m.ins.map((x) => [t(PD.company(x.id).short), C.say(x.revenue), x.lacking ? L(`داخل، منه ${C.say(x.lacking)} بلا تكلفة معروفة`, `In, ${C.say(x.lacking)} of it without known costs`) : L('داخل', 'In')]), ...(m.loss ? [[L('خسارة', 'Loss'), C.say(m.loss), L('ما صُرف فوق ما بيع', 'Spent beyond the sales')]] : []), ...m.outs.map((x) => [x.name, C.say(x.v), x.id === 'net' ? L('الباقي', 'What is left') : L('خارج', 'Out')]), ...(m.over ? [[L('متأخر فوق 90 يومًا', 'Over 90 days late'), C.say(m.over), L('لم يدخل', 'Not in yet')]] : [])]); };
  C.agesTable = () => { const l = PD.agingOf(state.scope), all = C.sum(l, (a) => a.value); return C.table(L(`المستحق حسب عمره، ${PD.currency}`, `What is owed by its age, ${PD.currency}`), [L('العمر', 'Age'), L('المبلغ', 'Amount'), L('من الكل', 'Of all')], l.map((a) => [t(a.name), C.say(a.value), fmt.share(a.value / all)])); };
  C.stepsTable = () => { const l = PD.steps(state.scope, state.period); return l ? C.table(L(`من الإيراد إلى صافي الربح، ${PD.currency}`, `From revenue to net profit, ${PD.currency}`), [L('الخطوة', 'Step'), L('المبلغ', 'Amount')], l.map((x) => [t(x.name), C.say(x.value)])) : ''; };

  /* The numbers of the stream of money: what comes in by company, what goes out by kind. Web and phone place them, each in its way. */
  C.money = () => {
    const s = state.scope, now = C.figures().now, over = PD.agingOf(s)[3].value;
    const ins = PD.companies.filter((c) => s === 'all' || c.id === s).map((c) => { const n = C.figures(c.id).now; return { id: c.id, known: n.knownRevenue, lacking: C.sum([n.revenue, -n.knownRevenue]), revenue: n.revenue, net: n.net, margin: n.margin, spent: n.spent, cost: n.cost, change: C.figures(c.id).change('revenue') }; });
    const known = now.net !== null, loss = known && now.net < 0 ? -now.net : 0;
    const outs = [{ id: 'cost', name: L('تكلفة المبيعات', 'Cost of sales'), v: now.cost }, ...PD.expenseKinds.map((k) => ({ id: k.id, name: t(k.name), v: known ? now.spent[k.id] : null })), ...(loss ? [] : [{ id: 'net', name: L('صافي الربح', 'Net profit'), v: now.net }])];
    return { ins, outs, loss, over, known, group: now.knownRevenue, revenue: now.revenue, share: (v) => v / now.knownRevenue };
  };
})();

/* The other three pages of the web: the river of cash, the ages of what is owed, the work between the agents. Each has its own drawing and its own shape. */
(() => {
  const { state, t, esc, fmt, icon } = kit, PD = window.PD, C = window.C, P = window.CP, L = C.L, $ = (s, r = document) => r.querySelector(s);

  /* ---- finance ---- */
  /** Revenue to net profit as a bed that narrows: green is what is left, on it the step that has just been taken off. Follows the reading direction. */
  const stepsModel = (w) => {
    const list = PD.steps(state.scope, state.period), H = 250, base = 206, e = 32, cw = (w - 2 * e) / (list?.length || 1), bands = [], labels = []; if (!list) return null;
    const low = Math.min(0, list.at(-1).value), k = (base - 34) / (list[0].value - low), Y = (v) => 34 + (list[0].value - v) * k; let left = 0;
    list.forEach((s, i) => {
      const a = e + i * cw, d = a + cw + 0.6, last = i === list.length - 1, was = left; left = s.total ? s.value : left + s.value; const keep = Math.max(0, left), flat = (id, y, h, cls, more) => bands.push({ id, cls, a, b: a, c: d, d, y0: y, h0: h, y1: y, h1: h, do: what, with: [s.id], ...more });
      const what = s.id === 'lacking' ? 'open:lacking' : `open:cost:${s.id}`;
      flat(`k-${s.id}`, Y(keep), Math.max(0, keep * k), s.total ? 'deep' : 'k1'); if (!s.total) flat(`f-${s.id}`, Y(was), (Math.max(0, was) - keep) * k, s.unknown ? 'torn' : 'out', s.unknown ? { hatch: 'h' } : {});
      if (left < 0) flat(`n-${s.id}`, Y(0), -left * k, 'red');
      labels.push({ id: `v-${s.id}`, x: a, y: Math.max(0, Y(s.total ? keep : Math.max(0, was)) - 28), w: cw, do: what, with: [s.id], cls: `step ${s.total ? 'total' : ''} ${i > 0 && s.total && !last ? '' : ''}`, html: C.fig('v', s.value, 'bare') }, { id: `n-${s.id}`, x: a, y: base + 8, w: cw, cls: `step name ${s.total ? 'total' : ''}`, html: `<span>${t(s.name)}</span>` });
    });
    bands.push({ id: 'base', cls: 'edge', a: e, b: e, c: w - e, d: w - e, y0: Y(0), h0: 1.5, y1: Y(0), h1: 1.5 });
    return { w, h: H, bands, labels };
  };
  P.finance = {
    html: () => `<section class="head"><div><h1 class="find long"></h1><p class="beside"></p></div></section>
      <section class="wide"><div class="gauge" aria-live="off"></div><div id="river" tabindex="0" role="slider" aria-label="${L('النقد يومًا بيوم ثم 13 أسبوعًا. الأسهم تنقلك، وEnter يفتح السجلات', 'Cash day by day, then 13 weeks. Arrows move, Enter opens the records')}" aria-valuemin="0" aria-valuemax="102"></div><div class="keys"></div><div id="rtable"></div></section>
      <section class="wide"><div class="row-head pad"><h2>${L('من الإيراد إلى صافي الربح', 'From revenue to net profit')}</h2><p class="when2"></p></div><div id="steps"></div><div id="nosteps"></div></section>
      <div class="two even"><section><div class="row-head"><h2>${L('الفعلي والخطة في 24 شهرًا', 'Actual and plan over 24 months')}</h2><p><i class="key g1"></i>${L('الإيراد', 'Revenue')} <i class="key ln"></i>${L('الخطة', 'Plan')}</p></div><div data-course="plan:all" data-h="190"></div></section><section><div class="row-head"><h2>${L('من بلغ خطته', 'Who reached the plan')}</h2><p class="when3"></p></div><div id="plan"></div></section></div>`,
    make() {
      const host = $('#river'); this.river = new C.River(host); this.flow = new C.Flow($('#steps'), 's'); this.at = 89;
      host.addEventListener('pointermove', (e) => this.go(this.river.which(e.clientX, e.clientY))); host.addEventListener('pointerleave', () => this.go(P.sel()?.kind === 'day' ? +P.sel().id : 89));
      host.addEventListener('click', (e) => { this.go(this.river.which(e.clientX, e.clientY)); P.open(this.river.facts(this.at).do, host); });
      host.addEventListener('keydown', (e) => { const s = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (s) { e.preventDefault(); this.go(Math.max(90 - C.days(), Math.min(102, this.at + s))); } if (e.key === 'Enter') P.open(this.river.facts(this.at).do, host); });
    },
    go(i) { this.at = i; this.river.mark(i); const f = this.river.facts(i), host = $('#river'); C.put($('.gauge'), `<strong>${f.when}</strong>${f.balance === undefined ? `<span><i class="key ah"></i>${L('المتوقع بين', 'Expected between')} ${C.fig('lo', f.low)} ${L('و', 'and')} ${C.fig('hi', f.high)}</span><span>${L('الوسط', 'Middle')} ${C.fig('md', f.mid)}</span>` : `<span><i class="key g1"></i>${L('دخل', 'In')} ${C.fig('in', f.in)}</span><span><i class="key o"></i>${L('خرج', 'Out')} ${C.fig('out', f.out)}</span><span><i class="key ln"></i>${L('الرصيد', 'Balance')} ${C.fig('bal', f.balance)}</span>`}`); host.setAttribute('aria-valuenow', i); host.setAttribute('aria-valuetext', $('.gauge').textContent); },
    fill(animate) {
      C.put($('.find'), C.finding.finance()); C.put($('.beside'), C.beside.finance()); this.sized(animate); this.at = 89; this.go(89); C.frames(animate, [() => {
      C.put($('.keys'), `<span>${L(`يومًا بيوم، آخر ${C.days()} يومًا`, `Day by day, the last ${C.days()} days`)}</span><span>${L('المحور لا يبدأ من الصفر: يُظهر مدى الحركة', 'The axis does not start at zero: it shows the range of movement')}</span><span><i class="key ah"></i>${L('13 أسبوعًا قادمة، توقع يتسع', '13 weeks ahead, a forecast that widens')}</span>`); }, () => C.put($('#rtable'), C.cashTable(state.scope, C.days())), () => {
      const p = t(C.period().name); $('.when2').textContent = p; $('.when3').textContent = p; const none = !PD.steps(state.scope, state.period); $('#steps').hidden = none; C.tableBy($('#steps'), C.stepsTable());
      C.put($('#nosteps'), none ? `<div class="gap"><p><strong>${L('خطوات الربح تنتظر تكاليف دانة لشهر ديسمبر.', 'The steps to profit wait for the December costs of Dana.')}</strong> ${L('الإيراد وحده معروف:', 'Only the revenue is known:')} ${C.fig('r', C.figures().now.revenue)}. ${C.sourceSays()}.</p><button type="button" class="b" data-do="retry" ${C.source.busy ? 'aria-busy="true"' : ''}>${C.source.busy ? L('يحاول الآن', 'Trying') : L('أعد المحاولة', 'Try again')}</button></div>` : '');
      const co = $('[data-course]', $('.two')); co.dataset.course = `plan:${state.scope}`; C.courses($('.two'), P.open); }, () => {
      const list = (state.scope === 'all' ? ['all', ...PD.companies.map((c) => c.id)] : [state.scope]).map((id) => [id, C.figures(id).now]);
      C.put($('#plan'), `<table><thead><tr><th>${L('الشركة', 'Company')}</th><th class="num">${L('الإيراد', 'Revenue')}</th><th class="num">${L('الخطة', 'Plan')}</th><th class="num">${L('الفرق', 'Difference')}</th></tr></thead><tbody>${list.map(([id, n]) => { const d = C.sum([n.revenue, -n.plan]); return `<tr class="${id === 'all' ? 'lead' : ''}"><td>${id === 'all' ? L('المجموعة', 'The group') : `<button type="button" class="tx" data-do="open:company:${id}">${C.short(id)}</button>`}</td><td class="num">${C.fig(`r-${id}`, n.revenue, 'bare')}</td><td class="num">${C.fig(`p-${id}`, n.plan, 'bare')}</td><td class="num ${d < 0 ? 'down' : 'up'}">${C.fig(`d-${id}`, d, 'bare')}</td></tr>`; }).join('')}</tbody></table>`); }]);
    },
    sized(animate) { const w = P.wide(); this.river.set({ from: 64, now: Math.round(w * 0.7), to: w, wide: 384, long: w, pad0: 14, pad1: 34 }, state.scope, C.days(), animate); const m = stepsModel(w); if (m) this.flow.draw(m, animate); return true; },
    band: (kind, id) => (kind === 'cost' || kind === 'lacking' ? id || 'lacking' : null),
  };

  /* ---- customers ---- */
  /** All that is owed enters as one channel. Each age turns off at its place and runs down to the register; what is over 90 days old stands before a dam. */
  const agesModel = (w) => {
    const last = Math.min(w * 0.86, w - 184), f = w < 1180 ? 'bare' : 'money', list = PD.agingOf(state.scope), all = C.sum(list, (a) => a.value), k = 126 / all, H = 206, turn = [0.25, 0.47, 0.665], bands = [], labels = [], over = [3, 2, 1, 0]; let y = 0; const tops = {};
    over.forEach((i) => { tops[i] = y; y += list[i].value * k; });
    over.forEach((i) => { const h = list[i].value ? Math.max(1, list[i].value * k) : 0, x = turn[i] ? w * turn[i] : last; bands.push(i === 3 ? { id: 'g3', cls: 'red', a: 0, b: x, c: x, d: x, y0: 0, h0: h, y1: 0, h1: h, do: 'stage:3', with: ['g3'] } : { id: `g${i}`, kind: 'arm', cls: `k${i}`, a: 0, b: x, c: x, d: x, y0: tops[i], h0: h, y1: H, h1: h, do: `stage:${i}`, with: [`g${i}`] }); });
    if (list[3].value) bands.push({ id: 'dam', cls: 'edge', a: last, b: last, c: last + 6, d: last + 6, y0: -7, h0: list[3].value * k + 14, y1: -7, h1: list[3].value * k + 14, with: ['g3'] });
    labels.push({ id: 'all', x: 32, y: tops[0] + 10, cls: 'on-band age', do: 'stage:', with: ['all'], html: `<span>${L('كل المستحق', 'All that is owed')}</span>${C.fig('v', all)}` });
    if (list[1].value * k > 22) labels.push({ id: 'late', x: w * 0.25 + list[0].value * k + 34, y: tops[1] + list[1].value * k / 2 - 12, cls: 'on-band one', html: `${L('المتأخر', 'Late')} ${C.fig('v', C.sum(list.slice(1), (a) => a.value), 'short')}` });
    list.forEach((a, i) => { const h = a.value * k, x = i === 3 ? last + 20 : w * turn[i] + 12 + h + 14; labels.push({ id: `l${i}`, x, y: i === 3 ? -6 : 126, do: `stage:${i}`, with: [`g${i}`], cls: `age ${i === 3 && a.value ? 'old' : ''}`, html: `<span>${t(a.name)}</span>${C.fig('v', a.value, f)}<small>${C.fig('s', a.value / all, 'share')}</small>` }); });
    return { w, h: H, bands, labels };
  };
  const cols = () => [['name', L('العميل', 'Customer'), (c) => t(c.name)], ['company', L('الشركة', 'Company'), (c) => C.short(c.company)], ['owed', L('المستحق، KWD', 'Owed, KWD'), (c) => c.owed, 1], ['aging', L('أعماره', 'Its ages'), (c) => c.aging[3] / c.owed], ['late', L('المتأخر، KWD', 'Late, KWD'), (c) => c.late, 1], ['days', L('أيام التأخر', 'Days late'), (c) => c.days, 1], ['bought', L('اشترى في 12 شهرًا', 'Bought in 12 months'), (c) => c.bought, 1], ['state', L('الحالة', 'State'), (c) => ['fine', 'watch', 'late'].indexOf(c.state)]];
  P.customers = {
    q: '', only: '', stage: '', by: 'owed', down: true,
    html: () => `<section class="head"><div><h1 class="find long"></h1></div></section><section class="wide ages-draw"><div id="ages"></div></section>
      <section class="reg"><div class="bar"><label class="field">${icon('search', { size: 18 })}<input type="search" placeholder="${L('اسم أو رقم', 'A name or a number')}" aria-label="${L('ابحث في العملاء', 'Search the customers')}"></label><div class="seg s-st" role="group" aria-label="${L('الحالة', 'State')}"><i class="mark"></i></div><div class="picked"></div><p class="tally" role="status"></p></div><div id="reg"></div></section>`,
    holds: () => true,
    make() { this.flow = new C.Flow($('#ages'), 'a'); const i = $('.reg input'); i.value = this.q; i.addEventListener('input', () => { this.q = i.value; this.rows(true); }); },
    fill(animate) { C.put($('.find'), C.finding.customers()); this.draw(animate); this.rows(animate); C.tableBy($('#ages'), C.agesTable()); },
    draw(animate) { this.flow.draw(agesModel(P.wide()), animate); this.flow.choose(this.stage === '' ? null : `g${this.stage}`); },
    list() { const col = cols().find((x) => x[0] === this.by), key = this.stage !== '' && this.by === 'stage' ? (c) => c.aging[this.stage] : (col || cols()[2])[2], l = PD.customers.filter((c) => (state.scope === 'all' || c.company === state.scope) && (this.stage === '' || c.aging[this.stage] > 0));
      return [l, l.filter((c) => (!this.only || c.state === this.only) && (!this.q.trim() || C.fits(this.q, c.name.ar, c.name.en, c.id))).sort((a, b) => { const x = key(a), y = key(b); return (typeof x === 'string' ? x.localeCompare(y, state.lang) : x - y) * (this.down ? -1 : 1); })]; },
    rows(animate) {
      const [all, list] = this.list(), host = $('#reg'), old = new Map([...host.querySelectorAll('tr[data-id]')].map((r) => [r.dataset.id, r.getBoundingClientRect().top])), most = Math.max(...PD.customers.map((c) => c.owed)), stage = this.stage, head = cols(); if (stage !== '') head.splice(4, 1, ['stage', L('في هذا العمر، KWD', 'At this age, KWD'), null, 1]);
      C.put($('.s-st'), `<i class="mark"></i>${['', 'late', 'watch', 'fine'].map((s) => `<button type="button" data-do="only:${s}" aria-pressed="${this.only === s}">${s ? C.states[s][0]() : L('الكل', 'All')} ${C.n(s ? all.filter((c) => c.state === s).length : all.length)}</button>`).join('')}`); P.mark($('.s-st'));
      C.put($('.picked'), stage === '' ? '' : `<button type="button" class="tag" data-do="stage:"><i class="key g${stage}"></i>${t(PD.agingOf('all')[stage].name)}${icon('x', { size: 16 })}<span class="sr">${L('أزل', 'Remove')}</span></button>`);
      const sum = C.sum(list, (c) => (stage === '' ? c.owed : c.aging[stage])); C.put($('.tally'), list.length ? `${C.many(list.length, ['عميل واحد', 'عميلان', 'عملاء', 'عميلًا'], 'customer')} ${C.fig('sum', sum)}` : '');
      C.put(host, list.length ? `<table class="reg-t ${stage === '' ? '' : `only-${stage}`}"><thead><tr>${head.map(([id, name, , num]) => `<th class="${num ? 'num' : ''} h-${id}" aria-sort="${this.by === id ? (this.down ? 'descending' : 'ascending') : 'none'}"><button type="button" data-do="sort:${id}">${name}${this.by === id ? icon(this.down ? 'arrow-down' : 'arrow-up', { size: 14 }) : ''}</button></th>`).join('')}</tr></thead><tbody>${list.map((c) => `<tr data-id="${c.id}" class="${P.sel()?.id === c.id ? 'open' : ''}"><td><button type="button" class="nm" data-do="open:customer:${c.id}">${t(c.name)}</button><small>${fmt.run(c.id)}</small></td><td class="co-c">${C.short(c.company)}</td><td class="num">${C.fig(`o-${c.id}`, c.owed, 'bare')}</td><td class="ag">${C.agebar(c, most)}</td><td class="num">${C.fig(`l-${c.id}`, stage === '' ? c.late : c.aging[stage], 'bare')}</td><td class="num da">${C.n(c.days)}</td><td class="num bo">${C.fig(`b-${c.id}`, c.bought, 'bare')}</td><td class="sta">${C.chip(c.state)}</td></tr>`).join('')}</tbody></table>`
        : `<div class="none"><h2>${L('لا عميل يطابق ما اخترت', 'No customer matches what you chose')}</h2><p>${this.q ? L(`بحثت عن «${esc(this.q)}»`, `You searched for “${esc(this.q)}”`) : ''} ${this.only ? L(`بين العملاء بحالة «${C.states[this.only][0]()}»`, `among customers in the state “${C.states[this.only][0]()}”`) : ''} ${state.scope === 'all' ? '' : L(`في ${C.short(state.scope)}`, `at ${C.short(state.scope)}`)}</p><p class="acts"><button type="button" class="b main" data-do="clear">${L('أظهر كل العملاء', 'Show all customers')}</button></p></div>`);
      if (animate && !kit.still()) host.querySelectorAll('tr[data-id]').forEach((r) => { const was = old.get(r.dataset.id), now = r.getBoundingClientRect().top; if (was === undefined) r.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 }); else if (Math.abs(was - now) > 1) r.animate([{ transform: `translateY(${was - now}px)` }, { transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.2,.8,.2,1)' }); });
    },
    sized(animate) { this.draw(animate); this.rows(false); return true; }, band: () => null,
  };
  const reg = P.customers, on = () => state.page === 'customers';
  Object.assign(P.verbs, {
    only: (s) => { reg.only = s || ''; reg.rows(true); }, sort: (id) => { if (reg.by === id) reg.down = !reg.down; else { reg.by = id; reg.down = !['name', 'company'].includes(id); } reg.rows(true); }, clear: () => { reg.q = ''; reg.only = ''; reg.stage = ''; $('.reg input').value = ''; if (state.scope !== 'all') kit.set({ scope: 'all' }); else reg.fill(true); $('.reg input').focus(); },
    stage: (i) => { const v = i === undefined || i === '' || reg.stage === +i ? '' : +i; reg.stage = v; reg.by = v === '' ? 'owed' : 'stage'; reg.down = true; if (!on()) { kit.set({ page: 'customers' }); return; } reg.draw(false); reg.rows(true); },
  });

  /* ---- agents ---- */
  /** Sources, agents, you. The thickness is pieces of work. The part of a band that has not been done is hatched; before Faris it stands at a dam. */
  const workModel = (w) => {
    const H = 412, mini = w < 1180, all = C.handoffs(), u = 2.65, bands = [], labels = [], X = [0, 0.3, 0.56, 0.86].map((x) => x * w), N = {}, len = [w * 0.15, w * 0.175, w * 0.175, w * 0.14];
    const place = (col, ids, gap, y) => ids.forEach((id) => { const a = PD.agent(id), n = a ? a.of : id === 'you' ? Math.max(1, C.sum(C.toYou(), (h) => h[2])) : C.sum(all.filter((h) => h[0] === id), (h) => h[2]), h = n * u, slot = Math.max(h, col ? 40 : 30); N[id] = { x: X[col], e: X[col] + len[col], y: y + (slot - h) / 2, h, n, a, in: 0, out: 0, col }; y += slot + gap; });
    place(0, ['bank', 'odoo', 'ads'], 46, 28); place(1, ['rania', 'huda', 'faris', 'layan'], 40, 6); place(2, ['salem', 'omar'], 160, 40); place(3, ['you'], 0, 150);
    const order = [['bank', 'rania'], ['odoo', 'rania'], ['odoo', 'huda'], ['odoo', 'faris'], ['ads', 'layan'], ['rania', 'salem'], ['rania', 'omar'], ['huda', 'omar'], ['layan', 'omar'], ['salem', 'you'], ['faris', 'you'], ['omar', 'you']];
    order.forEach(([f, to]) => { const n = all.find((h) => h[0] === f && h[1] === to)[2], a = N[f], b = N[to], h = n * u, stuck = b.a?.state === 'stuck'; if (n) bands.push({ id: `${f}-${to}`, cls: to === 'you' ? 'you' : a.a ? 'k1' : 'src', a: a.e - 0.5, b: f === 'faris' ? N.omar.e : a.e, c: b.x - (stuck ? 26 : 0), d: b.x - (stuck ? 26 : -0.5), y0: a.y + a.out, h0: h, y1: b.y + b.in, h1: h, do: a.a ? `open:agent:${f}` : `open:agent:${to}`, with: [f, to] }); a.out += h; b.in += h; });
    Object.entries(N).forEach(([id, s]) => { const g = s.a, flat = (x, h, y, cls, more) => ({ id: x, cls, a: s.x, b: s.x, c: s.e, d: s.e, y0: y, h0: h, y1: y, h1: h, do: g ? `open:agent:${id}` : id === 'you' ? 'open:you:' : undefined, with: [id], ...more });
      if (!g) bands.push(flat(id, s.h, s.y, id === 'you' ? 'deep' : 'src')); else { const done = g.done * u; bands.push(flat(id, done, s.y, 'node'), flat(`${id}-left`, s.h - done, s.y + done, g.state === 'stuck' ? 'torn red-line' : 'torn', { hatch: g.state === 'stuck' ? 'r' : 'h' })); if (g.state === 'stuck') bands.push({ id: 'dam', cls: 'red', a: s.x - 14, b: s.x - 14, c: s.x - 8, d: s.x - 8, y0: s.y - 9, h0: s.h + 18, y1: s.y - 9, h1: s.h + 18, do: `open:agent:${id}`, with: [id] }); }
      const name = g ? t(g.name) : id === 'you' ? L('أنت', 'You') : t(PD.sources.find((x) => x.id === id).name), high = s.h > 58; // a name stands in its band when it fits there, and on it when not
      labels.push({ id: `n-${id}`, x: s.x, y: high ? s.y + 8 : s.y - (id === 'you' ? 42 : 25), w: s.e - s.x + (s.col || high ? 0 : 60), do: g ? `open:agent:${id}` : id === 'you' ? 'open:you:' : undefined, with: [id], cls: `who ${s.col === 0 ? 'src-l' : s.col === 3 ? 'me' : ''} ${high ? 'on-band' : ''} ${high && s.col === 0 ? 'on-src' : ''}`, html: g ? `<strong>${name}</strong>${mini ? `<span class="st a-${g.state}">${C.agentMark(g)}</span>` : C.agentChip(g)}<span class="q">${C.of(g.done, g.of)}</span>` : `<strong>${name}</strong><span class="q ${id === 'you' ? 'mine' : ''}">${C.fig('d', id === 'you' ? C.sum(C.toYou(), (h) => h[2]) : s.n, 'count')}</span>` });
    });
    C.toYou().forEach(([f, , n], i) => { if (n) labels.push({ id: `y-${f}`, x: X[3], y: 150 + Math.max(N.you.h, 40) + 6 + i * 27, w: w - X[3], cls: 'to-you', do: `open:agent:${f}`, with: [f], html: `${L(`من ${t(PD.agent(f).name)}`, `From ${t(PD.agent(f).name)}`)} ${C.fig('n', n, 'count')}` }); });
    labels.push({ id: 'dam-l', x: N.faris.x, y: N.faris.y + N.faris.h + 5, cls: 'stop', do: 'open:agent:faris', with: ['faris'], html: `${icon('octagon-pause', { size: 16 })}${C.many(PD.agent('faris').of - PD.agent('faris').done, ['عمل واحد محبوس', 'عملان محبوسان', 'أعمال محبوسة', 'عملًا محبوسًا'], 'piece held', 'pieces held')}` });
    return { w, h: H, bands, labels };
  };
  const quality = (a) => { const x = (v) => Math.max(0, Math.min(100, (v - 0.8) / 0.2 * 100)); return `<span class="qual" aria-hidden="true"><b class="${a.quality < a.goal ? 'under' : ''}" style="width:${x(a.quality).toFixed(1)}%"></b><i style="inset-inline-start:${x(a.goal).toFixed(1)}%"></i></span>`; };
  P.agents = {
    html: () => `<section class="head"><div><h1 class="find long"></h1></div></section><section class="wide"><div class="stops" aria-hidden="true"><span>${L('المصادر', 'Sources')}</span><span>${L('من يبدأ العمل', 'Who starts the work')}</span><span>${L('من يكمله ويراجعه', 'Who finishes and reviews it')}</span><span>${L('قرارك', 'Your decision')}</span></div><div id="work"></div><p class="legend"><span><i class="key g1"></i>${L('أُنجز', 'Done')}</span><span><i class="key hat"></i>${L('لم يُنجز بعد', 'Not done yet')}</span><span><i class="key hat r"></i>${L('محبوس', 'Held up')}</span><span>${L('كل مربع يمر هو عمل واحد من أعمال اليوم', 'Each square that passes is one piece of work of today')}</span></p><div id="wtable"></div></section>
      <div class="two even"><section><div class="row-head"><h2>${L('ينتظر قرارك', 'Waits for your decision')}</h2></div><div id="wait"></div></section><section><div class="row-head"><h2>${L('مجرى اليوم', 'The course of the day')}</h2></div><ol class="trail day"></ol></section></div>
      <section><div class="row-head"><h2>${L('كل وكيل على حدة', 'Each agent')}</h2><p>${L('الخط الأسود في الجودة هو الهدف، والمقياس من 80% إلى 100%', 'The black line in quality is the goal; the scale runs from 80% to 100%')}</p></div><div id="crew"></div></section>`,
    make() { this.flow = new C.Flow($('#work'), 'w'); },
    fill(animate) {
      C.put($('.find'), C.finding.agents()); this.draw(animate); const nm = (x) => t((PD.agent(x) || PD.sources.find((s) => s.id === x) || { name: { ar: 'أنت', en: 'You' } }).name);
      C.put($('#wtable'), C.table(L('من يسلّم العمل إلى من اليوم', 'Who hands work to whom today'), [L('من', 'From'), L('إلى', 'To'), L('الأعمال', 'Pieces')], C.handoffs().map((h) => [nm(h[0]), nm(h[1]), h[2]])));
      const asks = C.asks('all').filter((a) => C.act[a.id].yes); C.put($('#wait'), asks.length ? asks.map((a) => `<article class="case"><div><h3>${t(a.title)}</h3><p>${t(a.why)}. <span class="soft">${L(`من ${t(PD.agent(a.who).name)}، ${t(a.due)}`, `From ${t(PD.agent(a.who).name)}, ${C.told(a.due)}`)}</span></p><p class="acts">${C.askActs(a, true)}</p></div><div>${C.evidence(a) || ''}${a.id === 'pay' ? '' : `<p class="amount">${C.fig('am', a.amount)}</p>`}</div></article>`).join('') : `<p class="quiet">${L('لا شيء ينتظر قرارك. ما أنجزته اليوم في السجل.', 'Nothing waits for your decision. What you decided is in the trail.')}</p>`);
      C.put($('.day'), [...[...C.settled].map(([id, how]) => [C.clock(), L('أنت', 'You'), L(`قررت: ${C.w(C.act[id][how === 'yes' ? 'did' : 'didnt'])}`, `decided: ${C.w(C.act[id][how === 'yes' ? 'did' : 'didnt'])}`), 'you:']), ...PD.log.map((l) => [fmt.run(l.at), nm(l.who), C.told(l.text), `agent:${l.who}`])].map(([at, who, x, what]) => `<li><time>${at}</time><span><button type="button" class="tx" data-do="open:${what}">${who}</button> ${x}</span></li>`).join(''));
      C.put($('#crew'), `<table><thead><tr><th>${L('الوكيل', 'Agent')}</th><th>${L('الحالة', 'State')}</th><th>${L('عمله الآن', 'Work now')}</th><th>${L('أنجز من المعطى', 'Done of given')}</th><th>${L('الجودة', 'Quality')}</th><th class="num">${L('الهدف', 'Goal')}</th></tr></thead><tbody>${PD.agents.map((a) => `<tr><td><button type="button" class="nm" data-do="open:agent:${a.id}">${t(a.name)}</button><small>${t(a.job)}</small></td><td>${C.agentChip(a)}</td><td class="now">${t(a.now)}</td><td>${C.of(a.done, a.of)}</td><td><span class="plan">${quality(a)}${C.fig(`q-${a.id}`, a.quality, 'share')}${a.quality < a.goal ? ` <small>${L('دون الهدف', 'below its goal')}</small>` : ''}</span></td><td class="num">${C.fig(`g-${a.id}`, a.goal, 'share')}</td></tr>`).join('')}</tbody></table>`);
    },
    draw(animate) { this.flow.draw(workModel(P.wide()), animate); this.flow.choose(P.sel()?.band); }, band: (kind, id) => (kind === 'agent' ? id : kind === 'you' ? 'you' : null),
    /** The pieces of today run once, stage after stage, and rest. */
    enter() { this.flow.stop(); const stage = (f) => (PD.sources.some((s) => s.id === f) ? 0 : ['salem', 'omar'].includes(f) ? 2 : 1); C.handoffs().forEach(([f, to, n]) => this.flow.run(`${f}-${to}`, n, 150 + stage(f) * 620, { ms: 760 })); },
  };

  P.start();
})();

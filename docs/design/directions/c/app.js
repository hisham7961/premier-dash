/* Direction C on the web. The page is its drawing; the frame around it is one bar of centers and one lens. */
if (innerWidth < 900) location.replace(`phone.html${location.hash}`); // too narrow for a stream across the page: it runs downward there
(() => {
  const { state, t, fmt, icon } = kit, PD = window.PD, C = window.C, L = C.L, $ = (s, r = document) => r.querySelector(s), app = $('#app');
  const P = {}; let page, sel = null, back = null; // the pages, the one that is open, the detail that is open, where the focus goes back to
  const wide = () => $('#page').clientWidth;

  /* ---- home: the stream of money ---- */
  /** Places the numbers of C.money() in a field of w by H: thickness is money, one scale for both sides. */
  const moneyModel = (w) => {
    const H = 436, m = C.money(), mini = w < 1180, one = state.scope !== 'all', bands = [], labels = [], [b, c, e, o] = [0.42, 0.545, 0.645, mini ? 0.72 : 0.745].map((x) => x * w), edge = 32;
    const slotIn = (x, k) => Math.max((x.known + x.lacking) * k, 46), slotOut = (x, k) => { const h = (x.v || 0) * k; return h >= 29 ? h + 9 : 22 + h + 9; };
    const slotLoss = (k) => (m.loss * k > 24 ? m.loss * k : m.loss * k + 26); // a thin loss has its words above it
    const inH = (k) => (m.over ? 40 : 0) + C.sum(m.ins, (x) => slotIn(x, k) + 9) + (m.loss ? slotLoss(k) + 9 : 0), outH = (k) => C.sum(m.outs, (x) => slotOut(x, k));
    let k = 0, step = 1; while (step > 1e-9) { if (Math.max(inH(k + step), outH(k + step)) <= H) k += step; else step /= 2; }
    const asks = C.asks(), nr = (id) => asks.findIndex((a) => a.id === id) + 1, trunkH = (m.group + m.loss) * k, top = Math.max(0, (H - trunkH) / 2 - (one ? 0 : 8));
    const pin = (id, x, y, frame) => { const n = nr(id); if (!n) return 0; const short = C.w(C.act[id].pin); labels.push({ id: `pin-${id}`, cls: `pin${frame ? ' frame' : ''}${mini ? ' bare' : ''}`, x, y, do: `open:ask:${id}`, say: `${n}. ${t(PD.asks.find((a) => a.id === id).title)}`, html: `<em>${n}</em>${mini ? '' : short}` }); return mini ? 28 : 42 + short.length * 7.2; };
    let y = Math.max(0, (H - inH(k)) / 2), at = top; const inAt = {};
    if (m.over) { // money that should be in and is not: it stands before a dam, in its true thickness
      const h = Math.max(m.over * k, 3), end = w * 0.17; bands.push({ id: 'over', cls: 'red', a: 0, b: end, c: end, d: end, y0: y + 17 - h / 2, h0: h, y1: y + 17 - h / 2, h1: h, do: 'go:customers:', with: ['over'] }, { id: 'dam', cls: 'edge red', a: end, b: end, c: end + 5, d: end + 5, y0: y + 2, h0: 30, y1: y + 2, h1: 30, with: ['over'] });
      const used = pin('pay', end + 18, y + 3, true); labels.push({ id: 'over', x: end + 18 + (used ? used + 8 : 0), y: y + 4, do: 'go:customers:', with: ['over'], cls: 'over-lab', html: `${C.fig('ov', m.over, 'short')} <small>${L('متأخرة فوق 90 يومًا، لم تدخل', 'over 90 days late, not in yet')}</small>` }); y += 40;
    }
    m.ins.forEach((x, i) => {
      const slot = slotIn(x, k), h = x.known * k, q = x.lacking * k, y0 = y + (slot - h - q) / 2, cls = ['', 'k1', 'k2', 'k1'][PD.companies.findIndex((z) => z.id === x.id)];
      if (h) { bands.push({ id: x.id, cls, a: 0, b, c, d: c, y0, h0: h, y1: at, h1: h, do: `open:company:${x.id}`, with: [x.id] }); inAt[x.id] = [at, h]; at += h; }
      if (q) { const end = w * (h ? 0.36 : 0.34), yq = y0 + h; bands.push({ id: `${x.id}-gap`, kind: 'torn', hatch: 'h', cls: 'torn', a: 0, b: end, c: end, d: end, y0: yq, h0: q, y1: yq, h1: q, do: 'open:lacking', with: [x.id] }, { id: `${x.id}-way`, cls: 'ghost', a: end + 16, b, c, d: e, y0: yq, h0: q, y1: m.known ? Math.max(at, top + trunkH) + 7 : yq, h1: q }); if (!m.known) Object.assign(bands.at(-1), { b: o, c: o, d: o + 0.1 }); }
      const tall = slot > 110, low = h < 43; // a band under one line of type gives its words the ground beside it
      labels.push({ id: x.id, x: 0, y: tall ? y0 + 12 : y0 + (h || q) / 2 - (low && h ? 13 : 21), w: h ? w * 0.24 : 0, do: `open:company:${x.id}`, with: [x.id], cls: `in-lab ${tall ? 'tall' : ''} ${h ? 'on-band' : 'plate'} ${low && h ? 'low' : ''}`, html: `<strong>${t(PD.company(x.id).short)}</strong><span class="top-fg">${C.fig('r', x.revenue, tall ? 'money' : 'bare')}</span><small>${C.fig('c', x.change, 'change')}<span>${x.margin === null ? '' : L(`هامش ${C.fig('m', x.margin, 'share')}`, `margin ${C.fig('m', x.margin, 'share')}`)}</span></small>` });
      const mid = y0 + (h || q) / 2 - 14; if (x.id === 'marsa' && !one | state.scope === 'marsa') { const u = pin('margin', w * 0.235, mid); pin('tax', w * 0.235 + (u ? u + 8 : 0), mid); } if (x.id === 'nakheel') pin('bill', w * 0.235, mid); if (x.id === 'dana') pin('costs', w * (h ? 0.375 : 0.355), y0 + h + q / 2 - 14, true);
      y += slot + 9;
    });
    if (m.loss) { const h = m.loss * k, slot = slotLoss(k); bands.push({ id: 'loss', cls: 'red', a: 0, b, c, d: c, y0: y + slot - h, h0: h, y1: at, h1: h, do: 'open:cost:net', with: ['loss'] }); labels.push({ id: 'loss', x: edge, y: h > 24 ? y + h / 2 - 12 : y, do: 'open:cost:net', with: ['loss'], cls: h > 24 ? 'on-red' : 'plate', html: `${L('خسارة: ما صرفته فوق ما باعت', 'Loss: spent beyond its sales')} ${C.fig('l', m.loss)}` }); at += h; }
    if (m.known) { bands.push({ id: 'group', cls: 'deep', a: c - 0.5, b: c, c: e, d: e + 0.5, y0: top, h0: trunkH, y1: top, h1: trunkH, with: ['group'] }); labels.push({ id: 'group', cls: 'trunk on-band', x: c, y: top, w: e - c, h: trunkH, html: `<span>${one ? L('الإيراد', 'Revenue') : L('المجموعة', 'The group')}</span>${C.fig('g', m.group, 'short')}` }); }
    let z = Math.max(0, (H - outH(k)) / 2), from = top; const through = {};
    m.outs.forEach((x) => {
      const h = (x.v || 0) * k, inside = h >= 29, y1 = inside ? z : z + 22, net = x.id === 'net', cls = net ? 'deep' : 'out', what = `open:cost:${x.id}`;
      if (x.v !== null) {
        bands.push({ id: `o-${x.id}`, cls, a: e, b: e, c: o, d: w, y0: from, h0: h, y1, h1: h, do: what, with: [x.id] });
        if (!one) { let s0 = from, s1 = y1; m.ins.forEach((i) => { const v = net ? i.net : x.id === 'cost' ? i.cost : i.spent[x.id]; if (!(v > 0)) return; const hh = v * k * (net ? x.v / C.sum(m.ins, (j) => Math.max(0, j.net)) : 1); bands.push({ id: `s-${x.id}-${i.id}`, cls: `${cls} sub`, a: e, b: e, c: o, d: w, y0: s0, h0: hh, y1: s1, h1: hh, with: [i.id] }); const own = through[i.id] ||= [inAt[i.id][0], inAt[i.id][1] / (i.net < 0 ? (i.known - i.net) * k : inAt[i.id][1])], hw = v * k * own[1]; bands.push({ id: `t-${x.id}-${i.id}`, cls: `${cls} sub`, a: c, b: c, c: e, d: e, y0: own[0], h0: hw, y1: s0, h1: hh, with: [i.id] }); own[0] += hw; s0 += hh; s1 += hh; }); }
      }
      labels.push({ id: `o-${x.id}`, x: o + 6, y: inside ? z : z - 1, w: w - o - 6, h: inside ? h : 22, do: what, with: [x.id], cls: `out-lab ${inside ? (net ? 'on-band' : 'on-out') : ''} ${h > 70 ? 'high' : inside ? 'mid' : ''} ${net ? 'lead' : ''} ${x.v === null ? 'unknown' : ''}`, html: `<span class="nm">${x.name}</span><span class="sh">${x.v === null ? '' : C.fig('s', m.share(x.v), 'share')}</span><span class="am">${C.fig('v', x.v, 'bare')}</span>` });
      z += slotOut(x, k); from += h;
    });
    // The scale, as on a map: this thickness is this much money.
    const unit = [1e4, 2e4, 5e4, 1e5, 2e5, 5e5, 1e6, 2e6].find((u) => u * k >= 11) || 5e6; labels.push({ id: 'scale', cls: 'scale', x: c, y: H - 8 - Math.max(18, unit * k) / 2 - 9, html: `<b style="height:${(unit * k).toFixed(1)}px"></b><span>${L(`هذا السمك ${C.fig('u', unit, 'short')}`, `This thick is ${C.fig('u', unit, 'short')}`)}</span>` });
    return { w, h: H, bands, labels };
  };
  P.home = {
    html: () => `<section class="head"><div><h1 class="find"></h1><p class="beside"></p></div><div data-course="net:${state.scope}" data-lead="1" data-h="64"></div></section>
      <section class="wide"><div id="flow"></div></section>
      <div class="two"><section><div class="row-head"><h2>${L('ما يحتاجك', 'What needs you')}</h2><p>${L('الأهم أولًا، والرقم هو مكانه في المجرى', 'Worst first; the number is its place in the stream')}</p></div><ol class="needs"></ol></section>
        <section id="cash"></section></div>
      <section class="co"><div class="row-head"><h2>${L('الشركات الأربع', 'The four companies')}</h2><p>KWD</p></div><div id="co"></div></section>
      <section><div class="row-head"><h2>${L('الوكلاء اليوم', 'The agents today')}</h2><button type="button" class="tx" data-do="page:agents">${L('مجرى العمل', 'The stream of work')}</button></div><div class="crew"></div></section>`,
    make() { this.flow = new C.Flow($('#flow'), 'm'); $('#cash').innerHTML = `<div class="row-head"><h2>${L('النقد', 'Cash')}</h2><button type="button" class="tx" data-do="page:finance">${L('نهر النقد', 'The river of cash')}</button></div><p class="big"></p><p class="beside"></p><div class="mini"></div><p class="soft cap"></p>`; this.river = new C.River($('.mini')); },
    fill(animate) {
      C.put($('.find'), C.finding.home()); C.put($('.head .beside'), C.beside.home());
      this.draw(animate); C.frames(animate, [() => { const co = $('.head [data-course]'); if (co) { co.dataset.course = `net:${state.scope}`; C.courses($('.head'), open); } }, () => {
      const asks = C.asks(); C.put($('.needs'), asks.length ? asks.map((a, i) => `<li><em>${i + 1}</em><div class="w"><button type="button" data-do="open:ask:${a.id}">${t(a.title)}</button><p>${a.id === 'costs' && (C.source.at || C.source.busy) ? C.sourceSays() : t(a.why)}</p></div><div class="d"><span>${a.amount ? C.fig(`a-${a.id}`, a.amount) : ''}</span><span>${t(a.due)}</span></div><div class="acts">${C.act[a.id].yes ? `<button type="button" class="b small${i === 0 ? ' main' : ''}" data-do="decide:${a.id}:yes">${L('راجع ووافق', 'Review and approve')}</button>` : C.askActs(a, true)}</div></li>`).join('') : `<li class="quiet">${L('لا شيء يحتاجك هنا الآن.', 'Nothing needs you here now.')}</li>`);
      const f = C.figures(); C.put($('#cash .big'), C.fig('cash', f.cash)); C.put($('#cash .beside'), `<span>${C.fig('cc', f.cashChange, 'change')} ${L('في 30 يومًا', 'in 30 days')}</span>`); this.mini(animate);
      C.put($('#cash .cap'), L('الأزرق المخطط توقع 13 أسبوعًا', 'The hatched blue is the forecast of 13 weeks')); }, () => {
      const list = PD.companies.map((c) => [c, C.figures(c.id)]);
      C.put($('#co'), `<table><thead><tr><th>${L('الشركة', 'Company')}</th><th class="num">${L('الإيراد', 'Revenue')}</th><th class="num">${L('التغير', 'Change')}</th><th style="padding-inline-start:48px">${L('من الخطة', 'Of plan')}</th><th class="num">${L('صافي الربح', 'Net profit')}</th><th class="num">${L('الهامش', 'Margin')}</th><th class="num">${L('النقد', 'Cash')}</th></tr></thead><tbody>${list.map(([c, x]) => { const n = x.now, p = n.revenue / n.plan; return `<tr><td><button type="button" class="nm" data-do="open:company:${c.id}">${t(c.short)}</button> <small>${t(c.place)}</small></td><td class="num">${C.fig(`r-${c.id}`, n.revenue, 'bare')}</td><td class="num">${C.fig(`g-${c.id}`, x.change('revenue'), 'change')}</td><td style="padding-inline-start:48px"><span class="plan"><b><i style="width:${Math.min(100, p * 80).toFixed(1)}%"></i></b>${C.fig(`p-${c.id}`, p, 'share')}</span></td><td class="num">${C.fig(`n-${c.id}`, n.net, 'bare')}${n.net !== null && n.missing.length ? `<small> ${L('بلا ديسمبر', 'without December')}</small>` : ''}</td><td class="num">${C.fig(`m-${c.id}`, n.margin, 'share')}</td><td class="num">${C.fig(`k-${c.id}`, x.cash, 'bare')}</td></tr>`; }).join('')}</tbody></table>`); }, () => { C.tableBy($('#flow'), C.moneyTable()); C.tableBy($('.mini'), C.cashTable(state.scope, 30)); }, () =>
      C.put($('.crew'), PD.agents.map((a) => `<button type="button" class="${a.state}" data-do="open:agent:${a.id}"><b style="width:${(a.done / a.of * 100).toFixed(1)}%"></b><strong>${t(a.name)}</strong>${C.agentChip(a)}<span class="w">${L(`أنجز ${C.of(a.done, a.of)}`, `${C.of(a.done, a.of)} done`)}</span></button>`).join(''))]);
    },
    draw(animate) { this.flow.draw(moneyModel(wide()), animate); this.flow.choose(sel?.band); }, mini(animate) { const w = $('.mini').clientWidth; this.river.set({ from: 0, now: w * 0.6, to: w, wide: 110, long: w, pad0: 6, pad1: 6 }, state.scope, 30, animate); },
    band: (kind, id) => (kind === 'company' || kind === 'cost' ? id : kind === 'ask' ? { margin: 'marsa', tax: 'marsa', bill: 'nakheel', costs: 'dana', pay: 'over' }[id] : kind === 'lacking' ? 'dana' : null),
  };

  /* ---- the frame ---- */
  const mark = (host, on) => { const m = $('.mark', host); if (!m || !on) return; const h = host.getBoundingClientRect(), r = on.getBoundingClientRect(), x = C.rtl() ? r.right - h.right : r.left - h.left; m.style.transform = `translateX(${x}px)${host.classList.contains('tabs') ? ` scaleX(${r.width / 100})` : ''}`; if (!host.classList.contains('tabs')) m.style.inlineSize = `${r.width}px`; };
  const frame = () => {
    app.innerHTML = `<header class="top"><span class="brand"><svg width="26" height="22" viewBox="0 0 26 22" aria-hidden="true"><path d="M0 1h8c6 0 6 7 10 7h8v6h-8C12 14 12 8 8 8H0z"/><path d="M0 14h7c3 0 4 2 6 3s3 1 5 1h8v3h-8c-3 0-5 0-7-2-1-1-2-1-4-1H0z"/></svg>Premier</span>
      <nav class="tabs" aria-label="${L('المراكز', 'Centers')}"><i class="mark"></i>${C.pages().map(([id, name]) => `<button type="button" data-do="page:${id}" data-page="${id}">${name}</button>`).join('')}<button type="button" data-do="map">${L('كل المراكز', 'All centers')}${icon('chevron-down', { size: 16 })}</button></nav>
      <div class="end"><button type="button" class="ask-field" data-do="search">${icon('search', { size: 18 })}<span>${L('ابحث', 'Search')}</span><kbd>Ctrl K</kbd></button><button type="button" class="sq bell" data-do="open:notices:" aria-label="${L('الإشعارات', 'Notices')}">${icon('bell')}<em></em></button><button type="button" class="sq" popovertarget="me" aria-label="${L('حسابك وإعدادات العرض', 'You and the display')}">${icon('user-round')}</button></div>
      <div id="me" popover><p>${L('السمة', 'Theme')}</p><div class="seg me-t"><button type="button" data-do="theme:light">${L('فاتح', 'Light')}</button><button type="button" data-do="theme:dark">${L('داكن', 'Dark')}</button></div><p>${L('اللغة', 'Language')}</p><div class="seg me-l"><button type="button" data-do="lang:ar" lang="ar">العربية</button><button type="button" data-do="lang:en" lang="en">English</button></div></div></header>
      <div class="lens" role="toolbar" aria-label="${L('الشركة والفترة', 'Company and period')}"></div>
      <div class="stage"><main id="page"></main><aside class="panel" hidden aria-label="${L('التفاصيل', 'Details')}"></aside></div><div class="toast" role="status"></div><dialog class="act"></dialog><dialog class="seek"></dialog><dialog class="map"></dialog>`;
    lens(); show(false);
  };
  const lens = () => {
    const today = state.page === 'agents';
    $('.lens').innerHTML = `${today ? `<strong>${L(`اليوم، ${fmt.day(PD.today)}، كل الشركات`, `Today, ${fmt.day(PD.today)}, all companies`)}</strong><button type="button" class="b small" data-do="run">${L('أعد مرور أعمال اليوم', 'Run the work of today again')}</button>` : `<div class="seg s-co" role="group" aria-label="${L('الشركة', 'Company')}"><i class="mark"></i>${['all', ...PD.companies.map((c) => c.id)].map((id) => `<button type="button" data-do="scope:${id}" data-scope="${id}">${C.short(id)}</button>`).join('')}</div>${state.page === 'customers' ? `<span class="soft">${L(`كما هو في ${fmt.day(PD.today)}`, `As it stands on ${fmt.day(PD.today)}`)}</span>` : `<div class="seg s-pe" role="group" aria-label="${L('الفترة', 'Period')}"><i class="mark"></i>${PD.periods.map((p) => `<button type="button" data-do="period:${p.id}" data-period="${p.id}">${t(p.tab)}</button>`).join('')}</div>`}`}
      <div class="end"><span>${t(PD.demo)}</span><span class="fresh"></span><button type="button" class="sq" data-do="refresh" aria-label="${L('حدّث الأرقام', 'Refresh the figures')}">${icon('refresh-cw', { size: 18 })}</button></div>`;
    press();
  };
  const press = () => {
    document.querySelectorAll('.lens [data-scope]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.scope === state.scope)); document.querySelectorAll('.lens [data-period]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.period === state.period));
    document.querySelectorAll('.lens .seg').forEach((s) => mark(s, $('[aria-pressed=true]', s))); document.querySelectorAll('.tabs [data-page]').forEach((b) => (b.dataset.page === state.page ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current'))); mark($('.tabs'), $('.tabs [aria-current]'));
    document.querySelectorAll('.me-t button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.do === `theme:${state.theme}`)); document.querySelectorAll('.me-l button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.do === `lang:${state.lang}`));
    fresh();
  };
  const fresh = () => { const n = C.asks('all').length, e = $('.bell em'); e.textContent = n; e.hidden = !n; $('.fresh').innerHTML = C.loading ? L('يحدّث الآن', 'Refreshing') : L(`حتى ${C.clock()}`, `As of ${C.clock()}`); };
  const show = (move = true) => {
    page = P[state.page]; shut(false); const main = $('#page'); main.className = `p-${state.page}`; main.innerHTML = page.html(); page.make(); page.fill(false); scrollTo(0, 0); page.enter?.();
    if (move && !kit.still()) main.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160 }); document.title = `Premier, ${C.pages().find((x) => x[0] === state.page)[1]}`;
  };

  /* ---- the detail beside the drawing ---- */
  const tint = () => { const c = document.createElement('div'); c.className = 'grow'; return c; };
  const open = (what, src) => {
    const [kind, id] = what.split(':'), d = C.detail[kind](kind === 'month' || kind === 'day' || kind === 'week' ? +id : id), panel = $('.panel'), was = !panel.hidden, band = page.band?.(kind, id);
    if (!was) back = src || document.activeElement; const from = (band && page.flow?.rect(band)) || (src || document.activeElement)?.getBoundingClientRect?.();
    sel = { what, kind, id, band }; $('.stage').classList.add('open'); panel.hidden = false; panel._html = ''; panel.innerHTML = `<header><div><h2 tabindex="-1">${d.title}</h2><p class="soft">${d.sub}</p></div><button type="button" class="sq" data-do="close" aria-label="${L('أغلق التفاصيل', 'Close the details')}">${icon('x')}</button></header><div class="in"></div>`;
    C.put($('.in', panel), d.html); C.courses(panel, open); panel.scrollTop = 0; over(); if (was) { page.flow?.choose(band); } else page.sized?.(true) ?? page.draw?.(true);
    if (!kit.still()) { // it grows out of its band: a flat field runs from there to its place, and the words follow
      const to = panel.getBoundingClientRect(), body = [...panel.children];
      if (from?.width && !was) { const g = tint(); g.style.cssText = `width:${to.width}px;height:${to.height}px;background:${kit.css(kind === 'cost' && id !== 'net' ? '--out' : '--g1')}`; document.body.append(g); g.animate([{ transform: `translate(${from.x}px,${from.y}px) scale(${from.width / to.width},${from.height / to.height})`, opacity: 0.9 }, { transform: `translate(${to.x}px,${to.y}px) scale(1)`, opacity: 0.9, offset: 0.75 }, { transform: `translate(${to.x}px,${to.y}px) scale(1)`, opacity: 0 }], { duration: 300, easing: 'cubic-bezier(.2,.8,.2,1)' }).finished.then(() => g.remove(), () => g.remove()); }
      body.forEach((e) => e.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160, delay: was ? 0 : 140, fill: 'backwards' }));
    }
    $('h2', panel).focus({ preventScroll: true });
  };
  const refill = () => { if (!sel) return; const d = C.detail[sel.kind](/^(month|day|week)$/.test(sel.kind) ? +sel.id : sel.id), panel = $('.panel'); C.put($('h2', panel), d.title); C.put($('header p', panel), d.sub); C.put($('.in', panel), d.html); C.courses(panel, open); };
  const shut = (draw = true) => { const p = $('.panel'); if (p.hidden) { sel = null; return; } p.hidden = true; $('.stage').classList.remove('open'); sel = null; if (draw) { page.sized?.(true) ?? page.draw?.(true); page.flow?.choose(null); (back?.isConnected ? back : $(`[data-do="${CSS.escape(back?.dataset?.do || 'x')}"]`))?.focus({ preventScroll: true }); } };
  const over = () => $('.panel').style.setProperty('--over', `${Math.max(0, 56 - scrollY)}px`);

  /* ---- deciding: what will happen, then done, with a way back ---- */
  let toastT; const toast = (html, undo) => { const e = $('.toast'); clearTimeout(toastT); if (!html) { e.innerHTML = ''; return; } e.innerHTML = `<span>${html}</span>${undo ? `<button type="button" data-do="undo:${undo}">${L('تراجع', 'Undo')}</button>` : ''}`; if (!kit.still()) e.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160 }); toastT = setTimeout(() => { e.innerHTML = ''; }, 8000); };
  const decide = (id, how) => { const d = $('dialog.act'); C.asking(d, id, how); if (!d.open) d.showModal(); $('[autofocus]', d).focus(); };
  const again = () => { page.fill(true); refill(); fresh(); };
  C.owner({ again, toast, fresh: () => fresh(), dialog: () => $('dialog.act'), page: () => $('#page'), done: () => page.enter?.() });

  /* ---- finding and the map ---- */
  const seek = () => C.seek($('dialog.seek'));
  const map = () => { const d = $('dialog.map'); d.innerHTML = `<div><h2>${L('كل المراكز', 'All centers')}</h2><div class="lanes">${C.map().map(([name, list]) => `<section><h3>${name}</h3><ul>${list.map(([id, x]) => `<li>${id ? `<button type="button" data-do="page:${id}" ${id === state.page ? 'aria-current="page"' : ''}>${x}</button>` : `<span>${x}</span>`}</li>`).join('')}</ul></section>`).join('')}</div><p class="soft">${L('المفتوح في هذه الدراسة أربعة. الباقي بأسمائه ليظهر أين سيقف.', 'Four are open in this study. The others stand by their names, to show where they will be.')}</p></div>`; d.showModal(); };

  /* ---- what is pressed ---- */
  const verbs = {
    page: (id) => { closeAll(); kit.set({ page: id }); }, scope: (id) => kit.set({ scope: id }), period: (id) => kit.set({ period: id }), theme: (id) => kit.set({ theme: id }), lang: (id) => kit.set({ lang: id }),
    go: (id, scope) => { closeAll(); kit.set({ page: id, ...(scope && { scope }) }); }, open: (kind, id, el) => { closeAll(); if (sel?.what === `${kind}:${id}`) { shut(); return; } if (kind === 'customer' && !P[state.page].holds?.(id)) kit.set({ page: 'customers', scope: 'all' }); open(`${kind}:${id}`, el.closest('dialog') ? null : el); },
    close: () => shut(), decide, ...C.shared, search: seek, map, run: () => page.enter?.(true),
  };
  P.verbs = verbs; P.mark = (host) => mark(host, $('[aria-pressed=true]', host)); P.open = open; P.wide = wide; P.sel = () => sel; P.again = again; window.CP = P;
  const closeAll = () => document.querySelectorAll('dialog[open]').forEach((d) => d.close());
  C.listen(verbs);
  document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); seek(); } else if (e.key === 'Escape' && !$('dialog[open]') && sel) shut(); });
  addEventListener('scroll', over, { passive: true });
  let last = innerWidth; addEventListener('resize', () => { if (innerWidth === last) return; last = innerWidth; page.sized?.(false) ?? page.draw?.(false); page.mini?.(false); press(); });
  kit.on((s, what) => {
    if (what.includes('lang')) { sel = null; frame(); return; }
    if (what.includes('page')) { lens(); show(); history.replaceState(null, '', `#${s.lang}-${s.theme}-${s.page}`); return; }
    if (what.includes('theme')) { press(); return; }
    press(); page.fill(true); refill();
  });
  P.start = () => { frame(); document.fonts.ready.then(press); };
})();

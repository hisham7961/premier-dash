/* The Ledger on a desk: rail, panel, one line of scope, and four pages that do not share a skeleton. */
(() => {
  const { PD, kit, A } = window, { t, fmt, icon, state, set } = kit, { L, ui, cell, fig, name, per, sum, pct } = A;
  const app = document.getElementById('app'), T = (ar, en) => ({ ar, en });
  const centers = [
    { id: 'home', icon: 'house', name: T('الرئيسية', 'Home'), pages: [['home', T('اليوم', 'Today')], [0, T('الشركات', 'Companies')], [0, T('التقارير', 'Reports')], [0, T('التنبيهات', 'Alerts')]] },
    { id: 'finance', icon: 'landmark', name: T('المالية', 'Finance'), pages: [['finance', T('القائمة والنقد', 'Statement and cash')], [0, T('الخزينة', 'Treasury')], [0, T('الموازنات', 'Budgets')], [0, T('المصروفات', 'Expenses')], [0, T('الذمم الدائنة', 'Payables')], [0, T('الإقفال', 'Closing')]] },
    { id: 'sales', icon: 'store', name: T('المبيعات', 'Sales'), pages: [['customers', T('العملاء', 'Customers')], [0, T('الطلبات', 'Orders')], [0, T('المنتجات', 'Products')], [0, T('المخزون', 'Stock')], [0, T('التسويق', 'Marketing')]] },
    { id: 'strategy', icon: 'compass', name: T('التخطيط', 'Strategy'), pages: [[0, T('التوقعات', 'Forecasts')], [0, T('السيناريوهات', 'Scenarios')], [0, T('المخاطر', 'Risks')]] },
    { id: 'legal', icon: 'scale', name: T('القانوني', 'Legal'), pages: [[0, T('المواعيد', 'Deadlines')], [0, T('العقود', 'Contracts')], [0, T('الضريبة', 'Tax')]] },
    { id: 'crew', icon: 'bot', name: T('الوكلاء', 'Agents'), pages: [['agents', T('المناوبة', 'Duty roster')], [0, T('الموافقات', 'Approvals')], [0, T('سير العمل', 'Workflows')], [0, T('الجودة', 'Quality')], [0, T('المكتب الافتراضي', 'Virtual office')]] },
  ];
  const centerOf = (page) => centers.find((c) => c.pages.some(([p]) => p === page));
  let center = centerOf(state.page), folded = innerWidth < 1180, theme0 = state.theme;
  const pageName = () => t(centerOf(state.page).pages.find(([p]) => p === state.page)[1]);
  /** Which parts of the scope act on a page: a control that would change nothing is not shown. */
  const acts = { home: ['scope', 'period'], finance: ['scope', 'period'], customers: ['scope'], agents: [] };

  /* ---------- the shell ---------- */
  const shell = () => {
    app.innerHTML = `<a class="skip" href="#page">${L('إلى المحتوى', 'To the content')}</a>
      <nav class="rail" aria-label="${L('المراكز', 'Centers')}"><span class="sign" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 3v18M5 4h9a5 5 0 0 1 0 10H5"/><path d="M9 9h5" stroke-width="1.5"/></svg></span><div class="rail-in" data-rule="tall"></div><button class="rail-me" data-act="me" data-k="me" aria-haspopup="menu" aria-label="${L('اللغة والمظهر', 'Language and theme')}">${icon('user-round')}</button></nav>
      <nav class="panel" aria-label="${L('صفحات المركز', 'Pages of the center')}"></nav>
      <div class="main"><header class="bar"></header><main id="page" tabindex="-1"></main></div>`;
    rail(false); panel(false); bar();
  };
  const rail = (move = true) => { const r = app.querySelector('.rail-in'); if (!r.children.length || !move) r.innerHTML = centers.map((c) => `<button data-act="center" data-id="${c.id}" data-k="ce-${c.id}">${icon(c.icon)}<span>${t(c.name)}</span></button>`).join(''); r.querySelectorAll('button').forEach((b) => (b.dataset.id === center.id ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current'))); A.rule(r, move); };
  const panel = (move = true) => {
    app.classList.toggle('folded', folded); const p = app.querySelector('.panel');
    p.innerHTML = `<h2>${t(center.name)}</h2><ul data-rule="tall">${center.pages.map(([id, n]) => `<li><button data-act="${id ? 'go' : 'nowhere'}" ${id ? `data-id="${id}"` : ''} data-k="pg-${t(n)}" ${id === state.page ? 'aria-current="page"' : ''}>${t(n)}</button></li>`).join('')}</ul><p class="demo">${t(PD.demo)}</p>`;
    const ul = p.querySelector('ul'); if (!folded) A.rule(ul, false); if (move && !kit.still()) ul.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 140 });
  };
  const bar = () => {
    const on = acts[state.page], b = app.querySelector('.bar');
    b.innerHTML = `<button class="ib" data-act="fold" data-k="fold" aria-expanded="${!folded}" aria-label="${L('لوح الصفحات', 'Pages panel')}">${icon('panel-right', { mirror: false, size: 18 }).replace('class="i"', `class="i ${L('', 'flip')}"`)}</button>
      <strong class="here">${pageName()}</strong>
      ${on.includes('scope') ? `<button class="who" data-act="who" data-k="who" aria-haspopup="menu"><span class="tx">${state.scope === 'all' ? t(PD.group) : t(PD.company(state.scope).name)}</span>${icon('chevron-down', { size: 16 })}</button>` : ''}
      ${on.includes('period') ? `<div class="tabs per" role="tablist" aria-label="${L('الفترة', 'Period')}">${PD.periods.map((p) => `<button role="tab" data-period="${p.id}" data-k="p-${p.id}" aria-selected="${p.id === state.period}" tabindex="${p.id === state.period ? 0 : -1}">${t(p.tab)}</button>`).join('')}</div>` : ''}
      <span class="gap"></span><span class="demo2">${t(PD.demo)}</span>
      <button class="ib fresh" data-act="refresh" data-k="refresh" aria-label="${L('حدّث الأرقام', 'Refresh the figures')}"><span>${L('حُدّثت', 'Updated')} ${fmt.run(A.freshAt)}</span>${icon('refresh-cw', { size: 16 })}</button>
      <button class="ib seek" data-act="find" data-k="find">${icon('search', { size: 16 })}<span>${L('ابحث', 'Search')}</span><kbd dir="ltr">Ctrl K</kbd></button>
      <button class="ib bell" data-act="notices" data-k="notices" aria-label="${L('الإشعارات', 'Notices')}">${icon('bell', { size: 18 })}<b>${count()}</b></button>`;
    const tb = b.querySelector('.per'); if (tb) A.rule(tb, false);
  };
  const count = () => fmt.count(PD.asks.filter((a) => !A.decided.has(a.id)).length);

  /* ---------- parts more than one page uses ---------- */
  const chg = (n, good = 1, words = A.against()) => (n === null ? '' : `${A.chg(n, good)} <span class="quiet">${words}</span>`);
  const askActs = (a) => (a.kind === 'approval' || a.kind === 'deadline' ? `<button class="b" data-act="yes" data-id="${a.id}" data-k="y-${a.id}">${a.kind === 'deadline' ? L('راجع', 'Review') : L('وافق', 'Approve')}</button>${a.kind === 'approval' ? `<button class="b lk no2" data-act="no" data-id="${a.id}" data-k="n-${a.id}">${L('ارفض', 'Refuse')}</button>` : ''}`
    : a.kind === 'risk' ? `<button class="b" data-act="go" data-id="finance" data-scope="${a.company}" data-k="g-${a.id}">${L('افتح حساب مرسى', 'Open Marsa')}</button>` : `<button class="b" data-act="retry" data-k="r-${a.id}">${L('أعد المحاولة', 'Try again')}</button>`);
  const records = (key, r) => `<div class="recs" data-f="recs-${key}"><div class="recs-h"><h3>${r.title}</h3><button class="ib" data-act="shutrecs" data-id="${key}" data-k="x-${key}" aria-label="${L('أغلق السجلات', 'Close the records')}">${icon('x', { size: 16 })}</button></div>${A.recordsTable(r)}</div>`;
  const opened = (key) => { const o = ui.open[key]; return o ? records(key, A.recordsOf(o.kind, o.i, o.days)) : ''; };
  const openRecs = (key, kind, days) => (i) => { const o = ui.open[key]; ui.open[key] = o && o.i === i && o.kind === kind ? null : { kind, i, days }; draw('list'); };

  /* ---------- home: a front page ---------- */
  const home = () => {
    const f = PD.figures(state.scope, state.period), lk = A.like(), asks = A.asks(), inn = PD.cashOf(state.scope, 30), one = state.scope !== 'all';
    const cos = PD.companies.map((c) => ({ c, f: PD.figures(c.id, state.period), l: A.like(c.id) })), top = Math.max(...PD.companies.flatMap((c) => PD.course(c.id).slice(-12).flatMap((r) => [r.revenue, r.plan])));
    const mobile = PD.agents.map((a) => `<li data-act="agent" data-id="${a.id}"><button data-k="ag-${a.id}"><strong>${t(a.name)}</strong>${A.st(a.state)}</button>${A.tally(a, 140)}<p class="quiet">${fmt.count(a.done)} ${L('من', 'of')} ${fmt.count(a.of)}</p><p>${t(a.now)}</p></li>`).join('');
    return `<div class="home">
      <h1 data-f="h1">${A.say.home()}</h1>
      <section class="lead" data-f="lead">
        <div><p class="lab">${L('الإيرادات', 'Revenue')}${A.c()}${t(per().name)}</p><p class="huge${A.long(f.now.revenue)}">${fig('rev', f.now.revenue, 'big')}</p>
          <p class="cmp">${chg(f.change('revenue'))}</p>
          <div class="pl-line">${A.bullet(f.now.revenue, f.now.plan, Math.max(f.now.revenue, f.now.plan) * 1.06, 'home-plan')}<p><span>${pct(f.now.revenue / f.now.plan)} ${L('من الخطة', 'of plan')}</span><span class="quiet">${L('الخطة', 'Plan')} ${fig('plan', f.now.plan, 'short')}</span></p></div></div>
        ${A.cx('home-rev', 218, A.course({ key: 'hr', scope: state.scope, period: state.period, of: 'revenue', plan: true, name: L('الإيرادات', 'Revenue'), label: L('الإيرادات بالشهر، 24 شهرًا', 'Revenue by month, 24 months'), open: openRecs('hr', 'month') }))}
      </section>${opened('hr')}
      <dl class="strip" data-f="strip">
        <div><dt>${L('صافي الربح', 'Net profit')}</dt><dd>${fig('net', f.now.net, 'short')}</dd><dd class="sub">${f.now.net === null ? L('التكاليف لم تصل', 'The costs have not arrived') : chg(lk.change('net'), 1, lk.out.length ? A.without(lk.out) : A.against()) || L('لا مقارنة: كانت خسارة', 'No comparison: it was a loss')}</dd></div>
        <div><dt>${L('الهامش', 'Margin')}</dt><dd>${fig('margin', f.now.margin, 'share')}</dd><dd class="sub quiet">${f.before.margin === null ? '' : `${L('كان', 'was')} ${pct(f.before.margin, 1)} ${L('في', 'in')} ${t(per().before)}`}</dd></div>
        <div><dt>${L('النقد اليوم', 'Cash today')}</dt><dd>${fig('cash', f.cash, 'short')}</dd><dd class="sub">${chg(f.cashChange, 1, L('في 30 يومًا', 'in 30 days'))}</dd></div>
        <div><dt>${L('على العملاء', 'Owed by customers')}</dt><dd>${fig('owed', f.owed, 'short')}</dd><dd class="sub"><span class="quiet">${L('منها متأخر', 'of it late')}</span> ${fmt.short(f.late)}</dd></div>
      </dl>
      <div class="front">
        <section data-f="needs"><h2>${A.say.asks(asks.length, asks[0])}</h2>
          ${asks.length ? `<ol class="asks">${asks.map((a) => `<li data-f="ask-${a.id}"><span class="due ${a.rank === 1 ? 'now' : ''}">${t(a.due)}</span><div><h3>${t(a.title)}</h3><p>${t(a.why)}${a.amount ? `<br>${fmt.money(a.amount)}` : ''}</p></div><div class="as">${askActs(a)}</div></li>`).join('')}</ol>` : `<div class="empty"><p>${L('كل ما طُلب منك أُجيب. يظهر الجديد هنا ساعة يصل.', 'All that was asked of you is answered. What is new stands here as it arrives.')}</p></div>`}
        </section>
        <section data-f="cos"><h2>${A.say.companies()}</h2>
          <table class="cos"><thead><tr><td class="unit">${L('إيراد 2026 بالشهر، على مقياس واحد', 'Revenue of 2026 by month, on one scale')}</td>${cos.map(({ c }) => `<th scope="col" class="${state.scope === c.id ? 'sel' : ''}"><button data-act="scope" data-id="${c.id}" data-k="co-${c.id}">${t(c.short)}</button><span>${t(c.place)}</span></th>`).join('')}</tr></thead><tbody>
          <tr class="dr"><td></td>${cos.map(({ c }) => `<td class="${state.scope === c.id ? 'sel' : ''}">${A.cx(`mini-${c.id}`, 108, A.course({ key: `m-${c.id}`, scope: c.id, period: state.period, of: 'revenue', plan: true, last: 12, max: top, tiny: true, sr: false }), 'plain')}</td>`).join('')}</tr>
          ${[[L('الإيرادات', 'Revenue'), ({ f: x }) => cell(x.now.revenue)], [L(`عن ${t(per().before)}`, `On ${t(per().before)}`), ({ f: x }) => A.chg(x.change('revenue'))], [L('من الخطة', 'Of plan'), ({ f: x }) => fmt.share(x.now.revenue / x.now.plan, 0)], [L('صافي الربح', 'Net profit'), ({ f: x }) => (x.now.net === null ? `<span class="na">${L('لم يصل', 'Not arrived')}</span>` : `<span class="${x.now.net < 0 ? 'loss' : ''}">${cell(x.now.net)}</span>`)], [L('الهامش', 'Margin'), ({ f: x }) => (x.now.margin === null ? `<span class="na">${L('لم يصل', 'Not arrived')}</span>` : fmt.share(x.now.margin))]].map(([h, w], i) => `<tr><th scope="row">${h}${i === 0 || i === 3 ? ' <span class="cur">KWD</span>' : ''}</th>${cos.map((x) => `<td class="num ${state.scope === x.c.id ? 'sel' : ''}">${w(x)}</td>`).join('')}</tr>`).join('')}
          <tr><th scope="row">${L('بعملتها', 'Own currency')}</th>${cos.map(({ c, f: x }) => `<td class="num ${state.scope === c.id ? 'sel' : ''}">${fmt.short(x.now.revenue / c.rate, c.currency)}</td>`).join('')}</tr></tbody></table>
          ${f.now.missing.length || !one ? `<p class="src" data-source role="status">${A.sourceHTML()}</p>` : ''}
        </section>
      </div>
      <section class="money" data-f="money"><div><h2>${L(`دخل في 30 يومًا ${sum(inn, (d) => d.in) > -sum(inn, (d) => d.out) ? 'أكثر' : 'أقل'} مما خرج`, `${sum(inn, (d) => d.in) > -sum(inn, (d) => d.out) ? 'More' : 'Less'} came in than went out in 30 days`)}</h2>
        <dl class="kv mo"><div><dt>${L('دخل', 'In')}</dt><dd>${cell(sum(inn, (d) => d.in), 'KWD', true)}</dd></div><div><dt>${L('خرج', 'Out')}</dt><dd>${cell(sum(inn, (d) => d.out), 'KWD', true)}</dd></div><div><dt>${L('الرصيد', 'Balance')}</dt><dd>${cell(f.cash, 'KWD', true)}</dd></div></dl></div>
        ${A.cx('home-cash', 216, A.cash({ key: 'hc', scope: state.scope, days: 30, weeks: 0, split: 0.48, open: openRecs('hc', 'day', 30) }))}</section>${opened('hc')}
      <section class="duty" data-f="duty"><h2>${A.say.agents()}</h2><ul>${mobile}</ul></section></div>`;
  };

  /* ---------- finance: a statement, its waterfall in the rows themselves ---------- */
  const finance = () => {
    const f = PD.figures(state.scope, state.period), st = A.statement(), lk = A.like(), who = state.scope, last = PD.course(who), good = last.filter((r) => r.net !== null && !r.partial), best = good.reduce((a, r) => (r.net > a.net ? r : a));
    const move = !st || !lk.get ? [] : ['cost', ...PD.expenseKinds.map((k) => k.id)].map((id) => ({ id, d: lk.get('now', id) === null ? 0 : (lk.get('now', id) / lk.get('now', 'revenue') - lk.get('before', id) / lk.get('before', 'revenue')) * 100 })).sort((a, b) => Math.abs(b.d) - Math.abs(a.d)).slice(0, 4), label = (id) => t(id === 'cost' ? { ar: 'تكلفة المبيعات', en: 'Cost of sales' } : PD.expenseKinds.find((k) => k.id === id).name);
    const bar = (r, p, i) => `<td class="wf" aria-hidden="true"><span>${p ? '' : `<u style="transform:translateX(${st.zero * 100}%)"></u>`}<i class="${p ? 'part' : r.total ? 'tot' : r.unknown ? 'unk' : 'cut'}${(p ? p.v : r.value) < 0 && r.total ? ' neg' : ''}" data-geo="wf-${r.id}${p ? `-${p.c.id}` : ''}" style="transform:translateX(${((p || r).x * 100).toFixed(3)}%) scaleX(${Math.max((p || r).w, 0.0015).toFixed(5)})"></i>${p || r.share === null ? '' : `<em class="${r.x + r.w > 0.86 ? 'in' : ''}" style="transform:translateX(${(r.x + r.w > 0.86 ? r.x * 100 - 100 : (r.x + r.w) * 100).toFixed(3)}%)">${fmt.share(r.total ? r.share : -r.share)}</em>`}${i < st.rows.length - 1 || p ? `<b style="transform:translateX(${(r.end * 100).toFixed(3)}%)"></b>` : ''}${i > 0 && !p ? `<b class="top" style="transform:translateX(${(st.rows[i - 1].end * 100).toFixed(3)}%)"></b>` : ''}</span></td>`;
    const rows = !st ? '' : st.rows.map((r, i) => { const can = !!r.parts?.length, on = ui.step === r.id; return `<tr data-f="st-${r.id}" class="${r.total ? 'sumr' : ''}${on ? ' on' : ''}${can ? ' can' : ''}" ${can ? `data-act="step" data-id="${r.id}"` : ''}><th scope="row">${can ? `<button data-k="st-${r.id}" aria-expanded="${on}">${icon(on ? 'minus' : 'plus', { size: 14 })}${t(r.name)}</button>` : `<span class="nob">${t(r.name)}</span>`}</th><td class="num">${fig(`st-${r.id}`, r.value, 'bare')}</td><td class="num">${r.change === null ? '' : r.total ? A.chg(r.change) : A.costChg(r.change, lk.change('revenue'))}</td>${bar(r, null, i)}</tr>${on ? r.parts.map((p) => `<tr class="sub" data-f="st-${r.id}-${p.c.id}"><th scope="row"><span class="nob">${t(p.c.name)}</span></th><td class="num">${cell(p.v)}</td><td class="num">${p.change === null || p.change === undefined ? '' : r.total ? A.chg(p.change) : A.costChg(p.change, A.like(p.c.id).change('revenue'))}</td>${bar(r, p, i)}</tr>`).join('') : ''}`; }).join('');
    const ahead = PD.cashAhead(who), stops = ui.days === 90 ? [3, 7, 12] : [0, 1, 3], plans = who === 'all' ? [...PD.companies.map((c) => { const x = PD.figures(c.id, state.period).now; return { id: c.id, n: t(c.name), v: x.revenue, p: x.plan }; })].sort((a, b) => a.v - a.p - (b.v - b.p)) : PD.course(who).slice(-6).reverse().map((r) => ({ id: +r.month, n: fmt.month(r.month, { month: 'long' }), v: r.revenue, p: r.plan })), pm = Math.max(...plans.flatMap((x) => [x.v, x.p])) * 1.02, gapv = plans.map((x) => x.v - x.p), short = gapv.filter((x) => x < 0).length;
    const worst = plans.reduce((a, x) => (x.v - x.p < a.v - a.p ? x : a));
    return `<div class="fin">
      <section class="col1" data-f="c1"><h1>${A.say.finance()}</h1>
        <p class="lab">${L('صافي الربح', 'Net profit')}${A.c()}${t(per().name)}</p><p class="huge mid${A.long(f.now.net)}">${fig('net-full', f.now.net, 'big')}</p>
        <p class="cmp">${f.now.net === null ? '' : lk.change('net') === null ? (lk.get('before', 'net') === null ? L('لا مقارنة: ديسمبر بلا تكاليف', 'No comparison: December has no costs') : `${L('كان', 'It was')} ${fmt.money(lk.get('before', 'net'))} ${L('في', 'in')} ${t(per().before)}`) : chg(lk.change('net'))}${lk.out.length && f.now.net !== null && lk.change('net') !== null ? `<br><span class="quiet">${A.without(lk.out)}</span>` : ''}</p>
        ${A.cx('fin-net', 150, A.course({ key: 'fn', scope: who, period: state.period, of: 'net', every: 6, name: L('صافي الربح', 'Net profit'), label: L('صافي الربح بالشهر، 24 شهرًا', 'Net profit by month, 24 months'), open: openRecs('fn', 'month') }))}
        <p class="note">${L('أعلى شهر', 'Best month')}: ${fmt.month(best.month, { month: 'long', year: 'numeric' })}${A.c()}${fmt.short(best.net)}${last.at(-1).partial && who === 'all' ? `. ${L('المخطط بخطوط: بلا دانة', 'Hatched: without Dana')}` : ''}</p>
        ${move.length ? `<h3>${L('ما تغيّر من كل 100 دينار', 'What changed in every 100 dinars')}</h3><dl class="kv">${move.map((m) => `<div><dt>${label(m.id)}</dt><dd>${Math.abs(m.d) < 0.05 ? `<span class="quiet">${L('كما كان', 'as it was')}</span>` : `${m.d > 0 ? L('أخذت', 'took') : L('وفّرت', 'saved')} ${fmt.run(Math.abs(m.d).toFixed(1))} ${m.d > 0 ? L('أكثر', 'more') : ''}`}</dd></div>`).join('')}</dl>` : ''}
      </section>
      <section class="col2" data-f="c2"><div class="hd"><h2>${L('من الإيراد إلى صافي الربح', 'From revenue to net profit')}</h2><span class="note">${t(per().name)}</span></div>
        ${st ? `<table class="stm ${st.rows.length < 10 ? 'few' : ''}"><thead><tr><th scope="col">${L('البند', 'Line')}</th><th scope="col" class="num">${L('المبلغ', 'Amount')} <span class="cur">KWD</span></th><th scope="col" class="num">${A.against()}${lk.out.length ? `<br>${L(`بلا ${A.and(lk.out.map(name))}`, `without ${A.and(lk.out.map(name))}`)}` : ''}</th><th scope="col" class="wfh">${L('والنسبة من الإيراد المعروف تكلفته', 'With the share of the revenue whose costs are known')}</th></tr></thead><tbody>${rows}</tbody></table>` : `<div class="empty"><h3>${L('لا قائمة بلا تكاليف', 'No statement without costs')}</h3><p>${L(`الإيراد معروف: ${fmt.money(f.now.revenue)}. تظهر الخطوات حين تصل التكاليف.`, `The revenue is known: ${fmt.money(f.now.revenue)}. The steps stand here when the costs arrive.`)}</p></div>`}
        ${st ? `<p class="note key">${L('يتلوّن البند إذا سبق الإيراد أو تخلف عنه بثلاث نقاط.', 'A cost takes colour when it runs three points ahead of the revenue, or behind it.')}</p>` : ''}${f.now.missing.length ? `<p class="src" data-source role="status">${A.sourceHTML()}</p>` : ''}
      </section>${opened('fn')}
      <section class="flow" data-f="flow"><div class="hd"><h2>${A.say.cash()}</h2><div class="tabs" role="tablist" aria-label="${L('مدى النقد', 'Span of the cash')}">${[90, 30].map((d) => `<button role="tab" data-act="days" data-id="${d}" data-k="d-${d}" aria-selected="${ui.days === d}" tabindex="${ui.days === d ? 0 : -1}">${L(d === 90 ? '90 يومًا' : '30 يومًا', `${d} days`)}</button>`).join('')}</div></div>
        <div class="flow-in">${A.cx('fin-cash', 348, A.cash({ key: 'fc', scope: who, days: ui.days, weeks: ui.days === 90 ? 13 : 4, open: openRecs('fc', 'day', ui.days) }))}
        <table class="led ahead"><thead><tr><th scope="col">${L('التوقع حتى', 'Forecast to')}</th><th scope="col" class="num">${L('الأدنى', 'Low')}</th><th scope="col" class="num">${L('الأوسط', 'Middle')}</th><th scope="col" class="num">${L('الأعلى', 'High')}</th></tr></thead><tbody>${stops.map((i) => `<tr><th scope="row">${fmt.day(ahead[i].day)}</th>${['low', 'mid', 'high'].map((k) => `<td class="num">${fmt.short(ahead[i][k], 'KWD', true)}</td>`).join('')}</tr>`).join('')}</tbody></table></div></section>${opened('fc')}
      <section class="plan" data-f="plan"><h2>${short ? L(`${worst.n} أبعد ما يكون عن الخطة: ينقصها ${fmt.short(worst.p - worst.v)}`, `${worst.n} is furthest from plan: ${fmt.short(worst.p - worst.v)} short`) : L('لا أحد دون الخطة', 'Nobody is short of plan')}</h2><span class="note">${who === 'all' ? t(per().name) : L('آخر ستة أشهر', 'The last six months')}</span>
        <table class="led"><thead><tr><th scope="col">${who === 'all' ? L('الشركة', 'Company') : L('الشهر', 'Month')}</th><th scope="col" class="buh">${L('العمود هو الفعلي، والخط هو الخطة', 'The bar is the actual, the stroke is the plan')}</th><th scope="col" class="num">${L('الفعلي', 'Actual')} <span class="cur">KWD</span></th><th scope="col" class="num">${L('الخطة', 'Plan')} <span class="cur">KWD</span></th><th scope="col" class="num">${L('الفرق', 'Difference')}</th></tr></thead><tbody>${plans.map((x) => `<tr data-f="pl-${x.id}"><th scope="row">${x.n}</th><td>${A.bullet(x.v, x.p, pm, `pl-${x.id}`)}</td><td class="num">${cell(x.v)}</td><td class="num quiet">${cell(x.p)}</td><td class="num">${A.chg(x.v / x.p - 1)}</td></tr>`).join('')}</tbody></table></section></div>`;
  };

  /* ---------- customers: a register with a reading column ---------- */
  const heads = () => [['name', L('العميل', 'Customer')], [null, L('الشركة', 'Company')], ['owed', L('عليه', 'Owes')], ['late', L('منه متأخر', 'Of it late')], [null, L('الأعمار', 'Ages')], ['days', L('أيام التأخر', 'Days late')]];
  const rowsHTML = () => {
    const l = A.filtered(), open = current(); if (!l.length) return `<tr class="none-r" data-f="none"><td colspan="6"><div class="empty"><h3>${ui.q ? L(`لا عميل باسم «${kit.esc(ui.q)}»`, `No customer by the name “${kit.esc(ui.q)}”`) : L('لا عميل في هذه الحالة', 'No customer in this state')}</h3><p>${state.scope === 'all' ? L('جرّب جزءًا من الاسم أو رقم العميل.', 'Try part of the name, or the number of the customer.') : L(`البحث الآن في ${name(state.scope)} وحدها.`, `The search is in ${name(state.scope)} alone.`)}</p><div class="bs"><button class="b" data-act="clear" data-k="clear">${L('امسح البحث والتصفية', 'Clear the search and the filter')}</button>${state.scope === 'all' ? '' : `<button class="b lk" data-act="widen" data-k="widen">${L('ابحث في المجموعة كلها', 'Search the whole group')}</button>`}</div></div></td></tr>`;
    return l.map((c) => `<tr data-f="c-${c.id}" data-act="cust" data-id="${c.id}" class="${open?.id === c.id ? 'on' : ''}"><th scope="row"><button data-k="c-${c.id}" ${open?.id === c.id ? 'aria-current="true"' : ''}>${t(c.name)}</button></th><td class="quiet">${t(PD.company(c.company).short)}</td><td class="num">${cell(c.owed)}</td><td class="num ${c.state === 'late' ? 'loss' : ''}">${cell(c.late)}</td><td class="agc">${A.aging(c.aging, `row-${c.id}`)}</td><td class="num dy">${c.state === 'fine' ? '' : A.st(c.state)} <span>${fmt.count(c.days)}</span></td></tr>`).join('');
  };
  const current = () => (ui.cust === null ? null : PD.customers.find((c) => c.id === ui.cust && (state.scope === 'all' || c.company === state.scope)) || (innerWidth < 1100 ? null : [...A.customers()].sort((a, b) => b.days - a.days)[0]));
  const recHead = (c) => `<header><div><h2 tabindex="-1">${t(c.name)}</h2><p class="note">${fmt.run(c.id, 'id')}${A.c()}${t(PD.company(c.company).name)}</p></div><button class="ib" data-act="shutcust" data-k="shutcust" aria-label="${L('أغلق السجل', 'Close the record')}">${icon('x', { size: 18 })}</button></header>`;
  const filters = () => { const all = A.customers(), n = (k) => all.filter((c) => k === 'all' || c.state === k).length; return ['all', 'late', 'watch', 'fine'].map((k) => `<button role="tab" data-act="filter" data-id="${k}" data-k="f-${k}" aria-selected="${ui.filter === k}" tabindex="${ui.filter === k ? 0 : -1}">${k === 'all' ? L('الكل', 'All') : t(A.custState[k])} ${fmt.count(n(k))}</button>`).join(''); };
  const customers = () => {
    const list = A.customers(), owed = sum(list, (c) => c.owed), late = sum(list, (c) => c.late), ages = PD.agingOf(state.scope), c = current(); let at = 0;
    return `<div class="reg ${c ? '' : 'alone'}"><div class="reg-l">
      <h1 data-f="rh">${A.say.late(list)}</h1>
      <section class="owed" data-f="owed"><div><p class="lab">${L('متأخر على العملاء', 'Late from customers')}</p><p class="huge mid">${fig('late-full', late, 'big')}</p></div><p class="note">${L(`من ${fmt.money(owed)} لم تُدفع`, `of ${fmt.money(owed)} not yet paid`)}<br>${pct(late / owed)} ${L('منها فات موعده', 'of it is past its date')}</p></section>
      <div class="agl" data-f="agl">${A.aging(ages.map((a) => a.value), 'all-ages', { bare: true })}<ol>${ages.map((a, i) => { const w = a.value / owed; at += w; return `<li style="flex:${Math.max(w, 0.12)}"><span><i class="k ag${i}"></i>${t(a.name)}</span><b>${fmt.short(a.value)}</b></li>`; }).join('')}</ol></div>
      <div class="tools" data-f="tools"><div class="tabs" role="tablist" aria-label="${L('الحالة', 'State')}">${filters()}</div><label class="q">${icon('search', { size: 16 })}<input type="search" data-k="q" value="${kit.esc(ui.q)}" placeholder="${L('اسم أو رقم', 'Name or number')}" aria-label="${L('ابحث في العملاء', 'Search the customers')}"></label></div>
      <table class="rg"><thead><tr data-f="rgh">${heads().map(([k, h]) => `<th scope="col" class="${k && k !== 'name' ? 'num' : ''}" ${k ? `aria-sort="${ui.sort === k ? (ui.down ? 'descending' : 'ascending') : 'none'}"` : ''}>${k ? `<button data-act="sort" data-id="${k}" data-k="s-${k}">${h}${ui.sort === k ? icon(ui.down ? 'arrow-down' : 'arrow-up', { size: 14 }) : ''}</button>` : h}${k === 'owed' || k === 'late' ? ' <span class="cur">KWD</span>' : ''}</th>`).join('')}</tr></thead><tbody id="rows">${rowsHTML()}</tbody></table>
    </div>${c ? `<aside class="rec" aria-label="${L('سجل العميل', 'Record of the customer')}">${recHead(c)}${A.record(c)}</aside>` : ''}</div>`;
  };

  /* ---------- agents: a duty roster with the hand-over ---------- */
  const agents = () => {
    const all = PD.agents, done = sum(all, (a) => a.done), of = sum(all, (a) => a.of), pay = PD.asks.find((a) => a.id === 'pay'), end = { faris: 'costs', salem: 'pay', omar: 'bill' }, H = 372, t0 = 9, t1 = 11, hour = (s) => { const [h, m] = s.split(':').map(Number); return (h + m / 60 - t0) / (t1 - t0); };
    const desk = Object.entries(end).map(([who, id]) => { const a = PD.asks.find((x) => x.id === id), over = A.decided.has(id), n = PD.handoffs.find((h) => h[0] === who && h[1] === 'you')[2]; return `<li data-who="${who}"><p class="note">${L(`${fmt.count(n)} من ${t(PD.agent(who).name)}`, `${fmt.count(n)} from ${t(PD.agent(who).name)}`)}</p><h3>${t(a.title)}</h3>${over ? `<p class="quiet">${A.decided.get(id) ? L('وافقت', 'You approved') : L('رفضت', 'You refused')}</p>` : `<div class="as">${askActs(a)}</div>`}</li>`; }).join('');
    const rows = all.map((a) => { const on = ui.agent === a.id, inn = PD.handoffs.filter((h) => h[1] === a.id), out = PD.handoffs.filter((h) => h[0] === a.id), nm = (id) => (id === 'you' ? L('أنت', 'you') : t((PD.agent(id) || PD.sources.find((s) => s.id === id)).name)), logs = PD.log.filter((x) => x.who === a.id), q = (v) => `${((v - 0.85) / 0.15) * 100}%`;
      return `<tr data-f="a-${a.id}" data-act="openagent" data-id="${a.id}" class="${on ? 'on' : ''}"><th scope="row"><button data-k="a-${a.id}" aria-expanded="${on}"><strong>${t(a.name)}</strong><small>${t(a.job)}</small></button></th><td>${A.st(a.state)}</td><td class="now">${t(a.now)}</td><td class="tl">${A.tally(a, 138)}<span>${fmt.count(a.done)} ${L('من', 'of')} ${fmt.count(a.of)}</span></td>
        <td class="ql"><span class="dot" aria-hidden="true"><i style="left:${q(a.goal)}"></i><b class="${a.quality < a.goal ? 'under' : ''}" style="left:${q(a.quality)}"></b></span><span>${fmt.share(a.quality, 0)} <small>${a.quality < a.goal ? L('دون الهدف', 'under goal') : L('الهدف', 'goal')} ${fmt.share(a.goal, 0)}</small></span></td><td class="dayc"><span class="day" aria-hidden="true">${logs.map((x) => `<i style="left:${hour(x.at) * 100}%"></i><em style="${hour(x.at) > 0.5 ? `right:${(1 - hour(x.at)) * 100}%` : `left:${hour(x.at) * 100}%`}">${x.at}</em>`).join('')}</span></td></tr>
        ${on ? `<tr class="sub" data-f="a-${a.id}-in"><td colspan="6"><div class="ag-in"><div><h3>${L('يستلم من', 'Receives from')}</h3><p>${inn.map((h) => `${nm(h[0])} ${fmt.count(h[2])}`).join(A.c()) || L('لا أحد اليوم', 'nobody today')}</p></div><div><h3>${L('يسلّم إلى', 'Hands over to')}</h3><p>${out.map((h) => `${nm(h[1])} ${fmt.count(h[2])}`).join(A.c()) || L('لا أحد اليوم', 'nobody today')}</p></div><div><h3>${L('آخر ما كتبه', 'Last entry')}</h3><p>${logs.map((x) => `${fmt.run(x.at)} ${t(x.text)}`).join('<br>') || L('لا شيء اليوم', 'nothing today')}</p></div></div></td></tr>` : ''}`; }).join('');
    return `<div class="crew">
      <header data-f="ah"><p class="huge">${fig('done', done, 'count')}</p><div><h1>${A.say.agents()}</h1><p class="note">${L(`عملًا أُنجز اليوم من ${fmt.count(of)}، وبقي ${fmt.count(of - done)}`, `pieces of work done today of ${fmt.count(of)}; ${fmt.count(of - done)} are left`)}</p></div></header>
      <section class="hand" data-f="hand"><div class="hand-d"><p class="note">${L('العمل يمر من المصادر إلى الوكلاء ثم إليك. العرض بعدد الأعمال.', 'Work goes from the sources through the agents to you. The width is the number of pieces.')}</p>${A.cx('hand', H, A.hand({ ends: () => ({ faris: 46, salem: 170, omar: 294 }) }), 'plain')}</div><ol class="desk">${desk}</ol></section>
      <section data-f="ros" class="ros"><table class="rs"><thead><tr><th scope="col">${L('الوكيل', 'Agent')}</th><th scope="col">${L('الحالة', 'State')}</th><th scope="col">${L('العمل الآن', 'Work now')}</th><th scope="col">${L('أنجز من المعطى', 'Done of given')}</th><th scope="col">${L('الجودة، من 85 إلى 100%', 'Quality, 85 to 100%')}</th><th scope="col" class="dayh"><span dir="ltr"><i>09:00</i><i>10:00</i><i>11:00</i></span></th></tr></thead><tbody>${rows}</tbody></table></section>
      <div class="two"><section data-f="evi"><h2>${A.decided.has('pay') ? L('الرسائل الثلاث أُجيب عنها', 'The three reminders are answered') : L('قبل أن توافق: ثلاث رسائل إلى ثلاثة عملاء', 'Before you approve: three reminders to three customers')}</h2><p class="note">${t(pay.why)}. ${L('أعدّها سالم.', 'Prepared by Salem.')}</p>${A.evidenceTable(pay)}${A.decided.has('pay') ? '' : `<div class="bs"><button class="b main" data-act="yes" data-id="pay" data-k="y-pay2">${L('وافق', 'Approve')}</button><button class="b" data-act="no" data-id="pay" data-k="n-pay2">${L('ارفض', 'Refuse')}</button></div>`}</section>
        <section data-f="log"><h2>${L('مجرى اليوم', 'The course of the day')}</h2><ol class="log">${PD.log.map((x) => `<li data-who="${x.who}"><time>${fmt.run(x.at)}</time><strong>${t(PD.agent(x.who).name)}</strong><p>${t(x.text)}</p></li>`).join('')}</ol></section></div></div>`;
  };

  const pages = { home, finance, customers, agents };

  /* ---------- drawing the page ---------- */
  let host;
  const put = () => { const side = host.querySelector('.rec')?.scrollTop; host.innerHTML = pages[state.page](); A.drawAll(host, moving); A.settle(host); host.querySelectorAll('.tabs').forEach((b) => A.rule(b, false)); if (side && !moving) { const r = host.querySelector('.rec'); if (r) r.scrollTop = side; } };
  let moving = false, fell = false;
  /** The steps of the waterfall fall in order, once in a visit. */
  const fall = () => { if (fell || state.page !== 'finance' || kit.still()) return; fell = true; host.querySelectorAll('.stm tbody tr').forEach((r, i) => { const b = r.querySelector('.wf i'), l = r.querySelectorAll('.wf b'); b?.animate([{ opacity: 0, transform: `translateY(-34px) ${b.style.transform}` }, { opacity: 1, transform: b.style.transform }], { duration: 200, delay: i * 45, fill: 'backwards', easing: A.EASE }); l.forEach((x) => x.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 120, delay: i * 45 + 120, fill: 'backwards' })); }); };
  const draw = (how) => {
    host = app.querySelector('#page'); const el = document.activeElement, key = host.contains(el) ? el.dataset.k : null, at = el?.selectionStart; moving = how === 'data';
    if (how === 'list') A.flip(host, put); else put();
    fall();
    if (how === 'page') { scrollTo(0, 0); if (!kit.still()) host.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160, easing: 'ease-out' }); }
    if (key) { const n = A.focusKey(key); n?.focus({ preventScroll: true }); if (at !== undefined && at !== null && n?.setSelectionRange) n.setSelectionRange(at, at); }
    document.title = `${pageName()} | Premier Dash`;
  };
  A.redraw = (how) => { draw(how); const b = app.querySelector('.bell b'); if (b) b.innerHTML = count(); };

  const rows = () => A.flip(host, () => { host.querySelector('#rows').innerHTML = rowsHTML(); });
  document.addEventListener('input', (e) => { if (e.target.dataset.k === 'q') { ui.q = e.target.value; rows(); } });
  document.addEventListener('pointerover', (e) => { if (state.page === 'agents') { const w = e.target.closest('[data-who],.rs tbody tr[data-id]'); if (w) A.lightHand?.(w.dataset.who || w.dataset.id); else if (!e.target.closest('.cx')) A.lightHand?.(null); } });

  /* ---------- acts ---------- */
  const popover = (from, html, onpick) => {
    document.querySelector('.pop')?.remove(); const p = document.createElement('div'), r = from.getBoundingClientRect(); p.className = 'pop'; p.setAttribute('role', 'menu'); p.innerHTML = html; document.body.append(p);
    const w = p.offsetWidth, h = p.offsetHeight, rtl = state.lang === 'ar', x = Math.max(8, Math.min(innerWidth - w - 8, rtl ? r.right - w : r.left)), side = from.classList.contains('rail-me'); p.style.left = `${side ? (rtl ? r.left - w - 8 : r.right + 8) : x}px`; p.style.top = `${side ? r.bottom - h : r.bottom + 6}px`;
    const items = [...p.querySelectorAll('button')], off = (focus) => { p.remove(); removeEventListener('pointerdown', out, true); if (focus) (from.isConnected ? from : A.focusKey(from.dataset.k))?.focus(); }, out = (e) => { if (!p.contains(e.target)) off(from.contains(e.target)); }; addEventListener('pointerdown', out, true);
    (p.querySelector('[aria-checked="true"]') || items[0]).focus(); p.onkeydown = (e) => { const i = items.indexOf(document.activeElement); if (e.key === 'Escape') { e.stopPropagation(); off(true); } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); items.at((i + (e.key === 'ArrowDown' ? 1 : -1)) % items.length).focus(); } else if (e.key === 'Tab') off(true); };
    p.onclick = (e) => { const b = e.target.closest('button'); if (b) { off(true); onpick(b.dataset); } };
  };
  const goto = (id, scope) => { center = centerOf(id); set({ page: id, ...(scope && { scope }) }); };
  const act = {
    center: (d) => { center = centers.find((c) => c.id === d.id); const p = center.pages.find(([x]) => x); if (p) goto(p[0]); else { folded = false; panel(); } rail(); },
    go: (d) => goto(d.id, d.scope), nowhere: () => A.toast(L('هذه الصفحة ليست في الدراسة. المرسوم أربع صفحات.', 'This page is not in the study. Four pages are drawn.')),
    fold: () => { folded = !folded; const m = app.querySelector('.main'), a = m.getBoundingClientRect(); panel(false); app.querySelector('[data-act=fold]').setAttribute('aria-expanded', !folded); const b = m.getBoundingClientRect(), d = state.lang === 'ar' ? a.right - b.right : a.left - b.left; draw('still'); if (!kit.still()) m.animate([{ transform: `translateX(${d}px)` }, { transform: 'none' }], { duration: 200, easing: A.EASE }); },
    who: (d, el) => popover(el, [['all', t(PD.group), ''], ...PD.companies.map((c) => [c.id, t(c.name), `${t(c.place)}${A.c()}${c.currency}`])].map(([id, n, s]) => `<button role="menuitemradio" aria-checked="${state.scope === id}" data-id="${id}"><span>${n}</span><small>${s}</small></button>`).join(''), (x) => set({ scope: x.id })),
    me: (d, el) => popover(el, `<p>${L('اللغة', 'Language')}</p><button role="menuitemradio" aria-checked="${state.lang === 'ar'}" data-lang="ar"><span>العربية</span></button><button role="menuitemradio" aria-checked="${state.lang === 'en'}" data-lang="en"><span>English</span></button><p>${L('المظهر', 'Theme')}</p><button role="menuitemradio" aria-checked="${state.theme === 'light'}" data-theme="light"><span>${L('نهاري', 'Light')}</span></button><button role="menuitemradio" aria-checked="${state.theme === 'dark'}" data-theme="dark"><span>${L('ليلي', 'Dark')}</span></button>`, (x) => set({ ...(x.lang && { lang: x.lang }), ...(x.theme && { theme: x.theme }) })),
    scope: (d) => set({ scope: state.scope === d.id ? 'all' : d.id }),
    refresh: () => A.refresh(app.querySelector('#page'), () => { bar(); draw('still'); A.focusKey('refresh')?.focus({ preventScroll: true }); }),
    retry: () => A.retry(), shutrecs: (d) => { ui.open[d.id] = null; draw('list'); }, agent: (d) => { ui.agent = d.id; goto('agents'); },
    step: (d) => { ui.step = ui.step === d.id ? null : d.id; draw('list'); }, days: (d) => { ui.days = +d.id; ui.open.fc = null; draw('list'); },
    cust: (d) => { ui.cust = d.id; moving = true; draw('data'); }, shutcust: () => { const k = `c-${current()?.id}`; ui.cust = null; draw('list'); A.focusKey(k)?.focus({ preventScroll: true }); },
    filter: (d) => { ui.filter = d.id; const b = app.querySelector('.tools .tabs'); b.querySelectorAll('[role=tab]').forEach((x) => { x.setAttribute('aria-selected', x.dataset.id === d.id); x.tabIndex = x.dataset.id === d.id ? 0 : -1; }); A.rule(b); rows(); }, sort: (d) => { ui.down = ui.sort === d.id ? !ui.down : d.id !== 'name'; ui.sort = d.id; draw('list'); }, clear: () => { ui.q = ''; ui.filter = 'all'; draw('list'); A.focusKey('q')?.focus(); }, widen: () => set({ scope: 'all' }),
    openagent: (d) => { ui.agent = ui.agent === d.id ? null : d.id; draw('list'); },
    yes: (d) => ask(d.id, true), no: (d) => ask(d.id, false), find: () => find(), notices: () => notices(),
  };
  A.act = act;
  const ask = (id, yes) => { const a = PD.asks.find((x) => x.id === id), d = A.modal('ask', A.effect(a, yes).title, A.askHTML(a, yes)); d.querySelector('[data-yes]').onclick = async () => { await d.shut(); A.decide(id, yes); }; };
  const notices = () => {
    const asks = PD.asks.filter((a) => !A.decided.has(a.id)), d = A.modal('side', L('الإشعارات', 'Notices'), `<div class="side-h"><h2>${L('الإشعارات', 'Notices')}</h2><button class="ib" data-shut aria-label="${L('أغلق', 'Close')}">${icon('x', { size: 18 })}</button></div><h3>${A.say.asks(asks.length)}</h3><ul class="nt">${asks.map((a) => `<li><button data-id="${a.id}" data-kind="${a.kind}"><span class="due ${a.rank === 1 ? 'now' : ''}">${t(a.due)}</span><span><strong>${t(a.title)}</strong><small>${t(a.why)}</small></span></button></li>`).join('')}</ul><h3>${L('حدث اليوم', 'Happened today')}</h3><ul class="nt">${PD.log.map((x) => `<li><div><span class="due">${fmt.run(x.at)}</span><span><strong>${t(PD.agent(x.who).name)}</strong><small>${t(x.text)}</small></span></div></li>`).join('')}</ul>`);
    d.querySelectorAll('[data-id]').forEach((b) => { b.onclick = async () => { const a = PD.asks.find((x) => x.id === b.dataset.id); await d.shut(); if (a.kind === 'risk') goto('finance', a.company); else if (a.kind === 'data') goto('finance', 'all'); else ask(a.id, true); }; });
  };
  const find = () => {
    if (document.querySelector('dialog.find')) return; const d = A.modal('find', L('البحث', 'Search'), `<div class="find-h">${icon('search', { size: 18 })}<input type="text" role="combobox" aria-expanded="true" aria-controls="found" aria-label="${L('ابحث', 'Search')}" placeholder="${L('صفحة أو شركة أو عميل', 'A page, a company or a customer')}" autocomplete="off" spellcheck="false"></div><div id="found" role="listbox" aria-label="${L('النتائج', 'Results')}"></div>`), q = d.querySelector('input'), box = d.querySelector('#found'); let i = 0, all = [];
    const pick = async (x) => { await d.shut(); if (x.kind === 'page') goto(x.id); else if (x.kind === 'scope') { if (!acts[state.page].includes('scope')) goto('home', x.id); else set({ scope: x.id }); } else { ui.cust = x.id; ui.q = ''; ui.filter = 'all'; const c = PD.customers.find((y) => y.id === x.id); if (state.page === 'customers') { if (state.scope !== 'all' && state.scope !== c.company) set({ scope: 'all' }); else draw('list'); } else goto('customers', 'all'); } };
    const mark = () => { box.querySelectorAll('[role=option]').forEach((o, k) => { o.setAttribute('aria-selected', k === i); if (k === i) { o.scrollIntoView({ block: 'nearest' }); q.setAttribute('aria-activedescendant', o.id); } }); };
    const list = () => { const r = A.find(q.value); all = r.flatMap(([, l]) => l); i = 0; let k = 0; box.innerHTML = r.length ? r.map(([h, l]) => `<div role="group" aria-label="${h}"><h3>${h}</h3>${l.map((x) => `<div role="option" id="o${k}" data-i="${k++}"><span>${kit.esc(x.name)}</span><small>${x.side || ''}</small></div>`).join('')}</div>`).join('') : `<p class="none">${L('لا شيء بهذا الاسم. جرّب اسم عميل أو رقمه.', 'Nothing by that name. Try the name or number of a customer.')}</p>`; mark(); };
    q.oninput = list; q.onkeydown = (e) => { if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); i = (i + (e.key === 'ArrowDown' ? 1 : all.length - 1)) % all.length; mark(); } else if (e.key === 'Enter' && all[i]) { e.preventDefault(); pick(all[i]); } }; box.onclick = (e) => { const o = e.target.closest('[role=option]'); if (o) pick(all[+o.dataset.i]); }; box.onpointermove = (e) => { const o = e.target.closest('[role=option]'); if (o && +o.dataset.i !== i) { i = +o.dataset.i; mark(); } }; list(); q.focus();
  };
  document.addEventListener('click', (e) => { const p = e.target.closest('[data-period]'); if (p) { set({ period: p.dataset.period }); return; } const b = e.target.closest('[data-act]'); if (b && app.contains(b)) act[b.dataset.act]?.(b.dataset, b); });
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); find(); return; }
    const row = e.target.closest?.('.rg tbody button'); if (row && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); const l = [...host.querySelectorAll('.rg tbody th button')]; l[l.indexOf(row) + (e.key === 'ArrowDown' ? 1 : -1)]?.focus(); return; }
    if (e.key === 'Escape' && state.page === 'customers' && !document.querySelector('dialog') && e.target.closest?.('.rec')) { act.shutcust(); return; }
    const tb = e.target.closest?.('[role=tab]'); if (tb && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) { const l = [...tb.parentElement.querySelectorAll('[role=tab]')], n = l.at((l.indexOf(tb) + ((e.key === 'ArrowLeft') === (state.lang === 'ar') ? 1 : -1)) % l.length); n.click(); A.focusKey(n.dataset.k)?.focus(); }
  });
  kit.on((s, what) => {
    if (what.includes('lang') || what.includes('page')) center = centerOf(s.page);
    if (what.includes('scope') || what.includes('period')) { ui.open = {}; ui.step = null; }
    if (what.includes('lang')) { shell(); draw('page'); return; }
    if (what.includes('page')) { rail(); panel(); bar(); draw('page'); return; }
    if (what.includes('period')) { const tb = app.querySelector('.per'); tb?.querySelectorAll('button').forEach((b) => { b.setAttribute('aria-selected', b.dataset.period === s.period); b.tabIndex = b.dataset.period === s.period ? 0 : -1; }); if (tb) A.rule(tb); }
    if (what.includes('scope')) { const w = app.querySelector('.who .tx'); if (w) { w.textContent = s.scope === 'all' ? t(PD.group) : t(PD.company(s.scope).name); if (!kit.still()) w.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160 }); } }
    draw(what.includes('theme') && what.length === 1 ? 'still' : 'data');
  });
  const rules = () => app.querySelectorAll('.tabs,[data-rule]').forEach((b) => A.rule(b, false));
  let wide = innerWidth; addEventListener('resize', () => { if (innerWidth === wide) return; wide = innerWidth; if (wide < 1180 !== folded) { folded = wide < 1180; panel(false); } A.drawAll(app.querySelector('#page')); rules(); });
  A.web = { pages, records, opened, openRecs, askActs, chg, draw, goto };
  shell(); draw('page'); document.fonts.ready.then(() => { rules(); A.drawAll(app.querySelector('#page')); });
})();

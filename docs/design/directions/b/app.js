/* The Control Room: what the web and the phone share. Slots that are painted, layers, decisions, sources, search. */
(() => {
  const { state, t, esc, fmt, icon, roll } = kit;
  const phone = document.body.dataset.kind === 'phone';
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const L = (ar, en) => (state.lang === 'ar' ? ar : en);
  const clamp = (x, a, b) => Math.min(b, Math.max(a, x));
  const clock = (d = new Date()) => `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
  const spring = 'linear(0, .113, .318, .513, .668, .781, .859, .911, .945, .967, .981, .989, .995, .998, 1)';
  const move = (el, frames, ms = 260, o = {}) => (kit.still() ? { finished: Promise.resolve() } : el.animate(frames, { duration: ms, easing: spring, ...o }));

  /* What a person chose on the screen, beside language, theme, page, company and period. */
  const ui = { peek: null, day: null, cust: null, q: '', filter: 'all', bucket: null, sort: 'days', down: true, agent: 'salem', done: {}, skipped: [], at: clock(), dana: 'failed', tried: null, busy: false };

  /* ---------- slots: a page is written once and painted again whenever what it shows has changed ---------- */
  const figs = {}, texts = {}, parts = {};
  const F = (key, cls = '') => `<span class="fig ${cls}" data-f="${key}"></span>`;
  const X = (key, tag = 'span', cls = '') => `<${tag} class="${cls}" data-x="${key}"></${tag}>`;
  const P = (key, cls = '', attr = '') => `<div class="${cls}" data-p="${key}" ${attr}></div>`;
  const paint = (root = document) => {
    $$('[data-f]', root).forEach((el) => { const [v, w] = figs[el.dataset.f](); roll(el, v, w); });
    $$('[data-x]', root).forEach((el) => { const h = texts[el.dataset.x](); if (el._h !== h) { el._h = h; el.innerHTML = h; } });
    $$('[data-p]', root).forEach((el) => parts[el.dataset.p](el));
  };
  /* A finger on a chart concerns its own tile only: the rest of the page is left alone. */
  let queued = 0, near = null; const repaint = (el) => { const box = el?.closest?.('.tile,dialog') || document; near = !queued || near === box ? box : document; queued ||= requestAnimationFrame(() => { queued = 0; paint(near); }); };
  const sized = new ResizeObserver((all) => all.forEach(({ target: el }) => { if (el.isConnected && el._w !== el.clientWidth) { el._w = el.clientWidth; parts[el.dataset.p]?.(el); } }));
  const watch = (el) => { if (!el._seen) { el._seen = 1; el._w = el.clientWidth; sized.observe(el); } };

  /* ---------- figures ---------- */
  /** In full, with what stands behind the decimal point kept quiet. */
  const full = (v) => fmt.money(v).replace(/\.(\d+)/, '<span class="dec">.$1</span>');
  const now = () => PD.figures(state.scope, state.period);
  const period = () => PD.periods.find((p) => p.id === state.period);
  const scopeName = (id = state.scope) => (id === 'all' ? L('المجموعة', 'Group') : t(PD.company(id).short));
  /** Now and before, like for like. Where costs have not arrived, whoever lacks them is left out on both sides:
      December without Dana against November with her would show a fall that never was. */
  const like = (k) => { const f = now(), val = (x, id) => (id in x.spent ? x.spent[id] : x[id]); if (!f.now.missing.length || k === 'revenue') return [val(f.now, k), val(f.before, k)];
    if (state.scope === 'all') { const l = PD.companies.filter((c) => !f.now.missing.includes(c.id)).map((c) => PD.figures(c.id, state.period)); return ['now', 'before'].map((w) => l.reduce((a, x) => a + val(x[w], k), 0)); }
    const n = period().months, c = PD.course(state.scope), known = c.map((m, i) => i).filter((i) => i >= 24 - n && c[i].net !== null), read = (i) => ({ net: c[i].net, cost: c[i].cost, expenses: c[i].expenses, gross: c[i].cost === null ? null : c[i].revenue - c[i].cost, knownRevenue: c[i].revenue })[k];
    return known.length && read(known[0]) !== undefined ? [known.reduce((a, i) => a + read(i), 0), known.reduce((a, i) => a + read(i - n), 0)] : [null, null]; };
  const lackSay = () => (state.scope !== 'all' ? L('بدون ديسمبر: تكاليفه لم تصل', 'Without December: its costs have not arrived') : state.period === 'month' ? L('دانة خارج الربح والمقارنة: تكاليف ديسمبر لم تصل', phone ? 'Dana left out on both sides: costs missing' : 'Dana is on neither side: its December costs are missing') : L('ينقصه ديسمبر دانة، والمقارنة بدون دانة', phone ? 'Lacks December of Dana, compared without it' : 'It lacks December of Dana; the comparison leaves Dana out'));
  /** A change too small to be seen is no change, and has no direction. */
  const ch = (c, good = 1) => (c !== null && Math.abs(c) < 0.0005 ? `<span class="ch">${fmt.run('0.0%')}</span>` : fmt.change(c, good));
  const lacks = () => now().now.missing.length > 0;
  /** A change in per cent, or the difference where a per cent would have no meaning. */
  const delta = (k, good = 1) => { const [a, b] = like(k), s = a === null || b === null ? null : a - b, c = s === null || b <= 0 ? null : a / b - 1;
    if (c !== null) return ch(c, good);
    return s === null ? `<span class="na">${L('لا مقارنة', 'No comparison')}</span>` : `<span class="ch ${s * good > 0 ? 'up' : 'down'}">${fmt.run(`${s > 0 ? '▲ +' : '▼ −'}${fmt.plain(Math.abs(s))}`)}</span>`; };
  const since = () => `<span class="q">${L('عن', 'from')} ${t(period().before)}</span>`;
  const monthName = (d) => fmt.month(d, { month: 'long', year: 'numeric' });
  const srTable = (cap, head, rows) => `<table class="sr"><caption>${cap}</caption><tr>${head.map((h) => `<th>${h}</th>`).join('')}</tr>${rows.map((r) => `<tr>${r.map((c) => `<td>${c}</td>`).join('')}</tr>`).join('')}</table>`;

  /* ---------- a chart under a finger, a pointer or the arrow keys: one stop of the keyboard for each chart ---------- */
  const scrub = (el, o) => {
    const first = !el._s; el._s = o;
    el.setAttribute('aria-valuemin', 1); el.setAttribute('aria-valuemax', o.n); el.setAttribute('aria-valuenow', o.at + 1); el.setAttribute('aria-valuetext', o.say(o.at)); el.setAttribute('aria-label', o.label);
    if (!first) return;
    el.tabIndex = 0; el.setAttribute('role', 'slider'); el.setAttribute('aria-orientation', 'horizontal');
    let down = null;
    const hit = (e) => { const r = el.getBoundingClientRect(), s = el._s; return s.hit ? s.hit(e.clientX - r.left, r.width) : clamp(Math.floor((e.clientX - r.left) / r.width * s.n), 0, s.n - 1); };
    const go = (i) => { if (i !== null && i !== el._s.at) { if (down) kit.buzz(4); el._s.pick(i); } };
    el.addEventListener('pointerdown', (e) => { down = { x: e.clientX, y: e.clientY, far: false }; if (e.pointerType !== 'mouse') { el.setPointerCapture(e.pointerId); go(hit(e)); } });
    el.addEventListener('pointermove', (e) => { if (down && Math.hypot(e.clientX - down.x, e.clientY - down.y) > 7) down.far = true; if (e.pointerType === 'mouse' || down) go(hit(e)); });
    el.addEventListener('pointerup', (e) => { const tap = down && !down.far; down = null; const i = hit(e); if (tap && i !== null) el._s.open?.(i); if (e.pointerType !== 'mouse') el._s.pick(null); });
    el.addEventListener('pointercancel', () => { down = null; el._s.pick(null); });
    el.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse' && document.activeElement !== el) el._s.pick(null); });
    el.addEventListener('blur', () => el._s.pick(null));
    el.addEventListener('keydown', (e) => { const s = el._s, step = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[e.key];
      if (step) s.pick(clamp(s.at + step, 0, s.n - 1)); else if (e.key === 'Home') s.pick(0); else if (e.key === 'End') s.pick(s.n - 1); else if (e.key === 'Enter' || e.key === ' ') s.open?.(s.at); else return; e.preventDefault(); });
  };

  /* ---------- layers: a side panel, a dialog, a palette; on the phone every one of them is a sheet with stops ---------- */
  const layer = (kind, html, o = {}) => {
    const d = document.createElement('dialog'); d.className = `lay ${phone ? 'sheet' : kind} ${o.cls || ''}`; d.setAttribute('aria-label', o.name || '');
    d.innerHTML = `${phone ? '<div class="grab" aria-hidden="true"><i></i></div>' : ''}<div class="lay-in">${html}</div>`;
    const back = document.activeElement; document.body.append(d); d.showModal(); paint(d); marks(); o.ready?.(d);
    const off = () => { if (d._off) return; d._off = 1; d.classList.add('leaving'); d.sink?.(); const end = () => { d.close(); d.remove(); (back?.isConnected ? back : $('#who'))?.focus({ preventScroll: true }); o.gone?.(); };
      kit.still() ? end() : setTimeout(end, phone ? 210 : 170); };
    d.addEventListener('cancel', (e) => { e.preventDefault(); off(); });
    let out = false; const beside = (e) => { const r = d.getBoundingClientRect(); return e.target === d && (e.clientY < r.top || e.clientY > r.bottom || e.clientX < r.left || e.clientX > r.right); };
    d.addEventListener('pointerdown', (e) => { out = beside(e); }); d.addEventListener('click', (e) => { if ((out && beside(e)) || e.target.closest('[data-close]')) off(); });
    if (phone) stops(d, off, o.tall); d.off = off; return d;
  };
  /** A sheet stands at a half or at its full height; it follows the finger and goes to the nearest stop, or away. */
  const stops = (d, off, tall) => {
    const h = d.offsetHeight, half = Math.max(0, h - innerHeight * 0.56), list = half > 60 ? [0, half] : [0]; let at = tall ? 0 : list.at(-1), from = null, y = at, last = [0, 0, 0];
    const put = (v, ms) => { y = v; d.style.transition = ms && !kit.still() ? `transform ${ms}ms ${spring}` : 'none'; d.style.transform = `translateY(${v}px)`; d.classList.toggle('halfway', v > 0); };
    put(at); move(d, [{ transform: `translateY(${h}px)` }, { transform: `translateY(${at}px)` }], 320); d.sink = () => put(h + 20, 200); d.toFull = () => put(at = 0, 280);
    const start = (e) => { const bar = e.target.closest('.grab,.lay-head'); if (e.target.closest('button,a,input') || !(bar || d.classList.contains('halfway'))) return; from = { y: e.clientY, at: y }; last = [e.clientY, e.timeStamp, 0]; d.setPointerCapture(e.pointerId); };
    const up = () => { if (!from) return; const aim = y + last[2] * 160; from = null; if (aim > (list.at(-1) + h) / 2) return off(); at = list.reduce((a, b) => (Math.abs(b - aim) < Math.abs(a - aim) ? b : a)); put(at, 280); kit.buzz(4); };
    d.addEventListener('pointerdown', start); d.addEventListener('pointerup', up); d.addEventListener('pointercancel', up);
    d.addEventListener('pointermove', (e) => { if (!from) return; last = [e.clientY, e.timeStamp, (e.clientY - last[0]) / Math.max(1, e.timeStamp - last[1])]; put(Math.max(-10, from.at + e.clientY - from.y)); });
    d.addEventListener('focusin', (e) => { if (at && e.target.matches('.lay-body *') && e.target.matches(':focus-visible')) d.toFull(); });
  };
  const head = (title, sub = '') => `<header class="lay-head"><div><h2>${title}</h2>${sub ? `<p>${sub}</p>` : ''}</div><button class="round" data-close aria-label="${L('إغلاق', 'Close')}">${icon('x')}</button></header>`;

  /* ---------- a word at the foot of the page, with the way back ---------- */
  let toastTimer; const toast = (text, undo) => { const box = $('#toast'); clearTimeout(toastTimer);
    box.innerHTML = `<div class="toast"><span>${text}</span>${undo ? `<button data-undo>${L('تراجع', 'Undo')}</button>` : ''}</div>`; move(box.firstChild, [{ transform: 'translateY(20px)', opacity: 0 }, { transform: 'none', opacity: 1 }], 240);
    const gone = () => { box.innerHTML = ''; }; $('[data-undo]', box)?.addEventListener('click', () => { gone(); undo(); }); toastTimer = setTimeout(gone, undo ? 9000 : 4500); };

  /* ---------- what needs a decision ---------- */
  const kinds = { approval: ['موافقة', 'Approval'], risk: ['خطر', 'Risk'], deadline: ['موعد', 'Deadline'], data: ['بيانات ناقصة', 'Missing data'] };
  const kindOf = (a) => L(...kinds[a.kind]);
  const waiting = () => { const l = PD.asks.filter((a) => !ui.done[a.id] && (state.scope === 'all' || !a.company || a.company === state.scope)).sort((a, b) => a.rank - b.rank); return [...l.filter((a) => !ui.skipped.includes(a.id)), ...ui.skipped.map((id) => l.find((a) => a.id === id)).filter(Boolean)]; };
  const actOf = (a) => ({ approval: L('راجع وقرّر', 'Review and decide'), risk: L('افتح أرقام مرسى', 'Open the figures of Marsa'), deadline: L('راجع المسودة', 'Review the draft'), data: L('أعد طلب البيانات', 'Ask for the data again') })[a.kind];
  /** What it rests on, and what will happen. Only what the books know. */
  const evidence = (a) => {
    if (a.id === 'pay') return { what: L('يرسل سالم رسالة إلى كل عميل من هؤلاء. لا يتغيّر رصيد أحد، ولا تُرسل نسخة إلى غيرهم.', 'Salem sends one message to each of these customers. No balance changes, and nobody else gets a copy.'), not: L('لا تُرسل أي رسالة، ويعلم سالم أنك رفضت.', 'No message is sent, and Salem learns that you refused.'),
      rows: PD.lateAll.map((c) => [t(c.name), `${L('أقدم فاتورة متأخرة', 'Oldest invoice late by')} ${fmt.count(c.days)} ${L('يومًا', 'days')}`, c.aging[3]]), sum: a.amount };
    if (a.id === 'bill') return { what: L('تُعتمد الدفعة ويأخذها عمر إلى التنفيذ غدًا من حساب نخيل.', 'The payment is approved and Omar takes it to execution tomorrow, from the account of Nakheel.'), not: L('لا تُنفَّذ الدفعة، ويعلم عمر أنك رفضت.', 'The payment is not executed, and Omar learns that you refused.'),
      rows: [[L('النقد في نخيل اليوم', 'Cash at Nakheel today'), L('قبل الدفعة', 'Before the payment'), PD.figures('nakheel', 'month').cash], [L('يبقى بعدها', 'What stays after it'), L('إن لم يتغيّر غيرها', 'If nothing else changes'), PD.figures('nakheel', 'month').cash - a.amount]] };
    if (a.id === 'tax') return { what: L('يُسجَّل أنك راجعت المسودة. لا يُقدَّم الإقرار من هنا.', 'It is recorded that you reviewed the draft. The return is not filed from here.'), not: L('تعود المسودة إلى هدى، ولا يُسجَّل أنك راجعتها.', 'The draft goes back to Huda, and no review is recorded.'),
      rows: [[L('الضريبة المستحقة في المسودة', 'Tax due in the draft'), `${L('الموعد', 'Due')} ${fmt.day(new Date(PD.today.getTime() + 9 * 864e5))}`, a.amount]] };
    return { what: L('تبقى المسألة في السجل، وتعود إن تغيّرت أرقامها.', 'The matter stays in the record and comes back if its figures change.'), rows: [] };
  };
  /** One line of the evidence, for the face of the card. */
  const gist = (a) => { if (a.id === 'pay') return PD.lateAll.map((c) => t(c.name)).join(L('، ', ', '));
    if (a.id === 'bill') return `${L('يبقى في نخيل بعدها', 'Nakheel keeps after it')} ${fmt.money(PD.figures('nakheel', 'month').cash - a.amount)}`;
    if (a.id === 'tax') return `${L('الموعد', 'Due on')} ${fmt.day(new Date(PD.today.getTime() + 9 * 864e5))}`;
    if (a.id === 'margin') { const c = PD.course('marsa'), m = (x) => fmt.share(x.net / x.revenue); return `${L('من', 'From')} ${m(c[17])} ${L('في', 'in')} ${fmt.month(c[17].month, { month: 'long' })} ${L('إلى', 'to')} ${m(c[23])} ${L('في', 'in')} ${fmt.month(c[23].month, { month: 'long' })}`; }
    return `${L('الإيراد وصل', 'The revenue has arrived')}: ${fmt.money(PD.figures('dana', 'month').now.revenue)}`; };
  const proof = (a) => { const e = evidence(a); return `${e.rows.length ? `<ul class="proof">${e.rows.map(([n, s, v]) => `<li><span>${n}<small>${s}</small></span>${fmt.money(v)}</li>`).join('')}${e.sum && e.rows.length > 1 ? `<li class="sum"><span>${L('المجموع', 'Total')}</span>${fmt.money(e.sum)}</li>` : ''}</ul>` : ''}`; };
  const decide = (id, lean, gone) => { const a = PD.asks.find((x) => x.id === id);
    if (a.kind === 'risk') { gone?.(); return go('finance', { scope: a.company, from: $('.card.top') }); }
    if (a.kind === 'data') { gone?.(); return sources(); }
    const yes = a.kind === 'deadline' ? L('راجعتها', 'I have reviewed it') : L('أوافق', 'Approve'), no = a.kind === 'deadline' ? L('أعدها إلى هدى', 'Send it back to Huda') : L('أرفض', 'Refuse');
    let settled = false;
    const d = layer('box', `${head(t(a.title), `${t(a.why)}${L('.', '.')} ${L('أعدّها', 'Prepared by')} ${t(PD.agent(a.who).name)}.`)}<div class="lay-body">${proof(a)}<h3>${L('ماذا سيحدث', 'What will happen')}</h3><dl class="fates">${(lean === 'no' ? ['no', 'yes'] : ['yes', 'no']).map((k) => `<div><dt>${k === 'yes' ? yes : no}</dt><dd>${k === 'yes' ? evidence(a).what : evidence(a).not}</dd></div>`).join('')}</dl></div>
      <footer class="acts"><button class="btn ${lean === 'no' ? 'main' : ''}" data-say="no">${no}</button><button class="btn ${lean === 'no' ? '' : 'main'}" data-say="yes">${yes}</button></footer>`,
      { name: t(a.title), tall: true, gone: () => { if (!settled) gone?.(); }, ready: (x) => $('.btn.main', x)?.focus() });
    $$('[data-say]', d).forEach((b) => b.addEventListener('click', () => { settled = true; kit.buzz(12); d.off(); settle(a, b.dataset.say); })); };
  const settle = (a, how) => { const after = () => { ui.done[a.id] = how; ui.skipped = ui.skipped.filter((x) => x !== a.id); paint(); const next = $('.card.top'); if (next) move(next, [{ transform: 'translateY(56px)', opacity: 0.2 }, { transform: 'none', opacity: 1 }], 300); };
    const top = $('.card.top'); if (top?.dataset.ask === a.id) move(top, [{ transform: top.style.transform || 'none', opacity: 1 }, { transform: `translateX(${(how === 'yes' ? 1 : -1) * (document.dir === 'rtl' ? -1 : 1) * 110}%)`, opacity: 0 }], 220).finished.then(after); else after();
    const w = t(PD.agent(a.who).name); toast(a.kind === 'deadline' ? (how === 'yes' ? L('سُجِّلت مراجعتك', 'Your review is recorded') : L(`عادت المسودة إلى ${w}`, `The draft went back to ${w}`)) : how === 'yes' ? L(`وصلت موافقتك إلى ${w}`, `${w} has your approval`) : L(`رفضت، وعلم ${w} بذلك`, `Refused, and ${w} knows`),
      () => { delete ui.done[a.id]; paint(); toast(L('عاد القرار إلى مكانه', 'The decision is back in its place')); }); };

  /* ---------- the source of Dana that fails, and refreshing ---------- */
  const sourceRows = () => PD.companies.map((c) => { const bad = c.id === 'dana', busy = bad && ui.dana === 'trying';
    return `<li class="${bad ? 'bad' : ''}">${icon(bad ? (busy ? 'refresh-cw' : 'plug') : 'check', { size: 18 })}<span>${t(c.name)}<small>${bad ? (busy ? L('نطلبها الآن', 'Asking now') : `${L('تكاليف ديسمبر لم تصل، منذ يومين', 'The December costs have not arrived, for two days')}${ui.tried ? `. ${L('آخر محاولة', 'Last try')} ${fmt.run(ui.tried)}، ${L('بلا رد', 'no answer')}`.replace('، no', ', no') : ''}`) : `${L('وصلت', 'Arrived')} ${fmt.run(ui.at)}`}</small></span>${bad ? `<button class="btn small" data-retry ${busy ? 'disabled' : ''}>${busy ? L('ننتظر الرد', 'Waiting') : L('أعد المحاولة', 'Try again')}</button>` : ''}</li>`; }).join('');
  texts.sources = sourceRows;
  const sources = () => layer('box', `${head(L('مصادر الأرقام', 'Where the figures come from'), L('ثلاثة مصادر وصلت، وواحد لم يصل', 'Three have arrived, one has not'))}<div class="lay-body">${X('sources', 'ul', 'sources')}<p class="note">${L('ربح المجموعة محسوب بدون دانة حتى تصل تكاليفها. لا يُكتب مكانها صفر.', 'The profit of the group is worked out without Dana until the costs of Dana arrive. No zero stands in their place.')}</p></div>`, { name: L('مصادر الأرقام', 'Where the figures come from'), tall: true });
  const retry = () => { if (ui.dana === 'trying') return; ui.dana = 'trying'; paint(); setTimeout(() => { ui.dana = 'failed'; ui.tried = clock(); paint(); toast(L('لم يردّ مصدر دانة. بقيت الأرقام كما كانت', 'The source of Dana did not answer. The figures stand as they were')); }, 1500); };
  const refresh = () => { if (ui.busy) return; ui.busy = true; document.body.classList.add('loading'); $('#page').setAttribute('aria-busy', 'true');
    setTimeout(() => { ui.busy = false; ui.at = clock(); document.body.classList.remove('loading'); $('#page').removeAttribute('aria-busy'); paint(); toast(L(`حُدِّثت الأرقام ${ui.at}، ودانة لم تصل`, `Figures refreshed at ${ui.at}; Dana has not arrived`)); }, 900); };

  /* ---------- the records under a point, a bar or a day ---------- */
  const ids = () => (state.scope === 'all' ? PD.companies.map((c) => c.id) : [state.scope]);
  const records = (kind, arg) => { let title, sub, cols, rows, add = null; const n = L('الشركة', 'Company');
    if (kind === 'month') { const all = PD.course(state.scope)[arg]; title = monthName(all.month); sub = L('قيود الشهر، بالدينار الكويتي', 'The entries of the month, in KWD'); cols = [n, L('الإيرادات', 'Revenue'), L('التكلفة', 'Cost'), L('المصاريف', 'Expenses'), L('صافي الربح', 'Net profit')];
      rows = ids().map((id) => { const m = PD.course(id)[arg]; return [scopeName(id), m.revenue, m.cost, m.expenses, m.net]; }); if (rows.length > 1) add = [L('المجموع المعروف', 'Known total'), 1, 2, 3, 4].map((c, i) => (i ? rows.reduce((a, r) => a + (r[c] ?? 0), 0) : c)); }
    if (kind === 'step') { const s = PD.steps('all', state.period).find((x) => x.id === arg) || PD.steps(state.scope, state.period).find((x) => x.id === arg), pick = (f) => (arg === 'lacking' ? (f.missing.length ? f.revenue - f.knownRevenue : 0) : arg in f.spent ? f.spent[arg] : f[arg]);
      title = t(s.name); sub = `${t(period().name)}، ${L('بالدينار الكويتي', 'in KWD')}`; if (state.lang === 'en') sub = sub.replace('،', ','); cols = [n, t(period().name), L('الفترة السابقة', 'Period before'), L('الفرق', 'Difference')];
      rows = ids().map((id) => { const f = PD.figures(id, state.period), a = pick(f.now), b = pick(f.before); return [scopeName(id), a, b, a === null || b === null ? null : a - b]; }); const both = rows.filter((r) => r[3] !== null); if (rows.length > 1) add = [L('المجموع المعروف', 'Known total'), 1, 2, 3].map((c, i) => (i ? both.reduce((a, r) => a + r[c], 0) : c)); }
    if (kind === 'day') { const d = PD.cashOf(state.scope, 30)[arg]; title = fmt.day(d.day, { weekday: 'long', day: 'numeric', month: 'long' }); sub = L('حركة النقد في اليوم، بالدينار الكويتي', 'Cash moved on the day, in KWD'); cols = [n, L('دخل', 'In'), L('خرج', 'Out'), L('الرصيد آخر اليوم', 'Balance at the end')];
      rows = ids().map((id) => { const x = PD.cashOf(id, 30)[arg]; return [scopeName(id), x.in, x.out, x.balance]; }); if (rows.length > 1) add = [L('المجموع', 'Total'), d.in, d.out, d.balance]; }
    const cell = (v, i) => (i ? `<td class="num">${fmt.money(v, 'KWD', true)}</td>` : `<th scope="row">${v}</th>`);
    /* On the phone the name stands above its figures; where there are four, the last and most important stands beside the name. */
    const four = cols.length > 4, rest = (r) => r.slice(1, four ? 4 : undefined), top = (h, last) => `${h}${four ? last : ''}`, tall = (r) => `<tbody><tr>${top(`<th scope="rowgroup" colspan="${four ? 2 : 3}">${r[0]}</th>`, cell(r[4], 1))}</tr><tr>${rest(r).map((v) => cell(v, 1)).join('')}</tr></tbody>`;
    const col = (c, i) => `<th scope="col" class="${i ? 'num' : ''}">${c}</th>`, names = phone ? `${four ? `<tr><th scope="col" colspan="2">${cols[0]}</th>${col(cols[4], 1)}</tr>` : ''}<tr>${rest(cols).map((c) => col(c, 1)).join('')}</tr>` : `<tr>${cols.map(col).join('')}</tr>`;
    layer('side', `${head(title, sub)}<div class="lay-body"><div class="scroll"><table class="tab ${phone ? 'stacked' : ''}"><thead>${names}</thead>${phone ? [...rows, ...(add ? [add] : [])].map(tall).join('') : `<tbody>${rows.map((r) => `<tr>${r.map(cell).join('')}</tr>`).join('')}</tbody>${add ? `<tfoot><tr>${add.map(cell).join('')}</tr></tfoot>` : ''}`}</table></div>${rows.some((r) => r.includes(null)) ? `<p class="note">${L('ما كُتب أمامه «غير متاح» لم تصل تكاليفه، وليس في المجموع.', 'Where it says “Not available” the costs have not arrived; they are not in the total.')}</p>` : ''}</div>`, { name: title, cls: 'wide' }); };

  /* ---------- search, notices, the person ---------- */
  const pages = { home: ['القيادة', 'Home', 'house'], finance: ['المالية', 'Finance', 'chart-column'], customers: ['العملاء', 'Customers', 'users'], agents: ['الوكلاء', 'Agents', 'waypoints'] };
  const search = () => { const bare = (s) => s.toLowerCase().replace(/[\u064B-\u0652]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
    const all = [...Object.entries(pages).map(([id, p]) => ({ g: L('صفحات', 'Pages'), i: p[2], n: L(p[0], p[1]), k: `${p[0]} ${p[1]}`, s: '', go: () => go(id) })),
      ...PD.companies.map((c) => ({ g: L('شركات', 'Companies'), i: 'building', n: t(c.name), k: `${c.name.ar} ${c.name.en}`, s: t(c.place), go: () => kit.set({ scope: c.id }) })),
      ...PD.customers.map((c) => ({ g: L('عملاء', 'Customers'), i: 'user-round', n: t(c.name), k: `${c.name.ar} ${c.name.en} ${c.id}`, s: fmt.run(c.id), go: () => openCustomer(c.id) }))];
    let hits = [], at = 0;
    const d = layer('palette', `<div class="lay-head find">${icon('search')}<input type="text" id="find" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="hits" aria-label="${L('ابحث', 'Search')}" placeholder="${L('صفحة أو شركة أو عميل', 'A page, a company or a customer')}"><button class="round" data-close aria-label="${L('إغلاق', 'Close')}">${icon('x')}</button></div><div class="lay-body" id="hits" role="listbox"></div>`, { name: L('البحث', 'Search'), tall: true, cls: 'high' });
    const input = $('#find', d), box = $('#hits', d);
    const list = () => { const q = bare(input.value.trim()); hits = all.filter((x) => (q ? bare(x.k).includes(q) : x.i !== 'user-round')).slice(0, 12); at = clamp(at, 0, Math.max(0, hits.length - 1)); let g = '';
      box.innerHTML = hits.length ? hits.map((x, i) => `${x.g !== g ? `<h3>${(g = x.g)}</h3>` : ''}<button class="hit" role="option" id="hit${i}" data-hit="${i}" aria-selected="${i === at}" tabindex="-1">${icon(x.i, { size: 18 })}<span>${x.n}</span><small>${x.s}</small></button>`).join('') : `<p class="none">${L('لا شيء بهذا الاسم. جرّب جزءًا منه أو رقم العميل.', 'Nothing by that name. Try a part of it, or the number of the customer.')}</p>`;
      input.setAttribute('aria-activedescendant', hits.length ? `hit${at}` : ''); $(`#hit${at}`, d)?.scrollIntoView({ block: 'nearest' }); };
    const take = (i) => { const x = hits[i]; if (!x) return; d.off(); setTimeout(x.go, kit.still() ? 0 : 180); };
    input.addEventListener('input', () => { at = 0; list(); }); input.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown') at++; else if (e.key === 'ArrowUp') at--; else if (e.key === 'Enter') { e.preventDefault(); return take(at); } else return; e.preventDefault(); at = clamp(at, 0, hits.length - 1); list(); });
    box.addEventListener('click', (e) => { const b = e.target.closest('[data-hit]'); if (b) take(+b.dataset.hit); }); list(); input.focus(); };
  const logRows = (who) => PD.log.filter((l) => !who || l.who === who).map((l) => `<li><time>${fmt.run(l.at)}</time><span><b>${t(PD.agent(l.who).name)}</b> ${t(l.text)}</span></li>`).join('');
  const notices = () => { const w = waiting(); layer('side', `${head(L('الإشعارات', 'Notices'), w.length ? L(`${w.length} تحتاجك`, `${w.length} need you`) : L('لا شيء يحتاجك', 'Nothing needs you'))}<div class="lay-body">
      ${w.length ? `<ul class="asks">${w.map((a) => `<li><button data-ask-open="${a.id}"><span>${t(a.title)}<small>${t(a.why)}</small></span><em>${t(a.due)}</em></button></li>`).join('')}</ul>` : ''}<h3>${L('ما جرى اليوم', 'What happened today')}</h3><ul class="log">${logRows()}</ul></div>`, { name: L('الإشعارات', 'Notices') }); };
  const seg = (name, list, on) => `<div class="seg" role="group" aria-label="${name}" data-seg>${list.map(([v, n, attr]) => `<button ${attr}="${v}" aria-pressed="${v === on}">${n}</button>`).join('')}</div>`;
  const person = () => layer('box', `${head(L('العرض', 'Display'), t(PD.demo))}<div class="lay-body pairs"><div><span>${L('اللغة', 'Language')}</span>${seg(L('اللغة', 'Language'), [['ar', 'العربية', 'data-lang'], ['en', 'English', 'data-lang']], state.lang)}</div><div><span>${L('الإضاءة', 'Theme')}</span>${seg(L('الإضاءة', 'Theme'), [['dark', L('داكن', 'Dark'), 'data-theme-set'], ['light', L('فاتح', 'Light'), 'data-theme-set']], state.theme)}</div></div>`, { name: L('العرض', 'Display'), cls: 'slim', tall: true });

  /* ---------- from page to page: the tile that was pressed grows into the page it opens ---------- */
  const go = (page, o = {}) => { const from = o.from?.isConnected ? o.from : null;
    const run = () => { if (from) from.style.viewTransitionName = ''; o.first?.(); if (page === state.page) { if (o.scope) kit.set({ scope: o.scope }); else paint(); } else kit.set({ ...(o.scope && { scope: o.scope }), page }); $('#page').focus({ preventScroll: true }); };
    if (!document.startViewTransition || kit.still() || page === state.page || document.visibilityState !== 'visible') return run();
    if (from) from.style.viewTransitionName = 'lift';
    const vt = document.startViewTransition(() => { run(); if (from) $('[data-land]')?.style.setProperty('view-transition-name', 'lift'); }); vt.finished.finally(() => $('[data-land]')?.style.removeProperty('view-transition-name')); };
  const openCustomer = (id) => { ui.cust = id; ui.q = ''; ui.filter = 'all'; ui.bucket = null; go('customers', { first: () => {} }); setTimeout(() => app.showCustomer?.(id), 60); };

  /* The mark behind the chosen one of a row of buttons slides to the next. */
  const mark = (box) => { if (!box._ro) { box._ro = new ResizeObserver(() => { box._at = null; mark(box); }); box._ro.observe(box); }
    const on = $('[aria-pressed="true"],[aria-current="page"]', box); if (!on) return; let m = box._m?.isConnected ? box._m : null; const fresh = !m; if (fresh) { m = box._m = document.createElement('i'); m.className = 'mark'; box.prepend(m); }
    const from = box._at, to = { x: on.offsetLeft, y: on.offsetTop, w: on.offsetWidth, h: on.offsetHeight }; if (from && from.x === to.x && from.y === to.y && from.w === to.w) return; box._at = to;
    m.style.cssText = `width:${to.w}px;height:${to.h}px;transform:translate(${to.x}px,${to.y}px)`; if (from && !fresh) move(m, [{ transform: `translate(${from.x}px,${from.y}px) scaleX(${from.w / to.w})` }, { transform: `translate(${to.x}px,${to.y}px)` }], 260); };
  const marks = () => $$('[data-seg]').forEach((b) => { if (b.getClientRects().length) mark(b); });

  /* ---------- a customer: what the books say happened, newest first ---------- */
  const states = { late: ['متأخر', 'Late', 'clock'], watch: ['يُراقب', 'Watched', 'eye'], fine: ['منتظم', 'In order', ''] };
  const trail = (c) => { const l = PD.invoicesOf(c).filter((i) => i.late).map((i) => [i.due, `${L('حلّ موعد', 'Due date of')} ${fmt.run(i.no)}${L(' ولم تُسدَّد', ' passed unpaid')}`]); l.push([c.last, L('آخر حركة في الحساب', 'Last movement of the account')]);
    if (c.state === 'late') l.push([PD.today, ui.done.pay === 'yes' ? L('وافقت على رسالة التذكير', 'You approved the reminder') : ui.done.pay ? L('رفضت رسالة التذكير', 'You refused the reminder') : L('أعدّ سالم رسالة تذكير تنتظر موافقتك', 'Salem prepared a reminder that waits for your approval')]); return l.sort((a, b) => b[0] - a[0]); };
  const found = () => { const bare = (s) => s.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'), q = bare(ui.q.trim()), key = { name: (c) => t(c.name), days: (c) => c.days, owed: (c) => c.owed, late: (c) => c.late }[ui.sort];
    const l = PD.customers.filter((c) => (state.scope === 'all' || c.company === state.scope) && (ui.filter === 'all' || c.state === ui.filter) && (!q || bare(`${c.name.ar} ${c.name.en} ${c.id}`).includes(q)));
    return ui.bucket !== null ? l.sort((a, b) => b.aging[ui.bucket] - a.aging[ui.bucket]) : l.sort((a, b) => (ui.sort === 'name' ? key(a).localeCompare(key(b), state.lang) : key(a) - key(b)) * (ui.down ? -1 : 1)); };
  const chosen = () => { const l = PD.customers.filter((c) => state.scope === 'all' || c.company === state.scope); const c = l.find((x) => x.id === ui.cust) || found()[0] || l.find((x) => x.id === ui.last) || l[0]; ui.last = c.id; return c; };
  /* ---------- an agent ---------- */
  const stateIcon = { working: 'play', waiting: 'hourglass', stuck: 'octagon-pause', free: 'circle' };
  const stateKey = (a) => (a.id === 'salem' && ui.done.pay ? 'working' : a.state);
  const nowOf = (a) => (a.id === 'salem' && ui.done.pay ? (ui.done.pay === 'yes' ? L('يرسل رسائل التذكير الثلاث', 'Sending the three reminders') : L('ألغى رسائل التذكير الثلاث', 'Cancelled the three reminders')) : t(a.now));
  const stateOf = (a) => { const s = stateKey(a); return `<span class="state ${s}">${icon(stateIcon[s], { size: 14 })}${t(PD.agentStates[s])}</span>`; };
  const nodeName = (id) => (id === 'you' ? L('أنت', 'You') : t((PD.agent(id) || PD.sources.find((x) => x.id === id)).name));
  const doneAll = () => ['done', 'of'].map((k) => PD.agents.reduce((a, x) => a + x[k], 0));

  const app = window.app = { states, trail, found, chosen, stateKey, stateIcon, nowOf, stateOf, nodeName, doneAll, $, $$, L, F, X, P, figs, texts, parts, ui, paint, repaint, watch, full, now, like, lacks, lackSay, ch, period, scopeName, delta, since, monthName, srTable, scrub, layer, head, toast, move, spring, clamp,
    kindOf, waiting, actOf, evidence, gist, proof, decide, settle, sources, retry, refresh, records, pages, search, logRows, notices, seg, person, go, openCustomer, mark, marks, phone, views: {} };

  /* ---------- one ear for every press ---------- */
  document.addEventListener('click', (e) => { const b = e.target.closest('button,a'); if (!b) return; const d = b.dataset, say = (f) => { e.preventDefault(); f(); };
    if (d.period) say(() => { ui.peek = null; kit.set({ period: d.period }); }); else if (d.scope) say(() => { ui.peek = null; ui.day = null; kit.set({ scope: d.scope }); b.closest('.sheet')?.off(); });
    else if (d.go) say(() => go(d.go, { from: b.closest('[data-tile]'), first: d.agentPick ? () => { ui.agent = d.agentPick; } : undefined })); else if (d.lang) say(() => { const o = b.closest('dialog'); o?.off(); setTimeout(() => kit.set({ lang: d.lang }), 190); }); else if (d.themeSet) say(() => { kit.set({ theme: d.themeSet }); $$('[data-theme-set]').forEach((x) => x.setAttribute('aria-pressed', x.dataset.themeSet === d.themeSet)); marks(); });
    else if (d.open) say(() => ({ search, notices, person, sources, refresh, map: () => app.map?.() })[d.open]?.()); else if ('retry' in d) say(retry); else if (d.decide) say(() => decide(d.decide, d.lean));
    else if (d.askOpen) say(() => { b.closest('dialog')?.off(); setTimeout(() => decide(d.askOpen), 190); }); else if (d.later) say(() => { ui.skipped = [...ui.skipped.filter((x) => x !== d.later), d.later]; const c = $('.card.top'); move(c, [{ transform: 'none', opacity: 1 }, { transform: 'translateY(40px) scale(.97)', opacity: 0 }], 180).finished.then(() => { paint(); move($('.card.top'), [{ transform: 'translateY(56px)', opacity: 0.2 }, { transform: 'none', opacity: 1 }], 280); }); });
    else if (d.step) say(() => records('step', d.step)); });
  addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); if (!$('dialog.palette, dialog .find')) search(); } });
  kit.on((s, what) => { if (what.includes('page') || what.includes('lang')) { ui.peek = ui.day = null; app.draw(what); } else { paint(); app.shell?.(); } });
})();

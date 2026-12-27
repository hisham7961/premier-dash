/* Direction C, "The Current": what web and phone share. Words, findings, figures as text, the asks and their acts, the details behind a figure. */
(() => {
  const { state, t, esc, fmt, icon } = kit, PD = window.PD, C = (window.C = {});
  const L = (C.L = (ar, en) => (state.lang === 'ar' ? ar : en));
  C.rtl = () => state.lang === 'ar'; const and = (...x) => x.join(L('، ', ', '));
  C.sum = (list, f = (x) => x) => list.reduce((a, x) => a + f(x), 0);
  /** Arabic counts in four forms: 1, 2, 3 to 10, and the rest. */
  C.many = (n, [one, two, few, rest], en, ens = `${en}s`) => (state.lang === 'en' ? `${C.n(n)} ${n === 1 ? en : ens}` : n === 1 ? one : n === 2 ? two : `${C.n(n)} ${n % 100 >= 3 && n % 100 <= 10 ? few : rest}`);

  /* Figures. Readex has no tabular digits, so each digit stands in a cell of one width: columns line up on the point and a figure keeps its width while it changes. */
  const cells = (html) => html.replace(/\d/g, '<i>$&</i>'), bare = (html) => html.replace(/<[^>]+>/g, '');
  const raw = { money: (n) => fmt.money(n), bare: (n) => fmt.money(n, PD.currency, true), short: (n) => fmt.short(n), share: (n) => fmt.share(n), count: (n) => fmt.count(Math.round(n)), change: (n) => fmt.change(n), cost: (n) => fmt.change(n, -1) };
  const write = Object.fromEntries(Object.entries(raw).map(([k, f]) => [k, (n) => cells(f(n))]));
  /** A figure that remembers itself by its key: when its place is written anew, it goes on from what stood there. */
  const known = new Map(), once = (f, v) => { const id = `${state.lang}${f}${v}`; let x = known.get(id); if (!x) { const h = raw[f](v); known.set(id, (x = [bare(h), cells(h)])); } return x; }; // to write a number costs more than to look it up
  C.fig = (key, v, f = 'money') => { const [say, html] = once(f, v); return `<span class="fg" role="img" aria-label="${say}" data-k="${key}" data-f="${f}" data-v="${v ?? ''}">${html}</span>`; };
  /** While a figure rolls it is written many times: the number of the kit stays as it is, only its digits are filled in by one formatter that is kept. */
  const kept = {}, nf = (d) => (kept[d] ??= new Intl.NumberFormat('en-US', { minimumFractionDigits: d, maximumFractionDigits: d }));
  const between = (f, was, to) => { const h = raw[f](to), m = /\d[\d,]*(\.\d+)?/.exec(h); if (!m || was * to <= 0) return write[f]; const d = m[1] ? m[1].length - 1 : 0, by = /share|change|cost/.test(f) ? 100 : f !== 'short' ? 1 : /\dM/.test(h) ? 1e-6 : /\dK/.test(h) ? 1e-3 : 1, a = h.slice(0, m.index), b = h.slice(m.index + m[0].length); return (n) => (n === to ? once(f, to)[1] : a + cells(nf(d).format(Math.abs(n) * by)) + b); };
  /** A figure for a long table that is only read aloud. */
  C.say = (n) => (n === null || n === undefined ? L('غير متاح', 'Not available') : `<bdi dir="ltr">${n < 0 ? '−' : ''}${nf(3).format(Math.abs(n))}</bdi>`);
  const days = {}; C.day = (d) => (days[`${state.lang}d${+d}`] ??= fmt.day(d)); C.monthName = (d) => (days[`${state.lang}m${+d}`] ??= fmt.month(d, { month: 'long', year: 'numeric' }));
  C.n = (n) => fmt.count(n);
  C.of = (a, b) => L(`${C.n(a)} من ${C.n(b)}`, `${C.n(a)} of ${C.n(b)}`);
  /** What an agent did, told after its name: in English it goes on in small letters. */
  C.told = (x) => (state.lang === 'en' ? t(x)[0].toLowerCase() + t(x).slice(1) : t(x));
  C.own = (n, c) => cells(fmt.money(n, c));
  const eye = new IntersectionObserver((list) => list.forEach((e) => { e.target._far = !e.isIntersecting; }), { rootMargin: '80px' });
  C.put = (host, html) => {
    if (!host || host._html === html) return; if (host._far === undefined) { host._far = false; eye.observe(host); }
    const old = new Map([...host.querySelectorAll('[data-k]')].map((e) => [e.dataset.k, e.dataset.v === '' ? null : +e.dataset.v]));
    const held = host.contains(document.activeElement) ? document.activeElement.dataset.do : null;
    host.innerHTML = host._html = html;
    if (!host._far) host.querySelectorAll('[data-k]').forEach((e) => { const was = old.get(e.dataset.k), to = e.dataset.v === '' ? null : +e.dataset.v, say = e.getAttribute('aria-label'); if (was === undefined || was === null || was === to || to === null) return; e._at = was; kit.roll(e, to, between(e.dataset.f, was, to)); e.setAttribute('aria-label', say); });
    if (held) host.querySelector(`[data-do="${CSS.escape(held)}"]`)?.focus({ preventScroll: true });
  };
  C.table = (caption, head, rows) => `<div class="sr"><table><caption>${caption}</caption><thead><tr>${head.map((h) => `<th scope="col">${h}</th>`).join('')}</tr></thead><tbody>${rows.map((r) => `<tr>${r.map((c, i) => (i ? `<td>${c}</td>` : `<th scope="row">${c}</th>`)).join('')}</tr>`).join('')}</tbody></table></div>`;

  /* What is chosen, in words */
  C.period = () => PD.periods.find((p) => p.id === state.period);
  C.short = (id) => (id === 'all' ? L('المجموعة', 'The group') : t(PD.company(id).short));
  C.figures = (scope = state.scope, period = state.period) => PD.figures(scope, period);
  /** The net beside the period before, like for like: a company whose costs are missing now is left out of both sides. */
  C.netChange = (scope = state.scope) => { const f = C.figures(scope); return { v: f.change('net'), step: f.step('net'), without: f.now.missing }; };

  /* The clock of the study stands at the morning of its own log and goes on from there. */
  let minutes = 10 * 60 + 44; const born = Date.now();
  C.clock = () => { const m = minutes + Math.floor((Date.now() - born) / 6e4); return fmt.run(`${String(Math.floor(m / 60) % 24).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`); };
  C.tick = () => { minutes += 1; };
  C.source = { busy: false, at: null };

  /* The finding of each page: one sentence, worked out here, with its figures in it. A line under a figure is the colour of its band. */
  const live = (cls, what, html) => `<button type="button" class="lv ${cls}" data-do="${what}">${html}</button>`;
  C.finding = {
    home() {
      const s = state.scope, f = C.figures().now, name = t(C.period().name), month = C.period().months === 1, p = month || state.lang === 'ar' ? name : `the ${name[0].toLowerCase()}${name.slice(1)}`.replace('the the ', 'the '), who = C.short(s);
      if (f.net === null) return L(`باعت ${who} بـ ${live('in', `open:company:${s}`, C.fig('lead', f.revenue))} في ${p}، ولا يُعرف ما بقي منها لأن تكاليفها لم تصل.`, `${who} sold ${live('in', `open:company:${s}`, C.fig('lead', f.revenue))} in ${p}; what it kept is not known, because its costs have not arrived.`);
      if (f.net < 0) return L(`صرفت ${who} ${live('red', 'open:cost:net', C.fig('lead', -f.net))} فوق ما باعت في ${p}، فهامشها ${C.fig('margin', f.margin, 'share')}.`, `${who} spent ${live('red', 'open:cost:net', C.fig('lead', -f.net))} more than it sold in ${p}, a margin of ${C.fig('margin', f.margin, 'share')}.`);
      const lack = !f.missing.length ? '' : s === 'all' && month ? L('، ودانة خارج الحساب حتى تصل تكاليفها', ', with Dana left out until its costs arrive') : s === 'all' ? L('، وديسمبر دانة خارج الحساب حتى تصل تكاليفه', ', with the December of Dana left out until its costs arrive') : L('، وديسمبر خارج الحساب حتى تصل تكاليفه', ', with December left out until its costs arrive');
      return L(`بقي ل${s === 'all' ? 'لمجموعة' : who} ${live('in', 'open:cost:net', C.fig('lead', f.net))} من مبيعات ${p}، أي ${C.fig('margin', f.margin, 'share')} منها${lack}.`,
        `${who} kept ${live('in', 'open:cost:net', C.fig('lead', f.net))} of its sales in ${p}, ${C.fig('margin', f.margin, 'share')} of them${lack}.`);
    },
    finance() {
      const days = C.days(), list = PD.cashOf(state.scope, days), end = PD.cashAhead(state.scope).at(-1), cameIn = C.sum(list, (d) => d.in), out = -C.sum(list, (d) => d.out);
      return L(`دخل ${live('in', 'open:cash:in', C.fig('in', cameIn, 'short'))} وخرج ${live('out', 'open:cash:out', C.fig('out', out, 'short'))} في ${days} يومًا، فصار نقد ${state.scope === 'all' ? 'المجموعة' : C.short(state.scope)} ${live('', 'open:day:89', C.fig('lead', list.at(-1).balance))}؛ وقد ينزل إلى ${live('ahead', 'open:week:12', C.fig('low', end.low, 'short'))} بعد 13 أسبوعًا.`,
        `${live('in', 'open:cash:in', C.fig('in', cameIn, 'short'))} came in and ${live('out', 'open:cash:out', C.fig('out', out, 'short'))} went out in ${days} days, leaving ${state.scope === 'all' ? 'the group' : C.short(state.scope)} ${live('', 'open:day:89', C.fig('lead', list.at(-1).balance))}; in 13 weeks it could be down to ${live('ahead', 'open:week:12', C.fig('low', end.low, 'short'))}.`);
    },
    customers() {
      const f = C.figures(), old = PD.agingOf(state.scope)[3].value, whose = state.scope === 'all' ? '' : L(` ${C.short(state.scope)}`, ` of ${C.short(state.scope)}`);
      return L(`على عملاء${whose || ' المجموعة'} ${live('in', 'stage:', C.fig('lead', f.owed))}، تأخر منها ${C.fig('late', f.late, 'short')}، ${old ? `و${live('red', 'stage:3', C.fig('old', old, 'short'))} عالقة منذ أكثر من 90 يومًا` : 'ولم يتجاوز شيء منها 90 يومًا'}.`,
        `Customers${whose} owe ${live('in', 'stage:', C.fig('lead', f.owed))}; ${C.fig('late', f.late, 'short')} of it is late, and ${old ? `${live('red', 'stage:3', C.fig('old', old, 'short'))} has been stuck for over 90 days` : 'none of it for more than 90 days'}.`);
    },
    agents() {
      const w = C.work();
      return L(`أنجز الوكلاء ${C.fig('lead', w.done, 'count')} عملًا من ${C.fig('of', w.of, 'count')} اليوم؛ ${w.you ? `${live('', 'open:you:', C.fig('you', w.you, 'count'))} منها تنتظرك` : 'لا شيء منها ينتظرك'}، و${live('red', 'open:agent:faris', C.fig('stuck', w.stuck, 'count'))} محبوسة عند فارس.`,
        `The agents finished ${C.fig('lead', w.done, 'count')} of ${C.fig('of', w.of, 'count')} pieces of work today; ${w.you ? `${live('', 'open:you:', C.fig('you', w.you, 'count'))} wait for you` : 'none waits for you'}, and ${live('red', 'open:agent:faris', C.fig('stuck', w.stuck, 'count'))} are held up at Faris.`);
    },
  };
  /** The line under the finding: what it is compared with. */
  C.beside = {
    home() {
      const f = C.figures(), c = C.netChange(), before = t(C.period().before), plan = f.now.revenue / f.now.plan, parts = [], apart = !c.without.length ? ['', ''] : C.period().months === 1 ? ['، بلا دانة في الجهتين', ', without Dana on both sides'] : state.scope === 'all' ? ['، بلا الشهر الأخير لدانة في الجهتين', ', without the last month of Dana on both sides'] : ['، بلا الشهر الأخير في الجهتين', ', without the last month on both sides'];
      if (f.now.net !== null && c.v !== null && c.v !== undefined) parts.push(L(`الربح ${C.fig('chg', c.v, 'change')} عن ${before}${apart[0]}`, `Profit ${C.fig('chg', c.v, 'change')} on ${before}${apart[1]}`));
      else if (f.now.net !== null && c.step !== undefined && c.step !== null) parts.push(L(`${c.step < 0 ? 'أسوأ' : 'أفضل'} من ${before} بـ ${C.fig('stp', Math.abs(c.step))}`, `${c.step < 0 ? 'Worse' : 'Better'} than ${before} by ${C.fig('stp', Math.abs(c.step))}`));
      parts.push(L(`الإيراد ${C.fig('pln', plan, 'share')} من الخطة`, `Revenue is ${C.fig('pln', plan, 'share')} of plan`));
      return parts.map((x) => `<span>${x}</span>`).join('');
    },
    finance: () => { const f = C.figures(); return `<span>${L(`النقد ${C.fig('cc', f.cashChange, 'change')} في 30 يومًا`, `Cash ${C.fig('cc', f.cashChange, 'change')} in 30 days`)}</span>${state.period === 'year' ? `<span>${L('الحركة اليومية محفوظة لآخر 90 يومًا فقط', 'Daily movements are kept for the last 90 days only')}</span>` : ''}`; },
  };
  C.days = () => (state.period === 'month' ? 30 : 90);

  /* The work of the day, out of the handed pieces */
  C.settled = new Map(); // what the owner decided here: id of the ask to 'yes' or 'no'
  C.work = () => { const a = PD.agents, you = C.toYou(); return { done: C.sum(a, (x) => x.done), of: C.sum(a, (x) => x.of), you: C.sum(you, (h) => h[2]), stuck: C.sum(a.filter((x) => x.state === 'stuck'), (x) => x.of - x.done) }; };
  /** Three pieces of Salem are the three reminders, one of Omar is the payment: decided, they leave your end. */
  C.handoffs = () => PD.handoffs.map(([from, to, n]) => [from, to, to === 'you' ? n - (from === 'salem' && C.settled.has('pay') ? 3 : 0) - (from === 'omar' && C.settled.has('bill') ? 1 : 0) : n]);
  C.toYou = () => C.handoffs().filter((h) => h[1] === 'you');

  /* The asks */
  C.asks = (scope = state.scope) => PD.asks.filter((a) => !C.settled.has(a.id) && (scope === 'all' || a.company === scope || (a.id === 'pay' && PD.lateAll.some((c) => c.company === scope))));
  C.kinds = { approval: { icon: 'user-check', name: () => L('موافقة', 'Approval') }, risk: { icon: 'trending-down', name: () => L('خطر', 'Risk') }, deadline: { icon: 'calendar-clock', name: () => L('موعد', 'Deadline') }, data: { icon: 'plug-zap', name: () => L('بيانات ناقصة', 'Missing data') } };
  C.act = {
    pay: { pin: ['3 رسائل تذكير', '3 reminders'], yes: ['إرسال الرسائل', 'Send the reminders'], no: ['عدم الإرسال', 'Do not send'], will: () => L(`تخرج الآن ثلاث رسائل باسمك إلى ${PD.lateAll.map((c) => t(c.name)).join('، و')}. ويُكتب في سجل كل عميل أنك وافقت. لا يتغير أي رصيد.`, `Three messages leave now in your name, to ${PD.lateAll.map((c) => t(c.name)).join(', ')}. The record of each customer says that you approved. No balance changes.`), wont: () => L('لا تخرج أي رسالة. يعود العمل إلى سالم، ويبقى المبلغ متأخرًا.', 'No message leaves. The work goes back to Salem, and the amount stays late.'), did: ['خرجت 3 رسائل تذكير', '3 reminders sent'], didnt: ['لم تُرسل الرسائل، وعادت إلى سالم', 'Not sent; back with Salem'] },
    tax: { pin: ['ضريبة بعد 9 أيام', 'Tax in 9 days'], yes: ['اعتماد المسودة', 'Accept the draft'], no: ['إعادتها إلى هدى', 'Send back to Huda'], will: () => L('يُقفل الإقرار على هذا المبلغ ويصبح جاهزًا للتقديم. التقديم نفسه يبقى بيدك.', 'The return is closed at this amount and is ready to file. Filing it stays with you.'), wont: () => L('تعود المسودة إلى هدى لتراجعها. الموعد لا يتغير: بعد 9 أيام.', 'The draft goes back to Huda for another look. The date does not move: in 9 days.'), did: ['اعتُمدت مسودة الإقرار', 'The draft is accepted'], didnt: ['عادت المسودة إلى هدى', 'The draft is back with Huda'] },
    bill: { pin: ['دفعة للمورد', 'Supplier payment'], yes: ['اعتماد الدفعة', 'Approve the payment'], no: ['رفض الدفعة', 'Refuse the payment'], will: () => L('تدخل الدفعة في دفعات الغد من حساب نخيل، وينقص نقدها بهذا المبلغ.', 'The payment joins the run of tomorrow from the account of Nakheel, whose cash falls by this amount.'), wont: () => L('لا تُدفع. يعود المستند إلى عمر مع رفضك، ويبقى المبلغ مستحقًا للمورد.', 'It is not paid. The paper goes back to Omar with your refusal, and the amount stays due to the supplier.'), did: ['اعتُمدت الدفعة لغد', 'The payment is approved for tomorrow'], didnt: ['رُفضت الدفعة، وعادت إلى عمر', 'Refused; back with Omar'] },
    margin: { pin: ['الهامش يتراجع', 'Margin falling'], go: ['open:company:marsa', 'افتح مرسى', 'Open Marsa'] },
    costs: { pin: ['التكاليف لم تصل', 'Costs missing'], go: ['retry', 'أعد المحاولة', 'Try again'] },
  };
  C.w = (pair) => L(...pair);
  /** The two buttons of an ask, or its one act. */
  C.askActs = (a, small) => { const x = C.act[a.id]; return x.yes ? `<button type="button" class="b main${small ? ' small' : ''}" data-do="decide:${a.id}:yes">${C.w(x.yes)}</button><button type="button" class="b${small ? ' small' : ''}" data-do="decide:${a.id}:no">${C.w(x.no)}</button>` : `<button type="button" class="b${small ? ' small' : ''}" data-do="${x.go[0]}" ${x.go[0] === 'retry' && C.source.busy ? 'aria-busy="true"' : ''}>${x.go[0] === 'retry' && C.source.busy ? L('يحاول الآن', 'Trying') : L(x.go[1], x.go[2])}</button>`; };
  C.sourceSays = () => (C.source.busy ? L('نسأل مصدر دانة من جديد', 'Asking the source of Dana again') : C.source.at ? L(`لم يجب مصدر دانة عند ${C.source.at}. لم يتغير شيء.`, `The source of Dana did not answer at ${C.source.at}. Nothing changed.`) : L('مصدر دانة لا يجيب منذ يومين', 'The source of Dana has not answered for two days'));
  C.evidence = (a) => (a.id === 'pay' ? `<table class="led"><thead><tr><th>${L('العميل', 'Customer')}</th><th class="num">${L('فوق 90 يومًا، KWD', 'Over 90 days, KWD')}</th></tr></thead><tbody>${PD.lateAll.map((c) => `<tr><td><button type="button" class="tx" data-do="open:customer:${c.id}">${t(c.name)}</button><small>${C.short(c.company)}</small></td><td class="num">${C.fig(`ev${c.id}`, c.aging[3], 'bare')}</td></tr>`).join('')}</tbody><tfoot><tr><td>${L('المجموع', 'Total')}</td><td class="num">${C.fig('evall', a.amount, 'bare')}</td></tr></tfoot></table>`
    : a.id === 'bill' ? `<ul class="ticks">${[L('تطابق أمر الشراء', 'Agrees with the purchase order'), L('البضاعة مستلمة بالكامل', 'All goods received'), L('راجعها عمر، المدقق', 'Reviewed by Omar, the reviewer')].map((x) => `<li>${icon('check', { size: 16 })}${x}</li>`).join('')}</ul>` : '');

  /* The state of a customer: the usual one is quiet, the others carry a shape and a word */
  C.states = { fine: [L.bind(null, 'منتظم', 'Regular'), ''], watch: [L.bind(null, 'تحت النظر', 'Watch'), 'eye'], late: [L.bind(null, 'متعثر', 'Overdue'), 'octagon-pause'] };
  C.chip = (s) => `<span class="st ${s}">${C.states[s][1] ? icon(C.states[s][1], { size: 16 }) : ''}${C.states[s][0]()}</span>`;
  C.agentMark = (a) => (a.state === 'stuck' ? icon('octagon-pause', { size: 16 }) : a.state === 'waiting' ? icon('user-check', { size: 16 }) : '');
  C.agentChip = (a) => `<span class="st a-${a.state}">${C.agentMark(a)}${t(PD.agentStates[a.state])}</span>`;
  /** The ages of what one customer owes, as long as what is owed. */
  C.agebar = (c, most) => `<span class="ages" role="img" aria-label="${PD.agingOf('all').map((x, i) => `${t(x.name)}: ${bare(fmt.money(c.aging[i]))}`).join(L('، ', ', '))}" style="--w:${(c.owed / most * 100).toFixed(1)}%">${c.aging.map((v, i) => (v ? `<b class="g${i}" style="flex:${(v / c.owed * 100).toFixed(2)}"></b>` : '')).join('')}</span>`;

  /* The details behind a figure. Both the panel of the web and the sheet of the phone show these. */
  const row = (name, v, f = 'money', extra = '') => `<tr><th scope="row">${name}</th><td class="num">${v === undefined ? '' : C.fig(`d-${bare(name)}`, v, f)}${extra}</td></tr>`;
  const led = (rows) => `<table class="led pair"><tbody>${rows}</tbody></table>`;
  const byCompany = (get, note = '') => `<table class="led"><thead><tr><th>${L('الشركة', 'Company')}</th><th class="num">${and(t(C.period().tab), 'KWD')}</th><th class="num">${L('التغير', 'Change')}</th></tr></thead><tbody>${PD.companies.map((c) => { const [now, before, good] = get(c); const ch = now === null || !before || before <= 0 ? null : now / before - 1; return `<tr><td><button type="button" class="tx" data-do="open:company:${c.id}">${C.short(c.id)}</button></td><td class="num">${C.fig(`c-${c.id}`, now, 'bare')}</td><td class="num">${ch === null ? `<span class="na">${now === null ? '' : L('كان خسارة', 'was a loss')}</span>` : C.fig(`h-${c.id}`, ch, good < 0 ? 'cost' : 'change')}</td></tr>`; }).join('')}</tbody></table>${note}`;
  const head = (title, sub) => ({ title, sub });
  const monthName = (m) => fmt.month(m, { month: 'long', year: 'numeric' });
  C.detail = {
    company(id) {
      const c = PD.company(id), f = C.figures(id), n = f.now, p = t(C.period().name), asks = C.asks(id).filter((a) => a.company === id);
      return { ...head(t(c.name), and(t(c.place), p)), html: `
        ${asks.length ? `<div class="asks-in">${asks.map((a) => `<div class="ask1"><p><strong>${t(a.title)}</strong> ${t(a.why)}</p><p class="acts">${a.id === 'margin' ? '' : C.askActs(a, true)}</p></div>`).join('')}</div>` : ''}
        ${led(row(L('الإيرادات', 'Revenue'), n.revenue) + (c.currency === 'KWD' ? '' : `<tr class="own"><th scope="row">${L('بعملتها', 'In its currency')}</th><td class="num">${C.own(n.revenue / c.rate, c.currency)}</td></tr>`) + row(L('الخطة', 'Plan'), n.plan) + row(L('تكلفة المبيعات', 'Cost of sales'), n.cost === null ? null : -n.cost) + row(L('المصاريف', 'Expenses'), n.expenses === null ? null : -n.expenses) + `<tr class="end"><th scope="row">${L('صافي الربح', 'Net profit')}</th><td class="num">${C.fig('d-net', n.net)}</td></tr>` + row(L('الهامش', 'Margin'), n.margin, 'share') + row(L('النقد', 'Cash'), f.cash))}
        ${n.missing.length ? `<p class="note">${C.sourceSays()}. ${L('الربح هنا للأشهر المعروفة تكاليفها فقط.', 'The profit here covers only the months whose costs are known.')} <button type="button" class="b small" data-do="retry">${L('أعد المحاولة', 'Try again')}</button></p>` : ''}
        <h3>${L('صافي الربح في 24 شهرًا', 'Net profit over 24 months')}</h3><div data-course="net:${id}"></div>
        <p class="acts">${state.scope === id ? `<button type="button" class="b" data-do="scope:all">${L('عد إلى المجموعة', 'Back to the group')}</button>` : `<button type="button" class="b" data-do="scope:${id}">${L('المجرى لها وحدها', 'Show its stream alone')}</button>`}<button type="button" class="b" data-do="go:customers:${id}">${L('عملاؤها', 'Its customers')}</button></p>` };
    },
    cost(id) {
      const p = t(C.period().name), kind = PD.expenseKinds.find((k) => k.id === id), get = (n) => (id === 'net' ? n.net : id === 'gross' ? n.gross : id === 'revenue' ? n.revenue : n.cost === null ? null : id === 'cost' ? n.cost : n.spent[id]);
      const name = kind ? t(kind.name) : { net: L('صافي الربح', 'Net profit'), cost: L('تكلفة المبيعات', 'Cost of sales'), gross: L('مجمل الربح', 'Gross profit'), revenue: L('الإيرادات', 'Revenue') }[id], f = C.figures(), v = get(f.now), good = ['net', 'gross', 'revenue'].includes(id) ? 1 : -1;
      return { ...head(name, and(C.short(state.scope), p)), html: `<p class="big">${C.fig('dbig', v)}</p>${v !== null ? `<p class="soft">${L(`${C.fig('dshare', v / f.now.knownRevenue, 'share')} من الإيراد المعروف التكلفة`, `${C.fig('dshare', v / f.now.knownRevenue, 'share')} of the revenue whose costs are known`)}</p>` : ''}${byCompany((c) => { const x = C.figures(c.id); return [get(x.now), get(x.before), good]; }, f.now.missing.length ? `<p class="note">${L('لا تدخل دانة إلا بالأشهر المعروفة تكاليفها.', 'Dana counts only with the months whose costs are known.')}</p>` : '')}` };
    },
    lacking() { const f = C.figures(); return { ...head(L('إيراد بلا تكلفة معروفة', 'Revenue without known costs'), t(PD.company('dana').name)), html: `<p class="big">${C.fig('dbig', f.now.revenue - f.now.knownRevenue)}</p><p>${L('بيع مسجل في دانة، ولم تصل تكاليفه. لا يدخل في الربح ولا في الهامش حتى تصل.', 'Sales recorded at Dana whose costs have not arrived. They count neither in the profit nor in the margin until they do.')}</p><p class="note">${C.sourceSays()}</p><p class="acts"><button type="button" class="b main" data-do="retry">${L('أعد المحاولة', 'Try again')}</button></p>` }; },
    month(i) {
      const m = PD.course('all')[i], list = (state.scope === 'all' ? PD.companies : [PD.company(state.scope)]).map((c) => [c, PD.course(c.id)[i]]), h = [L('الإيراد', 'Revenue'), L('التكلفة', 'Cost'), L('المصاريف', 'Expenses'), L('الصافي', 'Net')];
      return { ...head(monthName(m.month), L('من الدفاتر، بالدينار الكويتي', 'From the books, in KWD')), html: list.map(([c, r]) => `<h3><button type="button" class="tx" data-do="open:company:${c.id}">${t(c.name)}</button></h3>${led([r.revenue, r.cost === null ? null : -r.cost, r.expenses === null ? null : -r.expenses].map((v, j) => `<tr><th scope="row">${h[j]}</th><td class="num">${C.fig(`m-${c.id}-${j}`, v, 'bare')}</td></tr>`).join('') + `<tr class="end"><th scope="row">${h[3]}</th><td class="num">${C.fig(`m-${c.id}-n`, r.net, 'bare')}</td></tr>`)}`).join('') };
    },
    day(i) {
      const list = state.scope === 'all' ? PD.companies : [PD.company(state.scope)], d = PD.cashOf(state.scope, 90)[i];
      return { ...head(fmt.day(d.day, { weekday: 'long', day: 'numeric', month: 'long' }), L('حركة النقد في هذا اليوم', 'The cash of this day')), html: `${led(row(L('دخل', 'Came in'), d.in) + row(L('خرج', 'Went out'), d.out) + `<tr class="end"><th scope="row">${L('الرصيد في نهايته', 'Balance at its end')}</th><td class="num">${C.fig('d-bal', d.balance)}</td></tr>`)}<table class="led"><thead><tr><th>${L('الشركة', 'Company')}</th><th class="num">${L('دخل', 'In')}</th><th class="num">${L('خرج', 'Out')}</th></tr></thead><tbody>${list.map((c) => { const x = PD.cashOf(c.id, 90)[i]; return `<tr><td>${C.short(c.id)}</td><td class="num">${C.fig(`i-${c.id}`, x.in, 'bare')}</td><td class="num">${C.fig(`o-${c.id}`, x.out, 'bare')}</td></tr>`; }).join('')}</tbody></table>${d.in === 0 && d.out === 0 ? `<p class="note">${L('يوم جمعة: لم تتحرك الحسابات.', 'A Friday: no account moved.')}</p>` : ''}` };
    },
    week(i) { const w = PD.cashAhead(state.scope)[i]; return { ...head(L(`أسبوع ${fmt.day(w.day)}`, `Week of ${fmt.day(w.day)}`), L(`توقع، بعد ${i + 1} أسبوعًا`, `Forecast, ${i + 1} weeks ahead`)), html: `${led(row(L('أعلى ما نتوقع', 'The most expected'), w.high) + row(L('الوسط', 'The middle'), w.mid) + row(L('أقل ما نتوقع', 'The least expected'), w.low))}<p class="note">${L('توقع من حركة آخر 90 يومًا. يتسع النطاق كلما ابتعد الأسبوع.', 'A forecast out of the movements of the last 90 days. The range widens the further the week lies ahead.')}</p>` }; },
    cash(side) {
      const days = C.days(), list = PD.cashOf(state.scope, 90).map((d, i) => ({ ...d, i })).slice(-days).sort((a, b) => Math.abs(b[side]) - Math.abs(a[side])).slice(0, 8), all = C.sum(PD.cashOf(state.scope, days), (d) => d[side]);
      return { ...head(side === 'in' ? L('ما دخل', 'What came in') : L('ما خرج', 'What went out'), L(`آخر ${days} يومًا، أكبر الأيام أولًا`, `The last ${days} days, largest first`)), html: `<p class="big">${C.fig('dbig', all)}</p><table class="led"><tbody>${list.map((d) => `<tr><td><button type="button" class="tx" data-do="open:day:${d.i}">${fmt.day(d.day)}</button></td><td class="num">${C.fig(`x-${d.i}`, d[side])}</td></tr>`).join('')}</tbody></table>` };
    },
    customer(id) {
      const c = PD.customers.find((x) => x.id === id), inv = PD.invoicesOf(c).sort((a, b) => b.late - a.late), waits = c.state === 'late' && !C.settled.has('pay'), sent = C.settled.get('pay');
      const trail = [...(c.state === 'late' ? [[PD.today, waits ? L('أعدّ سالم رسالة تذكير تنتظر موافقتك', 'Salem prepared a reminder that waits for your approval') : sent === 'yes' ? L('وافقت على رسالة التذكير وخرجت', 'You approved the reminder and it was sent') : L('رفضت رسالة التذكير', 'You refused the reminder')]] : []), [c.last, L('آخر حركة على الحساب', 'Last movement on the account')], ...inv.filter((x) => x.late).map((x) => [x.due, L(`حلّ موعد ${fmt.run(x.no)} ولم تُدفع`, `${fmt.run(x.no)} fell due and was not paid`)])].sort((a, b) => b[0] - a[0]);
      return { ...head(t(c.name), and(fmt.run(c.id), C.short(c.company))), html: `<p class="big">${C.fig('dbig', c.owed)}</p><p class="soft">${L(`مستحق الآن، تأخر منه ${C.fig('dlate', c.late)}`, `owed now, ${C.fig('dlate', c.late)} of it late`)} ${C.chip(c.state)}</p>
        ${waits ? `<div class="ask1"><p>${L('رسالة تذكير له بين الرسائل الثلاث التي تنتظرك.', 'A reminder to them is among the three that wait for you.')}</p><p class="acts"><button type="button" class="b small" data-do="open:ask:pay">${L('راجع الرسائل', 'Review the reminders')}</button></p></div>` : ''}
        <h3>${L('أعمار ما عليه', 'The ages of what they owe')}</h3>${C.agebar(c, c.owed)}<table class="led"><tbody>${PD.agingOf('all').map((a, i) => `<tr><td><i class="key g${i}"></i>${t(a.name)}</td><td class="num">${C.fig(`a-${i}`, c.aging[i], 'bare')}</td></tr>`).join('')}</tbody></table>
        <h3>${L('ما اشتراه في 12 شهرًا', 'What they bought in 12 months')}</h3><div data-course="customer:${c.id}"></div>
        <h3>${L('الفواتير المفتوحة', 'Open invoices')}</h3><table class="led"><tbody>${inv.map((x) => `<tr><td>${fmt.run(x.no, 'id')}<small>${x.late ? L(`متأخرة ${x.late} يومًا`, `${x.late} days late`) : L(`تستحق ${fmt.day(x.due)}`, `Due ${fmt.day(x.due)}`)}</small></td><td class="num">${C.fig(`v-${x.no}`, x.value, 'bare')}</td></tr>`).join('')}</tbody></table>
        <h3>${L('السجل', 'Trail')}</h3><ol class="trail">${trail.map(([d, x]) => `<li><time>${fmt.day(d, { day: 'numeric', month: 'short' })}</time><span>${x}</span></li>`).join('')}</ol>` };
    },
    ask(id) {
      const a = PD.asks.find((x) => x.id === id), who = PD.agent(a.who), done = C.settled.get(id);
      return { ...head(t(a.title), and(C.kinds[a.kind].name(), t(a.due))), html: `${a.amount ? `<p class="big">${C.fig('dbig', a.amount)}</p>` : ''}<p>${t(a.why)}.</p>${C.evidence(a)}<p class="soft">${L(`أعدّه ${a.who === 'huda' || a.who === 'rania' ? 'وتتابعه ' : ''}${t(who.name)}، ${t(who.job)}`, `Prepared by ${t(who.name)}, ${t(who.job)}`)}</p>${a.id === 'costs' ? `<p class="note">${C.sourceSays()}</p>` : ''}${done ? `<p class="note">${C.w(C.act[id][done === 'yes' ? 'did' : 'didnt'])}</p>` : `<p class="acts">${C.askActs(a)}</p>`}` };
    },
    agent(id) {
      const a = PD.agent(id), nm = (x) => t((PD.agent(x) || PD.sources.find((s) => s.id === x) || { name: { ar: 'أنت', en: 'You' } }).name), gets = C.handoffs().filter((h) => h[1] === id), gives = C.handoffs().filter((h) => h[0] === id && h[2]), log = PD.log.filter((l) => l.who === id), asks = C.asks('all').filter((x) => x.who === id);
      const list = (l, k) => l.map((h) => `<tr><td>${nm(h[k])}</td><td class="num">${C.fig(`p-${h[0]}-${h[1]}`, h[2], 'count')}</td></tr>`).join('');
      return { ...head(t(a.name), t(a.job)), html: `<p class="st a-${a.state}">${C.agentMark(a)}${/stuck|waiting/.test(a.state) ? '' : `${t(PD.agentStates[a.state])}: `}${t(a.now)}</p>${led(row(L('أنجز', 'Done'), a.done, 'count') + row(L('أُعطي', 'Given'), a.of, 'count') + row(L('الجودة', 'Quality'), a.quality, 'share') + row(L('هدف الجودة', 'Quality goal'), a.goal, 'share'))}
        ${asks.map((x) => `<div class="ask1"><p><strong>${t(x.title)}</strong> ${t(x.why)}</p><p class="acts">${C.askActs(x, true)}</p></div>`).join('')}
        <h3>${L('ممن يأخذ العمل', 'Where the work comes from')}</h3><table class="led"><tbody>${list(gets, 0)}</tbody></table>${gives.length ? `<h3>${L('إلى من يسلّمه', 'Whom it goes to')}</h3><table class="led"><tbody>${list(gives, 1)}</tbody></table>` : ''}
        ${log.length ? `<h3>${L('اليوم', 'Today')}</h3><ol class="trail">${log.map((l) => `<li><time>${fmt.run(l.at)}</time><span>${t(l.text)}</span></li>`).join('')}</ol>` : ''}` };
    },
    you() { const l = C.toYou().filter((h) => h[2]), asks = C.asks('all').filter((a) => C.act[a.id].yes); return { ...head(L('ما ينتظرك', 'What waits for you'), L('أعمال وصلت إليك اليوم', 'Pieces of work that reached you today')), html: `<table class="led"><tbody>${l.map((h) => `<tr><td><button type="button" class="tx" data-do="open:agent:${h[0]}">${t(PD.agent(h[0]).name)}</button></td><td class="num">${C.fig(`y-${h[0]}`, h[2], 'count')}</td></tr>`).join('')}</tbody></table>${asks.map((x) => `<div class="ask1"><p><strong>${t(x.title)}</strong> ${t(x.why)}</p><p class="acts">${C.askActs(x, true)}</p></div>`).join('')}` }; },
    notices() {
      const asks = C.asks('all');
      return { ...head(L('الإشعارات', 'Notices'), C.many(asks.length, ['أمر واحد يحتاجك', 'أمران يحتاجانك', 'أمور تحتاجك', 'أمرًا يحتاجك'], 'matter needs you', 'matters need you')), html: `<ol class="nots">${asks.map((a) => `<li><button type="button" data-do="open:ask:${a.id}">${icon(C.kinds[a.kind].icon, { size: 20 })}<span><strong>${t(a.title)}</strong><small>${t(a.why)}</small></span><em>${t(a.due)}</em></button></li>`).join('')}</ol><h3>${L('ما جرى اليوم', 'Earlier today')}</h3><ol class="trail">${PD.log.map((l) => `<li><time>${fmt.run(l.at)}</time><span><button type="button" class="tx" data-do="open:agent:${l.who}">${t(PD.agent(l.who).name)}</button> ${C.told(l.text)}</span></li>`).join('')}</ol>` };
    },
  };

  /* Everything that can be found: pages, companies, customers */
  C.pages = () => [['home', L('الرئيسية', 'Home'), 'waypoints'], ['finance', L('المالية', 'Finance'), 'banknote'], ['customers', L('العملاء', 'Customers'), 'users'], ['agents', L('الوكلاء', 'Agents'), 'network']];
  const plain = (x) => x.toLowerCase().normalize('NFD').replace(/[\u064B-\u0652\u0300-\u036f]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim();
  C.fits = (q, ...texts) => { const w = plain(q).split(/\s+/); return w.every((x) => texts.some((y) => plain(y).includes(x))); };
  C.find = (q) => {
    const both = (x) => [x.ar, x.en], hit = (...x) => C.fits(q, ...x);
    return [
      [L('الصفحات', 'Pages'), [['home', 'الرئيسية', 'Home'], ['finance', 'المالية والنقد', 'Finance and cash'], ['customers', 'العملاء والمستحقات', 'Customers and receivables'], ['agents', 'الوكلاء وأعمالهم', 'Agents and their work']].filter((p) => hit(p[1], p[2])).map((p) => [`page:${p[0]}`, L(p[1], p[2]), ''])],
      [L('الشركات', 'Companies'), PD.companies.filter((c) => hit(...both(c.name), ...both(c.short))).map((c) => [`open:company:${c.id}`, t(c.name), t(c.place)])],
      [L('العملاء', 'Customers'), PD.customers.filter((c) => hit(...both(c.name), c.id)).slice(0, q ? 8 : 4).map((c) => [`open:customer:${c.id}`, t(c.name), fmt.short(c.owed)])],
    ].filter((g) => g[1].length);
  };
  /** Every center of the house. Four are in this study; the others stand by their names, so that the map is whole. */
  C.map = () => [
    [L('المال', 'Money'), [['finance', L('المالية والنقد', 'Finance and cash')], [null, L('الخزينة', 'Treasury')], [null, L('الضرائب', 'Tax')], [null, L('الميزانيات', 'Budgets')]]],
    [L('البيع', 'Selling'), [['customers', L('العملاء والمستحقات', 'Customers and receivables')], [null, L('المبيعات', 'Sales')], [null, L('الطلبات', 'Orders')], [null, L('التسويق', 'Marketing')]]],
    [L('العمل', 'Work'), [['agents', L('الوكلاء', 'Agents')], [null, L('المكتب الافتراضي', 'Virtual Office')], [null, L('المخزون', 'Stock')], [null, L('التكاملات', 'Integrations')]]],
    [L('القرار', 'Deciding'), [['home', L('الرئيسية', 'Home')], [null, L('الاستراتيجية', 'Strategy')], [null, L('الشؤون القانونية', 'Legal')], [null, L('التقارير', 'Reports')]]],
  ];

  /* What is decided, refreshed, asked again and found: the same on web and phone. The page around it says how it is shown. */
  let own; C.owner = (o) => { own = o; };
  C.shared = {
    settle: (id, how) => { own.dialog().close(); C.settled.set(id, how); kit.buzz(12); own.toast(C.w(C.act[id][how === 'yes' ? 'did' : 'didnt']), id); own.again(); },
    undo: (id) => { C.settled.delete(id); own.toast(''); own.again(); },
    retry: () => { if (C.source.busy) return; C.source.busy = true; own.again(); setTimeout(() => { C.source.busy = false; C.tick(); C.source.at = C.clock(); own.again(); own.toast(C.sourceSays()); }, 900); },
    refresh: () => { if (C.loading) return; const p = own.page(); C.loading = true; p.classList.add('wait'); p.setAttribute('aria-busy', 'true'); own.fresh(); setTimeout(() => { C.loading = false; C.tick(); own.page().classList.remove('wait'); own.page().removeAttribute('aria-busy'); own.fresh(); own.done(); }, 750); },
  };
  C.asking = (d, id, how) => {
    const a = PD.asks.find((x) => x.id === id), x = C.act[id], yes = how === 'yes';
    d.innerHTML = `<form method="dialog"><h2>${t(a.title)}</h2>${a.amount ? `<p class="big">${C.fig('x', a.amount)}</p>` : ''}${yes ? C.evidence(a) : ''}<p class="will"><strong>${L('ما سيحدث', 'What will happen')}</strong>${yes ? x.will() : x.wont()}</p><div class="acts"><button type="button" class="b main" data-do="settle:${id}:${how}" autofocus>${C.w(yes ? x.yes : x.no)}</button>${yes ? `<button type="button" class="b" data-do="decide:${id}:no">${C.w(x.no)}</button>` : ''}<button type="submit" class="b plain">${L('ليس الآن', 'Not now')}</button></div></form>`;
  };
  C.seek = (d) => {
    d.innerHTML = `<label>${icon('search')}<input type="text" role="combobox" aria-expanded="true" aria-controls="hits" autocomplete="off" placeholder="${L('صفحة أو شركة أو عميل', 'A page, a company or a customer')}" aria-label="${L('ابحث', 'Search')}"></label>${document.body.classList.contains('phone') ? `<button type="button" class="sq off-seek" data-do="close" aria-label="${L('أغلق البحث', 'Close the search')}">${icon('x', { size: 22 })}</button>` : ''}<div id="hits" role="listbox" aria-label="${L('النتائج', 'Results')}"></div>`; const input = d.querySelector('input'), hits = d.querySelector('#hits'); let at = 0;
    const move = (s) => { const all = [...hits.querySelectorAll('[role=option]')]; if (!all.length) return; at = (at + s + all.length) % all.length; all.forEach((b, i) => { b.setAttribute('aria-selected', i === at); b.id = `hit${i}`; }); all[at].scrollIntoView({ block: 'nearest' }); input.setAttribute('aria-activedescendant', `hit${at}`); };
    const list = () => { const g = C.find(input.value); at = 0; hits.innerHTML = g.length ? g.map(([name, rows]) => `<h3>${name}</h3>${rows.map(([what, x, more]) => `<button type="button" role="option" tabindex="-1" data-do="${what}"><span>${x}</span><small>${more}</small></button>`).join('')}`).join('') : `<p class="quiet">${L('لا صفحة ولا شركة ولا عميل بهذا الاسم.', 'No page, company or customer has this name.')}</p>`; move(0); };
    input.addEventListener('input', list); input.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); move(e.key === 'ArrowDown' ? 1 : -1); } if (e.key === 'Enter') { e.preventDefault(); hits.querySelectorAll('[role=option]')[at]?.click(); } });
    list(); if (!d.open) d.showModal(); input.focus();
  };
  /** Everything that can be pressed says what it does in `data-do`: verb:first:second */
  C.listen = (verbs) => document.addEventListener('click', (e) => { if (e.target.matches('dialog')) { e.target.close(); return; } const el = e.target.closest('[data-do]'); if (!el) return; const [verb, a, ...b] = el.dataset.do.split(':'); verbs[verb]?.(a, b.join(':'), el); });
  /** A page is written anew in parts, one in a frame, so that a change of company does not cost a long one. */
  C.frames = (spread, parts) => { if (!spread) { parts.forEach((f) => f()); return; } const next = () => { parts.shift()?.(); if (parts.length) requestAnimationFrame(next); }; requestAnimationFrame(next); };
})();

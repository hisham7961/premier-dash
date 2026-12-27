/* An invented group, the same for all three directions. No figure, name or person here belongs to anybody.
   Everything is worked out from the monthly books below, so that every page adds up to every other page. */
(() => {
  const T = (ar, en) => ({ ar, en });
  let seed = 20261227;
  const rnd = () => ((seed = (seed * 1664525 + 1013904223) % 4294967296) / 4294967296);
  const between = (a, b) => a + (b - a) * rnd();
  const r3 = (n) => Math.round(n * 1000) / 1000;

  const companies = [
    { id: 'cedar', name: T('خط الأرز للمستلزمات الطبية', 'Cedarline Medical Supplies'), short: T('خط الأرز', 'Cedarline'), place: T('الكويت', 'Kuwait'), currency: 'KWD', rate: 1, base: 612000, growth: 0.011, cost: 0.58 },
    { id: 'nakheel', name: T('نخيل للنقل والتخزين', 'Nakheel Logistics'), short: T('نخيل', 'Nakheel'), place: T('الكويت', 'Kuwait'), currency: 'KWD', rate: 1, base: 238000, growth: 0.006, cost: 0.66 },
    { id: 'marsa', name: T('مرسى للتجزئة', 'Marsa Retail'), short: T('مرسى', 'Marsa'), place: T('الإمارات', 'United Arab Emirates'), currency: 'AED', rate: 0.0836, base: 331000, growth: -0.009, cost: 0.71 },
    { id: 'dana', name: T('دانة للأغذية', 'Dana Foods'), short: T('دانة', 'Dana'), place: T('البحرين', 'Bahrain'), currency: 'BHD', rate: 0.815, base: 149000, growth: 0.017, cost: 0.63 },
  ];
  const months = Array.from({ length: 24 }, (_, i) => new Date(Date.UTC(2025, i, 1))); // Jan 2025 to Dec 2026
  const season = [0.94, 0.95, 1.02, 0.97, 1.0, 0.93, 0.9, 0.92, 1.03, 1.07, 1.1, 1.14];
  const expenseKinds = [
    { id: 'people', name: T('الرواتب', 'Salaries'), part: 0.118 },
    { id: 'rent', name: T('الإيجارات والمرافق', 'Rent and utilities'), part: 0.036 },
    { id: 'marketing', name: T('التسويق', 'Marketing'), part: 0.031 },
    { id: 'transport', name: T('النقل', 'Transport'), part: 0.024 },
    { id: 'admin', name: T('الإدارة', 'Administration'), part: 0.019 },
  ];
  // The books: one row for each company and month. Dana's December costs have not arrived: null, never zero.
  const books = [];
  companies.forEach((c) => months.forEach((m, i) => {
    const revenue = r3(c.base * (1 + c.growth) ** i * season[i % 12] * between(0.965, 1.035));
    const missing = c.id === 'dana' && i === 23;
    const cost = missing ? null : r3(revenue * (c.cost + (c.id === 'marsa' && i > 17 ? (i - 17) * 0.009 : 0)) * between(0.98, 1.02));
    const spent = {};
    expenseKinds.forEach((k) => { spent[k.id] = missing ? null : r3(c.base * k.part * (1 + 0.006 * i) * between(0.94, 1.06) * (k.id === 'marketing' && c.id === 'marsa' && i > 19 ? 1.7 : 1)); });
    const plan = r3(c.base * (1 + 0.009) ** i * season[i % 12] * 1.02);
    books.push({ company: c.id, month: i, revenue, cost, spent, plan, orders: Math.round(revenue / between(2600, 3100)) });
  }));

  const periods = [
    { id: 'month', name: T('ديسمبر 2026', 'December 2026'), tab: T('شهر', 'Month'), months: 1, before: T('نوفمبر', 'November') },
    { id: 'quarter', name: T('الربع الرابع 2026', 'Fourth quarter 2026'), tab: T('ربع', 'Quarter'), months: 3, before: T('الربع الثالث', 'the third quarter') },
    { id: 'year', name: T('سنة 2026', 'The year 2026'), tab: T('سنة', 'Year'), months: 12, before: T('سنة 2025', '2025') },
  ];
  const sum = (list, f) => list.reduce((a, x) => a + f(x), 0);
  /** What a set of rows of the books adds up to. `missing` names whose costs are not in it. */
  const total = (rows) => {
    const known = rows.filter((r) => r.cost !== null);
    const revenue = r3(sum(rows, (r) => r.revenue));
    const cost = r3(sum(known, (r) => r.cost));
    const spent = Object.fromEntries(expenseKinds.map((k) => [k.id, r3(sum(known, (r) => r.spent[k.id]))]));
    const expenses = r3(sum(expenseKinds, (k) => spent[k.id]));
    const lacking = [...new Set(rows.filter((r) => r.cost === null).map((r) => r.company))];
    // The profit counts only the months whose costs are known, on both sides of the sum.
    const knownRevenue = r3(sum(known, (r) => r.revenue));
    const gross = known.length ? r3(knownRevenue - cost) : null;
    const net = known.length ? r3(gross - expenses) : null;
    return { revenue, knownRevenue, cost: known.length ? cost : null, gross, spent, expenses: known.length ? expenses : null, net,
      margin: net === null ? null : net / knownRevenue, plan: r3(sum(rows, (r) => r.plan)), orders: sum(rows, (r) => r.orders), missing: lacking };
  };
  const rowsOf = (scope, from, to) => books.filter((b) => (scope === 'all' || b.company === scope) && b.month >= from && b.month < to);

  // Ninety days of cash, closing on 27 December 2026. Out is negative.
  const today = Date.UTC(2026, 11, 27);
  const cash = {};
  companies.forEach((c) => {
    let balance = r3(c.base * between(1.7, 2.3));
    cash[c.id] = Array.from({ length: 90 }, (_, i) => {
      const day = new Date(today - (89 - i) * 864e5), dow = day.getUTCDay(), closed = dow === 5;
      const cameIn = closed ? 0 : r3(c.base / 24 * between(0.45, 1.6));
      let out = closed ? 0 : r3(c.base / 24 * between(0.3, 1.25));
      if (day.getUTCDate() === 26) out = r3(out + c.base * 0.118);        // salaries
      if (day.getUTCDate() === 3) out = r3(out + c.base * 0.1);          // suppliers
      balance = r3(balance + cameIn - out);
      return { day, in: cameIn, out: -out, balance };
    });
  });
  const cashOf = (scope, days = 30) => {
    const lists = (scope === 'all' ? companies.map((c) => c.id) : [scope]).map((id) => cash[id].slice(-days));
    return lists[0].map((d, i) => ({ day: d.day, in: r3(sum(lists, (l) => l[i].in)), out: r3(sum(lists, (l) => l[i].out)), balance: r3(sum(lists, (l) => l[i].balance)) }));
  };
  /** Thirteen weeks ahead: a middle and a range that widens. It is a forecast and is always drawn as one. */
  const cashAhead = (scope) => {
    const past = cashOf(scope, 90), last = past.at(-1).balance, step = (last - past[0].balance) / 13 * 0.55;
    return Array.from({ length: 13 }, (_, i) => { const mid = last + step * (i + 1) - (i > 6 ? last * 0.021 * (i - 6) : 0), wide = last * 0.026 * Math.sqrt(i + 1) * 1.6;
      return { day: new Date(today + (i + 1) * 7 * 864e5), mid: r3(mid), low: r3(mid - wide), high: r3(mid + wide) }; });
  };

  const customerNames = [
    ['مستشفى الواحة', 'Al Waha Hospital', 'cedar'], ['مجموعة عيادات سدرة', 'Sidra Clinics Group', 'cedar'], ['صيدليات المنار', 'Al Manar Pharmacies', 'cedar'],
    ['مختبرات الأفق', 'Horizon Laboratories', 'cedar'], ['مركز النخبة الطبي', 'Elite Medical Center', 'cedar'], ['شركة البدر للتوزيع', 'Al Badr Distribution', 'nakheel'],
    ['أسواق الروضة', 'Rawda Markets', 'nakheel'], ['مصنع الخليج للورق', 'Gulf Paper Works', 'nakheel'], ['سلسلة متاجر مدى', 'Mada Stores', 'marsa'],
    ['فنادق الشراع', 'Shiraa Hotels', 'marsa'], ['منتجعات اللؤلؤ', 'Pearl Resorts', 'marsa'], ['مطاعم زعفران', 'Saffron Restaurants', 'dana'],
    ['تموينات الريف', 'Reef Catering', 'dana'], ['مدارس البيان', 'Bayan Schools', 'dana'], ['مستودعات الميناء', 'Harbour Warehouses', 'nakheel'], ['صيدلية الشفاء', 'Shifa Pharmacy', 'cedar'],
  ];
  const customers = customerNames.map(([ar, en, company], i) => {
    const c = companies.find((x) => x.id === company);
    const course = Array.from({ length: 12 }, () => r3(c.base * between(0.02, 0.09)));
    const bought = r3(sum(course, (x) => x)), owed = r3(bought * between(0.05, 0.24));
    // How old the oldest unpaid invoice is decides the state, and the ages below hold nothing older.
    const state = i % 4 === 1 && i !== 9 ? 'late' : i % 5 === 0 || i === 9 ? 'watch' : 'fine';
    const parts = [between(0.4, 1), between(0.1, 0.5), state === 'fine' ? 0 : between(0.2, 0.5), state === 'late' ? between(0.4, 1.1) : 0];
    const all = sum(parts, (x) => x), aging = parts.map((p) => r3(owed * p / all));
    aging[0] = r3(owed - aging[1] - aging[2] - aging[3]);
    const late = r3(aging[1] + aging[2] + aging[3]);
    return { id: `C-${1042 + i * 7}`, name: T(ar, en), company, bought, course, owed, aging, late, days: { fine: 18, watch: 57, late: 112 }[state] + (i * 7) % 13, state, last: new Date(today - Math.round(between(1, 40)) * 864e5) };
  });
  const agingNames = [T('لم يحن موعده', 'Not due yet'), T('حتى 30 يومًا', 'Up to 30 days'), T('31 إلى 90 يومًا', '31 to 90 days'), T('أكثر من 90 يومًا', 'Over 90 days')];
  const agingOf = (scope) => { const l = customers.filter((c) => scope === 'all' || c.company === scope); return agingNames.map((name, i) => ({ name, value: r3(sum(l, (c) => c.aging[i])) })); };
  const invoicesOf = (customer) => { let s = +customer.id.slice(2); const rr = () => ((s = (s * 9301 + 49297) % 233280) / 233280);
    return customer.aging.map((a, i) => ({ no: `INV/2026/${String(4100 + Math.floor(rr() * 5000)).padStart(5, '0')}`, value: a, due: new Date(today + (i ? -([0, 18, 57, 112][i] + (customer.id.slice(2) - 1042) % 13) : 11) * 864e5), late: i ? [0, 18, 57, 112][i] + (customer.id.slice(2) - 1042) % 13 : 0 })).filter((x) => x.value > 0); };

  const agents = [
    { id: 'rania', name: T('رانيا', 'Rania'), job: T('محللة مالية', 'Financial analyst'), state: 'working', now: T('تطابق كشوف البنك مع القيود', 'Matching bank statements to entries'), done: 41, of: 46, quality: 0.97, goal: 0.95, hue: 1 },
    { id: 'salem', name: T('سالم', 'Salem'), job: T('متابعة التحصيل', 'Collections'), state: 'waiting', now: T('ينتظر موافقتك على 3 رسائل تذكير', 'Waits for your approval of 3 reminders'), done: 18, of: 24, quality: 0.93, goal: 0.95, hue: 2 },
    { id: 'huda', name: T('هدى', 'Huda'), job: T('مراقبة الامتثال', 'Compliance watch'), state: 'working', now: T('تراجع مواعيد إقرار الضريبة في الإمارات', 'Reviewing the tax filing dates in the Emirates'), done: 12, of: 13, quality: 0.99, goal: 0.97, hue: 3 },
    { id: 'faris', name: T('فارس', 'Faris'), job: T('تخطيط المخزون', 'Stock planning'), state: 'stuck', now: T('توقف: قائمة موردي دانة لم تصل', 'Stopped: the supplier list of Dana has not arrived'), done: 7, of: 15, quality: 0.9, goal: 0.94, hue: 4 },
    { id: 'layan', name: T('ليان', 'Layan'), job: T('أداء الإعلانات', 'Advertising performance'), state: 'working', now: T('تقارن تكلفة العميل الجديد بين القنوات', 'Comparing the cost of a new customer by channel'), done: 22, of: 27, quality: 0.96, goal: 0.95, hue: 5 },
    { id: 'omar', name: T('عمر', 'Omar'), job: T('المدقق', 'Reviewer'), state: 'free', now: T('لا عمل ينتظره الآن', 'Nothing waits for them now'), done: 33, of: 33, quality: 0.98, goal: 0.97, hue: 6 },
  ];
  const agentStates = { working: T('يعمل', 'Working'), waiting: T('ينتظرك', 'Waits for you'), stuck: T('متوقف', 'Stopped'), free: T('متاح', 'Free') };
  // Who hands work to whom, with how many pieces today. Every end is an agent, a source, or the owner.
  const sources = [{ id: 'odoo', name: T('Odoo', 'Odoo') }, { id: 'bank', name: T('كشوف البنوك', 'Bank statements') }, { id: 'ads', name: T('منصات الإعلان', 'Advertising platforms') }];
  const handoffs = [['odoo', 'rania', 28], ['bank', 'rania', 18], ['odoo', 'faris', 15], ['odoo', 'huda', 13], ['ads', 'layan', 27], ['rania', 'salem', 24], ['rania', 'omar', 17], ['layan', 'omar', 9], ['huda', 'omar', 7], ['salem', 'you', 3], ['omar', 'you', 5], ['faris', 'you', 1]];
  const log = [
    ['10:42', 'rania', T('طابقت 14 حركة من كشف بنك خط الأرز، وبقيت حركتان بلا قيد', 'Matched 14 movements of the bank statement of Cedarline; two have no entry')],
    ['10:31', 'salem', T('أعدّ 3 رسائل تذكير لفواتير تجاوزت 90 يومًا وأرسلها لموافقتك', 'Prepared 3 reminders for invoices over 90 days and asked for your approval')],
    ['10:18', 'faris', T('توقف لأن قائمة موردي دانة لم تصل', 'Stopped because the supplier list of Dana has not arrived')],
    ['09:55', 'omar', T('أعاد تقرير الإعلانات إلى ليان: فترة المقارنة ناقصة', 'Sent the advertising report back to Layan: the period compared is incomplete')],
    ['09:40', 'huda', T('وجدت موعد إقرار ضريبي بعد 9 أيام في مرسى', 'Found a tax filing due in 9 days at Marsa')],
    ['09:12', 'layan', T('أنهت مقارنة القنوات لشهر نوفمبر', 'Finished comparing the channels for November')],
  ].map(([at, who, text]) => ({ at, who, text }));

  const lateAll = customers.filter((c) => c.state === 'late');
  const asks = [
    { id: 'pay', kind: 'approval', who: 'salem', company: null, title: T('إرسال 3 رسائل تذكير بالدفع', 'Send 3 payment reminders'), why: T('ثلاثة عملاء تجاوزت فواتيرهم 90 يومًا', 'Three customers have invoices over 90 days'), amount: r3(sum(lateAll, (c) => c.aging[3])), due: T('اليوم', 'Today'), rank: 1 },
    { id: 'margin', kind: 'risk', who: 'rania', company: 'marsa', title: T('هامش مرسى يتراجع منذ ستة أشهر', 'The margin of Marsa has fallen for six months'), why: T('التكلفة ترتفع أسرع من البيع، والإعلان زاد 70%', 'Costs rise faster than sales, and advertising grew by 70%'), amount: null, due: T('هذا الأسبوع', 'This week'), rank: 2 },
    { id: 'tax', kind: 'deadline', who: 'huda', company: 'marsa', title: T('إقرار ضريبة القيمة المضافة', 'Value added tax return'), why: T('المسودة جاهزة وتنتظر مراجعتك', 'The draft is ready and waits for your review'), amount: 41862.5, due: T('بعد 9 أيام', 'In 9 days'), rank: 3 },
    { id: 'costs', kind: 'data', who: 'faris', company: 'dana', title: T('تكاليف دانة لشهر ديسمبر لم تصل', 'The December costs of Dana have not arrived'), why: T('ربح المجموعة لهذا الشهر محسوب بدونها', 'The profit of the group this month is worked out without them'), amount: null, due: T('منذ يومين', 'For two days'), rank: 4 },
    { id: 'bill', kind: 'approval', who: 'omar', company: 'nakheel', title: T('اعتماد دفعة لمورد الشاحنات', 'Approve a payment to the truck supplier'), why: T('مطابقة لأمر الشراء ومستلمة بالكامل', 'It agrees with the purchase order and all was received'), amount: 28400, due: T('غدًا', 'Tomorrow'), rank: 5 },
  ];

  window.PD = {
    today: new Date(today), currency: 'KWD', group: T('مجموعة الأرز القابضة', 'Cedar Holding Group'), demo: T('بيانات مخترعة للعرض', 'Invented figures, for show'),
    companies, periods, expenseKinds, customers, agents, agentStates, sources, handoffs, log, asks, lateAll,
    company: (id) => companies.find((c) => c.id === id), agent: (id) => agents.find((a) => a.id === id),
    /** The figures of a scope ('all' or a company) and a period, beside the period before it. */
    figures(scope, period) {
      const n = periods.find((p) => p.id === period).months;
      const rows = rowsOf(scope, 24 - n, 24), now = total(rows);
      // Like for like: whose costs have not arrived this time is left out of the costs of the time before as well.
      const lacks = new Set(rows.filter((r) => r.cost === null).map((r) => `${r.company} ${r.month - n}`));
      const before = total(rowsOf(scope, 24 - 2 * n, 24 - n).map((r) => (lacks.has(`${r.company} ${r.month}`) ? { ...r, cost: null } : r)));
      // A per cent has no meaning when either side of it is a loss: `change` is null then and `step` says the difference.
      const change = (k) => (now[k] === null || before[k] === null || before[k] <= 0 || now[k] < 0 ? null : now[k] / before[k] - 1);
      const step = (k) => (now[k] === null || before[k] === null ? null : r3(now[k] - before[k]));
      const c = cashOf(scope, 90), late = r3(sum(agingOf(scope).slice(1), (x) => x.value));
      return { now, before, change, step, cash: c.at(-1).balance, cashChange: c.at(-1).balance / c.at(-31).balance - 1, late, owed: r3(sum(agingOf(scope), (x) => x.value)) };
    },
    /** Twenty-four months of a scope: revenue, cost, net, plan. `net` is null where costs have not arrived. */
    course: (scope) => months.map((m, i) => { const rows = rowsOf(scope, i, i + 1), t = total(rows); return { month: m, revenue: t.revenue, cost: t.cost, expenses: t.expenses, net: t.missing.length && scope !== 'all' ? null : t.net, plan: t.plan, partial: t.missing.length > 0 }; }),
    /** Revenue down to net profit, in steps that add up. `lacking` is the revenue whose costs are not known. */
    steps(scope, period) {
      const t = this.figures(scope, period).now; if (t.net === null) return null;
      const lacking = r3(t.revenue - t.knownRevenue);
      return [{ id: 'revenue', name: T('الإيرادات', 'Revenue'), value: t.revenue, total: true },
        ...(lacking ? [{ id: 'lacking', name: T('إيراد بلا تكلفة معروفة', 'Revenue without known costs'), value: -lacking, unknown: true }] : []),
        { id: 'cost', name: T('تكلفة المبيعات', 'Cost of sales'), value: -t.cost }, { id: 'gross', name: T('مجمل الربح', 'Gross profit'), value: t.gross, total: true },
        ...expenseKinds.map((k) => ({ id: k.id, name: k.name, value: -t.spent[k.id] })), { id: 'net', name: T('صافي الربح', 'Net profit'), value: t.net, total: true }];
    },
    /** Money from the companies, through the group, to what it was spent on: for a flow drawing. */
    flow(period) {
      const n = periods.find((p) => p.id === period).months, links = [];
      companies.forEach((c) => { const t = total(rowsOf(c.id, 24 - n, 24)); if (t.net !== null) links.push([c.id, 'group', t.knownRevenue]); });
      const t = total(rowsOf('all', 24 - n, 24));
      links.push(['group', 'cost', t.cost]); expenseKinds.forEach((k) => links.push(['group', k.id, t.spent[k.id]])); links.push(['group', 'net', t.net]);
      return links;
    },
    cashOf, cashAhead, agingOf, invoicesOf,
  };
})();

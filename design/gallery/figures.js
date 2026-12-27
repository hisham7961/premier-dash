/* Invented figures for the gallery, and hard ones: one point, two hundred, all below nought, nothing but noughts, a gap, sums that are too long. */
export const isArabic = document.documentElement.lang === 'ar';
export const L = (ar, en) => (isArabic ? ar : en);
const months = Array.from({ length: 24 }, (_, i) => new Date(Date.UTC(2025, i, 1)));
const f = (options) => new Intl.DateTimeFormat(isArabic ? 'ar-u-nu-latn' : 'en', { timeZone: 'UTC', ...options });
export const month = (date) => f({ month: 'long', year: 'numeric' }).format(date), shortMonth = (date) => f({ month: 'short' }).format(date), day = (date) => f({ day: 'numeric', month: 'long', year: 'numeric' }).format(date), shortDay = (date) => f({ day: 'numeric', month: 'short' }).format(date);
/** The same numbers every time: a row that looks like chance and is not. */
export const dice = (seed) => () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647; };
export const kwd = (value) => value.toFixed(3);
const roll = dice(4711);
export const net = months.slice(12).map((date, i) => { const value = 148000 + i * 6200 + roll() * 62000; return { key: `m${i}`, name: month(date), short: shortMonth(date), value: kwd(value), before: kwd(value * (0.82 + roll() * 0.24)), to: `/records/${i}` }; });
export const otherNet = net.map((one, i) => ({ ...one, value: kwd(Number(one.value) * [0.7, 1.2, 0.55, 0.9, 1.3, 0.8, 0.6, 1.05, 0.75, 1.25, 0.5, 0.95][i]) }));
export const planned = net.map((one, i) => ({ ...one, plan: kwd(178000 + i * 4200), ...(i === 11 ? { kind: 'part' } : {}), before: undefined })).map((one, i) => (i > 9 ? { ...one, kind: i === 10 ? 'part' : 'forecast', value: i === 10 ? kwd(131000) : one.value } : one));
export const signed = net.map((one, i) => ({ ...one, value: kwd([62000, 41200, -18400, -52000, -7300, 23000, 48100, 71500, -31200, 12000, 88400, -24100][i]), before: undefined }));
export const gap = net.map((one, i) => ({ ...one, value: [4, 5].includes(i) ? null : one.value, before: undefined }));
export const below = net.slice(0, 7).map((one) => ({ ...one, value: `-${one.value}`, before: undefined }));
export const noughts = net.slice(0, 7).map((one) => ({ ...one, value: '0.000', before: undefined }));
export const single = [{ ...net[11], before: undefined }];
export const huge = net.map((one, i) => ({ ...one, value: `${98765432 + i * 7654321}${String(109 + i)}.875`, before: undefined }));
export const longDays = Array.from({ length: 200 }, (_, i) => { const date = new Date(Date.UTC(2026, 5, 10 + i)); return { key: `d${i}`, name: day(date), short: shortDay(date), value: kwd(5200 + Math.sin(i / 9) * 1900 + roll() * 2600) }; });
export const names = [['شركة الخليج المتحدة للتجارة العامة والمقاولات والخدمات اللوجستية', 'Gulf United General Trading, Contracting and Logistics Services Company'], ['سدرة', 'Sidra'], ['مجموعة عيادات البدر التخصصية لطب الأسنان', 'Al Badr Specialist Dental Clinics Group'], ['مدارس البيان', 'Bayan Schools'], ['مطاعم الواحة', 'Oasis Restaurants'], ['متجر نخيل', 'Nakheel Store'], ['فنادق مرسى', 'Marsa Hotels']].map(([ar, en]) => L(ar, en));
export const customers = names.map((name, i) => ({ key: `c${i}`, name, value: kwd([412300.25, 288110.5, 190450.125, 120080, 64300.75, 22010.5, 4200.25][i]), note: `CR-10${40 + i}`, to: `/customers/${i}`, before: kwd([380000, 301000, 150000, 140000, 60000, 22000, 9000][i]) }));

const flow = dice(77);
let stands = 2643000;
export const cash = Array.from({ length: 30 }, (_, i) => { const date = new Date(Date.UTC(2026, 10, 28 + i)); const isShut = date.getUTCDay() === 5; const come = isShut ? 0 : 28000 + flow() * 52000, go = isShut ? 0 : (i === 5 || i === 27 ? 190000 : 20000 + flow() * 34000); stands += come - go; return { key: `c${i}`, name: day(date), short: shortDay(date), balance: kwd(stands), in: kwd(come), out: kwd(-go), to: `/days/${i}` }; });
export const cashAhead = Array.from({ length: 13 }, (_, i) => { const date = new Date(Date.UTC(2026, 11, 28 + (i + 1) * 7)); const middle = stands + 4000 * Math.min(i, 6) - Math.max(0, i - 6) * 52000, wide = 60000 + i * 34000; return { key: `a${i}`, name: day(date), short: shortDay(date), low: kwd(middle - wide), middle: kwd(middle), high: kwd(middle + wide * 0.9) }; });
export const steps = net.map(({ key, name, short, to }) => ({ key, name, short, to }));
const row = (from, by, seed) => { const some = dice(seed); return net.map((_, i) => kwd(from + by * i + some() * from * 0.22)); };
export const three = [{ key: 'a', name: L('خط الأرز', 'Cedarline'), values: row(60000, 2100, 5), before: row(52000, 1500, 6) }, { key: 'b', name: L('نخيل', 'Nakheel'), values: row(42000, -900, 8).map((value, i) => (i === 6 ? null : value)), unsure: [10, 11] }, { key: 'c', name: L('مرسى', 'Marsa'), values: row(18000, 2600, 9) }];
export const kinds = [L('العناية بالبشرة', 'Skin care'), L('العطور', 'Perfume'), L('الشعر', 'Hair'), L('المكياج', 'Make-up'), L('الأطفال', 'Children'), L('الأجهزة المنزلية الصغيرة وملحقاتها وقطع غيارها', 'Small household devices, their accessories and spare parts'), L('الهدايا', 'Gifts'), L('أخرى', 'Other')].map((name, i) => ({ key: `k${i}`, name, isRest: i === 7, values: row(42000 - i * 4600, 700 - i * 90, 20 + i) }));
export const fall = [['revenue', 'الإيراد', 'Revenue', '1744916.709', 0], ['cost', 'تكلفة البضاعة', 'Cost of goods', '935303.300', -1], ['gross', 'مجمل الربح', 'Gross profit', '809613.409', 0], ['pay', 'الرواتب', 'Salaries', '312400.000', -1], ['rent', 'الإيجار', 'Rent', '118250.500', -1], ['ads', 'التسويق', 'Marketing', '96480.250', -1], ['other', 'إيراد آخر', 'Other income', '21300.000', 1], ['net', 'صافي الربح', 'Net profit', '303782.659', 0]].map(([key, ar, en, value, sign]) => ({ key, name: L(ar, en), value, sign, to: key === 'rent' ? '/rent' : undefined }));
export const fallThen = fall.map((step) => ({ ...step, value: { revenue: '1510200.000', cost: '882100.000', gross: '628100.000', pay: '301000.000', rent: '118250.500', ads: '141300.000', other: '9800.000', net: '77349.500' }[step.key] }));
export const paper = fall.map((step, i) => ({ ...step, isTotal: step.sign === 0, change: ['1.7', '-2.4', '6.9', '4.1', '0', '18.2', null, '-3.6'][i], isBetter: [true, true, true, null, null, false, null, false][i], parts: step.key === 'net' ? undefined : [{ key: 'a', name: L('خط الأرز للتجارة', 'Cedarline Trading'), value: kwd(Number(step.value) * 0.52) }, { key: 'b', name: L('نخيل', 'Nakheel'), value: kwd(Number(step.value) * 0.31) }, { key: 'c', name: names[2], value: kwd(Number(step.value) * 0.17) }] }));
const node = (key, ar, en, more = {}) => ({ key, name: L(ar, en), ...more });
export const money = {
    nodes: [node('web', 'المتجر الإلكتروني', 'Online store'), node('shop', 'الفروع', 'Branches'), node('trade', 'الجملة', 'Wholesale'), node('rev', 'الإيراد', 'Revenue'), node('cost', 'تكلفة البضاعة', 'Cost of goods', { tone: 'out' }), node('gross', 'مجمل الربح', 'Gross profit'), node('pay', 'الرواتب', 'Salaries', { tone: 'out' }), node('rent', 'الإيجار', 'Rent', { tone: 'out' }), node('ads', 'التسويق والإعلانات والعمولات', 'Marketing, advertising and commissions', { tone: 'out' }), node('net', 'صافي الربح', 'Net profit', { tone: 'end', address: '/pnl' })],
    links: [['web', 'rev', '812000.000', 'in'], ['shop', 'rev', '611916.709', 'in'], ['trade', 'rev', '321000.000', 'in'], ['rev', 'cost', '935303.300', 'out'], ['rev', 'gross', '809613.409'], ['gross', 'pay', '312400.000', 'out'], ['gross', 'rent', '118250.500', 'out'], ['gross', 'ads', '75180.250', 'out'], ['gross', 'net', '303782.659', 'end']].map(([from, to, value, tone]) => ({ from, to, value, tone })),
};
export const hands = {
    nodes: [node('sales', 'المبيعات', 'Sales'), node('buy', 'المشتريات', 'Purchasing'), node('store', 'المستودع', 'Warehouse'), node('pack', 'التغليف', 'Packing'), node('ship', 'الشحن', 'Shipping'), node('care', 'خدمة العملاء', 'Customer care')],
    links: [['sales', 'store', 64], ['sales', 'buy', 18], ['buy', 'store', 18], ['store', 'pack', 71], ['pack', 'ship', 69], ['ship', 'care', 9], ['care', 'sales', 4], ['sales', 'care', null]].map(([from, to, value]) => ({ from, to, value, count: value })),
};

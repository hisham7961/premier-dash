<script setup>
/* The living current: what flows, falls, is woven, swims and goes round, with its hard cases. */
import Falls from '../../../backend/resources/js/components/current/Falls.vue';
import Laps from '../../../backend/resources/js/components/current/Laps.vue';
import River from '../../../backend/resources/js/components/current/River.vue';
import Rose from '../../../backend/resources/js/components/current/Rose.vue';
import Shoal from '../../../backend/resources/js/components/current/Shoal.vue';
import Streams from '../../../backend/resources/js/components/current/Streams.vue';
import Weave from '../../../backend/resources/js/components/current/Weave.vue';
import { L, dice, names } from '../figures.js';

const short = (value) => { const v = Number(value ?? 0), a = Math.abs(v); return `${v < 0 ? '−' : ''}${a >= 1e6 ? `${(a / 1e6).toFixed(2)}M` : a >= 1e3 ? `${(a / 1e3).toFixed(1)}K` : a.toFixed(0)}`; };
const part = (key, name, value, hue, more = {}) => ({ key, name, value: String(value), hue, say: short(value), ...more });
const full = {
    sources: [part('kw', L('الكويت', 'Kuwait'), 1184200, 'violet'), part('sa', L('السعودية', 'Saudi Arabia'), 402100, 'orchid'), part('om', L('عُمان', 'Oman'), 158616.709, 'azure')],
    branches: [part('cost', L('تكلفة البضاعة', 'Cost of goods'), 235303.3, 'amber'), part('opex', L('التشغيل', 'Operating'), 88400, 'coral')],
    gates: [{ key: 'all', name: L('الإيراد', 'Revenue'), say: '1.74M' }, { key: 'cost', name: L('مجمل الربح', 'Gross profit'), say: '1.51M' }],
    goal: { ...part('left', L('ربح التشغيل', 'Operating profit'), 1421213.409, 'lime'), share: '81.5%', nameIn: L('بقي', 'left') }, total: '1744916.709',
};
const hard = {
    sources: [part('a', names[0], 640000, 'violet'), part('b', names[2], 9000, 'orchid'), part('c', L('بلا بلد', 'No country'), 31000, 'graphite', { isUnsure: true })],
    branches: [part('gap', L('ما بين الدفترين', 'Between the two books'), 21000, 'graphite', { isUnsure: true }), part('cost', L('تكلفة البضاعة', 'Cost of goods'), 505303.3, 'amber'), part('opex', L('التشغيل', 'Operating'), 88400, 'coral'), part('open', L('غير مصنف', 'Unclassified'), 0, 'coral', { isUnsure: true, value: null, say: L('غير متاح', 'Not known') })],
    goal: { ...part('left', L('ربح التشغيل', 'Operating profit'), 65296.7, 'violet'), share: '9.6%', hue: 'violet' }, total: '680000',
};
const well = {
    sources: [part('sales', L('المبيعات', 'Sales'), 1580000, 'violet'), part('service', L('الخدمات', 'Services'), 120000, 'orchid'), part('other', L('إيراد آخر', 'Other income'), 44916.709, 'azure')],
    drops: [part('cost', L('تكلفة البضاعة', 'Cost of goods'), 535303.3, 'amber'), part('pay', L('الرواتب', 'Salaries'), 212400, 'coral'), part('rent', L('الإيجار', 'Rent'), 118250.5, 'coral'), part('ads', L('التسويق والإعلانات والعمولات', 'Marketing, advertising and commissions'), 75180.25, 'coral'), part('ship', L('الشحن', 'Shipping'), 32000, 'coral'), part('open', L('غير مصنف', 'Unclassified'), 14000, 'graphite', { isUnsure: true })],
    marks: [{ after: null, name: L('الإيراد', 'Revenue'), say: '1.74M' }, { after: 'cost', name: L('مجمل الربح', 'Gross profit'), say: '1.21M' }],
    goal: { key: 'left', name: L('صافي الربح', 'Net profit'), say: '757.8K', share: '43.4%' }, total: '1744916.709',
};
const roll = dice(271);
const year = Array.from({ length: 12 }, (_, i) => ({ key: i, name: L(`${i + 1}/2026`, `${['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][i]} 2026`), short: L(String(i + 1), ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][i]) }));
const piece = dice(97), laid = [['care', L('العناية', 'Care'), 52, 'violet'], ['devices', L('الأجهزة', 'Devices'), 38, 'azure'], ['tests', L('الفحوص', 'Tests'), 24, 'orchid'], ['food', L('التغذية', 'Nutrition'), 14, 'amber'], ['rest', L('غيرها', 'Others'), 8, 'graphite']]
    .map(([key, name, size, hue]) => ({ key, name, hue, isRest: key === 'rest', values: year.map((_, i) => String(Math.round(size * (700 + piece() * 700) * (1 + i * 0.03)))) }));
const holed = laid.map((one, n) => ({ ...one, values: one.values.map((value, i) => ((i === 4 || i === 6) && n === 1 ? null : value)) }));
const kinds = [['good', 'teal'], ['slow', 'amber'], ['late', 'coral'], ['none', null]];
const swarm = (count) => Array.from({ length: count }, (_, n) => { const [kind, hue] = kinds[Math.min(3, Math.floor(roll() * 4.2))]; const worth = 900 + (roll() ** 5) * 420000; return { key: n, name: names[n % names.length].split(' ').slice(0, 1 + (n % 3)).join(' '), along: 1 + (roll() ** 2.2) * 480, up: roll() < 0.14 ? -worth * 0.2 * roll() : worth * roll() * 0.7, worth, kind, hue, facts: [{ name: L('اشترى', 'Bought'), value: `${short(worth)} KWD` }] }; });
const many = swarm(100), few = swarm(3);
const asked = [['growth', L('النمو', 'Growth'), 'violet'], ['cash', L('النقد', 'Cash'), 'azure'], ['people', L('الناس', 'People'), 'orchid']];
const stand = ['good', 'watch', 'late', 'unknown'];
const groups = asked.map(([key, name, hue], g) => ({ key, name, hue, rows: Array.from({ length: 5 - g }, (_, n) => ({ key: `${key}${n}`, name: L(['إيراد الشهر', 'هامش الربح', 'التحصيل', 'رضا العملاء', 'المخزون الراكد'][n], ['Revenue this month', 'Gross margin', 'Collected', 'Customer satisfaction', 'Stock that lies'][n]), held: `${40 + n * 13}%`, to: null, state: stand[(n * 2 + g) % 4], says: L('دون الهدف بأربعة من مئة', 'Four of a hundred under its goal') })) }));
const states = [{ key: 'good', name: L('عند الهدف', 'On its goal'), hue: 'teal' }, { key: 'watch', name: L('للمراقبة', 'To be watched'), hue: 'amber' }, { key: 'late', name: L('دون الهدف', 'Under its goal'), hue: 'coral' }, { key: 'unknown', name: L('غير معروف', 'Not known'), hue: 'graphite', isUnsure: true }];
const petals = [['fin', L('المال', 'Finance'), 30, 82], ['sale', L('المبيعات', 'Sales'), 25, 64], ['cust', L('العملاء', 'Customers'), 15, 91], ['stock', L('المخزون', 'Stock'), 15, 38], ['team', L('الفريق', 'Team'), 15, null]].map(([key, name, weight, value]) => ({ key, name, weight, value }));
const PETAL = ['azure', 'violet', 'orchid', 'amber', 'sky'];
</script>

<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="12"><h3>{{ L('بقي 81.5 من كل مئة', '81.5 of every hundred was left') }}</h3><River :label="L('المجرى', 'The river')" v-bind="full" :height="320" /></div>
    <div class="g__tile" data-wide="8"><h3>{{ L('ما لا يُعرف مخطط، والأسماء الطويلة كاملة', 'What is not known is hatched, long names are whole') }}</h3><River :label="L('المجرى', 'The river')" v-bind="hard" :height="330" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('في مكان ضيق', 'In a narrow place') }}</h3><River :label="L('المجرى', 'The river')" v-bind="full" :gates="[]" :height="300" /></div>
    <div class="g__tile block block--violet" data-wide="7"><h3>{{ L('في مربع من لون', 'In a block of colour') }}</h3><River :label="L('المجرى', 'The river')" v-bind="full" :height="290" /></div>
    <div class="g__tile block block--azure" data-wide="5"><h3>{{ L('الشلال في مربع من لون', 'The falls in a block of colour') }}</h3><Falls :label="L('الشلال', 'The falls')" v-bind="well" :height="350" /></div>
    <div class="g__tile" data-wide="12"><h3>{{ L('إلى أين ذهب الإيراد', 'Where the revenue went') }}</h3><Falls :label="L('الشلال', 'The falls')" v-bind="well" :height="400" /></div>
    <div class="g__tile" data-wide="5"><h3>{{ L('الشلال في مكان ضيق', 'The falls in a narrow place') }}</h3><Falls :label="L('الشلال', 'The falls')" v-bind="well" :height="380" /></div>
    <div class="g__tile" data-wide="7"><h3>{{ L('ثلاثة عملاء فقط', 'Three customers only') }}</h3><Shoal :label="L('ثلاثة', 'Three')" :bodies="few" :say="short" :say-along="(d) => L(`${d} يوم`, `${d} days`)" :height="350" /></div>
    <div class="g__tile" data-wide="12"><h3>{{ L('مئة عميل', 'A hundred customers') }}</h3><Shoal :label="L('مئة', 'A hundred')" :bodies="many" :say="short" :say-along="(d) => L(`${d} يوم`, `${d} days`)" :height="460" /></div>
    <div class="g__tile" data-wide="8"><h3>{{ L('مم تكوّن كل شهر', 'What every month was made of') }}</h3><Streams :label="L('التيارات', 'The currents')" :steps="year" :parts="laid" :open="1" currency="KWD" :height="280" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('شهران لا يُعرفان كاملين', 'Two months not known whole') }}</h3><Streams :label="L('التيارات', 'The currents')" :steps="year" :parts="holed" currency="KWD" :height="220" /></div>
    <div class="g__tile" data-wide="8"><h3>{{ L('مم سألنا وأين يقف', 'What was asked and how it stands') }}</h3><Weave :label="L('الخيوط', 'The threads')" :groups="groups" :states="states" :row="23" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('الصحة وأجزاؤها', 'Health and its parts') }}</h3>
      <div class="w__row"><Rose :label="L('الصحة', 'Health')" :parts="petals" :hues="PETAL" :size="216"><b class="w__fig">71</b></Rose><ul class="w__key"><li v-for="(one, n) in petals" :key="one.key"><svg width="12" height="12"><rect width="12" height="12" rx="4.5" :style="{ fill: one.value === null ? 'url(#hatch-plain)' : `var(--${PETAL[n]}-hue)` }" /></svg>{{ one.name }}<b>{{ one.value ?? L('غير متاح', 'Not known') }}</b></li></ul></div></div>
    <div v-for="(share, n) in [0.64, 1, 4.23, 0, null]" :key="n" class="g__tile" data-wide="3"><h3>{{ share === null ? L('بلا رقم', 'No figure') : `${(share * 100).toFixed(0)}%` }}</h3><Laps :label="`${share}`" :share="share" :size="150" :thick="14" :now="n === 2" :hue="n === 1 ? 'teal' : 'violet'"><b class="w__fig">{{ share === null ? '—' : `${(share * 100).toFixed(0)}%` }}</b></Laps></div>
  </div>
</template>

<style scoped>
h3 { margin: 0 0 var(--space-4); font-size: var(--type-2); font-weight: var(--weight-name); }
.w__fig { font-size: 26px; font-weight: var(--weight-figure); }
.w__row { display: grid; justify-items: center; gap: var(--space-4); }
.w__key { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 20px; inline-size: 100%; margin: 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.w__key li { display: flex; align-items: center; gap: 7px; }
.w__key b { margin-inline-start: auto; color: var(--text); font-weight: var(--weight-name); }
</style>

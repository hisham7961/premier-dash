<script setup>
/* What the pages of today draw with, given what they are given today. */
import AnalysisChart from '../../../backend/resources/js/components/AnalysisChart.vue';
import BarList from '../../../backend/resources/js/components/BarList.vue';
import ForecastChart from '../../../backend/resources/js/components/ForecastChart.vue';
import ProgressBar from '../../../backend/resources/js/components/ProgressBar.vue';
import Stretch from '../../../backend/resources/js/components/marks/Stretch.vue';
import Sparkline from '../../../backend/resources/js/components/Sparkline.vue';
import StepGraph from '../../../backend/resources/js/components/StepGraph.vue';
import TrendChart from '../../../backend/resources/js/components/TrendChart.vue';
import WaterfallChart from '../../../backend/resources/js/components/WaterfallChart.vue';
import CourseChart from '../../../backend/resources/js/components/enterprise/CourseChart.vue';
import Progression from '../../../backend/resources/js/components/ui/Progression.vue';
import ChartFigure from '../../../backend/resources/js/components/strategy/ChartFigure.vue';
import ScatterPlot from '../../../backend/resources/js/components/strategy/ScatterPlot.vue';
import { L, customers, dice, fall, kinds, longDays, names, net } from '../figures.js';

const metric = (value, more = {}) => ({ state: 'ok', value, currency: 'KWD', decimals: 3, ...more });
const off = { state: 'unavailable', value: null, reason: 'not_synced' };
const money = { key: 'net_sales', label: 'Net sales', label_ar: 'صافي المبيعات', value_type: 'money', aggregation: 'additive', decimals: 3 };
const share = { key: 'margin', label: 'Margin', label_ar: 'الهامش', value_type: 'percent', aggregation: 'ratio' };
const at = (i) => `2026-${String(i + 1).padStart(2, '0')}-01`;
const months = net.map(({ value }, i) => ({ bucket: at(i), keys: {}, metrics: { net_sales: i === 4 ? off : metric(value, i === 8 ? { state: 'estimated' } : {}) } }));
const split = net.flatMap((_, i) => kinds.slice(0, 5).map((kind, k) => ({ bucket: at(i), keys: { category: kind.key }, labels: { category: kind.name }, label: kind.name, metrics: { net_sales: k === 3 && i === 6 ? off : metric(kind.values[i], k === 1 && i > 9 ? { state: 'estimated' } : {}), margin: { state: 'ok', value: String(12 + k * 6 + i % 4) } } })));
const groups = kinds.map((kind, k) => ({ keys: { category: kind.key }, labels: { category: kind.name }, label: kind.name, metrics: { net_sales: k === 5 ? off : metric(kind.values[0], k === 2 ? { state: 'estimated' } : {}), margin: { state: 'ok', value: String(31 - k * 4) } } }));
const base = { metric: 'net_sales', definition: money, currency: 'KWD', currencyDecimals: 3, label: L('صافي المبيعات', 'Net sales') };
const history = net.map(({ value }, i) => ({ bucket: at(i), value: i === 3 ? null : value, state: i > 9 ? 'estimated' : undefined }));
const points = [0, 1, 2, 3].map((i) => ({ bucket: `2027-0${i + 1}-01`, value: String(205000 + i * 7000), lower: String(180000 - i * 4000), upper: String(231000 + i * 19000) }));
const roll = dice(31);
const weeks = Array.from({ length: 14 }, (_, i) => new Date(Date.UTC(2026, 8, 6 + i * 7)).toISOString().slice(0, 10));
const lines = [L('المكتب الأول', 'First office'), L('المكتب الثاني', 'Second office')].map((name, k) => ({ key: k, name, values: weeks.map((_, i) => (k === 1 && i === 6 ? { state: 'unavailable', value: null } : { state: i === 13 ? 'estimated' : 'ok', value: String(40 + k * 18 + Math.round(roll() * 20)), meta: { unit: 'count' } })) }));
const band = weeks.map((_, i) => ({ low: String(38 + i), high: String(58 + i) }));
const graph = { columns: [{ key: 1, title: L('في البداية', 'At once'), nodes: [{ key: 'market' }, { key: 'law' }] }, { key: 2, title: L('بعدها', 'After that'), nodes: [{ key: 'fit' }] }, { key: 3, title: L('في النهاية', 'At the end'), nodes: [{ key: 'open' }, { key: 'learn' }] }], edges: [['market', 'fit'], ['law', 'fit'], ['fit', 'open'], ['law', 'learn']] };
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="8"><h3>TrendChart</h3><TrendChart :points="net.map(({ value }, i) => ({ bucket: at(i), value: i === 5 ? null : value }))" currency="KWD" :decimals="3" grain="month" :partial-from="11" :label="base.label" /></div>
    <div class="g__tile" data-wide="4"><h3>TrendChart, 200</h3><TrendChart :points="longDays.map(({ value }, i) => ({ bucket: new Date(Date.UTC(2026, 5, 10 + i)).toISOString().slice(0, 10), value }))" currency="KWD" :decimals="3" :label="base.label" /></div>
    <div class="g__tile" data-wide="6"><h3>AnalysisChart bar</h3><AnalysisChart v-bind="base" kind="bar" :rows="months" grain="month" :meta="{ partial_buckets: ['2026-12-01'] }" /></div>
    <div class="g__tile" data-wide="6"><h3>AnalysisChart bar, split</h3><AnalysisChart v-bind="base" kind="bar" :rows="split" grain="month" dimension="category" /></div>
    <div class="g__tile" data-wide="6"><h3>AnalysisChart line, split</h3><AnalysisChart v-bind="base" kind="line" :rows="split" grain="month" dimension="category" /></div>
    <div class="g__tile" data-wide="6"><h3>AnalysisChart bar, shares</h3><AnalysisChart v-bind="base" metric="margin" :definition="share" kind="bar" :rows="split" grain="month" dimension="category" :label="L('الهامش', 'Margin')" /></div>
    <div class="g__tile" data-wide="4"><h3>AnalysisChart area</h3><AnalysisChart v-bind="base" kind="area" :rows="months" grain="month" :meta="{ partial_buckets: ['2026-12-01'] }" /></div>
    <div class="g__tile" data-wide="4"><h3>AnalysisChart groups</h3><AnalysisChart v-bind="base" kind="bar" :rows="groups" /></div>
    <div class="g__tile" data-wide="4"><h3>AnalysisChart whole</h3><AnalysisChart v-bind="base" kind="donut" :rows="groups" /></div>
    <div class="g__tile" data-wide="8"><h3>ForecastChart</h3><ForecastChart :history="history" :points="points" currency="KWD" :currency-decimals="3" :label="base.label" :anomalies="[{ bucket: at(6) }]" /></div>
    <div class="g__tile" data-wide="4"><h3>BarList</h3><BarList :rows="customers" label-key="name" secondary-key="note" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="8"><h3>WaterfallChart</h3><WaterfallChart :steps="fall.map(({ key, name, value, sign }) => ({ id: key, label: name, value, sign }))" currency="KWD" :decimals="3" :label="base.label" /></div>
    <div class="g__tile" data-wide="4"><h3>Sparkline</h3><p>184,250.750 <Sparkline :values="net.map(({ value }) => value)" :label="base.label" /></p><p>12 <Sparkline :values="[4, 9, null, 7, 7, 3, 8, 12]" /></p><p><Sparkline :values="[]" /></p></div>
    <div class="half"><ChartFigure :title="L('سعر منافس واحد شهرًا بعد شهر', 'The price of one competitor, month by month')" :says="L('ارتفع السعر مرتين منذ مارس، ولم يرتفع سعرنا.', 'The price went up twice since March, and ours did not.')" :days="{ start: '2026-01-01', end: '2026-12-01' }" unit="KWD" :method="[L('رقم واحد لكل شهر: آخر سعر سُجّل فيه.', 'One figure for each month: the last price recorded in it.')]"><TrendChart :points="net.map(({ value }, i) => ({ bucket: at(i), value }))" currency="KWD" :decimals="3" :label="base.label" grain="month" /></ChartFigure></div>
    <div class="g__tile" data-wide="6"><h3>ui/Progression</h3><Progression :label="L('أين وصل', 'Where it stands')" :steps="[{ key: 'a', label: L('الطلب', 'Ordered'), at: 'done' }, { key: 'b', label: L('الفوترة', 'Invoiced'), at: 'part' }, { key: 'c', label: L('التسليم إلى العميل', 'Delivered to the customer'), at: 'none' }, { key: 'd', label: L('التركيب', 'Installed'), at: 'off' }]" /></div>
    <div class="g__tile" data-wide="6"><h3>ProgressBar</h3><p v-for="[percent, tone] in [['64', 'brand'], ['100', 'positive'], ['88', 'warning'], ['140', 'danger'], ['0', 'brand'], ['2', 'brand'], [null, 'brand']]" :key="`${percent}${tone}`" class="far"><span>{{ percent === null ? L('غير متاح', 'Not available') : `${percent}%` }}</span><ProgressBar :percent="percent" :tone="tone" /></p></div>
    <div class="g__tile" data-wide="6"><h3>marks/Stretch</h3><p v-for="[look, name] in [['full', L('ما يسري', 'Holds')], ['open', L('خطة أو تقدير', 'A plan or an estimate')], ['unknown', L('غير متاح', 'Not available')], ['empty', L('لا شيء هنا', 'Nothing here')], ['rest', L('ما يقاس عليه', 'What it is measured against')]]" :key="look" class="far"><span>{{ name }}</span><Stretch :look="look" hue="teal" :style="{ blockSize: '20px', inlineSize: look === 'full' ? '100%' : '62%' }" /></p></div>
    <div class="g__tile" data-wide="6"><h3>enterprise/CourseChart</h3><CourseChart :steps="weeks" every="week" :lines="lines" :band="band" :marks="[{ at: 4, number: 1 }, { at: 9, number: 2 }]" :label="L('المهام في الأسبوع', 'Tasks in a week')" /></div>
    <div class="g__tile" data-wide="6"><h3>strategy/ScatterPlot</h3><ScatterPlot :points="names.map((name, i) => ({ key: i, name, across: String(4 + i * 31 % 97), up: i === 5 ? null : String(12 + i * 17 % 29), group: i % 2 }))" :groups="[{ key: 0, label: L('ندخلها', 'We enter') }, { key: 1, label: L('ننتظر', 'We wait') }]" :across="{ label: L('حجم السوق', 'Size of the market'), kind: 'number' }" :up="{ label: L('الهامش', 'Margin'), kind: 'percent', line: 20, lineLabel: L('الهدف', 'Goal') }" :label="L('الأسواق', 'Markets')" /></div>
    <div class="g__tile" data-wide="12"><h3>StepGraph</h3><StepGraph v-bind="graph" :label="L('الخطوات', 'The steps')"><template #default="{ node }"><p class="box">{{ node.key }}</p></template></StepGraph></div>
  </div>
</template>
<style scoped>
h3 { margin: 0 0 var(--space-3); color: var(--text-3); font-size: var(--type-0); font-weight: 500; }
.half { grid-column: span 6; min-inline-size: 0; }
@media (max-width: 900px) { .half { grid-column: span 12; } }
.box { margin: 0; padding: var(--space-3); border-radius: var(--corner-inner); background: var(--up); }
.far { display: grid; grid-template-columns: minmax(0, 11rem) minmax(0, 1fr); align-items: center; gap: var(--space-4); margin: 0; padding-block: var(--space-2); font-size: var(--type-1); }
</style>

<script setup>
/* The drawings without a frame, which stand inside a piece: each once, some of them in a block of colour, and their hard cases. */
import { computed, ref } from 'vue';
import Ages from '../../../backend/resources/js/components/marks/Ages.vue';
import Blocks from '../../../backend/resources/js/components/marks/Blocks.vue';
import Bubbles from '../../../backend/resources/js/components/marks/Bubbles.vue';
import Capsules from '../../../backend/resources/js/components/marks/Capsules.vue';
import Climb from '../../../backend/resources/js/components/marks/Climb.vue';
import Course from '../../../backend/resources/js/components/marks/Course.vue';
import Dial from '../../../backend/resources/js/components/marks/Dial.vue';
import DotField from '../../../backend/resources/js/components/marks/DotField.vue';
import Hills from '../../../backend/resources/js/components/marks/Hills.vue';
import Hundred from '../../../backend/resources/js/components/marks/Hundred.vue';
import Legend from '../../../backend/resources/js/components/marks/Legend.vue';
import Orbit from '../../../backend/resources/js/components/marks/Orbit.vue';
import Pair from '../../../backend/resources/js/components/marks/Pair.vue';
import Posts from '../../../backend/resources/js/components/marks/Posts.vue';
import Ranks from '../../../backend/resources/js/components/marks/Ranks.vue';
import Reaches from '../../../backend/resources/js/components/marks/Reaches.vue';
import Ring from '../../../backend/resources/js/components/marks/Ring.vue';
import Split from '../../../backend/resources/js/components/marks/Split.vue';
import Stations from '../../../backend/resources/js/components/marks/Stations.vue';
import Tiny from '../../../backend/resources/js/components/marks/Tiny.vue';
import Twin from '../../../backend/resources/js/components/marks/Twin.vue';
import Units from '../../../backend/resources/js/components/marks/Units.vue';
import { L, cash, customers, dice, gap, longDays, names, net, noughts, signed } from '../figures.js';

const roll = dice(90210);
const KD = { currency: 'KWD', decimals: 3 };
const HUES = ['violet', 'teal', 'azure', 'coral', 'orchid', 'amber', 'sky'];
const parts = [['web', L('المتجر الإلكتروني', 'Online store'), 812000], ['shop', L('الفروع', 'Branches'), 611916.709], ['trade', L('الجملة', 'Wholesale'), 321000], ['fair', L('المعارض', 'Fairs'), 88000], ['none', L('غير مصنف', 'Unclassified'), 41000]].map(([key, name, value], n) => ({ key, name, value: String(value), hue: n === 4 ? 'graphite' : HUES[n], open: n === 4 }));
const near = ref(null);
const people = [3, 5, 4, 7, 9, 8, 12, 11, 14, 13, 17, 15];
const buyers = net.map((one, n) => ({ key: one.key, name: one.name, short: one.short, value: people[n] * 3 }));
const position = [{ key: 'cash', name: L('الرصيد النقدي', 'Cash'), value: '6453595.630', hue: 'azure' }, { key: 'due', name: L('الذمم المدينة', 'Receivables'), value: '6358108.710', hue: 'violet' }, { key: 'stock', name: L('قيمة المخزون', 'Stock'), value: '11198352.643', hue: 'amber' }, { key: 'owed', name: L('الذمم الدائنة', 'Payables'), value: '4772476.963', hue: 'coral', down: true }];
const ages = [['0', L('لم يحن', 'Not due')], ['30', L('1 إلى 30', '1 to 30')], ['60', L('31 إلى 60', '31 to 60')], ['90', L('61 إلى 90', '61 to 90')], ['over', L('أقدم من 90', 'Over 90')]].map(([key, name], n) => ({ key, name, value: [420000, 280000, 160000, 96000, 210000][n] }));
const agesBack = ages.map((one, n) => ({ ...one, value: n === 1 ? -120000 : one.value }));
const many = Array.from({ length: 100 }, (_, n) => ({ key: n, name: names[n % names.length], value: String(400 + (roll() ** 5) * 90000), kind: n % 9 === 4 ? 'open' : n % 5 === 0 ? 'best' : 'rest' }));
const sellers = [L('مندوب الجهراء', 'Jahra salesman'), L('نورة العنزي', 'Noura A.'), L('يوسف', 'Yousef'), L('فاطمة الدوسري', 'Fatima D.'), L('طارق', 'Tareq')].map((name, n) => ({ key: n, name, first: String([318000, 309000, 214000, 188000, 172000][n]), second: n === 3 ? null : String([146000, 131000, 72000, 0, -31000][n]), share: n === 3 ? null : ['46%', '42%', '34%', '', '−18%'][n] }));
const quarters = [L('الربع الأول', 'Q1'), L('الربع الثاني', 'Q2'), L('الربع الثالث', 'Q3'), L('الربع الرابع', 'Q4')].map((name, key) => ({ key, name }));
const places = [[3, 2, 1, 1], [1, 1, 2, 3], [2, 3, 3, 2], [4, 5, null, 5], [5, 4, 4, 4], [6, 6, 5, null]].map((all, n) => ({ key: n, name: names[(n + 1) % names.length], places: all, say: all[3] === null ? '' : `${[512, 388, 402, 91, 140][n]}K` }));
const goals = [['sold', L('المبيعات', 'Sold'), 'violet'], ['cash', L('التحصيل', 'Collected'), 'azure'], ['goods', L('المخزون', 'Stock'), 'amber'], ['people', L('العملاء', 'Customers'), 'orchid']].map(([key, name, hue]) => ({ key, name, hue }));
const shops = names.slice(0, 5).map((name, key) => ({ key, name }));
const cells = Object.fromEntries(shops.map(({ key }) => [key, Object.fromEntries(goals.map((goal, c) => { const share = key === 2 && c === 1 ? null : [92, 61, 34, 118, 7, 76, 48, 100, 55, 23, 88, 67][(key * 4 + c * 3) % 12]; return [goal.key, { share, say: `${share}%` }]; }))]));
const way = [['done', L('طُلب', 'Asked for'), L('3 نوفمبر', '3 November'), L('تم', 'Done')], ['done', L('وافق المالك', 'The owner agreed'), L('9 نوفمبر', '9 November'), L('تم', 'Done')], ['late', L('توقيع المورد', 'The supplier signs'), L('كان في 20 ديسمبر', 'Was due 20 December'), L('متأخر', 'Late')], ['now', L('نقل المستودع إلى الموقع الجديد', 'The warehouse moves to its new place'), L('منذ 22 ديسمبر', 'Since 22 December'), L('الآن', 'Now')], ['ahead', L('الجرد', 'The count'), L('12 يناير', '12 January'), L('لم يحن', 'Ahead')], ['unknown', L('الافتتاح', 'The opening'), null, L('بلا تاريخ', 'No date')]].map(([state, name, when, stateName], key) => ({ key, state, name, when, stateName }));
const states = [{ key: 'act', name: L('عاجل', 'Pressing'), hue: 'coral' }, { key: 'watch', name: L('للمراقبة', 'To be watched'), hue: 'amber' }, { key: 'good', name: L('سليم', 'In order'), hue: 'teal' }, { key: 'none', name: L('غير معروف', 'Not known'), hue: null }];
const quartersOf = [L('ما الذي ينتهي؟', 'What runs out?'), L('من يلتزم؟', 'Who keeps to it?'), L('ما الذي ينقص؟', 'What is missing?'), L('ما الذي يُنازَع فيه؟', 'What is disputed?')].map((name, key) => ({ key, name, items: Array.from({ length: 6 }, (_, n) => { const state = ['act', 'good', 'watch', 'good', 'watch', 'none'][(n + key) % 6]; const count = state === 'none' ? null : 1 + Math.floor(roll() * 40); return { key: n, state, count, name: [L('عقود الإيجار', 'Leases'), L('التراخيص', 'Licences'), L('التوكيلات', 'Powers of attorney'), L('التأمين', 'Insurance'), L('القضايا', 'Cases'), L('العلامات التجارية', 'Trade marks')][n], say: count === null ? L('غير متاح', 'Not known') : L(`${count} وثيقة`, `${count} papers`) }; }) }));
const wayAhead = cash.slice(0, 26).map((one, n) => ({ key: one.key, name: one.name, value: String(620000 - n * 31000 + (n % 5) * 21000) }));
const sums = net.map((_, n) => String(150000 * (n + 1)));
/* The other figures of the same things, to see how each goes over. */
const other = ref(false);
const turn = (all, field = 'value') => computed(() => (other.value ? all.map((one, n) => ({ ...one, [field]: all[(n + 2) % all.length][field] })) : all));
const [netOf, positionOf, partsNow, placesOf, manyOf, agesOf] = [turn(net), turn(position), turn(parts), turn(places, 'places'), turn(many), turn(ages)];
const climbs = net.map((one, n) => ({ ...one, isOpen: n === 11, before: undefined }));
</script>

<template>
  <button type="button" class="k__turn" data-change @click="other = !other">{{ L('أرقام أخرى', 'Other figures') }}</button>
  <div class="g__tiles">
    <div class="g__tile" data-wide="8"><h3>{{ L('ما طُلب كل شهر، وما حُصّل خطًا فوقه', 'Asked for each month, collected as a line over it') }}</h3><Posts :items="netOf" :line="{ name: 'x', values: net.map(({ before }) => before) }" :label="L('الطلبات', 'Orders')" v-bind="KD" :height="250" /></div>
    <div class="g__tile block block--violet" data-wide="4"><h3>{{ L('في مربع من لون', 'In a block of colour') }}</h3><p class="k__big">12.2<small>M KWD</small></p><Posts :items="net.slice(5)" :axis="false" hue="violet" :label="L('الطلبات', 'Orders')" v-bind="KD" :height="190" /></div>
    <div class="g__tile" data-wide="7"><h3>{{ L('كيف اجتمع إيراد السنة', 'How the revenue of the year came together') }}</h3><Climb :items="climbs" :before="sums" total="2451032.750" :label="L('الإيراد', 'Revenue')" v-bind="KD" :height="280" /></div>
    <div class="g__tile" data-wide="5"><h3>{{ L('صعود فيه خسارة وشهران بلا رقم', 'A climb with losses and two months unknown') }}</h3><Climb :items="signed.map((one, n) => (n === 3 || n === 6 ? { ...one, value: null } : one))" total="223700" hue="teal" :label="L('الربح', 'Profit')" v-bind="KD" :height="280" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('ما لنا وما علينا', 'What is ours and what is owed') }}</h3><Blocks :items="positionOf" :label="L('المركز', 'Position')" v-bind="KD" :height="300" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('من اشترى، عميل لكل نقطة', 'Who bought, a dot for each') }}</h3><DotField :items="buyers" :label="L('العملاء', 'Customers')" :height="300" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('المبيعات وما بقي منها', 'Sold and what was left of it') }}</h3><Twin :items="sellers" :names="[L('المبيعات', 'Sold'), L('الربح', 'Profit')]" :label="L('المندوبون', 'Sales people')" v-bind="KD" :height="170" /></div>
    <div class="g__tile" data-wide="5"><h3>{{ L('من أين جاء', 'Where it came from') }}</h3><div class="k__row"><Ring v-model:near="near" :parts="partsNow" :label="L('القنوات', 'Channels')" :size="220"><b>5</b><span>{{ L('قنوات', 'channels') }}</span></Ring><Legend v-model:near="near" class="k__grow" :items="parts" /></div></div>
    <div class="g__tile" data-wide="7"><h3>{{ L('كل مئة دينار', 'Every hundred dinars') }}</h3><Split v-model:near="near" :parts="partsNow" :label="L('القنوات', 'Channels')" :height="92" /><div class="k__gap"><Hundred v-model:near="near" :parts="parts" :across="25" :label="L('القنوات من مئة', 'Channels of a hundred')" /></div></div>
    <div class="g__tile" data-wide="8"><h3>{{ L('من صعد ومن هبط', 'Who went up and who fell') }}</h3><Ranks :items="placesOf" :periods="quarters" :label="L('الترتيب', 'The ranking')" :row="46" :end="230" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('مساحة كل بلد', 'Each country by its area') }}</h3><Hills :items="parts.slice(0, 4)" :label="L('البلاد', 'Countries')" :height="190" v-bind="KD" /><Legend :items="parts.slice(0, 4)" /></div>
    <div class="g__tile" data-wide="12"><h3>{{ L('أين يقف نقل المستودع', 'Where the move of the warehouse stands') }}</h3><Stations :items="way" :label="L('المحطات', 'The stations')" /></div>
    <div class="g__tile" data-wide="8"><h3>{{ L('ما يضغط في المركز', 'What presses in the center') }}</h3><Orbit :groups="quartersOf" :states="states" :label="L('الأمور', 'The matters')" :height="430"><Dial :value="72" :goal="80" hue="teal" :size="128" :thick="18" :label="L('الالتزام 72 من مئة', 'Kept: 72 of a hundred')"><b class="k__mid">72%</b></Dial></Orbit></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('المحطات في مكان ضيق', 'The stations in a narrow place') }}</h3><Stations :items="way" :label="L('المحطات', 'The stations')" /></div>
    <div class="g__tile" data-wide="8"><h3>{{ L('كم بلغت كل شركة من هدفها', 'How far each company is on its goals') }}</h3><Capsules :rows="shops" :columns="goals" :cells="cells" :label="L('الأهداف', 'The goals')" /></div>
    <div class="g__tile block block--azure" data-wide="4"><h3>{{ L('النقد في 30 يومًا', 'Cash in 30 days') }}</h3><Course :points="wayAhead" :label="L('النقد', 'Cash')" v-bind="KD" :height="240" /></div>
    <div class="g__tile block block--coral" data-wide="4"><h3>{{ L('المستحق بعمره', 'Owed by its age') }}</h3><Ages :items="agesOf" :label="L('الأعمار', 'Ages')" :height="230" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('وفيه رصيد لهم', 'With one in credit') }}</h3><Ages :items="agesBack" :label="L('الأعمار', 'Ages')" :height="230" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('كم من مئة', 'How far of a hundred') }}</h3><Reaches :items="[['a', L('الجودة', 'Quality'), 92], ['b', L('الالتزام بالمواعيد', 'On time'), 61], ['c', L('الرضا', 'Content'), 0], ['d', L('السرعة', 'Speed'), 100]].map(([key, name, value]) => ({ key, name, value }))" :height="150" /></div>
    <div class="g__tile block block--orchid" data-wide="8"><h3>{{ L('مئة عميل بما طلبوا', 'A hundred customers by what they asked for') }}</h3><Bubbles :items="manyOf" :label="L('العملاء', 'Customers')" v-bind="KD" :height="330" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('سبعة، أحدهم عملاق', 'Seven, one of them a giant') }}</h3><Bubbles :items="customers.map((one, n) => ({ ...one, value: n === 0 ? '9412300' : one.value, kind: 'rest' }))" :label="L('العملاء', 'Customers')" v-bind="KD" :height="330" /></div>
    <div class="g__tile on-signal" data-wide="4"><h3>{{ L('كم مرة بلغ الهدف', 'How often the goal was reached') }}</h3><Units percent="403.2" :label="'403%'" hue="lime" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('هامش مقدّر', 'A margin that is an estimate') }}</h3><Hundred value="88.3" open hue="violet" :across="25" label="88%" /><div class="k__gap"><Pair now="12.2" before="11.2" /></div></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('مئتا يوم', 'Two hundred days') }}</h3><Tiny :values="longDays.map(({ value }) => value)" :height="90" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('كلها صفر', 'All of them nought') }}</h3><Posts :items="noughts" :label="L('صفر', 'Nought')" v-bind="KD" :height="190" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('شهران بلا رقم', 'Two months without a figure') }}</h3><Posts :items="gap" hue="azure" :label="L('ناقص', 'Missing')" v-bind="KD" :height="190" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('ربح وخسارة', 'Profit and loss') }}</h3><Posts :items="signed" hue="teal" :label="L('ربح وخسارة', 'Profit and loss')" v-bind="KD" :height="190" /></div>
  </div>
</template>

<style scoped>
h3 { margin: 0 0 var(--space-4); font-size: var(--type-2); font-weight: var(--weight-name); }
.k__turn { min-height: 44px; margin-block-end: 12px; padding-inline: 20px; border: 0; border-radius: 22px; background: var(--control); color: var(--text); font: inherit; }
.k__row { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }
.k__grow { flex: 1 1 200px; }
.k__gap { margin-block-start: 20px; }
.k__big { margin: 0 0 12px; font-size: 44px; font-weight: var(--weight-figure); line-height: 1; direction: ltr; text-align: end; }
.k__big small { font-size: 18px; font-weight: var(--weight-word); opacity: 0.75; }
.k__mid { font-size: 26px; font-weight: var(--weight-figure); }
</style>

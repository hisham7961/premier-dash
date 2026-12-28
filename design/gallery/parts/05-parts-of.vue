<script setup>
import { ref } from 'vue';
import Bars from '../../../backend/resources/js/components/charts/Bars.vue';
import Bullet from '../../../backend/resources/js/components/charts/Bullet.vue';
import Dots from '../../../backend/resources/js/components/charts/Dots.vue';
import Funnel from '../../../backend/resources/js/components/charts/Funnel.vue';
import Gauge from '../../../backend/resources/js/components/charts/Gauge.vue';
import Radar from '../../../backend/resources/js/components/charts/Radar.vue';
import Range from '../../../backend/resources/js/components/charts/Range.vue';
import Treemap from '../../../backend/resources/js/components/charts/Treemap.vue';
import { L, customers, kinds, names } from '../figures.js';
const which = ref(0);
const other = [3, 0, 5, 1, 2, 6, 4].map((from, i) => ({ ...customers[from], value: customers[i].value, before: null }));
const mixed = customers.slice(0, 5).map((one, i) => ({ ...one, before: null, value: [82000, 41000, null, 0, -52000][i] }));
const measures = [['السرعة', 'Speed'], ['الجودة', 'Quality'], ['الالتزام بالمواعيد', 'On time'], ['رضا العملاء', 'Customers'], ['المبيعات', 'Sales'], ['التعاون', 'Together']].map(([ar, en], i) => ({ key: i, name: L(ar, en) }));
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="8"><Bars :items="which ? other : customers" ranked shares :title="L('سبعة عملاء جلبوا كل الإيراد', 'Seven customers brought all the revenue')" :period="L('2026', '2026')" currency="KWD" :decimals="3" records="/customers" /><button class="go" data-change @click="which = 1 - which">{{ L('غيّر الأرقام', 'Change the figures') }}</button></div>
    <div class="g__tile" data-wide="4"><Bars :items="kinds.slice(0, 5).map((one, i) => ({ key: one.key, name: one.name, value: 420 - i * 80, isUnsure: i === 3, isRest: i === 4 }))" whole shares :title="L('أجزاء من كل', 'Parts of a whole')" /></div>
    <div class="g__tile"><Bars :items="mixed" :title="L('ربح وخسارة ومجهول وصفر', 'Profit, loss, unknown and nought')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Bullet :items="[{ key: 1, name: names[1], value: 82000, plan: 90000, expected: 96000 }, { key: 2, name: names[2], value: 41000, plan: 90000, isShort: true }, { key: 3, name: names[3], value: 123000, plan: 100000 }, { key: 4, name: names[4], value: 230000, plan: 20000 }, { key: 5, name: names[5], value: null, plan: 20000 }, { key: 6, name: names[6], value: 2000, plan: null }]" :title="L('مقابل الخطة', 'Against the plan')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Gauge value="91.4" goal="95" :low="80" kind="percent" :title="L('الجودة', 'Quality')" /></div>
    <div class="g__tile" data-wide="3"><Gauge value="97.2" goal="95" :low="80" kind="percent" :title="L('الالتزام', 'On time')" /></div>
    <div class="g__tile" data-wide="3"><Gauge :value="null" goal="95" kind="percent" :title="L('بلا رقم', 'No figure')" /></div>
    <div class="g__tile" data-wide="3"><Gauge value="0" :high="400000" currency="KWD" :title="L('صفر', 'Nought')" /></div>
    <div class="g__tile" data-wide="4"><Dots :done="14" :all="21" :late="3" :late-name="L('متأخرة', 'late')" :name="L('المهام', 'Tasks')" :title="L('العمل هذا الأسبوع', 'Work this week')" /></div>
    <div class="g__tile" data-wide="4"><Dots :done="412" :all="438" :title="L('طلبات اليوم', 'Orders today')" /></div>
    <div class="g__tile" data-wide="4"><Dots :all="8" :title="L('غير معروف', 'Not known')" /></div>
    <div class="g__tile"><Funnel :steps="[{ key: 1, name: L('زيارات', 'Visits'), value: 41200 }, { key: 2, name: L('أضافوا إلى السلة', 'Put in the basket'), value: 6180 }, { key: 3, name: L('بدأوا الدفع', 'Began to pay'), value: null }, { key: 4, name: L('طلبوا', 'Ordered'), value: 1240 }]" :title="L('ثلاثة من كل مئة زائر يطلبون', 'Three of a hundred visitors order')" /></div>
    <div class="g__tile"><Treemap :items="[...customers, { key: 'n', name: 'Nil', value: null }, ...kinds.map((one, i) => ({ key: one.key, name: one.name, value: 30000 / (i + 1) }))]" :title="L('المبيعات بالعميل', 'Sales by customer')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Radar :measures="measures" :lines="[{ key: 'a', name: names[1], values: [80, 92, 61, 74, 55, 88] }, { key: 'b', name: names[5], values: [60, 70, 85, null, 70, 50] }]" kind="percent" :title="L('شكل فريقين', 'The shape of two teams')" /></div>
    <div class="g__tile"><Range :rows="[{ key: 'now', name: L('كما هو الآن', 'As now'), low: 210000, middle: 248000, high: 281000, isChosen: true, actual: 262000 }, { key: 'open', name: L('مع فرع جديد في السالمية', 'With a new branch in Salmiya'), low: 160000, middle: 259000, high: 342000 }, { key: 'x', name: L('غير معروف', 'Not known'), low: null, middle: null, high: null }]" :goals="[{ value: 200000, name: L('الحد الأدنى', 'Floor') }]" :title="L('ثلاث حالات', 'Three cases')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><Radar :measures="measures.slice(0, 2)" :lines="[{ key: 'a', name: names[1], values: [80, 92] }]" kind="percent" :title="L('مقياسان فقط', 'Two measures only')" /></div>
  </div>
</template>

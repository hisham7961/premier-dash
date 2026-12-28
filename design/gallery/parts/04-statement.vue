<script setup>
import { ref } from 'vue';
import Statement from '../../../backend/resources/js/components/charts/Statement.vue';
import Waterfall from '../../../backend/resources/js/components/charts/Waterfall.vue';
import { L, fall, fallThen, paper } from '../figures.js';
const which = ref(0); const opened = ref(['cost']);
const drift = fall.map((step) => (step.key === 'net' ? { ...step, value: '280000.000' } : step));
const hole = fall.map((step) => (step.key === 'pay' ? { ...step, value: null } : step));
const loss = [{ key: 'a', name: L('الإيراد', 'Revenue'), value: '120000.000', sign: 0 }, { key: 'b', name: L('التكاليف', 'Costs'), value: '185000.000', sign: -1 }, { key: 'c', name: L('الخسارة', 'Loss'), value: '-65000.000', sign: 0 }];
const zero = loss.map((step) => ({ ...step, value: '0.000' }));
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="12"><Waterfall :steps="which ? fallThen : fall" :title="L('من 1.7 مليون إيراد بقي 304 آلاف', 'Of 1.7 million revenue 304 thousand stayed')" :period="L('2026', '2026')" currency="KWD" :decimals="3" records="/pnl" /><button class="go" data-change @click="which = 1 - which">{{ L('غيّر الأرقام', 'Change the figures') }}</button></div>
    <div class="g__tile ink" data-wide="8"><Statement v-model:opened="opened" :rows="paper" :title="L('قائمة الأرباح والخسائر', 'Profit and loss')" :period="L('2026', '2026')" :against="L('عن 2025', 'On 2025')" :share-name="L('من الإيراد', 'Of revenue')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><Waterfall :steps="fall" :title="L('ضيق', 'Narrow')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Waterfall :steps="hole" :glass="false" :title="L('خطوة بلا رقم', 'A step with no figure')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Waterfall :steps="drift" :title="L('الخطوات لا تصل إلى المجموع', 'The steps do not come to the total')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Waterfall :steps="loss" :height="260" :title="L('خسارة', 'A loss')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Waterfall :steps="zero" :height="260" :title="L('كلها صفر', 'All nought')" currency="KWD" :decimals="3" /></div>
  </div>
</template>

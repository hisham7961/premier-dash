<script setup>
import { ref } from 'vue';
import Columns from '../../../backend/resources/js/components/charts/Columns.vue';
import { L, below, gap, huge, longDays, names, net, noughts, otherNet, planned, signed, single } from '../figures.js';
const sides = net.map((one, i) => ({ ...one, before: undefined, under: otherNet[i].value * 0.6 }));
const which = ref(0); const compare = ref(true);
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile ink" data-wide="8"><Columns :items="which ? otherNet : net" :title="L('أعلى شهر كان ديسمبر: 258 ألف دينار', 'December was the best month: 258 thousand dinars')" :period="L('2026', '2026')" currency="KWD" :decimals="3" records="/orders" :goals="[{ value: '200000', name: L('الهدف', 'Goal') }]" :axis="false" /><button class="go" data-change @click="which = 1 - which">{{ L('غيّر الأرقام', 'Change the figures') }}</button></div>
    <div class="g__tile" data-wide="4"><Columns v-model:compare="compare" :items="net.slice(6)" :title="L('مع السنة السابقة', 'With the year before')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Columns :items="planned" :title="L('مقابل الخطة', 'Against the plan')" :period="L('2026', '2026')" currency="KWD" :decimals="3" :at="10" /></div>
    <div class="g__tile"><Columns :items="signed" :title="L('ربح وخسارة', 'Profit and loss')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Columns :items="gap" :title="L('شهران بلا أرقام', 'Two months without figures')" currency="KWD" :decimals="3" :at="5" /></div>
    <div class="g__tile"><Columns :items="huge" :title="L('مبالغ كبيرة جدًا', 'Very large sums')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="12"><Columns :items="longDays" :title="L('مئتا يوم', 'Two hundred days')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="8"><Columns :items="sides" :name="L('دخل', 'In')" :under-name="L('خرج', 'Out')" :title="L('ما دخل وما خرج', 'What came in and went out')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><h3>{{ L('في بلاطة صغيرة', 'In a small tile') }}</h3><Columns quiet :items="net" :height="150" currency="KWD" :decimals="3" lit="m4" :label="L('المبيعات', 'Sales')" /><Columns quiet :items="sides" :height="150" hue="sky" currency="KWD" :decimals="3" :label="L('دخل وخرج', 'In and out')" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="single" :title="L('نقطة واحدة', 'One point')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="below" :title="L('كلها سالبة', 'All below nought')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="noughts" :title="L('كلها صفر', 'All nought')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="[]" :title="L('لا شيء بعد', 'Nothing yet')" currency="KWD" :words="L('تظهر الأعمدة مع أول فاتورة.', 'The columns appear with the first invoice.')" /></div>
    <div class="g__tile"><Columns :items="names.map((name, i) => ({ key: i, name, value: 40 - i * 5 }))" :title="L('أسماء طويلة', 'Long names')" :is-time="false" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="net" state="loading" :title="L('تحميل', 'Loading')" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="net" state="wrong" :again="() => {}" :title="L('خطأ', 'Wrong')" /></div>
  </div>
</template>

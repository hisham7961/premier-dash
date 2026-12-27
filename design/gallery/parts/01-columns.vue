<script setup>
import { ref } from 'vue';
import Columns from '../../../backend/resources/js/components/charts/Columns.vue';
import { L, below, gap, huge, longDays, names, net, noughts, otherNet, planned, signed, single } from '../figures.js';
const which = ref(0); const compare = ref(true);
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile ink" data-wide="8"><Columns :items="which ? otherNet : net" :title="L('أعلى شهر كان ديسمبر: 235 ألف دينار', 'December was the best month: 235 thousand dinars')" :period="L('2026', '2026')" currency="KWD" :decimals="3" records="/orders" :axis="false" /><button class="go" data-change @click="which = 1 - which">{{ L('غيّر الأرقام', 'Change the figures') }}</button></div>
    <div class="g__tile" data-wide="4"><Columns v-model:compare="compare" :items="net.slice(6)" :title="L('مع السنة السابقة', 'With the year before')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Columns :items="planned" :title="L('مقابل الخطة', 'Against the plan')" :period="L('2026', '2026')" currency="KWD" :decimals="3" :at="10" /></div>
    <div class="g__tile"><Columns :items="signed" :title="L('ربح وخسارة', 'Profit and loss')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Columns :items="gap" :title="L('شهران بلا أرقام', 'Two months without figures')" currency="KWD" :decimals="3" :at="5" /></div>
    <div class="g__tile"><Columns :items="huge" :title="L('مبالغ كبيرة جدًا', 'Very large sums')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="12"><Columns :items="longDays" :title="L('مئتا يوم', 'Two hundred days')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="single" :title="L('نقطة واحدة', 'One point')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="below" :title="L('كلها سالبة', 'All below nought')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="noughts" :title="L('كلها صفر', 'All nought')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="[]" :title="L('لا شيء بعد', 'Nothing yet')" currency="KWD" :words="L('تظهر الأعمدة مع أول فاتورة.', 'The columns appear with the first invoice.')" /></div>
    <div class="g__tile"><Columns :items="names.map((name, i) => ({ key: i, name, value: 40 - i * 5 }))" :title="L('أسماء طويلة', 'Long names')" :is-time="false" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="net" state="loading" :title="L('تحميل', 'Loading')" /></div>
    <div class="g__tile" data-wide="3"><Columns :items="net" state="wrong" :again="() => {}" :title="L('خطأ', 'Wrong')" /></div>
  </div>
</template>

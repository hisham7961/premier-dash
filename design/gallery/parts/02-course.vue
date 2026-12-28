<script setup>
import { ref } from 'vue';
import CashRiver from '../../../backend/resources/js/components/charts/CashRiver.vue';
import Course from '../../../backend/resources/js/components/charts/Course.vue';
import { L, below, cash, cashAhead, gap, longDays, net, noughts, otherNet, single, steps, three } from '../figures.js';
const which = ref(0); const compare = ref(true);
const one = (items, more = {}) => [{ key: 'v', name: L('صافي الربح', 'Net profit'), values: items.map(({ value }) => value), before: items[0].before ? items.map(({ before }) => before) : undefined, ...more }];
const ahead = net.slice(0, 5).map((step, i) => ({ ...step, key: `x${i}`, low: 238000 - i * 16000, middle: 252000 + i * 4000, high: 268000 + i * 22000 }));
const forecast = [...net.map((step) => step)];
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="12"><CashRiver :days="cash" :ahead="cashAhead" :title="L('قد ينزل النقد إلى 2.1 مليون بعد 13 أسبوعًا', 'Cash may fall to 2.1 million in 13 weeks')" :period="L('آخر 30 يومًا و13 أسبوعًا قادمة', 'The last 30 days and 13 weeks ahead')" currency="KWD" :decimals="3" records="/cash" /></div>
    <div class="g__tile ink"><Course :steps="steps" :lines="one(which ? otherNet : net)" area :title="L('صافي الربح', 'Net profit')" :period="L('2026', '2026')" currency="KWD" :decimals="3" :part-from="11" /><button class="go" data-change @click="which = 1 - which">{{ L('غيّر الأرقام', 'Change the figures') }}</button></div>
    <div class="g__tile"><Course v-model:compare="compare" :steps="steps" :lines="one(net)" :title="L('مع السنة السابقة', 'With the year before')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Course :steps="steps" :lines="three" shape="straight" :title="L('ثلاث شركات', 'Three companies')" currency="KWD" :decimals="3" :marks="[{ at: 3, number: 1, name: L('افتتاح الفرع', 'The branch opened') }]" /></div>
    <div class="g__tile"><Course :steps="forecast" :lines="one(net, { unsure: [9] })" :ahead="ahead" :flags="[2]" :flag-name="L('خارج المألوف', 'Out of the ordinary')" :title="L('التوقع لخمسة أشهر', 'Five months ahead')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Course :steps="steps" :lines="[three[0]]" shape="straight" :band="steps.map((_, i) => (i === 4 ? { low: null, high: null } : { low: 48000 + i * 2000, high: 70000 + i * 2600 }))" :band-name="L('المتوقع', 'Expected')" :goals="[{ value: 90000, name: L('الهدف', 'Goal') }]" :title="L('ضمن المتوقع', 'Within what was expected')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile"><Course :steps="gap" :lines="one(gap)" :title="L('شهران بلا أرقام', 'Two months without figures')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="12"><Course :steps="longDays" :lines="one(longDays)" area :title="L('مئتا يوم', 'Two hundred days')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><Course :steps="single" :lines="one(single)" :title="L('نقطة واحدة', 'One point')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><Course :steps="below" :lines="one(below)" area :title="L('كلها سالبة', 'All below nought')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><Course :steps="noughts" :lines="one(noughts)" :title="L('كلها صفر', 'All nought')" currency="KWD" :decimals="3" /></div>
  </div>
</template>

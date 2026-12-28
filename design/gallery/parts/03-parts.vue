<script setup>
import { ref } from 'vue';
import SmallMultiples from '../../../backend/resources/js/components/charts/SmallMultiples.vue';
import Spark from '../../../backend/resources/js/components/charts/Spark.vue';
import Stacks from '../../../backend/resources/js/components/charts/Stacks.vue';
import { L, gap, kinds, net, single, steps } from '../figures.js';
const which = ref(0);
const other = kinds.map((one, i) => ({ ...one, values: [...one.values].reverse(), unsure: i === 1 ? [11] : [] }));
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="8"><Stacks :steps="steps.map((step, i) => (i === 11 ? { ...step, kind: 'part' } : step))" :parts="which ? other : kinds" add :title="L('المبيعات بالفئة', 'Sales by category')" :period="L('2026', '2026')" currency="KWD" :decimals="3" :height="300" /><button class="go" data-change @click="which = 1 - which">{{ L('غيّر الأرقام', 'Change the figures') }}</button></div>
    <div class="g__tile" data-wide="4"><Stacks :steps="steps.slice(0, 4)" :parts="kinds.slice(0, 3).map((one, i) => ({ key: one.key, name: one.name, values: [31.2 + i, 28 - i * 2, i === 1 ? null : 36.5, 30], unsure: i ? [3] : [] }))" kind="percent" :title="L('الهامش بالفئة', 'Margin by category')" :height="300" /></div>
    <div class="g__tile" data-wide="8"><SmallMultiples :steps="steps" :items="kinds.map((one) => ({ key: one.key, name: one.name, values: one.values, to: '/x' }))" :title="L('كل فئة وحدها، على مقياس واحد', 'Each category by itself, on one scale')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><p>{{ L('في سطر', 'In a line') }} <Spark :values="net.map((one) => one.value)" /> <Spark :values="gap.map((one) => one.value)" colour="var(--in)" /> <Spark :values="single.map((one) => one.value)" /> <Spark :values="[]" /> <Spark :values="[3, 3, 3]" /></p></div>
  </div>
</template>

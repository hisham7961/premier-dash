<script setup>
import Flow from '../../../backend/resources/js/components/charts/Flow.vue';
import HeatCalendar from '../../../backend/resources/js/components/charts/HeatCalendar.vue';
import HeatGrid from '../../../backend/resources/js/components/charts/HeatGrid.vue';
import Network from '../../../backend/resources/js/components/charts/Network.vue';
import Points from '../../../backend/resources/js/components/charts/Points.vue';
import Timeline from '../../../backend/resources/js/components/charts/Timeline.vue';
import { L, dice, hands, money, names } from '../figures.js';
const roll = dice(12);
const days = Array.from({ length: 200 }, (_, i) => { const date = new Date(Date.UTC(2026, 5, 10 + i)); const week = date.getUTCDay(); return { date: date.toISOString().slice(0, 10), value: i > 60 && i < 64 ? null : week === 5 ? 0 : 2000 + roll() * 3000 + (week === 4 ? 5000 : 0) }; });
const hours = Array.from({ length: 12 }, (_, i) => ({ key: i, name: `${10 + i}:00` }));
const grid = names.slice(0, 5).map((_, r) => hours.map((__, c) => (r === 3 && c < 3 ? null : r === 4 && c === 5 ? -140 : Math.round(40 + 900 * roll() * Math.exp(-((c - 7) ** 2) / 14)))));
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="12"><Flow v-bind="money" :title="L('من كل مئة دينار إيراد يبقى 17', 'Of every hundred dinars 17 stay')" :period="L('2026', '2026')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="8"><Flow v-bind="hands" at="store" :height="300" :title="L('من يسلّم لمن هذا الأسبوع', 'Work handed over this week')" /></div>
    <div class="g__tile" data-wide="4"><Points :items="names.map((name, i) => ({ key: i, name, across: 40 + i * 31 % 97, up: i === 5 ? null : 12 + i * 17 % 29, group: i % 3 }))" :groups="[0, 1, 2].map((key) => ({ key, name: names[key + 3] }))" :across="{ name: L('الطلبات', 'Orders'), line: 90, lineName: L('الوسط', 'Middle') }" :up="{ name: L('الهامش', 'Margin'), kind: 'percent', line: 20, lineName: L('الهدف', 'Goal') }" :height="300" :title="L('الطلبات والهامش', 'Orders and margin')" /></div>
    <div class="g__tile" data-wide="12"><Network v-bind="hands" :least="200" :title="L('الشبكة', 'The network')" /></div>
    <div class="g__tile" data-wide="8"><HeatCalendar :days="days" :title="L('الخميس أقوى أيام الأسبوع', 'Thursday is the strongest day')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="4"><HeatCalendar :days="days.slice(0, 40)" :title="L('أربعون يومًا', 'Forty days')" currency="KWD" :decimals="3" /></div>
    <div class="g__tile" data-wide="8"><HeatGrid :rows="names.slice(0, 5).map((name, key) => ({ key, name }))" :columns="hours" :values="grid" is-time :title="L('الفروع بالساعات', 'Branches by hours')" /></div>
    <div class="g__tile" data-wide="8"><HeatGrid :rows="names.slice(0, 5).map((name, key) => ({ key, name }))" :columns="hours" :values="grid" dots hue="orchid" is-time :title="L('متى يشترون', 'When they buy')" /></div>
    <div class="g__tile" data-wide="4"><HeatGrid :rows="names.slice(3, 7).map((name, key) => ({ key, name }))" :columns="names.slice(3, 7).map((name, key) => ({ key, name }))" :values="grid.slice(0, 4).map((row) => row.slice(5, 9))" :title="L('من مع من', 'Who with whom')" /></div>
    <div class="g__tile" data-wide="12"><Timeline :items="[{ key: 1, name: L('افتتاح فرع السالمية', 'Open the Salmiya branch'), start: '2026-09-01', end: '2027-02-15', done: 0.45, state: 'late', to: '/x' }, { key: 2, name: L('نقل المستودع', 'Move the warehouse'), start: '2026-11-10', end: '2027-01-20', done: 0.8 }, { key: 3, name: L('توقيع العقد', 'Sign the contract'), start: '2026-10-12', done: 1 }, { key: 4, name: names[0], start: '2027-01-10', end: '2027-04-30', done: 0 }, { key: 5, name: L('بلا تاريخ', 'No date yet') }]" today="2026-12-27" :title="L('المشاريع', 'Projects')" /></div>
  </div>
</template>

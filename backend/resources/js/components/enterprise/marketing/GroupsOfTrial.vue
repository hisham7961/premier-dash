<script setup>
/* The groups of one experiment, each with how many of a hundred did it as a bar on one scale, and the people it was counted of. */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
/** A rate of a hundred people is told as the server measured it, to the hundredth. */
const PLACES = 2;
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const rows = computed(() => props.one.groups.map((group) => ({ ...group, rate: props.one.measured?.[group.key === 'shown' ? 'rate_shown' : 'rate_left_out'] ?? null })));
const most = computed(() => Math.max(...rows.value.map(({ rate }) => Number(rate ?? 0))) || 1);
const whole = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });
</script>

<template>
  <ul class="groups">
    <li v-for="row in rows" :key="row.key">
      <span class="groups__name"><bdi>{{ row.name }}</bdi></span>
      <b><FigureText v-if="row.rate !== null" :value="row.rate" kind="number" :decimals="PLACES" /><template v-else>{{ word('notCompared') }}</template></b>
      <span v-if="row.rate !== null" class="groups__bar" aria-hidden="true"><Stretch :look="row.key === 'shown' ? 'full' : 'rest'" hue="teal" :round="8" :style="{ inlineSize: `${(Number(row.rate) / most) * 100}%` }" /></span>
      <small>{{ word('didOf', { results: whole(row.results), people: whole(row.people) }) }}</small>
    </li>
  </ul>
</template>

<style scoped>
.groups { display: grid; gap: var(--space-4); margin: auto 0 0; padding: var(--space-3) 0 0; list-style: none; }
.groups li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-3); }
.groups__name { font-size: var(--type-1); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.groups b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.groups__bar { grid-column: 1 / -1; block-size: 16px; }
.groups__bar > * { block-size: 100%; }
.groups small { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-2); }
</style>

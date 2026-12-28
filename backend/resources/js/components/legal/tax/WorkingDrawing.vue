<script setup>
/*
 * What a tax was made of, as the way to its last total: the totals it adds and takes off, or the lines where there is one total
 * alone. One line taken at one rate is drawn as what it is: so many of every hundred. Too many steps to be read have no drawing, and
 * the lines beneath show their sizes.
 */
import { computed } from 'vue';
import Hundred from '../../marks/Hundred.vue';
import FigureText from '../../ui/FigureText.vue';
import Waterfall from '../../charts/Waterfall.vue';
import { isolateFigures } from '../../figureText.js';
import { wayOf } from '../../../lib/taxWorking.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ working: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`legal.taxWork.working.${key}`);
const way = computed(() => wayOf(props.working, locale.value));
</script>

<template>
  <Waterfall v-if="way.steps.length > 0" :steps="way.steps" :label="word('lead')" :currency="way.currency" :decimals="way.decimals" :height="240" />
  <div v-else-if="way.only" class="one">
    <Hundred :value="way.only.percent" :across="25" hue="sky" open :label="word('rate')" />
    <p><b class="num">{{ way.only.rate }}</b> <span>{{ isolateFigures(way.only.name) }}</span> <FigureText :metric="way.only.base" /></p>
  </div>
</template>

<style scoped>
.one { display: grid; gap: var(--space-4); }
.one p { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-2); color: var(--text-2); }
.one b { font-size: var(--type-4); font-weight: var(--weight-lead); color: var(--text); }
</style>

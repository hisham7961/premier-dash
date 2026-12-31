<script setup>
/* What each kind of work took this month, and how the reading went. What is still at nought is named together in one line. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FactGrid from '../../legal/FactGrid.vue';
import WorkTook from './WorkTook.vue';
import { formatNumber } from '../../../lib/format.js';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer of the page. */
    now: { type: Object, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.spend.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const told = computed(() => Object.entries(props.now.told).filter(([, value]) => value > 0).map(([key, value]) => ({ key, label: word(`told.${key}`), value: count(value) })));
const noughts = computed(() => inOneLine(Object.entries(props.now.told).filter(([, value]) => value === 0).map(([key]) => amidLine(word(`told.${key}`))), locale.value));
</script>

<template>
  <CenterRegion :title="word('work.title')">
    <WorkTook v-if="now.by_module.length > 0" :works="now.by_module" />
    <p v-else class="none">{{ word('work.none') }}</p>
    <div v-if="told.length > 0" class="told"><h3>{{ word('told.title') }}</h3><FactGrid :facts="told" /></div>
    <p v-if="noughts" class="noughts">{{ word('told.noughts', { list: noughts }) }}</p>
  </CenterRegion>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.noughts { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.told { margin-block-start: var(--space-5); }
.told h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
</style>

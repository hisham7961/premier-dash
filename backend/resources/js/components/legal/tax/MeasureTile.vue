<script setup>
/* One measure of a tax as a piece of its own: its figure large, the other side of it beneath, and what it counts and why a side is missing on one line that opens. */
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Tile from '../../layout/Tile.vue';
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { isAvailable } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ name, about, reasons, recorded, restated, modelled, difference }` */
    row: { type: Object, required: true },
    hue: { type: String, default: null },
    grips: { type: Object, default: null },
    /** There is room for the sentences, and none of them waits for a press. */
    full: Boolean,
});

const { t } = useI18n();
const word = (key, params) => t(`legal.taxWork.compare.${key}`, params);
/** What the rules come to leads where there is one, for it is what the authority will ask. */
const large = computed(() => (isAvailable(props.row.modelled) ? 'modelled' : 'recorded'));
</script>

<template>
  <Tile :title="row.name" :hue="hue ?? undefined" :grips="grips ?? undefined">
    <p class="large" :class="{ 'large--open': !isAvailable(row[large]) }"><FigureText :metric="row[large]" /></p>
    <dl v-if="row.modelled" class="lines">
      <div v-if="large === 'modelled'"><dt>{{ word('recorded') }}</dt><dd><FigureText :metric="row.recorded" /></dd></div>
      <div v-else><dt>{{ word('modelled') }}</dt><dd><FigureText :metric="row.modelled" /></dd></div>
      <div v-if="row.restated"><dt>{{ word('restated', { currency: row.restated.currency }) }}</dt><dd><FigureText :metric="row.restated" /></dd></div>
      <div v-if="isAvailable(row.difference)"><dt>{{ word('difference') }}</dt><dd><FigureText :metric="row.difference" signed /></dd></div>
    </dl>
    <slot />
    <div v-if="full" class="told"><p v-for="line in [...row.reasons, row.about]" :key="line">{{ isolateFigures(line) }}</p></div>
    <NoteLine v-else :notes="[...row.reasons, row.about]" />
  </Tile>
</template>

<style scoped>
.large { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.large--open { font-size: var(--type-3); font-weight: var(--weight-name); }
.lines { display: grid; gap: var(--space-1); margin: var(--space-2) 0 var(--space-3); font-size: var(--type-1); }
.lines > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); }
.lines dd { margin: 0; font-weight: var(--weight-name); }
.told { display: grid; gap: var(--space-2); margin-block-start: auto; font-size: var(--type-1); line-height: var(--leading-body); }
.told p { margin: 0; }
</style>

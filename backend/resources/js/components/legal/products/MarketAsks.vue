<script setup>
/*
 * What the approved rules of one market ask of this product, as the way it has to go: a stretch for each thing asked, what is missing first.
 *
 * Teal is met, coral is missing or ran out, hatched coral is not on file or not known, hatched orchid is for a person to decide. Up to
 * three missing things stand under it, each with somebody to see to it; more than that take a piece of their own under the lead
 * (`FileStanding`). What is met is folded, and what a person decides stands beside.
 */
import { computed, ref } from 'vue';
import FoldedPart from '../FoldedPart.vue';
import MarketAskRows from './MarketAskRows.vue';
import NothingYet from '../NothingYet.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { FEW, missingOf, theAsks } from './marketAsks.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** From `useFileActs()`. */
    acts: { type: Object, required: true },
    /** The form being fetched, by name. */
    opening: { type: String, default: null },
});
const { t, tn, locale } = useI18n();

const near = ref(null);
const asks = computed(() => props.file.requirements);
const rows = computed(() => theAsks(props.file, { t, locale: locale.value }));
const missing = computed(() => missingOf(rows.value));
const settled = computed(() => rows.value.filter(({ part }) => part === 'settled'));
/** Each state once, in the order the stretches stand, with how many there are of it. */
const states = computed(() => [...Map.groupBy(rows.value, ({ code }) => code).values()].map((held) => ({ ...held[0], many: formatNumber(held.length, { locale: locale.value }) })));
/** The answer over the drawing has counted them already where the file waits for nothing else. */
const says = computed(() => {
    if (props.file.supports_selling === 'not_yet') return null;

    return asks.value.outstanding > 0 ? tn('legal.products.file.asksNote', asks.value.outstanding) : t('legal.products.file.asksDone');
});
</script>

<template>
  <NothingYet v-if="!asks.researched" :text="t('legal.products.file.asksUnknown')" />
  <div v-else class="asked">
    <h3 class="asked__name">{{ t('legal.products.file.asks') }} <span v-if="says">{{ isolateFigures(says) }}</span></h3>
    <div v-if="rows.length > 0" class="asked__way" aria-hidden="true">
      <span v-for="row in rows" :key="row.key" :class="{ 'is-quiet': near !== null && near !== row.key }" @pointerenter="near = row.key" @pointerleave="near = null">
        <Stretch :look="row.look" :hue="row.hue" :round="12" />
      </span>
    </div>
    <ul v-if="rows.length > 0" class="asked__key">
      <li v-for="one in states" :key="one.code">
        <span class="asked__mark" aria-hidden="true"><Stretch :look="one.look" :hue="one.hue" :round="4" /></span>{{ one.state }} <b class="num">{{ one.many }}</b>
      </li>
    </ul>
    <MarketAskRows v-if="missing.length > 0 && missing.length <= FEW" v-model:near="near" :rows="missing" :acts="acts" :opening="opening" />
    <FoldedPart v-if="settled.length > 0" :label="t('legal.products.file.states.met')" :says="formatList(settled.map(({ name }) => name), locale)"><MarketAskRows :rows="settled" :acts="acts" /></FoldedPart>
  </div>
</template>

<style scoped>
.asked { container-type: inline-size; display: grid; gap: var(--space-4); }
.asked__name { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.asked__name span { font-weight: var(--weight-text); color: var(--text-2); }
.asked__way { display: flex; gap: var(--space-1); block-size: var(--space-8); }
.asked__way > span { flex: 1 1 0; min-inline-size: 0; transition: opacity var(--time-quick); }
.asked__way > .is-quiet { opacity: 0.4; }
.asked__way :deep(svg) { inline-size: 100%; block-size: 100%; }
.asked__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.asked__key li { display: flex; align-items: center; gap: var(--space-2); }
.asked__key b { font-weight: var(--weight-name); color: var(--text); }
.asked__mark { inline-size: var(--space-4); block-size: var(--space-3); }
.asked__mark :deep(svg) { inline-size: 100%; block-size: 100%; }
.asked :deep(.fold--part) { background: var(--control); }
@container (min-width: 560px) { .asked__way { block-size: calc(var(--space-8) * 1.75); } }
</style>

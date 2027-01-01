<script setup>
/*
 * What is said of prices, store by store: a dot for each least price, and along one line how far a price may differ there, each rule at its
 * share. One that waits for a second person is a ring at the end of a broken line. A store is pressed to read its rules alone.
 */
import { computed } from 'vue';
import { formatPercent } from '../../../lib/money.js';
import { reachOf } from '../../../lib/enterprise/priceRules.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ /** From `byStore()`. */ lanes: { type: Array, required: true } });
const chosen = defineModel({ type: String, default: null });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.commerce.${key}`, values);
/** So many stand as dots; beyond them the figure alone says it. */
const MOST = 12;
const reach = computed(() => reachOf(props.lanes));
const isAnyDiffers = computed(() => props.lanes.some(({ differs }) => differs.length > 0));
const percent = (value) => formatPercent(value, { locale: locale.value, decimals: Number.isInteger(value) ? 0 : 1 });
/** How far it goes by what holds, or by what is only asked for. */
const most = (lane, isAsked) => Math.max(0, ...lane.differs.filter((one) => one.isAsked === isAsked).map((one) => one.percent));
const nameOf = (lane) => lane.name ?? word('everyStore');
const says = (lane) => [lane.floors + lane.asked > 0 ? tn('enterprise.commerce.leasts', lane.floors + lane.asked) : null, lane.differs.length > 0 ? word('mayDiffer', { percent: lane.differs.map((one) => percent(one.percent)).join(locale.value === 'ar' ? '، ' : ', ') }) : null].filter(Boolean).join('. ');
</script>

<template>
  <div class="stores" :class="{ 'stores--plain': !isAnyDiffers }">
    <div class="stores__head" aria-hidden="true"><span /><span>{{ word('leastPrices') }}</span><span v-if="isAnyDiffers" class="stores__axis"><b>{{ word('mayDifferBy') }}</b><i>{{ percent(reach) }}</i></span></div>
    <button v-for="lane in lanes" :key="lane.key" type="button" :aria-pressed="chosen === lane.key" :class="{ 'is-back': chosen !== null && chosen !== lane.key }" @click="chosen = chosen === lane.key ? null : lane.key">
      <span class="stores__name"><bdi>{{ nameOf(lane) }}</bdi></span>
      <span class="stores__dots" aria-hidden="true"><i v-for="n in Math.min(lane.floors, MOST)" :key="n" /><i v-for="n in Math.min(lane.asked, Math.max(0, MOST - lane.floors))" :key="`a${n}`" class="is-asked" /><b v-if="lane.floors + lane.asked > MOST">{{ lane.floors + lane.asked }}</b></span>
      <span v-if="lane.differs.length > 0" class="stores__line" aria-hidden="true">
        <i v-if="most(lane, true) > most(lane, false)" class="stores__reach is-asked" :style="{ inlineSize: `${(most(lane, true) / reach) * 100}%` }" /><i class="stores__reach" :style="{ inlineSize: `${(most(lane, false) / reach) * 100}%` }" />
        <span v-for="one in lane.differs" :key="one.id" class="stores__mark" :class="{ 'is-asked': one.isAsked }" :style="{ insetInlineStart: `${(one.percent / reach) * 100}%` }"><b>{{ percent(one.percent) }}</b></span>
      </span>
      <span class="sr-only">{{ says(lane) }}</span>
    </button>
  </div>
</template>

<style scoped>
.stores { display: grid; grid-template-columns: minmax(96px, auto) auto minmax(0, 1fr); align-content: end; flex: 1 1 auto; gap: var(--space-1) var(--space-5); margin-block-start: var(--space-4); }
.stores--plain { grid-template-columns: minmax(96px, auto) minmax(0, 1fr); }
.stores > * { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.stores__head { padding-inline: var(--space-3); font-size: var(--type-0); color: var(--text-2); }
.stores__head b { font-weight: var(--weight-text); }
.stores__axis { display: flex; justify-content: space-between; gap: var(--space-3); margin-inline-end: var(--space-5); }
.stores__axis i { font-style: normal; }
.stores button { min-block-size: 48px; margin: 0; padding: 0 var(--space-3); border: 0; border-radius: var(--corner-small); background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; transition: background var(--time-quick), opacity var(--time-quick); }
.stores button:hover { background: var(--up); }
.stores button[aria-pressed='true'] { background: var(--up); }
.stores .is-back > :not(.stores__name) { opacity: 0.45; }
.stores__name { font-size: var(--type-1); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.stores__dots { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); max-inline-size: 112px; }
.stores__dots i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.stores__dots i.is-asked { background: none; box-shadow: inset 0 0 0 2px var(--teal-hue); }
.stores__dots b { font-size: var(--type-1); font-weight: var(--weight-figure); }
.stores__line { position: relative; block-size: 48px; margin-inline-end: var(--space-5); }
.stores__line::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 32px; block-size: 2px; background: var(--rest-lit); }
.stores__reach { position: absolute; inset-inline-start: 0; inset-block-start: 31px; block-size: 4px; border-radius: var(--corner-pill); background: var(--violet-hue); }
.stores__reach.is-asked { background: repeating-linear-gradient(90deg, var(--violet-hue) 0 4px, transparent 4px 8px); }
.stores__mark { position: absolute; inset-block-start: 25px; inline-size: 16px; block-size: 16px; margin-inline-start: calc(var(--space-2) * -1); border-radius: var(--corner-pill); background: var(--violet-hue); box-shadow: 0 0 0 3px var(--fill-b); }
.stores__mark.is-asked { background: var(--fill-b); box-shadow: inset 0 0 0 3px var(--violet-hue); }
.stores__mark b { position: absolute; inset-block-end: calc(100% + var(--space-1)); inset-inline-start: 50%; inline-size: max-content; font-size: var(--type-0); font-weight: var(--weight-figure); translate: -50% 0; }
.stores__mark b:dir(rtl) { translate: 50% 0; }
@media (max-width: 640px) {
  .stores, .stores--plain { grid-template-columns: minmax(0, 1fr) auto; }
  /* The dots stand at the end of their row and have their name right over them; what the lines measure is said before it. */
  .stores__head .stores__axis { grid-column: 1 / -1; grid-row: 1; }
  .stores__head > span:nth-child(2) { text-align: end; }
  .stores button { padding-block: var(--space-2); }
  .stores__dots { justify-content: flex-end; }
  .stores__line { grid-column: 1 / -1; block-size: 44px; }
  .stores .stores__head, .stores button { padding-inline: 0; }
}
</style>

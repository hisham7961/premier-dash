<script setup>
/*
 * Since when each incident is open and until when it was found: a lane for each guardian, and in it a strand for each of its incidents along the days
 * to today. The graver it is the heavier its strand; what was not found again goes on in dots. A lane leads to those of its guardian, and the row that
 * is pointed at lights its strand. The days and names themselves are in the rows under it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { lanesOf } from '../../../lib/strategy/incidents.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    incidents: { type: Array, required: true },
    /** The one a row is pointed at, by its number. */
    near: { type: Number, default: null },
    /** Where the lane of a guardian leads. */
    laneTo: { type: Function, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incidents.${key}`, values);
const time = computed(() => lanesOf(props.incidents, today()));
const lanes = computed(() => time.value.lanes.map((one) => ({ ...one, name: sentenceOf(one.name, locale.value), count: formatNumber(one.strands.length, { locale: locale.value }) })));
const kinds = computed(() => [...new Set(props.incidents.map(({ severity }) => severity))]);
const isDotted = computed(() => lanes.value.some(({ strands }) => strands.some(({ to, isOpen }) => isOpen && to < 100)));
const place = (from, to) => ({ insetInlineStart: `${from}%`, inlineSize: `max(6px, ${to - from}%)` });
</script>

<template>
  <div class="days">
    <div class="days__scale" aria-hidden="true"><div dir="ltr"><bdi>{{ formatDate(time.since, locale) }}</bdi><b>{{ word('today') }}</b></div></div>
    <ul>
      <li v-for="lane in lanes" :key="lane.guardian" class="lane">
        <span class="lane__name"><OpenableName :to="laneTo(lane.guardian)">{{ lane.name }}</OpenableName><b><span aria-hidden="true">{{ lane.count }}</span><span class="sr-only">{{ tn('strategy.guard.incidents.count', lane.strands.length) }}</span></b></span>
        <span class="lane__strands" dir="ltr" aria-hidden="true">
          <span v-for="one in lane.strands" :key="one.id" class="strand" :class="[`is-${one.severity}`, { 'is-near': one.id === near, 'is-back': near !== null && one.id !== near }]">
            <i :style="place(one.from, one.to)" /><i v-if="one.isOpen && one.to < 100" class="strand__on" :style="{ insetInlineStart: `${one.to}%` }" />
          </span>
        </span>
      </li>
    </ul>
    <p class="days__how"><span v-for="severity in kinds" :key="severity" class="days__key" :class="`is-${severity}`"><i aria-hidden="true" />{{ t(`strategy.parts.severity.${severity}`) }}</span><span>{{ word(isDotted ? 'strandDotted' : 'strand') }}</span></p>
  </div>
</template>

<style scoped>
.days { --names: 11.5rem; container-type: inline-size; display: grid; gap: var(--space-3); }
.days ul, .days p { margin: 0; padding: 0; list-style: none; }
.days__scale { padding-inline-start: calc(var(--names) + var(--space-4)); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.days__scale > div { display: flex; align-items: center; justify-content: space-between; }
.days__scale b { padding: 0 var(--space-2); border-radius: var(--corner-pill); background: var(--text); color: var(--tile); font-weight: var(--weight-name); }
.lane { display: grid; grid-template-columns: var(--names) minmax(0, 1fr); align-items: center; gap: var(--space-4); padding-block: var(--space-2); border-block-start: 1px solid var(--line); }
.lane__name { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-2); font-size: var(--type-2); line-height: var(--leading-head); }
.lane__name b { font-size: var(--type-4); font-weight: var(--weight-figure); }
.lane__strands { display: grid; gap: var(--space-1); min-height: 28px; align-content: center; border-inline-end: 2px solid var(--text); }
.strand { position: relative; display: block; block-size: 6px; transition: opacity var(--time-quick); }
.strand i, .days__key i { background: var(--hue); border-radius: var(--corner-pill); }
.strand i { position: absolute; inset-block: 1px; }
.strand .strand__on { inset-block: 2px auto; inset-inline-end: 0; border-block-start: 2px dotted var(--hue); border-radius: 0; background: none; }
.is-critical { --hue: var(--coral-hue); }
.is-high { --hue: var(--amber-hue); }
.is-medium { --hue: var(--sky-hue); }
.is-low { --hue: var(--text-3); }
.strand.is-critical { block-size: 12px; }
.strand.is-critical .strand__on { inset-block-start: 5px; }
.strand.is-near i:first-child { outline: 2px solid var(--text); }
.strand.is-back { opacity: .35; }
.days__how { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.days__key { display: inline-flex; align-items: center; gap: var(--space-2); }
.days__key i { inline-size: 18px; block-size: 4px; }
.days__key.is-critical i { block-size: 8px; }
@media (max-width: 640px) {
    .days { --names: 7.5rem; }
    .lane, .days__scale { column-gap: var(--space-3); }
}
</style>

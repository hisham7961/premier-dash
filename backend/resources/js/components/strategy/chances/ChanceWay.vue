<script setup>
/*
 * Where every opportunity is on its way from the first sign to what was learned: a station for each stage that holds one, on one thread. What
 * was only found is a field of dots, for there are many and nobody has touched them; from there on each has its name, its place in the order,
 * and what comes next. A stage with nothing in it is named under the thread, so that it is not read as something that failed to load.
 *
 *     <ChanceWay :stages="[{ stage, total, rows }]" :vacant="names of the empty ones" />
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import OpenableName from '../../OpenableName.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { JOURNEY, labelOf, priorityOf } from '../../../lib/strategy/chances.js';
import { pointsOf, sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    stages: { type: Array, required: true },
    vacant: { type: String, default: null },
    /** The one that is told in full beside it, by its number: here it is its name. */
    told: { type: Number, default: null },
});
/** So many of one stage have their name on the thread. The rest are a list away. */
const NAMED = 2;
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const nextOf = (one) => formatFacts([
    // Of what was only just found, that nobody has it goes without saying.
    one.owner ? word('of', { name: asWritten(one.owner.name) }) : word('nobody'),
    one.next_step ? word(one.next_step_on ? 'nextOn' : 'next', { step: asWritten(one.next_step), day: one.next_step_on ? formatDate(one.next_step_on, locale.value) : null }) : null,
].filter(Boolean), locale.value);
const stations = computed(() => props.stages.filter(({ stage, total }) => total > 0 && JOURNEY.includes(stage.value)).map(({ stage, total, rows }) => ({
    key: stage.value, name: labelOf(stage, locale.value), total, isField: stage.value === 'discover', waits: stage.value === 'awaiting_approval',
    rows: stage.value === 'discover' ? [] : rows.slice(0, NAMED).map((one) => ({
        id: one.id, name: inLocale(one, 'title', locale.value), to: `/strategy/pipeline/${one.id}`, isTold: one.id === props.told, value: pointsOf(one.score.value, locale.value), known: shareOf(one.score.coverage, locale.value), priority: priorityOf(one.score, { t, locale: locale.value }), blockers: sentencesOf(one.blockers, locale.value), next: nextOf(one),
        about: formatFacts([labelOf(one.type, locale.value), one.country ? countryName(one.country, locale.value) : null, one.reopened ? word('reopened') : null].filter(Boolean), locale.value),
    })),
})));
/** A dot is worth as much in every field of the way. */
const most = computed(() => Math.max(0, ...stations.value.filter(({ isField }) => isField).map(({ total }) => total)));
</script>

<template>
  <div class="way">
    <ol :style="{ '--others': stations.filter(({ isField }) => !isField).length }">
      <li v-for="station in stations" :key="station.key" class="station" :class="{ 'station--field': station.isField, 'station--waits': station.waits }">
        <p class="station__name"><i aria-hidden="true" /><router-link :to="{ query: { ...$route.query, view: 'list', stage: station.key } }">{{ station.name }}<span v-if="!station.isField && station.total > 1" class="station__count">{{ ' ' }}{{ count(station.total) }}</span></router-link></p>
        <template v-if="station.isField">
          <p class="station__total">{{ count(station.total) }}</p>
          <DotCount :count="station.total" :lines="7" :beside="most" hue="teal" />
        </template>
        <div v-for="one in station.rows" :key="one.id" class="chance">
          <p class="chance__name"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName></p>
          <template v-if="!one.isTold">
            <p>{{ one.about }}</p>
            <p class="chance__priority"><span aria-hidden="true"><b v-if="one.value !== null">{{ one.value }}</b>{{ isolateFigures(word('known', { share: one.known })) }}</span><span class="sr-only">{{ isolateFigures(one.priority) }}</span></p>
            <p v-for="line in one.blockers" :key="line" class="chance__blocker">{{ isolateFigures(word('inTheWay', { what: line })) }}</p>
            <p v-if="one.next">{{ isolateFigures(one.next) }}</p>
          </template>
        </div>
        <router-link v-if="station.total > station.rows.length && !station.isField" class="station__all" :to="{ query: { ...$route.query, view: 'list', stage: station.key } }">{{ word('allOf', { n: count(station.total) }) }}</router-link>
      </li>
    </ol>
    <p v-if="vacant" class="way__vacant">{{ word('vacant', { stages: vacant }) }}</p>
  </div>
</template>

<style scoped>
.way { --bead: 20px; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.way p { margin: 0; }
.way ol { display: grid; grid-template-columns: minmax(0, 1.4fr) repeat(var(--others), minmax(0, 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.way ol:not(:has(.station--field)) { grid-template-columns: repeat(var(--others), minmax(0, 1fr)); }
.station { position: relative; display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.station::before { content: ''; position: absolute; inset-block-start: calc(var(--bead) / 2 - 1px); inset-inline: 0 calc(-1 * var(--space-4)); block-size: 2px; background: linear-gradient(to right, var(--teal-deep), var(--violet-deep)); }
.station:last-child::before { display: none; }
.station__name { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-head); }
.station__name i { position: relative; box-sizing: border-box; inline-size: var(--bead); block-size: var(--bead); border-radius: var(--corner-pill); background: linear-gradient(var(--teal-lit), var(--teal-hue)); }
.station--waits .station__name i { background: linear-gradient(var(--amber-lit), var(--amber-hue)); }
.station__name a, .station__all { display: inline-flex; align-items: center; min-block-size: 32px; color: var(--text-2); font-weight: var(--weight-name); text-decoration: none; }
.station__name a:hover, .station__all:hover { text-decoration: underline; text-underline-offset: 0.3em; }
.station__count { margin-inline-start: var(--space-2); color: var(--text-3); }
.way .station__total { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.chance { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.chance .chance__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.chance .chance__priority { color: var(--text-2); }
.chance__priority b { display: block; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--text); }
.chance .chance__blocker { color: var(--critical); }
.way .way__vacant { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 900px) {
  /* The way runs down. */
  .way ol, .way ol:not(:has(.station--field)) { grid-template-columns: minmax(0, 1fr); gap: 0; }
  .station { gap: var(--space-2); padding-block-end: var(--space-5); padding-inline-start: var(--space-6); }
  .station::before { inset-block: 0; inset-inline: calc(var(--bead) / 2 - 1px) auto; inline-size: 2px; block-size: auto; background: var(--teal-deep); }
  .station__name i { position: absolute; inset-block-start: var(--space-1); inset-inline-start: 0; }
  .chance .chance__name { font-size: var(--type-3); }
}
</style>

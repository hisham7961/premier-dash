<script setup>
/*
 * What companies would use capital for: a line each, as long as what it takes on the scale of its own currency, with a tail to what it takes if it
 * goes worse. What is asked for has the colour; a draft stands in grey beside it. Two currencies are two scales, each under its name.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import ListNotes from '../../legal/ListNotes.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { countryName } from '../../../lib/countries.js';
import { formatFacts } from '../../../lib/format.js';
import { emptyText, isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { monthOf, optionAt, toneOf } from '../../../lib/strategy/group.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    options: { type: Array, required: true },
    /** What a company is called, by its number, where the options are of several. */
    called: { type: Function, default: null },
});
const { t, locale } = useI18n();
// Every one of them is, and it stands once below them instead of beside each amount.
sayFiguresAreSupposed();
const word = (key) => t(`strategy.group.options.${key}`);
const numberOf = (metric) => (isAvailable(metric) ? Number(metric.value) : 0);
/** By currency, the one most of them are in first; what has no sum yet stands last. In each what is asked for stands before the drafts. */
const groups = computed(() => {
    const by = new Map();
    for (const one of props.options) {
        const key = isAvailable(one.need) ? one.need.currency : '';
        by.set(key, [...(by.get(key) ?? []), one]);
    }

    return [...by].sort((a, b) => (a[0] === '') - (b[0] === '') || b[1].length - a[1].length).map(([currency, list]) => {
        const most = Math.max(0, ...list.flatMap((one) => [numberOf(one.need), numberOf(one.need_at_worst)]));

        return { currency, lines: [...list].sort((a, b) => (b.state === 'asked') - (a.state === 'asked')).map((one) => ({
            /** That nobody said a sum is what the figure says by itself; any other reason stands with the row. */
            one, none: isAvailable(one.need) || one.need?.reason === 'nobody_recorded_it' ? null : emptyText(one.need, null, t, locale.value), begins: monthOf(one.begins_in, locale.value), worst: isAvailable(one.need_at_worst) ? one.need_at_worst : null,
            about: formatFacts([t(`strategy.group.acts.${one.act}`), t(`strategy.group.subjects.${one.subject}`), countryName(one.country, locale.value)].filter(Boolean), locale.value),
            wide: most > 0 ? (numberOf(one.need) / most) * 100 : 0, tail: most > 0 ? (Math.max(0, numberOf(one.need_at_worst) - numberOf(one.need)) / most) * 100 : 0,
        })) };
    });
});
const isUnsaid = computed(() => groups.value.some(({ lines }) => lines.some(({ begins, worst }) => !begins || !worst)));
</script>

<template>
  <div class="asked">
    <section v-for="group in groups" :key="group.currency">
      <h3 v-if="groups.length > 1">{{ group.currency || word('noNeed') }}</h3>
      <ul>
        <li v-for="{ one, none, about, begins, worst, wide, tail } in group.lines" :key="one.id">
          <div class="asked__what"><OpenableName class="asked__name" :to="optionAt(one)"><bdi>{{ one.title }}</bdi></OpenableName><small v-if="called"><bdi>{{ called(one.company_id) }}</bdi></small><small>{{ about }}</small></div>
          <div class="asked__line">
            <span v-if="wide > 0" class="asked__bar" aria-hidden="true"><Stretch look="open" :hue="one.state === 'asked' ? 'azure' : 'graphite'" :round="8" :style="{ inlineSize: `${wide}%` }" /><Stretch v-if="tail > 0" look="empty" :round="8" :style="{ inlineSize: `${tail}%` }" /></span>
            <p><StatusChip :tone="toneOf(one.state)" :label="t(`strategy.group.states.${one.state}`)" /><span v-if="begins">{{ word('begins') }} <b>{{ isolateFigures(begins) }}</b></span></p>
          </div>
          <div class="asked__sum"><span class="sr-only">{{ word('need') }}</span><FigureValue :metric="one.need" /><small v-if="worst">{{ word('atWorst') }} <FigureValue :metric="worst" /></small><small v-if="none">{{ isolateFigures(none) }}</small></div>
        </li>
      </ul>
    </section>
    <ListNotes :notes="[word('supposed'), isUnsaid ? word('unsaid') : null].filter(Boolean)" />
  </div>
</template>

<style scoped>
.asked { display: grid; grid-template-columns: minmax(0, 1fr); align-content: space-between; gap: var(--space-5); block-size: 100%; }
.asked h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text-2); }
.asked ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.asked li { display: grid; grid-template-columns: minmax(0, 4fr) minmax(0, 5fr) 10rem; align-items: start; gap: var(--space-2) var(--space-5); }
.asked__what { display: grid; min-width: 0; }
.asked__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.asked small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.asked__line { display: grid; gap: var(--space-2); min-width: 0; }
.asked__bar { display: flex; gap: var(--space-1); block-size: 32px; }
.asked__bar :deep(svg) { flex: none; min-inline-size: 6px; block-size: 100%; }
.asked p { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-3); }
.asked p b { font-weight: var(--weight-name); color: var(--text); }
.asked__sum { display: grid; justify-items: end; text-align: end; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.asked__sum small { font-weight: var(--weight-text); }
@media (max-width: 900px) { .asked li { grid-template-columns: minmax(0, 1fr); } .asked__sum { justify-items: start; text-align: start; grid-row: 2; } }
</style>

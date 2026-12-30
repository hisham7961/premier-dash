<script setup>
/*
 * Uses of capital in the order they come: each begins where the one before it ended, so that the sum named is seen running out. What does not fit
 * passes the line where the sum ends; what waits or stands against another takes nothing of it and is drawn open.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatFacts, formatNumber } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { placeTone, placeWord } from '../../../lib/strategy/group.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ id, place, title, to, about: [], need, left, points, state, why: [] }]`, amounts as the server sends them. */
    rows: { type: Array, required: true },
    /** The sum somebody named, as a metric; null where none was. */
    available: { type: Object, default: null },
    taken: { type: Object, default: null },
    takenNone: { type: String, default: null },
});
const { t, locale } = useI18n();
// What stands on top says it of every amount here.
sayFiguresAreSupposed();
const word = (key, values) => t(`strategy.group.laid.${key}`, values);
const HUES = { fits: 'azure', too_much: 'coral', blocked: 'coral' };
/** One far over the sum is cut off rather than making a hair of all the others. */
const AT_MOST = 1.5;
const drawn = computed(() => {
    let at = 0;
    const steps = props.rows.map((one) => {
        const need = isAvailable(one.need) ? Number(one.need.value) : 0;
        const from = at;
        if (one.state === 'fits') at += need;

        return { from, need };
    });
    const sum = props.available ? Number(props.available.value) : 0;
    const end = Math.max(0, ...steps.map(({ from, need }) => from + need));
    const scale = sum > 0 ? Math.max(sum, Math.min(end, sum * AT_MOST)) : end;

    return {
        line: sum > 0 && scale > sum ? (sum / scale) * 100 : null,
        steps: steps.map(({ from, need }) => (scale > 0 && need > 0 ? { from: Math.min(98, (from / scale) * 100), wide: Math.min(100 - Math.min(98, (from / scale) * 100), (need / scale) * 100) } : null)),
    };
});
/** A sentence that says no more than the word beside it is left to the word. */
const moreThan = (one) => one.why.filter((line) => line.replace(/[.\s]+$/, '') !== t(placeWord(one.state, props.available)));
const lines = computed(() => props.rows.map((one, index) => ({ ...one, why: moreThan(one), step: drawn.value.steps[index], hue: HUES[one.state] ?? 'amber', score: `${word('score')}: ${one.points ?? t('strategy.parts.notKnown')}` })));
</script>

<template>
  <div class="order">
    <dl>
      <div v-if="available"><dt>{{ word('available') }}</dt><dd class="order__sum"><FigureValue :metric="available" /></dd></div>
      <div v-if="taken || takenNone"><dt>{{ word(available ? 'taken' : 'comesTo') }}</dt><dd :class="available ? 'order__taken' : 'order__sum'"><FigureValue v-if="taken" :metric="taken" /><template v-else>{{ isolateFigures(takenNone) }}</template></dd></div>
      <div v-if="!available"><dt>{{ word('available') }}</dt><dd class="order__none">{{ word('noSum') }}</dd></div>
    </dl>
    <ol>
      <li v-for="one in lines" :key="one.id">
        <b class="order__place"><span class="sr-only">{{ word('place') }}</span> {{ one.place === null ? '–' : formatNumber(one.place, { locale }) }}</b>
        <div class="order__what"><OpenableName class="order__name" :to="one.to"><bdi>{{ one.title }}</bdi></OpenableName><small><bdi>{{ one.about[0] }}</bdi></small><small>{{ isolateFigures(formatFacts(one.about.slice(1), locale)) }}</small></div>
        <div class="order__line">
          <span class="order__track" aria-hidden="true"><i v-if="drawn.line" class="order__end" :style="{ insetInlineStart: `${drawn.line}%` }" /><Stretch v-if="one.step" class="order__bar" :look="one.state === 'fits' ? 'full' : 'open'" :hue="one.hue" :round="8" :style="{ insetInlineStart: `${one.step.from}%`, inlineSize: `${one.step.wide}%` }" /></span>
          <p><StatusChip :tone="placeTone(one.state)" :label="t(placeWord(one.state, available))" /><span>{{ isolateFigures(one.score) }}</span></p>
          <small v-for="line in one.why" :key="line">{{ isolateFigures(line) }}</small>
        </div>
        <div class="order__need"><span class="sr-only">{{ word('need') }}</span><FigureValue :metric="one.need" /><small v-if="available && one.left !== undefined">{{ word('left') }} <FigureValue v-if="one.left" :metric="one.left" /><template v-else>{{ word('noneLeft') }}</template></small></div>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.order { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-6); }
.order dl { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-6); margin: 0; }
.order dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.order dd { margin: 0; font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.order__sum { font-size: var(--type-6); font-weight: var(--weight-lead); }
.order__taken { font-size: var(--type-4); }
.order dl .order__none { font-size: var(--type-2); font-weight: var(--weight-text); }
.order ol { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.order li { display: grid; grid-template-columns: 2rem minmax(0, 4fr) minmax(0, 5fr) 10rem; align-items: start; gap: var(--space-2) var(--space-4); }
.order__place { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.order__what { display: grid; min-width: 0; }
.order__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.order small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.order__line { display: grid; gap: var(--space-1); min-width: 0; }
.order__track { position: relative; display: block; block-size: 32px; border-radius: var(--corner-small); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); overflow: hidden; }
.order__bar { position: absolute; inset-block: 0; min-inline-size: 6px; block-size: 100%; }
.order__end { position: absolute; z-index: 1; inset-block: 0; inline-size: 2px; background: var(--text); }
.order p { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.order__need { display: grid; justify-items: end; text-align: end; font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.order__need small { font-weight: var(--weight-text); }
@media (max-width: 900px) { .order li { grid-template-columns: 1.5rem minmax(0, 1fr); } .order__line, .order__need { grid-column: 2; } .order__need { grid-row: 2; justify-items: start; text-align: start; } }
</style>

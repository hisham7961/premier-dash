<script setup>
/*
 * Every check of one stretch of the books as a column: as high as what it found, in the colour of how much it presses. One that found
 * nothing is a low block, one that had nothing of its kind to look at an empty one, and one that could not be made is hatched: it has not
 * found nothing. The highest of each colour says its number. What each colour means stands under them with how many there are.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage, outcomesOf } from '../../../lib/legalAudit.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** It has the width of the page to itself: half as high, or most of the piece is empty over its low end. */
    low: { type: Boolean, default: false },
    checks: { type: Array, required: true },
    /** How many it found: what is open now, or what one run named. */
    of: { type: Function, required: true },
    to: { type: Function, required: true },
    /** How its number is written, where it is not the whole of it: `300 or more`. */
    say: { type: Function, default: null },
});
const { t, locale } = useI18n();
const number = (value) => formatNumber(value, { locale: locale.value });
const figure = (check) => (props.say ? props.say(check) : number(props.of(check)));

const WORST = ['urgent', 'notable', 'informational'];
const SAID = {
    ...Object.fromEntries(WORST.map((key) => [key, `legal.audit.severity.${key}`])),
    explained: 'legal.closing.checks.explained', clean: 'legal.audit.col.clean', nothingOfTheKind: 'legal.audit.col.nothingOfTheKind', notMade: 'legal.audit.col.notMade', notReached: 'legal.audit.col.notReached',
};

const columns = computed(() => {
    const found = props.checks.filter((check) => props.of(check) > 0);
    const without = outcomesOf(props.checks.filter((check) => !found.includes(check)));
    const largest = Math.max(1, ...found.map(props.of));
    // The highest of each colour says its number: beside another of its own height it would stand over that one's.
    const named = WORST.map((is) => found.filter((check) => check.severity === is).sort((a, b) => props.of(b) - props.of(a))[0]);

    return [
        ...found.sort((a, b) => WORST.indexOf(a.severity) - WORST.indexOf(b.severity) || props.of(b) - props.of(a))
            .map((check) => ({ check, is: check.severity, high: props.of(check) / largest, said: named.includes(check) ? figure(check) : null })),
        // It found something, and somebody said of all of it why it is right: that is not a check that found nothing.
        ...without.found.map((check) => ({ check, is: 'explained', high: 0, said: null })),
        ...['clean', 'nothingOfTheKind', 'notMade', 'notReached'].flatMap((key) => without[key].map((check) => ({ check, is: key, high: 0, said: null }))),
    ];
});
/* Under a finger a column is too thin to be meant: there the drawing is a picture, and the rows under it are what is pressed. */
const narrow = useNarrow('row');
const finger = globalThis.window?.matchMedia?.('(pointer: coarse)').matches ?? false;
const leads = ({ high }) => high > 0 && !narrow.value && !finger;
const titled = ({ check, is }) => [inLanguage(locale.value, check.title, check.title_ar), props.of(check) > 0 ? figure(check) : t(SAID[is])].join(': ');
const key = computed(() => Object.keys(SAID).map((is) => ({ is, n: columns.value.filter((column) => column.is === is).length })).filter(({ n }) => n > 0));
</script>

<template>
  <div class="skyline">
    <!-- The rows under it lead to the same pages by name: these are for the pointer. -->
    <div class="skyline__columns" :class="{ 'skyline__columns--low': low }" aria-hidden="true">
      <component :is="leads(column) ? RouterLink : 'span'" v-for="column in columns" :key="column.check.check" v-bind="leads(column) ? { to: to(column.check), tabindex: -1 } : {}" class="skyline__one" :class="{ 'is-highest': column.high === 1 }" :title="titled(column)"><b v-if="column.said">{{ column.said }}</b><i :class="[`is-${column.is}`, { hatched: column.is === 'notMade' }]" :style="{ blockSize: `max(18px, ${column.high * 100}%)` }" /></component>
    </div>
    <ul class="skyline__key"><li v-for="one in key" :key="one.is"><i :class="[`is-${one.is}`, { hatched: one.is === 'notMade' }]" aria-hidden="true" />{{ t(SAID[one.is]) }} <b>{{ isolateFigures(number(one.n)) }}</b></li></ul>
  </div>
</template>

<style scoped>
/* It takes what room its piece has, and never less than what tells one column from the next. */
.skyline { display: flex; flex: 1 1 auto; flex-direction: column; padding-block-start: var(--space-4); }
.skyline__columns { display: flex; flex: 1 1 190px; align-items: flex-end; gap: var(--space-1); min-block-size: 190px; }
.skyline__one { display: flex; flex: 1 1 0; flex-direction: column; justify-content: flex-end; min-inline-size: 0; align-self: stretch; color: inherit; text-decoration: none; }
.skyline__one b { align-self: center; margin-block-end: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-figure); white-space: nowrap; }
.skyline__one i { flex: 0 1 auto; border-radius: var(--corner-mark); }
.skyline__one:hover i { filter: brightness(1.12); }
.is-urgent { background: var(--coral-fill); }
.is-notable { background: var(--amber-fill); }
.is-informational { background: var(--graphite-hue); }
.is-explained { background: var(--azure-hue); }
.is-clean { background: var(--sky-hue); }
.is-nothingOfTheKind { box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.is-notReached { background: var(--rest); }
.skyline__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.skyline__key li { display: flex; align-items: center; gap: var(--space-2); }
.skyline__key b { font-weight: var(--weight-name); color: var(--text); }
.skyline__key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); }
@media (min-width: 641px) { .skyline__columns--low { flex-basis: 110px; min-block-size: 110px; } }
/* The columns are narrower there than their figures: the highest says its own. */
@media (max-width: 640px) { .skyline__columns { flex-basis: 150px; min-block-size: 150px; } .skyline__one:not(.is-highest) b { display: none; } }
</style>

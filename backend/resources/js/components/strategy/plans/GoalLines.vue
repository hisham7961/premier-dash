<script setup>
/*
 * Objectives with their key results, a line each: where it stands now, what is wanted and how far it still is. A line opens its way: from where
 * it began, with where it should be by now and where the past alone leads. The target and the forecast stay two figures, because one is a wish
 * and the other an expectation. A goal whose day has passed shows how it stood then, and
 * what came later beneath it.
 */
import { computed, ref, useId } from 'vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import GoalWay from './GoalWay.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { amountOf, figureOf } from '../../../lib/strategy/plans.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { basisText, isAvailable, unavailableText } from '../../../lib/metric.js';
import { decimalSign, formatPercent } from '../../../lib/money.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Of the version: `[{ key, name, why, due_on, person, theme_key }]`. */
    objectives: { type: Array, required: true },
    themes: { type: Array, default: () => [] },
    /** `{ lines, withheld, note }` of the scorecard. */
    scorecard: { type: Object, required: true },
    /** Where the evidence of a key result answers, `(line) => '/plans/3/evidence?key=sales'`. */
    evidenceAt: { type: Function, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.goals.${key}`, values);
/** What is written on a line, with a pause after each part. */
const heard = (row) => inOneLine([word('moreOf', { what: row.name }), sentenceOf(row.state.label, locale.value), ...[['actual', row.actual.main], ['target', row.target.main], ['distance', row.left]].map(([key, said]) => `${word(key)} ${said || t('strategy.parts.notKnown')}`)], locale.value);
const opened = ref(null);
const open = ref(null);
const id = useId();

/** On its way: where it began, where it should be, where it is heading, and what is wanted. */
const STEPS = ['baseline', 'expected', 'forecast', 'target'];

const signed = (metric, line) => {
    const amount = figureOf(metric, line, locale.value);

    return amount && decimalSign(metric.value) > 0 ? asWritten(`+${amount.replace(/[\u2068\u2069]/g, '')}`) : amount;
};
const day = (value) => (value ? formatDate(value, locale.value) : null);
const cell = (main, ...more) => ({ main, more: more.filter(Boolean) });

const rowOf = (line) => ({
    ...line, line, id: line.key,
    measured: line.figure ? sentenceOf(line.figure, locale.value) : null,
    baseline: cell(figureOf(line.baseline, line, locale.value), day(line.baseline_on)),
    actual: cell(figureOf(line.actual, line, locale.value), daysOf(line.days, locale.value) ?? day(line.readings?.at(-1)?.on),
        !isAvailable(line.reached_percent) ? null : decimalSign(line.reached_percent.value) < 0 ? word('fartherOff') : word('reached', { percent: formatPercent(line.reached_percent.value, { locale: locale.value, decimals: 0 }) }),
        isAvailable(line.trend) ? word(line.is_getting_better === null || Number(line.trend.value) === 0 ? 'trendFlat' : line.is_getting_better ? 'trendBetter' : 'trendWorse', { change: signed(line.trend, line) }) : null,
        line.later ? word('later', { amount: figureOf(line.later.metric, line, locale.value), days: daysOf(line.later.days, locale.value) }) : null),
    left: figureOf(line.left, line, locale.value),
    expected: cell(figureOf(line.expected_now, line, locale.value), isAvailable(line.variance) ? word('variance', { amount: signed(line.variance, line) }) : null),
    target: cell(amountOf(line.target, line, locale.value), line.target_on ? word('by', { day: day(line.target_on) }) : null),
    forecast: cell(figureOf(line.forecast, line, locale.value), isAvailable(line.forecast_against_target) ? word('against', { amount: signed(line.forecast_against_target, line) }) : null),
});

/** Why something is not known, once for a table. */
const notesOf = (lines) => [...new Set(lines.flatMap((line) => [
    line.note ? `${line.name}: ${line.note}` : null,
    ...['baseline', 'actual', 'forecast'].filter((key) => line[key] && !isAvailable(line[key])).map((key) => `${formatFacts([line.name, word(key)], locale.value)}: ${unavailableText(line[key], t, locale.value)}`),
]).filter(Boolean))];

/** How what is worked out was worked out, for whoever opens it. */
const methodsOf = (lines) => [...new Set(lines.flatMap((line) => [
    line.how_it_is_worked_out ? `${line.name}: ${sentenceOf(line.how_it_is_worked_out, locale.value)}` : null,
    isAvailable(line.expected_now) ? `${word('expected')}: ${basisText(line.expected_now, t, locale.value)}` : null,
    isAvailable(line.forecast) ? `${word('forecast')}: ${basisText(line.forecast, t, locale.value)}` : null,
]).filter(Boolean))];

const groups = computed(() => props.objectives.map((one) => {
    const lines = props.scorecard.lines.filter(({ objective_key: key }) => key === one.key);
    const theme = props.themes.find(({ key }) => key === one.theme_key);

    return {
        ...one, lines, rows: lines.map(rowOf), notes: notesOf(lines), methods: methodsOf(lines),
        about: formatFacts([theme ? word('theme', { name: asWritten(theme.name) }) : null, one.person ? word('person', { name: asWritten(one.person.name) }) : word('noPerson'), one.due_on ? word('by', { day: day(one.due_on) }) : null], locale.value),
    };
}));
</script>

<template>
  <div class="goals">
    <section v-for="one in groups" :key="one.key" class="goals__one">
      <header>
        <div class="goals__of">
          <h3><bdi>{{ one.name }}</bdi></h3>
          <p>{{ isolateFigures(one.about) }}</p>
          <p v-if="one.why" class="goals__why"><bdi>{{ one.why }}</bdi></p>
        </div>
        <div v-if="$slots.acts" class="goals__acts"><slot name="acts" :objective="one" /></div>
      </header>
      <ul v-if="one.rows.length > 0" class="goals__lines">
        <li v-for="row in one.rows" :key="row.id">
          <button type="button" class="goal" :aria-expanded="open === row.id" :aria-controls="`${id}-${row.id}`" :aria-label="heard(row)" @click="open = open === row.id ? null : row.id">
            <span class="goal__name"><bdi>{{ row.name }}</bdi><small>{{ sentenceOf(row.state.label, locale) }}<i :class="`is-${row.state.value}`" aria-hidden="true" /></small></span>
            <span class="goal__figure goal__now"><small>{{ word('actual') }}</small><strong v-if="row.actual.main">{{ isolateFigures(row.actual.main) }}</strong><em v-else>{{ t('strategy.parts.notKnown') }}</em></span>
            <span class="goal__figure"><small>{{ word('target') }}</small><b v-if="row.target.main">{{ isolateFigures(row.target.main) }}</b><em v-else>{{ t('strategy.parts.notKnown') }}</em></span>
            <span class="goal__figure"><small>{{ word('distance') }}</small><b v-if="row.left">{{ isolateFigures(row.left) }}</b><em v-else>{{ t('strategy.parts.notKnown') }}</em></span>
            <UiIcon name="chevron" :size="16" />
          </button>
          <OpensUnder :id="`${id}-${row.id}`" :open="open === row.id">
            <div class="goals__more">
              <p v-if="row.why_not_known">{{ isolateFigures(sentenceOf(row.why_not_known, locale)) }}</p>
              <p>{{ isolateFigures(inOneLine([row.measured !== row.name ? row.measured : null, row.person ? word('person', { name: asWritten(row.person.name) }) : null, ...row.actual.more].filter(Boolean), locale)) }}</p>
              <GoalWay :line="row.line" />
              <dl>
                <div v-for="key in STEPS" :key="key">
                  <dt>{{ word(key) }}</dt>
                  <dd><strong v-if="row[key].main">{{ isolateFigures(row[key].main) }}</strong><span v-else class="goals__none">{{ t('strategy.parts.notKnown') }}</span><small v-for="line in row[key].more" :key="line">{{ isolateFigures(line) }}</small></dd>
                </div>
              </dl>
              <div class="goals__does">
                <UiButton v-if="evidenceAt && row.measure === 'metric'" size="sm" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="opened = row">{{ t('strategy.parts.evidence.open') }}</UiButton>
                <slot name="line" :line="row" :objective="one" />
              </div>
            </div>
          </OpensUnder>
        </li>
      </ul>
      <NothingYet v-else :text="word('noResults')" />
      <ListNotes :notes="one.notes" />
      <ExplainNotes v-if="one.methods.length > 0" :notes="one.methods" />
    </section>
    <EvidenceDialog v-if="evidenceAt" :path="opened ? evidenceAt(opened) : null" :what="opened?.name ?? null" @close="opened = null" />
  </div>
</template>

<style scoped>
.goals { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); }
.goals__one { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.goals header { display: flex; flex-wrap: wrap; align-items: start; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.goals__of { min-width: 0; }
.goals h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); overflow-wrap: anywhere; }
.goals p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.goals header .goals__why { max-width: 70ch; color: var(--text-2); }
.goals__acts, .goals__does { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.goals__does:empty { display: none; }
.goals__lines { margin: 0; padding: 0; list-style: none; }
.goals__lines li { border-block-start: 1px solid var(--line); }
.goals small { display: block; font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-3); }
.goal { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 16px; align-items: center; gap: var(--space-2) var(--space-4); inline-size: 100%; min-block-size: 56px; padding: var(--space-2) 0; border: 0; background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.goal:hover .goal__name bdi { text-decoration: underline; }
.goal > :deep(svg) { grid-area: 1 / 3; rotate: 90deg; color: var(--text-3); }
.goal[aria-expanded='true'] > :deep(svg) { rotate: -90deg; }
.goal__name { grid-column: 1 / 3; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.goal__name small { display: flex; flex-direction: row-reverse; justify-content: flex-end; align-items: center; gap: var(--space-1); }
.goal__name i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.goal__name .is-behind { background: var(--amber-hue); }
.goal__name .is-missed { background: var(--coral-hue); }
.goal__name .is-not_known { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 4px); box-shadow: inset 0 0 0 1px var(--hatch); }
.goal__figure { min-inline-size: 0; font-size: var(--type-1); font-variant-numeric: tabular-nums; }
.goal__figure strong { font-size: var(--type-3); font-weight: var(--weight-lead); }
.goal__figure b { font-weight: var(--weight-word); }
.goal__figure em { font-style: normal; color: var(--text-3); }
.goal__now { grid-column: 1 / 3; }
.goal__now + .goal__figure { grid-column: 1; }
.goals__more { display: grid; gap: var(--space-3); padding-block: var(--space-1) var(--space-5); }
.goals__more dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: var(--space-2) var(--space-4); margin: 0; }
.goals__more dt { font-size: var(--type-0); color: var(--text-3); }
.goals__more dd { margin: 0; font-size: var(--type-1); }
.goals__more dd strong { font-weight: var(--weight-word); font-variant-numeric: tabular-nums; }
.goals__none { color: var(--text-3); }
@container (min-width: 46rem) {
    .goal { grid-template-columns: minmax(0, 5fr) minmax(0, 4fr) minmax(0, 3fr) minmax(0, 3fr) 16px; }
    .goal__name, .goal__now, .goal__now + .goal__figure { grid-column: auto; }
    .goal > :deep(svg) { grid-area: auto; }
}
</style>

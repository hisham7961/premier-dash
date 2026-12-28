<script setup>
/*
 * Objectives with their key results. Each result leads with where it stands now, and beside it lies its way: from where it
 * began to what is wanted, with where it should be by now and where the past alone leads. The target and the forecast stay
 * two figures, because one is a wish and the other an expectation. A goal whose day has passed shows how it stood then, and
 * what came later beneath it.
 */
import { computed, ref } from 'vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import GoalWay from './GoalWay.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingYet from '../../legal/NothingYet.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { amountOf, figureOf, GOAL_TONES } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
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
const opened = ref(null);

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
          <div class="goals__name">
            <h4><bdi>{{ row.name }}</bdi></h4>
            <StatusChip :tone="GOAL_TONES[row.state.value]" :label="sentenceOf(row.state.label, locale)" />
            <small v-if="row.why_not_known">{{ isolateFigures(sentenceOf(row.why_not_known, locale)) }}</small>
            <small v-if="row.measured && row.measured !== row.name">{{ row.measured }}</small>
            <small v-if="row.person"><bdi>{{ row.person.name }}</bdi></small>
          </div>
          <p class="goals__now">
            <span class="goals__label">{{ word('actual') }}</span>
            <strong v-if="row.actual.main">{{ isolateFigures(row.actual.main) }}</strong><span v-else class="goals__none">{{ t('strategy.parts.notKnown') }}</span>
            <small v-for="line in row.actual.more" :key="line">{{ isolateFigures(line) }}</small>
          </p>
          <div class="goals__way">
            <GoalWay :line="row.line" />
            <dl>
              <div v-for="key in STEPS" :key="key">
                <dt class="goals__label">{{ word(key) }}</dt>
                <dd><strong v-if="row[key].main">{{ isolateFigures(row[key].main) }}</strong><span v-else class="goals__none">{{ t('strategy.parts.notKnown') }}</span><small v-for="line in row[key].more" :key="line">{{ isolateFigures(line) }}</small></dd>
              </div>
            </dl>
          </div>
          <div class="goals__does">
            <UiButton v-if="evidenceAt && row.measure === 'metric'" size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="opened = row">{{ t('strategy.parts.evidence.open') }}</UiButton>
            <slot name="line" :line="row" :objective="one" />
          </div>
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
.goals { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-7); }
.goals__one { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.goals header { display: flex; flex-wrap: wrap; align-items: start; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.goals__of { min-width: 0; }
.goals h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.goals header p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.goals header .goals__why { max-width: 70ch; color: var(--text-2); }
.goals__acts, .goals__does { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.goals__does:empty { display: none; }
.goals__lines { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.goals__lines li { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) var(--space-5); }
.goals__name { display: grid; align-content: start; justify-items: start; gap: var(--space-1); }
.goals h4 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; overflow-wrap: anywhere; }
.goals small { display: block; font-size: var(--type-0); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.goals__label { display: block; font-size: var(--type-0); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.goals__now { margin: 0; }
.goals__now strong { display: block; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 400; color: var(--text); font-variant-numeric: tabular-nums; }
.goals__way dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(7.5rem, 1fr)); gap: var(--space-2) var(--space-4); margin: var(--space-2) 0 0; }
.goals__way dd { margin: 0; font-size: var(--type-1); }
.goals__way dd strong { font-weight: 500; font-variant-numeric: tabular-nums; }
.goals__none { color: var(--text-3); }
@container (min-width: 52rem) {
    .goals__lines li { grid-template-columns: minmax(0, 3fr) minmax(0, 3fr) minmax(0, 7fr); }
    .goals__does { grid-column: 1 / -1; }
}
</style>

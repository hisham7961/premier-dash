<script setup>
/*
 * The work of a plan in the order it can be done: who does it and by when, what it waits for and what it costs,
 * how far somebody said it is, and what the engine made of its calculation. Late and held up are said in words.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ProjectFigures from '../ProjectFigures.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { amountOf, figureOf, lastsFrom, WORK_TONES } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The lines of the roadmap, in their order. */
    lines: { type: Array, required: true },
    themes: { type: Array, default: () => [] },
    objectives: { type: Array, default: () => [] },
    /** Whether how far it is can be noted on it: `(line, milestone|null) => void`, or null. */
    note: { type: Function, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.work.${key}`, values);
const names = (keys, all) => formatList(keys.map((key) => all.find((one) => one.key === key)?.name).filter(Boolean).map(asWritten), locale.value);
const stepOf = (step) => formatFacts([step.on ? word('noted', { day: formatDate(step.on, locale.value) }) : null, step.by ? word('by', { name: asWritten(step.by) }) : null], locale.value);

const evenOf = ({ even_way: way }) => (way ? word('evenWay', { amount: figureOf(way.value, way.value, locale.value), name: asWritten(way.of) }) : null);

const rows = computed(() => props.lines.map((one) => {
    const theme = props.themes.find(({ key }) => key === one.theme_key);
    const serves = names(one.objective_keys ?? [], props.objectives);
    const waits = names(one.waits_for ?? [], props.lines);

    return {
        key: one.key, line: one, name: one.name, quote: one.what, state: sentenceOf(one.step.state.label, locale.value), tone: WORK_TONES[one.step.state.value],
        about: [
            { text: formatFacts([lastsFrom(one.starts_on, one.due_on, (key, values) => t(`strategy.plans.${key}`, values), locale.value) ?? word('noDays'), one.person ? asWritten(one.person.name) : word('noPerson'), one.country ? countryName(one.country, locale.value) : null], locale.value) },
            one.is_late ? { text: word('late', { day: formatDate(one.due_on, locale.value) }), tone: 'danger' } : null,
            waits ? word('waits', { names: waits }) : null,
            ...one.conflicts.map((conflict) => ({ text: sentenceOf(conflict, locale.value), tone: 'danger' })),
        ].filter((line) => (line?.text ?? line)),
        // What it serves and what it costs stands beside its steps, so that a row says at its head who has it and what holds it up.
        behind: [
            serves ? word('serves', { names: serves }) : null,
            theme ? word('theme', { name: asWritten(theme.name) }) : null,
            one.money_is_withheld ? word('moneyWithheld') : one.budget
                ? word(one.budget.source ? 'costFrom' : 'cost', { amount: amountOf(one.budget.amount, one.budget, locale.value), basis: sentenceOf(one.budget.basis.label, locale.value), source: asWritten(one.budget.source) })
                : word('noCost'),
            one.means?.length ? word('means', { names: formatList(one.means.map(asWritten), locale.value) }) : null,
            one.step.on ? stepOf(one.step) : null,
        ].filter(Boolean),
    };
}));
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row }">
      <p v-if="row.line.step.note" class="work__note"><bdi>{{ row.line.step.note }}</bdi></p>
      <div class="work__of">
      <ul v-if="row.line.milestones.length > 0" class="work__stones" :aria-label="word('milestones')">
        <li v-for="stone in row.line.milestones" :key="stone.key">
          <span class="work__stone">{{ isolateFigures(formatFacts([asWritten(stone.name), formatDate(stone.on, locale)], locale)) }}<small v-if="evenOf(stone)">{{ isolateFigures(evenOf(stone)) }}</small></span>
          <StatusChip v-if="stone.step && stone.step.state.value !== 'not_begun'" :tone="WORK_TONES[stone.step.state.value]" :label="sentenceOf(stone.step.state.label, locale)" />
          <StatusChip v-if="stone.is_late" tone="danger" :label="word('isLate')" />
          <UiButton v-if="note" size="sm" variant="ghost" :aria-label="`${word('noteStep')}: ${stone.name}`" @click="note(row.line, stone)">{{ word('noteStep') }}</UiButton>
        </li>
      </ul>
      <div class="work__behind"><p v-for="line in row.behind" :key="line">{{ isolateFigures(line) }}</p></div>
      </div>
      <FoldedPart v-if="row.line.figures" :label="word('calculation')"><ProjectFigures :figures="row.line.figures" :name="row.line.name" /></FoldedPart>
    </template>
    <template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :line="row.line" /></template>
  </RowList>
</template>

<style scoped>
.work__note { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.work__of { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); align-items: start; gap: var(--space-2) var(--space-6); margin-block-start: var(--space-2); }
.work__behind p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.work__stones { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.work__stones li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); min-height: 32px; }
.work__stone { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.work__stone small { display: block; font-size: var(--type-0); color: var(--text-3); }
</style>

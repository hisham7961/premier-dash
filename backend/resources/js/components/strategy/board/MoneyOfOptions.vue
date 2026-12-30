<script setup>
/*
 * What each option may bring or cost: from the bad case to the good one on one scale, with the likely one marked, and the
 * figures in full under it. Worked out by the engine of projects, never drawn into one figure.
 */
import { computed } from 'vue';
import CasesRange from '../CasesRange.vue';
import CompareTable from '../CompareTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ProjectFigures from '../ProjectFigures.vue';
import { amountOf } from '../../../lib/strategy/board.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The key of the option that is recommended or was chosen. */
    leads: { type: String, default: null },
    /** The facts that lay before the board. */
    facts: { type: Array, required: true },
    options: { type: Array, required: true },
    /** With the whole work of the engine under each. */
    whole: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.money.${key}`, values);
const worked = computed(() => props.options.map((option) => ({ key: option.key, name: option.name, more: props.facts.find(({ key }) => key === `money.${option.key}`)?.more ?? null, change: props.facts.find(({ key }) => key === `whatif.${option.key}`)?.more ?? null }))
    .filter(({ more, change }) => more || change));
/** Two currencies share no scale, and a cost is no gain: only what is measured alike is drawn together. */
const drawn = computed(() => {
    const all = worked.value.filter(({ more }) => more && ['base', 'worst', 'best'].some((line) => more[line] !== null && more[line] !== undefined));
    const isAlike = new Set(all.map(({ more }) => `${more.currency} ${more.unit ?? ''}`)).size === 1;

    return isAlike ? all.map(({ key, name, more }) => ({ key, name, worst: more.worst, base: more.base, best: more.best, isChosen: key === props.leads })) : [];
});
const LINES = ['base', 'worst', 'best', 'lowest_cash'];
const factOf = ({ more }, line) => {
    if (more === null || more[line] === null || more[line] === undefined) return { why_none: { text: word(line === 'worst' || line === 'best' ? 'noCase' : 'nobody') } };

    return { said: { text: amountOf(more[line], more, locale.value) } };
};
const lines = computed(() => [
    ...LINES.filter((line) => worked.value.some(({ more }) => more?.[line] !== null && more?.[line] !== undefined)).map((line) => ({ key: line, label: word(line), facts: Object.fromEntries(worked.value.map((one) => [one.key, factOf(one, line)])) })),
    ...(worked.value.some(({ change }) => change) ? [{ key: 'change', label: word('change'), note: word('changeNote'), facts: Object.fromEntries(worked.value.map(({ key, change }) => [key, change ? { figure: { metric: change.then, kind: 'money' }, why_none: change.waits ? { text: word('waits') } : null } : { why_none: { text: word('nobody') } }])) }] : []),
]);
const projects = computed(() => (props.whole ? worked.value.filter(({ more }) => more?.figures?.cases) : []));
</script>

<template>
  <div v-if="worked.length > 0 && lines.length > 0" class="money" :class="{ 'money--whole': whole }">
    <CasesRange v-if="drawn.length > 0" :cases="drawn" :currency="worked.find(({ more }) => more)?.more.currency ?? null" :label="word('caption')" />
    <CompareTable :things="worked" :lines="lines" :caption="word('caption')" />
    <FoldedPart v-for="one in projects" :key="one.key" :label="word('work', { what: `\u2068${one.name}\u2069` })"><ProjectFigures :figures="one.more.figures" :name="one.name" /></FoldedPart>
  </div>
</template>

<style scoped>
.money { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
/* The drawing and its table stand beside each other where the calculation has a wide piece to itself. */
@media (min-width: 1100px) { .money--whole { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); align-items: start; } }
</style>

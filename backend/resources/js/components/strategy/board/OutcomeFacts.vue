<script setup>
/* What came of it, large, with what was expected and how far apart they are beside it. That a figure moved after a decision is said to prove nothing, every time. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { amountOf, OUTCOME_TONES } from '../../../lib/strategy/board.js';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ outcome: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.board.outcome.${key}`, values);
const amount = (value) => amountOf(value, props.outcome.measure, locale.value);
const reading = (one) => (one === null ? null : one.value === null ? sentenceOf(one.why_none, locale.value) ?? t('strategy.parts.notKnown') : amount(one.value));
const came = computed(() => {
    const { outcome: one } = props;

    return [
        { key: 'after', label: word('after'), value: reading(one.after) },
        { key: 'expected', label: word('expected'), value: amount(one.expected) },
        { key: 'off', label: word('apart'), value: one.variance === null ? null : [amount(one.variance), one.off_percent === null ? null : `(${formatPercent(one.off_percent, { locale: locale.value, signed: true, decimals: 1 })})`].filter(Boolean).join(' ') },
    ].filter(({ value }) => value);
});
const facts = computed(() => {
    const { outcome: one } = props;

    return [
        { key: 'measure', label: word('measure'), value: saidIn(one.measure.name, locale.value) },
        { key: 'days', label: word('days'), value: daysOf({ start: one.from, end: one.to }, locale.value) },
        { key: 'before', label: word('before'), value: reading(one.before), note: one.before?.from ? daysOf({ start: one.before.from, end: one.before.to }, locale.value) : null },
        { key: 'told', label: word('after'), value: one.note ? word('told', { who: asWritten(one.told_by?.name ?? ''), what: asWritten(one.note) }) : null },
    ].map((fact) => ({ sentence: true, ...fact }));
});
</script>

<template>
  <div class="came">
    <StatusChip :tone="OUTCOME_TONES[outcome.outcome]" :label="sentenceOf(outcome.outcome_name, locale)" />
    <dl class="came__figures"><div v-for="one in came" :key="one.key" :class="{ 'came__first': one.key === 'after' }"><dt>{{ one.label }}</dt><dd>{{ isolateFigures(one.value) }}</dd></div></dl>
    <FactList :facts="facts" />
    <p v-if="outcome.beside.length > 0" class="came__note">{{ tn('strategy.board.outcome.beside', outcome.beside.length) }}</p>
    <p v-if="outcome.beside_withheld" class="came__note">{{ word('besideWithheld') }}</p>
    <SaidLines :said="[...outcome.could_not_say, outcome.is_no_proof]" />
  </div>
</template>

<style scoped>
.came { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-3); }
.came__figures { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-7); margin: 0; }
.came__figures dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.came__figures dd { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); color: var(--text-2); font-variant-numeric: tabular-nums; }
.came__figures .came__first dd { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-figure); color: var(--text); }
.came > :not(:first-child) { justify-self: stretch; }
.came__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>

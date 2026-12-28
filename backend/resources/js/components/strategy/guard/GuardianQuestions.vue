<script setup>
/* What a guardian asks: what the last look came to for each question and why, and from which point on something is told, beside the usual one. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import { CHECK_TONES, plainOf } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    questions: { type: Array, required: true },
    /** The last look with its `checks`, or null where there was none. */
    latest: { type: Object, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.guardian.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const columns = computed(() => ['question', 'result', 'limitsOf'].map((key) => ({ key, label: word(key), primary: key === 'question', prose: key !== 'limitsOf' })));

function resultOf(question) {
    if (!question.is_asked) return { tone: 'neutral', label: word('leftOut') };
    if (question.set_aside) return { tone: 'warning', label: word('setAside') };
    const check = props.latest?.checks.find((one) => one.question === question.key);

    return check ? { tone: CHECK_TONES[check.state] ?? 'neutral', label: said(check.state_said), why: said(check.why) } : { tone: 'neutral', label: word('notLooked') };
}
const rows = computed(() => props.questions.map((one) => ({
    id: one.key, question: said(one.name), result: resultOf(one),
    limits: one.limits.map((limit) => ({ key: limit.key, text: `${said(limit.name)}: ${plainOf(limit.value, locale.value)}`, usual: limit.value === limit.usual ? null : word('usual', { value: plainOf(limit.usual, locale.value) }) })),
})));
/** What held the whole look back stands above the questions, which were then not asked. */
const held = computed(() => (props.latest?.checks ?? []).filter((one) => one.question === null));
</script>

<template>
  <CenterRegion framed :title="word('questions')" :subtitle="word('questionsNote')">
    <p v-for="(one, index) in held" :key="index" class="held"><StatusChip :tone="CHECK_TONES[one.state] ?? 'neutral'" :label="said(one.state_said)" /> {{ said(one.why) }}</p>
    <DataTable :columns="columns" :rows="rows">
      <template #cell-question="{ row }"><strong>{{ row.question }}</strong></template>
      <template #cell-result="{ row }"><span class="result"><StatusChip :tone="row.result.tone" :label="row.result.label" /><span v-if="row.result.why">{{ isolateFigures(row.result.why) }}</span></span></template>
      <template #cell-limitsOf="{ row }">
        <ul v-if="row.limits.length > 0" class="limits"><li v-for="one in row.limits" :key="one.key">{{ isolateFigures(one.text) }}<span v-if="one.usual">{{ isolateFigures(one.usual) }}</span></li></ul>
        <span v-else class="quiet">{{ word('noLimits') }}</span>
      </template>
    </DataTable>
  </CenterRegion>
</template>

<style scoped>
.held { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.result { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); }
.result > span:last-child:not(.chip), .quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.limits { margin: 0; padding: 0; list-style: none; min-width: 13rem; font-size: var(--type-1); line-height: var(--leading-body); }
.limits span { margin-inline-start: var(--space-2); color: var(--text-muted); }
</style>

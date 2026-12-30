<script setup>
/*
 * What a policy would have done: to each operation if it were tried now, and to everything that was
 * really done over the days somebody chooses.
 *
 * It decides nothing and holds nothing. It is asked for and not worked out by itself, because the
 * answer is about the words as they stood when the button was pressed.
 */
import { computed, ref, watch } from 'vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import GateLanes from './GateLanes.vue';
import OutcomeChip from './OutcomeChip.vue';
import RefusalNote from '../RefusalNote.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import StateBlock from '../../StateBlock.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import { counted } from '../../../lib/guardrails.js';
import { formatDateRange, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `(days, signal) => Promise`: the request. */
    ask: { type: Function, required: true },
    /** What the answer depends on. When it changes, an answer about the old words is taken away. */
    about: { type: String, default: '' },
    /** The words tried are the ones in force, so there is nothing to compare them with. */
    inForce: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const { operation, pick, sentence, withWords, word } = useGuardrailWords();

const DAYS = [30, 90, 365];
const days = ref(90);
const result = useResource((signal) => withWords(props.ask(days.value, signal)));

watch(() => props.about, () => result.clear());
watch(days, () => { if (result.state.value !== 'idle') result.load(); });

const now = computed(() => result.data.value?.data.now ?? []);
const past = computed(() => result.data.value?.data.past ?? null);
/** A policy whose words do not go together is refused with a sentence for each problem. */
const refused = computed(() => (result.error.value?.isValidation ? refusalsOf(result.error.value, t, locale.value) : null));

const whose = (answer) => formatList(answer.companies.map((company) => inLocale(company, 'name', locale.value)), locale.value)
    || inLocale(answer.entity, 'name', locale.value);
const inWords = (counts) => formatList(
    counted(counts, ['blocked', 'held', 'warned', 'proceeded']).map(({ code, count }) => `${word('would', code)} ${formatNumber(count, { locale: locale.value })}`),
    locale.value,
);

const byOperation = computed(() => (past.value?.by_operation ?? []).map((row) => ({ ...row, id: row.operation })));
/** The ones somebody would want to read: answered otherwise than today, or stopped as things are. */
const listed = computed(() => (past.value?.answers ?? [])
    .filter((answer) => props.inForce || answer.before !== answer.effect)
    .map((answer, id) => ({ ...answer, id })));
/** What the assistant looked up is counted and never listed, and a long list stops somewhere. */
const unlisted = computed(() => {
    if (props.inForce) return past.value?.not_listed ?? 0;
    const shown = new Set(listed.value.map(({ at, operation: key, summary }) => JSON.stringify([at, key, summary])));

    return Math.max(0, (past.value?.different ?? 0) - shown.size);
});

/** What came of it, in a sentence or two. */
const said = computed(() => {
    const { from, to, looked_at: count, different } = past.value;
    const period = formatDateRange(from, to, locale.value);
    const number = (value) => formatNumber(value, { locale: locale.value });
    if (count === 0) return t('legal.guardrail.nothingDone', { period });

    const lookedAt = tn('legal.guardrail.lookedAt', count, { n: number(count), period });
    if (props.inForce) return lookedAt;

    return `${lookedAt} ${different === 0 ? t('legal.guardrail.noneDifferent') : tn('legal.guardrail.different', different, { n: number(different) })}`;
});

const lanes = computed(() => now.value.map((answer, id) => ({ id, name: operation(answer.operation), says: [whose(answer)].filter(Boolean), effect: answer.effect })));
const HUES = { blocked: 'coral', held: 'orchid', warned: 'amber', proceeded: 'teal', released: 'teal' };
const pastColumns = computed(() => [
    { key: 'operation', label: t('legal.guardrail.operation'), primary: true, prose: true },
    { key: 'looked_at', label: t('legal.guardrail.howMany'), numeric: true },
    ...(props.inForce ? [] : [{ key: 'now', label: t('legal.guardrail.asThingsAre'), prose: true }]),
    { key: 'tried', label: t('legal.guardrail.withThisPolicy'), prose: true },
]);
const listedColumns = computed(() => [
    { key: 'what', label: t('legal.guardrail.operation'), primary: true, prose: true },
    ...(props.inForce ? [] : [{ key: 'before', label: t('legal.guardrail.asThingsAre') }]),
    { key: 'effect', label: t('legal.guardrail.withThisPolicy') },
]);

const notes = computed(() => ['dry_run_changes_nothing', 'dry_run_reads_today', 'dry_run_ignores_arrivals', 'dry_run_counts_the_assistant'].map(sentence));
</script>

<template>
  <div class="try">
    <div class="try__ask">
      <SegmentedTabs v-model="days" :options="DAYS.map((value) => ({ value, label: tn('legal.guardrail.days', value) }))" :aria-label="t('legal.guardrail.over')" />
      <UiButton size="sm" variant="secondary" :loading="result.isLoading.value" @click="result.load()">{{ t('legal.guardrail.try') }}</UiButton>
    </div>

    <RefusalNote v-if="refused" :reasons="refused" />
    <StateBlock v-else-if="result.blocked.value" :state="result.state.value" @retry="result.load()" />

    <template v-else-if="past">
      <p v-if="lanes.length === 0" class="try__sum">{{ t('legal.guardrail.reachesNobody') }}</p>
      <GateLanes v-else :lanes="lanes" />

      <p class="try__said">{{ isolateFigures(said) }}</p>
      <template v-if="past.looked_at > 0">
        <DataTable :columns="pastColumns" :rows="byOperation">
          <template #cell-operation="{ row }">{{ operation(row.operation) }}</template>
          <template #cell-looked_at="{ row }">{{ formatNumber(row.looked_at, { locale }) }}</template>
          <template #cell-now="{ row }">{{ isolateFigures(inWords(row.now)) }}<span class="mix" aria-hidden="true"><Stretch v-for="{ code, count } in counted(row.now)" :key="code" :hue="HUES[code]" :look="'full'" :round="5" :style="{ flexGrow: count }" /></span></template>
          <template #cell-tried="{ row }">{{ isolateFigures(inWords(row.tried)) }}<span class="mix" aria-hidden="true"><Stretch v-for="{ code, count } in counted(row.tried)" :key="code" :hue="HUES[code]" :look="'open'" :round="5" :style="{ flexGrow: count }" /></span></template>
        </DataTable>
        <details v-if="listed.length + unlisted > 0">
          <summary>{{ t(inForce ? 'legal.guardrail.whichStopped' : 'legal.guardrail.whichDifferent') }}</summary>
          <DataTable v-if="listed.length > 0" :columns="listedColumns" :rows="listed">
            <template #cell-what="{ row }">
              <span class="try__name">{{ pick(row.what) || operation(row.operation) }}</span>
              <span class="try__under">{{ isolateFigures(formatDateTime(row.at, locale)) }}</span>
            </template>
            <template #cell-before="{ row }">{{ word('would', row.before) }}</template>
            <template #cell-effect="{ row }"><OutcomeChip kind="would" :code="row.effect" /></template>
          </DataTable>
          <p v-if="unlisted > 0" class="try__sum">{{ tn('legal.guardrail.notListed', unlisted) }}</p>
        </details>
        <p v-if="past.left_out > 0" class="try__sum">{{ tn('legal.guardrail.leftOut', past.left_out) }}</p>
      </template>
      <ExplainNotes :notes="notes" />
    </template>
  </div>
</template>

<style scoped>
.try { display: grid; gap: var(--space-5); min-width: 0; }
.try__ask { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.try__name { display: block; font-weight: var(--weight-name); }
.try__under { display: block; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
.try__said { margin: 0; max-width: 46rem; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.try__sum { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.try summary { width: fit-content; min-height: 44px; padding-block: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); cursor: pointer; }
.try summary:hover { color: var(--text); }
/* What came of them as one bar: solid as it was, hatched as it would have been. */
.mix { display: flex; gap: var(--space-1); block-size: 10px; min-inline-size: 8rem; margin-block-start: var(--space-2); }
.mix > * { flex: 1 1 0; }
</style>

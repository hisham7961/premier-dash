<script setup>
/* One kind of fact about a company: the shareholders, the licences, the financial year. */
import { computed } from 'vue';
import ListedMark from '../compliance/ListedMark.vue';
import RecordRows from './RecordRows.vue';
import UiButton from '../../UiButton.vue';
import { factRow, nameOf } from '../../../lib/entityWords.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

const props = defineProps({
    /** The key of the kind, as `/legal/fact-keys` names it. */
    kind: { type: String, required: true },
    subtitle: { type: String, default: null },
    /**
     * What a tile of the page says already of those that stand, and their rows leave to it: `beside` the name (a share, a
     * part, what an account is for), or the `name` itself, where the day is enough to tell one from another.
     */
    told: { type: String, default: null },
});

const { t, locale } = useI18n();
const { entityId, facts, may, words, catalogue } = useEntityRecord();
const { dialog, addFact, changeFact, endFact, withdrawFact, checkFact } = useRecordActs();

const kind = computed(() => catalogue.factKinds[props.kind] ?? null);
const mine = computed(() => (facts.data.value?.data ?? []).filter((fact) => fact.fact_key === props.kind));

const OVER = ['withdrawn', 'ended', 'replaced'];
const rows = (over) => (kind.value === null ? [] : mine.value.filter((fact) => OVER.includes(fact.state) === over).map((fact) => factRow(fact, kind.value, words.value)));
/** The largest holding first, as in the bar above them. A withheld one keeps its place. */
const bySize = (a, b) => Number(b.record.value.percentage) - Number(a.record.value.percentage);
const standing = computed(() => (kind.value?.fields.some(({ key }) => key === 'percentage') ? rows(false).sort(bySize) : rows(false)));
const TOLD = {
    beside: (row) => ({ ...row, aside: null }),
    name: (row) => (row.about ? { ...row, name: row.about, about: null, aside: null } : row),
};
/** A tile speaks of what holds today and may be read. */
const isInTile = ({ record }) => record.state === 'in_force' && !record.masked;
/** A row as it is drawn. What is done to one is still told with its whole name. */
const shown = computed(() => standing.value.map((row) => ({ ...(isInTile(row) ? TOLD[props.told]?.(row) ?? row : row), whole: row })));
const earlier = computed(() => rows(true));

/** One that has only one state at a time is changed, and never given a second beside it. */
const takesAnother = computed(() => kind.value !== null && (!kind.value.one_state || standing.value.length === 0));
const canCheck = (fact) => !fact.verified_at && fact.state !== 'not_yet';
</script>

<template>
  <RecordRows
    v-if="kind"
    :title="nameOf(kind, locale)"
    :subtitle="subtitle"
    :rows="shown"
    :earlier="earlier"
    :empty="t('legal.record.none')"
  >
    <template #actions>
      <slot name="actions" />
      <UiButton
        v-if="may.write && takesAnother"
        size="sm"
        :loading="dialog.opening.value === `add-${kind.key}`"
        :aria-label="t('legal.record.addTo', { what: nameOf(kind, locale) })"
        @click="addFact(kind)"
      >{{ t('legal.record.add') }}</UiButton>
    </template>
    <template #said="{ row }"><ListedMark v-if="row.record.listed" told :mark="row.record.listed" :entity="entityId" /></template>
    <template v-if="may.write" #acts="{ row }">
      <template v-if="!row.record.masked">
        <UiButton v-if="canCheck(row.record)" size="sm" variant="primary" @click="checkFact(kind, row.record, row.whole)">{{ t('legal.record.check.action') }}</UiButton>
        <UiButton size="sm" @click="changeFact(kind, row.record)">{{ t('legal.record.change') }}</UiButton>
        <UiButton size="sm" @click="endFact(kind, row.record, row.whole)">{{ t('legal.record.end.title') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="withdrawFact(kind, row.record, row.whole)">{{ t('legal.record.never.action') }}</UiButton>
      </template>
    </template>
    <slot />
  </RecordRows>
</template>

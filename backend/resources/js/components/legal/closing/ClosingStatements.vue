<script setup>
/*
 * What the bank's own statement says each account held at the end of each month, beside what the
 * books say. An account without a statement is a row that says so.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import PageSection from '../../PageSection.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ state, reason, reason_ar, rows }`: one reason for all of it where no statement could be read. */
    statements: { type: Object, required: true },
});

const { t, locale } = useI18n();
const words = (row, key) => inLocale(row, key, locale.value);

const rows = computed(() => props.statements.rows.map((row) => ({
    id: `${row.journal}:${row.on_date}`,
    account: words(row, 'name') ?? row.code ?? t('legal.closing.statements.unnamed'),
    why: [row.bank, row.books].filter((side) => !isAvailable(side)).map((side) => words(side, 'detail')).find(Boolean) ?? null,
    day: row.on_date,
    bank: row.bank,
    books: row.books,
    difference: row.difference,
    // The same difference stands at every later month end, so what is new in this month is said apart.
    arose: isAvailable(row.arose) && row.arose.value !== row.difference.value ? row.arose : null,
})));

const columns = computed(() => [
    { key: 'account', label: t('legal.closing.bank.account'), primary: true, prose: true },
    { key: 'day', label: t('legal.closing.statements.day'), nowrap: true },
    ...['bank', 'books', 'difference', ...(rows.value.some(({ arose }) => arose !== null) ? ['arose'] : [])]
        .map((key) => ({ key, label: t(`legal.closing.statements.${key}`), numeric: true })),
]);
</script>

<template>
  <PageSection :title="t('legal.closing.statements.title')">
    <p v-if="statements.state !== 'ok'" class="quiet">{{ words(statements, 'reason') }}</p>
    <p v-else-if="rows.length === 0" class="quiet">{{ t('legal.closing.bank.none') }}</p>
    <div v-else class="framed">
      <DataTable :columns="columns" :rows="rows">
        <template #cell-account="{ row }">
          <bdi>{{ row.account }}</bdi>
          <span v-if="row.why" class="under">{{ row.why }}</span>
        </template>
        <template #cell-day="{ value }"><bdi>{{ formatDate(value, locale) }}</bdi></template>
        <template v-for="key in ['bank', 'books', 'difference']" :key="key" #[`cell-${key}`]="{ value }"><FigureValue :metric="value" /></template>
        <template #cell-arose="{ value }"><FigureValue v-if="value" :metric="value" /><template v-else>—</template></template>
      </DataTable>
    </div>
  </PageSection>
</template>

<style scoped>
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>

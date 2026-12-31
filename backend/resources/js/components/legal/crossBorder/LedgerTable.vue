<script setup>
/*
 * Two ledgers side by side, a kind of movement to a row, with the difference beside them.
 *
 * Each side is totalled for each set of books and each currency and never added across them. The
 * difference is shown, and nothing is taken away from either side.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import LedgerTotals from './LedgerTotals.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    flows: { type: Array, required: true },
    /** Whether the other side is open to this reader. */
    open: { type: Boolean, required: true },
    /** Whether amounts are kept from this reader, who then sees how many entries there are. */
    withheld: { type: Boolean, default: false },
});

const { t } = useI18n();

const columns = computed(() => [
    { key: 'flow', label: t('legal.crossBorder.ledger.movement'), primary: true },
    { key: 'ours', label: t('legal.crossBorder.ledger.ours') },
    ...(props.open ? [
        { key: 'theirs', label: t('legal.crossBorder.ledger.theirs') },
        ...(props.withheld ? [] : [{ key: 'difference', label: t('legal.crossBorder.ledger.difference') }]),
    ] : []),
]);

const several = (side) => new Set(props.flows.flatMap((flow) => flow[side] ?? []).map((one) => one.odoo_connection.id)).size > 1;
</script>

<template>
  <DataTable :columns="columns" :rows="flows" row-key="flow">
    <template #cell-flow="{ row }">{{ t(`legal.crossBorder.ledger.flow.${row.flow}`) }}</template>
    <!-- A side that cannot be read is not a side with nothing. -->
    <template v-for="side in ['ours', 'theirs']" :key="side" #[`cell-${side}`]="{ row }">
      <LedgerTotals v-if="row[side]" :totals="row[side]" :named="several(side)" />
      <span v-else class="unsaid">{{ t('legal.crossBorder.supply.notSaid') }}</span>
    </template>
    <template #cell-difference="{ row }">
      <ul class="differences">
        <li v-for="one in row.differences ?? []" :key="one.currency"><FigureValue :metric="one.difference" /></li>
      </ul>
    </template>
  </DataTable>
</template>

<style scoped>
.differences { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-weight: 500; }
.unsaid { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>

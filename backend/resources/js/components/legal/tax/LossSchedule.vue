<script setup>
/*
 * How losses were carried from one period to the next and used, worked out from the approved results
 * and the approved relief each time it is asked for. The figures of a row are the server's.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import MoneyText from '../../MoneyText.vue';
import { isolateFigures } from '../../figureText.js';
import { amountText } from '../../../lib/agreements.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { decimalSign } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `data.periods` of `/tax-loss-schedule`. */
    periods: { type: Array, required: true },
});

const { t, locale } = useI18n();
const day = (on) => formatDate(on, locale.value);
const say = (money) => amountText(money, locale.value);
const some = (money) => money !== null && decimalSign(money.amount) !== 0;

const FIGURES = ['result', 'opening', 'used', 'expired', 'closing'];
const columns = computed(() => [
    { key: 'period', label: t('legal.taxLoss.period'), primary: true, prose: true },
    ...FIGURES.map((key) => ({ key, label: t(`legal.taxLoss.${key}`), numeric: true })),
]);

const left = ({ arose_in: period, left: amount, last_day: until }) => t(until ? 'legal.taxLoss.last' : 'legal.taxLoss.forever', { amount: say(amount), period: day(period.to), on: until && day(until) });

const rows = computed(() => props.periods.map((row) => ({
    id: row.result_id,
    period: formatDateRange(row.period.from, row.period.to, locale.value),
    result: row.result,
    opening: row.opening_balance,
    used: row.movement.utilised,
    expired: row.movement.expired,
    closing: row.closing_balance,
    remarks: [
        some(row.movement.utilised) && row.ceiling && t('legal.taxLoss.ceiling', { amount: say(row.ceiling) }),
        some(row.movement.utilised) && row.profit_after_losses && t('legal.taxLoss.taxed', { amount: say(row.profit_after_losses) }),
        // Only the last row says what is still carried: an earlier one has been used since.
        ...(row === props.periods.at(-1) ? row.carried.map(left) : []),
        row.carry_back && (locale.value === 'ar' ? row.carry_back.note_ar : row.carry_back.note),
    ].filter(Boolean),
})));
</script>

<template>
  <DataTable :columns="columns" :rows="rows">
    <template #cell-period="{ row }">
      <span class="figures">{{ row.period }}</span>
      <p v-for="remark in row.remarks" :key="remark" class="remark">{{ isolateFigures(remark) }}</p>
    </template>
    <template v-for="key in FIGURES" :key="key" #[`cell-${key}`]="{ value }">
      <MoneyText :value="value.amount" :currency="value.currency" :decimals="value.decimals" :show-currency="false" />
    </template>
  </DataTable>
</template>

<style scoped>
.remark { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>

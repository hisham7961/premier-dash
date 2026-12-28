<script setup>
/*
 * A ranked breakdown — top customers, products, salespeople — drawn by `charts/Bars.vue`. The figure is always printed:
 * the bar is an aid, never the only way to read the value.
 *
 * Bars are measured against the largest row, not against a total, so one dominant row does not flatten everything else
 * into invisibility.
 */
import { computed } from 'vue';
import Bars from './charts/Bars.vue';
import EstimateMark from './EstimateMark.vue';
import MoneyText from './MoneyText.vue';
import { formatNumber, quantityDecimals } from '../lib/format.js';
import { isAvailable } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    rows: { type: Array, default: () => [] },
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    /** Field on each row that holds the label. */
    labelKey: { type: String, default: 'label' },
    secondaryKey: { type: String, default: null },
    /** Field on each row that holds what is counted beside the figure, as the metric it arrives as. */
    countKey: { type: String, default: null },
    /** Dictionary key for the counted noun beside the figure, e.g. 'sales.orders'. */
    countLabel: { type: String, default: null },
    emptyText: { type: String, default: null },
});

const { t, tn, locale } = useI18n();
const items = computed(() => props.rows.map((row, index) => ({ key: row.key ?? row.partner_odoo_id ?? index, name: row[props.labelKey] ?? row.name, value: row.value, note: props.secondaryKey ? row[props.secondaryKey] : null, row })));

function count(row) {
    if (!props.countLabel || !isAvailable(row[props.countKey])) return null;
    const { value } = row[props.countKey];
    // The whole phrase comes from the dictionary: Arabic puts the noun in a different form
    // for one, two, a few and many, so a number with a fixed suffix glued on cannot be right.
    return tn(props.countLabel, Number(value), { n: formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) }) });
}
</script>

<template>
  <Bars v-if="rows.length" :items="items" ranked bare :currency="currency" :decimals="decimals">
    <template #figure="{ item }"><span class="num"><MoneyText :value="item.row.value" :currency="currency" :decimals="decimals" :show-currency="false" /></span><small v-if="count(item.row)"><span class="num">{{ count(item.row) }}</span> <EstimateMark :metric="item.row[countKey]" /></small></template>
  </Bars>
  <p v-else class="t-body-sm bars__empty">{{ emptyText ?? t('table.noResults') }}</p>
</template>

<style scoped>
.bars__empty { margin: 0; padding: var(--space-3) 0; color: var(--text-3); }
</style>

<script setup>
/*
 * A ranked breakdown — top customers, products, salespeople. A horizontal bar behind each
 * row shows the share, but the figure itself is always printed: the bar is an aid, never
 * the only way to read the value.
 *
 * The share is computed from the largest row, not from a total, so one dominant row does
 * not flatten everything else into invisibility.
 */
import { computed } from 'vue';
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

const maximum = computed(() => {
    let max = 0;
    props.rows.forEach((row) => {
        const value = Number(row.value ?? 0);
        if (Number.isFinite(value) && value > max) max = value;
    });
    return max;
});

function share(row) {
    if (maximum.value <= 0) return 0;
    const value = Number(row.value ?? 0);
    if (!Number.isFinite(value) || value <= 0) return 0;
    return Math.max(2, Math.round((value / maximum.value) * 100));
}

function count(row) {
    if (!props.countLabel || !isAvailable(row[props.countKey])) return null;
    const { value } = row[props.countKey];
    // The whole phrase comes from the dictionary: Arabic puts the noun in a different form
    // for one, two, a few and many, so a number with a fixed suffix glued on cannot be right.
    return tn(props.countLabel, Number(value), { n: formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) }) });
}
</script>

<template>
    <ol v-if="rows.length" class="bars">
        <li v-for="(row, index) in rows" :key="row.key ?? row.partner_odoo_id ?? index" class="bars__row">
            <span class="bars__fill" :style="{ width: `${share(row)}%` }" aria-hidden="true" />
            <span class="bars__rank num" aria-hidden="true">{{ index + 1 }}</span>
            <span class="bars__label">
                <bdi class="bars__name">{{ row[labelKey] ?? row.name }}</bdi>
                <span v-if="secondaryKey && row[secondaryKey]" class="bars__secondary mono">{{ row[secondaryKey] }}</span>
            </span>
            <span class="bars__meta">
                <span v-if="count(row)" class="t-body-sm bars__count">
                    <span class="num">{{ count(row) }}</span>
                    <EstimateMark :metric="row[countKey]" />
                </span>
                <span class="bars__value num">
                    <MoneyText :value="row.value" :currency="currency" :decimals="decimals" :show-currency="false" />
                </span>
            </span>
        </li>
    </ol>
    <p v-else class="t-body-sm bars__empty">{{ emptyText ?? t('table.noResults') }}</p>
</template>

<style scoped>
.bars {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}
.bars__row {
    position: relative;
    display: flex;
    align-items: center;
    gap: var(--space-2);
    padding: var(--space-2) var(--space-3);
    border-radius: var(--radius-sm);
    overflow: hidden;
    min-height: 40px;
}
/*
 * Mirrors in Arabic, like `RankingPanel`'s and unlike `ProgressBar`'s — see the note there.
 * This is an inline bar behind a row of text, not a gauge: it begins where its row begins.
 */
.bars__fill {
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0;
    background: var(--brand-50);
    border-radius: var(--radius-sm);
    transition: width var(--time-slow) var(--spring);
}
.bars__rank {
    position: relative;
    width: 18px;
    flex-shrink: 0;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-subtle);
}
.bars__label {
    position: relative;
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}
.bars__name {
    /*
     * <bdi> reads the name's own direction, so "Medora Trading Co." keeps its full stop at
     * the end and an Arabic name keeps its own order. align-self stops the box from being
     * stretched by the column: stretched, it aligned its text to ITS direction's end and
     * stranded every foreign name at the far edge of the row, away from its rank.
     */
    align-self: start;
    max-width: 100%;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
    overflow-wrap: anywhere;
}
.bars__secondary {
    color: var(--text-subtle);
    font-size: var(--type-0);
}
.bars__meta {
    position: relative;
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    flex-shrink: 0;
}
.bars__count {
    color: var(--text-muted);
}
.bars__value {
    font-weight: 500;
    font-size: var(--type-1);
    color: var(--text);
}
.bars__empty {
    margin: 0;
    color: var(--text-subtle);
    padding: var(--space-3) 0;
}
</style>

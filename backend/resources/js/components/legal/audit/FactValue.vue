<script setup>
/* One recorded value, printed as the kind of thing the server says it is. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { monthLabel } from '../../../lib/legalAudit.js';
import { decimalsOf } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    value: { type: [String, Number], default: null },
    /** money | quantity | count | date | month | text */
    kind: { type: String, default: 'text' },
    currency: { type: String, default: null },
    /** To how many places the source writes this currency. */
    decimals: { type: Number, default: null },
});

const { locale } = useI18n();
const figure = computed(() => ['quantity', 'count'].includes(props.kind));

const said = computed(() => {
    if (props.kind === 'date') return formatDate(props.value, locale.value);
    if (props.kind === 'month') return monthLabel(props.value, locale.value);
    if (!figure.value) return String(props.value);

    // A quantity is kept to six places and read to the ones that say something.
    const kept = String(props.value).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');

    return formatNumber(kept, { locale: locale.value, decimals: decimalsOf(kept, 0) });
});
</script>

<template>
  <span v-if="value === null || value === ''" class="none">—</span>
  <MoneyText v-else-if="kind === 'money'" :value="value" :currency="currency" :decimals="decimals" />
  <span v-else-if="figure" class="num">{{ said }}</span>
  <bdi v-else>{{ said }}</bdi>
</template>

<style scoped>
.none { color: var(--text-subtle); }
</style>

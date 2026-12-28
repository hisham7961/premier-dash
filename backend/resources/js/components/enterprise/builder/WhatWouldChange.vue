<script setup>
/* What another way of reading would change of what is here already: how much, in which fields and months, and by how much money. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import { formatNumber } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ told: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.changes.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const money = (amount, { currency, decimals }) => `${formatDecimal(amount, { decimals, locale: locale.value })} ${currency}`;
const listed = (rows, of) => rows.map((one) => `${of(one)} (${number(one.times)})`).join(locale.value === 'ar' ? '، ' : ', ');
const columns = computed(() => ['field', 'before', 'after'].map((key) => ({ key, label: word(key), primary: key === 'field', align: key === 'field' ? undefined : 'end' })));
const rows = computed(() => props.told.money.map((one) => ({ id: `${one.field}-${one.currency}`, field: say(one.label), before: money(one.before, one), after: money(one.after, one) })));
</script>

<template>
  <div class="told" role="status">
    <p class="sum">{{ word('sum', { changed: number(told.changed), all: number(told.looked_at) }) }}</p>
    <p v-if="told.all > told.looked_at" class="quiet">{{ word('more', { all: number(told.all) }) }}</p>
    <p v-if="told.fields.length > 0">{{ word('fields') }} {{ listed(told.fields, ({ label }) => say(label)) }}</p>
    <p v-if="told.months.length > 0">{{ word('months') }} {{ listed(told.months, ({ month }) => month) }}</p>
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" framed>
      <template #cell-before="{ row }"><bdi dir="ltr">{{ row.before }}</bdi></template><template #cell-after="{ row }"><bdi dir="ltr">{{ row.after }}</bdi></template>
    </DataTable>
    <p v-if="told.money_is_hidden" class="quiet">{{ word('moneyHidden') }}</p>
    <p v-if="told.not_known.length > 0" class="quiet">{{ word('notKnown') }} {{ listed(told.not_known, ({ label }) => say(label)) }}</p>
    <p class="quiet">{{ word('nothingDone') }}</p>
  </div>
</template>

<style scoped>
.told { display: grid; gap: var(--space-2); }
.told p { margin: 0; font-size: var(--type-1); }
.told .sum { font-weight: 500; }
.told .quiet { color: var(--text-muted); font-size: var(--type-1); }
</style>

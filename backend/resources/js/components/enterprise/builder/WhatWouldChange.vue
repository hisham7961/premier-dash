<script setup>
/* What another way of reading would change of what is here already: how much of it, in which months and fields, and by how much money. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import { formatNumber } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ told: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.changes.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const money = (amount, { currency, decimals }) => `${formatDecimal(amount, { decimals, locale: locale.value })} ${currency}`;
const listed = (rows, of) => rows.map((one) => `${of(one)} (${number(one.times)})`).reduce((line, one) => inOneLine([line, one], locale.value), '');
/** The months that would change, the more of them the higher. */
const months = computed(() => { const most = Math.max(1, ...props.told.months.map(({ times }) => times)); return props.told.months.map((one) => ({ ...one, high: `${Math.max(6, (one.times / most) * 72)}px` })); });
const columns = computed(() => ['field', 'before', 'after'].map((key) => ({ key, label: word(key), primary: key === 'field', align: key === 'field' ? undefined : 'end' })));
const rows = computed(() => props.told.money.map((one) => ({ id: `${one.field}-${one.currency}`, field: say(one.label), before: money(one.before, one), after: money(one.after, one) })));
</script>

<template>
  <div class="told" role="status">
    <span v-if="told.looked_at > 0" class="bar" aria-hidden="true"><i :style="{ inlineSize: `${(told.changed / told.looked_at) * 100}%` }" /></span>
    <p class="sum">{{ word('sum', { changed: number(told.changed), all: number(told.looked_at) }) }}</p>
    <p v-if="told.all > told.looked_at" class="quiet">{{ word('more', { all: number(told.all) }) }}</p>
    <div v-if="months.length > 0"><p class="quiet">{{ word('months') }}</p><ul class="months"><li v-for="one in months" :key="one.month"><i aria-hidden="true" :style="{ blockSize: one.high }" /><b>{{ number(one.times) }}</b><bdi>{{ one.month }}</bdi></li></ul></div>
    <p v-if="told.fields.length > 0">{{ word('fields') }} {{ listed(told.fields, ({ label }) => say(label)) }}</p>
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" framed>
      <template #cell-before="{ row }"><bdi dir="ltr">{{ row.before }}</bdi></template><template #cell-after="{ row }"><bdi dir="ltr">{{ row.after }}</bdi></template>
    </DataTable>
    <p v-if="told.money_is_hidden" class="quiet">{{ word('moneyHidden') }}</p>
    <p v-if="told.not_known.length > 0" class="quiet">{{ word('notKnown') }} {{ listed(told.not_known, ({ label }) => say(label)) }}</p>
    <p class="quiet">{{ word('nothingDone') }}</p>
  </div>
</template>

<style scoped>
.told { display: grid; gap: var(--space-3); min-inline-size: 0; }
.told p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.told .sum { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.told .quiet { color: var(--text-muted); }
.bar { block-size: 20px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 12%, transparent); overflow: hidden; }
.bar i { display: block; min-inline-size: 8px; block-size: 100%; border-radius: var(--corner-pill); background: var(--amber-hue); }
/* Months run from left to right in both languages. */
.months { direction: ltr; display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); }
.months li { display: grid; justify-items: center; align-content: end; gap: var(--space-1); }
.months i { inline-size: 28px; border-radius: var(--corner-small); background: var(--amber-hue); }
.months bdi { color: var(--text-muted); }
</style>

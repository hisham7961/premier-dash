<script setup>
/*
 * What was booked in one month: each entry somebody typed, with what it rests on, and the lines that
 * came in files. An entry is never changed here. A mistake is reversed by a second one, and both stay.
 */
import { computed } from 'vue';
import EntryLines from './EntryLines.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { amount } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { isolateFigures } from '../../figureText.js';
import { unavailableText } from '../../../lib/metric.js';
import { useAbout } from '../../../composables/useEntityRecord.js';
import { wayOf } from '../../../lib/ownBooks.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ month: { type: String, required: true } });
defineEmits(['reverse']);

const { t, locale } = useI18n();
const booked = useAbout((entity, signal) => api.bookedIn(entity, props.month, signal), () => props.month);
const it = computed(() => booked.data.value.data);

const date = (value) => formatDate(value, locale.value);
const account = ({ name, code }) => [name, code].filter(Boolean).join(' ');
const paperOf = (document) => (document.title_masked ? t('legal.record.paperWithheld') : inLanguage(locale.value, document.title, document.title_ar));
const rows = computed(() => it.value.entries.map((one) => ({
    key: one.id, entry: one,
    name: one.description ?? t('legal.books.entry.between', { debit: one.debit.name, credit: one.credit.name }),
    about: [
        t('legal.books.entry.sides', { debit: account(one.debit), credit: account(one.credit) }),
        one.reference ? t('legal.books.entry.numbered', { on: date(one.date), number: one.reference }) : date(one.date),
        one.reverses ? t('legal.books.entry.reverses', { on: date(one.reverses.date), why: one.reversal_reason }) : null,
        one.reversed_by ? t('legal.books.entry.reversedBy', { on: date(one.reversed_by.date) }) : null,
        one.source_note ? t('legal.books.entry.restsOn', { what: one.source_note }) : null,
        one.document ? t('legal.books.entry.restsOn', { what: paperOf(one.document) }) : null,
        ...(one.before_the_rule ? [t('legal.books.entry.by', { who: nameIn(one.booked_by), on: date(one.booked_at) })] : []),
        ...wayOf(one, { t, locale: locale.value }),
    ],
    amount: amount(one.amount, one.currency, locale.value),
    state: one.reversed_by ? t('legal.books.entry.isReversed') : one.reverses ? t('legal.books.entry.isReversal') : null,
    tone: 'neutral',
})));
</script>

<template>
  <ResourceState :resource="booked" :rows="2">
    <p v-if="it.why_not" class="month__closed">{{ isolateFigures(unavailableText(it.why_not, t, locale)) }}</p>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template #aside="{ row }"><bdi class="month__amount">{{ row.amount }}</bdi></template>
      <template #acts="{ row }">
        <UiButton v-if="row.entry.may.reverse" size="sm" variant="ghost" @click="$emit('reverse', row.entry, row)">{{ t('legal.books.entry.reverse') }}</UiButton>
      </template>
    </RowList>
    <template v-if="it.lines.length > 0">
      <p class="month__files">{{ t('legal.books.months.fromFiles') }}</p>
      <EntryLines :lines="it.lines" />
      <p v-if="it.lines_in_all > it.lines.length" class="month__more">{{ t('legal.books.months.latest', { n: formatNumber(it.lines.length, { locale }), all: formatNumber(it.lines_in_all, { locale }) }) }}</p>
    </template>
  </ResourceState>
</template>

<style scoped>
.month__closed { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.month__amount { font-size: var(--type-1); font-weight: var(--weight-word); font-variant-numeric: tabular-nums; color: var(--text); white-space: nowrap; }
.month__files { margin: var(--space-3) 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.month__more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
</style>

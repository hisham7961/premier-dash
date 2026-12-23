<script setup>
/*
 * The books of a company that keeps them outside Odoo, brought in as files.
 *
 * A file is read and shown first. It counts for nothing until somebody takes it in, and it is taken
 * in whole or not at all.
 */
import { computed } from 'vue';
import BookLines from './BookLines.vue';
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { currencyOptions } from '../../../lib/entityForms.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatDateRange, formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { nameOf, textOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { entityId, company, may, dialog, paper } = useEntityRecord();
const books = useAbout((entity, signal) => api.books(entity, signal));
const meta = computed(() => books.data.value?.meta ?? null);

/** A file is brought in, taken in and put away by whoever may read what is in it. */
const mayKeep = computed(() => may.write && !meta.value?.why_no_entries);

const TONES = { read: 'info', accepted: 'positive' };
const by = (name, at) => (at ? t('legal.record.byOn', { who: nameIn(name), on: formatDate(at, locale.value) }) : null);
const rows = computed(() => (books.data.value?.data ?? []).map((one) => ({
    key: one.id, book: one,
    name: one.file_name,
    about: [one.covers_from ? formatDateRange(one.covers_from, one.covers_to, locale.value) : null, one.currency].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
    state: nameOf(one.state_name, locale.value), tone: TONES[one.state] ?? 'neutral', open: one.state === 'read',
    facts: [
        { key: 'new', label: t('legal.books.new'), value: tn('legal.books.lines', one.rows.new) },
        { key: 'repeated', label: t('legal.books.repeated'), value: one.rows.repeated > 0 ? tn('legal.books.lines', one.rows.repeated) : null },
        { key: 'refused', label: t('legal.books.refused'), value: one.rows.refused > 0 ? tn('legal.books.lines', one.rows.refused) : null },
        { key: 'read', label: t('legal.books.read'), value: by(one.read_by, one.read_at), sentence: true },
        { key: 'accepted', label: t('legal.books.accepted'), value: by(one.accepted_by, one.accepted_at), sentence: true },
        { key: 'closed', label: nameOf(one.state_name, locale.value), value: by(one.closed_by, one.closed_at), sentence: true },
        { key: 'why', label: t('legal.shared.why'), value: one.closing_reason },
        { key: 'source', label: t('legal.record.source'), value: one.source_note },
        { key: 'paper', label: t('legal.record.paper'), value: one.document ? (one.document.title_masked ? t('legal.record.paperWithheld') : inLanguage(locale.value, one.document.title, one.document.title_ar)) : null },
    ],
})));

const columnsOf = (needed) => formatList(meta.value.columns.filter((column) => column.needed === needed).map((column) => nameOf(column, locale.value)), locale.value);
const read = () => dialog.ask({
    title: t('legal.books.add'), action: t('legal.books.readFile'), said: '',
    body: t('legal.books.addBody', { needed: columnsOf(true), more: columnsOf(false) }),
    fields: [
        { key: 'file', type: 'file', label: t('legal.books.file'), hint: t('legal.books.fileHint'), accept: '.csv,.xlsx', required: true },
        { key: 'currency', type: 'choice', label: t('legal.books.currency'), hint: t('legal.books.currencyHint'), start: company.value?.functional_currency ?? '', options: currencyOptions(locale.value, [company.value?.functional_currency]), wide: true },
        { key: 'source_note', type: 'text', label: t('legal.record.source'), wide: true },
        paper(),
    ],
    send: (sent) => api.readBooks(entityId.value, sent),
});
const accept = (book) => dialog.ask({
    title: t('legal.books.accept'), body: tn('legal.books.acceptBody', book.rows.new), action: t('legal.books.accept'),
    send: () => api.acceptBooks(entityId.value, book.id),
});
const close = (book) => dialog.ask({
    title: t(`legal.books.close.${book.state}`), body: t(`legal.books.closeBody.${book.state}`), action: t(`legal.books.close.${book.state}`), danger: book.state === 'accepted',
    fields: [{ key: 'reason', type: 'text', label: t('legal.shared.why'), required: book.state === 'accepted', wide: true }],
    send: (sent) => api.closeBooks(entityId.value, book.id, sent),
});
</script>

<template>
  <PageSection :title="t('legal.books.title')" :subtitle="meta ? textOf(meta.note, locale) : null">
    <template v-if="mayKeep && meta?.source" #actions>
      <UiButton size="sm" @click="read">{{ t('legal.books.add') }}</UiButton>
    </template>
    <ResourceState :resource="books" :rows="2">
      <p v-if="!meta.source" class="books__none">{{ t('legal.books.noSource') }}</p>
      <OpeningRows v-else-if="rows.length > 0" v-slot="{ row }" :rows="rows">
        <FactList :facts="row.facts" />
        <BookLines :key="row.key" :book="row.key" :start="row.book.state === 'read'" />
        <p v-if="row.book.may_be_accepted && row.book.typed_entries > 0" class="books__why">{{ tn('legal.books.typedToo', row.book.typed_entries) }}</p>
        <p v-if="row.book.state === 'read' && !row.book.may_be_accepted" class="books__why">{{ t(row.book.rows.refused > 0 ? 'legal.books.notWhole' : 'legal.books.nothingNew') }}</p>
        <div v-if="mayKeep && ['read', 'accepted'].includes(row.book.state)" class="books__acts">
          <UiButton v-if="row.book.may_be_accepted" size="sm" variant="primary" @click="accept(row.book)">{{ t('legal.books.accept') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="close(row.book)">{{ t(`legal.books.close.${row.book.state}`) }}</UiButton>
        </div>
      </OpeningRows>
      <p v-else class="books__none">{{ t('legal.books.none') }}</p>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.books__none { margin: 0; padding: 12px 16px; border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.books__why { margin: 12px 0 0; font-size: 14px; line-height: 1.7; color: var(--text); }
.books__acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 12px; }
</style>

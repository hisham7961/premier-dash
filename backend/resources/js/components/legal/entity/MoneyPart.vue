<script setup>
/* A company's financial year, how it is taxed, its accounts, and where its books are kept. */
import { computed, useTemplateRef } from 'vue';
import BankRequests from './BankRequests.vue';
import BookRights from './BookRights.vue';
import BooksComplete from './BooksComplete.vue';
import BooksInHand from './BooksInHand.vue';
import BooksSection from './BooksSection.vue';
import FactSection from './FactSection.vue';
import MonthsSection from './MonthsSection.vue';
import StatementsSection from './StatementsSection.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDateRange } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { isNotOnOdoo, readsOwnEntries } from '../../../lib/legalEntities.js';
import { textOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { company, may } = useEntityRecord();

/** A draft in the list of what is on its way is put right in the form that writes entries. */
const months = useTemplateRef('months');

const calendar = useAbout((entity, signal) => api.calendar(entity, { grain: 'year' }, signal));
/** The financial year today falls in, or why there is none to name. */
const says = computed(() => {
    const meta = calendar.data.value?.meta;
    if (!meta) return null;

    return meta.today
        ? t('legal.record.yearNow', { name: meta.today.name, span: formatDateRange(meta.today.from, meta.today.to, locale.value) })
        : textOf(meta, locale.value);
});
/** What is on record about the places it answers to, beside its own year and not in place of it. */
const there = computed(() => (calendar.data.value?.meta.years_of_places ?? []).map((year) => ({ id: year.id, says: textOf(year, locale.value) })));
</script>

<template>
  <FactSection kind="fiscal_period">
    <p v-if="says" class="year">{{ isolateFigures(says) }}</p>
    <p v-for="year in there" :key="year.id" class="year">{{ year.says }}</p>
  </FactSection>
  <FactSection kind="tax_classification" />
  <FactSection kind="tax_residency" />
  <FactSection kind="bank_account" />
  <BankRequests />
  <FactSection kind="accounting_source" />
  <template v-if="may.entries">
    <!-- What waits for a person, then how far the books can be relied on, then what they hold. -->
    <BooksInHand @change="months.change($event)" />
    <BooksComplete v-if="isNotOnOdoo(company)" />
    <MonthsSection ref="months" />
  </template>
  <StatementsSection v-if="may.entries && readsOwnEntries(company)" />
  <BooksSection v-if="may.entries || may.money" />
  <BookRights v-if="may.givesBooks" />
</template>

<style scoped>
.year { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>

<script setup>
/* A company's financial year, how it is taxed, its accounts, and where its books are kept. */
import { computed, useTemplateRef } from 'vue';
import BankRequests from './BankRequests.vue';
import BookRights from './BookRights.vue';
import BooksComplete from './BooksComplete.vue';
import BooksInHand from './BooksInHand.vue';
import BooksSection from './BooksSection.vue';
import Desk from '../Desk.vue';
import FactSection from './FactSection.vue';
import Gripping from '../../layout/Gripping.vue';
import PageComing from '../../layout/PageComing.vue';
import MonthsSection from './MonthsSection.vue';
import StatementsSection from './StatementsSection.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDateRange, formatMonthOfYear } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { isNotOnOdoo, readsOwnEntries } from '../../../lib/legalEntities.js';
import { today } from '../../../lib/legalRisk.js';
import { factRow, nameOf, textOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const nextMonth = (day) => { const [y, m] = day.split('-').map(Number); return m === 12 ? `${y + 1}-01-01` : `${y}-${String(m + 1).padStart(2, '0')}-01`; };
const { company, may, facts, words, catalogue } = useEntityRecord();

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
/** The year now, a mark a month: those that are over, the one that runs, and those that did not happen yet. */
const year = computed(() => {
    const now = calendar.data.value?.meta.today;
    if (!now) return null;
    const [this_month, last] = [today().slice(0, 7), now.to.slice(0, 7)];
    const months = [];
    for (let day = `${now.from.slice(0, 7)}-01`; day.slice(0, 7) <= last && months.length < 24; day = nextMonth(day)) {
        const key = day.slice(0, 7);
        months.push({ key, name: formatMonthOfYear(day, locale.value), look: key > this_month ? 'open' : 'full', hue: key === this_month ? 'lime' : key > this_month ? 'graphite' : 'sky' });
    }

    return { ...now, months };
});
const accounts = computed(() => {
    const kind = catalogue.factKinds.bank_account;

    return kind ? (facts.data.value?.data ?? []).filter(({ fact_key: key, state }) => key === 'bank_account' && state === 'in_force').map((fact) => factRow(fact, kind, words.value)) : [];
});
const bank = computed(() => nameOf(catalogue.factKinds.bank_account, locale.value) ?? '');
/** One line of the year then says so, and no piece stands there for it. */
const hasNoAccount = computed(() => facts.data.value !== null && accounts.value.length === 0);
/** Whether the year stands alone or beside its accounts is known once both have answered, and until then one piece keeps their place. */
const isComing = computed(() => (calendar.data.value === null && !calendar.blocked.value) || (facts.data.value === null && ['idle', 'loading'].includes(facts.state.value)));
/** What is on record about the places it answers to, beside its own year and not in place of it. */
const there = computed(() => (calendar.data.value?.meta.years_of_places ?? []).map((year) => ({ id: year.id, says: textOf(year, locale.value) })));
</script>

<template>
  <PageComing v-if="isComing" state="loading" form="lead" :rows="[347]" />
  <Gripping v-else form="step" :rows="[170, 150]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="t('legal.folder.yearNow')" :wide="12" :grips="grips">
        <template v-if="year">
          <p class="year__name big"><bdi>{{ year.name }}</bdi></p>
          <p class="year__span">{{ isolateFigures(formatDateRange(year.from, year.to, locale)) }}</p>
          <div class="year__months" aria-hidden="true">
            <span v-for="month in year.months" :key="month.key"><Stretch :look="month.look" :hue="month.hue" /><small>{{ month.name }}</small></span>
          </div>
        </template>
        <p v-else-if="says" class="year__why">{{ isolateFigures(says) }}</p>
        <p v-for="one in there" :key="one.id" class="year__there">{{ one.says }}</p>
        <p v-if="hasNoAccount" class="year__there">{{ bank }}: {{ t('legal.record.none') }}</p>
      </Tile>
    </template>
    <template v-if="accounts.length > 0" #beside="{ grips }">
      <Tile hue="azure" :title="bank" :wide="12" :grips="grips">
        <ul class="banks"><li v-for="one in accounts" :key="one.key"><b><bdi>{{ one.name }}</bdi></b><span v-if="one.aside">{{ isolateFigures(one.aside) }}</span></li></ul>
      </Tile>
    </template>
    <FactSection kind="accounting_source" />
  </Gripping>

  <template v-if="may.entries">
    <!-- What waits for a person, then how far the books can be relied on, then what they hold. -->
    <BooksInHand @change="months.change($event)" />
    <Desk even>
      <MonthsSection ref="months" />
      <template v-if="isNotOnOdoo(company)" #side><BooksComplete /></template>
    </Desk>
  </template>
  <StatementsSection v-if="may.entries && readsOwnEntries(company)" />

  <Desk even>
    <FactSection kind="fiscal_period" />
    <FactSection kind="tax_classification" />
    <FactSection kind="tax_residency" />
    <BooksSection v-if="may.entries || may.money" />
    <template #side>
      <FactSection kind="bank_account" told="beside" />
      <BankRequests />
      <BookRights v-if="may.givesBooks" />
    </template>
  </Desk>
</template>

<style scoped>
.year__name { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); }
.year__span { margin: var(--space-1) 0 0; font-size: var(--type-2); color: var(--text-2); }
.year__why { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); }
.year__there { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
/* Time runs from left to right in both languages. */
.year__months { direction: ltr; display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: var(--space-1); margin-block-start: auto; padding-block-start: var(--space-6); }
.year__months span { display: grid; gap: var(--space-2); min-width: 0; }
.year__months small { overflow: hidden; font-size: var(--type-0); color: var(--text-3); text-align: center; white-space: nowrap; }
.year__months :deep(svg) { block-size: 72px; }
.banks { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.banks li { display: grid; min-width: 0; }
.banks b { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
@media (max-width: 640px) { .year__months small { display: none; } .year__months :deep(svg) { block-size: 48px; } }
</style>

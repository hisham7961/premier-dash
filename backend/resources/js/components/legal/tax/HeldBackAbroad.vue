<script setup>
/*
 * Tax that customers in other countries held back, as the documents of one period say it, waiting to
 * be put on the register of credits. One country at a time, because that is how a law gives it back
 * and how an authority proves it.
 *
 * Nothing listed here comes off a tax. A document that is on the register already says so.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import BookPicker from '../filings/BookPicker.vue';
import FoldedPart from '../FoldedPart.vue';
import MoneyText from '../../MoneyText.vue';
import NothingYet from '../NothingYet.vue';
import OpenableLink from '../OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import PeriodPicker from '../PeriodPicker.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { taxLedger as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useEntityBooks } from '../../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { choices as listed } from '../../../lib/legalRisk.js';
import { unavailableText } from '../../../lib/metric.js';
import { amountIn } from '../../../lib/taxCredits.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Whether this reader may put something on the register now. */
    mayRecord: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const { entityId, books, book, closed, choose } = useEntityBooks();
const { period } = useFilingPeriod();
const choices = useChoices();
const word = (key, values) => t(`legal.taxEntry.credits.abroad.${key}`, values);
const counted = (key, n) => tn(`legal.taxEntry.credits.${key}`, n, { n: formatNumber(n, { locale: locale.value }) });

const list = useEntityResource(
    async (entity, signal) => (closed.value
        ? { data: null }
        : api.heldBackAbroad(entity, { company_id: book.value?.id, from: period.value.from, to: period.value.to }, signal)),
    () => `${book.value?.id} ${closed.value} ${period.value.key}`,
);
const found = computed(() => list.data.value?.data ?? null);
const meta = computed(() => list.data.value?.meta ?? {});

/* ── A line for each country ───────────────────────────────────────────────────────────── */

const sentence = (metric) => amountIn(metric.value, metric.currency, locale.value);
const lineOf = (one) => ({
    key: one.id,
    one,
    name: one.name,
    about: [
        formatDate(one.on, locale.value),
        one.customer?.name && asWritten(one.customer.name),
        t('legal.taxEntry.credits.ofIncome', { amount: amountIn(one.income, one.currency, locale.value) }),
    ],
    state: one.credit_id === null ? undefined : word('onRegister'),
    tone: 'neutral',
});
const rows = computed(() => (found.value?.countries ?? []).map((country) => ({
    key: country.code,
    country,
    name: inLocale(country, 'name', locale.value),
    about: [
        country.waiting > 0 ? counted('abroad.waiting', country.waiting) : word('allOn'),
        country.income && t('legal.taxEntry.credits.income', { amount: sentence(country.income) }),
        !country.is_on_record && country.waiting > 0 && { text: word('notOnRecord'), tone: 'danger' },
    ],
    documents: country.documents.map(lineOf),
    waits: country.documents.filter((one) => one.credit_id === null),
})));
/** What is in no line above, and why. */
const remarks = computed(() => {
    const { not_listed: more = 0, unplaced = 0, unsorted = 0, incomplete = null } = found.value ?? {};

    return [
        more > 0 && { text: counted('abroad.notListed', more) },
        unplaced > 0 && { text: counted('abroad.unplaced', unplaced) },
        unsorted > 0 && { text: counted('abroad.unsorted', unsorted), to: { name: 'legal.tax' } },
        incomplete && { text: unavailableText(incomplete, t, locale.value) },
        rows.value.length > 0 && meta.value.names_withheld && { text: t('legal.shared.namesWithheld') },
    ].filter(Boolean);
});

/* ── Putting one country's on the register ─────────────────────────────────────────────── */

const putting = ref(null);
const form = computed(() => {
    const row = putting.value;
    if (row === null) return null;

    const places = found.value.claimed_in;

    return {
        title: word('putIn', { place: asWritten(row.name) }),
        action: word('put'),
        body: word('putBody'),
        said: t('legal.taxEntry.proposed'),
        size: 'lg',
        fields: [
            {
                key: 'documents', type: 'several', label: word('documents'), required: true,
                options: row.waits.map((one) => ({ value: String(one.id), label: `${one.name} (${formatDate(one.on, locale.value)})` })),
                start: row.waits.map(({ id }) => String(id)),
            },
            // One place is no choice. Where there are more, the first is where it would be claimed.
            ...(places.length > 1 ? [{
                key: 'jurisdiction_id', type: 'choice', label: word('claimedIn'), required: true,
                options: places.map((place) => ({ value: place.id, label: inLocale(place, 'name', locale.value) })), start: places[0].id,
            }] : []),
            { key: 'eligibility', type: 'choice', label: t('legal.taxEntry.credits.eligibility'), options: listed(meta.value.eligibilities, t, 'legal.taxEntry.credits.may'), required: true },
            choices.paper(entityId.value, { key: 'document_id', label: t('legal.taxEntry.credits.paper'), hint: word('paperHint'), required: true }),
            { key: 'eligibility_basis', type: 'bothLong', label: t('legal.taxEntry.basis'), required: true },
        ],
        send: ({ documents, ...body }) => api.putHeldBackAbroad(entityId.value, {
            ...body,
            company_id: book.value.id, country: row.country.code, period_from: found.value.period.from, period_to: found.value.period.to,
            documents: documents.map(Number),
        }),
    };
});
const mayPut = (row) => props.mayRecord && book.value !== null && row.country.is_on_record && row.waits.length > 0;
function done() {
    list.load();
    emit('changed');
}
</script>

<template>
  <PageSection :title="word('title')" :subtitle="word('body')">
    <template #actions>
      <BookPicker in-place :books="books" :book="book" @choose="choose" />
      <PeriodPicker in-place class="period" />
    </template>
    <ResourceState :resource="list" :rows="3">
      <NothingYet v-if="found === null" :text="t('legal.frame.closedBooks')" />
      <p v-else-if="found.why" class="remark">{{ isolateFigures(unavailableText(found.why, t, locale)) }}</p>
      <template v-else>
        <RowList v-if="rows.length > 0" :rows="rows">
          <template #aside="{ row }"><MoneyText v-if="row.country.held_back" class="amount" :metric="row.country.held_back" /></template>
          <template #within="{ row }">
            <FoldedPart :label="counted('documents', row.documents.length)">
              <RowList bare :rows="row.documents"><template #aside="{ row: { one } }"><MoneyText :value="one.held_back" :currency="one.currency" /></template></RowList>
            </FoldedPart>
          </template>
          <template v-if="mayRecord" #acts="{ row }">
            <UiButton v-if="mayPut(row)" size="sm" :aria-label="word('putIn', { place: row.name })" @click="putting = row">{{ word('put') }}</UiButton>
          </template>
        </RowList>
        <NothingYet v-else :text="word('none')" />
        <p v-for="remark in remarks" :key="remark.text" class="remark">
          {{ isolateFigures(remark.text) }}
          <OpenableLink v-if="remark.to" :to="remark.to">{{ word('sort') }}</OpenableLink>
        </p>
        <p class="remark">{{ inLocale(meta, 'note', locale) }}</p>
      </template>
    </ResourceState>
    <ActForm v-if="form" open v-bind="form" @close="putting = null" @done="done" />
  </PageSection>
</template>

<style scoped>
.amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.period { flex: 0 1 200px; }
.remark { max-width: 78ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.remark a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>

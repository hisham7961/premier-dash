<script setup>
/*
 * What the entity's tax comes to in each other place where it is registered for one, by that place's
 * own rules and in its currency. None of it is added to the position of its own country, nor one of
 * them to another.
 *
 * A document that neither a rule nor the record places is in no figure. How many there are is said,
 * and why.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FigureStrip from '../../FigureStrip.vue';
import OpenableLink from '../OpenableLink.vue';
import OptionalSection from '../OptionalSection.vue';
import { isolateFigures } from '../../figureText.js';
import { taxFigures as api } from '../../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../../composables/useLegalScope.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateRange, formatList, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { period } = useFilingPeriod();
const word = (key, params) => t(`legal.tax.abroad.${key}`, params);

const abroad = useEntityResource(
    (entity, signal) => api.abroad(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);
const rows = computed(() => abroad.data.value?.data ?? []);
const severalBooks = computed(() => new Set(rows.value.map(({ company }) => company.id)).size > 1);

/** A count as a sentence, or nothing where the question does not arise for this tax. */
const counted = (key, n) => (n === null ? null : tn(`legal.tax.abroad.${key}`, n, { n: formatNumber(n, { locale: locale.value }) }));

function factsOf({ place, company, documents }) {
    const whole = place.registered.from === period.value.from && place.registered.to === period.value.to;

    return [
        severalBooks.value && { key: 'books', label: t('legal.filing.books'), value: asWritten(inLocale(company, 'name', locale.value)) },
        !whole && { key: 'days', label: word('registered'), value: formatDateRange(place.registered.from, place.registered.to, locale.value) },
        documents && {
            key: 'there', label: word('there'), sentence: true,
            value: [counted('sales', documents.sales), counted('purchases', documents.purchases)].filter(Boolean).join(' '),
            note: formatList(documents.said_by.map((one) => word('by', { what: inLocale(one, 'label', locale.value), n: formatNumber(one.sales, { locale: locale.value }) })), locale.value) || null,
        },
        documents && (documents.open_sales > 0 || documents.open_purchases > 0) && {
            key: 'open', label: word('open'), sentence: true,
            value: [documents.open_sales > 0 && counted('sales', documents.open_sales), documents.open_purchases > 0 && counted('purchases', documents.open_purchases)].filter(Boolean).join(' '),
            note: documents.why_open ? saidIn(documents.why_open, locale.value) : null,
        },
    ].filter(Boolean);
}

const places = computed(() => rows.value.map((row) => ({
    key: `${row.kind} ${row.place.id} ${row.company.id}`,
    title: word('in', { tax: inLocale(row, 'label', locale.value), place: asWritten(inLocale(row.place, 'name', locale.value)) }),
    facts: factsOf(row),
    figures: row.figures.map((figure) => ({ key: figure.key, label: inLocale(figure, 'label', locale.value), metric: figure.amount })),
    refused: row.refused && saidIn(row.refused, locale.value),
    to: row.may_open ? { name: 'legal.taxWorkings', query: { kind: row.kind, place: row.place.id } } : null,
})));
</script>

<template>
  <OptionalSection :title="word('title')" :subtitle="word('body')" :resource="abroad" :count="rows.length">
    <section v-for="place in places" :key="place.key" class="place">
      <h3>{{ isolateFigures(place.title) }}</h3>
      <p v-if="place.refused" class="place__why">{{ isolateFigures(place.refused) }}</p>
      <FigureStrip v-else :figures="place.figures" basis />
      <FactList :facts="place.facts" />
      <OpenableLink v-if="place.to" class="place__open" :to="place.to">{{ word('working') }}</OpenableLink>
    </section>
    <p class="note">{{ abroad.data.value.meta.note }}</p>
  </OptionalSection>
</template>

<style scoped>
.place { display: grid; gap: var(--space-2); }
.place + .place { margin-block-start: var(--space-4); }
.place h3 { margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.place__why { margin: 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
.place__open { justify-self: start; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.note { max-width: 78ch; margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>

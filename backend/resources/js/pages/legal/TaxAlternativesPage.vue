<script setup>
/*
 * What the approved rules let a business do instead: the reliefs and treaty rates they name, what
 * each reads, and what the record says of it. Every one is for a qualified person to review, and one
 * the record does not show takes nothing off any figure here.
 */
import { computed } from 'vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ReliefOffer from '../../components/legal/tax/ReliefOffer.vue';
import ResourceState from '../../components/ResourceState.vue';
import Stretch from '../../components/marks/Stretch.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import Tile from '../../components/layout/Tile.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxFigures as api } from '../../api/endpoints.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { isAvailable, isRange, unavailableText } from '../../lib/metric.js';
import { onSignal } from '../../lib/signal.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const TONES = { record_meets_it: 'info', not_established: 'warning', record_does_not_meet_it: 'neutral' };

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const { books, book, closed, choose } = useEntityBooks();
const { period } = useFilingPeriod();
const offered = useEntityResource(
    async (entity, signal) => (book.value === null
        ? { data: null }
        : api.alternatives(entity, { company_id: book.value.id, from: period.value.from, to: period.value.to }, signal)),
    () => `${book.value?.id} ${period.value.key}`,
);
const found = computed(() => offered.data.value.data);
const word = (key, params) => t(`legal.taxWork.alternatives.${key}`, params);
const said = (row, key) => inLocale(row, key, locale.value);
const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const known = (metric) => isAvailable(metric) || isRange(metric);

function source({ rule, treaty }) {
    if (treaty) return treaty.articles.length > 0 ? word('byTreaty', { version: asWritten(treaty.version), articles: asWritten(formatList(treaty.articles, locale.value)) }) : null;

    return rule && word('byRule', { rule: asWritten(rule.rule_key), version: asWritten(rule.rule_version_label) });
}

/** How large each is beside the largest, where one currency makes that fair. */
const worths = computed(() => found.value.alternatives.map((one) => one.takes_off ?? one.would_take_off).filter(isAvailable));
const most = computed(() => (new Set(worths.value.map(({ currency }) => currency)).size === 1 ? Math.max(...worths.value.map(({ value }) => Math.abs(Number(value)))) : 0));

const rows = computed(() => found.value.alternatives.map((one) => {
    const worth = one.takes_off ?? one.would_take_off;

    return {
        key: one.id,
        title: said(one, 'title'),
        about: [
            [said(one, 'tax_label'), said(one.place, 'name'), one.treatment && said(one.treatment, 'label')].filter(Boolean).join(comma.value),
            one.scope,
            one.covers && tn(`legal.taxWork.alternatives.${one.covers.kind}`, one.covers.count, { n: formatNumber(one.covers.count, { locale: locale.value }) }),
            one.covers?.kind_not_said > 0 && tn('legal.tax.linesOfNoKind', one.covers.kind_not_said, { n: formatNumber(one.covers.kind_not_said, { locale: locale.value }) }),
            source(one),
        ].filter(Boolean),
        standing: said(one, 'standing_label'),
        tone: TONES[one.standing],
        review: said(one.review, 'label'),
        conditions: one.conditions.map((condition) => ({ key: condition.input, isMet: condition.record === 'on_record', name: said(condition, 'label'), line: word('condition', { what: said(condition, 'label'), state: said(condition, 'record_label') }) })),
        worth,
        isSure: Boolean(one.takes_off),
        share: worth && isAvailable(worth) && most.value > 0 ? (Math.abs(Number(worth.value)) / most.value) * 100 : null,
        worthLabel: worth && word(one.takes_off ? 'takesOff' : 'wouldTakeOff'),
        why: worth && !known(worth) ? unavailableText(worth, t, locale.value) : null,
    };
}));

/** What the record does not hold of all that these rules read: each once, for one paper may settle several. */
const lacking = computed(() => [...new Map(rows.value.flatMap(({ conditions }) => conditions.filter(({ isMet }) => !isMet).map((one) => [one.line, one]))).values()]);
const standing = computed(() => (rows.value.length > 0
    ? tn('legal.taxWork.alternatives.some', rows.value.length, { n: formatNumber(rows.value.length, { locale: locale.value }) })
    : word('none')));
const why = computed(() => (rows.value.length > 0 || !found.value.none ? inLocale(offered.data.value.meta, 'note', locale.value) : unavailableText(found.value.none, t, locale.value)));
const notes = computed(() => [...new Set(found.value.alternatives.flatMap((one) => one.rests_on.map((line) => (locale.value === 'ar' ? line.ar : line.en))))]);
</script>

<template>
  <LegalPage :title="t('legal.tax.title')" :subtitle="t('legal.tax.subtitle')" entity period>
    <template #choices><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <TaxPositionTabs />

    <ResourceState :resource="offered" :rows="6">
      <NothingYet v-if="found === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.taxWork.noBooks')" />
      <template v-else>
        <LeadArea :rows="[150, 120]" :form="lacking.length > 0 && notes.length > 0 ? 'step' : null" :label="word('lead')" :period="filingPeriodLabel(period, t)" :statement="standing" :nothing="rows.length === 0 && lacking.length === 0" :finding="rows.length === 0 && lacking.length === 0 ? `${why ?? ''} ${isolateFigures(t('legal.taxWork.fromBooks', { name: asWritten(book.name) }))}` : why">
          <ul v-if="rows.some(({ conditions }) => conditions.length > 0)" class="reads" aria-hidden="true">
            <li v-for="row in rows" :key="row.key"><span>{{ isolateFigures(row.title) }}</span><div><Stretch v-for="one in row.conditions" :key="one.key" :look="one.isMet ? 'full' : 'empty'" /></div></li>
          </ul>
          <p class="books">{{ isolateFigures(t('legal.taxWork.fromBooks', { name: asWritten(book.name) })) }}</p>
          <template v-if="lacking.length > 0" #beside="{ grips }">
            <Tile v-bind="onSignal(auth.can('tax.prepare_calculations'))" :title="word('lacking')" :grips="notes.length > 0 ? grips : undefined">
              <ul class="lacking"><li v-for="one in lacking" :key="one.key">{{ isolateFigures(one.name) }}</li></ul>
            </Tile>
          </template>
          <template v-if="notes.length > 0" #others>
            <Tile :title="word('restsOn')" hue="sky"><p v-for="note in notes" :key="note" class="rests">{{ isolateFigures(note) }}</p></Tile>
          </template>
        </LeadArea>

        <div class="offers" :class="{ 'offers--one': rows.length === 1, 'offers--three': rows.length % 3 === 0 }"><ReliefOffer v-for="row in rows" :key="row.key" :offer="row" /></div>
      </template>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
/* What each rule reads, a piece to a condition: full where the record holds it. The words stand with each relief below. */
.reads { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.reads li { display: grid; gap: var(--space-1); }
.reads div { display: flex; gap: var(--space-1); }
.reads .stretch { flex: 1; inline-size: 0; block-size: 32px; }
.books { margin: 0; font-size: var(--type-2); color: var(--text-2); }
.lacking { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.rests { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rests + .rests { margin-block-start: var(--space-2); }
.offers { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); }
.offers:empty { display: none; }
@media (min-width: 1100px) { .offers:not(.offers--one) { grid-template-columns: repeat(2, minmax(0, 1fr)); } .offers.offers--three { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
</style>

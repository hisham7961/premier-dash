<script setup>
/*
 * One supply, or one kind of supply or transfer: what moved, between which countries, who says so,
 * and what the approved rules make of it.
 *
 * What the books say and what a person recorded are told apart on every line. A blank is unknown,
 * and the page never fills one in from an address.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AnswerList from '../../components/legal/crossBorder/AnswerList.vue';
import BoxedRegion from '../../components/legal/BoxedRegion.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import DutyList from '../../components/legal/crossBorder/DutyList.vue';
import FactList from '../../components/legal/FactList.vue';
import FindingRows from '../../components/legal/FindingRows.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useSupplyActs } from '../../components/legal/crossBorder/useSupplyActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { asFigure, directionTone, missingText, routeText, valueText } from '../../lib/crossBorder.js';
import { formatDate, formatList } from '../../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));

/* A document's address and a kind's differ in one word, and so do their requests. */
const about = computed(() => route.meta.about);
const id = computed(() => Number(route.params.id));

const { entityId } = useLegalEntity();
const resource = useEntityResource((entity, signal) => api.crossing(entity, about.value, id.value, signal), () => `${about.value}-${id.value}`);
const supply = computed(() => resource.data.value?.data ?? null);

const dialog = useDialog(() => resource.load());
const acts = useSupplyActs(dialog, entityId);
const say = computed(() => ({ t, locale: locale.value }));

const title = computed(() => (supply.value
    ? t(`legal.crossBorder.supply.titled.${about.value}`, { name: asWritten(supply.value.document?.name ?? supply.value.title) })
    : t('legal.crossBorder.title')));

/* A question about the other sort of record is not one this record leaves open. */
const beside = computed(() => (supply.value.record_kind === 'data_transfer'
    ? ['supply_kind', 'customer_is_a_business', 'supplier_country', 'customer_country']
    : ['data_category']));

const facts = computed(() => supply.value.values
    .filter(({ field }) => !beside.value.includes(field))
    .map(({ field, value, source }) => ({
        key: field,
        label: t(`legal.crossBorder.field.${field}`),
        value: valueText(field, value, say.value),
        from: source?.table === 'cross_border_facts' ? 'byPeople' : 'fromBooks',
    })));
/* Who says so stands once over what they say, and what nobody said is one line. */
const sources = computed(() => ['byPeople', 'fromBooks']
    .map((from) => ({ from, facts: facts.value.filter((fact) => fact.value !== null && fact.from === from) }))
    .filter((source) => source.facts.length > 0));
const unsaid = computed(() => facts.value.filter(({ value }) => value === null).map(({ label }) => label));

const description = computed(() => supply.value.description);
const notes = computed(() => [
    missingText(supply.value.missing, say.value),
    description.value && !description.value.is_confirmed ? t('legal.crossBorder.supply.notConfirmed') : null,
].filter(Boolean));

const lines = computed(() => supply.value.document && [
    { key: 'type', label: t('legal.shared.kind'), value: t(`legal.crossBorder.supply.type.${supply.value.document.type}`) },
    { key: 'on', label: t('legal.shared.date'), value: formatDate(supply.value.document.date, locale.value) },
    { key: 'party', label: t('legal.crossBorder.supply.party'), value: supply.value.document.counterparty ?? t('legal.shared.withheld') },
    { key: 'company', label: t('legal.shared.company'), value: supply.value.document.company.name },
]);

const products = computed(() => supply.value.products.map((product) => ({
    ...product,
    key: product.product_id,
    name: product.name,
    about: asWritten(product.reference),
    state: product.classification ? t(`legal.crossBorder.moves.${product.classification.kind}`) : t('legal.crossBorder.supply.notClassified'),
    tone: product.classification ? 'neutral' : 'warning',
    says: product.classification?.basis,
})));

/* What a description says, on one line, for the ones that are not the record itself. */
const summed = (row) => ({
    ...row,
    says: formatList(['supply_kind', 'data_category', 'supplier_country', 'customer_country', 'storage_country', 'dispatch_country', 'destination_country']
        .map((field) => [field, valueText(field, row[field], say.value)])
        .filter(([, value]) => value !== null)
        .map(([field, value]) => `${t(`legal.crossBorder.field.${field}`)}: ${value}`), locale.value),
    note: row.source_note,
});

const describe = () => (supply.value.document
    ? acts.describe(supply.value)
    : acts.describeClass({ ...description.value, transaction_class: supply.value.title, record_kind: supply.value.record_kind }, description.value.id));
</script>

<template>
  <LegalPage :title="title" :subtitle="t('legal.crossBorder.supply.oneSubtitle')" entity>
    <template v-if="supply && mayWrite" #actions>
      <UiButton size="sm" @click="describe()">{{ t(description ? 'legal.crossBorder.supply.correct' : 'legal.crossBorder.supply.describe') }}</UiButton>
      <UiButton v-if="description && !description.is_confirmed" size="sm" @click="acts.confirm(description)">{{ t('legal.crossBorder.supply.confirm') }}</UiButton>
    </template>
    <CrossBorderTabs />

    <RecordState :resource="resource" :title="t('legal.crossBorder.supply.missingTitle')" :body="t('legal.crossBorder.supply.missingBody')">
      <StandingLead
        :label="t('legal.crossBorder.supply.directionLabel')"
        :standing="t(`legal.crossBorder.direction.${supply.direction}`)"
        :tone="directionTone(supply.direction)"
        :why="routeText(supply.countries, { t, locale })"
        :notes="notes"
      >
        <FactList v-if="lines" :facts="lines" />
        <p v-if="supply.document?.amount" class="amount"><MoneyText :metric="asFigure(supply.document.amount)" /></p>
        <router-link v-if="supply.document && auth.can('finance.view')" :to="`/invoices/${id}`" class="source">{{ t('legal.crossBorder.supply.inTheBooks') }}</router-link>
      </StandingLead>

      <PageSection :title="t('legal.crossBorder.supply.says')" :subtitle="inLocale(resource.data.value.meta, 'note', locale)">
        <template #actions>
          <UiButton v-if="mayWrite" size="sm" @click="acts.ask(about, id, resource.load)">
            {{ t(supply.answers.length > 0 ? 'legal.crossBorder.answer.askAgain' : 'legal.crossBorder.answer.ask') }}
          </UiButton>
        </template>
        <AnswerList :questions="supply.questions" :answers="supply.answers" />
      </PageSection>

      <PageSection :title="t('legal.crossBorder.supply.whatIsKnown')">
        <BoxedRegion class="known">
          <div v-for="source in sources" :key="source.from">
            <h3>{{ t(`legal.crossBorder.supply.${source.from}`) }}</h3>
            <FactList :facts="source.facts" />
          </div>
          <FactList v-if="unsaid.length > 0" :facts="[{ key: 'unsaid', label: t('legal.crossBorder.supply.notSaid'), value: formatList(unsaid, locale), sentence: true }]" />
        </BoxedRegion>
      </PageSection>

      <PageSection v-if="supply.proposals.length > 0" :title="t('legal.crossBorder.supply.proposals')" :subtitle="t('legal.crossBorder.supply.proposalsNote')">
        <BoxedRegion><DatedRecords :records="supply.proposals.map(summed)" :may-write="mayWrite" proposed @confirm="acts.confirm" @end="acts.refuse" /></BoxedRegion>
      </PageSection>

      <PageSection v-if="products.length > 0" :title="t('legal.crossBorder.supply.products')">
        <FindingRows :rows="products">
          <template v-if="mayWrite" #act="{ row }">
            <UiButton size="sm" variant="ghost" @click="acts.classify(row)">{{ t('legal.crossBorder.supply.classify') }}</UiButton>
          </template>
        </FindingRows>
      </PageSection>

      <PageSection :title="t('legal.crossBorder.supply.duties')">
        <DutyList v-if="supply.obligations.length > 0" :duties="supply.obligations" />
        <NothingYet v-else :text="t('legal.crossBorder.supply.noDuties')" />
      </PageSection>

      <PageSection v-if="supply.earlier.length > 0" :title="t('legal.crossBorder.supply.earlier')">
        <BoxedRegion><DatedRecords :records="supply.earlier.map(summed)" /></BoxedRegion>
      </PageSection>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.amount { margin: var(--space-2) 0 0; font-size: var(--type-3); font-weight: 500; }
.source { display: inline-block; margin-block-start: var(--space-2); color: var(--brand-ink); text-decoration-line: underline; }
.known { display: grid; gap: var(--space-3); padding-block: var(--space-4); }
.known h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
</style>

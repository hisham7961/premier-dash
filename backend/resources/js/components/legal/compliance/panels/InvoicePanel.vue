<script setup>
/*
 * Which invoices of the period carry what an approved rule asks an invoice to carry.
 *
 * Nothing here is cleared: no invoice goes to a tax authority from this platform, and a complete one
 * is only complete.
 */
import { computed, ref } from 'vue';
import DataTable from '../../../DataTable.vue';
import LeadFigure from '../../../LeadFigure.vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import { isolateFigures } from '../../../figureText.js';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { requirementPlace, said, toneOf } from '../../../../lib/compliance.js';
import { formatDate, formatDateRange, formatList, formatNumber } from '../../../../lib/format.js';

const props = defineProps({
    module: { type: Object, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
});

const { t, tn, locale } = useI18n();
const { period } = useFilingPeriod();

const answer = useEntityResource(
    (entity, signal) => api.invoiceReadiness(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);
const data = computed(() => answer.data.value?.data ?? {});
const count = (n) => formatNumber(n, { locale: locale.value });

const names = computed(() => Object.fromEntries((data.value.fields ?? []).map((field) => [field.field, said(field, locale.value)])));
const required = (field) => (field.required === true ? 'yes' : field.required === false ? 'no' : 'unknown');

const fieldColumns = computed(() => [
    { key: 'field', label: t('legal.compliance.invoice.detail'), primary: true },
    { key: 'required', label: t('legal.compliance.invoice.required') },
    { key: 'blank', label: t('legal.compliance.invoice.blank'), numeric: true },
    { key: 'not_known', label: t('legal.compliance.invoice.notKnown'), numeric: true },
]);
const invoiceColumns = computed(() => [
    { key: 'number', label: t('legal.compliance.invoice.number'), primary: true, mono: true },
    { key: 'date', label: t('legal.compliance.invoice.date') },
    { key: 'company', label: t('legal.compliance.invoice.company') },
    { key: 'missing', label: t('legal.compliance.invoice.missing') },
]);
const fields = computed(() => (data.value.fields ?? []).map((field) => ({ ...field, id: field.field })));
const every = ref(false);
const FEW = 8;
const short = computed(() => (every.value ? data.value.invoices.data : data.value.invoices.data.slice(0, FEW)));
const lacking = (row) => formatList([...row.blank, ...row.not_known].map((key) => names.value[key] ?? key), locale.value);
</script>

<template>
  <ResourceState :resource="answer" :rows="4">
    <LeadFigure :label="t('legal.compliance.invoice.ready')" :metric="data.ready" kind="count">
      <p class="line">{{ formatDateRange(data.from, data.to, locale) }}</p>
      <p v-if="data.checked !== null" class="line">{{ isolateFigures(tn('legal.compliance.invoice.checked', data.checked, { n: count(data.checked) })) }}</p>
      <p v-if="data.companies_not_verified > 0" class="line warn">{{ isolateFigures(tn('legal.compliance.invoice.leftOut', data.companies_not_verified, { n: count(data.companies_not_verified) })) }}</p>
      <p v-if="data.withheld_companies > 0" class="line">{{ isolateFigures(tn('legal.compliance.invoice.withheld', data.withheld_companies, { n: count(data.withheld_companies) })) }}</p>
    </LeadFigure>

    <PageSection v-if="data.mandates.length > 0" :title="t('legal.compliance.invoice.mandates')">
      <ul class="mandates">
        <li v-for="one in data.mandates" :key="one.requirement_id">
          <router-link :to="requirementPlace(workspace, module.key, one.requirement_id, entity)" class="name">{{ said(one, locale, 'title') }}</router-link>
          <span class="quiet">{{ said(one.jurisdiction, locale, 'name') }}</span>
          <StatusChip :tone="toneOf(one.applicability)" :label="t(`legal.compliance.applies.${one.applicability}`)" />
          <span v-if="one.in_force_from" class="quiet">{{ t('legal.compliance.invoice.inForceFrom', { date: formatDate(one.in_force_from, locale) }) }}</span>
        </li>
      </ul>
    </PageSection>

    <PageSection :title="t('legal.compliance.invoice.fields')" :subtitle="fields.some((row) => row.required === null) ? t('legal.compliance.invoice.unknownRequired') : null" framed>
      <DataTable :columns="fieldColumns" :rows="fields">
        <template #cell-field="{ row }">{{ said(row, locale) }}</template>
        <template #cell-required="{ row }">
          <router-link v-if="row.requirement_id" :to="requirementPlace(workspace, module.key, row.requirement_id, entity)" class="link">{{ t(`legal.compliance.invoice.isRequired.${required(row)}`) }}</router-link>
          <span v-else class="quiet">{{ t(`legal.compliance.invoice.isRequired.${required(row)}`) }}</span>
        </template>
        <template #cell-blank="{ row }"><span :class="{ bad: row.required && row.blank > 0 }">{{ count(row.blank) }}</span></template>
        <template #cell-not_known="{ row }">{{ count(row.not_known) }}</template>
      </DataTable>
    </PageSection>

    <PageSection v-if="data.invoices.total > 0" :title="t('legal.compliance.invoice.short')" framed>
      <DataTable :columns="invoiceColumns" :rows="short">
        <template #cell-number="{ value }"><bdi>{{ value }}</bdi></template>
        <template #cell-date="{ value }">{{ formatDate(value, locale) }}</template>
        <template #cell-company="{ row }"><bdi>{{ row.company?.name }}</bdi></template>
        <template #cell-missing="{ row }">{{ lacking(row) }}</template>
      </DataTable>
      <div v-if="data.invoices.data.length > FEW" class="more">
        <UiButton size="sm" variant="ghost" @click="every = !every">{{ every ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: count(data.invoices.data.length) }) }}</UiButton>
        <span v-if="data.invoices.total > data.invoices.data.length">{{ isolateFigures(t('legal.compliance.invoice.firstOf', { shown: count(data.invoices.data.length), n: count(data.invoices.total) })) }}</span>
      </div>
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.line { margin: 0; }
.warn { color: var(--warning-text); }
.bad { font-weight: 500; color: var(--danger-text); }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
.link { color: var(--brand-ink); text-decoration-line: underline; }
.mandates { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.mandates li { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); padding: var(--space-3) var(--space-1); }
.mandates li + li { border-block-start: 1px solid var(--border); }
.name { font-size: var(--type-2); font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.more { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding: var(--space-2) var(--space-3); font-size: var(--type-1); color: var(--text-muted); border-block-start: 1px solid var(--border); }
</style>

<script setup>
/*
 * Which of the reader's entities a change concerns and why, and what a new rate would come to for
 * one of them on its own recorded sales.
 *
 * The money is asked for one entity at a time and never added up: two entities are two companies'
 * books.
 */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import LeadFigure from '../../LeadFigure.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateRange, formatList } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { rateText } from '../../../lib/legalSources.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ change: { type: Object, required: true } });

const { t, locale } = useI18n();
const concerned = useCompanyResource((signal) => api.impact(props.change.id, {}, signal), () => props.change.entities_concerned);
const rows = computed(() => concerned.data.value?.data.entities ?? []);
const nameOf = (entity) => inLocale(entity, 'name', locale.value);
/** What a company does that the rules quoting this text name. */
const activities = (named) => named?.length > 0 && t('legal.change.activities', { activities: formatList(named.map((one) => asWritten(nameOf(one))), locale.value) });
const inAll = computed(() => (rows.value.length > 1 ? activities(concerned.data.value?.data.activities) : null));

/* ── What it would cost ────────────────────────────────────────────────────────────────── */

/** Only a rate has a cost that can be worked out from sales. */
const rules = computed(() => new Map(props.change.recommendations.filter(({ rule }) => rule?.rate).map(({ rule }) => [rule.version_id, rule])));

const asked = ref(null);
const cost = useResource((signal) => api.impact(props.change.id, { entity: asked.value.id }, signal));
const figure = computed(() => cost.data.value?.data.figure ?? null);

function price(entity) {
    asked.value = entity;
    cost.clear();
    cost.load();
}

const columns = computed(() => [
    { key: 'rule', label: t('legal.change.rule'), primary: true, prose: true },
    { key: 'rate_now', label: t('legal.change.rateNow'), numeric: true, align: 'end' },
    { key: 'rate_proposed', label: t('legal.change.rateThen'), numeric: true, align: 'end' },
    { key: 'base', label: t('legal.change.base'), numeric: true, align: 'end' },
    { key: 'difference', label: t('legal.change.difference'), numeric: true, align: 'end' },
]);
</script>

<template>
  <PageSection :title="t('legal.change.concerned')" :subtitle="inAll || null">
    <ResourceState :resource="concerned" :rows="3">
      <ul v-if="rows.length > 0" class="whom">
        <li v-for="row in rows" :key="row.entity.id">
          <div class="whom__who">
            <h3><bdi>{{ nameOf(row.entity) }}</bdi></h3>
            <p v-for="reason in row.reasons" :key="reason.code">{{ said(reason, locale) }}</p>
            <p v-if="activities(row.activities)">{{ activities(row.activities) }}</p>
          </div>
          <UiButton v-if="rules.size > 0" size="sm" :aria-label="t('legal.change.costOf', { name: nameOf(row.entity) })" @click="price(row.entity)">{{ t('legal.change.cost') }}</UiButton>
        </li>
      </ul>
      <p v-else class="none">{{ t('legal.change.concernedNone') }}</p>
    </ResourceState>

    <div v-if="asked" class="cost">
      <ResourceState :resource="cost" :rows="2">
        <LeadFigure v-if="figure" :label="t('legal.change.costOf', { name: asWritten(nameOf(asked)) })" :metric="figure.total" kind="money">
          {{ isolateFigures(t('legal.change.costOver', { period: formatDateRange(figure.period.from, figure.period.to, locale) })) }}
        </LeadFigure>
        <div v-if="figure?.rules.length > 0" class="cost__rules">
          <DataTable :columns="columns" :rows="figure.rules" row-key="rule_version_id">
            <template #cell-rule="{ row }"><bdi>{{ inLocale(rules.get(row.rule_version_id), 'title', locale) ?? row.rule_key }}</bdi></template>
            <template #cell-rate_now="{ value }">{{ rateText(value, locale) }}</template>
            <template #cell-rate_proposed="{ value }">{{ rateText(value, locale) }}</template>
            <template #cell-base="{ value }"><FigureValue :metric="value" /></template>
            <template #cell-difference="{ value }"><FigureValue :metric="value" signed /></template>
          </DataTable>
        </div>
      </ResourceState>
    </div>
  </PageSection>
</template>

<style scoped>
.whom { margin: 0; padding: 0; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.whom li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 24px; padding: 14px 16px; }
.whom li + li { border-block-start: 1px solid var(--border); }
.whom__who { flex: 1 1 20rem; min-width: 0; }
.whom__who h3 { margin: 0; font-size: 14px; line-height: 1.7; font-weight: 600; color: var(--text); }
.whom__who p { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.none { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.cost { display: grid; gap: 12px; margin-block-start: 12px; min-width: 0; }
@media (min-width: 641px) {
    .cost__rules { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
</style>

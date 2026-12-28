<script setup>
/* Disputes and proceedings that are still open, with the day each has to be answered by. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../../DataTable.vue';
import DateDue from '../DateDue.vue';
import LeadFigure from '../../../LeadFigure.vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { isBuilt, said } from '../../../../lib/compliance.js';
import { formatDate } from '../../../../lib/format.js';
import { isolateFigures } from '../../../figureText.js';

const props = defineProps({ module: { type: Object, required: true }, entity: { type: Number, required: true } });

const { t, locale } = useI18n();
const router = useRouter();

const cases = useEntityResource((entity, signal) => api.cases(entity, signal));
const facts = computed(() => props.module.on_file.cases);
const open = computed(() => ({ state: 'ok', value: String(facts.value.open) }));

const columns = computed(() => [
    { key: 'title', label: t('legal.compliance.case.title'), primary: true },
    { key: 'action_deadline', label: t('legal.compliance.case.answerBy') },
    { key: 'hearing_on', label: t('legal.compliance.case.hearing') },
    { key: 'responsible', label: t('legal.compliance.form.owner') },
]);
</script>

<template>
  <LeadFigure :label="t('legal.compliance.case.open')" :metric="open" kind="count">
    <p class="line">{{ isolateFigures(t('legal.compliance.case.nextHearing', { date: facts.next_hearing_on ? formatDate(facts.next_hearing_on, locale) : t('legal.compliance.notRecorded') })) }}</p>
    <p class="line">{{ isolateFigures(t('legal.compliance.case.nextDeadline', { date: facts.next_deadline ? formatDate(facts.next_deadline, locale) : t('legal.compliance.notRecorded') })) }}</p>
    <p v-if="isBuilt(router, '/legal/cases')" class="line"><router-link :to="{ path: '/legal/cases', query: { entity } }" class="link">{{ t('legal.compliance.case.all') }}</router-link></p>
  </LeadFigure>
  <PageSection :title="t('legal.compliance.case.list')" framed>
    <ResourceState :resource="cases" :rows="3">
      <DataTable :columns="columns" :rows="cases.data.value.data" :empty-text="t('legal.compliance.case.none')">
        <template #cell-title="{ row }">
          <bdi>{{ row.masked ? t('legal.compliance.case.withheld') : said(row, locale, 'title') }}</bdi>
          <span v-if="said(row, locale, 'jurisdiction')" class="quiet">{{ said(row, locale, 'jurisdiction') }}</span>
        </template>
        <template #cell-action_deadline="{ value }"><DateDue v-if="value" :on="value" /><span v-else class="quiet">{{ t('legal.compliance.notRecorded') }}</span></template>
        <template #cell-hearing_on="{ value }">{{ value ? formatDate(value, locale) : t('legal.compliance.notRecorded') }}</template>
        <template #cell-responsible="{ value }"><bdi v-if="value">{{ value }}</bdi><span v-else class="quiet">{{ t('legal.compliance.nobody') }}</span></template>
      </DataTable>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.line { margin: 0; }
.link { color: var(--brand-ink); text-decoration-line: underline; }
.quiet { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
</style>

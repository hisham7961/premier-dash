<script setup>
/*
 * How the group stands with the law today: the share of duties shown to be met, beside it on the signal what is confirmed
 * wrong, the days that want somebody, and beneath them what each company owes and what the rules reach.
 *
 * Every figure is read from the engine that owns it and is as at now, so the question is only which
 * companies and which place. A figure nobody can give is named at the foot with its reason: left
 * out, it would be read as nought.
 */
import { computed } from 'vue';
import AmountRows from '../../components/legal/tower/AmountRows.vue';
import CompaniesOwing from '../../components/legal/tower/CompaniesOwing.vue';
import ConfirmedFindings from '../../components/legal/duty/ConfirmedFindings.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NeedsYou from '../../components/legal/tower/NeedsYou.vue';
import PageSection from '../../components/PageSection.vue';
import PlacesInScope from '../../components/legal/tower/PlacesInScope.vue';
import ResourceState from '../../components/ResourceState.vue';
import ScoreLead from '../../components/legal/tower/ScoreLead.vue';
import ShareRow from '../../components/legal/tower/ShareRow.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import WorkRows from '../../components/legal/tower/WorkRows.vue';
import { legal as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { amountsShown, figuresMissing, sharesShown } from '../../lib/controlTower.js';
import { formatDateTime, formatList } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';

const { t, locale } = useI18n();
const { view, viewed } = useLegalView(['place']);
const tower = useCompanyResource((signal) => api.controlTower(view.value, signal), () => JSON.stringify(view.value));

const answer = computed(() => tower.data.value?.data ?? {});
const meta = computed(() => tower.data.value?.meta ?? {});
const figures = computed(() => answer.value.figures ?? {});
const companies = computed(() => answer.value.companies ?? []);

const nobody = computed(() => figures.value.legal_entities_live?.value === 0 && companies.value.length === 0);
const shares = computed(() => sharesShown(figures.value));
const missing = computed(() => figuresMissing(figures.value, companies.value, { t, locale: locale.value }));

const DUTIES = [
    ['obligations_on_record', 'onRecord'],
    ['obligations_compliant', 'compliant'],
    ['obligations_due_soon', 'dueSoon'],
    ['obligations_at_risk', 'atRisk', 'warning'],
    ['obligations_compliance_unknown', 'complianceUnknown'],
];
const duties = computed(() => DUTIES.filter(([key]) => figures.value[key]).map(([key, label, tone]) => ({
    key,
    label: key === 'obligations_due_soon' ? isolateFigures(t('legal.tower.dueSoonWindow', { days: meta.value.due_soon_days ?? 30 })) : t(`legal.tower.${label}`),
    metric: figures.value[key],
    kind: 'count',
    tone: figures.value[key].value > 0 ? tone : null,
})));

/* A year of every company's books is behind these, so they are kept until something they rest on changes. */
const workedOut = computed(() => {
    const at = figures.value.tax_recorded?.meta?.worked_out_at;

    return at ? isolateFigures(t('legal.tower.workedOutAt', { when: formatDateTime(at, locale.value) })) : null;
});

const notes = computed(() => [
    meta.value.coverage_note,
    meta.value.score_note,
    said(figures.value.compliance_score?.meta?.method?.how_this_was_measured, locale.value),
    meta.value.legal_cost_note,
]);
</script>

<template>
  <LegalPage :title="t('legal.title')" :subtitle="t('legal.subtitle')" :follows="['place']">
    <ResourceState :resource="tower" :rows="8">
      <div class="tower">
        <template v-if="nobody">
          <ConfirmedFindings :findings="answer.confirmed_critical" named />
          <StateBlock
            state="empty"
            :title="t('legal.tower.emptyTitle')"
            :body="t(viewed ? 'legal.view.nothing' : 'legal.tower.emptyBody')"
            :retryable="false"
          />
        </template>
        <template v-else>
          <ScoreLead :score="figures.compliance_score" :scope="answer.scope" :as-of="answer.as_of" :facts="duties">
            <!-- Beside the share: one of ninety-eight says nothing about the breach it left out. -->
            <template v-if="answer.confirmed_critical?.count > 0" #beside><ConfirmedFindings :findings="answer.confirmed_critical" named /></template>
          </ScoreLead>
          <p v-if="answer.scope?.of_the_whole_company" class="note">{{ inLocale(answer.scope, 'of_the_whole_company', locale) }}</p>

          <NeedsYou :today="answer.today" :attention="answer.attention" />

          <PageSection v-if="duties.length > 0 && companies.length > 0" :title="t('legal.tower.whatIsOwed')" framed><CompaniesOwing :companies="companies" :figures="figures" /></PageSection>

          <Sheet>
            <SheetPart v-if="shares.length > 0" :title="t('legal.tower.readiness')" beside>
              <div><ShareRow v-for="share in shares" :key="share.key" :share="share" :metric="figures[share.key]" :companies="companies" /></div>
            </SheetPart>
            <SheetPart v-if="amountsShown(figures, companies).length > 0" :title="t('legal.tower.amounts')" :note="workedOut" beside><AmountRows :figures="figures" :companies="companies" :view="view" /></SheetPart>
            <SheetPart v-if="figures.tasks_open" :title="t('legal.tower.workInHand')" beside><div><WorkRows :figures="figures" /></div></SheetPart>
            <SheetPart v-if="missing.length > 0" :title="t('legal.tower.notMeasured')" beside>
              <dl class="absent">
                <div v-for="one in missing" :key="one.why">
                  <dt>{{ formatList(one.labels, locale) }}</dt>
                  <dd>{{ isolateFigures(one.why) }}</dd>
                </div>
              </dl>
            </SheetPart>
          </Sheet>

          <PageSection v-if="answer.places" :title="t('legal.tower.scope')" framed>
            <PlacesInScope :places="answer.places" :uncovered="answer.scope.jurisdictions_without_a_pack" :coverage="answer.coverage_by_kind" />
          </PageSection>

          <ExplainNotes :notes="notes" />
        </template>
      </div>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.tower { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.absent { display: grid; gap: var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.absent dt { font-size: var(--type-2); color: var(--text); }
.absent dd { margin: 0; max-width: 46rem; color: var(--text-3); }
</style>

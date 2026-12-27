<script setup>
/*
 * How the group stands with the law today: what is wrong, what wants somebody, the share of duties
 * shown to be met, and beneath them what each company owes and what the rules reach.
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
import FigureStrip from '../../components/FigureStrip.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NeedsYou from '../../components/legal/tower/NeedsYou.vue';
import PageSection from '../../components/PageSection.vue';
import PlacesInScope from '../../components/legal/tower/PlacesInScope.vue';
import ResourceState from '../../components/ResourceState.vue';
import ScoreLead from '../../components/legal/tower/ScoreLead.vue';
import ShareRow from '../../components/legal/tower/ShareRow.vue';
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
    label: t(`legal.tower.${label}`),
    metric: figures.value[key],
    kind: 'count',
    tone,
    note: key === 'obligations_due_soon' ? isolateFigures(t('legal.tower.dueSoonWindow', { days: meta.value.due_soon_days ?? 30 })) : null,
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
        <!-- Above every share: one of ninety-eight says nothing about the breach it left out. -->
        <ConfirmedFindings :findings="answer.confirmed_critical" named />

        <StateBlock
          v-if="nobody"
          state="empty"
          :title="t('legal.tower.emptyTitle')"
          :body="t(viewed ? 'legal.view.nothing' : 'legal.tower.emptyBody')"
          :retryable="false"
        />
        <template v-else>
          <NeedsYou :today="answer.today" :attention="answer.attention" />

          <div class="stands">
            <ScoreLead :score="figures.compliance_score" :scope="answer.scope" :as-of="answer.as_of" />
            <p v-if="answer.scope?.of_the_whole_company" class="note">{{ inLocale(answer.scope, 'of_the_whole_company', locale) }}</p>
          </div>

          <PageSection v-if="shares.length > 0" :title="t('legal.tower.readiness')">
            <div class="boxed">
              <ShareRow v-for="share in shares" :key="share.key" :share="share" :metric="figures[share.key]" :companies="companies" />
            </div>
          </PageSection>

          <PageSection v-if="duties.length > 0" :title="t('legal.tower.whatIsOwed')">
            <div class="stands">
              <FigureStrip :figures="duties" />
              <CompaniesOwing v-if="companies.length > 0" :companies="companies" :figures="figures" />
            </div>
          </PageSection>

          <PageSection v-if="amountsShown(figures, companies).length > 0" :title="t('legal.tower.amounts')" :subtitle="workedOut">
            <AmountRows :figures="figures" :companies="companies" :view="view" />
          </PageSection>

          <PageSection v-if="figures.tasks_open" :title="t('legal.tower.workInHand')">
            <WorkRows :figures="figures" />
          </PageSection>

          <PageSection v-if="answer.places" :title="t('legal.tower.scope')">
            <PlacesInScope :places="answer.places" :uncovered="answer.scope.jurisdictions_without_a_pack" :coverage="answer.coverage_by_kind" />
          </PageSection>

          <PageSection v-if="missing.length > 0" :title="t('legal.tower.notMeasured')">
            <dl class="absent">
              <div v-for="one in missing" :key="one.why" class="absent__row">
                <dt>{{ formatList(one.labels, locale) }}</dt>
                <dd>{{ isolateFigures(one.why) }}</dd>
              </div>
            </dl>
          </PageSection>

          <ExplainNotes :notes="notes" />
        </template>
      </div>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.tower { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.stands { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.boxed { background: var(--surface); border-radius: var(--radius-lg); }
.absent { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.absent__row { display: grid; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.absent dt { font-weight: 500; color: var(--text); }
.absent dd { margin: 0; max-width: 46rem; font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 820px) { .absent__row { grid-template-columns: minmax(0, 18rem) minmax(0, 1fr); align-items: baseline; } }
</style>

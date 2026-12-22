<script setup>
/*
 * One risk: what it could cost and by when it must be answered, the evidence it rests on, what is
 * being done, and whether it is over.
 */
import { computed, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RecordTrail from '../../components/legal/RecordTrail.vue';
import ResourceState from '../../components/ResourceState.vue';
import RiskActions from '../../components/legal/risk/RiskActions.vue';
import RiskClosing from '../../components/legal/risk/RiskClosing.vue';
import RiskConditions from '../../components/legal/risk/RiskConditions.vue';
import RiskEstimate from '../../components/legal/risk/RiskEstimate.vue';
import RiskMarks from '../../components/legal/risk/RiskMarks.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import WhoseRecord from '../../components/legal/WhoseRecord.vue';
import { risks as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { choices, EVIDENCE_KINDS, inLanguage, nameIn, SOURCES, titleOf } from '../../lib/legalRisk.js';
import { termsInWords } from '../../lib/penaltyTerms.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('risk');

const record = useEntityResource((entity, signal) => api.one(entity, id.value, signal), () => id.value);
const trail = useEntityResource((entity, signal) => api.history(entity, id.value, signal), () => id.value);
const estimates = useEntityResource((entity, signal) => api.estimates(entity, id.value, signal), () => id.value);

const risk = computed(() => record.data.value?.data ?? null);
const mayWrite = computed(() => auth.can('legal.manage_obligations'));
const maySeeMoney = computed(() => risk.value?.exposure_withheld === false);

function changed() {
    [record, trail, estimates].forEach((resource) => resource.load());
}

const title = computed(() => (risk.value ? titleOf(risk.value, locale.value) ?? t('legal.risk.titleWithheld') : t('legal.risk.risk')));
const place = computed(() => inLanguage(locale.value, risk.value?.jurisdiction, risk.value?.jurisdiction_ar));
const found = computed(() => {
    const date = formatDate(risk.value.detected_on, locale.value);

    return place.value ? t('legal.risk.foundIn', { place: place.value, date }) : t('legal.risk.foundOn', { date });
});

/* ── What it could cost ────────────────────────────────────────────────────────────────── */

const priced = computed(() => risk.value.penalty?.currency != null);
/** What an amount rests on stands in its label. One worked out says so beneath the figure already. */
const penaltyLabel = computed(() => (priced.value && risk.value.penalty.is_imposed
    ? t('legal.risk.penaltyThat', { basis: t(`legal.risk.penaltyBasis.${risk.value.penalty.basis}`) })
    : t('legal.risk.penalty')));
/** Words where there is no figure: it is withheld, or nobody has one yet. */
const words = computed(() => {
    if (!maySeeMoney.value) return t('legal.risk.withheld');

    return priced.value ? null : t('legal.risk.noAmount');
});
const why = computed(() => {
    if (!maySeeMoney.value) return t('legal.risk.moneyWithheld');
    if (priced.value) return null;

    return t(risk.value.penalty?.unavailable_reason === 'no_rate_rule_in_force' ? 'legal.risk.noRuleStatesIt' : 'legal.risk.nobodyRecordedIt');
});

const estimating = ref(false);
/** An amount somebody imposed or agreed is not replaced by one worked out here. */
const mayEstimate = computed(() => mayWrite.value && maySeeMoney.value && !risk.value.is_closed
    && !['actual', 'confirmed'].includes(risk.value.penalty?.basis));

const worked = computed(() => estimates.data.value?.data ?? []);
const workedColumns = computed(() => [
    { key: 'rule', label: t('legal.risk.estimate.rule'), primary: true, prose: true },
    { key: 'from', label: t('legal.risk.estimate.from'), sentence: true },
    { key: 'amount', label: t('legal.risk.penalty'), numeric: true },
    { key: 'recorded_at', label: t('legal.risk.estimate.on'), nowrap: true },
]);

/** What an estimate was worked out from: how late, how often, and of how much. */
function workedFrom({ figures }) {
    if (!figures) return t('legal.risk.withheld');

    return [
        figures.days_late !== null && tn('legal.risk.estimate.daysLate', figures.days_late, { range: formatDateRange(figures.late_from, figures.late_until, locale.value) }),
        figures.times !== null && tn('legal.risk.estimate.timesOver', figures.times),
        figures.reached_the_cap === 'yes' && t('legal.risk.estimate.capped'),
    ].filter(Boolean).map(isolateFigures).join(' ');
}

/* ── How sure anybody is ───────────────────────────────────────────────────────────────── */

const next = computed(() => risk.value.may_promote_to[0] ?? null);
const confirming = ref(false);
const adding = ref(false);

const evidenceColumns = computed(() => [
    { key: 'reference', label: t('legal.risk.evidence.reference'), primary: true, prose: true },
    { key: 'kind', label: t('legal.risk.evidence.kind') },
    { key: 'provenance', label: t('legal.risk.evidence.source') },
    { key: 'recorded_at', label: t('legal.risk.evidence.on'), nowrap: true },
]);

const evidenceFields = computed(() => [
    { key: 'kind', type: 'choice', label: t('legal.risk.evidence.kind'), options: choices(EVIDENCE_KINDS, t, 'legal.risk.evidenceKind'), required: true },
    { key: 'provenance', type: 'choice', label: t('legal.risk.evidence.source'), options: choices(SOURCES, t, 'legal.risk.source'), start: 'observed', required: true },
    { key: 'reference', type: 'text', label: t('legal.risk.evidence.reference'), hint: t('legal.risk.evidence.referenceHint'), required: true, wide: true },
    { key: 'description', type: 'long', label: t('legal.risk.evidence.says') },
]);

/** Something the rule turns on is open, so only an authority's own decision confirms it as it stands. */
const isOpen = computed(() => risk.value.applicability.rule !== null && risk.value.applicability.answer !== 'matched');
const confirmFields = computed(() => {
    const decision = { key: 'determining_document', type: 'text', label: t('legal.risk.confirm.document'), wide: true };

    if (next.value === 'determined') return [{ ...decision, hint: t('legal.risk.confirm.documentHint'), required: true }];

    return isOpen.value ? [{ ...decision, hint: t('legal.risk.confirm.documentInstead') }] : [];
});

const facts = computed(() => {
    const one = risk.value;
    const confidence = one.confidence === null ? null : `${formatNumber(Math.round(Number(one.confidence) * 100), { locale: locale.value })}%`;

    return [
        { key: 'severity', label: t('legal.risk.severityLabel'), value: t(`legal.risk.severity.${one.severity}`) },
        { key: 'likelihood', label: t('legal.risk.likelihoodLabel'), value: t(`legal.risk.likelihood.${one.likelihood}`) },
        { key: 'confidence', label: t('legal.risk.confidenceLabel'), value: confidence },
        { key: 'standing', label: t('legal.risk.standing'), value: t(`legal.risk.determination.${one.determination}`), note: one.attested_by ? t('legal.risk.confirmedBy', { name: nameIn(one.attested_by), date: formatDate(one.attested_at, locale.value) }) : t(`legal.risk.determinationNote.${one.determination}`) },
        { key: 'document', label: t('legal.risk.confirm.document'), value: one.determining_document },
        { key: 'plan', label: t('legal.risk.form.plan'), value: one.remediation_plan },
        { key: 'needed', label: t('legal.risk.form.neededToClose'), value: one.required_closure_documents.map((kind) => t(`legal.risk.evidenceKind.${kind}`)).join(locale.value === 'ar' ? '، ' : ', ') },
    ];
});

/* ── Who has it ────────────────────────────────────────────────────────────────────────── */

const CLOSED = ['resolved', 'accepted', 'withdrawn'];
const { busy: movingNow, refusals: moveRefusals, run } = useAct();
const handling = computed(() => choices([risk.value.remediation_state, ...risk.value.may_move_to.filter((state) => !CLOSED.includes(state))], t, 'legal.risk.remediation'));

async function handle(state) {
    if (state === risk.value.remediation_state) return;
    if (await run(() => api.move(risk.value.legal_entity_id, risk.value.id, state))) changed();
}

const said = (field, value) => ({
    determination: () => t(`legal.risk.determination.${value}`),
    remediation_state: () => t(`legal.risk.remediation.${value}`),
    evidence: () => t(`legal.risk.evidenceKind.${value}`),
    conditions: () => t(`legal.risk.rule.answered.${value}`),
    closed_as: () => t(`legal.risk.remediation.${value}`),
    close_as: () => t(`legal.risk.remediation.${value}`),
}[field]?.() ?? null);
</script>

<template>
  <LegalPage :title="isolateFigures(title)">
    <WhoseRecord list="legal.risks" :label="t('legal.risk.back')" />
    <RecordState :resource="record" :title="t('legal.risk.notHere')" :body="t('legal.risk.notHereBody')">
      <div class="about">
        <p class="about__where"><RiskMarks :risk="risk" /> <span>{{ isolateFigures(found) }}</span></p>
        <p v-if="risk.description" class="about__what" dir="auto">{{ inLanguage(locale, risk.description, risk.description_ar) }}</p>
        <p v-else-if="risk.masked" class="about__quiet">{{ t('legal.risk.partiesWithheld') }}</p>
      </div>

      <LeadFigure :label="penaltyLabel" :metric="risk.penalty?.figure" :statement="words">
        <dl class="when">
          <div>
            <dt>{{ t('legal.risk.deadline') }}</dt>
            <dd v-if="risk.statutory_deadline">
              <bdi>{{ formatDate(risk.statutory_deadline, locale) }}</bdi>
              <strong v-if="risk.is_overdue" class="when__late">{{ t('legal.risk.passed') }}</strong>
            </dd>
            <dd v-else>{{ t('legal.risk.noDeadline') }}</dd>
          </div>
          <div>
            <dt><label for="risk-handling">{{ t('legal.risk.handling') }}</label></dt>
            <dd>
              <UiSelect v-if="mayWrite && !risk.is_closed" id="risk-handling" :model-value="risk.remediation_state" :options="handling" :disabled="movingNow" class="when__state" @update:model-value="handle" />
              <template v-else>{{ t(`legal.risk.remediation.${risk.remediation_state}`) }}</template>
            </dd>
          </div>
          <div>
            <dt>{{ t('legal.risk.responsibleLabel') }}</dt>
            <dd><bdi>{{ risk.responsible ?? t('legal.risk.unassigned') }}</bdi></dd>
          </div>
          <div v-if="risk.financial_impact">
            <dt>{{ t('legal.risk.otherCost') }}</dt>
            <dd><FigureValue :metric="risk.financial_impact.figure" /></dd>
          </div>
          <div v-if="risk.cases.length > 0">
            <dt>{{ t('legal.risk.cases') }}</dt>
            <dd>
              <router-link v-for="one in risk.cases" :key="one.id" :to="{ name: 'legal.case', params: { case: one.id } }" class="when__case">
                {{ t(`legal.risk.caseType.${one.type}`) }}: {{ t(`legal.risk.caseStage.${one.stage}`) }}
              </router-link>
            </dd>
          </div>
        </dl>
        <RefusalNote :reasons="moveRefusals" />
        <template #answer>
          <p v-if="why" class="about__quiet">{{ why }}</p>
          <UiButton v-if="mayEstimate" variant="secondary" class="estimate" @click="estimating = true">{{ t('legal.risk.estimate.title') }}</UiButton>
        </template>
      </LeadFigure>

      <PageSection :title="t('legal.risk.evidence.title')" :subtitle="risk.evidence.length === 0 ? t('legal.risk.evidence.none') : null" framed>
        <template v-if="mayWrite && !risk.is_closed" #actions>
          <UiButton v-if="next && risk.evidence.length > 0 && !risk.is_proposal" variant="secondary" size="sm" @click="confirming = true">{{ t(`legal.risk.confirm.${next}`) }}</UiButton>
          <UiButton variant="secondary" size="sm" @click="adding = true">{{ t('legal.risk.evidence.add') }}</UiButton>
        </template>
        <DataTable v-if="risk.evidence.length > 0" :columns="evidenceColumns" :rows="risk.evidence">
          <template #cell-reference="{ row }">
            <span class="paper">{{ nameIn(row.reference ?? t('legal.risk.withheld')) }}</span>
            <span v-if="row.description" class="paper__says">{{ nameIn(row.description) }}</span>
          </template>
          <template #cell-kind="{ value }">{{ t(`legal.risk.evidenceKind.${value}`) }}</template>
          <template #cell-provenance="{ value }">{{ t(`legal.risk.source.${value}`, {}, value) }}</template>
          <template #cell-recorded_at="{ value }"><bdi>{{ formatDate(value, locale) }}</bdi></template>
        </DataTable>
      </PageSection>

      <PageSection :title="t('legal.risk.ruleBroken')"><RiskConditions :risk="risk" :may-write="mayWrite" @changed="changed" /></PageSection>
      <PageSection :title="t('legal.risk.work.title')"><RiskActions :risk="risk" :may-write="mayWrite" @changed="changed" /></PageSection>
      <PageSection :title="t('legal.risk.closingWords.title')"><RiskClosing :risk="risk" :may-write="mayWrite" @changed="changed" /></PageSection>

      <PageSection v-if="worked.length > 0" :title="t('legal.risk.estimate.record')" framed>
        <DataTable :columns="workedColumns" :rows="worked">
          <template #cell-rule="{ row }">
            <span class="paper">{{ inLanguage(locale, row.rule?.title, row.rule?.title_ar) }}</span>
            <span class="paper__says">{{ termsInWords(row.terms, { t, tn, locale }) }}</span>
          </template>
          <template #cell-from="{ row }">
            {{ workedFrom(row) }}
            <span v-if="row.figures?.base_figure" class="paper__says">{{ t('legal.risk.estimate.ofBase') }} <FigureValue :metric="row.figures.base_figure" /></span>
          </template>
          <template #cell-amount="{ row }">
            <FigureValue v-if="row.figures" :metric="row.figures.figure" />
            <template v-else>{{ t('legal.risk.withheld') }}</template>
          </template>
          <template #cell-recorded_at="{ value }"><bdi>{{ formatDate(value, locale) }}</bdi></template>
        </DataTable>
      </PageSection>

      <PageSection :title="t('legal.risk.facts')">
        <div class="boxed">
          <FactList :facts="facts" />
          <p class="about__quiet">{{ t('legal.risk.independentJudgements') }}</p>
        </div>
      </PageSection>

      <PageSection :title="t('legal.frame.history')">
        <ResourceState :resource="trail" :rows="3"><div class="boxed"><RecordTrail :rows="trail.data.value.data" :words="said" /></div></ResourceState>
      </PageSection>

      <RiskEstimate :open="estimating" :risk="risk" @close="estimating = false" @estimated="changed" />
      <ActForm
        :open="adding"
        :title="t('legal.risk.evidence.add')"
        :action="t('legal.risk.evidence.attach')"
        :fields="evidenceFields"
        :send="(body) => api.addEvidence(risk.legal_entity_id, risk.id, body)"
        @close="adding = false"
        @done="changed"
      />
      <ActForm
        v-if="next"
        :open="confirming"
        :title="t(`legal.risk.confirm.${next}`)"
        :action="t(`legal.risk.confirm.${next}`)"
        :body="t(`legal.risk.confirm.${next}Intro`)"
        :fields="confirmFields"
        :send="(body) => api.confirm(risk.legal_entity_id, risk.id, { ...body, determination: next })"
        @close="confirming = false"
        @done="changed"
      />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.about { display: grid; gap: 8px; }
.about p { margin: 0; }
.about__where { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.about__what { max-width: 46rem; font-size: 15px; line-height: 1.8; color: var(--text); overflow-wrap: anywhere; }
.about__quiet { margin: 8px 0 0; max-width: 46rem; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.when { display: grid; gap: 10px; margin: 0; }
.when > div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: 2px 14px; align-items: baseline; }
.when dt { color: var(--text-muted); }
.when dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.when__late { margin-inline-start: 6px; color: var(--danger-text); }
.when__state { max-width: 16rem; }
.when__case { display: block; font-weight: 600; color: var(--brand-ink); }
.estimate { margin-block-start: 14px; }
.paper { font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
.paper__says { display: block; font-size: 13px; line-height: 1.7; font-weight: 450; color: var(--text-muted); }
.boxed {
    padding: 8px 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.boxed .about__quiet { padding-block-end: 8px; }
</style>

<script setup>
/*
 * One risk: what it could cost and by when it must be answered, what an authority decided about it, the
 * evidence it rests on, what is being done, and whether it is over.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../components/OpenableName.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RecordTrail from '../../components/legal/RecordTrail.vue';
import ResourceState from '../../components/ResourceState.vue';
import RiskActions from '../../components/legal/risk/RiskActions.vue';
import RiskClosing from '../../components/legal/risk/RiskClosing.vue';
import RiskConditions from '../../components/legal/risk/RiskConditions.vue';
import RiskEstimate from '../../components/legal/risk/RiskEstimate.vue';
import RiskEvidence from '../../components/legal/risk/RiskEvidence.vue';
import RiskFine from '../../components/legal/risk/RiskFine.vue';
import RiskForm from '../../components/legal/risk/RiskForm.vue';
import RiskMarks from '../../components/legal/risk/RiskMarks.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import { risks as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFineActs } from '../../components/legal/risk/useFineActs.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { choices, inLanguage, nameIn, titleOf } from '../../lib/legalRisk.js';
import { termsInWords } from '../../lib/penaltyTerms.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('risk');
const opens = useOpenable();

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

/* ── What an authority decided about it ────────────────────────────────────────────────── */

const dialog = useDialog(changed);
const onAnyFine = useFineActs(dialog);
const about = () => ({
    entity: risk.value.legal_entity_id,
    risk: risk.value.id,
    standing: risk.value.fine.standing,
    cases: risk.value.cases.map((one) => ({ value: one.id, label: `${t(`legal.risk.caseType.${one.type}`)}: ${t(`legal.risk.caseStage.${one.stage}`)}` })),
});
const fineActs = {
    record: () => onAnyFine.record(about()),
    putOnItsTax: () => onAnyFine.putOnItsTax(about()),
    pay: () => onAnyFine.pay(about()),
    loosen: (payment) => onAnyFine.loosen(about(), payment),
};
const hasAFine = computed(() => Boolean(risk.value.fine.standing || risk.value.fine.waiting || risk.value.fine.earlier.length > 0));
/** The day what is left has to be paid by. */
const payBy = computed(() => (risk.value.fine.standing?.due_on ? t('legal.risk.fine.by', { on: formatDate(risk.value.fine.standing.due_on, locale.value) }) : null));

/* ── What is known of it, and putting that right ───────────────────────────────────────── */

const correcting = ref(false);

const facts = computed(() => {
    const one = risk.value;
    const confidence = one.confidence === null ? null : `${formatNumber(Math.round(Number(one.confidence) * 100), { locale: locale.value })}%`;

    return [
        { key: 'severity', label: t('legal.risk.severityLabel'), value: t(`legal.risk.severity.${one.severity}`) },
        { key: 'likelihood', label: t('legal.risk.likelihoodLabel'), value: t(`legal.risk.likelihood.${one.likelihood}`) },
        { key: 'confidence', label: t('legal.risk.confidenceLabel'), value: confidence },
        { key: 'standing', label: t('legal.risk.standing'), value: t(`legal.risk.determination.${one.determination}`), note: one.attested_by ? t('legal.risk.confirmedBy', { name: nameIn(one.attested_by), date: formatDate(one.attested_at, locale.value) }) : t(`legal.risk.determinationNote.${one.determination}`) },
        { key: 'document', label: t('legal.risk.confirm.document'), value: one.determining_document },
        { key: 'duty', label: t('legal.risk.form.duty'), value: one.obligation && inLanguage(locale.value, one.obligation.title, one.obligation.title_ar), to: one.obligation && opens({ name: 'legal.duty', params: { duty: one.obligation.id } }) },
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
  <LegalPage :title="isolateFigures(title)" whose>
    <template v-if="mayWrite && risk?.is_closed === false" #actions>
      <UiButton variant="secondary" @click="correcting = true">{{ t('legal.risk.correct') }}</UiButton>
    </template>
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
          <div v-if="risk.fine.left">
            <dt>{{ t('legal.risk.fine.left') }}</dt>
            <dd><FigureValue :metric="risk.fine.left" /> <span v-if="payBy">{{ isolateFigures(payBy) }}</span></dd>
          </div>
          <div v-if="risk.financial_impact">
            <dt>{{ t('legal.risk.otherCost') }}</dt>
            <dd><FigureValue :metric="risk.financial_impact.figure" /></dd>
          </div>
          <div v-if="risk.cases.length > 0">
            <dt>{{ t('legal.risk.cases') }}</dt>
            <dd>
              <OpenableName v-for="one in risk.cases" :key="one.id" :to="{ name: 'legal.case', params: { case: one.id } }" class="when__case">
                {{ t(`legal.risk.caseType.${one.type}`) }}: {{ t(`legal.risk.caseStage.${one.stage}`) }}
              </OpenableName>
            </dd>
          </div>
        </dl>
        <RefusalNote :reasons="moveRefusals" />
        <template #answer>
          <p v-if="why" class="about__quiet">{{ why }}</p>
          <div v-if="mayEstimate || (risk.fine.may.record && !hasAFine)" class="known">
            <UiButton v-if="mayEstimate" variant="secondary" @click="estimating = true">{{ t('legal.risk.estimate.title') }}</UiButton>
            <UiButton v-if="risk.fine.may.record && !hasAFine" variant="secondary" :loading="dialog.opening.value !== null" @click="fineActs.record">{{ t('legal.risk.fine.record') }}</UiButton>
          </div>
        </template>
      </LeadFigure>

      <RiskFine v-if="hasAFine" :fine="risk.fine" :acts="fineActs" @changed="changed" />
      <RiskEvidence :risk="risk" :may-write="mayWrite" @changed="changed" />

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
      <RiskForm :open="correcting" :risk="risk" @close="correcting = false" @done="changed" />
      <LegalDialog :dialog="dialog" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.about { display: grid; gap: var(--space-2); }
.about p { margin: 0; }
.about__where { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.about__what { max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.about__quiet { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.when { display: grid; gap: var(--space-2); margin: 0; }
.when > div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-1) var(--space-3); align-items: baseline; }
.when dt { color: var(--text-muted); }
.when dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.when__late { margin-inline-start: var(--space-2); color: var(--danger-text); }
.when__state { max-width: 16rem; }
.when__case { display: block; font-weight: 500; color: var(--brand-ink); }
.known { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.paper { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.paper__says { display: block; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
.boxed {
    padding: var(--space-2) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.boxed .about__quiet { padding-block-end: var(--space-2); }
</style>

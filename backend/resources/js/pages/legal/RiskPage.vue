<script setup>
/*
 * One risk: what it could cost and by when it must be answered, what an authority decided about it, the
 * evidence it rests on, what is being done, and whether it is over.
 */
import { computed, ref } from 'vue';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import LifeSpan from '../../components/legal/LifeSpan.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureValue from '../../components/FigureValue.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NameCell from '../../components/legal/NameCell.vue';
import PenaltyAmount from '../../components/legal/risk/PenaltyAmount.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RecordTrail from '../../components/legal/RecordTrail.vue';
import RowList from '../../components/legal/RowList.vue';
import ResourceState from '../../components/ResourceState.vue';
import RiskActions from '../../components/legal/risk/RiskActions.vue';
import RiskClosing from '../../components/legal/risk/RiskClosing.vue';
import RiskConditions from '../../components/legal/risk/RiskConditions.vue';
import RiskEstimate from '../../components/legal/risk/RiskEstimate.vue';
import RiskEvidence from '../../components/legal/risk/RiskEvidence.vue';
import RiskFine from '../../components/legal/risk/RiskFine.vue';
import RiskForm from '../../components/legal/risk/RiskForm.vue';
import RiskMarks from '../../components/legal/risk/RiskMarks.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import { risks as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useDialog } from '../../composables/useDialog.js';
import { useRecordResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFineActs } from '../../components/legal/risk/useFineActs.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { dayOn, formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { choices, inLanguage, nameIn, titleOf } from '../../lib/legalRisk.js';
import { termsInWords } from '../../lib/penaltyTerms.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('risk');
const opens = useOpenable();

const record = useRecordResource((entity, signal) => api.one(entity, id.value, signal), () => id.value);
const trail = useRecordResource((entity, signal) => api.history(entity, id.value, signal), () => id.value);
const estimates = useRecordResource((entity, signal) => api.estimates(entity, id.value, signal), () => id.value);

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
/** Recording what the authority decided is the step this record waits for, unless its closing already waits for somebody. */
const mayRecordFine = computed(() => risk.value.fine.may.record && !hasAFine.value);
const isClosing = computed(() => ['waiting', 'approved'].includes(risk.value.closure.state));

/* ── What is known of it, and putting that right ───────────────────────────────────────── */

const correcting = ref(false);
const mayHandle = computed(() => mayWrite.value && !risk.value.is_closed);
const plan = computed(() => [{ key: 'plan', label: t('legal.risk.form.plan'), value: risk.value.remediation_plan }]);
/** The cases that turn on it, each a way to its own record. */
const cases = computed(() => risk.value.cases.map((one) => ({ key: one.id, name: `${t(`legal.risk.caseType.${one.type}`)}: ${t(`legal.risk.caseStage.${one.stage}`)}`, to: { name: 'legal.case', params: { case: one.id } } })));

const closedOn = computed(() => (risk.value.is_closed && risk.value.closed_at ? dayOn(risk.value.closed_at) : null));

const facts = computed(() => {
    const one = risk.value;
    const confidence = one.confidence === null ? null : `${formatNumber(Math.round(Number(one.confidence) * 100), { locale: locale.value })}%`;

    return [
        { key: 'handling', label: t('legal.risk.handling'), value: mayHandle.value ? null : t(`legal.risk.remediation.${one.remediation_state}`) },
        { key: 'responsible', label: t('legal.risk.responsibleLabel'), value: one.responsible ?? t('legal.risk.unassigned') },
        { key: 'severity', label: t('legal.risk.severityLabel'), value: t(`legal.risk.severity.${one.severity}`) },
        { key: 'likelihood', label: t('legal.risk.likelihoodLabel'), value: t(`legal.risk.likelihood.${one.likelihood}`) },
        { key: 'confidence', label: t('legal.risk.confidenceLabel'), value: confidence },
        { key: 'standing', label: t('legal.risk.standing'), value: t(`legal.risk.determination.${one.determination}`), note: one.attested_by ? t('legal.risk.confirmedBy', { name: nameIn(one.attested_by), date: formatDate(one.attested_at, locale.value) }) : t(`legal.risk.determinationNote.${one.determination}`) },
        { key: 'document', label: t('legal.risk.confirm.document'), value: one.determining_document },
        { key: 'duty', label: t('legal.risk.form.duty'), value: one.obligation && inLanguage(locale.value, one.obligation.title, one.obligation.title_ar), to: one.obligation && opens({ name: 'legal.duty', params: { duty: one.obligation.id } }) },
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
  <LegalPage
    :title="isolateFigures(title)"
    :record="t('legal.risk.risk')"
    :under="risk ? (risk.statutory_deadline ? place : isolateFigures(found)) : null"
    :figure-label="risk ? penaltyLabel : null"
    whose
  >
    <template v-if="risk" #figure><PenaltyAmount :risk="risk" :says-basis="!risk.penalty?.is_imposed" /></template>
    <!-- From the day it was found to its legal day, and how far past it stands today. -->
    <template v-if="risk?.statutory_deadline" #course>
      <LifeSpan :from="risk.detected_on" :to="risk.statutory_deadline" :near="30" :first-name="t('legal.risk.found')" :last-name="t('legal.risk.deadline')" :over="closedOn" />
    </template>
    <template v-if="risk" #standing>
      <div class="stands">
        <p v-if="!risk.is_closed || !risk.statutory_deadline" class="stands__day"><span class="quiet">{{ t('legal.risk.deadline') }}</span> <DaysAway v-if="risk.statutory_deadline" :on="risk.statutory_deadline" /><template v-else>{{ t('legal.risk.noDeadline') }}</template></p>
        <RiskMarks :risk="risk" />
        <div v-if="mayHandle" class="stands__handling">
          <UiField :label="t('legal.risk.handling')" for-id="risk-handling">
            <UiSelect id="risk-handling" :model-value="risk.remediation_state" :options="handling" :disabled="movingNow" @update:model-value="handle" />
          </UiField>
          <RefusalNote :reasons="moveRefusals" />
        </div>
        <p v-if="why" class="quiet">{{ why }}</p>
      </div>
    </template>
    <template v-if="risk && (mayHandle || mayRecordFine)" #actions>
      <UiButton v-if="mayHandle" variant="secondary" @click="correcting = true">{{ t('legal.risk.correct') }}</UiButton>
      <UiButton v-if="mayEstimate" variant="secondary" @click="estimating = true">{{ t('legal.risk.estimate.title') }}</UiButton>
      <UiButton v-if="mayRecordFine" :variant="isClosing ? 'secondary' : 'primary'" :loading="dialog.opening.value !== null" @click="fineActs.record">{{ t('legal.risk.fine.record') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.risk.notHere')" :body="t('legal.risk.notHereBody')">
      <Sheet>
        <SheetPart v-if="risk.description || risk.masked" :title="t('legal.risk.form.description')">
          <p v-if="risk.description" class="reads" dir="auto">{{ inLanguage(locale, risk.description, risk.description_ar) }}</p>
          <p v-else class="quiet">{{ t('legal.risk.partiesWithheld') }}</p>
        </SheetPart>

        <RiskFine v-if="hasAFine" :fine="risk.fine" :acts="fineActs" @changed="changed" />

        <SheetPart :title="t('legal.risk.work.title')">
          <FactList v-if="risk.remediation_plan" :facts="plan" class="plan" />
          <RiskActions :risk="risk" :may-write="mayWrite" @changed="changed" />
        </SheetPart>

        <RiskEvidence :risk="risk" :may-write="mayWrite" @changed="changed" />
        <SheetPart :title="t('legal.risk.ruleBroken')"><RiskConditions :risk="risk" :may-write="mayWrite" @changed="changed" /></SheetPart>

        <SheetPart v-if="worked.length > 0" :title="t('legal.risk.estimate.record')" flush>
          <DataTable :columns="workedColumns" :rows="worked">
            <template #cell-rule="{ row }"><NameCell :name="inLanguage(locale, row.rule?.title, row.rule?.title_ar) ?? ''" :under="[termsInWords(row.terms, { t, tn, locale })]" /></template>
            <template #cell-from="{ row }">
              {{ workedFrom(row) }}
              <span v-if="row.figures?.base_figure" class="under">{{ t('legal.risk.estimate.ofBase') }} <FigureValue :metric="row.figures.base_figure" /></span>
            </template>
            <template #cell-amount="{ row }">
              <FigureValue v-if="row.figures" :metric="row.figures.figure" />
              <template v-else>{{ t('legal.risk.withheld') }}</template>
            </template>
            <template #cell-recorded_at="{ value }"><bdi>{{ formatDate(value, locale) }}</bdi></template>
          </DataTable>
        </SheetPart>

        <SheetPart :title="t('legal.risk.closingWords.title')"><RiskClosing :risk="risk" :may-write="mayWrite" @changed="changed" /></SheetPart>

        <SheetPart :title="t('legal.frame.history')">
          <ResourceState :resource="trail" :rows="3"><RecordTrail :rows="trail.data.value.data" :words="said" /></ResourceState>
        </SheetPart>

        <template #margin>
          <div class="margin">
            <dl v-if="risk.financial_impact" class="cost"><dt>{{ t('legal.risk.otherCost') }}</dt><dd><FigureValue :metric="risk.financial_impact.figure" /></dd></dl>
            <div v-if="cases.length > 0"><p class="quiet">{{ t('legal.risk.cases') }}</p><RowList :rows="cases" bare /></div>
            <FactList :facts="facts" />
            <p class="quiet">{{ t('legal.risk.independentJudgements') }}</p>
          </div>
        </template>
      </Sheet>

      <RiskEstimate :open="estimating" :risk="risk" @close="estimating = false" @estimated="changed" />
      <RiskForm :open="correcting" :risk="risk" @close="correcting = false" @done="changed" />
      <LegalDialog :dialog="dialog" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.stands__handling { flex: 1 1 100%; display: grid; max-inline-size: 22rem; }
.stands { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-6); }
.stands__day { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; }
.reads { max-width: 68ch; margin: 0; font-size: var(--type-3); line-height: var(--leading-read); overflow-wrap: anywhere; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.under { display: block; font-size: var(--type-1); color: var(--text-3); }
.plan { margin-block-end: var(--space-4); }
.margin { display: grid; gap: var(--space-5); }
.cost { margin: 0; }
.cost dt { font-size: var(--type-1); color: var(--text-3); }
.cost dd { margin: 0; font-size: var(--type-3); }
</style>

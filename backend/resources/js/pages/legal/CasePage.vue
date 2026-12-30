<script setup>
/*
 * One case: the day it has to be answered, where it stands, the fine its decision set, and the whole matter
 * it is a step of.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import CaseChain from '../../components/legal/case/CaseChain.vue';
import CaseForm from '../../components/legal/case/CaseForm.vue';
import CaseMove from '../../components/legal/case/CaseMove.vue';
import CasePapers from '../../components/legal/case/CasePapers.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import DueDay from '../../components/legal/DueDay.vue';
import FactList from '../../components/legal/FactList.vue';
import FineList from '../../components/legal/risk/FineList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OpenableName from '../../components/OpenableName.vue';
import Stations from '../../components/marks/Stations.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RecordTrail from '../../components/legal/RecordTrail.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { cases as api, risks } from '../../api/endpoints.js';
import { useCaseCorrection } from '../../components/legal/case/useCaseCorrection.js';
import { useDialog } from '../../composables/useDialog.js';
import { useRecordResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFineActs } from '../../components/legal/risk/useFineActs.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResource } from '../../composables/useResource.js';
import { formatDate } from '../../lib/format.js';
import { contestOf, RISK_LINKS, stageTone } from '../../lib/legalCase.js';
import { choices, inLanguage, nameIn, titleOf } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const opens = useOpenable();
const id = useRecordId('case');

const record = useRecordResource((entity, signal) => api.one(entity, id.value, signal), () => id.value);
const trail = useRecordResource((entity, signal) => api.history(entity, id.value, signal), () => id.value);

const one = computed(() => record.data.value?.data ?? null);
const mayWrite = computed(() => auth.can('legal.manage_obligations'));
const words = (key) => inLanguage(locale.value, one.value[key], one.value[`${key}_ar`]);
const title = computed(() => (one.value ? titleOf(one.value, locale.value) ?? t('legal.risk.titleWithheld') : t('legal.case.one')));

function changed() {
    [record, trail].forEach((resource) => resource.load());
}

/* ── Where it stands ───────────────────────────────────────────────────────────────────── */

const side = computed(() => (one.value.counterparty
    ? t(`legal.case.sideWith.${one.value.posture}`, { name: nameIn(one.value.counterparty) })
    : t(`legal.risk.casePosture.${one.value.posture}`)));

/** While it is open, the day to answer by. Once it is over, the day it ended and how. */
const lead = computed(() => {
    const now = one.value;

    if (now === null) return null;
    if (!now.is_closed) return { label: t('legal.case.deadline'), on: now.action_deadline, none: t('legal.case.noDeadline') };
    if (now.stage !== 'decided') return { label: t('legal.case.ended'), none: t(`legal.risk.caseStage.${now.stage}`) };

    return { label: t(now.decision_on ? 'legal.case.move.decidedOn' : 'legal.case.decided'), on: now.decision_on, over: true, none: t('legal.risk.caseStage.decided') };
});

const facts = computed(() => {
    const now = one.value;
    const day = (date) => (date ? formatDate(date, locale.value) : null);

    return [
        { key: 'heard', label: t('legal.case.heardBy'), value: now.forum_name ?? words('authority') ?? t(`legal.risk.caseForumKind.${now.forum}`), note: words('jurisdiction') },
        { key: 'reference', label: t('legal.case.reference'), value: now.reference },
        { key: 'filed', label: t('legal.case.filed'), value: day(now.filed_on) },
        { key: 'hearing', label: t('legal.case.hearing'), value: day(now.hearing_on) },
        { key: 'document', label: t('legal.case.document'), value: now.decision_document },
        // Where nothing follows the case, who answers for it stands beside its day instead.
        after.value !== null && { key: 'responsible', label: t('legal.risk.responsibleLabel'), value: now.responsible ?? t('legal.risk.unassigned') },
    ].filter(Boolean);
});

const dayOf = (step) => step.decision_on ?? (step.is_closed ? null : step.action_deadline ?? step.filed_on) ?? null;
/** The steps of the matter as stations. The one on this page carries the wave, and one whose day has passed says so. */
const way = computed(() => (one.value?.chain.whole ?? []).filter(({ step }) => step === 'case').map((step) => ({
    key: step.id,
    name: t(`legal.risk.caseType.${step.type}`),
    when: dayOf(step) && formatDate(dayOf(step), locale.value),
    state: step.is_overdue ? 'late' : step.is_this ? 'now' : step.is_closed ? 'done' : 'ahead',
    stateName: t(`legal.risk.caseStage.${step.stage}`),
    to: step.is_this ? null : { name: 'legal.case', params: { case: step.id } },
})));
/** What followed this one: for whoever opens a decided case that is where the matter went on. */
const after = computed(() => {
    const cases = (one.value?.chain.whole ?? []).filter(({ step }) => step === 'case');

    return cases[cases.findIndex((step) => step.is_this) + 1] ?? null;
});

/* ── What can be done about it ─────────────────────────────────────────────────────────── */

const doing = ref(null);
const dialog = useDialog(changed);
const correct = useCaseCorrection(dialog);

/* A fine is kept on a risk, so what this decision set goes on one of those the case is about. */
const { record: recordFine } = useFineActs(dialog);
const fineOn = computed(() => one.value.fine_on.map((risk) => ({
    key: risk.id,
    risk,
    name: named(risk),
    to: opens(risk.to),
    about: [t(risk.standing === null ? 'legal.case.fine.none' : 'legal.case.fine.stands')],
})));
const lacksARisk = computed(() => mayWrite.value && auth.can('legal.view_financial_exposure')
    && ['decided', 'settled'].includes(one.value.stage) && one.value.chain.risks.length === 0);

const next = computed(() => contestOf(one.value.type));
/** What is known of an objection to this decision before anybody types a word. */
const against = computed(() => ({
    type: next.value, posture: 'brought_by_us', contests: `case:${one.value.id}`, counterparty: one.value.counterparty ?? '',
    jurisdiction_id: one.value.jurisdiction_id ?? '', forum: next.value === 'objection' ? one.value.forum : '',
}));
const mayContest = computed(() => !one.value.is_closed && one.value.contests_case_id === null && one.value.type !== 'violation');
const opened = (made) => router.push({ name: 'legal.case', params: { case: made.id } });

const register = useResource((signal) => risks.list(one.value.legal_entity_id, {}, signal));
const others = useResource((signal) => api.list(one.value.legal_entity_id, {}, signal));

function start(act, ...needs) {
    needs.forEach((resource) => resource.load());
    doing.value = act;
}

const named = (row) => titleOf(row, locale.value) ?? t('legal.risk.titleWithheld');
const linkFields = computed(() => [
    { key: 'legal_risk_id', type: 'choice', label: t('legal.case.link.risk'), options: (register.data.value?.data ?? []).map((row) => ({ value: row.id, label: named(row) })), required: true, wide: true },
    { key: 'link', type: 'choice', label: t('legal.case.link.how'), options: choices(RISK_LINKS, t, 'legal.risk.caseRiskLink'), required: true, wide: true },
    { key: 'note', type: 'long', label: t('legal.case.link.note') },
]);
const contestFields = computed(() => [{
    key: 'contested',
    type: 'choice',
    label: t('legal.case.form.contests'),
    options: (others.data.value?.data ?? []).filter((row) => row.id !== one.value.id)
        .map((row) => ({ value: row.id, label: t('legal.case.form.contestsCase', { kind: t(`legal.risk.caseType.${row.type}`), title: nameIn(named(row)) }) })),
    required: true,
    wide: true,
}]);

const said = (field, value) => ({
    type: () => t(`legal.risk.caseType.${value}`),
    stage: () => t(`legal.risk.caseStage.${value}`),
    link: () => t(`legal.risk.caseRiskLink.${value}`),
}[field]?.() ?? null);
</script>

<template>
  <LegalPage
    :title="isolateFigures(title)"
    :record="one ? t(`legal.risk.caseType.${one.type}`) : t('legal.case.one')"
    :under="one ? side : null"
    :figure-label="lead?.label"
    whose
  >
    <template v-if="lead" #figure><DueDay :on="lead.on" :over="lead.over">{{ lead.none }}</DueDay></template>
    <!-- The whole matter as a way: what was decided, the step on this page, what is still to come. Each step opens under its own name below. -->
    <template v-if="way.length > 1" #course><Stations :items="way" hue="teal" :label="t('legal.case.chain')" /></template>
    <template v-if="one" #standing>
      <span class="stands">
        <StatusChip :tone="stageTone(one)" :label="t(`legal.risk.caseStage.${one.stage}`)" />
        <StatusChip v-if="one.is_proposal" tone="brand" :label="t('legal.risk.proposed')" />
        <span v-if="!one.is_closed && !one.action_deadline" class="quiet">{{ t('legal.case.noDeadlineNote') }}</span>
      </span>
      <p v-if="after" class="after">
        <span class="quiet">{{ t(`legal.risk.caseType.${after.type}`) }}</span>
        <OpenableName class="after__name" :to="{ name: 'legal.case', params: { case: after.id } }">{{ nameIn(named(after)) }}</OpenableName>
        <DaysAway v-if="after.action_deadline && !after.is_closed" :on="after.action_deadline" />
      </p>
      <p v-else class="after">
        <span class="quiet">{{ t('legal.risk.responsibleLabel') }}</span>
        <span class="after__name"><bdi>{{ one.responsible ?? t('legal.risk.unassigned') }}</bdi></span>
      </p>
    </template>
    <template v-if="mayWrite && (one?.may_move_to?.length > 0 || one?.stage === 'decided')" #actions>
      <template v-if="one.may_move_to.length > 0">
        <UiButton v-if="one.stage === 'draft'" variant="secondary" @click="doing = 'revise'">{{ t('legal.case.form.revise') }}</UiButton>
        <UiButton v-else variant="secondary" :loading="dialog.opening.value === 'correct'" @click="correct(one)">{{ t('legal.case.correct.title') }}</UiButton>
        <UiButton variant="primary" @click="doing = 'move'">{{ t('legal.case.move.title') }}</UiButton>
      </template>
      <UiButton v-if="one.stage === 'decided'" variant="secondary" @click="doing = 'object'">{{ t(`legal.case.contestDecision.${next}`) }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.case.notHere')" :body="t('legal.case.notHereBody')">
      <Sheet>
        <SheetPart v-if="one.stage === 'decided' && (one.masked || words('decision_summary'))" :title="t('legal.case.decided')">
          <p class="reads">{{ one.masked ? t('legal.risk.withheld') : words('decision_summary') }}</p>
        </SheetPart>

        <SheetPart :title="t('legal.case.form.about')">
          <p v-if="one.masked" class="quiet">{{ t('legal.risk.partiesWithheld') }}</p>
          <p v-else class="reads">{{ nameIn(words('description')) }}</p>
        </SheetPart>

        <SheetPart v-if="one.fines.length > 0 || fineOn.length > 0 || lacksARisk" :title="t('legal.case.fine.title')" :note="lacksARisk ? t('legal.case.fine.linkFirst') : null">
          <FineList v-if="one.fines.length > 0" :fines="one.fines" @changed="changed" />
          <RowList v-if="fineOn.length > 0" :rows="fineOn">
            <template #acts="{ row }">
              <UiButton size="sm" variant="secondary" :loading="dialog.opening.value === `fine-${row.key}`" @click="recordFine({ entity: one.legal_entity_id, risk: row.key, standing: row.risk.standing, inCase: one.id })">
                {{ t(row.risk.standing === null ? 'legal.risk.fine.record' : 'legal.risk.fine.later') }}
              </UiButton>
            </template>
          </RowList>
        </SheetPart>

        <SheetPart :title="t('legal.case.chain')" :note="t(one.chain.whole.length === 0 ? 'legal.case.chainAlone' : 'legal.case.chainNote')">
          <template v-if="mayWrite" #acts>
            <UiButton v-if="mayContest" variant="secondary" size="sm" @click="start('contest', others)">{{ t('legal.case.contest.title') }}</UiButton>
            <UiButton variant="secondary" size="sm" @click="start('link', register)">{{ t('legal.case.link.title') }}</UiButton>
          </template>
          <CaseChain v-if="one.chain.whole.length > 0" :steps="one.chain.whole" :links="one.chain.risks" />
        </SheetPart>

        <CasePapers v-if="auth.can('legal.view_privileged')" :one="one" />

        <SheetPart :title="t('legal.frame.history')">
          <ResourceState :resource="trail" :rows="3"><RecordTrail :rows="trail.data.value.data" :words="said" /></ResourceState>
        </SheetPart>

        <template #margin><FactList :facts="facts" /></template>
      </Sheet>

      <LegalDialog :dialog="dialog" />
      <CaseMove :open="doing === 'move'" :one="one" @close="doing = null" @done="changed" />
      <CaseForm :open="doing === 'revise'" :draft="one" @close="doing = null" @done="changed" />
      <CaseForm :open="doing === 'object'" :title="t(`legal.case.contestDecision.${next}`)" :known="against" @close="doing = null" @done="opened" />
      <ActForm
        :open="doing === 'link'"
        :title="t('legal.case.link.title')"
        :action="t('legal.case.link.save')"
        :fields="linkFields"
        :send="(body) => api.linkRisk(one.legal_entity_id, one.id, body)"
        @close="doing = null"
        @done="changed"
      />
      <ActForm
        :open="doing === 'contest'"
        :title="t('legal.case.contest.title')"
        :action="t('legal.case.contest.save')"
        :fields="contestFields"
        :send="({ contested }) => api.contest(one.legal_entity_id, one.id, contested)"
        @close="doing = null"
        @done="changed"
      />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.after { display: grid; justify-items: start; margin: var(--space-2) 0 0; }
.after__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); }
.reads { max-width: 68ch; margin: 0; font-size: var(--type-3); line-height: var(--leading-read); overflow-wrap: anywhere; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>

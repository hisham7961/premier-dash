<script setup>
/*
 * One case: the day it has to be answered, where it stands, and the whole matter it is a step of.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import CaseChain from '../../components/legal/case/CaseChain.vue';
import CaseForm from '../../components/legal/case/CaseForm.vue';
import CaseMove from '../../components/legal/case/CaseMove.vue';
import CasePapers from '../../components/legal/case/CasePapers.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RecordTrail from '../../components/legal/RecordTrail.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import WhoseRecord from '../../components/legal/WhoseRecord.vue';
import { isolateFigures } from '../../components/figureText.js';
import { cases as api, risks } from '../../api/endpoints.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { formatDate } from '../../lib/format.js';
import { contestOf, RISK_LINKS, stageTone } from '../../lib/legalCase.js';
import { choices, inLanguage, nameIn, titleOf } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const id = useRecordId('case');

const record = useEntityResource((entity, signal) => api.one(entity, id.value, signal), () => id.value);
const trail = useEntityResource((entity, signal) => api.history(entity, id.value, signal), () => id.value);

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

/** While it is open, the day to answer by. Once it is over, how it ended. */
const lead = computed(() => {
    const now = one.value;

    if (!now.is_closed) {
        return { label: t('legal.case.deadline'), says: now.action_deadline ? formatDate(now.action_deadline, locale.value) : t('legal.case.noDeadline') };
    }
    if (now.stage !== 'decided') return { label: t('legal.case.ended'), says: t(`legal.risk.caseStage.${now.stage}`) };

    return {
        label: now.decision_on ? t('legal.case.decidedOn', { date: formatDate(now.decision_on, locale.value) }) : t('legal.case.decided'),
        says: now.masked ? t('legal.risk.withheld') : words('decision_summary'),
    };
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
        { key: 'responsible', label: t('legal.risk.responsibleLabel'), value: now.responsible ?? t('legal.risk.unassigned') },
    ];
});

/* ── What can be done about it ─────────────────────────────────────────────────────────── */

const doing = ref(null);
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
  <LegalPage :title="isolateFigures(title)">
    <template v-if="mayWrite && one?.may_move_to?.length > 0" #actions>
      <UiButton v-if="one.stage === 'draft'" variant="secondary" @click="doing = 'revise'">{{ t('legal.case.form.revise') }}</UiButton>
      <UiButton variant="primary" @click="doing = 'move'">{{ t('legal.case.move.title') }}</UiButton>
    </template>
    <WhoseRecord list="legal.cases" :label="t('legal.case.back')" />
    <RecordState :resource="record" :title="t('legal.case.notHere')" :body="t('legal.case.notHereBody')">
      <div class="about">
        <p class="about__where">
          <strong>{{ t(`legal.risk.caseType.${one.type}`) }}</strong>
          <StatusChip v-if="one.is_proposal" tone="brand" :label="t('legal.risk.proposed')" />
          <StatusChip :tone="stageTone(one)" :label="t(`legal.risk.caseStage.${one.stage}`)" />
          <span>{{ side }}</span>
        </p>
        <p v-if="one.masked" class="about__quiet">{{ t('legal.risk.partiesWithheld') }}</p>
        <p v-else class="about__what">{{ nameIn(words('description')) }}</p>
      </div>

      <LeadFigure :label="lead.label" :statement="lead.says">
        <FactList :facts="facts" />
        <template #answer>
          <p v-if="one.is_overdue" class="late">{{ t('legal.risk.passed') }}</p>
          <p v-else-if="!one.is_closed && !one.action_deadline" class="about__quiet">{{ t('legal.case.noDeadlineNote') }}</p>
          <UiButton v-if="mayWrite && one.stage === 'decided'" variant="secondary" class="contest" @click="doing = 'object'">{{ t(`legal.case.contestDecision.${next}`) }}</UiButton>
        </template>
      </LeadFigure>

      <PageSection :title="t('legal.case.chain')" :subtitle="one.chain.whole.length === 0 ? t('legal.case.chainAlone') : null">
        <template v-if="mayWrite" #actions>
          <UiButton v-if="mayContest" variant="secondary" size="sm" @click="start('contest', others)">{{ t('legal.case.contest.title') }}</UiButton>
          <UiButton variant="secondary" size="sm" @click="start('link', register)">{{ t('legal.case.link.title') }}</UiButton>
        </template>
        <template v-if="one.chain.whole.length > 0">
          <CaseChain :steps="one.chain.whole" :links="one.chain.risks" />
          <p class="about__quiet">{{ t('legal.case.chainNote') }}</p>
        </template>
      </PageSection>

      <CasePapers v-if="auth.can('legal.view_privileged')" :one="one" />

      <PageSection :title="t('legal.frame.history')">
        <ResourceState :resource="trail" :rows="3"><div class="boxed"><RecordTrail :rows="trail.data.value.data" :words="said" /></div></ResourceState>
      </PageSection>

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
.about { display: grid; gap: 8px; }
.about p { margin: 0; }
.about__where { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.about__where strong { color: var(--text); }
.about__what { max-width: 46rem; font-size: 15px; line-height: 1.8; color: var(--text); overflow-wrap: anywhere; }
.about__quiet { margin: 8px 0 0; max-width: 46rem; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.late { margin: 4px 0 0; font-size: 14px; font-weight: 650; color: var(--danger-text); }
.contest { margin-block-start: 14px; }
.boxed {
    padding: 8px 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
</style>

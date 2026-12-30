<script setup>
/*
 * One decision: what was decided, what stands in the way of putting it on record, and, apart from
 * it, what an authority did.
 */
import { computed } from 'vue';
import OpenableName from '../../components/OpenableName.vue';
import ApprovalsLink from '../../components/legal/ApprovalsLink.vue';
import DividendSection from '../../components/legal/governance/DividendSection.vue';
import FactGrid from '../../components/legal/FactGrid.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MeetingSection from '../../components/legal/governance/MeetingSection.vue';
import Paper from '../../components/legal/Paper.vue';
import ProofSection from '../../components/legal/governance/ProofSection.vue';
import RecordLead from '../../components/legal/RecordLead.vue';
import RecordState from '../../components/legal/RecordState.vue';
import UiButton from '../../components/UiButton.vue';
import { chipOf, detailRows, titleOfAct, whenDecided } from '../../lib/decisionWords.js';
import { formatDate } from '../../lib/format.js';
import { inLanguage } from '../../lib/legalRisk.js';
import { isolateFigures } from '../../components/figureText.js';
import { legal as api } from '../../api/endpoints.js';
import { nameOf, textOf } from '../../lib/entityWords.js';
import { provideEntityRecord, useAbout } from '../../composables/useEntityRecord.js';
import { REVOCATION, useDecisionActs } from '../../composables/useDecisionActs.js';
import { useI18n } from '../../i18n/index.js';
import { useRecordId, useRecordOwner } from '../../composables/useLegalScope.js';

const { t, locale } = useI18n();
const entityId = useRecordOwner();
const id = useRecordId('act');
const record = provideEntityRecord(entityId);
const { may, dialog, facts, words, catalogue } = record;
const acts = useDecisionActs(record);

catalogue.ensureDecisions();
const decision = useAbout((entity, signal) => api.governanceAct(entity, id.value, signal), () => id.value, record);
const act = computed(() => decision.data.value?.data ?? null);

const title = computed(() => (act.value ? titleOfAct(act.value, words.value) : t('legal.governance.title')));
const chip = computed(() => chipOf(act.value, words.value));
const holderName = (holding) => (facts.data.value?.data ?? []).find((fact) => fact.id === holding && !fact.masked)?.value.name ?? null;

/** What ends an authority takes nobody's place: it has a first day, and names what it ended. */
const ends = computed(() => act.value.kind === REVOCATION);

const about = computed(() => {
    const it = act.value;

    return [
        { key: 'body', label: t('legal.governance.decidedBy'), value: it.decided_by_body ? [t(`legal.governance.body.${it.decided_by_body}`), it.body_detail].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ') : null },
        { key: 'mode', label: t('legal.decision.form.mode'), value: it.decision_mode ? t(`legal.decision.mode.${it.decision_mode}`) : null },
        { key: 'on', label: t('legal.governance.decidedOn'), value: whenDecided(it, words.value), sentence: true },
        { key: 'from', label: t(`legal.decision.form.${ends.value ? 'endsFrom' : 'from'}`), value: it.operative_from ? formatDate(it.operative_from, locale.value) : null },
        { key: 'to', label: t('legal.decision.form.to'), value: it.operative_to ? formatDate(it.operative_to, locale.value) : null },
        { key: 'minutes', label: t('legal.decision.form.minutes'), value: it.minute_reference },
        { key: 'settled', label: t('legal.record.whyOver'), value: it.settled_reason },
    ];
});

/** A list of things is given its own lines; everything else stands beside its label. */
const details = computed(() => detailRows(act.value, words.value, holderName));
const lines = computed(() => details.value.filter(({ value }) => Array.isArray(value)));

const LINKS = ['supersedes', 'ended_by', 'superseded_by', 'authorised_by'];
const near = computed(() => [
    ...LINKS.filter((key) => act.value[key]).map((key) => ({ key, label: t(`legal.decision.near.${ends.value && key === 'supersedes' ? 'ends' : key}`), act: act.value[key] })),
    ...act.value.carried_out_by.map((one) => ({ key: `out-${one.id}`, label: t('legal.decision.near.carried_out_by'), act: one })),
]);

const HUES = { positive: 'teal', warning: 'amber', danger: 'coral', info: 'sky', neutral: 'graphite' };
/** A draft that nobody was asked about yet, one that was approved and is not on record, or one an authority has not entered. */
const needsYou = computed(() => may.write && ((isDraft.value && asked.value?.status !== 'pending') || chip.value.tone === 'warning'));
const isDraft = computed(() => act.value.record_state === 'drafted');
const asked = computed(() => (act.value.asked?.is_this_version ? act.value.asked : null));
const stands = computed(() => act.value.record_state === 'recorded');
const canLead = computed(() => stands.value && act.value.kind === 'expansion_decision' && act.value.outcome === null);
/** Somebody asked for it to be taken back already, and that request has its own place on the page. */
const goingBack = computed(() => act.value.requests.some(({ does }) => does === 'withdraw'));
const canReplace = computed(() => stands.value && !ends.value && act.value.supersedes?.record_state === 'recorded');
</script>

<template>
  <LegalPage :title="title" :record="act ? t(`legal.governance.kind.${act.kind}`) : t('legal.change.decision')" whose>
    <RecordState :resource="decision" :title="t('legal.decision.notHere')" :body="t('legal.decision.notHereBody')">
      <RecordLead
        :label="t(act.decided_on ? 'legal.governance.decidedOn' : isDraft ? 'legal.decision.whatDraft' : 'legal.decision.what')"
        :statement="whenDecided(act, words) ?? t(`legal.governance.kind.${act.kind}`)"
        :large="Boolean(act.decided_on)"
        :standing-title="chip.label"
        :stands-in="needsYou ? 'lime' : HUES[chip.tone]"
      >
        <template #facts>
          <h2 v-if="isDraft && act.decided_on" class="card__title">{{ t('legal.decision.whatDraft') }}</h2>
          <FactGrid :facts="[...about.filter(({ key }) => key !== 'on' || !act.decided_on), ...details.filter(({ value }) => !Array.isArray(value))]" />
        </template>
        <template v-if="lines.length > 0 || act.masked" #default>
          <template v-for="list in lines" :key="list.key">
            <h3 class="card__title">{{ list.label }}</h3>
            <ol class="card__list"><li v-for="line in list.value" :key="line"><bdi>{{ isolateFigures(line) }}</bdi></li></ol>
          </template>
          <p v-if="act.masked" class="card__line">{{ t('legal.decision.masked') }}</p>
        </template>
        <template #standing>
          <p class="stands__says">{{ textOf(act.effect, locale) }}</p>
          <p v-if="asked" class="stands__says">
            {{ isolateFigures(t(asked.status === 'pending' ? 'legal.shared.waits' : 'legal.shared.approved', { n: asked.approval_id })) }}
            <ApprovalsLink v-if="asked.status === 'pending'" class="stands__go" />
          </p>
          <div v-if="may.write" class="stands__acts">
            <template v-if="isDraft">
              <UiButton v-if="asked?.status === 'approved'" variant="primary" @click="acts.putOnRecord(act)">{{ t('legal.decision.record') }}</UiButton>
              <UiButton v-else-if="!asked" variant="primary" @click="acts.askToRecord(act)">{{ t('legal.shared.askApproval') }}</UiButton>
              <UiButton v-if="!act.masked" :loading="dialog.opening.value === 'revise'" @click="acts.revise(act)">{{ t('legal.record.change') }}</UiButton>
              <UiButton variant="ghost" @click="acts.discard(act)">{{ t('legal.decision.discard') }}</UiButton>
            </template>
            <template v-else-if="stands">
              <!-- Until the authority has entered it, its answer is what is waited for, so it is entered where that is said. -->
              <UiButton v-if="chip.tone === 'warning'" variant="primary" :loading="dialog.opening.value === 'attest'" @click="acts.askToAttest(act)">{{ t('legal.decision.proof.add') }}</UiButton>
              <UiButton v-if="canReplace" :variant="chip.tone === 'warning' ? 'secondary' : 'primary'" @click="acts.markReplaced(act)">{{ t('legal.decision.replaced.action') }}</UiButton>
              <UiButton v-if="canLead" :loading="dialog.opening.value === 'led'" @click="acts.ledTo(act)">{{ t('legal.decision.led.title') }}</UiButton>
              <UiButton v-if="act.kind === 'shareholder_meeting'" @click="acts.draft(null, { authorising_act_id: act.id, decision_mode: 'meeting', decided_on: act.decided_on, decided_by_body: act.decided_by_body })">{{ t('legal.decision.resolution') }}</UiButton>
              <UiButton v-if="!act.masked" @click="acts.replace(act)">{{ t('legal.decision.replace') }}</UiButton>
              <UiButton v-if="!goingBack" variant="ghost" @click="acts.askToWithdraw(act)">{{ t('legal.decision.back.title') }}</UiButton>
            </template>
          </div>
        </template>
      </RecordLead>

      <div v-if="act.outcome || near.length > 0 || act.documents?.length > 0" class="beside">
        <Paper v-if="act.outcome || near.length > 0" :title="t('legal.decision.near.title')">
          <ul class="near">
            <li v-if="act.outcome">
              <span class="near__label">{{ t('legal.decision.led.done') }}</span>
              <bdi>{{ act.outcome.withheld ? t('legal.shared.withheld') : nameOf(act.outcome, locale) }}</bdi>
            </li>
            <li v-for="one in near" :key="one.key">
              <span class="near__label">{{ one.label }}</span>
              <OpenableName class="stands__go" :to="{ name: 'legal.decision', params: { act: one.act.id }, query: { entity: entityId } }"><bdi>{{ one.act.masked ? t(`legal.governance.kind.${one.act.kind}`) : inLanguage(locale, one.act.title, one.act.title_ar) }}</bdi></OpenableName>
            </li>
          </ul>
        </Paper>
        <Paper v-if="act.documents?.length > 0" :title="t('legal.decision.papers')">
          <ul class="papers">
            <li v-for="paper in act.documents" :key="paper.id"><bdi>{{ paper.title_masked ? t('legal.record.paperWithheld') : inLanguage(locale, paper.title, paper.title_ar) }}</bdi></li>
          </ul>
        </Paper>
      </div>

      <Paper v-for="request in act.requests.filter(({ does }) => does === 'withdraw')" :key="request.approval_id" :title="t('legal.decision.request.withdraw')">
        <p v-if="request.reason" class="card__line"><bdi>{{ request.reason }}</bdi></p>
        <p class="card__line">{{ isolateFigures(t(request.status === 'pending' ? 'legal.shared.waits' : 'legal.shared.approved', { n: request.approval_id })) }}
          <ApprovalsLink v-if="request.status === 'pending'" class="stands__go" /></p>
        <UiButton v-if="may.write && request.status === 'approved'" size="sm" variant="danger" @click="acts.carryOut(act, request)">{{ t('legal.decision.request.withdraw') }}</UiButton>
      </Paper>

      <DividendSection v-if="act.dividend" :act="act" />
      <MeetingSection v-if="act.meeting" :meeting="act.meeting" />
      <ProofSection v-if="!isDraft" :act="act" />
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.stands__says { margin: 0 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); }
.stands__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.stands__go { font-weight: var(--weight-name); color: inherit; }
.card__title { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.card__list { margin: 0; padding-inline-start: var(--space-5); font-size: var(--type-2); line-height: var(--leading-read); }
.card__line { margin: var(--space-2) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.beside { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--frame-gap); }
.near, .papers { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.near__label { display: block; font-size: var(--type-1); color: var(--text-3); }
</style>

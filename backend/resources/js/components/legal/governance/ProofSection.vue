<script setup>
/*
 * What an authority did about a decision, each time somebody entered it, and what is still waiting
 * for a second person. This, and not the decision, is what has effect in law.
 */
import { computed } from 'vue';
import ApprovalsLink from '../ApprovalsLink.vue';
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { isReplaced } from '../../../lib/decisionForms.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { paperName } from '../../../lib/entityWords.js';
import { useDecisionActs } from '../../../composables/useDecisionActs.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ act: { type: Object, required: true } });

const { t, locale } = useI18n();
const { may, dialog, words } = useEntityRecord();
const { askToAttest, askToWithdrawProof, carryOut } = useDecisionActs();

const TONES = { registered: 'positive', refused: 'danger', filed: 'info' };
const date = (value) => (value ? formatDate(value, locale.value) : null);
const numberOf = (id) => props.act.registrations.find((proof) => proof.id === id)?.authority_reference;
const said = (it) => [
    { key: 'party', label: t('legal.decision.proof.party'), value: it.external_party },
    { key: 'filed', label: t('legal.decision.proof.filed'), value: date(it.filed_on) },
    { key: 'registered', label: t('legal.decision.proof.registered'), value: date(it.registered_on) },
    { key: 'reference', label: t('legal.decision.proof.reference'), value: it.authority_reference },
    { key: 'instrument', label: t('legal.decision.proof.instrument'), value: it.instrument_kind ? t(`legal.decision.instrument.${it.instrument_kind}`) : null },
    { key: 'replaces', label: t('legal.decision.proof.replaces'), value: numberOf(it.supersedes_registration_id) },
    { key: 'requirement', label: t('legal.decision.proof.requirement'), value: it.requirement ? t(`legal.governance.requirement.${it.requirement}`) : null, note: it.requirement_basis, sentence: true },
];

/** Why an answer no longer speaks for the authority, or nothing for one that does. */
const over = (proof) => (proof.withdrawn_at !== null ? t('legal.decision.proof.taken') : isReplaced(proof, props.act.registrations) ? t('legal.governance.state.superseded') : null);

const rows = computed(() => props.act.registrations.map((proof) => ({
    key: proof.id,
    // Any answer can be taken back, so one that is only filed is not over because it proves nothing yet.
    isOver: proof.withdrawn_at !== null,
    // The authority is named in the sentence where it registered the decision, which is what a reader looks for.
    name: proof.outcome === 'registered' ? t('legal.governance.registeredWithAuthority', { party: nameIn(proof.external_party) }) : t(`legal.decision.outcome.${proof.outcome}`),
    about: [proof.outcome === 'registered' ? null : proof.external_party, date(proof.registered_on ?? proof.filed_on)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
    state: over(proof),
    tone: over(proof) === null ? TONES[proof.outcome] ?? 'neutral' : 'neutral',
    // The page says that its proof is below, so it is there without being asked for.
    proof, open: proof.standing && over(proof) === null,
    facts: [
        ...said(proof),
        { key: 'paper', label: t('legal.record.paper'), value: paperName(proof.evidence, words.value) },
        { key: 'why', label: t('legal.record.whyOver'), value: proof.withdrawal_reason },
    ],
})));
const requests = computed(() => props.act.requests.filter(({ does }) => does !== 'withdraw'));
const canAsk = computed(() => may.write && props.act.record_state === 'recorded');
/** Anybody who writes may ask for an answer to be entered. Taking one back, and carrying either out, is for whoever may say what an authority did. */
const canAttest = computed(() => may.write && may.attest);
const canTakeBack = ({ isOver, proof }) => canAttest.value && canAsk.value && !isOver && !requests.value.some(({ does, registration_id: of }) => does === 'withdraw_proof' && of === proof.id);
</script>

<template>
  <PageSection :title="t('legal.decision.proof.section')" :subtitle="t('legal.decision.proof.sectionBody')">
    <template v-if="canAsk" #actions>
      <UiButton size="sm" :loading="dialog.opening.value === 'attest'" @click="askToAttest(act)">{{ t('legal.decision.proof.add') }}</UiButton>
    </template>
    <OpeningRows v-if="rows.length > 0" v-slot="{ row }" :rows="rows">
      <FactList :facts="row.facts" />
      <UiButton v-if="canTakeBack(row)" size="sm" variant="ghost" class="proof__back" @click="askToWithdrawProof(act, row.proof)">{{ t('legal.decision.back.proof') }}</UiButton>
    </OpeningRows>
    <p v-else class="proof__none">{{ t('legal.governance.noAuthorityRecord') }}</p>

    <div v-for="request in requests" :key="request.approval_id" class="proof__asked">
      <p class="proof__what">{{ t(`legal.decision.request.${request.does}`) }}</p>
      <FactList v-if="request.says" :facts="[{ key: 'outcome', label: t('legal.decision.proof.outcome'), value: t(`legal.decision.outcome.${request.says.outcome}`) }, ...said(request.says)]" />
      <p v-if="request.reason"><bdi>{{ request.reason }}</bdi></p>
      <p>
        {{ isolateFigures(t(request.status === 'pending' ? 'legal.shared.waits' : 'legal.shared.approved', { n: request.approval_id })) }}
        <ApprovalsLink v-if="request.status === 'pending'" class="proof__go" />
      </p>
      <UiButton v-if="canAttest && request.status === 'approved'" size="sm" variant="primary" @click="carryOut(act, request)">{{ t(`legal.decision.request.${request.does}`) }}</UiButton>
    </div>
  </PageSection>
</template>

<style scoped>
.proof__back { margin-block-start: var(--space-2); }
.proof__none, .proof__asked { margin: 0; padding: var(--space-3) var(--space-4); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.proof__asked { margin-block-start: var(--space-3); border-style: solid; border-color: var(--border); }
.proof__asked p { margin: var(--space-2) 0; }
.proof__what { font-weight: 500; color: var(--text); }
.proof__go { font-weight: 500; color: var(--brand-ink); }
</style>

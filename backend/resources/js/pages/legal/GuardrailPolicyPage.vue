<script setup>
/*
 * One policy: what it does, whether it is in force, and the way there.
 *
 * Nothing changes by being written. It is written, somebody agrees to exactly those words, and
 * then somebody puts it in force: three acts, and the page shows which one is next and who may do
 * it. What is in force stays in force until the last of them.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OutcomeChip from '../../components/legal/guardrails/OutcomeChip.vue';
import PageSection from '../../components/PageSection.vue';
import PolicyWords from '../../components/legal/guardrails/PolicyWords.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TryPolicy from '../../components/legal/guardrails/TryPolicy.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { formatDateTime } from '../../lib/format.js';
import { guardrails as api, legal } from '../../api/endpoints.js';
import { inLocale } from '../../lib/bilingual.js';
import { isAReason } from '../../lib/guardrails.js';
import { isolateFigures } from '../../components/figureText.js';
import { policyIsAbout } from '../../components/legal/guardrails/policyIsAbout.js';
import { useAct } from '../../composables/useAct.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useGuardrailWords } from '../../composables/useGuardrailWords.js';
import { useI18n } from '../../i18n/index.js';
import { useRoute } from 'vue-router';
import { useUiStore } from '../../stores/ui.js';

const route = useRoute();
const { t, locale } = useI18n();
const vocabulary = useGuardrailWords();
const { pick, sentence, withWords } = vocabulary;
const ui = useUiStore();

/** Kept while the page is being left: the address changes before the page is gone. */
const id = computed((before) => route.params.policy ?? before);

/** The policy, and with it the request somebody has to answer, which says who may answer it. */
const resource = useCompanyResource(async (signal) => {
    const answer = await withWords(api.policy(id.value, signal));
    const waits = answer.data.proposed?.approval?.status === 'pending' ? answer.data.proposed.approval.id : null;

    return { ...answer, request: waits === null ? null : (await legal.approval(waits, signal)).data };
}, () => id.value);

const policy = computed(() => resource.data.value?.data ?? null);
const may = computed(() => resource.data.value?.meta ?? {});
const request = computed(() => resource.data.value?.request ?? null);
const now = computed(() => policy.value?.in_force ?? null);
const proposed = computed(() => policy.value?.proposed ?? null);
const latest = computed(() => proposed.value ?? now.value ?? policy.value?.versions[0] ?? null);

const at = (moment) => formatDateTime(moment, locale.value);
const title = computed(() => inLocale(now.value ?? latest.value, 'title', locale.value) ?? t('legal.guardrail.policy'));

const about = computed(() => policyIsAbout(policy.value.about, { t, ...vocabulary, locale }));

/* ── The three acts ────────────────────────────────────────────────────────────────────── */

const steps = computed(() => {
    const version = latest.value;
    const approval = version.approval;
    const agreed = approval?.status === 'approved';
    const inForce = version.state === 'live';

    return [
        { key: 'written', done: true, by: version.proposed_by, at: version.proposed_at },
        { key: 'agreed', done: agreed || inForce, by: approval?.decided_by, at: approval?.decided_at, refused: approval?.status === 'rejected' },
        { key: 'inForce', done: inForce, by: version.put_in_force_by, at: version.in_force_from },
    ];
});

/** Where a proposal stands, and what has to happen before anything changes. */
const stands = computed(() => {
    if (policy.value.state === 'ended' || proposed.value === null) return null;
    const { status, needs } = proposed.value.approval ?? {};
    if (status === 'pending') return sentence(needs.qualification ? 'enforcement_waits' : 'policy_waits');

    return t(status === 'approved' ? 'legal.guardrail.agreedAndWaits' : 'legal.guardrail.notAgreedTo');
});

/** Who still has to act, said to somebody who cannot. */
const waitsFor = computed(() => {
    if (request.value === null || request.value.may_decide) return null;
    if (request.value.is_mine && request.value.needs_a_second_person) return t('legal.guardrail.waitsForAnother');

    return t('legal.guardrail.waitsForSomebody');
});

const { busy, refusals, run, forget } = useAct();
/** One of the acts below, and the version it is done to where it is one of several. */
const doing = ref(null);
const said = ref('');
const qualification = ref('');

function begin(act, version = null) {
    forget();
    said.value = '';
    qualification.value = '';
    doing.value = { act, version };
}

const seen = () => ({ seen_digest: request.value.payload_digest, note: said.value || undefined });
const SENDS = {
    agree: () => legal.approveRequest(request.value.id, { ...seen(), qualification: qualification.value || undefined }),
    refuse: () => legal.rejectRequest(request.value.id, seen()),
    withdraw: () => legal.withdrawRequest(request.value.id, { note: said.value || undefined }),
    activate: () => api.putInForce(proposed.value.id),
    finish: () => api.putInForce(proposed.value.id),
    goBack: ({ version }) => api.goBack(policy.value.id, { version_number: version.version_number, note: said.value || undefined }),
    end: () => api.end(policy.value.id, { reason: said.value }),
};

/** What an agreed proposal does when it takes effect: apply, or stop applying. */
const putting = computed(() => (proposed.value?.ends_policy ? 'finish' : 'activate'));
const saysNothing = computed(() => ['activate', 'finish'].includes(doing.value?.act));

const needsWords = computed(() => (doing.value?.act === 'end' && !isAReason(said.value))
    || (doing.value?.act === 'agree' && request.value?.needs_a_stated_qualification && qualification.value.trim() === ''));

async function send() {
    const { act } = doing.value;
    if (!await run(() => SENDS[act](doing.value))) return;

    doing.value = null;
    ui.toast(t(`legal.guardrail.acts.${act}.done`), 'success');
    resource.load();
}

/* ── Trying it, and what it said before ────────────────────────────────────────────────── */

const versionColumns = computed(() => [
    { key: 'title', label: t('legal.guardrail.version'), primary: true, prose: true },
    { key: 'does', label: t('legal.guardrail.does') },
    { key: 'when', label: t('legal.guardrail.wasInForce'), prose: true },
    ...(policy.value.versions.some(mayGoBackTo) ? [{ key: 'back', label: t('legal.guardrail.goBackColumn'), nowrap: true }] : []),
]);

function inForceWhile(version) {
    if (!version.in_force_from) return t('legal.guardrail.neverInForce');

    return version.in_force_until
        ? t('legal.guardrail.between', { from: at(version.in_force_from), until: at(version.in_force_until) })
        : t('legal.guardrail.from', { on: at(version.in_force_from) });
}

const mayGoBackTo = (version) => may.value.may_write && proposed.value === null && now.value !== null && version.id !== now.value.id && version.in_force_from !== null && !version.ends_policy;
</script>

<template>
  <LegalPage :title="title">
    <StateBlock v-if="resource.error.value?.status === 404" state="empty" :title="t('legal.guardrail.notHere')" :body="t('legal.guardrail.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="resource" :rows="6">
      <AlertBanner v-if="policy.cannot_run_because" tone="warning" :title="t('legal.guardrail.cannotRun')" :body="pick(policy.cannot_run_because)" />

      <section class="top">
        <div class="top__says">
          <p class="top__chips">
            <OutcomeChip kind="policy_state" :code="policy.state" />
            <OutcomeChip kind="posture" :code="(now ?? latest).posture" />
          </p>
          <FactList :facts="about" />
        </div>
        <ol class="steps">
          <li v-for="step in steps" :key="step.key" :class="{ 'steps__one--done': step.done, 'steps__one--refused': step.refused }">
            <p class="steps__name">{{ t(`legal.guardrail.steps.${step.key}.${step.refused ? 'refused' : step.done ? 'done' : 'waits'}`) }}</p>
            <p v-if="step.by && (step.done || step.refused)"><bdi>{{ step.by.name }}</bdi></p>
            <p v-if="step.at && (step.done || step.refused)">{{ isolateFigures(at(step.at)) }}</p>
          </li>
        </ol>
      </section>

      <section v-if="stands" class="next">
        <p>{{ stands }}</p>
        <p v-if="waitsFor">{{ waitsFor }}</p>
        <div class="next__acts">
          <template v-if="request">
            <UiButton v-if="request.may_decide" variant="primary" @click="begin('agree')">{{ t('legal.guardrail.acts.agree.act') }}</UiButton>
            <UiButton v-if="request.may_decide" variant="secondary" @click="begin('refuse')">{{ t('legal.guardrail.acts.refuse.act') }}</UiButton>
            <UiButton v-if="request.is_mine" variant="secondary" @click="begin('withdraw')">{{ t('legal.guardrail.acts.withdraw.act') }}</UiButton>
          </template>
          <UiButton v-else-if="proposed.approval?.status === 'approved' && may.may_write" variant="primary" @click="begin(putting)">{{ t(`legal.guardrail.acts.${putting}.act`) }}</UiButton>
        </div>
      </section>

      <PageSection :title="t('legal.guardrail.whatItSays')">
        <template v-if="may.may_write && policy.state !== 'ended'" #actions>
          <router-link :to="{ name: 'legal.guardrail-policy-write', params: { policy: policy.id } }" class="link">{{ t('legal.guardrail.change') }}</router-link>
        </template>
        <div class="box"><PolicyWords :now="now ?? (proposed ? null : latest)" :proposed="proposed" /></div>
      </PageSection>

      <PageSection v-if="!latest.ends_policy && !policy.cannot_run_because" :title="t('legal.guardrail.tryTitle')" :subtitle="t(latest.state === 'live' ? 'legal.guardrail.tryNow' : 'legal.guardrail.tryProposed')">
        <TryPolicy :ask="(days, signal) => api.tryVersion(latest.id, days, signal)" :about="String(latest.id)" :in-force="latest.state === 'live'" />
      </PageSection>

      <PageSection v-if="policy.versions.length > 1" :title="t('legal.guardrail.versions')" framed>
        <DataTable :columns="versionColumns" :rows="policy.versions">
          <template #cell-title="{ row }">
            <span class="name"><bdi>{{ inLocale(row, 'title', locale) }}</bdi></span>
            <span class="under">{{ isolateFigures(t('legal.guardrail.versionNumber', { n: row.version_number })) }}<template v-if="row.restores_version">{{ ' ' }}{{ isolateFigures(t('legal.guardrail.restores', { n: row.restores_version })) }}</template></span>
          </template>
          <template #cell-does="{ row }"><span v-if="row.ends_policy">{{ t('legal.guardrail.stopsApplying') }}</span><OutcomeChip v-else kind="posture" :code="row.posture" /></template>
          <template #cell-when="{ row }">{{ isolateFigures(inForceWhile(row)) }}</template>
          <template #cell-back="{ row }"><UiButton v-if="mayGoBackTo(row)" size="sm" variant="secondary" @click="begin('goBack', row)">{{ t('legal.guardrail.acts.goBack.act') }}</UiButton></template>
        </DataTable>
      </PageSection>

      <div v-if="may.may_write && now && !proposed && policy.state === 'in_force'" class="over">
        <UiButton size="sm" variant="ghost" @click="begin('end')">{{ t('legal.guardrail.acts.end.act') }}</UiButton>
      </div>
    </ResourceState>

    <ActDialog
      :open="doing !== null"
      :title="doing ? t(`legal.guardrail.acts.${doing.act}.act`) : ''"
      :body="doing ? t(`legal.guardrail.acts.${doing.act}.does`, { n: doing.version?.version_number ?? '' }) : null"
      :action="doing ? t(`legal.guardrail.acts.${doing.act}.act`) : ''"
      :danger="['refuse', 'end', 'finish'].includes(doing?.act)"
      :disabled="needsWords"
      :busy="busy"
      :refusals="refusals"
      @close="doing = null"
      @done="send"
    >
      <UiField v-if="doing?.act === 'agree' && request?.needs_a_stated_qualification" :label="t('legal.approval.qualification')" for-id="policy-qualification" required>
        <UiInput id="policy-qualification" v-model="qualification" dir="auto" />
      </UiField>
      <UiField v-if="doing && !saysNothing" :label="t(doing.act === 'end' ? 'legal.guardrail.why' : 'legal.guardrail.note')" for-id="policy-said" :required="doing.act === 'end'" :hint="doing.act === 'end' ? t('legal.guardrail.whyHint') : null">
        <UiTextArea id="policy-said" v-model="said" />
      </UiField>
    </ActDialog>
  </LegalPage>
</template>

<style scoped>
.link { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.top {
    display: grid;
    gap: var(--space-4);
    padding: var(--space-4) var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.top__says { min-width: 0; }
.top__chips { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0 0 var(--space-2); }
.steps { display: grid; align-content: start; gap: 0; margin: 0; padding: 0; list-style: none; }
.steps li { position: relative; padding-block-end: var(--space-4); padding-inline-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.steps li:last-child { padding-block-end: 0; }
.steps p { margin: 0; overflow-wrap: anywhere; }
/* A ring until the step is taken and a full dot after it, joined to the next by a line. */
.steps li::before {
    content: '';
    position: absolute;
    inset-block-start: 5px;
    inset-inline-start: 2px;
    width: 12px;
    height: 12px;
    border: 2px solid var(--border-control);
    border-radius: var(--corner-pill);
    background: var(--surface);
}
.steps li:not(:last-child)::after {
    content: '';
    position: absolute;
    inset-block: 19px 0;
    inset-inline-start: 7px;
    width: 2px;
    background: var(--border);
}
.steps .steps__one--done::before { background: var(--positive); border-color: var(--positive); }
.steps .steps__one--refused::before { background: var(--danger); border-color: var(--danger); }
.steps__name { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.next { display: grid; gap: var(--space-2); padding: var(--space-4) var(--space-4); background: var(--info-tint); border: 1px solid color-mix(in srgb, var(--info) 24%, transparent); border-radius: var(--radius-lg); }
.next p { margin: 0; max-width: 52rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.next__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.next__acts:empty { display: none; }
.box { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
.name { font-weight: 500; color: var(--text); }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.over { display: flex; justify-content: flex-end; }
@media (min-width: 900px) {
    .top { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: var(--space-5); }
}
</style>

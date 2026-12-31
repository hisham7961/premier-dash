<script setup>
/*
 * One policy. What it does at the gate leads, drawn whole where it is in force and hatched where it is not.
 * The way into force stands beside it with what the policy is about, and its next step on the signal where this reader may take it.
 *
 * Nothing changes by being written. It is written, somebody agrees to exactly those words, and
 * then somebody puts it in force: three acts, and the page shows which one is next and who may do
 * it. What is in force stays in force until the last of them.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import GateLine from '../../components/marks/GateLine.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OutcomeChip from '../../components/legal/guardrails/OutcomeChip.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PolicyWords from '../../components/legal/guardrails/PolicyWords.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Stations from '../../components/marks/Stations.vue';
import Tile from '../../components/layout/Tile.vue';
import TryPolicy from '../../components/legal/guardrails/TryPolicy.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { formatDateTime } from '../../lib/format.js';
import { guardrails as api, legal } from '../../api/endpoints.js';
import { inLocale } from '../../lib/bilingual.js';
import { EFFECT_OF, isAReason } from '../../lib/guardrails.js';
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
const { pick, sentence, withWords, word } = vocabulary;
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

const about = computed(() => policyIsAbout(policy.value.about, { t, ...vocabulary, locale }).filter(({ value }) => value));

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

const way = computed(() => steps.value.map((step, n, all) => ({
    key: step.key,
    name: t(`legal.guardrail.steps.${step.key}.${step.refused ? 'refused' : step.done ? 'done' : 'waits'}`),
    when: step.at && (step.done || step.refused) ? at(step.at) : null,
    note: step.done || step.refused ? step.by?.name : null,
    state: step.done ? 'done' : step.refused ? 'late' : all[n - 1]?.done ? 'now' : 'ahead',
})));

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

/** This reader can take the next step here and now. */
const mayPutInForce = computed(() => request.value === null && proposed.value?.approval?.status === 'approved' && may.value.may_write);
const signals = computed(() => stands.value !== null && (request.value?.may_decide || mayPutInForce.value));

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
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" @retry="again" /></template>
      <AlertBanner v-if="policy.cannot_run_because" tone="warning" :title="t('legal.guardrail.cannotRun')" :body="pick(policy.cannot_run_because)" />

      <Gripping form="step">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('policy_state', policy.state)" :wide="12" :grips="grips">
            <p class="does">{{ word('posture', (now ?? latest).posture) }}</p>
            <p class="quiet">{{ t(`legal.guardrail.doesWhat.${(now ?? latest).posture}`) }}</p>
            <GateLine :effect="EFFECT_OF[(now ?? latest).posture]" big :solid="policy.state === 'in_force'" />
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="stands" :rank="signals ? 'signal' : null" :title="t('legal.guardrail.proposedWords')" :grips="grips">
            <p class="stands">{{ stands }}</p>
            <p v-if="waitsFor" class="quiet">{{ waitsFor }}</p>
            <div v-if="request || mayPutInForce" class="acts">
              <template v-if="request">
                <UiButton v-if="request.may_decide" variant="primary" @click="begin('agree')">{{ t('legal.guardrail.acts.agree.act') }}</UiButton>
                <UiButton v-if="request.may_decide" variant="ghost" @click="begin('refuse')">{{ t('legal.guardrail.acts.refuse.act') }}</UiButton>
                <UiButton v-if="request.is_mine" :variant="request.may_decide ? 'ghost' : 'secondary'" @click="begin('withdraw')">{{ t('legal.guardrail.acts.withdraw.act') }}</UiButton>
              </template>
              <UiButton v-else variant="primary" @click="begin(putting)">{{ t(`legal.guardrail.acts.${putting}.act`) }}</UiButton>
            </div>
          </Tile>
          <Tile v-else :title="t('legal.guardrail.state')" :grips="grips"><Stations :items="way" :label="t('legal.guardrail.state')" /></Tile>
        </template>
        <Tile v-if="stands" :title="t('legal.guardrail.state')"><Stations :items="way" :label="t('legal.guardrail.state')" /></Tile>
        <Tile hue="sky" :title="t('legal.guardrail.about')">
          <dl class="facts"><div v-for="fact in about" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div></dl>
        </Tile>
      </Gripping>

      <Sheet>
        <SheetPart :title="t('legal.guardrail.whatItSays')">
          <template v-if="may.may_write && policy.state !== 'ended'" #acts>
            <UiButton variant="secondary" :to="{ name: 'legal.guardrail-policy-write', params: { policy: policy.id } }">{{ t('legal.guardrail.change') }}</UiButton>
          </template>
          <PolicyWords :now="now ?? (proposed ? null : latest)" :proposed="proposed" />
        </SheetPart>

        <SheetPart v-if="!latest.ends_policy && !policy.cannot_run_because" :title="t('legal.guardrail.tryTitle')" :note="t(latest.state === 'live' ? 'legal.guardrail.tryNow' : 'legal.guardrail.tryProposed')">
        <TryPolicy :ask="(days, signal) => api.tryVersion(latest.id, days, signal)" :about="String(latest.id)" :in-force="latest.state === 'live'" />
        </SheetPart>

        <SheetPart v-if="policy.versions.length > 1" :title="t('legal.guardrail.versions')" flush>
        <DataTable :columns="versionColumns" :rows="policy.versions">
          <template #cell-title="{ row }">
            <span class="name"><bdi>{{ inLocale(row, 'title', locale) }}</bdi></span>
            <span class="under">{{ isolateFigures(t('legal.guardrail.versionNumber', { n: row.version_number })) }}<template v-if="row.restores_version">{{ ' ' }}{{ isolateFigures(t('legal.guardrail.restores', { n: row.restores_version })) }}</template></span>
          </template>
          <template #cell-does="{ row }"><span v-if="row.ends_policy">{{ t('legal.guardrail.stopsApplying') }}</span><OutcomeChip v-else kind="posture" :code="row.posture" /></template>
          <template #cell-when="{ row }">{{ isolateFigures(inForceWhile(row)) }}</template>
          <template #cell-back="{ row }"><UiButton v-if="mayGoBackTo(row)" size="sm" variant="secondary" @click="begin('goBack', row)">{{ t('legal.guardrail.acts.goBack.act') }}</UiButton></template>
        </DataTable>
        </SheetPart>

      <div v-if="may.may_write && now && !proposed && policy.state === 'in_force'" class="over">
        <UiButton size="sm" variant="ghost" @click="begin('end')">{{ t('legal.guardrail.acts.end.act') }}</UiButton>
      </div>
      </Sheet>
    </ResourceState>

    <ActDialog
      :open="doing !== null"
      :title="doing ? t(`legal.guardrail.acts.${doing.act}.act`) : ''"
      :about="title"
      :body="doing ? t(`legal.guardrail.acts.${doing.act}.does`, { n: doing.version?.version_number ?? '' }) : null"
      :action="doing ? t(`legal.guardrail.acts.${doing.act}.act`) : ''"
      :danger="['refuse', 'end', 'finish'].includes(doing?.act)"
      :missing="needsWords"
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
.does { margin: 0; font-size: var(--type-6); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.quiet { margin: 0; max-width: 52ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.does + .quiet { font-size: var(--type-2); }
:deep(.tile__body > .gate) { flex: 1 1 auto; }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.stands { margin: 0; max-width: 34ch; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.name { font-weight: var(--weight-name); }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.over { display: flex; justify-content: flex-end; padding: var(--space-3) var(--space-5) var(--space-4); }
</style>

<script setup>
/*
 * One operation that met the guardrails: what became of it, why, and what people did about it since.
 *
 * The reason and the comparison are read from the decision as it was recorded. The policy may say
 * something else by now, and the person who was stopped was stopped by what it said then.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AnswerDialog from '../../components/legal/guardrails/AnswerDialog.vue';
import FactList from '../../components/legal/FactList.vue';
import HowReached from '../../components/legal/guardrails/HowReached.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OutcomeChip from '../../components/legal/guardrails/OutcomeChip.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import { answersTo, isAReason } from '../../lib/guardrails.js';
import { formatDateRange, formatDateTime, formatList } from '../../lib/format.js';
import { guardrails as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useGuardrailWords } from '../../composables/useGuardrailWords.js';
import { useI18n } from '../../i18n/index.js';
import { useRoute } from 'vue-router';
import { useUiStore } from '../../stores/ui.js';

const route = useRoute();
const { t, locale } = useI18n();
const { next, operation, pick, withWords, word } = useGuardrailWords();
const auth = useAuthStore();
const ui = useUiStore();

/** Kept while the page is being left: the address changes before the page is gone. */
const id = computed((before) => route.params.decision ?? before);
const resource = useCompanyResource((signal) => withWords(api.decision(id.value, signal)), () => id.value);
const decision = computed(() => resource.data.value?.data ?? null);

const nameOf = (thing) => inLocale(thing, 'name', locale.value);
const at = (moment) => formatDateTime(moment, locale.value);

const title = computed(() => {
    if (decision.value === null) return t('legal.guardrail.decision');

    return pick(decision.value.what) || operation(decision.value.operation);
});

const facts = computed(() => {
    const { summary = {}, ...one } = decision.value;

    return [
        { key: 'operation', label: t('legal.guardrail.operation'), value: operation(one.operation), sentence: true },
        { key: 'period', label: t('legal.guardrail.period'), value: summary.from && summary.to ? formatDateRange(summary.from, summary.to, locale.value) : null },
        { key: 'format', label: t('legal.guardrail.format'), value: summary.format ? String(summary.format).toUpperCase() : null },
        { key: 'who', label: t('legal.guardrail.who'), value: one.actor?.name ?? word('made_by', one.made_by) },
        { key: 'when', label: t('legal.guardrail.when'), value: at(one.decided_at) },
        { key: 'entity', label: t('legal.guardrail.entity'), value: nameOf(one.entity) },
        { key: 'companies', label: t('legal.guardrail.companies'), value: formatList(one.companies.map(nameOf), locale.value) },
    ];
});

/* ── What became of it ─────────────────────────────────────────────────────────────────── */

const answering = ref(null);
const mayAnswer = computed(() => decision.value !== null && answersTo(decision.value).length > 0);

/** Somebody still has to answer it: when more people are asked to, and who may ask them now. */
const waits = computed(() => decision.value?.effect === 'held' && decision.value.asked !== null && decision.value.releases.length === 0);
const isOwn = computed(() => waits.value && decision.value.may.own && !mayAnswer.value);
const mayAskMore = computed(() => waits.value && !decision.value.escalated && (auth.can('legal.manage_obligations') || auth.can('legal.approve_actions')));
const asking = useAct();

async function askMore() {
    if (!await asking.run(() => api.askMorePeople(id.value))) return ui.toast(asking.refusals.value[0], 'danger');
    ui.toast(t('legal.guardrail.asked'), 'success');
    resource.load();
}

function answered(how) {
    answering.value = null;
    ui.toast(t(`legal.guardrail.answers.${how}.done`), 'success');
    resource.load();
}

const standingOf = (release) => {
    if (release.revoked_at) return { tone: 'neutral', label: t('legal.guardrail.takenBack') };

    return release.standing ? { tone: 'positive', label: t('legal.guardrail.stillLasts') } : { tone: 'neutral', label: t('legal.guardrail.ranOut') };
};

const mayTakeBack = computed(() => auth.can('legal.approve_actions'));
const ending = ref(null);
const why = ref('');
const { busy, refusals, run, forget } = useAct();

function askToTakeBack(release) {
    forget();
    why.value = '';
    ending.value = release;
}

async function takeBack() {
    if (!await run(() => api.takeBack(ending.value.id, { reason: why.value }))) return;
    ending.value = null;
    ui.toast(t('legal.guardrail.takenBackDone'), 'success');
    resource.load();
}
</script>

<template>
  <LegalPage :title="title" :within="{ query: { entity: decision?.entity?.id } }">
    <template #actions>
      <UiButton v-if="mayAnswer" :variant="decision.asked ? 'primary' : 'secondary'" @click="answering = decision">{{ t('legal.guardrail.answer') }}</UiButton>
    </template>

    <StateBlock v-if="resource.error.value?.status === 404" state="empty" :title="t('legal.guardrail.notHere')" :body="t('legal.guardrail.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="resource" :rows="6">
      <section class="outcome">
        <OutcomeChip kind="effect" :code="decision.effect" />
        <p>{{ isolateFigures(pick({ en: decision.reason_en, ar: decision.reason_ar })) }}</p>
        <p v-if="word('what_to_do', decision.finding)" class="outcome__do">{{ word('what_to_do', decision.finding) }}</p>
      </section>

      <div class="two">
        <PageSection :title="t('legal.guardrail.whatWasDone')">
          <div class="box"><FactList :facts="facts" /></div>
        </PageSection>
        <PageSection :title="t('legal.guardrail.becameOf')">
          <div class="box">
            <p v-if="decision.approvals.length === 0 && decision.releases.length === 0" class="none">{{ t('legal.guardrail.nothingSince') }}</p>
            <ul v-else class="events">
              <li v-for="asked in decision.approvals" :key="`approval-${asked.id}`">
                <p class="events__what">{{ t('legal.guardrail.releaseOnce') }}<StatusChip :tone="{ pending: 'info', approved: 'positive', rejected: 'danger' }[asked.status] ?? 'neutral'" :label="t(`legal.approval.state.${asked.status}`)" /></p>
                <p v-if="asked.decided_by"><bdi>{{ asked.decided_by.name }}</bdi></p>
                <p>{{ isolateFigures(at(asked.decided_at ?? asked.asked_at)) }}</p>
              </li>
              <li v-for="release in decision.releases" :key="`release-${release.id}`">
                <p class="events__what">{{ word('release_kind', release.kind) }}<StatusChip v-bind="standingOf(release)" /></p>
                <p v-if="release.basis">{{ word('basis', release.basis) }}</p>
                <p class="events__said"><bdi>{{ release.reason }}</bdi></p>
                <p>{{ isolateFigures(t(release.granted_to ? 'legal.guardrail.givenTo' : 'legal.guardrail.givenToAll', { by: asWritten(release.granted_by?.name), to: asWritten(release.granted_to?.name), at: at(release.granted_at), until: at(release.expires_at) })) }}</p>
                <p v-if="release.revoked_at">{{ isolateFigures(t('legal.guardrail.takenBackBy', { by: asWritten(release.revoked_by?.name), at: at(release.revoked_at) })) }} <bdi>{{ release.revoked_reason }}</bdi></p>
                <UiButton v-if="release.standing && mayTakeBack" size="sm" variant="secondary" @click="askToTakeBack(release)">{{ t('legal.guardrail.takeBack') }}</UiButton>
              </li>
            </ul>
            <WorkOn v-if="decision.work.length > 0" class="asked" :work="decision.work" @changed="resource.load()" />
            <div v-if="waits && (isOwn || mayAskMore || next(decision))" class="next">
              <p v-if="isOwn">{{ t('legal.guardrail.yourOwn') }}</p>
              <p v-if="next(decision)">{{ isolateFigures(next(decision)) }}</p>
              <UiButton v-if="mayAskMore" size="sm" variant="secondary" :loading="asking.busy.value" @click="askMore">{{ t('legal.guardrail.askMore') }}</UiButton>
            </div>
          </div>
        </PageSection>
      </div>

      <PageSection :title="t('legal.guardrail.how')">
        <div class="box"><HowReached :answer="decision.trace" :entity="decision.entity" :companies="decision.companies" /></div>
      </PageSection>
    </ResourceState>

    <AnswerDialog :decision="answering" @close="answering = null" @answered="answered" />
    <ActDialog
      :open="ending !== null"
      :title="t('legal.guardrail.takeBack')"
      :body="t('legal.guardrail.takeBackBody')"
      :action="t('legal.guardrail.takeBack')"
      danger
      :disabled="!isAReason(why)"
      :busy="busy"
      :refusals="refusals"
      @close="ending = null"
      @done="takeBack"
    >
      <UiField :label="t('legal.guardrail.why')" for-id="release-why" required :hint="t('legal.guardrail.whyHint')"><UiTextArea id="release-why" v-model="why" /></UiField>
    </ActDialog>
  </LegalPage>
</template>

<style scoped>
.outcome {
    display: grid;
    justify-items: start;
    gap: var(--space-2);
    padding: var(--space-4) var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.outcome p { margin: 0; max-width: 52rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.outcome .outcome__do { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.two { display: grid; gap: var(--space-4); }
.box { padding: var(--space-2) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.box:has(> .how) { padding-block: var(--space-4); }
.none { margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.events { margin: 0; padding: 0; list-style: none; }
.events li { display: grid; justify-items: start; gap: var(--space-1); padding-block: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.events li + li { border-block-start: 1px solid var(--border); }
.events p { margin: 0; overflow-wrap: anywhere; }
.events__what { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.events__said { color: var(--text); }
.next { display: grid; justify-items: start; gap: var(--space-2); padding-block: var(--space-3); border-block-start: 1px solid var(--border); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.next p { margin: 0; }
.asked { border-block-start: 1px solid var(--border); }
@media (min-width: 960px) {
    .two { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
}
</style>

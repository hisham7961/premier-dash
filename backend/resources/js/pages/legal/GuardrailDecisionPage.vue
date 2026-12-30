<script setup>
/*
 * One operation that met the guardrails. The gate leads: how far it came, and why in a sentence. Beside it, on the signal, stands
 * the answer it waits for where this reader may give one; then what people did since, and what was tried.
 *
 * The reason and the comparison are read from the decision as it was recorded. The policy may say
 * something else by now, and the person who was stopped was stopped by what it said then.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AnswerDialog from '../../components/legal/guardrails/AnswerDialog.vue';
import GateLine from '../../components/marks/GateLine.vue';
import Gripping from '../../components/layout/Gripping.vue';
import HowReached from '../../components/legal/guardrails/HowReached.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import SinceThen from '../../components/legal/guardrails/SinceThen.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { answersTo, isAReason } from '../../lib/guardrails.js';
import { formatDateRange, formatDateTime, formatList } from '../../lib/format.js';
import { guardrails as api } from '../../api/endpoints.js';
import { inLocale } from '../../lib/bilingual.js';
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
    ].filter(({ value }) => value);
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

/** Somebody let it through since, and that still holds: what stopped it stops it no longer. */
const passes = computed(() => decision.value.releases.some(({ standing }) => standing) || decision.value.approvals.some(({ status }) => status === 'approved'));
const signals = computed(() => mayAnswer.value && Boolean(decision.value.asked));

/** What is said to whoever cannot answer it; on the signal it stands with the answer. */
const saysOf = computed(() => (waits.value && !signals.value ? [isOwn.value && t('legal.guardrail.yourOwn'), next(decision.value)].filter(Boolean) : []));

/** People did something about it since, or somebody still has to: nothing at all is one line under the reason. */
const isMore = computed(() => [decision.value.approvals, decision.value.releases, decision.value.work, saysOf.value].some((one) => one?.length > 0) || (mayAskMore.value && !signals.value));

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
    <template v-if="mayAnswer && !signals" #actions>
      <UiButton variant="secondary" @click="answering = decision">{{ t('legal.guardrail.answer') }}</UiButton>
    </template>

    <StateBlock v-if="resource.error.value?.status === 404" state="empty" :title="t('legal.guardrail.notHere')" :body="t('legal.guardrail.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="resource" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" @retry="again" /></template>
      <Gripping form="step">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('effect', decision.effect)" :wide="12" :grips="grips">
            <p class="reason">{{ isolateFigures(pick({ en: decision.reason_en, ar: decision.reason_ar })) }}</p>
            <GateLine :effect="decision.effect" big><i v-if="decision.effect === 'held' && !passes" class="stands" aria-hidden="true" /></GateLine>
            <p v-if="word('what_to_do', decision.finding)" class="do">{{ word('what_to_do', decision.finding) }}</p>
            <p v-if="!isMore" class="do">{{ t('legal.guardrail.nothingSince') }}</p>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="signals" rank="signal" :title="t('legal.guardrail.answerTitle')" :grips="grips">
            <p class="who"><bdi>{{ decision.actor?.name ?? word('made_by', decision.made_by) }}</bdi></p>
            <p class="do">{{ isolateFigures(t('legal.guardrail.since', { at: at(decision.decided_at) })) }}</p>
            <p v-if="next(decision)" class="do">{{ isolateFigures(next(decision)) }}</p>
            <div class="acts">
              <UiButton variant="primary" @click="answering = decision">{{ t('legal.guardrail.answer') }}</UiButton>
              <UiButton v-if="mayAskMore" variant="ghost" :loading="asking.busy.value" @click="askMore">{{ t('legal.guardrail.askMore') }}</UiButton>
            </div>
          </Tile>
          <SinceThen v-else-if="isMore" :grips="grips" :decision="decision" :notes="saysOf" :may-ask="mayAskMore && !signals" :asking="asking.busy.value" :may-take-back="mayTakeBack" @ask="askMore" @takeBack="askToTakeBack" @changed="resource.load()" />
          <Tile v-else hue="sky" :title="t('legal.guardrail.whatWasDone')" :grips="grips">
            <dl class="facts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div></dl>
          </Tile>
        </template>
        <template v-if="signals || isMore" #default>
          <div class="since">
            <Tile hue="sky" :title="t('legal.guardrail.whatWasDone')">
              <dl class="facts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div></dl>
            </Tile>
            <SinceThen v-if="signals && isMore" :decision="decision" :notes="saysOf" :may-ask="mayAskMore && !signals" :asking="asking.busy.value" :may-take-back="mayTakeBack" @ask="askMore" @takeBack="askToTakeBack" @changed="resource.load()" />
          </div>
        </template>
      </Gripping>

      <Sheet><SheetPart :title="t('legal.guardrail.how')">
        <HowReached :answer="decision.trace" :entity="decision.entity" :companies="decision.companies" />
      </SheetPart></Sheet>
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
.reason { margin: 0; max-width: 40ch; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.do { margin: 0; max-width: 56ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
:deep(.tile__body > .gate) { flex: 1 1 auto; }
.who { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); overflow-wrap: anywhere; }
/* The one that waits, before the gate. */
.stands { box-sizing: border-box; inline-size: 44px; block-size: 44px; margin-inline: var(--space-1); border: 5px solid transparent; border-radius: 50%; background: var(--text) padding-box; }
/* What was tried and what came of it, each over the whole of their place, so that neither is a narrow pillar. */
.since { display: grid; grid-template-rows: auto minmax(0, 1fr); gap: var(--space-2); min-inline-size: 0; }
.since > :only-child { grid-row: 1 / -1; }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts dd { margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
</style>

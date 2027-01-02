<script setup>
/*
 * One request with everything a yes rests on: what exactly and which version, who asks and for whom, on what
 * evidence, what it costs, who may decide and why the reader may not, until when, and what happened with it.
 * An answer is given to what was read here: its fingerprint goes along, and what moved meanwhile is not answered.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CostOf from '../../../components/workforce/shared/CostOf.vue';
import DecidesPart from '../../../components/workforce/gov/DecidesPart.vue';
import EvidencePart from '../../../components/workforce/gov/EvidencePart.vue';
import FactList from '../../../components/legal/FactList.vue';
import LessonTold from '../../../components/workforce/academy/LessonTold.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RequestSummary from '../../../components/legal/RequestSummary.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import StepsTaken from '../../../components/workforce/gov/StepsTaken.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import VersionChanges from '../../../components/workforce/gov/VersionChanges.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { nameOf, sentenceOf, whoOf, whyNotOf } from '../../../lib/workforce/gov.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const id = Number(useRoute().params.approval);
const api = useWorkforceApi();
const word = (key, values) => t(`workforce.gov.approval.${key}`, values);
const when = (value) => (value ? formatDateTime(value, locale.value) : null);

const read = useWorkforceResource((ask) => ask(`/approvals/${id}`));
const request = computed(() => read.data.value?.data ?? null);
const title = computed(() => inLocale(request.value, 'title', locale.value) ?? nameOf(request.value.operation, locale.value));
const about = computed(() => request.value.about);
const isLesson = computed(() => request.value.answered_here && about.value?.kind === 'lesson');
const isFirst = computed(() => request.value.answered_here && about.value?.kind === 'version' && about.value.before === null);
const waits = computed(() => request.value.status === 'pending');
/** What stands where a button would. */
const against = computed(() => [whyNotOf(request.value, t, locale.value), ...request.value.in_the_way.map((one) => sentenceOf(one, locale.value))].filter(Boolean));

/** It waits for the word of this reader and nothing stands in its way: then it stands on the signal. */
const isMine = computed(() => waits.value && request.value.waits_for_you && request.value.answered_here && against.value.length === 0);

/** The print of what was read stands behind the request and is nothing to read. */
const isNumber = (version) => /^\d+$/.test(String(version ?? ''));
/** What is asked for says its own version, where it has one: once on a page is enough. */
const isTold = ({ asked }) => (asked ?? []).some(({ label }) => label.en === 'Version');

/** Three short pieces beside each other, unless a list of names makes the first of them tall. */
const isEven = computed(() => isFirst.value && (request.value.decides?.people?.length ?? 0) < 3);
const facts = computed(() => {
    const one = request.value;

    return [
        { key: 'kind', label: word('kind'), value: nameOf(one.operation, locale.value), sentence: true },
        { key: 'version', label: word('version'), value: isNumber(one.version) && !isTold(one) ? one.version : null },
        { key: 'asked', label: word('askedAt'), value: when(one.asked_at) },
        { key: 'until', label: word('until'), value: waits.value ? when(one.expires_at) ?? word('noEnd') : null, sentence: true },
        { key: 'decided', label: word('decidedBy'), value: one.decided_by && asWritten(one.decided_by.name), sentence: true, note: one.answer },
        { key: 'when', label: word('decidedAt'), value: when(one.decided_at) },
    ];
});

const dialog = useDialog(() => read.load());
const ACTS = [['approve', 'primary'], ['refuse', 'secondary'], ['withdraw', 'secondary']];
const acts = computed(() => ACTS.filter(([key]) => request.value.may.includes(key)));

function act(what) {
    const seen = request.value;
    const isWithdrawn = what === 'withdraw';
    dialog.ask({
        title: word(`${what}Title`), about: title.value, body: word(`${what}Body`), action: word(what), said: word(`${what}Done`), danger: what === 'refuse',
        fields: [{ key: 'note', type: 'long', label: word(isWithdrawn ? 'why' : 'note'), hint: word('noteHint'), required: what === 'refuse', wide: true }],
        send: async ({ note = null }) => {
            try {
                return await api.post(`/approvals/${id}/${what}`, isWithdrawn ? { why: note } : { digest: seen.digest, note });
            } catch (error) {
                // It moved, or somebody else was first: what stands now is read behind the dialog.
                if (error?.status === 409) read.load();
                throw error;
            }
        },
    });
}
</script>

<template>
  <WorkforcePage v-if="request" :title="title">
    <Gripping form="step" stacked>
      <template #lead="{ grips }">
        <Tile rank="lead" class="asked" :title="word(request.answered_here ? 'what' : 'elsewhere')" :grips="grips">
          <template v-if="!request.answered_here">
            <p class="quiet">{{ word(`elsewhereBody.${request.of}`) }}</p>
            <OpenableLink v-if="request.to" class="way" :to="request.to">{{ word(`elsewhereWay.${request.of}`) }}</OpenableLink>
          </template>
          <template v-else>
            <RequestSummary :lines="request.asked" />
            <p v-if="request.note" class="note"><bdi>{{ request.note }}</bdi></p>
          </template>
          <div class="asked__who"><span class="asked__of"><span class="for">{{ word('who') }}</span><WhoLine :who="whoOf(request.asked_by)" /></span><span v-if="about?.employee" class="asked__of"><span class="for">{{ word('about') }}</span><WhoLine :who="whoOf(about.employee)" /></span></div>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile class="says" v-bind="onSignal(isMine)" :title="nameOf(request.operation, locale)" :grips="grips">
          <div class="says__state"><StateMark of="approval" :state="request.status" /></div>
          <p v-if="isMine">{{ word('waitsForYou') }}</p>
          <ul v-else-if="against.length > 0"><li v-for="one in against" :key="one">{{ one }}</li></ul>
          <p v-if="waits && request.expires_at">{{ isolateFigures(t('workforce.parts.approval.until', { when: when(request.expires_at) })) }}</p>
          <!-- What a yes brings about is read at the button. -->
          <p v-if="request.may.includes('approve')">{{ word('approveBody') }}</p>
          <div v-if="acts.length > 0" class="says__acts"><UiButton v-for="[key, look] in acts" :key="key" :variant="look" @click="act(key)">{{ word(key) }}</UiButton></div>
        </Tile>
      </template>
      <!-- A first version changes nothing: that it is the first, and its cost, stand with what the request rests on. -->
      <EvidencePart v-if="request.answered_here" :request="request" :told="isLesson ? facts : null"><VersionChanges v-if="isFirst" :version="about" within /></EvidencePart>
    </Gripping>
    <template v-if="request.answered_here">
      <VersionChanges v-if="about?.kind === 'version' && !isFirst" :version="about" />
      <LessonTold v-if="isLesson" :lesson="about" within />
    </template>
    <div class="ask" :class="{ 'is-even': isEven }">
      <DecidesPart :request="request" />
      <WorkforceRegion v-if="!isLesson" :title="word('facts')"><FactList :facts="facts" /></WorkforceRegion>
      <StepsTaken :steps="request.steps" />
      <CostOf v-if="about?.kind === 'work'" what="order" :id="about.id" />
      <WorkforceRegion v-else-if="request.answered_here && about?.kind !== 'version'" :title="word('cost')"><p class="quiet">{{ word(request.operation.key === 'workforce.budget.raise' ? 'costIsAsked' : 'costNone') }}</p></WorkforceRegion>
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
  <WorkforcePage v-else :title="t('workforce.gov.pages.approval')"><RecordState :resource="read" :title="word('gone')" :body="word('goneBody')" /></WorkforcePage>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.note { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.for { margin: var(--space-3) 0 var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--text); }
.asked :deep(.tile__body) { gap: var(--space-5); }
.asked__of { display: inline-flex; align-items: center; gap: var(--space-3); min-width: 0; }
.asked__of .for { flex: none; margin: 0; }
.asked__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); margin-block-start: auto; }
.says :deep(.tile__body) { gap: var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.says p, .says ul { margin: 0; padding: 0; list-style: none; }
.says__state { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.says__state :deep(.chip) { padding: 0; min-height: 0; border: 0; background: none; color: inherit; font: inherit; }
.says__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.ask { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: var(--space-2); }
/* Who may decide is the longest of them: what it cost stands beside it, under the two short ones. */
@media (min-width: 1240px) { .ask { grid-template-columns: repeat(3, minmax(0, 1fr)); } .ask:not(.is-even) { grid-template-rows: auto 1fr; } .ask:not(.is-even) > :first-child { grid-row: 1 / 3; } .ask:not(.is-even) > :last-child, .ask:not(.is-even) > :nth-child(2):nth-last-child(2) { grid-column: 2 / -1; } }
</style>

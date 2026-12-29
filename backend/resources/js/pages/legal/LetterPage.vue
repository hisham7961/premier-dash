<script setup>
/*
 * One letter: the day it has to be answered by, what it asks for, what was done about it, and the
 * papers that show it. For a letter of ours: its words, what they rest on, and who approved them.
 *
 * The button at the top is the one thing to do next. Every act answers with the letter as it then
 * stands, and an act that opened another letter goes to that one.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AlertBanner from '../../components/AlertBanner.vue';
import ApprovalDialog from '../../components/legal/ApprovalDialog.vue';
import ActForm from '../../components/legal/ActForm.vue';
import Desk from '../../components/legal/Desk.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LetterAmounts from '../../components/legal/letters/LetterAmounts.vue';
import LetterApproval from '../../components/legal/letters/LetterApproval.vue';
import LetterChecklist from '../../components/legal/letters/LetterChecklist.vue';
import LetterDeadline from '../../components/legal/letters/LetterDeadline.vue';
import LetterDemand from '../../components/legal/letters/LetterDemand.vue';
import LetterDetails from '../../components/legal/letters/LetterDetails.vue';
import LetterExchange from '../../components/legal/letters/LetterExchange.vue';
import LetterPapers from '../../components/legal/letters/LetterPapers.vue';
import LetterReply from '../../components/legal/letters/LetterReply.vue';
import LetterStanding from '../../components/legal/letters/LetterStanding.vue';
import LetterTasks from '../../components/legal/letters/LetterTasks.vue';
import LetterTimeline from '../../components/legal/letters/LetterTimeline.vue';
import OfficerMark from '../../components/legal/officer/OfficerMark.vue';
import MoveDialog from '../../components/legal/letters/MoveDialog.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { eventsOf, nextStep, replyTo } from '../../lib/letterSteps.js';
import { FILE_NOTE, fileKey, nameOf, subjectOf } from '../../lib/legalWords.js';
import { legal as api } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFollowing, WHILE_A_FILE_WAITS } from '../../composables/useBooks.js';
import { useLegalVocabulary } from '../../stores/legalVocabulary.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const words = useLegalVocabulary();
words.ensure('letters');

const id = useRecordId('letter');
const record = useEntityResource((entity, signal) => api.letter(entity, id.value, signal), () => id.value);
const letter = computed(() => record.data.value?.data ?? null);
useFollowing(record, () => fileKey(letter.value?.paper?.document) === 'waiting', WHILE_A_FILE_WAITS);

const pageOf = (one) => ({ name: 'legal.letter', params: { letter: one.id }, query: { entity: letter.value.legal_entity_id } });
/** The letter as an act left it, the other letter the act opened, or this one read again. */
function changed(detail) {
    if (!detail) record.load();
    else if (detail.id === letter.value.id) record.data.value = { data: detail };
    else router.push(pageOf(detail));
}

const title = computed(() => {
    if (!letter.value) return t('legal.letter.title');

    return subjectOf(letter.value, locale.value) ?? t('legal.letter.subjectWithheld');
});
const subtitle = computed(() => (letter.value
    ? [words.label('letters', 'classification_labels', letter.value.classification), nameOf(letter.value.authority, locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ')
    : null));

const incoming = computed(() => letter.value.direction === 'incoming');
const mayFile = computed(() => auth.can('legal.manage_documents'));
const step = computed(() => nextStep(letter.value, { mayFile: mayFile.value }));
const events = computed(() => (mayFile.value && !letter.value.masked ? eventsOf(letter.value) : []));

/** A letter whose own paper could not be read, or tried to speak to the assistant. */
const paper = computed(() => letter.value.paper?.document ?? null);
const unread = computed(() => (paper.value && fileKey(paper.value) !== 'extracted' ? fileKey(paper.value) : null));
const unreadWhy = computed(() => ({ removed: 'removed', waiting: 'waiting' })[unread.value] ?? 'unread');
const commands = computed(() => unread.value !== 'removed' && (paper.value?.content_flags ?? []).length > 0);

/* ── The next step ────────────────────────────────────────────────────────────────────── */

const { busy, refusals, run } = useAct();
const here = () => [letter.value.legal_entity_id, letter.value.id];
const writing = ref(false);
const asking = ref(false);
const deciding = ref(null);
const moving = ref(null);

const LABELS = {
    open: 'legal.letter.reply.open',
    prepare: 'legal.letter.reply.prepare',
    write: 'legal.letter.write.title',
    writeOwn: 'legal.letter.write.titleOwn',
    ask: 'legal.letter.approval.ask',
    decide: 'legal.letter.approval.decide',
    send: 'legal.letter.send.record',
    revise: 'legal.letter.reply.revise',
};
/** What each does, said beside its button. */
const DOES = {
    open: 'legal.folder.doesOpen',
    prepare: 'legal.folder.doesPrepare',
    write: 'legal.folder.doesWrite',
    ask: 'legal.letter.approval.askBody',
    decide: 'legal.folder.doesDecide',
    send: 'legal.folder.doesSend',
    revise: 'legal.contractText.approval.askBody',
};
const steps = {
    open: () => router.push(pageOf(replyTo(letter.value))),
    prepare: () => run(async () => changed((await api.actOnLetter(...here(), 'reply', {})).data)),
    write: () => { writing.value = true; },
    ask: () => { asking.value = true; },
    decide: () => { deciding.value = letter.value.approval.id; },
    send: () => { moving.value = 'send'; },
    revise: () => { revising.value = true; },
};
const revising = ref(false);
/** An approved letter that still stands may be taken back to change its words. */
const mayRevise = computed(() => mayFile.value && letter.value.may_be_written !== false && !letter.value.masked && letter.value.state === 'approved' && step.value !== 'revise');
</script>

<template>
  <LegalPage :title="title" :subtitle="subtitle" whose>
    <template v-if="letter && !writing && events.length > 0" #actions>
      <UiButton variant="secondary" @click="moving = 'event'">{{ t(events.length === 1 ? `legal.letter.move.to.${events[0]}` : 'legal.letter.move.title') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.letter.notFoundTitle')" :body="t('legal.letter.notFoundBody')">
      <RefusalNote :reasons="refusals" />
      <AlertBanner v-if="unread" v-bind="FILE_NOTE[unread] ?? {}" :title="t(`legal.document.file.${unread}`)" :body="t(`legal.letter.${unreadWhy}`)" />
      <AlertBanner v-else-if="paper?.read_from_a_picture" :title="t('legal.document.file.recognised')" :body="t('legal.letter.recognised')" />
      <AlertBanner v-if="commands" :title="t('legal.document.file.instructions')" :body="t('legal.letter.commands')" />

      <Gripping form="step" :rows="[130, 130]">
        <template #lead="{ grips }">
          <LetterDeadline v-if="incoming" :letter="letter" :grips="grips" @changed="changed" />
          <LetterStanding v-else :letter="letter" :grips="grips" />
        </template>
        <template #beside="{ grips }">
          <Tile v-if="step && !writing" rank="signal" :title="t('legal.folder.nextStep')" :wide="12" :grips="grips">
            <p class="step">{{ t(DOES[step]) }}</p>
            <div class="step__acts">
              <UiButton variant="primary" :loading="busy" @click="steps[step]()">{{ t(LABELS[step === 'write' && letter.replies_to_id === null ? 'writeOwn' : step]) }}</UiButton>
              <UiButton v-if="mayRevise" variant="ghost" @click="revising = true">{{ t('legal.letter.reply.revise') }}</UiButton>
            </div>
          </Tile>
          <Tile v-else-if="writing || mayRevise" hue="graphite" :title="t('legal.folder.nextStep')" :wide="12" :grips="grips">
            <p class="step">{{ t(writing ? 'legal.letter.write.title' : 'legal.folder.nothingLeft') }}</p>
            <div v-if="mayRevise && !writing" class="step__acts"><UiButton variant="secondary" @click="revising = true">{{ t('legal.letter.reply.revise') }}</UiButton></div>
          </Tile>
          <!-- A letter nothing is left to do about says so by how it stands, and what it is stands beside that. -->
          <LetterDetails v-else :letter="letter" :grips="grips" @changed="changed" />
        </template>
        <LetterDetails v-if="(step && !writing) || writing || mayRevise" :letter="letter" @changed="changed" />
      </Gripping>
      <OfficerMark :trace="letter.from_the_officer" />

      <Desk>
        <template v-if="incoming">
          <LetterDemand :letter="letter" @changed="changed" />
          <LetterAmounts :letter="letter" @changed="changed" />
          <LetterChecklist :letter="letter" @changed="changed" />
        </template>
        <template v-else>
          <LetterReply :key="letter.id" v-model:writing="writing" :letter="letter" @changed="changed" />
          <LetterApproval :letter="letter" @read="deciding = letter.approval.id" />
        </template>
        <template #side>
          <LetterTasks :letter="letter" @changed="changed" />
          <LetterExchange :letter="letter" />
          <LetterPapers :letter="letter" />
          <LetterTimeline :letter="letter" />
        </template>
      </Desk>

      <MoveDialog :open="moving !== null" :sending="moving === 'send'" :letter="letter" @close="moving = null" @changed="changed" />
      <ActForm
        :open="asking"
        :title="t('legal.letter.approval.ask')"
        :action="t('legal.letter.approval.ask')"
        :body="t('legal.letter.approval.askBody')"
        size="sm"
        :fields="[{ key: 'note', type: 'long', label: t('legal.letter.approval.note') }]"
        :send="(body) => api.actOnLetter(...here(), 'approval-request', body)"
        @close="asking = false"
        @done="record.load()"
      />
      <ActForm
        :open="revising"
        :title="t('legal.letter.reply.revise')"
        :action="t('legal.letter.reply.revise')"
        :body="t('legal.letter.reply.reviseBody')"
        size="sm"
        :send="() => api.actOnLetter(...here(), 'revision', {})"
        @close="revising = false"
        @done="changed($event.data)"
      />
      <ApprovalDialog :approval="deciding" @close="deciding = null" @decided="record.load()" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.step { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.step__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
</style>

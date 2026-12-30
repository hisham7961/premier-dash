<script setup>
/*
 * One request for approval, read in full and decided.
 *
 * What it is about is said in words, and the request itself, letter by letter, is under its history
 * beside the fingerprint of it.
 *
 * A decision is recorded against the fingerprint of what was decided, and it holds for nothing
 * else. So the fingerprint sent back is the one this screen was drawn from, and what it stands for
 * is on the same screen. If it changed meanwhile the server refuses, which is the point.
 *
 * Who may decide is the server's answer for this reader and this request, not a reading of their
 * permissions. Where the act asks for a recent password, the sign-in prompt opens by itself.
 *
 * An approval that may still be taken back says so here as well, and asks why. What a press will ask or
 * undo stands beside the button.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import LetterRequest from './letters/LetterRequest.vue';
import RefusalNote from './RefusalNote.vue';
import RequestSummary from './RequestSummary.vue';
import ResourceState from '../ResourceState.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiModal from '../UiModal.vue';
import { formatDateTime } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { legal } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResource } from '../../composables/useResource.js';
import { inLanguage, named } from '../../lib/legalWords.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The number of the request to read, or null while the dialog is closed. */
    approval: { type: Number, default: null },
    /** Where it is read and decided. A change of tax settings is reached outside the center as well. */
    desk: { type: Object, default: () => legal },
});
const emit = defineEmits(['close', 'decided']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();

const detail = useResource((signal) => props.desk.approval(props.approval, signal));
const request = computed(() => detail.data.value?.data ?? null);
const note = ref('');
const qualification = ref('');
/** Which of the buttons was pressed, so that only that one shows it is working. */
const doing = ref(null);
/** Whether the reader is taking back what was approved, which asks for a reason first. */
const undoing = ref(false);

watch(() => props.approval, (id) => {
    detail.clear();
    note.value = '';
    qualification.value = '';
    undoing.value = false;
    forget();
    if (id !== null) detail.load();
}, { immediate: true });

const when = (value) => (value ? formatDateTime(value, locale.value) : null);
const TONES = { pending: 'info', approved: 'positive', rejected: 'danger', withdrawn: 'neutral', superseded: 'neutral' };
const isLetter = computed(() => request.value?.operation === 'legal.correspondence.send' && Boolean(request.value.payload));
const payload = computed(() => (request.value?.payload ? JSON.stringify(request.value.payload, null, 2) : null));
const waits = computed(() => request.value?.status === 'pending');
const undone = computed(() => request.value?.taken_back ?? null);
const standing = computed(() => (undone.value ? { tone: 'neutral', word: 'taken_back' } : { tone: TONES[request.value.status], word: request.value.status }));
/** Why this one is not theirs: what the act itself says, or whichever of the two general reasons it is. */
const notTheirs = computed(() => {
    const { why_not_yours: why, is_mine: isMine, needs_a_second_person: second } = request.value;

    return why?.[locale.value] ?? t(isMine && second ? 'legal.approval.needsSomebodyElse' : 'legal.approval.notYours');
});

/** The page of what it is about, unless this was opened from there. */
const route = useRoute();
const openable = useOpenable();
const about = computed(() => {
    const page = openable(request.value?.record);

    return page?.split('?')[0] === route.path ? null : page;
});

const decisions = {
    approve: (row) => props.desk.approveRequest(row.id, { seen_digest: row.payload_digest, note: note.value || undefined, qualification: qualification.value || undefined }),
    reject: (row) => props.desk.rejectRequest(row.id, { seen_digest: row.payload_digest, note: note.value || undefined }),
    withdraw: (row) => props.desk.withdrawRequest(row.id, { note: note.value || undefined }),
    takeBack: (row) => legal.takeBackApproval(row.id, note.value),
};
async function decide(how) {
    doing.value = how;
    if (!await run(() => decisions[how](request.value))) return;

    emit('decided', how);
    emit('close');
}
</script>

<template>
  <UiModal :open="approval !== null" :title="request?.operation_label ?? t('legal.letter.approval.title')" size="lg" @close="emit('close')">
    <ResourceState :resource="detail" :rows="5">
      <div class="ask">
        <div class="ask__head">
          <StatusChip :tone="standing.tone" :label="t(`legal.approval.state.${standing.word}`)" />
          <p>{{ isolateFigures(t('legal.letter.approval.askedBy', { who: named(request.requested_by), when: when(request.requested_at) ?? '' })) }}</p>
          <router-link v-if="about" :to="about">{{ t(request.operation === 'legal.correspondence.send' ? 'legal.letter.openOne' : 'legal.approval.openRecord') }}</router-link>
        </div>
        <p v-if="request.request_note" class="ask__note"><bdi>{{ request.request_note }}</bdi></p>
        <template v-if="undone">
          <p>{{ isolateFigures(t('legal.approval.closed.taken_back', { who: named(undone.by), when: when(undone.at) ?? '' })) }}</p>
          <p v-if="undone.reason" class="ask__note"><bdi>{{ undone.reason }}</bdi></p>
        </template>

        <LetterRequest v-if="isLetter" :payload="request.payload" />
        <template v-else-if="payload">
          <h3>{{ t('legal.approval.payload') }}</h3>
          <RequestSummary :lines="request.summary ?? []" />
        </template>
        <!-- Withheld and said to be, so that nobody reads a request about nothing. -->
        <p v-else class="ask__held">{{ t(`legal.approval.withheld.${request.payload_withheld_because ?? 'unknown'}`) }}</p>

        <details>
          <summary>{{ t('legal.approval.history') }}</summary>
          <ul>
            <li v-for="(event, at) in request.events ?? []" :key="at">
              <div class="ask__event">{{ t(`legal.approval.event.${event.action}`) }}</div>
              <div v-if="event.actor"><bdi>{{ event.actor }}</bdi></div>
              <div v-if="event.at" class="figures">{{ isolateFigures(when(event.at)) }}</div>
              <div v-if="event.note" class="ask__said"><bdi>{{ event.note }}</bdi></div>
              <div v-for="why in event.because ?? []" :key="why.code" class="ask__said">{{ isolateFigures(inLanguage(locale, why.en, why.ar)) }}</div>
            </li>
          </ul>
          <p>{{ t('legal.letter.approval.digest') }}: <bdi class="mono">{{ request.payload_digest }}</bdi></p>
          <p>{{ t('legal.letter.approval.digestNote') }}</p>
          <template v-if="payload">
            <h3>{{ t('legal.approval.asSigned') }}</h3>
            <pre dir="ltr">{{ payload }}</pre>
          </template>
        </details>

        <template v-if="waits && (request.may_decide || request.is_mine)">
          <UiField :label="t('legal.approval.note')" for-id="approval-note">
            <UiInput id="approval-note" v-model="note" dir="auto" />
          </UiField>
          <!-- A claim about who decided, so it is typed and never read off a role. -->
          <UiField v-if="request.may_decide && request.needs_a_stated_qualification" :label="t('legal.approval.qualification')" for-id="approval-qualification">
            <UiInput id="approval-qualification" v-model="qualification" dir="auto" />
          </UiField>
        </template>
        <p v-if="waits && !request.may_decide" class="ask__quiet">{{ notTheirs }}</p>
        <template v-if="undoing">
          <UiField :label="t('legal.approval.whyTakeBack')" for-id="approval-why" required>
            <UiInput id="approval-why" v-model="note" dir="auto" />
          </UiField>
        </template>
        <RefusalNote :reasons="refusals" />
      </div>
    </ResourceState>

    <template v-if="detail.isReady.value && request.may_take_back" #footer>
      <UiButton v-if="!undoing" variant="ghost" @click="undoing = true">{{ t('legal.approval.takeBack') }}</UiButton>
      <template v-else>
        <p class="before">{{ t('legal.approval.takeBackBody') }}</p>
        <UiButton variant="ghost" @click="undoing = false">{{ t('legal.approval.keep') }}</UiButton>
        <UiButton variant="danger" :disabled="note.trim() === ''" :loading="busy && doing === 'takeBack'" @click="decide('takeBack')">{{ t('legal.approval.takeBack') }}</UiButton>
      </template>
    </template>
    <template v-else-if="detail.isReady.value && waits && (request.may_decide || request.is_mine)" #footer>
      <p v-if="request.may_decide && request.needs_a_recent_password" class="before">{{ t('legal.letter.approval.password') }}</p>
      <UiButton v-if="request.is_mine" variant="ghost" :loading="busy && doing === 'withdraw'" @click="decide('withdraw')">{{ t('legal.approval.withdraw') }}</UiButton>
      <template v-if="request.may_decide">
        <UiButton variant="secondary" :loading="busy && doing === 'reject'" @click="decide('reject')">{{ t('legal.approval.reject') }}</UiButton>
        <UiButton variant="primary" :loading="busy && doing === 'approve'" @click="decide('approve')">{{ t('legal.approval.approve') }}</UiButton>
      </template>
    </template>
  </UiModal>
</template>

<style scoped>
.ask { display: grid; gap: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.ask p { margin: 0; }
.ask h3 { margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.ask__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); }
.ask__note { font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.ask__quiet { color: var(--text-3); }
.ask__held { font-size: var(--type-2); color: var(--text); }
.ask pre {
    margin: var(--space-2) 0 0;
    padding: var(--space-4);
    max-height: 22rem;
    overflow: auto;
    font-family: var(--font-mono, ui-monospace, monospace);
    font-size: var(--type-0);
    line-height: var(--leading-body);
    color: var(--text);
    background: var(--up);
    border-radius: var(--corner-inner);
}
.ask summary { min-height: 44px; font-weight: 500; cursor: pointer; }
.ask summary:hover { color: var(--text); }
.ask details { display: grid; gap: var(--space-2); overflow-wrap: anywhere; }
.ask details p, .ask details h3 { margin-block-start: var(--space-3); }
.ask ul { display: grid; gap: var(--space-3); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.ask li { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.ask__event { font-weight: 500; color: var(--text); }
.ask__said { flex-basis: 100%; }
/* What a press asks for or undoes, before the press. */
.before { flex: 1 1 14rem; min-width: 0; margin: 0; align-self: center; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* On a phone it has a line of its own, so that the acts stand together. */
@media (max-width: 640px) { .before { flex-basis: 100%; } }
</style>

<script setup>
/*
 * The assistant — المساعد.
 *
 * A conversation with the business, not with a model. Three things about this screen are
 * deliberate and worth knowing before changing it.
 *
 * **Nothing here renders model text.** An answer arrives as blocks in a closed vocabulary —
 * paragraph, list, figures, table, note — and each is drawn by type. There is no `v-html` on
 * this page and there must never be one: the server strips markup rather than escaping it, and
 * this is the other half of that decision.
 *
 * **Sources are the application's.** A citation under an answer resolves to a record the server
 * read. A model cannot add one.
 *
 * **Warnings are part of the answer.** A figure the system did not measure, or a reference the
 * model invented, arrives as a note block in the same list. They are not styled away.
 *
 * The page has two faces. With no conversation open the box to ask in leads, and what was asked before stands beside it. An
 * open one is read: the question quiet, its answer large, what it rests on in the margin, and the box at the foot of the window.
 * Which one is open is in the address, so that going back leaves it.
 */
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AlertBanner from '../components/AlertBanner.vue';
import AnswerTurn from '../components/AnswerTurn.vue';
import DictationNote from '../components/DictationNote.vue';
import EarlierTalks from '../components/assistant/EarlierTalks.vue';
import QuestionStreams from '../components/assistant/QuestionStreams.vue';
import ThinkingStream from '../components/assistant/ThinkingStream.vue';
import FilesAsked from '../components/assistant/FilesAsked.vue';
import LegalDialog from '../components/legal/LegalDialog.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import WhoWorksOn from '../components/workforce/shared/WhoWorksOn.vue';
import { ai, conversations as api } from '../api/endpoints.js';
import { saveResponse } from '../lib/download.js';
import { glide } from '../lib/motion.js';
import { begunAnother, goesOnWaiting, leftAt, noLongerWaits, placeOf, put, seen } from '../lib/openQuestions.js';
import { reasonOf } from '../lib/refusals.js';
import { canRecord, canSpeak, speak, spokenText, stopSpeaking } from '../lib/voice.js';
import { useDialog } from '../composables/useDialog.js';
import { useDictation } from '../composables/useDictation.js';
import { useFilterStore } from '../stores/filters.js';
import { useInAddress } from '../composables/useInAddress.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t, tn, locale } = useI18n();
const ui = useUiStore();

const status = ref(null);
const list = ref([]);
const listFailed = ref(false);
/** Nobody knows yet whether there is one, which is not the same as there being none. */
const listComing = ref(true);
/** How long they are kept: `undefined` until it is known, null where there is no end. */
const keptDays = ref(undefined);
const current = ref(null);
const messages = ref([]);
const question = ref('');
const sending = ref(false);
const loading = ref(true);
const failed = ref(false);
/** Deleted since it was listed, by this reader elsewhere or because its days were over. */
const gone = ref(false);
const withheld = ref(0);
const thread = ref(null);
const box = ref(null);

/*
 * Files attached to this conversation.
 *
 * `files` is every file the conversation holds; `carried` is the subset the next question will
 * be about. They are separate because a conversation outlives a question: a reader who
 * uploaded a statement last week should be able to ask about it again without uploading it
 * twice, and should not have last week's statement silently attached to every question since.
 *
 * A newly uploaded file is carried by default — that is why it was just uploaded — and every
 * older one starts unchecked.
 */
const files = ref([]);
const carried = ref([]);
const uploading = ref(false);
const dragging = ref(false);
const picker = ref(null);
const limits = ref(null);

/*
 * Voice — الصوت.
 *
 * Two halves that are not symmetrical, and the asymmetry is the point.
 *
 * **A spoken question goes to the server.** The browser's own `SpeechRecognition` would have
 * been three lines, and in Chrome it ships the audio to Google: a customer's name and a figure
 * sent to a provider the owner never approved, past the outbound policy, invisibly. So the
 * recording goes to Premier's own gateway, to a model approved for confidential material, and
 * is kept nowhere.
 *
 * **The transcript lands in the composer.** It is not asked. A recogniser that hears one
 * customer's name as another would otherwise produce a confident answer about the wrong
 * company with no moment at which the reader could notice, and the figures on this screen are
 * trusted precisely because every one of them can be traced.
 *
 * **An answer is read aloud here, on the device.** `speechSynthesis` reads text already on the
 * screen, so nothing leaves and nothing needs approving.
 */
const speaking = ref(null);

const ready = computed(() => status.value?.ready === true);
const blockers = computed(() => status.value?.blockers ?? []);

/** What the server will accept, as its own capabilities endpoint reports it. */
const accepts = computed(() => (limits.value?.accepted_extensions ?? []).map((e) => `.${e}`));
const maxFiles = computed(() => limits.value?.max_per_question ?? 4);
const maxMegabytes = computed(() => Math.round((limits.value?.max_bytes ?? 0) / (1024 * 1024)));
const canAttach = computed(() => ready.value && !uploading.value && files.value.length < (limits.value?.max_per_conversation ?? 20));

function isCarried(id) {
    return carried.value.includes(id);
}

/** Include or exclude a file from the next question, within the per-question ceiling. */
function toggleCarried(file) {
    if (!file.readable) return;

    if (isCarried(file.id)) {
        carried.value = carried.value.filter((id) => id !== file.id);
        return;
    }

    if (carried.value.length >= maxFiles.value) {
        ui.toast(t('assistant.tooManyCarried', { n: maxFiles.value }), 'warning');
        return;
    }

    carried.value = [...carried.value, file.id];
}

/*
 * Whether the microphone is offered at all.
 *
 * Three separate facts, and the screen must not conflate them: the browser can record (a
 * secure origin with `MediaRecorder`), the owner's gateway has a transcription model approved
 * for confidential audio, and nothing is in flight. A button that is always there and always
 * refuses is worse than no button.
 */
const canListen = computed(() => ready.value
    && limits.value?.voice?.input === true
    && canRecord()
    && !sending.value);

/** Why the microphone is not there, when it is not. Said once, under the composer. */
const voiceBlocker = computed(() => {
    if (!ready.value || limits.value === null) return null;
    if (!canRecord()) return t('assistant.speakNoMicrophone');
    if (limits.value?.voice?.input !== true) return t('assistant.speakUnavailable');

    return null;
});

/** Where a conversation about strategy goes on with its company in view. It stays the one conversation it is. */
const strategyAt = computed(() => {
    const last = messages.value.findLast((message) => message.answered_by?.agent === 'strategy_officer');
    if (!last || !current.value) return null;
    const about = messages.value.findLast((message) => message.asked_about?.kind === 'strategy_company')?.asked_about.id;

    return `/strategy/workspace?${about ? `entity=${about}&` : ''}conversation=${current.value.id}`;
});

/** The specialist who gave the last answer, for the employees who work with what it knows. */
const answeredBy = computed(() => messages.value.findLast((message) => message.answered_by?.agent)?.answered_by.agent ?? null);

const canReadAloud = computed(() => canSpeak() && limits.value?.voice?.output !== false);

/** The recording itself, its clock and what becomes of it. Nothing is asked by it: the words land in the composer. */
const dictation = useDictation(question, { mayListen: canListen, maxSeconds: () => limits.value?.voice?.max_seconds });

/**
 * Is there anything to read aloud on this turn?
 *
 * An answer, on a browser with a voice, that has prose or figures in it. An answer that is
 * only a table has nothing worth hearing — the rows are on the screen the reader is looking
 * at — so the control is absent rather than present and silent.
 */
/** Read one answer aloud, on this device. Pressing it again stops. */
function readAloud(message) {
    if (speaking.value === message.id) {
        stopSpeaking();
        speaking.value = null;
        return;
    }

    const words = spokenText(message.blocks);

    if (!words) return;

    speaking.value = speak(words, locale.value) ? message.id : null;

    if (speaking.value === null) ui.toast(t('assistant.speakUnavailable'), 'warning');
}

function choose() {
    picker.value?.click();
}

async function onPicked(event) {
    const chosen = Array.from(event.target.files ?? []);
    event.target.value = '';
    await upload(chosen);
}

async function onDrop(event) {
    dragging.value = false;
    if (!canAttach.value) return;
    await upload(Array.from(event.dataTransfer?.files ?? []));
}

/**
 * Send each file, one at a time, and keep whatever the server says about it.
 *
 * One at a time rather than in parallel: reading a workbook or walking a PDF is real work on
 * the server, and four at once is four times the work for a screen that shows them in a row
 * anyway. A refusal stops that file and not the others.
 */
async function upload(chosen) {
    if (!chosen.length) return;

    uploading.value = true;

    for (const file of chosen) {
        try {
            const body = await api.attach(file, current.value?.id);
            current.value ??= body.data.conversation;

            const attached = body.data.attachment;
            files.value = [attached, ...files.value];

            if (attached.readable && carried.value.length < maxFiles.value) {
                carried.value = [...carried.value, attached.id];
            }

            await loadList();
        } catch (error) {
            // The server's own sentence, which says what was wrong and what to do: "macro-enabled
            // files are not accepted — save it as .xlsx". A generic "upload failed" would throw
            // that away.
            ui.toast(reasonOf(error, t('assistant.attachFailed'), 'file'), 'danger');
        }
    }

    uploading.value = false;
}

/*
 * A file nothing has read yet is asked about until it has been, so that it can be ticked without
 * leaving the page. The question is asked again only after an answer: one that fails ends it.
 */
const ASK_AGAIN_MS = 15000;
let askingAgain = null;

watch([files, current], () => {
    clearTimeout(askingAgain);
    if (current.value && files.value.some(({ state }) => state === 'waiting')) askingAgain = setTimeout(readFilesAgain, ASK_AGAIN_MS);
});

async function readFilesAgain() {
    const id = current.value?.id;
    const body = await api.show(id).catch(() => null);
    if (body && current.value?.id === id) files.value = body.data.attachments ?? [];
}

/** Nothing brings either of them back, so both are asked about first. */
const dialog = useDialog();

const detach = (file) => dialog.ask({
    title: t('assistant.fileRemove'),
    body: t('assistant.removeFileAsk', { name: file.name ?? t('assistant.fileNameWithheld') }),
    action: t('assistant.fileRemove'),
    danger: true,
    send: () => api.detach(file.id),
    said: t('assistant.fileGone'),
    after() {
        files.value = files.value.filter((f) => f.id !== file.id);
        carried.value = carried.value.filter((id) => id !== file.id);
    },
});

async function download(file) {
    try {
        await saveResponse(await api.file(file.id), file.name);
    } catch {
        ui.toast(t('assistant.failed'), 'danger');
    }
}

/** A reader who may ask but cannot yet: the gateway is not configured or not verified. */
const notReady = computed(() => status.value !== null && !ready.value);

async function loadStatus() {
    try {
        status.value = (await ai.status()).data;
    } catch {
        status.value = null;
    }
}

/** What is sent next goes on in the conversation it was told to wait for, unless another is begun on purpose. */
const toldToWait = ref(false);

/** Which conversation is on screen. What arrives for one that has been left is not drawn. */
let turnOf = 0;
let listsAsked = 0;

async function loadList() {
    listsAsked += 1;
    const mine = listsAsked;

    try {
        const { data, meta } = await api.list();
        if (mine !== listsAsked) return;
        list.value = data ?? [];
        keptDays.value = meta?.kept_days ?? null;
        listFailed.value = false;
    } catch {
        if (mine !== listsAsked) return;
        // What was asked before is not gone. It could not be read.
        list.value = [];
        listFailed.value = true;
    }
    listComing.value = false;
}

/** The conversation the address names. Following a link to one, or going back, opens and closes it. */
const inAddress = useInAddress('conversation');
watch(inAddress, (id) => {
    if (id === (current.value ? String(current.value.id) : null)) return;
    if (id !== null) open(id);
    else leaveConversation();
});

async function open(id) {
    if (!id) return;
    // Whatever was being read aloud belonged to the conversation being left.
    stopSpeaking();
    speaking.value = null;
    dictation.forget();
    loading.value = true;
    failed.value = false;
    gone.value = false;
    turnOf += 1;
    sending.value = false;
    const mine = turnOf;
    // What was open is not named while another is fetched.
    if (String(current.value?.id) !== String(id)) {
        current.value = null;
        messages.value = [];
    }

    try {
        const body = await api.show(id);
        if (mine !== turnOf) return;
        current.value = body.data;
        inAddress.value = body.data.id;
        messages.value = body.data.messages ?? [];
        withheld.value = body.meta?.withheld ?? 0;
        files.value = body.data.attachments ?? [];
        // Nothing is carried by opening a conversation: the reader chooses, per question,
        // which of its files they are asking about.
        carried.value = [];
        pickUp(id);
        await scroll();
    } catch (error) {
        if (mine !== turnOf) return;
        gone.value = error.status === 404;
        failed.value = !gone.value;
        // One that is gone does not stay in the list either.
        if (gone.value) loadList();
    } finally {
        if (mine === turnOf) loading.value = false;
    }
}

function startNew() {
    (sending.value ? begunAnother : noLongerWaits)(here());
    leaveConversation();
    question.value = '';
    focusBox();
}

async function focusBox() {
    await nextTick();
    box.value?.focus?.();
}

/** What is being written stays where it is. */
function leaveConversation() {
    toldToWait.value = false;
    turnOf += 1;
    sending.value = false;
    loading.value = false;
    failed.value = false;
    gone.value = false;
    current.value = null;
    inAddress.value = null;
    messages.value = [];
    withheld.value = 0;
    files.value = [];
    carried.value = [];
    dictation.forget();
    stopSpeaking();
    speaking.value = null;
}

async function ask() {
    const asked = question.value.trim();
    if (asked.length < 2 || sending.value) return;

    const place = here();
    const about = { said: asked, conversation: current.value?.id ?? null };
    question.value = '';
    // The transcript has been read and asked, so the caution has done its job.
    dictation.forget();

    await follow(place, about, put(place, about, {
        send: api.ask,
        body: {
            question: asked,
            ...(current.value ? { conversation_id: current.value.id } : {}),
            ...(carried.value.length ? { attachment_ids: carried.value } : {}),
        },
    }));
}

/** Show a question that is being answered, and its answer when it comes. */
async function follow(place, asked, answer) {
    sending.value = true;
    const mine = turnOf;

    // Shown immediately as the reader's own words. Replaced by the stored turn on the reply,
    // so a question that fails to send does not sit on screen looking answered.
    messages.value = [
        ...messages.value,
        { id: 'pending', role: 'user', state: 'answered', content: asked.said, blocks: [], sources: [] },
    ];
    await scroll();

    try {
        const body = await answer;
        if (mine !== turnOf) return;

        seen(place, answer);
        if (body.data.joined) {
            // It went into a conversation begun before, and what was said in it is not on the page.
            await Promise.all([open(body.data.conversation.id), loadList()]);

            return;
        }
        current.value = body.data.conversation;
        inAddress.value = body.data.conversation.id;
        /*
         * The server's own record of both halves. The question is not rebuilt from the text
         * in the composer: it carries what the server resolved — the files it accepted, and
         * the subject, where the question came from a record's screen.
         */
        messages.value = [
            ...messages.value.filter((m) => !['pending', body.data.question.id, body.data.message.id].includes(m.id)),
            body.data.question,
            body.data.message,
        ];
        // The question has been asked; the files stay on the conversation and stop being
        // carried, so the next question is not silently about them too.
        carried.value = [];
        await loadList();
        await scroll();
    } catch (error) {
        if (mine !== turnOf) return;
        seen(place, answer);
        messages.value = messages.value.filter((m) => m.id !== 'pending');
        question.value = asked.said;
        toldToWait.value = goesOnWaiting(place);
        ui.toast(reasonOf(error, t('assistant.failed')), 'danger');
    } finally {
        if (mine === turnOf) sending.value = false;
    }
}

/** Which question of this page is kept while nobody is here: the one asked for these companies. */
const here = () => placeOf(null, filters.companies);

/** What was asked here before somebody left, if its answer was not seen. */
function pickUp(id = null) {
    const place = here();
    const one = leftAt(place, id);
    if (!one) return;
    // The server has the question already, and the answer not yet.
    if (messages.value.at(-1)?.role === 'user') messages.value = messages.value.slice(0, -1);
    follow(place, one, one.answer);
}

/** The turns go with the conversation and no endpoint returns them: there is no archive behind this. */
const remove = (id) => dialog.ask({
    title: t('assistant.delete'),
    about: nameOfOpen.value,
    body: t('assistant.deleteAsk'),
    action: t('app.delete'),
    danger: true,
    send: () => api.remove(id),
    said: t('assistant.deleted'),
    after() {
        if (current.value?.id === id) startNew();

        return loadList();
    },
});

/** The newest question at the top of the window, and its answer below it: an answer is read from its beginning. */
async function scroll() {
    await nextTick();
    const asked = [...thread.value?.querySelectorAll?.('.turn--user') ?? []];
    if (asked.length > 1) asked.at(-1).scrollIntoView?.({ behavior: glide(), block: 'start' });
}

/** What each of the four examples is about, as a matter: what was sold, the goods, what is owed, what runs. */
const ABOUT = ['violet', 'amber', 'coral', 'teal'];
const example = (n) => {
    question.value = t(`assistant.example${n}`);
    focusBox();
};

/** What is open is named as in the list. */
const nameOfOpen = computed(() => {
    if (!current.value) return null;

    return current.value.title_withheld ? t('assistant.titleWithheld') : current.value.title || t('assistant.untitled');
});
/** The name is the first question, which stands at the head of what is read. */
const namedByAsking = computed(() => withheld.value === 0 && !loading.value && messages.value[0]?.role === 'user' && messages.value[0].content?.trim() === nameOfOpen.value?.trim());
/** Nothing was asked before, which takes a line and no sheet of its own. */
const isFirst = computed(() => !listComing.value && !listFailed.value && list.value.length === 0);
/** Something is being read, or was asked for and is on its way. */
const isReading = computed(() => gone.value || failed.value || (loading.value && inAddress.value !== null) || messages.value.length > 0);

async function loadLimits() {
    try {
        // The whole capabilities payload now: attachments and voice are reported together and
        // both drive what the composer offers.
        const body = (await ai.capabilities()).data ?? null;

        limits.value = body ? { ...(body.attachments ?? {}), voice: body.voice ?? null } : null;
    } catch {
        limits.value = null;
    }
}

onMounted(async () => {
    await Promise.all([loadStatus(), loadList(), loadLimits()]);
    if (inAddress.value !== null) await open(inAddress.value);
    else loading.value = false;
    if (!current.value && !sending.value && inAddress.value === null) pickUp();
});

/*
 * Leave nothing running. A voice still reading an answer the reader has navigated away from,
 * or a microphone still live on a page nobody is looking at, are both defects — and the second
 * one leaves the browser's own recording indicator lit, which tells the reader they are being
 * listened to when they are not.
 */
onUnmounted(() => {
    // An answer that comes now was not seen, and is kept for whoever comes back.
    turnOf += 1;
    clearTimeout(askingAgain);
    stopSpeaking();
    dictation.cancel();
});

watch(locale, loadStatus);

// An answer for one company is not left standing where another is being read.
const filters = useFilterStore();
watch(() => filters.companies, () => {
    leaveConversation();
    list.value = [];
    listComing.value = true;
    loadList();
    loadLimits();
}, { flush: 'sync' });
</script>

<template>
  <PageBody>
    <PageHeader :title="t('nav.assistant')" />

    <AlertBanner v-if="notReady && isReading" tone="warning" :title="t('assistant.notReady')" :body="blockers.join(' ')"><template #actions><OpenableLink to="/admin/ai" class="way way--on">{{ t('nav.adminAi') }}</OpenableLink></template></AlertBanner>

    <div class="assistant" :class="[isReading ? 'assistant--reads' : 'assistant--asks', { 'assistant--first': isFirst }]">
      <header v-if="isReading" class="open">
        <router-link class="open__back" to="/assistant"><UiIcon name="chevron" :size="18" class="open__turned" />{{ t('assistant.conversations') }}</router-link>
        <!-- The first question names a conversation: while it stands under its name in the same words, it is written once. -->
        <h2 class="open__name" :class="{ 'sr-only': namedByAsking }" dir="auto">{{ nameOfOpen }}</h2>
        <div class="open__acts">
          <UiButton @click="startNew"><UiIcon name="plus" :size="18" />{{ t('assistant.new') }}</UiButton>
          <UiButton v-if="current" variant="danger-quiet" :aria-label="t('assistant.delete')" :title="t('assistant.delete')" @click="remove(current.id)"><UiIcon name="bin" :size="18" /></UiButton>
        </div>
      </header>

      <section v-if="isReading" class="read" :aria-label="nameOfOpen ?? t('nav.assistant')">
        <StateBlock v-if="loading" state="loading" :rows="4" />
        <StateBlock v-else-if="gone" state="empty" :retryable="false" :title="t('assistant.gone')" :body="t('assistant.goneBody')" />
        <StateBlock v-else-if="failed" state="error" :retryable="true" @retry="open(current?.id ?? inAddress)" />
        <div v-else ref="thread" class="thread">
          <p v-if="withheld" class="withheld"><UiIcon name="locked" :size="18" />{{ tn('assistant.withheld', withheld, { n: withheld }) }}</p>
          <AnswerTurn
            v-for="message in messages"
            :key="message.id"
            :message="message"
            :speaking="speaking"
            :can-read-aloud="canReadAloud"
            @speak="readAloud"
          />
          <!--
              The assistant is working: it claims no share of an answer nobody has measured. Announced to a screen
              reader as an indeterminate progress bar, and in words under reduced motion.
          -->
          <ThinkingStream v-if="sending" :label="t('assistant.thinking')" />
          <WhoWorksOn kind="specialist" :which="answeredBy" />
          <p v-if="strategyAt"><OpenableLink :to="strategyAt" class="way">{{ t('strategy.cso.goOnThere') }}</OpenableLink></p>
        </div>
      </section>

      <section class="ask" :class="{ ink: !isReading }" :aria-label="t('assistant.ask')">
        <h2 v-if="!isReading" class="ask__name">{{ t('assistant.openerTitle') }}</h2>
        <!-- Why nothing can be typed is said where one would type. -->
        <AlertBanner v-if="notReady && !isReading" tone="warning" :title="t('assistant.notReady')" :body="blockers.join(' ')"><template #actions><OpenableLink to="/admin/ai" class="way way--on">{{ t('nav.adminAi') }}</OpenableLink></template></AlertBanner>

        <form
          class="composer"
          :class="{ 'composer--drop': dragging }"
          @submit.prevent="ask"
          @dragover.prevent="dragging = canAttach"
          @dragleave="dragging = false"
          @drop.prevent="onDrop"
        >
          <FilesAsked v-if="files.length > 0" :files="files" :carried="carried" :most="maxFiles" @toggle="toggleCarried" @download="download" @remove="detach" />

          <label class="sr-only" for="assistant-question">{{ t('assistant.ask') }}</label>
          <textarea
            id="assistant-question"
            ref="box"
            v-model="question"
            class="composer__input"
            :rows="isReading ? 1 : 3"
            maxlength="4000"
            :dir="question ? 'auto' : null"
            :placeholder="dragging ? t('assistant.dropHere') : t(isReading ? 'assistant.askOn' : 'assistant.placeholder')"
            :disabled="sending || notReady"
            @keydown.enter.exact.prevent="ask"
          ></textarea>

          <!--
              The picker offers what the server says it accepts. It is a hint, not the gate: the gate reads the bytes.
          -->
          <input ref="picker" type="file" class="sr-only" tabindex="-1" aria-hidden="true" multiple :accept="accepts.join(',')" @change="onPicked" />

          <div class="composer__acts">
            <UiButton variant="ghost" :loading="uploading" :disabled="!canAttach" :title="t('assistant.attachHint', { types: accepts.join(' '), mb: maxMegabytes })" @click="choose">
              <UiIcon name="attach" :size="18" /><span class="sr-only">{{ t('assistant.attach') }}</span>
            </UiButton>
            <!--
                Offered only where the browser can record and the owner's gateway has a model approved to hear confidential
                audio: a button that is always there and always refuses is worse than none.
            -->
            <UiButton v-if="canListen" variant="ghost" :loading="dictation.transcribing.value" :title="t('assistant.speakHint')" @click="dictation.listen()">
              <UiIcon name="microphone" :size="18" /><span class="sr-only">{{ t('assistant.speak') }}</span>
            </UiButton>
            <UiButton v-if="toldToWait && !isReading" class="composer__send" @click="startNew">{{ t('assistant.new') }}</UiButton>
            <UiButton type="submit" variant="signal" class="composer__send" :loading="sending" :disabled="question.trim().length < 2 || notReady">{{ t('assistant.send') }}</UiButton>
          </div>
        </form>

        <DictationNote :dictation="dictation" />

        <template v-if="!isReading">
          <!-- They fill the box, and are switched off with it: an example nothing can be sent from is no invitation. -->
          <div class="offers">
            <QuestionStreams :hues="ABOUT" :still="notReady" />
            <ul class="examples">
              <li v-for="n in 4" :key="n" :class="`hue-${ABOUT[n - 1]}`"><button type="button" class="example" :disabled="notReady" @click="example(n)">{{ t(`assistant.example${n}`) }}</button></li>
            </ul>
          </div>
          <p class="about">{{ t('assistant.openerBody') }}</p>
        </template>
        <!-- Said whole before the first question. Once a conversation has begun it is known, and one press says it again. -->
        <p v-if="!isReading" class="about">{{ t('assistant.caution') }}{{ voiceBlocker ? ` ${voiceBlocker}` : '' }}</p>
        <details v-else class="about about--folded"><summary>{{ t('assistant.beforeActing') }}</summary>{{ t('assistant.caution') }}{{ voiceBlocker ? ` ${voiceBlocker}` : '' }}</details>
        <!-- A conversation that began with a file holds nothing that was asked, and can be taken away all the same. -->
                <div v-if="current && !isReading"><UiButton size="sm" variant="danger-quiet" @click="remove(current.id)">{{ t('assistant.delete') }}</UiButton></div>
                <p v-if="!isReading" class="about"><OpenableLink to="/strategy/workspace" class="way">{{ t('strategy.cso.fromAssistant') }}</OpenableLink></p>
      </section>

      <EarlierTalks v-if="!isReading" class="earlier" :talks="list" :failed="listFailed" :coming="listComing" :kept-days="keptDays" @retry="loadList" />
    </div>

    <LegalDialog :dialog="dialog" />
  </PageBody>
</template>

<style scoped>
.assistant { display: grid; gap: var(--space-2); min-width: 0; }
.about { margin: 0; max-width: 68ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: inherit; text-decoration-line: underline; text-decoration-color: var(--edge); }
.way--on { text-decoration-color: currentColor; text-underline-offset: 4px; font-weight: var(--weight-word); }

/* Nothing open: the box leads, four questions run into it, and what was asked before stands beside it. */
.ask { display: grid; align-content: start; gap: var(--space-4); min-width: 0; }
.assistant--asks .ask { padding: var(--space-6); border-radius: var(--corner-tile); color: var(--text); box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a); }
.ask__name { margin: 0 0 var(--space-2); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.offers { margin-block-start: calc(-1 * var(--space-4)); }
.examples { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.example {
    inline-size: 100%;
    block-size: 100%;
    min-height: 56px;
    padding: var(--space-4);
    border: 0;
    border-block-start: 3px solid var(--hue);
    border-radius: var(--corner-mark) var(--corner-mark) var(--corner-inner) var(--corner-inner);
    background: color-mix(in srgb, var(--hue) 13%, var(--fill-b));
    color: var(--text);
    font: inherit;
    font-size: var(--type-2);
    font-weight: var(--weight-word);
    line-height: var(--leading-body);
    text-align: start;
    vertical-align: top;
    cursor: pointer;
    transition: background-color var(--time-quick) var(--spring);
}
.example:hover:not(:disabled) { background: color-mix(in srgb, var(--hue) 26%, var(--fill-b)); }
@media (min-width: 900px) { .ask__name { font-size: var(--type-6); } .examples { grid-template-columns: repeat(4, minmax(0, 1fr)); } .example { min-height: 128px; } }
@media (max-width: 899px) { .offers { margin-block-start: 0; } .example { border-block-start: 0; border-inline-start: 3px solid var(--hue); border-radius: var(--corner-small); } }
/* A box nothing can be sent from looks like one. */
.composer:has(.composer__input:disabled) { border-color: var(--on-shut); border-style: dashed; background: var(--shut); }
.composer__input:disabled, .composer__input:disabled::placeholder { color: var(--on-shut); -webkit-text-fill-color: currentColor; opacity: 1; cursor: not-allowed; }
.example:disabled { border-color: var(--on-shut); background: var(--shut); color: var(--on-shut); cursor: not-allowed; }

.composer { display: grid; gap: var(--space-2); padding: var(--space-4) var(--space-4) var(--space-3) var(--space-5); border: 1px solid var(--edge); border-radius: var(--corner-tile); background: var(--float); transition: border-color var(--time-quick) var(--spring), box-shadow var(--time-quick) var(--spring); }
html[dir='rtl'] .composer { padding: var(--space-4) var(--space-5) var(--space-3) var(--space-4); }
.composer:focus-within { border-color: var(--reached); box-shadow: var(--halo); }
.composer--drop { border-style: dashed; border-color: var(--signal-ink); }
.composer__input {
    display: block;
    width: 100%;
    max-height: 40vh;
    padding: var(--space-2) 0;
    border: 0;
    outline: none;
    background: none;
    color: inherit;
    font: inherit;
    font-size: var(--type-4);
    line-height: var(--leading-body);
    resize: none;
    field-sizing: content;
}
.composer__input::placeholder { color: var(--text-3); }
.composer__acts { display: flex; align-items: center; gap: var(--space-1); }
.composer__send { margin-inline-start: auto; min-width: 96px; }
.composer__send + .composer__send { margin-inline-start: 0; }

/* One open: its name and the ways out, the reading, and the box that stays at the foot of the window. */
.open { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-4); padding-block: var(--space-1); }
.open__back { display: inline-flex; align-items: center; gap: var(--space-1); min-height: 44px; padding-inline: var(--space-2) var(--space-4); border-radius: var(--corner-pill); color: var(--text-2); font-size: var(--type-1); text-decoration: none; }
.open__back:hover { background: var(--control); color: var(--text); }
.open__turned { transform: rotate(180deg); }
html[dir='rtl'] .open__turned { transform: none; }
.open__name { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); text-align: -webkit-match-parent; text-align: match-parent; text-wrap: balance; overflow-wrap: anywhere; }
.open__acts { grid-row: 1; grid-column: 3; display: flex; gap: var(--space-2); }
.read { min-width: 0; padding: var(--space-6); border-radius: var(--corner-tile); background: var(--tile); box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a); }
.thread { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); min-width: 0; }
.thread p { margin: 0; }
/* The next question begins another matter. */
.thread :deep(.turn--user:not(:first-child)) { margin-block-start: var(--space-7); scroll-margin-block-start: var(--space-8); }
.withheld { display: flex; align-items: center; gap: var(--space-2); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.withheld svg { flex: none; }
.assistant--reads .ask { position: sticky; inset-block-end: 0; z-index: 5; gap: var(--space-2); padding-block: var(--space-2) var(--space-3); background: var(--page); }
.assistant--reads .composer { grid-template-columns: minmax(0, 1fr) auto; align-items: end; padding-block: var(--space-2); }
.assistant--reads .composer__input { max-height: 30vh; font-size: var(--type-2); }
.about--folded summary { display: inline-flex; align-items: center; min-block-size: 32px; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; cursor: pointer; list-style: none; }
.about--folded summary::-webkit-details-marker { display: none; }
.assistant--reads .about { max-width: none; }
.assistant--reads .files { grid-column: 1 / -1; }

@media (min-width: 1240px) { .ask__name { font-size: var(--figure-lead); } }
@media (min-width: 1100px) {
    .assistant--asks:not(.assistant--first) { grid-template-columns: minmax(0, 9fr) minmax(0, 3fr); }
    /* What was asked before is as high as the piece it stands beside, and goes on within itself. */
    .assistant--asks:not(.assistant--first) > .earlier { block-size: 0; min-block-size: 100%; overflow-y: auto; scrollbar-width: thin; }
}
@media (max-width: 899px) {
    .open { grid-template-columns: minmax(0, 1fr) auto; }
    .open__name { grid-row: 2; grid-column: 1 / -1; }
    .open__acts { grid-column: 2; }
}
@media (max-width: 640px) {
    .assistant--asks .ask, .read { padding: var(--space-5) var(--space-4); }
    .assistant--reads .composer { padding: var(--space-1) var(--space-2) var(--space-1) var(--space-4); align-items: center; }
    html[dir='rtl'] .assistant--reads .composer { padding: var(--space-1) var(--space-4) var(--space-1) var(--space-2); }
    .assistant--reads .composer__send { min-width: 0; }
    .assistant--reads .files :deep(.files__list) { max-height: 20vh; }
    .assistant--reads .composer:has(.files) { grid-template-columns: minmax(0, 1fr); }
}
@media print { .open__back, .open__acts, .ask { display: none; } }
</style>

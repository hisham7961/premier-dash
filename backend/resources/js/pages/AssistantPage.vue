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
 */
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import AlertBanner from '../components/AlertBanner.vue';
import AnswerTurn from '../components/AnswerTurn.vue';
import PageCertainty from '../components/PageCertainty.vue';
import StateBlock from '../components/StateBlock.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import DictationNote from '../components/DictationNote.vue';
import StatusChip from '../components/StatusChip.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import WhoWorksOn from '../components/workforce/shared/WhoWorksOn.vue';
import { ai, conversations as api } from '../api/endpoints.js';
import { isolateFigures } from '../components/figureText.js';
import { saveResponse } from '../lib/download.js';
import { formatDate, formatFacts } from '../lib/format.js';
import { begunAnother, leftAt, noLongerWaits, placeOf, put, seen } from '../lib/openQuestions.js';
import { reasonOf } from '../lib/refusals.js';
import { canRecord, canSpeak, speak, spokenText, stopSpeaking } from '../lib/voice.js';
import { useDictation } from '../composables/useDictation.js';
import { useFilterStore } from '../stores/filters.js';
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
/*
 * Files that need the reader's attention first: one that could not be read at all, then one
 * carrying a warning, then the rest newest-first as the server returned them. The tray
 * scrolls once there are more than a handful, and the row that matters must not be the one
 * below the fold.
 */
const sortedFiles = computed(() => {
    const weight = (file) => (file.readable ? (file.warnings?.length ? 1 : 2) : 0);

    return [...files.value].sort((a, b) => weight(a) - weight(b));
});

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

/** The malware scan found something in it or has not looked at it yet, so it opens for nobody. */
const isShut = (file) => file.state === 'quarantined' || (file.state === 'waiting' && file.failure !== 'reading_queued');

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

async function detach(file) {
    if (!window.confirm(t('assistant.removeFileAsk', { name: file.name }))) return;

    try {
        await api.detach(file.id);
        files.value = files.value.filter((f) => f.id !== file.id);
        carried.value = carried.value.filter((id) => id !== file.id);
    } catch {
        ui.toast(t('assistant.failed'), 'danger');
    }
}

async function download(file) {
    try {
        await saveResponse(await api.file(file.id), file.name);
    } catch {
        ui.toast(t('assistant.failed'), 'danger');
    }
}

/**
 * What was actually read out of a file, for the files that were read: the shape Premier got,
 * not a sentence saying it went well. A reader comparing `5 rows` against the spreadsheet
 * they sent can tell at a glance that the last sheet was missed; "this file was read" tells
 * them nothing they could check.
 */
/*
 * First-strong isolate and pop. A Latin run inside an Arabic line — the extension, `1 KB` —
 * is wrapped in one so the bidi algorithm cannot take it apart or move its pieces against
 * the surrounding sentence, and so the browser and the handset lay the same line out the
 * same way rather than each resolving the separators its own way.
 */
const whole = (run) => `\u2068${run}\u2069`;

function fileRead(file) {
    const parts = [whole(file.extension.toUpperCase())];

    if (file.sheets) parts.push(tn('assistant.fileSheets', file.sheets, { n: file.sheets }));
    if (file.pages) parts.push(tn('assistant.filePages', file.pages, { n: file.pages }));
    if (file.rows) parts.push(tn('assistant.fileRows', file.rows, { n: file.rows }));

    parts.push(whole(fileSize(file.bytes)));

    if (file.truncated) parts.push(t('assistant.fileTruncated'));

    return formatFacts(parts, locale.value);
}

function fileSize(bytes) {
    if (!bytes) return '';
    const mb = bytes / (1024 * 1024);
    return mb >= 0.1 ? `${mb.toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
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

/** What a row says of its end: the day, when it is near, or what keeps it beyond that. */
const SOON_DAYS = 14;
function endOf(item) {
    if (!item.goes_on || Date.parse(item.goes_on) - Date.now() > SOON_DAYS * 86400000) return null;

    return item.needed_for ? t(`assistant.kept.neededFor.${item.needed_for}`) : t('assistant.kept.goesOn', { day: formatDate(item.goes_on, locale.value) });
}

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

    try {
        const body = await api.show(id);
        if (mine !== turnOf) return;
        current.value = body.data;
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
}

/** What is being written stays where it is. */
function leaveConversation() {
    turnOf += 1;
    sending.value = false;
    loading.value = false;
    failed.value = false;
    gone.value = false;
    current.value = null;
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

async function remove(id) {
    // Asked first. The turns go with the conversation and no endpoint returns them: there
    // is no archive behind this, which is the point of it and the reason for the question.
    if (!window.confirm(t('assistant.deleteAsk'))) return;

    try {
        await api.remove(id);
        if (current.value?.id === id) startNew();
        await loadList();
        ui.toast(t('assistant.deleted'), 'success');
    } catch {
        ui.toast(t('assistant.failed'), 'danger');
    }
}

/** Bring the newest turn into view after it lands. */
async function scroll() {
    await nextTick();
    thread.value?.lastElementChild?.scrollIntoView?.({ behavior: 'smooth', block: 'end' });
}

function noteTone(block) {
    return block.tone === 'warning' ? 'warning' : 'info';
}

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
    loading.value = false;
    if (!current.value && !sending.value) pickUp();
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
        <div class="assistant">
            <!-- Earlier conversations. This reader's own; there is no sharing. -->
            <aside class="rail">
                <div class="rail__top">
                    <h2 class="rail__title">{{ t('assistant.conversations') }}</h2>
                    <UiButton variant="ghost" size="sm" @click="startNew">{{ t('assistant.new') }}</UiButton>
                </div>

                <p v-if="keptDays !== undefined && list.length" class="rail__empty">{{ keptDays === null ? t('assistant.kept.always') : isolateFigures(tn('assistant.kept.days', keptDays, { n: keptDays })) }}</p>
                <StateBlock v-if="listFailed" state="error" @retry="loadList" />
                <p v-else-if="!list.length && !listComing" class="rail__empty">{{ t('assistant.noConversations') }}</p>

                <ul v-else class="rail__list">
                    <li v-for="item in list" :key="item.id">
                        <button
                            type="button"
                            class="rail__item"
                            :class="{ 'rail__item--on': current && current.id === item.id }"
                            @click="open(item.id)"
                        >
                            <!--
                                `dir="auto"`: a conversation titled with an English question
                                inside an Arabic page would otherwise be clipped from its
                                first word rather than its last, because the ellipsis lands
                                at the container's logical end.
                            -->
                            <!--
                                Three states, not two. A conversation whose title covers a
                                company the reader has lost comes back with the title null
                                and `title_withheld` true — which is not the same as never
                                having been named, and "Untitled" would misreport why.
                            -->
                            <span class="rail__item-title" dir="auto">
                                {{
                                    item.title_withheld
                                        ? t('assistant.titleWithheld')
                                        : item.title || t('assistant.untitled')
                                }}
                            </span>
                            <span class="rail__item-meta">{{ item.message_count }}</span>
                            <span v-if="endOf(item)" class="rail__item-end">{{ isolateFigures(endOf(item)) }}</span>
                        </button>
                    </li>
                </ul>
            </aside>

            <section class="chat">
                <AlertBanner
                    v-if="notReady"
                    tone="warning"
                    :title="t('assistant.notReady')"
                    :body="blockers.join(' ')"
                />

                <h1 v-if="loading || failed || gone || messages.length > 0" class="sr-only">{{ t('assistant.openerTitle') }}</h1>
                <div ref="thread" class="thread">
                    <StateBlock v-if="loading" state="loading" :rows="3" />
                    <StateBlock v-else-if="gone" state="empty" :retryable="false" :title="t('assistant.gone')" :body="t('assistant.goneBody')" />
                    <StateBlock v-else-if="failed" state="error" :retryable="true" @retry="open(current?.id)" />

                    <div v-else-if="!messages.length" class="opener">
                        <h1 class="opener__title">{{ t('assistant.openerTitle') }}</h1>
                        <p class="opener__body">{{ t('assistant.openerBody') }}</p>
                        <ul class="opener__examples">
                            <li v-for="n in 4" :key="n">
                                <!--
                                    Disabled with the composer. An example that fills a box
                                    nothing can be sent from is an invitation the screen
                                    cannot honour.
                                -->
                                <button
                                    type="button"
                                    class="example"
                                    :disabled="notReady"
                                    @click="question = t(`assistant.example${n}`)"
                                >
                                    {{ t(`assistant.example${n}`) }}
                                </button>
                            </li>
                        </ul>
                        <p class="caution"><OpenableLink to="/strategy/workspace" class="strategy">{{ t('strategy.cso.fromAssistant') }}</OpenableLink></p>
                    </div>

                    <template v-else>
                        <p v-if="withheld" class="withheld">{{ tn('assistant.withheld', withheld, { n: withheld }) }}</p>
                        <AnswerTurn
                            v-for="message in messages"
                            :key="message.id"
                            :message="message"
                            :speaking="speaking"
                            :can-read-aloud="canReadAloud"
                            @speak="readAloud"
                        />
                        <WhoWorksOn kind="specialist" :which="answeredBy" />

                        <!--
                            The assistant is working: a sweep that claims no share of an answer
                            nobody has measured. Announced to a screen reader as an
                            indeterminate progress bar, and still under reduced motion.
                        -->
                        <div
                            v-if="sending"
                            class="busy-bar"
                            role="progressbar"
                            :aria-label="t('assistant.thinking')"
                        />
                    </template>
                </div>

                <!--
                    Files on this conversation.

                    Each row says what happened to its file in a sentence, not in a colour. A
                    scan that could not be read is not a file with a warning icon on it — it is
                    a file that says so, and says why. A reader not told that will assume the
                    answer covers the invoice.

                    The control is an ordinary checkbox: which files this question is about is
                    a choice, it has to be keyboard-reachable and announced, and a checkbox is
                    already both.
                -->
                <section v-if="files.length" class="files" :aria-label="t('assistant.filesTitle')">
                    <h2 class="files__title">
                        {{ t('assistant.filesTitle') }}
                        <span class="files__hint">{{ t('assistant.filesHint', { n: maxFiles }) }}</span>
                    </h2>

                    <ul class="files__list">
                        <li
                            v-for="file in sortedFiles"
                            :key="file.id"
                            class="file"
                            :class="{ 'file--unread': !file.readable, 'file--carried': isCarried(file.id) }"
                        >
                            <!--
                                One line for a file that behaved: its name, and what Premier
                                actually got out of it. The buttons sit on that line rather
                                than under it, outside the label — a button inside a label
                                toggles the checkbox when pressed.
                            -->
                            <div class="file__row">
                                <label class="file__pick">
                                    <input
                                        type="checkbox"
                                        :checked="isCarried(file.id)"
                                        :disabled="!file.readable"
                                        @change="toggleCarried(file)"
                                    />
                                    <span class="file__name" dir="auto">{{ file.name ?? t('assistant.fileNameWithheld') }}</span>
                                </label>

                                <span class="file__meta">{{ fileRead(file) }}</span>

                                <span v-if="file.state !== 'withheld'" class="file__actions">
                                    <button v-if="!isShut(file)" type="button" class="file__action" @click="download(file)">
                                        {{ t('assistant.fileDownload') }}
                                    </button>
                                    <button type="button" class="file__action" @click="detach(file)">
                                        {{ t('assistant.fileRemove') }}
                                    </button>
                                </span>
                            </div>

                            <!--
                                A sentence only where there is something to say. A file that
                                was read says so by being readable; a scan with no text layer,
                                or one whose words came out of a picture, has to say it in
                                words, because silence reads as success.
                            -->
                            <p v-if="!file.readable || file.recognition" class="file__detail">{{ file.detail }}</p>

                            <p v-for="(warning, i) in file.warnings" :key="i" class="file__warning">
                                {{ warning }}
                            </p>
                            <PageCertainty v-if="file.recognition" :recognition="file.recognition" />
                        </li>
                    </ul>
                </section>

                <form
                    class="composer"
                    :class="{ 'composer--drop': dragging }"
                    @submit.prevent="ask"
                    @dragover.prevent="dragging = canAttach"
                    @dragleave="dragging = false"
                    @drop.prevent="onDrop"
                >
                    <label class="sr-only" for="assistant-question">{{ t('assistant.ask') }}</label>
                    <textarea
                        id="assistant-question"
                        v-model="question"
                        class="composer__input"
                        rows="2"
                        maxlength="4000"
                        :placeholder="dragging ? t('assistant.dropHere') : t('assistant.placeholder')"
                        :disabled="sending || notReady"
                        @keydown.enter.exact.prevent="ask"
                    ></textarea>

                    <!--
                        The picker is driven by the server's own list of accepted extensions,
                        so the dialogue offers exactly what will be accepted. It is a hint,
                        not the gate: the gate reads the bytes.
                    -->
                    <input
                        ref="picker"
                        type="file"
                        class="sr-only"
                        multiple
                        :accept="accepts.join(',')"
                        @change="onPicked"
                    />

                    <UiButton
                        variant="ghost"
                        type="button"
                        :loading="uploading"
                        :disabled="!canAttach"
                        :title="t('assistant.attachHint', { types: accepts.join(' '), mb: maxMegabytes })"
                        @click="choose"
                    >
                        <UiIcon name="attach" :size="16" />
                        <span class="sr-only">{{ t('assistant.attach') }}</span>
                    </UiButton>

                    <!--
                        The microphone. Offered only when the browser can record *and* the
                        owner's gateway has a model approved to hear confidential audio: a
                        button that is always there and always refuses is worse than none.
                    -->
                    <UiButton
                        v-if="canListen"
                        variant="ghost"
                        type="button"
                        :loading="dictation.transcribing.value"
                        :title="t('assistant.speakHint')"
                        @click="dictation.listen()"
                    >
                        <UiIcon name="microphone" :size="16" />
                        <span class="sr-only">{{ t('assistant.speak') }}</span>
                    </UiButton>

                    <UiButton
                        type="submit"
                        :loading="sending"
                        :disabled="question.trim().length < 2 || notReady"
                    >
                        {{ t('assistant.send') }}
                    </UiButton>
                </form>

                <DictationNote :dictation="dictation" />

                <p class="caution">{{ t('assistant.caution') }}</p>
                <p v-if="voiceBlocker" class="caution">{{ voiceBlocker }}</p>
                <p v-if="strategyAt" class="caution"><OpenableLink :to="strategyAt" class="strategy">{{ t('strategy.cso.goOnThere') }}</OpenableLink></p>

                <div v-if="current" class="chat__actions">
                    <UiButton variant="ghost" size="sm" @click="remove(current.id)">
                        {{ t('assistant.delete') }}
                    </UiButton>
                </div>
            </section>
        </div>
    </PageBody>
</template>

<style scoped>
.assistant {
    display: grid;
    /*
     * `minmax(0, 1fr)`, not `1fr`: a grid track's default minimum is the content's own
     * minimum width, so a long answer or a wide table pushed the chat column past its track
     * and the prose rendered underneath the conversation rail. The same reason `.chat` and
     * `.rail__item-title` below carry `min-width: 0`.
     */
    grid-template-columns: 15rem minmax(0, 1fr);
    gap: var(--space-4);
    align-items: start;
}

@media (max-width: 56rem) {
    .assistant {
        grid-template-columns: 1fr;
    }

    .rail {
        order: 2;
    }
}

.rail {
    border: 1px solid var(--border);
    border-radius: var(--corner-inner);
    padding: var(--space-3);
}

.rail__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2);
    margin-bottom: var(--space-2);
}

.rail__title {
    margin: 0;
    font-size: var(--type-1);
    color: var(--text-muted);
    font-weight: 500;
}

.rail__empty {
    margin: 0;
    color: var(--text-muted);
    font-size: var(--type-1);
}

.rail__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    /*
     * One column that is allowed to be narrower than its content. A grid item's default
     * minimum is its content's minimum width, so without this a conversation titled with a
     * long question stretched the row past the rail and ran across the answer beside it —
     * `text-overflow: ellipsis` on the label inside never got the chance to apply.
     */
    grid-template-columns: minmax(0, 1fr);
    gap: var(--space-1);
}

.rail__item {
    min-width: 0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2);
    width: 100%;
    padding: var(--space-2) var(--space-2);
    border: 0;
    border-radius: var(--corner-mark);
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: var(--type-1);
    text-align: start;
    cursor: pointer;
}

.rail__item:hover,
.rail__item:focus-visible {
    background: var(--surface-sunken);
}

.rail__item--on {
    background: var(--surface-raised);
    font-weight: 500;
}

.rail__item-title {
    flex: 1 1 0;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rail__item-end { flex: 1 0 100%; color: var(--text-muted); font-size: var(--type-0); line-height: var(--leading-body); }
.rail__item-meta {
    color: var(--text-muted);
    font-size: var(--type-0);
    font-variant-numeric: tabular-nums;
}

.chat {
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
    min-width: 0;
    /* A readable measure. Prose set across a 1600px column is not read, it is scanned past. */
    max-width: 58rem;
}

/*
 * The page scrolls, not a panel inside it.
 *
 * An inner scroll region would keep the composer in view, and would also mean that a printed
 * page, an exported view or a full-page capture shows one screenful of a long conversation
 * and nothing else. The turns are the content; they scroll with everything else.
 */
.thread {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    min-width: 0;
}

.opener {
    padding: var(--space-6) 0;
}

.opener__title {
    margin: 0 0 var(--space-2);
    font-size: var(--type-4);
}

.opener__body {
    margin: 0 0 var(--space-4);
    max-width: 60ch;
    color: var(--text-muted);
    line-height: var(--leading-body);
}

.strategy { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); }

.opener__examples {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
    max-width: 34rem;
}

.example {
    width: 100%;
    padding: var(--space-2) var(--space-3);
    border: 1px solid var(--border);
    border-radius: var(--corner-mark);
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: var(--type-1);
    text-align: start;
    cursor: pointer;
}

.example:hover,
.example:focus-visible {
    border-color: var(--brand-500, currentColor);
}

.withheld {
    margin: 0;
    padding: var(--space-2) var(--space-3);
    border-inline-start: 2px solid var(--warning-text);
    color: var(--text-muted);
    font-size: var(--type-1);
}

.composer {
    display: flex;
    gap: var(--space-2);
    align-items: flex-end;
    padding-top: var(--space-3);
    border-top: 1px solid var(--border);
}

/* While a file is over the composer, the whole strip says so and the placeholder changes. */
.composer--drop {
    border-top-color: var(--brand-500);
    background: var(--brand-50);
}

/*
 * Files on the conversation.
 *
 * A bounded region with one quiet heading, as the design standard asks: the rows belong to one
 * question — which files is this about — and a divider above them beats a gap between cards.
 */
.files {
    padding-top: var(--space-3);
    border-top: 1px solid var(--border);
}

.files__title {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
    align-items: baseline;
    margin: 0 0 var(--space-2);
    font-size: var(--type-1);
    font-weight: 500;
}

.files__hint {
    color: var(--text-muted);
    font-size: var(--type-0);
    font-weight: 400;
}

.files__list {
    display: grid;
    gap: var(--space-2);
    margin: 0;
    padding: 0;
    list-style: none;
    /* Four files is the ceiling on a question and twenty on a conversation. A healthy file
       is one line, so the whole of a question's worth is visible without scrolling; past
       that the list scrolls rather than pushing the composer off the screen. */
    max-height: 17rem;
    overflow-y: auto;
}

/*
 * On a narrow screen a file row wraps onto two or three lines, so a fixed ceiling cuts the
 * last one in half — a clipped row reads as a rendering fault rather than as more to scroll.
 * Nothing here is pinned to the viewport: the page itself scrolls and the composer sits in
 * the flow below, so letting the list run to its full height costs a longer page and no lost
 * control. This has to come after the rule it relaxes, not up with the other narrow-screen
 * rules, or the later plain selector wins on source order and the ceiling stays.
 */
@media (max-width: 56rem) {
    .files__list {
        max-height: none;
        overflow-y: visible;
    }
}

.file {
    padding: var(--space-2) var(--space-3);
    border: 1px solid var(--border);
    border-radius: var(--corner-mark);
    /* The structural marker, on the logical start edge so it mirrors with the page. */
    border-inline-start-width: 3px;
    border-inline-start-color: var(--border);
}

.file--carried {
    border-inline-start-color: var(--brand-500);
}

.file--unread {
    border-inline-start-color: var(--warning);
}

.file__row {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-3);
    align-items: baseline;
}

.file__pick {
    display: flex;
    gap: var(--space-2);
    align-items: baseline;
    cursor: pointer;
    font-size: var(--type-1);
}

.file__pick input:disabled {
    cursor: not-allowed;
}

.file__name {
    font-weight: 500;
    overflow-wrap: anywhere;
}

.file__meta {
    margin-inline-start: auto;
    color: var(--text-muted);
    font-size: var(--type-0);
    /* Figures that can change between files must not shift width between rows. */
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.file__detail {
    margin: var(--space-1) 0 0;
    color: var(--text-muted);
    font-size: var(--type-0);
    line-height: var(--leading-body);
}

.file__warning {
    margin: var(--space-1) 0 0;
    /* The readable value of the pair, not the fill: a warning sentence is body text and
       #f59e0b on white does not measure 4.5:1. */
    color: var(--warning-text);
    font-size: var(--type-0);
    line-height: var(--leading-body);
}

.file__actions {
    display: flex;
    gap: var(--space-3);
    margin: var(--space-2) 0 0;
}

.file__action {
    padding: 0;
    border: 0;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: var(--type-0);
    text-decoration: underline;
    cursor: pointer;
}

.file__action:hover,
.file__action:focus-visible {
    color: var(--text);
}

/*
 * A disabled control has to look disabled. Without this the composer on an assistant that is
 * not switched on was indistinguishable from a working one: the banner above said so, and
 * the box below invited a question anyway.
 */
.composer__input:disabled,
.example:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.composer__input {
    flex: 1;
    padding: var(--space-2) var(--space-3);
    border: 1px solid var(--border);
    border-radius: var(--corner-mark);
    background: transparent;
    color: inherit;
    font: inherit;
    line-height: var(--leading-body);
    resize: vertical;
}
.composer__input::placeholder { color: var(--text-subtle); }

.caution {
    margin: 0;
    color: var(--text-muted);
    font-size: var(--type-0);
}

.chat__actions {
    display: flex;
    justify-content: flex-end;
}
</style>

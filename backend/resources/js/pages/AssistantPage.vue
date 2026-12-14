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
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import { ai, conversations as api } from '../api/endpoints.js';
import { saveResponse } from '../lib/download.js';
import { canRecord, canSpeak, elapsed, record, recordingName, speak, spokenText, stopSpeaking } from '../lib/voice.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t, tn, locale } = useI18n();
const ui = useUiStore();

const status = ref(null);
const list = ref([]);
const current = ref(null);
const messages = ref([]);
const question = ref('');
const sending = ref(false);
const loading = ref(true);
const failed = ref(false);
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
const listening = ref(false);
const transcribing = ref(false);
const level = ref(0);
const spokenSeconds = ref(0);
// Set after any transcript, because the caution — read it before you ask — applies to every
// one of them, not only to the ones where the model also heard the wrong language.
const transcribed = ref(false);
const heardAs = ref(null);
const speaking = ref(null);
const recorder = ref(null);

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
    && !sending.value
    && !transcribing.value);

/** Why the microphone is not there, when it is not. Said once, under the composer. */
const voiceBlocker = computed(() => {
    if (!ready.value || limits.value === null) return null;
    if (!canRecord()) return t('assistant.speakNoMicrophone');
    if (limits.value?.voice?.input !== true) return t('assistant.speakUnavailable');

    return null;
});

const canReadAloud = computed(() => canSpeak() && limits.value?.voice?.output !== false);

const recordingClock = computed(() => elapsed(spokenSeconds.value));

/*
 * The language the model reported, made presentable.
 *
 * Whisper answers `verbose_json` with a full name in English — "arabic", "english" — and
 * "Heard as arabic" mid-sentence reads as a typo. The first letter is raised and the whole
 * run is isolated, because it is a foreign token inside a sentence that may run the other
 * way. Nothing about the value itself is changed: this is a display, not a claim.
 */
const heardLanguage = computed(() => {
    const said = String(heardAs.value ?? '');

    return said ? `\u2068${said.charAt(0).toUpperCase()}${said.slice(1)}\u2069` : '';
});

/** Start recording, having asked for the microphone. */
async function listen() {
    if (!canListen.value) return;

    transcribed.value = false;
    heardAs.value = null;
    spokenSeconds.value = 0;
    level.value = 0;

    try {
        recorder.value = await record({
            maxSeconds: limits.value?.voice?.max_seconds ?? 120,
            onLevel: (value) => { level.value = value; },
            onTick: (seconds) => {
                spokenSeconds.value = seconds;
                // The recorder stops itself at the ceiling; this is the screen catching up.
                if (seconds >= (limits.value?.voice?.max_seconds ?? 120)) stopListening();
            },
        });
        listening.value = true;
    } catch (error) {
        recorder.value = null;
        ui.toast(
            error?.name === 'NotAllowedError' || error?.name === 'SecurityError'
                ? t('assistant.speakDenied')
                : t('assistant.speakNoMicrophone'),
            'warning',
        );
    }
}

/** Stop, upload, and put the words in the composer for the reader to check. */
async function stopListening() {
    const handle = recorder.value;
    if (!handle) return;

    recorder.value = null;
    listening.value = false;
    level.value = 0;

    let recording;

    try {
        recording = await handle.stop();
    } catch {
        ui.toast(t('assistant.speakFailed'), 'warning');
        return;
    }

    if (!recording?.blob?.size) {
        ui.toast(t('assistant.speakFailed'), 'warning');
        return;
    }

    transcribing.value = true;

    try {
        const body = await api.transcribe(recording.blob, recordingName(recording.extension), {
            language: locale.value,
            seconds: recording.seconds,
        });

        const heard = String(body.data?.text ?? '').trim();

        if (!heard) {
            ui.toast(t('assistant.speakFailed'), 'warning');
            return;
        }

        // Appended rather than replacing: a reader who typed half a question and then spoke
        // the rest should keep both.
        question.value = question.value.trim() ? `${question.value.trim()} ${heard}` : heard;

        // Said only when the model heard a different language from the one asked for, because
        // that is the reader's clue that it misheard the whole thing.
        const reported = String(body.data?.language ?? '').toLowerCase();
        const wanted = locale.value === 'ar' ? 'ar' : 'en';

        transcribed.value = true;
        heardAs.value = reported && !reported.startsWith(wanted) ? body.data.language : null;
    } catch (error) {
        ui.toast(
            error?.body?.errors?.recording?.[0] ?? error?.body?.message ?? t('assistant.speakFailed'),
            'warning',
        );
    } finally {
        transcribing.value = false;
    }
}

/** Throw the recording away. Nothing is uploaded and nothing reaches the composer. */
async function cancelListening() {
    const handle = recorder.value;
    recorder.value = null;
    listening.value = false;
    level.value = 0;
    spokenSeconds.value = 0;
    await handle?.cancel();
}

/**
 * Is there anything to read aloud on this turn?
 *
 * An answer, on a browser with a voice, that has prose or figures in it. An answer that is
 * only a table has nothing worth hearing — the rows are on the screen the reader is looking
 * at — so the control is absent rather than present and silent.
 */
function sayable(message) {
    return canReadAloud.value && message.role !== 'user' && spokenText(message.blocks).length > 0;
}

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
            ui.toast(
                error?.body?.errors?.file?.[0] ?? error?.body?.message ?? t('assistant.attachFailed'),
                'danger',
            );
        }
    }

    uploading.value = false;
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

    return parts.filter(Boolean).join(' · ');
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

async function loadList() {
    try {
        list.value = (await api.list()).data ?? [];
    } catch {
        list.value = [];
    }
}

async function open(id) {
    if (!id) return;
    // Whatever was being read aloud belonged to the conversation being left.
    stopSpeaking();
    speaking.value = null;
    transcribed.value = false;
    heardAs.value = null;
    loading.value = true;
    failed.value = false;

    try {
        const body = await api.show(id);
        current.value = body.data;
        messages.value = body.data.messages ?? [];
        withheld.value = body.meta?.withheld ?? 0;
        files.value = body.data.attachments ?? [];
        // Nothing is carried by opening a conversation: the reader chooses, per question,
        // which of its files they are asking about.
        carried.value = [];
        await scroll();
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

function startNew() {
    current.value = null;
    messages.value = [];
    withheld.value = 0;
    question.value = '';
    files.value = [];
    carried.value = [];
    transcribed.value = false;
    heardAs.value = null;
    stopSpeaking();
    speaking.value = null;
}

async function ask() {
    const asked = question.value.trim();
    if (asked.length < 2 || sending.value) return;

    sending.value = true;

    // Shown immediately as the reader's own words. Replaced by the stored turn on the reply,
    // so a question that fails to send does not sit on screen looking answered.
    messages.value = [
        ...messages.value,
        { id: 'pending', role: 'user', state: 'answered', content: asked, blocks: [], sources: [] },
    ];
    question.value = '';
    // The transcript has been read and asked, so the caution has done its job.
    transcribed.value = false;
    heardAs.value = null;
    await scroll();

    try {
        const body = await api.ask({
            question: asked,
            ...(current.value ? { conversation_id: current.value.id } : {}),
            ...(carried.value.length ? { attachment_ids: carried.value } : {}),
        });

        current.value = body.data.conversation;
        messages.value = [
            ...messages.value.filter((m) => m.id !== 'pending'),
            { id: `q-${body.data.message.id}`, role: 'user', state: 'answered', content: asked, blocks: [], sources: [] },
            body.data.message,
        ];
        // The question has been asked; the files stay on the conversation and stop being
        // carried, so the next question is not silently about them too.
        carried.value = [];
        await loadList();
        await scroll();
    } catch (error) {
        messages.value = messages.value.filter((m) => m.id !== 'pending');
        question.value = asked;
        ui.toast(error?.body?.message ?? t('assistant.failed'), 'danger');
    } finally {
        sending.value = false;
    }
}

async function remove(id) {
    // Asked first. The turns go with the conversation and no endpoint returns them: there
    // is no archive behind this, which is the point of it and the reason for the question.
    if (!window.confirm(t('assistant.deleteAsk'))) return;

    try {
        await api.remove(id);
        if (current.value?.id === id) startNew();
        await loadList();
        ui.toast(t('assistant.deleted'), 'positive');
    } catch {
        ui.toast(t('assistant.failed'), 'danger');
    }
}

/** Bring the newest turn into view after it lands. */
async function scroll() {
    await nextTick();

    const last = thread.value?.lastElementChild;

    if (last instanceof HTMLElement) {
        last.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }
}

function noteTone(block) {
    return block.tone === 'warning' ? 'warning' : 'info';
}

/**
 * A citation is only followed when it names a path inside this application.
 *
 * The server builds every source, so this is belt and braces rather than the defence — but
 * it is the one line that keeps a stored `href` from ever becoming an outbound link.
 */
function internal(href) {
    return typeof href === 'string' && href.startsWith('/') && !href.startsWith('//');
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
});

/*
 * Leave nothing running. A voice still reading an answer the reader has navigated away from,
 * or a microphone still live on a page nobody is looking at, are both defects — and the second
 * one leaves the browser's own recording indicator lit, which tells the reader they are being
 * listened to when they are not.
 */
onUnmounted(() => {
    stopSpeaking();
    recorder.value?.cancel();
});

watch(locale, loadStatus);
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

                <p v-if="!list.length" class="rail__empty">{{ t('assistant.noConversations') }}</p>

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
                            <span class="rail__item-title" dir="auto">
                                {{ item.title || t('assistant.untitled') }}
                            </span>
                            <span class="rail__item-meta">{{ item.message_count }}</span>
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

                <div ref="thread" class="thread">
                    <StateBlock v-if="loading" state="loading" :rows="3" />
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
                    </div>

                    <template v-else>
                        <p v-if="withheld" class="withheld">{{ tn('assistant.withheld', withheld, { n: withheld }) }}</p>

                        <article
                            v-for="message in messages"
                            :key="message.id"
                            class="turn"
                            :class="`turn--${message.role}`"
                        >
                            <!-- The reader's own words, as text. -->
                            <!--
                        `dir="auto"` on every piece of text in a turn. The interface language
                        and the language of the conversation are not the same choice: an owner
                        reading an Arabic dashboard may ask in English, and a sentence set
                        against its own direction puts its full stop at the wrong end.
                    -->
                    <p v-if="message.role === 'user'" class="turn__asked" dir="auto">{{ message.content }}</p>

                    <!--
                        Which files a question was about, on the question. Without this a
                        reader scrolling back through a conversation cannot tell whether an
                        answer was drawn from the ledger alone or from a document someone
                        sent in, and the two carry very different weight.
                    -->
                    <p
                        v-if="message.role === 'user' && message.attachments?.length"
                        class="turn__files"
                    >
                        <span
                            v-for="file in message.attachments"
                            :key="file.id"
                            class="turn__file"
                            :class="{ 'turn__file--unread': !file.readable }"
                            dir="auto"
                        >
                            <UiIcon name="attach" :size="13" />{{ file.name }}
                        </span>
                    </p>

                            <!--
                                A condition of its own, not `v-else`. As the else of the
                                attachments block above, this rendered for every question
                                that carried no file — invisibly, until the footer gained a
                                control and a speaker button appeared under a reader's own
                                words.
                            -->
                            <div v-if="message.role !== 'user'" class="turn__answer">
                                <!--
                                    Drawn by type, never interpreted. A block the client does not
                                    recognise is skipped rather than guessed at.
                                -->
                                <template v-for="(block, i) in message.blocks" :key="i">
                                    <p v-if="block.type === 'paragraph'" class="block-p" dir="auto">
                                        {{ block.text }}
                                    </p>

                                    <ul v-else-if="block.type === 'list'" class="block-list" dir="auto">
                                        <li v-for="(line, j) in block.items" :key="j">{{ line }}</li>
                                    </ul>

                                    <dl v-else-if="block.type === 'figures'" class="block-figures">
                                        <div v-for="(figure, j) in block.items" :key="j" class="block-figures__pair">
                                            <dt>{{ figure.label }}</dt>
                                            <dd dir="ltr">{{ figure.value }}</dd>
                                        </div>
                                    </dl>

                                    <div v-else-if="block.type === 'table'" class="block-table-wrap">
                                        <!--
                                            Rows the engine measured, drawn against the columns
                                            the metric registry named. Read by key, never by
                                            position: a column the client does not know about
                                            is simply not drawn.
                                        -->
                                        <table class="block-table">
                                            <thead>
                                                <tr>
                                                    <th v-for="column in block.columns" :key="column.key">
                                                        {{ column.label }}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="(row, j) in block.rows" :key="j">
                                                    <!--
                                                        A measured column is set left-to-right
                                                        and aligned to the end of the cell
                                                        whichever way the page runs: without
                                                        the isolation a minus sign or a
                                                        currency code jumps to the wrong end
                                                        of an Arabic row.
                                                    -->
                                                    <td
                                                        v-for="column in block.columns"
                                                        :key="column.key"
                                                        :class="{ 'block-table__num': column.kind === 'metric' }"
                                                    >
                                                        <!--
                                                            `dir` on the span, not the cell: a
                                                            cell marked `auto` takes the
                                                            direction of its own text, and an
                                                            Arabic customer name then aligns
                                                            against the opposite edge from the
                                                            Latin one above it. The column
                                                            should line up with the page; only
                                                            the text inside needs isolating.
                                                        -->
                                                        <span dir="auto">{{ row[column.key] }}</span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <p
                                            v-if="block.total_rows > block.rows.length"
                                            class="block-table__note"
                                        >
                                            {{ tn('assistant.tableTruncated', block.total_rows, {
                                                shown: block.rows.length,
                                                total: block.total_rows,
                                            }) }}
                                        </p>
                                    </div>

                                    <AlertBanner
                                        v-else-if="block.type === 'note'"
                                        :tone="noteTone(block)"
                                        :body="block.text"
                                    />
                                </template>

                                <!-- Citations the application built from records it read. -->
                                <ul v-if="message.sources && message.sources.length" class="sources">
                                    <li v-for="(source, i) in message.sources" :key="i">
                                        <router-link
                                            v-if="internal(source.href)"
                                            :to="source.href"
                                            class="sources__item sources__item--link"
                                        >
                                            <UiIcon name="link" :size="12" />
                                            <span dir="auto">{{ source.label }}</span>
                                        </router-link>
                                        <span v-else class="sources__item" dir="auto">{{ source.label }}</span>
                                    </li>
                                </ul>

                                <p v-if="message.model || message.tool_calls || sayable(message)" class="turn__foot">
                                    <StatusChip
                                        v-if="message.state === 'refused'"
                                        tone="warning"
                                        :label="t('assistant.refused')"
                                    />
                                    <span v-if="message.tool_calls">
                                        {{ tn('assistant.lookups', message.tool_calls, { n: message.tool_calls }) }}
                                    </span>
                                    <span v-if="message.model">{{ message.model }}</span>

                                    <!--
                                        Read aloud, on this device. No model, no network, no
                                        approval: `speechSynthesis` reads text already on the
                                        screen. The prose and the figures are read; the table
                                        is not, because twelve rows of numbers with no column
                                        names, spoken, is worse than silence.
                                    -->
                                    <button
                                        v-if="sayable(message)"
                                        type="button"
                                        class="turn__speak"
                                        :class="{ 'turn__speak--on': speaking === message.id }"
                                        :title="speaking === message.id ? t('assistant.readAloudStop') : t('assistant.readAloud')"
                                        @click="readAloud(message)"
                                    >
                                        <UiIcon :name="speaking === message.id ? 'close' : 'speaker'" :size="13" />
                                        <span class="sr-only">
                                            {{ speaking === message.id ? t('assistant.readAloudStop') : t('assistant.readAloud') }}
                                        </span>
                                    </button>
                                </p>
                            </div>
                        </article>
                    </template>
                </div>

                <!--
                    Files on this conversation.

                    Each row says what happened to its file in a sentence, not in a colour. A
                    scan that could not be read is not a file with a warning icon on it — it is
                    a file that says Premier has no text recognition, so nothing in it was
                    read. A reader not told that will assume the answer covers the invoice.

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
                                    <span class="file__name" dir="auto">{{ file.name }}</span>
                                </label>

                                <span class="file__meta">{{ fileRead(file) }}</span>

                                <span class="file__actions">
                                    <button
                                        v-if="file.state !== 'withheld'"
                                        type="button"
                                        class="file__action"
                                        @click="download(file)"
                                    >
                                        {{ t('assistant.fileDownload') }}
                                    </button>
                                    <button type="button" class="file__action" @click="detach(file)">
                                        {{ t('assistant.fileRemove') }}
                                    </button>
                                </span>
                            </div>

                            <!--
                                A sentence only where there is something to say. A file that
                                was read says so by being readable; a scan with no text layer
                                has to say it in words, because silence reads as success.
                            -->
                            <p v-if="!file.readable" class="file__detail">{{ file.detail }}</p>

                            <p v-for="(warning, i) in file.warnings" :key="i" class="file__warning">
                                {{ warning }}
                            </p>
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
                        :loading="transcribing"
                        :title="t('assistant.speakHint')"
                        @click="listen"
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

                <!--
                    While the microphone is live the screen says so, in words, with a clock and
                    a meter that moves. §33 asks for a recording indicator; one that does not
                    move is indistinguishable from a recording that is not happening, and a
                    reader has to be able to tell at a glance that they are being listened to.
                -->
                <div v-if="listening" class="listening" role="status" aria-live="polite">
                    <span class="listening__dot" aria-hidden="true"></span>
                    <span class="listening__label">{{ t('assistant.recording') }}</span>
                    <span class="listening__clock" dir="ltr">{{ recordingClock }}</span>
                    <span class="listening__meter" aria-hidden="true">
                        <span class="listening__fill" :style="{ transform: `scaleX(${Math.max(0.04, level)})` }"></span>
                    </span>
                    <UiButton variant="ghost" size="sm" type="button" @click="cancelListening">
                        {{ t('assistant.recordingCancel') }}
                    </UiButton>
                    <!--
                        Stopping lives here, in the strip, rather than back on the microphone
                        in the composer. One recording, one place to end it: a reader looking
                        at a red bar that says they are being listened to should not have to
                        find the control somewhere else.
                    -->
                    <UiButton size="sm" type="button" @click="stopListening">
                        {{ t('assistant.recordingStop') }}
                    </UiButton>
                </div>

                <p v-else-if="transcribing" class="listening" role="status" aria-live="polite">
                    {{ t('assistant.transcribing') }}
                </p>

                <!--
                    Said after a transcript arrives, because the words in the box were not
                    typed by the reader and a mis-heard customer name would otherwise be asked
                    about with full confidence.
                -->
                <p v-else-if="transcribed" class="listening" :class="{ 'listening--heard': heardAs !== null }">
                    <template v-if="heardAs !== null">
                        {{ t('assistant.transcribedOther', { language: heardLanguage }) }}
                    </template>
                    {{ t('assistant.transcribed') }}
                </p>

                <p class="caution">{{ t('assistant.caution') }}</p>
                <p v-if="voiceBlocker" class="caution">{{ voiceBlocker }}</p>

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
    gap: 1rem;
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
    border-radius: 0.5rem;
    padding: 0.75rem;
}

.rail__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
}

.rail__title {
    margin: 0;
    font-size: 0.8125rem;
    color: var(--text-muted);
    font-weight: 600;
}

.rail__empty {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.8125rem;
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
    gap: 0.125rem;
}

.rail__item {
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    width: 100%;
    padding: 0.4375rem 0.5rem;
    border: 0;
    border-radius: 0.375rem;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 0.8125rem;
    text-align: start;
    cursor: pointer;
}

.rail__item:hover,
.rail__item:focus-visible {
    background: var(--surface-2, rgba(127, 127, 127, 0.08));
}

.rail__item--on {
    background: var(--surface-2, rgba(127, 127, 127, 0.12));
    font-weight: 600;
}

.rail__item-title {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rail__item-meta {
    color: var(--text-muted);
    font-size: 0.6875rem;
    font-variant-numeric: tabular-nums;
}

.chat {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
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
    gap: 1rem;
    min-width: 0;
}

.opener {
    padding: 2rem 0;
}

.opener__title {
    margin: 0 0 0.375rem;
    font-size: 1.375rem;
}

.opener__body {
    margin: 0 0 1.25rem;
    max-width: 60ch;
    color: var(--text-muted);
    line-height: 1.6;
}

.opener__examples {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 0.375rem;
    max-width: 34rem;
}

.example {
    width: 100%;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 0.875rem;
    text-align: start;
    cursor: pointer;
}

.example:hover,
.example:focus-visible {
    border-color: var(--brand-500, currentColor);
}

.withheld {
    margin: 0;
    padding: 0.5rem 0.75rem;
    border-inline-start: 2px solid var(--warning-text);
    color: var(--text-muted);
    font-size: 0.8125rem;
}

/*
 * A column, not a row: the question and the files it carried are two lines, both aligned to
 * the end of the thread. As a row the file names landed beside the bubble instead of under
 * it, and in Arabic they landed at the opposite edge from it.
 */
.turn--user {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
}

.turn__asked {
    margin: 0;
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    background: var(--surface-2, rgba(127, 127, 127, 0.1));
    max-width: 85%;
    line-height: 1.55;
}

.turn__answer {
    display: grid;
    gap: 0.625rem;
    max-width: 48rem;
}

.block-p {
    margin: 0;
    line-height: 1.65;
    font-variant-numeric: tabular-nums;
}

.block-list {
    margin: 0;
    padding-inline-start: 1.25rem;
    line-height: 1.65;
    font-variant-numeric: tabular-nums;
}

.block-figures {
    display: flex;
    flex-wrap: wrap;
    gap: 0.625rem 1.5rem;
    margin: 0;
    padding: 0.625rem 0;
    border-block: 1px solid var(--border);
}

.block-figures__pair {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
}

.block-figures dt {
    font-size: 0.6875rem;
    color: var(--text-muted);
}

.block-figures dd {
    margin: 0;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.block-table-wrap {
    overflow-x: auto;
}

.block-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.block-table th,
.block-table td {
    padding: 0.375rem 0.625rem;
    border-bottom: 1px solid var(--border);
    text-align: start;
    font-variant-numeric: tabular-nums;
}

.block-table th {
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 600;
}

/* Specific enough to beat `.block-table td` above, which sets `text-align: start`. */
.block-table td.block-table__num {
    text-align: end;
}

.block-table td.block-table__num span {
    direction: ltr;
    unicode-bidi: isolate;
}

.block-table__note {
    margin: 0.375rem 0 0;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.sources {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 0.375rem;
}

.sources__item--link {
    color: inherit;
    text-decoration: none;
}

.sources__item--link:hover,
.sources__item--link:focus-visible {
    border-color: var(--hero);
    color: var(--text);
}

.sources__item {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.1875rem 0.4375rem;
    border: 1px solid var(--border);
    border-radius: 0.25rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.turn__foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    margin: 0;
    color: var(--text-muted);
    font-size: 0.6875rem;
    font-variant-numeric: tabular-nums;
}

.composer {
    display: flex;
    gap: 0.5rem;
    align-items: flex-end;
    padding-top: 0.75rem;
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
    padding-top: 0.75rem;
    border-top: 1px solid var(--border);
}

.files__title {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: baseline;
    margin: 0 0 0.5rem;
    font-size: 0.8125rem;
    font-weight: 600;
}

.files__hint {
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 400;
}

.files__list {
    display: grid;
    gap: 0.5rem;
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
    padding: 0.5rem 0.625rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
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
    gap: 0.25rem 0.75rem;
    align-items: baseline;
}

.file__pick {
    display: flex;
    gap: 0.5rem;
    align-items: baseline;
    cursor: pointer;
    font-size: 0.875rem;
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
    font-size: 0.75rem;
    /* Figures that can change between files must not shift width between rows. */
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.file__detail {
    margin: 0.25rem 0 0;
    color: var(--text-muted);
    font-size: 0.75rem;
    line-height: 1.5;
}

/*
 * The files a question carried, under the question. Quiet by design — it is provenance, not
 * content — but present, because an answer drawn partly from a document someone sent in is
 * not the same claim as one drawn from the ledger alone.
 */
.turn__files {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.25rem 0.5rem;
    margin: 0.375rem 0 0;
}

.turn__file {
    display: inline-flex;
    gap: 0.25rem;
    align-items: center;
    color: var(--text-muted);
    font-size: 0.75rem;
    overflow-wrap: anywhere;
}

.turn__file--unread {
    color: var(--warning-text);
}

.file__warning {
    margin: 0.25rem 0 0;
    /* The readable value of the pair, not the fill: a warning sentence is body text and
       #f59e0b on white does not measure 4.5:1. */
    color: var(--warning-text);
    font-size: 0.75rem;
    line-height: 1.5;
}

.file__actions {
    display: flex;
    gap: 0.75rem;
    margin: 0.375rem 0 0;
}

.file__action {
    padding: 0;
    border: 0;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.75rem;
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
    padding: 0.5rem 0.625rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: transparent;
    color: inherit;
    font: inherit;
    line-height: 1.5;
    resize: vertical;
}

.caution {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.75rem;
}

/*
 * The recording indicator.
 *
 * Tinted with `--danger` rather than the brand colour, because every recorder the reader has
 * ever used is red while it is listening, and this is the one place in the interface where
 * borrowing a convention is better than being consistent with the rest of it.
 */
.listening {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    margin: 0;
    padding: 0.4375rem 0.75rem;
    border: 1px solid var(--danger);
    border-radius: 0.625rem;
    background: var(--danger-tint);
    color: var(--danger-text);
    font-size: 0.8125rem;
}

.listening--heard {
    border-color: var(--warning);
    background: var(--warning-tint);
    color: var(--warning-text);
}

.listening__dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 50%;
    background: var(--danger);
    animation: listening-pulse 1.1s ease-in-out infinite;
}

.listening__label {
    font-weight: 600;
}

.listening__clock {
    font-variant-numeric: tabular-nums;
}

/*
 * The meter. Scaled rather than resized so it is a compositor transform, not a layout pass:
 * this runs on every animation frame while the microphone is live.
 */
.listening__meter {
    flex: 1;
    min-width: 2.5rem;
    height: 0.25rem;
    border-radius: 0.125rem;
    background: color-mix(in srgb, var(--danger) 22%, transparent);
    overflow: hidden;
}

/*
 * `transform-origin` has no logical keyword — `inline-start` is not a value, and a browser
 * that is handed one falls back to the centre, which grows the meter outward from its middle
 * in both directions. So the origin is written for each direction instead, and the Arabic
 * meter fills from the right as the reader expects.
 */
.listening__fill {
    display: block;
    width: 100%;
    height: 100%;
    border-radius: 0.125rem;
    background: var(--danger);
    transform-origin: left center;
    transition: transform 90ms linear;
}

[dir='rtl'] .listening__fill {
    transform-origin: right center;
}

@keyframes listening-pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.25; }
}

/*
 * A pulsing dot and a sliding meter are exactly what `prefers-reduced-motion` is for. The
 * indicator still has to say it is recording, so the dot stays and stops moving.
 */
@media (prefers-reduced-motion: reduce) {
    .listening__dot { animation: none; }
    .listening__fill { transition: none; }
}

/* Read aloud, in the answer's own footer, quiet until it is doing something. */
.turn__speak {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.1875rem;
    border: 0;
    border-radius: 0.3125rem;
    background: none;
    color: var(--text-subtle);
    cursor: pointer;
}

.turn__speak:hover {
    color: var(--text);
    background: var(--surface-sunken, var(--brand-50));
}

.turn__speak--on {
    color: var(--brand-600);
    background: var(--brand-50);
}

.chat__actions {
    display: flex;
    justify-content: flex-end;
}
</style>

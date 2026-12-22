<script setup>
/*
 * The assistant, beside the screen — §42's "contextual side panel".
 *
 * The full page at /assistant is the place to hold a conversation. This is the place to ask
 * one question about the thing in front of you and read the answer without losing the figures
 * it is about, which is why it opens as a panel and not a route: navigating away and back is
 * exactly the cost it exists to remove.
 *
 * It is thinner than the page on purpose. No conversation list, no file tray, no voice
 * recording: a reader who wants those is one link away, and a panel that reproduced them would
 * be a second assistant to keep in step with the first. What it does have is the part that
 * only works here — the subject, and the actions that subject offers.
 *
 * Answers are drawn by `AnswerTurn`, the same component the page uses. There is one renderer
 * for the block vocabulary and it is not this file.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AlertBanner from './AlertBanner.vue';
import AnswerTurn from './AnswerTurn.vue';
import StateBlock from './StateBlock.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import { conversations as api } from '../api/endpoints.js';
import { capabilities, loadCapabilities } from '../lib/aiCapabilities.js';
import { askContext, intentLabel, intentsFor } from '../lib/askAbout.js';
import { reasonOf } from '../lib/refusals.js';
import { canSpeak, speak, spokenText, stopSpeaking } from '../lib/voice.js';
import { useFilterStore } from '../stores/filters.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t } = useI18n();
const ui = useUiStore();
const filters = useFilterStore();

const messages = ref([]);
const conversation = ref(null);
const question = ref('');
const sending = ref(false);
const speaking = ref(null);
const thread = ref(null);
const panel = ref(null);
const closer = ref(null);

const subject = computed(() => ui.askSubject);
const intents = computed(() => (subject.value ? intentsFor(capabilities.value, subject.value.kind) : []));
const canReadAloud = computed(() => canSpeak());

/*
 * The heading names what is on the screen behind the panel, in the page's own words.
 *
 * That is not the same claim as the chip on a question, which carries the label the server
 * read off the record. This one is the page's title; the chip is provenance. Keeping them
 * distinct is why the panel does not try to display the server's label before asking.
 */
const heading = computed(() => subject.value?.label ?? '');

/*
 * A new subject starts a new conversation.
 *
 * Carrying the thread from one record to the next would put the previous customer's figures
 * in the history of a question about this one — and the history is sent to the model.
 */
watch(subject, async (next, previous) => {
    if (!next) {
        stopSpeaking();
        speaking.value = null;

        return;
    }

    if (!previous || previous.kind !== next.kind || String(previous.id) !== String(next.id)) {
        messages.value = [];
        conversation.value = null;
        question.value = '';
    }

    await loadCapabilities();
    await nextTick();
    closer.value?.focus?.();
});

async function ask({ intent = null } = {}) {
    if (sending.value || !subject.value) return;

    const asked = question.value.trim();

    if (!intent && asked.length < 2) return;

    sending.value = true;

    const pending = intent ? intentLabel(capabilities.value, intent) : asked;

    messages.value = [
        ...messages.value,
        { id: 'pending', role: 'user', state: 'answered', content: pending, blocks: [], sources: [] },
    ];
    if (!intent) question.value = '';
    await scroll();

    try {
        const body = await api.ask({
            context: askContext(subject.value, filters.$state),
            ...(intent ? { intent } : { question: asked }),
            ...(conversation.value ? { conversation_id: conversation.value.id } : {}),
        });

        conversation.value = body.data.conversation;
        messages.value = [
            ...messages.value.filter((m) => m.id !== 'pending'),
            // The server's own record of the question, which carries the subject it resolved.
            { ...body.data.question, id: `q-${body.data.message.id}` },
            body.data.message,
        ];
        await scroll();
    } catch (error) {
        messages.value = messages.value.filter((m) => m.id !== 'pending');
        if (!intent) question.value = asked;
        ui.toast(reasonOf(error, t('assistant.failed')), 'danger');
    } finally {
        sending.value = false;
    }
}

function readAloud(message) {
    if (speaking.value === message.id) {
        stopSpeaking();
        speaking.value = null;

        return;
    }

    const words = spokenText(message.blocks);

    if (!words) return;

    speaking.value = speak(words, ui.locale) ? message.id : null;

    if (speaking.value === null) ui.toast(t('assistant.speakUnavailable'), 'warning');
}

async function scroll() {
    await nextTick();

    const last = thread.value?.lastElementChild;

    if (last instanceof HTMLElement) last.scrollIntoView({ behavior: 'smooth', block: 'end' });
}

function close() {
    stopSpeaking();
    speaking.value = null;
    ui.closeAsk();
}

/*
 * Escape closes it, and focus is kept inside while it is open.
 *
 * A panel laid over the page that leaves the tab order running through the figures behind it
 * strands a keyboard reader in content they cannot see.
 */
function onKeydown(event) {
    if (!subject.value) return;

    if (event.key === 'Escape') {
        event.stopPropagation();
        close();

        return;
    }

    if (event.key !== 'Tab' || !panel.value) return;

    const focusable = panel.value.querySelectorAll(
        'a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])',
    );

    if (focusable.length === 0) return;

    const first = focusable[0];
    const last = focusable[focusable.length - 1];

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

onBeforeUnmount(() => stopSpeaking());
</script>

<template>
    <!--
        `aria-hidden` is never set on the page behind: the panel is a complementary region, not
        a modal dialog. A reader may want to read a figure behind it while the answer is on
        screen, and on a desktop width the panel does not cover it.
    -->
    <aside
        v-if="subject"
        ref="panel"
        class="ask"
        :aria-label="t('ask.title')"
        @keydown="onKeydown"
    >
        <header class="ask__head">
            <div class="ask__who">
                <p class="ask__eyebrow">{{ t('ask.title') }}</p>
                <h2 class="ask__subject" dir="auto">{{ heading }}</h2>
            </div>

            <button
                ref="closer"
                type="button"
                class="ask__close"
                :aria-label="t('app.close')"
                @click="close"
            >
                <UiIcon name="close" :size="16" />
            </button>
        </header>

        <!--
            The actions this subject offers, as the server listed them. Text buttons in a row:
            each one is a sentence the server will write, so the label is the whole affordance
            and an icon beside it would be decoration.
        -->
        <div v-if="intents.length" class="ask__intents">
            <button
                v-for="intent in intents"
                :key="intent"
                type="button"
                class="ask__intent"
                :disabled="sending"
                @click="ask({ intent })"
            >
                {{ intentLabel(capabilities, intent) }}
            </button>
        </div>

        <div ref="thread" class="ask__thread">
            <StateBlock
                v-if="messages.length === 0 && !sending"
                state="empty"
                :retryable="false"
                :title="t('ask.emptyTitle')"
                :body="t('ask.emptyBody')"
            />

            <AnswerTurn
                v-for="message in messages"
                :key="message.id"
                :message="message"
                :speaking="speaking"
                :can-read-aloud="canReadAloud"
                @speak="readAloud"
            />

            <!--
                The assistant is working. The sweep says so without claiming a share of an
                answer that nobody has measured; the banner says it in words, which is what
                carries under reduced motion.
            -->
            <template v-if="sending">
                <AlertBanner tone="info" :body="t('ask.thinking')" />
                <div class="busy-bar" role="progressbar" :aria-label="t('ask.thinking')" />
            </template>
        </div>

        <form class="ask__composer" @submit.prevent="ask()">
            <label class="sr-only" for="ask-question">{{ t('ask.placeholder') }}</label>
            <textarea
                id="ask-question"
                v-model="question"
                class="ask__input"
                rows="2"
                :placeholder="t('ask.placeholder')"
                :disabled="sending"
                dir="auto"
                @keydown.enter.exact.prevent="ask()"
            />
            <UiButton
                type="submit"
                variant="primary"
                size="sm"
                :disabled="sending || question.trim().length < 2"
            >
                {{ t('assistant.send') }}
            </UiButton>
        </form>

        <!--
            The way out to the full conversation. A panel is the right place for one question;
            a thread, its files and its history belong on the page that keeps them.
        -->
        <p class="ask__more">
            <router-link to="/assistant" class="ask__link" @click="close">
                <UiIcon name="assistant" :size="13" />
                {{ t('ask.openFull') }}
            </router-link>
        </p>
    </aside>
</template>

<style scoped>
/*
 * A column fixed to the end edge of the viewport, under the top bar.
 *
 * `inset-inline-end` rather than `right`, so the panel opens on the left of an Arabic page
 * without a second rule — it is the end of the reading direction either way.
 */
.ask {
    position: fixed;
    inset-block: 0;
    inset-inline-end: 0;
    z-index: 60;
    width: min(26rem, 100vw);
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 1rem;
    background: var(--surface);
    border-inline-start: 1px solid var(--border);
    /* The one shadow on this screen: the panel really is above the page. */
    box-shadow: -8px 0 24px -16px var(--panel-shade);
    overflow: hidden;
}

.ask__close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.25rem;
    border: 0;
    border-radius: 0.3125rem;
    background: none;
    color: var(--text-muted);
    cursor: pointer;
}

.ask__close:hover {
    color: var(--text);
    background: var(--surface-sunken, var(--brand-50));
}

.ask__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.ask__who {
    min-width: 0;
}

.ask__eyebrow {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.ask__subject {
    margin: 0.125rem 0 0;
    font-size: 1rem;
    font-weight: 600;
    line-height: 1.35;
    /* A long product name wraps; it does not widen the panel or get an ellipsis, because the
       part that identifies one variant from another is usually at the end. */
    overflow-wrap: anywhere;
}

.ask__intents {
    display: flex;
    flex-wrap: wrap;
    gap: 0.375rem;
}

.ask__intent {
    padding: 0.3125rem 0.625rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 0.8125rem;
    cursor: pointer;
}

.ask__intent:hover:not(:disabled) {
    border-color: var(--hero);
    background: var(--surface-sunken, var(--brand-50));
}

.ask__intent:disabled {
    opacity: 0.55;
    cursor: default;
}

.ask__thread {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 0.875rem;
    padding-inline-end: 0.25rem;
}

.ask__composer {
    display: flex;
    align-items: flex-end;
    gap: 0.5rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--border);
}

.ask__input {
    flex: 1;
    min-width: 0;
    padding: 0.5rem 0.625rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 0.875rem;
    resize: none;
}

.ask__more {
    margin: 0;
    font-size: 0.8125rem;
}

.ask__link {
    display: inline-flex;
    align-items: center;
    gap: 0.3125rem;
    color: var(--text-muted);
    text-decoration: none;
}

.ask__link:hover,
.ask__link:focus-visible {
    color: var(--text);
}

/*
 * On a phone the panel is a sheet, not a column: a 26rem column on a 390px screen is the
 * whole screen with a seam down one edge, and the figures it is about are behind it anyway.
 * Leaving the top quarter uncovered keeps the page's own heading in view.
 */
@media (max-width: 640px) {
    .ask {
        inset-block: auto 0;
        inset-inline: 0;
        width: auto;
        max-height: 78vh;
        border-inline-start: 0;
        border-top: 1px solid var(--border);
        border-start-start-radius: 0.75rem;
        border-start-end-radius: 0.75rem;
        box-shadow: 0 -8px 24px -16px var(--panel-shade);
    }
}
</style>

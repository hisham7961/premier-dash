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
import { computed, nextTick, ref, watch } from 'vue';
import AlertBanner from './AlertBanner.vue';
import AnswerTurn from './AnswerTurn.vue';
import StateBlock from './StateBlock.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import { useAsking } from '../composables/useAsking.js';
import { keepTabInside } from '../lib/openDialogs.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t } = useI18n();
const ui = useUiStore();

const panel = ref(null);
const closer = ref(null);

const subject = computed(() => ui.askSubject);
const { messages, question, sending, speaking, thread, canReadAloud, offered, ask, readAloud, hush } = useAsking(subject);

/*
 * The heading names what is on the screen behind the panel, in the page's own words.
 *
 * That is not the same claim as the chip on a question, which carries the label the server
 * read off the record. This one is the page's title; the chip is provenance. Keeping them
 * distinct is why the panel does not try to display the server's label before asking.
 */
const heading = computed(() => subject.value?.label ?? '');

watch(subject, async (next) => {
    if (!next) return;

    await nextTick();
    closer.value?.focus?.();
});

function close() {
    hush();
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

    if (panel.value) keepTabInside(event, panel.value);
}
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
        <div v-if="offered.length" class="ask__intents">
            <button
                v-for="one in offered"
                :key="one.intent"
                type="button"
                class="ask__intent"
                :disabled="sending"
                @click="ask({ intent: one.intent })"
            >
                {{ one.label }}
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
    gap: var(--space-3);
    padding: var(--space-4);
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
    padding: var(--space-1);
    border: 0;
    border-radius: var(--corner-mark);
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
    gap: var(--space-3);
}

.ask__who {
    min-width: 0;
}

.ask__eyebrow {
    margin: 0;
    color: var(--text-muted);
    font-size: var(--type-0);
}

.ask__subject {
    margin: var(--space-1) 0 0;
    font-size: var(--type-2);
    font-weight: 500;
    line-height: var(--leading-head);
    /* A long product name wraps; it does not widen the panel or get an ellipsis, because the
       part that identifies one variant from another is usually at the end. */
    overflow-wrap: anywhere;
}

.ask__intents {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
}

.ask__intent {
    padding: var(--space-1) var(--space-3);
    border-radius: var(--corner-mark);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    cursor: pointer;
}

.ask__intent:hover:not(:disabled) {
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
    gap: var(--space-3);
    padding-inline-end: var(--space-1);
}

.ask__composer {
    display: flex;
    align-items: flex-end;
    gap: var(--space-2);
    padding-top: var(--space-3);
    border-top: 1px solid var(--border);
}

.ask__input {
    flex: 1;
    min-width: 0;
    padding: var(--space-2) var(--space-3);
    border-radius: var(--corner-mark);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    resize: none;
}
.ask__input::placeholder { color: var(--text-subtle); }

.ask__more {
    margin: 0;
    font-size: var(--type-1);
}

.ask__link {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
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
        border-start-start-radius: var(--corner-inner);
        border-start-end-radius: var(--corner-inner);
        box-shadow: 0 -8px 24px -16px var(--panel-shade);
    }
}
</style>

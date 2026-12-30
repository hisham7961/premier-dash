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
import AnswerTurn from './AnswerTurn.vue';
import ThinkingStream from './assistant/ThinkingStream.vue';
import StateBlock from './StateBlock.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import { useAsking } from '../composables/useAsking.js';
import { useNarrow } from '../composables/useNarrow.js';
import { keepTabInside } from '../lib/openDialogs.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t } = useI18n();
const ui = useUiStore();

const panel = ref(null);
const closer = ref(null);
/** In a hand the sheet covers the page, so it is a dialog: what lies beneath is out of reach until it is closed. */
const covers = useNarrow('row');
let cameFrom = null;

const subject = computed(() => ui.askSubject);
const { conversation, messages, question, sending, speaking, thread, canReadAloud, offered, ask, readAloud, hush } = useAsking(subject);

/*
 * The heading names what is on the screen behind the panel, in the page's own words.
 *
 * That is not the same claim as the chip on a question, which carries the label the server
 * read off the record. This one is the page's title; the chip is provenance. Keeping them
 * distinct is why the panel does not try to display the server's label before asking.
 */
const heading = computed(() => subject.value?.label ?? '');

watch(subject, async (next) => {
    if (!next) {
        if (cameFrom?.isConnected) cameFrom.focus();
        cameFrom = null;
        return;
    }

    if (!panel.value?.contains(document.activeElement)) cameFrom = document.activeElement;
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
        `aria-hidden` is never set on the page behind: beside a page the panel is a complementary region, not
        a modal dialog. A reader may want to read a figure behind it while the answer is on
        screen, and on a desktop width the panel does not cover it. On a phone it does, and is one.
    -->
    <div v-if="subject && covers" class="ask__veil" @click="close" />
    <aside
        v-if="subject"
        ref="panel"
        class="ask"
        :role="covers ? 'dialog' : null"
        :aria-modal="covers ? 'true' : null"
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
                <UiIcon name="close" :size="18" />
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
                answer that nobody has measured; the words under it are what
                carries under reduced motion.
            -->
<ThinkingStream v-if="sending" :label="t('ask.thinking')" />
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
                :dir="question ? 'auto' : null"
                @keydown.enter.exact.prevent="ask()"
            />
            <UiButton
                type="submit"
                variant="signal"
                size="sm"
                :disabled="sending || question.trim().length < 2"
            >
                {{ t('assistant.send') }}
            </UiButton>
        </form>

        <!--
            The way out to the full conversation. A panel is the right place for one question;
            a thread, its files and its history belong on the page that keeps them, which opens on this one.
        -->
        <p class="ask__more">
            <router-link :to="{ path: '/assistant', query: conversation ? { conversation: String(conversation.id) } : {} }" class="ask__link" @click="close">
                <UiIcon name="assistant" :size="16" />
                {{ t('ask.openFull') }}
            </router-link>
        </p>
    </aside>
</template>

<style scoped>
/*
 * A sheet that lies over the end of the window. `inset-inline-end` rather than `right`, so that it opens on the left of an
 * Arabic page without a second rule. What it is about leads, then what can be asked of it, then the answers.
 */
.ask {
    position: fixed;
    inset-block: var(--space-4);
    inset-inline-end: var(--space-4);
    z-index: 60;
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    width: min(28rem, calc(100vw - var(--space-6)));
    padding: var(--space-5);
    overflow: hidden;
    border-radius: var(--corner-tile);
    background: var(--float);
    box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a), var(--e3);
}
/* Over a phone the page beneath steps back, as it does under every dialog. */
.ask__veil { position: fixed; inset: 0; z-index: 60; background: var(--scrim); }
.ask__head { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-3); }
.ask__who { min-width: 0; }
.ask__eyebrow { margin: 0; color: var(--text-3); font-size: var(--type-1); }
/* A long product name wraps; it does not widen the panel or get an ellipsis, because the part that identifies one variant
   from another is usually at the end. */
.ask__subject { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); text-align: -webkit-match-parent; text-align: match-parent; overflow-wrap: anywhere; }
.ask__close { display: grid; flex: none; place-items: center; width: 40px; height: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: var(--control); color: var(--text); cursor: pointer; }
.ask__close:hover { background: var(--control-lit); }

.ask__intents { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.ask__intent { min-height: 40px; padding: var(--space-1) var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--control); color: var(--text); font: inherit; font-size: var(--type-1); text-align: start; cursor: pointer; }
.ask__intent:hover:not(:disabled) { background: var(--control-lit); }
.ask__intent:disabled { background: var(--shut); color: var(--on-shut); cursor: default; }

.ask__thread { container-type: inline-size; display: flex; flex: 1; flex-direction: column; gap: var(--space-4); min-height: 0; overflow-y: auto; }

.ask__composer { display: flex; align-items: flex-end; gap: var(--space-2); padding: var(--space-2); padding-inline-start: var(--space-4); border: 1px solid var(--edge); border-radius: var(--corner-tile); }
.ask__composer:focus-within { border-color: var(--reached); box-shadow: var(--halo); }
.ask__input { flex: 1; min-width: 0; max-height: 30vh; padding: var(--space-1) 0; border: 0; outline: none; background: none; color: var(--text); font: inherit; font-size: var(--type-2); line-height: var(--leading-body); resize: none; field-sizing: content; }
.ask__input::placeholder { color: var(--text-3); }

.ask__more { margin: 0; font-size: var(--type-1); }
.ask__link { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 32px; color: var(--text-2); text-decoration: none; }
.ask__link:hover, .ask__link:focus-visible { color: var(--text); text-decoration: underline; text-underline-offset: 0.3em; }

/* On a phone it is a sheet from below. The top of the window stays free, so that the page's own name is still in sight. */
@media (max-width: 640px) {
    .ask { inset-block: auto 0; inset-inline: 0; width: auto; max-height: 82dvh; padding: var(--space-4); border-end-start-radius: 0; border-end-end-radius: 0; }
}
</style>

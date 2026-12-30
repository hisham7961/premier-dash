/*
 * One conversation about one thing: what was asked and answered, the question being written, and
 * the answer being read aloud.
 *
 * Another subject is another conversation. The thread goes to the model with the next question, so
 * one carried from record to record would put the first one's figures into a question about the
 * second.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { conversations as api } from '../api/endpoints.js';
import { capabilities, loadCapabilities } from '../lib/aiCapabilities.js';
import { askContext, intentLabel, intentsFor } from '../lib/askAbout.js';
import { glide } from '../lib/motion.js';
import { begunAnother, leftAt, noLongerWaits, placeOf, put, seen } from '../lib/openQuestions.js';
import { reasonOf } from '../lib/refusals.js';
import { canSpeak, speak, spokenText, stopSpeaking } from '../lib/voice.js';
import { useFilterStore } from '../stores/filters.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

/**
 * @param {import('vue').Ref<{kind: string, id: string|number, inView?: {entities: number[], companies: number[]}}|null>} subject
 * @param {{answered?: (conversation: object) => void}} on `answered` hears of the conversation an answer belongs to
 */
export function useAsking(subject, { answered = () => {} } = {}) {
    const { t } = useI18n();
    const ui = useUiStore();
    const filters = useFilterStore();

    const messages = ref([]);
    const conversation = ref(null);
    const question = ref('');
    const sending = ref(false);
    const speaking = ref(null);
    /** `loading` while an earlier conversation is fetched, and then why it could not be: `missing`, `offline`, `error`. */
    const opening = ref(null);
    /** The element the turns stand in, so that a new one can be brought into view. */
    const thread = ref(null);

    /** Which thread is on screen. What arrives for one that has been left is not drawn. */
    let turnOf = 0;

    function hush() {
        stopSpeaking();
        speaking.value = null;
    }

    function clear() {
        turnOf += 1;
        hush();
        messages.value = [];
        conversation.value = null;
        sending.value = false;
        opening.value = null;
    }

    const here = () => placeOf(subject.value, filters.companies);

    /** The page itself starts empty while it is put together. Only somebody at it can want another conversation. */
    let isOpen = false;
    onMounted(() => { isOpen = true; });

    function startAgain() {
        if (isOpen && sending.value) {
            begunAnother(here());
            clear();
        } else {
            if (isOpen) noLongerWaits(here());
            clear();
            pickUp();
        }
        question.value = '';
    }

    function goToSubject() {
        clear();
        question.value = '';
        pickUp();
    }

    watch(subject, (next, before) => {
        if (next && (before?.kind !== next.kind || String(before?.id) !== String(next.id))) goToSubject();
        if (next) loadCapabilities();
        // An answer that comes after it was closed is kept for whoever opens it again.
        else clear();
    }, { immediate: true });

    // An answer for one company is not left standing where another is being read. What is being
    // written stays.
    watch(() => filters.companies, () => {
        clear();
        pickUp();
    }, { flush: 'sync' });

    async function toTheEnd() {
        await nextTick();
        thread.value?.lastElementChild?.scrollIntoView?.({ behavior: glide(), block: 'end' });
    }

    /** Put the written question, or one of the questions this subject offers. */
    async function ask({ intent = null } = {}) {
        const words = question.value.trim();
        if (sending.value || !subject.value || (intent === null && words.length < 2)) return;

        const place = here();
        const asked = {
            said: intent === null ? words : intentLabel(capabilities.value, intent),
            words: intent === null ? words : null,
            conversation: conversation.value?.id ?? null,
        };

        if (intent === null) question.value = '';
        await follow(place, asked, put(place, asked, {
            send: api.ask,
            body: {
                context: askContext(subject.value, filters.$state),
                // Whose records are read, where the subject says it and does not leave it to what was chosen elsewhere.
                ...(subject.value.inView ?? {}),
                ...(intent === null ? { question: words } : { intent }),
                ...(conversation.value ? { conversation_id: conversation.value.id } : {}),
            },
        }));
    }

    /** Show a question that is being answered, and its answer when it comes. */
    async function follow(place, asked, answer) {
        const mine = turnOf;
        sending.value = true;
        messages.value = [...messages.value, { id: 'pending', role: 'user', state: 'answered', content: asked.said, blocks: [], sources: [] }];
        await toTheEnd();

        try {
            const { data } = await answer;
            if (mine !== turnOf) return;

            seen(place, answer);
            if (data.joined) {
                // It went into a conversation begun before, and what was said in it is not on the page.
                await goOn(data.conversation.id);
                answered(data.conversation);

                return;
            }
            conversation.value = data.conversation;
            messages.value = [
                ...messages.value.filter(({ id }) => !['pending', data.question.id, data.message.id].includes(id)),
                // The server's own record of the question, with the subject it read.
                { ...data.question, id: `q-${data.message.id}` },
                data.message,
            ];
            answered(data.conversation);
            await toTheEnd();
        } catch (error) {
            if (mine !== turnOf) return;

            seen(place, answer);
            messages.value = messages.value.filter((message) => message.id !== 'pending');
            if (asked.words !== null) question.value = asked.words;
            ui.toast(reasonOf(error, t('assistant.failed')), 'danger');
        } finally {
            if (mine === turnOf) sending.value = false;
        }
    }

    /** What was asked here before somebody left, if its answer was not seen. */
    function pickUp(id = null) {
        const place = here();
        const one = subject.value ? leftAt(place, id) : null;
        if (!one) return;
        // The server has the question already, and the answer not yet.
        if (messages.value.at(-1)?.role === 'user') messages.value = messages.value.slice(0, -1);
        follow(place, one, one.answer);
    }

    /** Go on with a conversation had before. What is being written stays. */
    async function goOn(id) {
        clear();
        const mine = turnOf;
        opening.value = 'loading';

        try {
            const { data } = await api.show(id);
            if (mine !== turnOf) return;

            conversation.value = data;
            messages.value = data.messages ?? [];
            opening.value = null;
            pickUp(data.id);
            await toTheEnd();
        } catch (error) {
            if (mine === turnOf) opening.value = { 0: 'offline', 404: 'missing' }[error.status] ?? 'error';
        }
    }

    function readAloud(message) {
        if (speaking.value === message.id) return hush();

        const words = spokenText(message.blocks);
        if (!words) return undefined;

        speaking.value = speak(words, ui.locale) ? message.id : null;
        if (speaking.value === null) ui.toast(t('assistant.speakUnavailable'), 'warning');

        return undefined;
    }

    // What was asked goes on without the page, and is not drawn or taken for seen by it.
    onBeforeUnmount(clear);

    return {
        messages,
        conversation,
        question,
        sending,
        speaking,
        opening,
        thread,
        canReadAloud: canSpeak(),
        /** The questions this subject offers, in the server's words. */
        offered: computed(() => (subject.value ? intentsFor(capabilities.value, subject.value.kind) : [])
            .map((intent) => ({ intent, label: intentLabel(capabilities.value, intent) }))),
        ask,
        goOn,
        startAgain,
        readAloud,
        hush,
    };
}

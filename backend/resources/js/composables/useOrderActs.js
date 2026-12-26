/*
 * What a person does with one piece of work: halting it, giving it another aim, handing it on, letting it go on,
 * saying that it is done. The server says which of them are theirs now (`may`); each goes with what was seen of the
 * work, and where it changed meanwhile the page is read again and what was typed stays.
 */
import { ref } from 'vue';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { useAct } from './useAct.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { useWorkforceApi } from './useWorkforceView.js';
import { useWhatWasRead } from './useWhatWasRead.js';

/**
 * @param {import('vue').Ref<object|null>} order the whole order in view
 * @param {() => unknown} after reads it again
 */
export function useOrderActs(order, after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const dialog = useDialog(after);
    const { busy, refusals, run, forget } = useAct();
    /** `pause` or `cancel` while it is asked once more. */
    const halting = ref(null);
    const word = (key) => t(`workforce.work.acts.${key}`);

    const number = () => order.value?.seen;
    const read = useWhatWasRead(number, after);
    /** The question the work itself waits with stands open for as long as it does, whatever else is asked meanwhile. */
    const its = useWhatWasRead(number, after);

    const send = (act, body = {}, from = read) => from.send((seen) => office.post(`/orders/${order.value.id}/${act}`, { seen, ...body }));

    /** Why a word was not taken stands with the acts: the form it was said in is put away. */
    const changed = (error) => run(() => Promise.reject(error));

    /** One press and nothing to say. */
    async function press(act, path, said) {
        if (await run(() => send(path))) {
            useUiStore().toast(word(said), 'success');
            after();
        }
    }

    const people = async (narrowed = () => true) => (await office.get('/whom')).data.filter((one) => !one.held && narrowed(one))
        .map((one) => ({ value: one.id, label: [asWritten(inLocale(one, 'name', locale.value)), inLocale(one, 'title', locale.value) ?? t(`workforce.parts.being.${one.being}`)].join(locale.value === 'ar' ? '، ' : ', ') }));

    const forms = {
        redirect: () => ({
            title: word('redirectTitle'), body: word('redirectBody'), action: word('redirect'), said: word('redirected'), held: { purpose: order.value.purpose, due_on: order.value.due },
            fields: [
                { key: 'purpose', type: 'long', label: word('redirectPurpose'), required: true },
                { key: 'why', type: 'text', label: word('redirectWhy'), required: true, wide: true }, { key: 'due_on', type: 'date', label: word('redirectDue') },
            ],
            send: (body) => send('redirect', body),
        }),
        reassign: async () => ({
            title: word('reassignTitle'), body: word('reassignBody'), action: word('reassign'), said: word('reassigned'),
            fields: [
                { key: 'to', type: 'choice', label: word('to'), required: true, wide: true, options: await people(({ id }) => id !== order.value.who?.id) },
                { key: 'done', type: 'long', label: word('done'), required: true }, { key: 'open', type: 'long', label: word('openStill') },
            ],
            send: (body) => send('reassign', body),
        }),
        finish: () => {
            const { seen, stage } = order.value;
            const reviews = stage === 'in_review';

            // Whoever reviews says it of the result they read.
            return dialog.verdict('finish', {
                title: word('finishTitle'), action: word('finish'), said: word(reviews ? 'reviewDone' : 'finished'),
                fields: [{ key: 'done', type: 'long', label: word(reviews ? 'finishReview' : 'finishWhat'), required: true }], send: (body) => send('finish', { ...body, seen }),
            }, changed);
        },
        reopen: () => ({
            title: word('reopenTitle'), action: word('reopen'), said: word('reopened'), fields: [{ key: 'why', type: 'long', label: word('reopenWhy'), required: true }], send: (body) => send('reopen', body),
        }),
        close: () => ({ title: word('closeTitle'), body: word('closeBody'), action: word('closeIt'), said: word('closed'), send: () => send('close') }),
        send_back: () => ({ title: word('sendBackTitle'), body: word('sendBackBody'), action: word('send_back'), said: word('sentBack'), send: () => send('go-on') }),
        needs: () => ({
            title: word('needsTitle'), body: word('needsBody'), action: word('needs'), said: word('needsDone'),
            fields: [{ key: 'order', type: 'pick', label: word('needsWhat'), required: true, search: async (q) => (await office.get('/orders', { words: q, stage: 'open', per_page: 10 })).data
                .filter(({ id, title }) => id !== order.value.id && title).map((one) => ({ value: one.id, label: one.title })) }],
            send: (body) => send('needs', body),
        }),
    };
    const pressed = { go_on: ['go-on', 'goesOn'], start: ['start', 'began'] };
    /** What the server lets go on out of a review goes back to whoever has it, and is called that. */
    const called = (name) => (name === 'go_on' && order.value?.stage === 'in_review' ? 'send_back' : name);

    /** Do one of them: asked once more, told something first, or done by the press. */
    function act(asked) {
        const name = called(asked);
        forget();
        read.asked();
        if (['pause', 'cancel'].includes(name)) halting.value = name;
        else if (forms[name]) dialog.ask(forms[name], asked);
        else if (pressed[name]) press(name, ...pressed[name]);
    }

    return {
        dialog, busy, refusals, act, called, halting,
        halt: (why) => send(halting.value, { why }),
        halted() {
            useUiStore().toast(word(halting.value === 'pause' ? 'paused' : 'stopped'), 'info');
            halting.value = null;
            after();
        },
        /** The answer to its question, in words or field by field, and before it the moment somebody begins with it. */
        reads: its.asked,
        answer: (words) => send('answer', { answer: words }, its),
        details: (answers) => send('details', { answers }, its),
    };
}

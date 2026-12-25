/*
 * What a person says of work that is in their hands or waits for their word, each act as a form: `useDialog` opens
 * it and `LegalDialog` draws it. Which of them are offered is the `may` of the work, and each goes to the office the
 * work belongs to, whichever is open. The page of the work itself has all others.
 */
import { addressIn } from '../api/workforce.js';
import { api } from '../api/client.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { useAuthStore } from '../stores/auth.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

/** Those done in a list, in the order somebody most often wants them. The rest is done on the page of the work. */
export const WORK_ACTS = ['accept', 'answer', 'finish', 'ask_back', 'done_outside', 'attach', 'decline', 'reassign', 'close'];

/** @param {() => unknown} after what the page does once something was done */
export function useWorkActs(after) {
    const { t, locale } = useI18n();
    const auth = useAuthStore();
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.people.act.${key}`, values);
    const titled = (order) => ({ title: asWritten(inLocale(order, 'title', locale.value) ?? '') });
    const officeOf = (order, path) => addressIn({ kind: 'office', id: order.office.id }, path);
    const at = (order, path) => officeOf(order, `/orders/${order.id}${path}`);
    const sends = (order, path) => (body) => api.post(at(order, path), { ...body, seen: order.seen });

    /** A paper of the company where this person may see those, and where else it can be seen. The server needs one of the two. */
    const papers = async (q) => (await api.get('/legal/documents', { params: { q, per_page: 8 } })).data.map(({ id, title }) => ({ value: id, label: title }));
    const shown = () => [
        ...(auth.pageOf('legal.documents') !== null ? [{ key: 'document_id', type: 'pick', label: word('document'), hint: word('documentHint'), search: papers, wide: true }] : []),
        { key: 'reference', type: 'text', label: word('reference'), hint: word('referenceHint'), wide: true },
    ];
    const forms = {
        decline: (order) => ({
            title: word('declineTitle', titled(order)), body: word('declineBody'), action: word('decline'), said: word('declined'),
            fields: [{ key: 'why', type: 'long', label: word('why'), required: true }], send: sends(order, '/decline'),
        }),
        ask_back: (order) => ({
            title: word('askTitle', titled(order)), body: word('askBody'), action: word('ask_back'), said: word('asked'),
            fields: [{ key: 'question', type: 'long', label: word('question'), required: true }], send: sends(order, '/ask-back'),
        }),
        answer: (order) => ({
            title: word('answerTitle', titled(order)), body: inLocale(order, 'note', locale.value), action: word('answer'), said: word('answered'),
            fields: [{ key: 'answer', type: 'long', label: word('answerField'), required: true }], send: sends(order, '/answer'),
        }),
        attach: (order) => ({
            title: word('attachTitle', titled(order)), body: word('attachBody'), action: word('attach'), said: word('attached'),
            fields: [{ key: 'said', type: 'long', label: word('says'), required: true }, ...shown()], send: sends(order, '/evidence'),
        }),
        done_outside: (order) => ({
            title: word('outsideTitle', titled(order)), body: word('outsideBody'), action: word('done_outside'), said: word('outsideDone'),
            fields: [{ key: 'said', type: 'long', label: word('what'), required: true }, { key: 'happened_on', type: 'date', label: word('on'), required: true }, ...shown()], send: sends(order, '/done-outside'),
        }),
        finish: (order) => ({
            title: word('finishTitle', titled(order)), body: word('finishBody'), action: word('finish'), said: word('finished'),
            fields: [{ key: 'done', type: 'long', label: word('note'), required: true }], send: sends(order, '/finish'),
        }),
        close: (order) => ({ title: word('closeTitle', titled(order)), action: word('close'), said: word('closed'), fields: [], send: sends(order, '/close') }),
        reassign: (order) => async () => {
            const { data } = await api.get(officeOf(order, '/organisation'));
            const mine = order.who?.id;

            return {
                title: word('reassignTitle', titled(order)), action: word('reassign'), said: word('reassigned'),
                fields: [
                    { key: 'to', type: 'choice', label: word('to'), wide: true, required: true, options: data.nodes.filter((one) => one.id !== mine && one.reaches_the_office).map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) })) },
                    { key: 'done', type: 'long', label: word('done'), required: true },
                ],
                send: sends(order, '/reassign'),
            };
        },
    };

    async function act(which, order) {
        if (which !== 'accept') return dialog.ask(forms[which](order), `${which}-${order.id}`);
        // Nothing has to be said for it, so nothing is asked.
        return dialog.ask(async () => {
            await sends(order, '/accept')({});
            useUiStore().toast(word('accepted'), 'success');
            after();

            return null;
        }, `accept-${order.id}`);
    }

    /** What is offered of one piece of work. */
    const offered = (order) => WORK_ACTS.filter((one) => (order.may ?? []).includes(one));

    return { dialog, act, offered };
}

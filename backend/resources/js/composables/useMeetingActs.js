/*
 * What a person does in one meeting: every act the server offers, with the form it needs, sent with the state that
 * was read. The answer of an act is the meeting as it is afterwards.
 */
import { ref } from 'vue';
import { momentFrom, momentToType } from '../lib/compliance.js';
import { everyPoint } from '../lib/workforce/talk.js';
import { useAct } from './useAct.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { useWorkforceApi } from './useWorkforceView.js';
import { useWhatWasRead } from './useWhatWasRead.js';

/**
 * @param {import('vue').Ref<object|null>} meeting
 * @param {() => Promise<unknown>} again reads it afresh
 */
export function useMeetingActs(meeting, again) {
    const { t } = useI18n();
    const word = (key, values) => t(`workforce.talk.meeting.do.${key}`, values);
    const ui = useUiStore();
    const office = useWorkforceApi();
    const at = (path = '') => `/meetings/${meeting.value.id}${path}`;
    const dialog = useDialog(again);
    const { busy, run, refusals, error } = useAct();
    const doing = ref(null);
    const isInviting = ref(false);

    /** Without a form. A refusal is told where the button was pressed, and what changed meanwhile is read again. */
    async function press(name, send) {
        if (busy.value) return;
        doing.value = name;
        const done = await run(send);
        doing.value = null;
        if (!done) ui.toast(refusals.value[0], 'danger');
        if (done || error.value?.status === 409) await again();
    }
    /** With a form: it is sent with the [number] that was read when it was opened, and its refusal stays in it. */
    const asks = (name, spec, send, number = () => meeting.value?.seen) => {
        const read = useWhatWasRead(number, again);
        read.asked();

        return dialog.ask({ title: word(`${name}.title`), about: meeting.value?.subject, action: word(`${name}.do`), ...spec, send: (body) => read.send((seen) => send(body, seen)) });
    };
    const why = { key: 'why', type: 'long', label: word('why'), required: true };
    const moment = (required) => ({ key: 'starts_at', type: 'moment', label: word('startsAt'), required });
    const starts = (body) => (body.starts_at ? { starts_at: momentFrom(body.starts_at) } : {});

    const ACTS = {
        join: () => (meeting.value.keeps_words
            ? asks('join', { body: word('join.keeps'), fields: [{ key: 'agrees', type: 'choice', label: word('join.question'), required: true, wide: true, options: ['yes', 'no'].map((value) => ({ value, label: word(`join.${value}`) })) }] }, ({ agrees }) => office.post(at('/join'), { agrees_to_keep: agrees === 'yes' }))
            : press('join', () => office.post(at('/join'), { agrees_to_keep: false }))),
        leave: () => press('leave', () => office.post(at('/leave'), {})),
        open: () => press('open', () => office.post(at('/open'), { seen: meeting.value.seen })),
        invite: () => { isInviting.value = true; },
        agree: () => asks('agree', { body: word('agree.body'), held: { starts_at: momentToType(meeting.value.starts_at) }, fields: [{ ...moment(false), hint: word('agree.hint') }] }, (body, seen) => office.post(at('/agree'), { seen, ...starts(body) })),
        decline: () => asks('decline', { fields: [why] }, (body, seen) => office.post(at('/decline'), { seen, ...body })),
        move: () => asks('move', { held: { starts_at: momentToType(meeting.value.starts_at) }, fields: [moment(true)] }, (body, seen) => office.post(at('/move'), { seen, ...starts(body) })),
        call_off: () => asks('call_off', { danger: true, fields: [why] }, (body, seen) => office.post(at('/call-off'), { seen, ...body })),
        end: () => asks('end', { body: word(meeting.value.keeps_words ? 'end.bodyKeeps' : 'end.body') }, () => office.post(at('/end'), {})),
        confirm: () => asks('confirm', { body: word('confirm.body') }, (body, digest) => office.post(at('/confirm'), { digest }), () => meeting.value?.minutes.digest),
    };

    const item = (point, act) => at(`/items/${point.id}/${act}`);
    /** The number of one point, as the meeting has it now. */
    const its = (point) => () => everyPoint(meeting.value.minutes).find(({ id }) => id === point.id)?.seen ?? point.seen;
    /** The words that are answered or decided stand under the title, and which meeting they were said in quietly beneath. */
    const said = (point) => (point.words ? { about: point.words, note: meeting.value?.subject } : {});
    const POINTS = {
        approve: (point) => asks('approve', { ...said(point), fields: [{ key: 'note', type: 'long', label: word('note') }] }, (body, seen) => office.post(item(point, 'decide'), { yes: true, seen, ...body }), its(point)),
        refuse: (point) => asks('refuse', { ...said(point), fields: [{ key: 'note', type: 'long', label: word('why'), required: true }] }, (body, seen) => office.post(item(point, 'decide'), { yes: false, seen, ...body }), its(point)),
        give: (point) => press(`give-${point.id}`, () => office.post(item(point, 'give'), {})),
        take_back: (point) => press(`take-${point.id}`, () => office.post(item(point, 'take-back'), {})),
        answer: (point) => asks('answer', { ...said(point), fields: [{ key: 'words', type: 'long', label: word('answer.label'), required: true }] }, (body) => office.post(at('/items'), { kind: 'said', answers: point.id, ...body })),
    };

    return {
        dialog, doing, isInviting,
        does: (act) => ACTS[act]?.(),
        withPoint: (act, point) => POINTS[act]?.(point),
        /** What the writing box sends. Its refusal is said in the box. */
        lay: async (body) => { await office.post(at('/items'), body); await again(); },
        invite: async (body) => { await office.post(at('/invite'), body); await again(); },
    };
}

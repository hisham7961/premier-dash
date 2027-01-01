/*
 * What is done with a paper of the academy: it is added, its words are read and confirmed, it is approved from a day
 * on, and it is ended. Each act is a form; what the memory refuses of the short words is said under their box.
 */
import { asWritten } from '../lib/bilingual.js';
import { forWhom, whoseIs, whoseOf } from '../lib/workforce/academy.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWhose } from './useWhose.js';
import { useWorkforceApi } from './useWorkforceView.js';

/** @param {(answer: {data: object}) => unknown} after */
export function usePaperActs(after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const whose = useWhose();
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.academy.papers.act.${key}`, values);
    const languages = () => ['ar', 'en'].map((value) => ({ value, label: t(`workforce.academy.papers.languages.${value}`) }));

    /** What goes up: a form where there is a file, and otherwise the body itself. */
    function bodyOf({ how, file, needs, ...rest }) {
        const body = whoseOf(rest);
        if (how !== 'file') return { ...body, needs: needs ?? [] };
        const form = new FormData();
        form.append('file', file, file.name);
        Object.entries(body).forEach(([key, value]) => form.append(key, String(value)));
        (needs ?? []).forEach((one) => form.append('needs[]', one));

        return form;
    }

    /** A new paper, or a newer version of `before`. */
    const add = (before = null) => dialog.ask(async () => {
        const { choices, fields } = await whose.load(before?.for);
        const [hasFile, hasText] = [({ how }) => how === 'file', ({ how }) => how === 'text'];

        return {
            title: before ? word('replaceTitle', { title: asWritten(before.title) }) : t('workforce.academy.papers.add'), body: word(before ? 'replaceBody' : 'addBody'),
            action: t('workforce.academy.papers.add'), said: word('added'), size: 'lg',
            held: { how: 'file', language: before?.language ?? locale.value, title: before?.title, kind: before?.kind.key, needs: before?.needs ?? [], ...whoseIs(before?.for ?? {}) },
            fields: [
                { key: 'title', type: 'text', label: word('title'), required: true, wide: true },
                { key: 'kind', type: 'choice', label: word('kind'), required: true, options: choices.material_kinds.map((one) => ({ value: one.key, label: one[locale.value] })) },
                { key: 'language', type: 'choice', label: t('workforce.academy.papers.language'), required: true, options: languages() },
                { key: 'how', type: 'choice', label: word('how'), required: true, options: ['file', 'text'].map((value) => ({ value, label: word(value) })) },
                { key: 'file', type: 'file', label: word('file'), hint: word('fileHint'), accept: '.pdf,.docx,.txt,.png,.jpg,.jpeg', required: true, when: hasFile },
                { key: 'text', type: 'long', label: word('words'), required: true, when: hasText },
                ...fields,
                { key: 'needs', type: 'several', label: word('needs'), hint: word('needsHint'), options: choices.rights.map(({ key, name }) => ({ value: key, label: name[locale.value] })) },
            ],
            send: (body) => office.post('/academy/materials', bodyOf({ ...body, ...(before ? { replaces: before.id } : {}) })),
        };
    }, 'add');

    const act = (paper, body) => office.post(`/academy/materials/${paper.id}/act`, { ...body, lock_version: paper.lock_version });
    const forms = {
        read: (paper) => ({
            title: word('readTitle'), about: asWritten(paper.title), body: word('readBody'), action: word('read'), said: word('readDone'), size: 'lg', held: { text: paper.text ?? paper.proposed?.text ?? '' },
            fields: [{ key: 'text', type: 'long', label: word('words'), required: true }],
            // What was not changed is still what a person read, and is sent as it stands.
            send: ({ text }) => act(paper, { act: 'read', text: text ?? paper.text ?? paper.proposed?.text }),
        }),
        approve: (paper, { today }) => ({
            title: word('approveTitle', { title: asWritten(paper.title) }), body: word('approveBody'), action: word('approve'), said: word('approved'), held: { from: today },
            fields: [
                { key: 'from', type: 'date', label: word('from'), required: true }, { key: 'until', type: 'date', label: word('until'), hint: word('untilHint') },
                { key: 'in_short', type: 'long', label: word('inShort'), hint: word('inShortHint') },
            ],
            send: (body) => act(paper, { act: 'approve', confirm: true, ...body }),
        }),
        end: (paper) => ({
            title: word('endTitle', { title: asWritten(paper.title) }), body: word('endBody'), action: word('end'), said: word('ended'), danger: true,
            fields: [{ key: 'why', type: 'text', label: word('endWhy'), required: true, wide: true }],
            send: (body) => act(paper, { act: 'end', confirm: true, ...body }),
        }),
    };


    return { dialog, add, act: (name, paper, about = {}) => dialog.ask(forms[name](paper, about)), forWhom: (paper) => forWhom(paper.for, locale.value) ?? t('workforce.academy.everybody') };
}

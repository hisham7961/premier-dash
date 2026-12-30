/*
 * What the forms of messages and meetings share: who can be written to, what can be pointed to, and the one form
 * a message is written in, from whatever page it is about.
 */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { ANSWER_KINDS, MESSAGE_KINDS, isAnEmployee, keyOfAClick, namesOf, numberOf, pointed, refsOf } from '../lib/workforce/talk.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

/** What can be pointed to and what something can be about, found by typing. The office answers with what is the reader's. */
export function useRecords() {
    const { t } = useI18n();
    const office = useWorkforceApi();
    const named = (kind, id, title) => ({ value: `${kind}:${id}`, label: `${t(`workforce.talk.refs.${kind}`)}: ${asWritten(title)}` });
    const work = async (words) => (await office.get('/tasks', { words, per_page: 8, part: 'all' })).data.filter((one) => one.order_id && one.title).map((one) => named('order', one.order_id, one.title));
    const results = async (words) => (await office.get('/results', { words, per_page: 8 })).data.filter(({ title }) => title).map((one) => named('result', one.id, one.title));
    const meetings = async (words) => (await office.get('/meetings', { words, per_page: 8 })).data.map((one) => named('meeting', one.id, one.subject));
    /** A source that fails leaves out its own kind. Where all do, the search did. */
    const from = (...all) => async (words) => {
        const found = await Promise.allSettled(all.map((one) => one(words)));
        if (found.every(({ status }) => status === 'rejected')) throw found[0].reason;

        return found.flatMap(({ value }) => value ?? []);
    };

    return { records: from(results, work, meetings), subjects: from(work, meetings), work: from(work) };
}

/**
 * `write({ about, to, answers, may })` as a description for `useDialog().ask`.
 *
 * @param {{about?: {kind: string, id: number, name: string|null}|null, to?: string|null, answers?: number|null, may: string[], held?: object}} what
 */
export function useWriting() {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`workforce.talk.write.${key}`, values);
    const office = useWorkforceApi();
    const { records, subjects } = useRecords();

    return ({ about = null, to = null, answers = null, may, held = {} }) => async () => {
        const [everybody, choices] = await Promise.all([office.get('/whom'), about === null ? office.get('/choices') : null]);
        const people = everybody.data;
        const kinds = (answers === null ? MESSAGE_KINDS : ANSWER_KINDS).filter((kind) => kind !== 'request' || may.includes('request'));
        const isAsked = (values) => values.kind === 'request';
        // Somebody who cannot have work now can be written to all the same.
        const able = (values) => people.filter((one) => !isAsked(values) || !one.held);
        const known = (choices?.data.department ?? []).map((one) => ({ value: `department:${one.value}`, label: `${t('workforce.talk.refs.department')}: ${asWritten(inLocale(one, 'name', locale.value))}` }));
        const key = keyOfAClick();

        return {
            title: word(answers === null ? 'title' : 'answerTitle'),
            body: about?.name ? word('about', { name: asWritten(about.name) }) : null,
            action: word(answers === null ? 'send' : 'answer'), size: 'lg', said: word('sent'),
            held: { kind: answers === null ? 'note' : 'answer', to: to ?? '', ...held },
            fields: [
                { key: 'kind', type: 'choice', label: word('kind'), required: true, options: kinds.map((value) => ({ value, label: t(`workforce.talk.kinds.${value}`) })) },
                { key: 'to', type: 'choice', label: word('to'), hint: word('toHint'), options: (values) => namesOf(able(values), t, locale.value), placeholder: word('team') },
                ...(about === null ? [
                    { key: 'about', type: 'pick', label: word('subject'), hint: word('subjectHint'), search: subjects, when: (values) => !values.department },
                    ...(known.length > 0 ? [{ key: 'department', type: 'choice', label: word('department'), options: known, placeholder: word('noDepartment'), when: (values) => !values.about }] : []),
                ] : []),
                { key: 'words', type: 'long', label: word('words'), required: true },
                { key: 'due_on', type: 'date', label: word('due'), when: isAsked },
                { key: 'expects', type: 'text', label: word('expects'), when: isAsked, wide: true },
                { key: 'refs', type: 'rows', rest: true, label: word('refs'), hint: word('refsHint'), add: word('refsAdd'), startsEmpty: true, of: [{ key: 'ref', type: 'pick', label: word('ref'), search: records }] },
                { key: 'mentions', type: 'several', rest: true, label: word('mentions'), hint: word('mentionsHint'), options: people.filter(({ id }) => !isAnEmployee(id)).map((one) => ({ value: one.id, label: asWritten(inLocale(one, 'name', locale.value)) })) },
            ],
            send: ({ refs, mentions, about: found, department, to: receiver, ...said }) => office.post('/messages', {
                ...said, key, about: about === null ? pointed(found ?? department) : { kind: about.kind, id: about.id },
                ...(receiver ? { to: receiver } : {}), ...(answers === null ? {} : { answers }),
                ...(refsOf(refs).length > 0 ? { refs: refsOf(refs) } : {}), ...(mentions?.length > 0 ? { mentions: mentions.map(numberOf) } : {}),
            }),
        };
    };
}

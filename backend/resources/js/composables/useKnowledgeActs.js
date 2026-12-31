/*
 * What a person does with something an office remembers, each act as a form: `useDialog` opens it and
 * `LegalDialog` draws it. Which of them are offered is the `may` of the record and of the list.
 */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { CONFIDENCES, KEPT_LAYERS, KINDS, VISIBILITIES } from '../lib/workforce/memory.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

/** @param {(answer: {data: object}) => unknown} after what the page does once something was done */
export function useKnowledgeActs(after) {
    const { t, tn, locale } = useI18n();
    const office = useWorkforceApi();
    const dialog = useDialog(after);

    const word = (key, values) => t(`workforce.memory.act.${key}`, values);
    const among = (group, keys) => keys.map((value) => ({ value, label: t(`workforce.memory.${group}.${value}`) }));
    const named = (list) => (list ?? []).map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) }));
    const about = (item) => ({ about: asWritten(item.about) });

    /** What is said comes first, then what it is about and how it is meant. */
    const says = () => [
        { key: 'text', type: 'long', label: word('text'), required: true },
        { key: 'about', type: 'text', label: word('about'), hint: word('aboutHint'), required: true, wide: true },
        { key: 'kind', type: 'choice', label: t('workforce.memory.item.kind'), options: among('kind', KINDS), required: true },
        { key: 'confidence', type: 'choice', label: word('confidence'), options: among('confidence', CONFIDENCES) },
    ];
    const more = () => [
        { key: 'known_as', type: 'words', label: word('knownAs'), hint: word('knownAsHint'), options: [] },
        { key: 'applies_to', type: 'text', label: word('appliesTo'), hint: word('appliesToHint'), wide: true },
        { key: 'observed_on', type: 'date', label: word('observedOn') },
        { key: 'valid_until', type: 'date', label: word('validUntil'), hint: word('validUntilHint') },
    ];

    /** @param {{departments: object[], employees: object[], may: string[]}} meta of the list */
    function add(meta) {
        const keeps = meta.may.includes('keep');
        const [departments, employees] = [named(meta.departments), named(meta.employees)];
        const places = KEPT_LAYERS.filter((layer) => layer === 'company' || (layer === 'work' ? departments : employees).length > 0);

        return dialog.ask({
            title: word(keeps ? 'addTitle' : 'proposeTitle'), body: word(keeps ? 'addBody' : 'proposeBody'), action: word(keeps ? 'save' : 'send'), said: word(keeps ? 'saved' : 'sent'), size: 'lg',
            held: { layer: 'company' },
            fields: [
                ...says(),
                { key: 'layer', type: 'choice', label: word('where'), options: among('layer', places), required: true },
                { key: 'department_id', type: 'choice', label: word('department'), options: departments, required: true, when: ({ layer }) => layer === 'work' },
                { key: 'deployment_id', type: 'choice', label: word('employee'), options: employees, required: true, when: ({ layer }) => layer === 'employee' },
                // A department reads what is its own: nothing else has one.
                { key: 'visibility', type: 'choice', label: word('visibility'), hint: word('visibilityHint'), options: ({ layer }) => among('visibility', VISIBILITIES.filter((one) => one !== 'department' || layer === 'work')) },
                ...more(),
            ],
            send: (body) => office.post('/knowledge', body),
        });
    }

    const forms = {
        approve: (item) => ({
            title: word('approveTitle', about(item)), body: word('approveBody'), action: word('approve'), said: word('approved'), held: { kind: item.kind, valid_until: item.valid_until },
            fields: [
                { key: 'kind', type: 'choice', label: word('approveKind'), hint: word('approveKindHint'), options: among('kind', KINDS), required: true },
                { key: 'valid_until', type: 'date', label: word('validUntil'), hint: word('validUntilHint') },
                { key: 'note', type: 'long', label: word('approveNote') },
                ...(item.flags.length > 0 ? [{ key: 'read', type: 'several', label: word('readIt'), options: [{ value: 'read', label: word('readItBox') }], required: true }] : []),
            ],
            send: ({ read = [], ...body }) => office.post(`/knowledge/${item.id}/decision`, { ...body, agrees: true, ...(read.length > 0 ? { has_read_it: true } : {}) }),
        }),
        refuse: (item) => ({
            title: word('refuseTitle', about(item)), body: word('refuseBody'), action: word('refuse'), said: word('refused'), danger: true,
            fields: [{ key: 'note', type: 'long', label: word('approveNote') }],
            send: (body) => office.post(`/knowledge/${item.id}/decision`, { ...body, agrees: false }),
        }),
        correct: (item, { keeps }) => ({
            title: word('correctTitle', about(item)), body: word(keeps ? 'correctBody' : 'correctWaits'), action: word(keeps ? 'save' : 'send'), said: word(keeps ? 'correctSaved' : 'correctSent'), size: 'lg',
            held: { kind: item.kind, confidence: item.confidence, about: item.about, text: item.text, known_as: item.known_as, applies_to: item.applies_to, valid_until: item.valid_until },
            fields: [...says(), ...more()],
            // It rests on the same record as before, read anew by the server.
            send: (body) => office.post(`/knowledge/${item.id}/corrections`, { ...body, ...(item.source ? { source: { kind: item.source.kind, id: item.source.id, title: item.source.title } } : {}) }),
        }),
        end: (item) => ({
            title: word('endTitle', about(item)), body: word('endBody'), action: word('end'), said: word('ended'), danger: true,
            fields: [{ key: 'why', type: 'long', label: word('endWhy'), required: true }],
            send: (body) => office.post(`/knowledge/${item.id}/end`, body),
        }),
        forget: (item) => ({
            title: word('forgetTitle', about(item)), action: word('forget'), said: word('forgotten'), danger: true,
            body: [word('forgetBody'), ...(item.made_from_it.length > 0 ? [tn('workforce.memory.act.forgetReach', item.made_from_it.length)] : [])].join(' '),
            fields: [{ key: 'why', type: 'choice', label: word('forgetWhy'), options: among('act.forgetOptions', ['private', 'wrong', 'not_needed', 'asked_for']), required: true }],
            send: (body) => office.post(`/knowledge/${item.id}/forget`, body),
        }),
        hold: (item) => ({
            title: word('holdTitle', about(item)), body: word('holdBody'), action: word('hold'), said: word('holdPlaced'),
            fields: [{ key: 'why', type: 'long', label: word('holdWhy'), required: true }],
            send: (body) => office.put(`/knowledge/${item.id}/hold`, { ...body, on: true }),
        }),
        release: (item) => ({
            title: word('releaseTitle', about(item)), body: word('releaseBody'), action: word('release'), said: word('released'), danger: true, fields: [],
            send: () => office.put(`/knowledge/${item.id}/hold`, { on: false }),
        }),
    };

    return {
        dialog,
        add,
        /** @param {string} act one of `item.may`, @param {object} item as its own address gives it */
        act: (name, item, options = {}) => dialog.ask(forms[name]({ ...item, about: item.about ?? t('workforce.memory.list.closed') }, options)),
    };
}

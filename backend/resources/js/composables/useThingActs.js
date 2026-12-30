/*
 * What a person says about things: yes, no, another one, these parts do not belong, these two are one, take it back.
 * Each asks why, and sends the state that was read. Where it changed since, the server refuses and the page is read again.
 */
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useI18n } from '../i18n/index.js';
import { asked } from '../lib/enterprise/things.js';
import { sentenceOf } from '../lib/strategy/words.js';

/** @param {() => unknown} after what is read again once something was done */
export function useThingActs(after) {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.links.${key}`, values);
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const why = { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true };
    const ask = (key, action, address, body, more = {}) => dialog.ask({ title: word(`${key}Title`), action, body: word(`${key}Means`), said: word('answered'), fields: [why], send: (typed) => api.post(address, { ...body, ...typed }), ...more });

    /** Another thing of the kind, found by typing, with the state it was found in. */
    const found = new Map();
    const pick = (kind, but) => ({
        key: 'other', type: 'pick', label: word('which'), hint: word('whichHint'), required: true, wide: true,
        search: async (search) => {
            const { data } = await api.get('/things', { kind, search });
            data.forEach((one) => found.set(one.id, one));

            return data.filter(({ id }) => !but.includes(id)).map((one) => ({ value: one.id, label: sentenceOf(one.name, locale.value), note: word('number', { number: one.id }) }));
        },
    });

    return {
        dialog,
        yes: (one) => ask('yes', word('yes'), `/matches/${one.id}/confirm`, { lock_version: one.lock_version }, { about: asked(one, t, locale.value) }),
        no: (one) => ask('no', word('no'), `/matches/${one.id}/reject`, { lock_version: one.lock_version }, { about: asked(one, t, locale.value) }),
        another: (one) => ask('another', word('linkThat'), null, null, {
            fields: [pick(one.kind, [one.thing, one.other_thing]), why], send: ({ other, ...typed }) => api.post(`/matches/${one.id}/another`, { ...typed, lock_version: one.lock_version, thing: Number(other) }),
        }),
        split: (one, parts) => ask('split', word('split'), `/things/${one.id}/split`, { lock_version: one.lock_version, parts }),
        join: (one) => ask('join', word('join'), null, null, {
            fields: [pick(one.kind, [one.id]), why], send: ({ other, ...typed }) => api.post(`/things/${one.id}/join`, { ...typed, lock_version: one.lock_version, with: Number(other), with_lock_version: found.get(Number(other)).lock_version }),
        }),
        undo: (change) => ask('undo', word('undo'), `/things/changes/${change.id}/undo`, { lock_version: change.lock_version }, { about: [sentenceOf(change.act.title, locale.value), sentenceOf(change.why, locale.value)].filter(Boolean).join(': ') }),
    };
}

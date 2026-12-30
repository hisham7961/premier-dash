/* What a person says of the money at the banks of a company. Each form says what follows from it and what does not. */
import { formatDate } from '../lib/format.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useI18n } from '../i18n/index.js';

const OWN_TRANSFER = 'own_transfer';

/** @param {() => object|undefined} told what the page of the accounts was answered: its reasons, kinds, journals and today */
export function useAccountActs(told, after) {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.treasury.${key}`, values);
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const asOptions = (list = []) => list.map(({ key, title }) => ({ value: key, label: sentenceOf(title, locale.value) }));
    const ask = (key, values, more) => dialog.ask({ title: word(`${key}.title`, values), action: word(`${key}.act`), body: word(`${key}.means`), said: word('kept'), ...more });

    return {
        dialog,
        restrict: (account) => ask('restrict', { account: account.name }, {
            held: { currency: account.holds[0]?.currency ?? account.currency ?? 'KWD', from_day: told()?.today },
            fields: [
                { key: 'amount', type: 'money', currency: 'currency', label: word('restrict.amount'), required: true },
                { key: 'reason', type: 'choice', label: word('restrict.reason'), options: asOptions(told()?.reasons), required: true },
                { key: 'about', type: 'text', label: word('restrict.about'), required: true, wide: true },
                { key: 'paper', type: 'text', label: word('restrict.paper'), hint: word('restrict.paperHint'), wide: true },
                { key: 'from_day', type: 'date', label: word('restrict.from'), required: true },
                { key: 'until_day', type: 'date', label: word('restrict.until'), hint: word('restrict.untilHint') },
                { key: 'is_left_out', type: 'yes_no', label: word('restrict.isLeftOut'), hint: word('restrict.isLeftOutHint'), wide: true },
            ],
            send: (typed) => api.post(`/treasury/accounts/${account.id}/restrictions`, typed),
        }),
        release: (restriction) => ask('release', {}, {
            fields: [{ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }],
            send: ({ why }) => api.post(`/treasury/restrictions/${restriction.id}/end`, { why, lock_version: restriction.lock_version }),
        }),
        connect: (account) => ask('journal', { account: account.name }, {
            held: { journal: account.journal?.key ?? '' },
            fields: [{ key: 'journal', type: 'choice', label: word('journal.field'), wide: true, options: [{ value: '', label: word('journal.noneOfThem') }, ...(told()?.journals ?? []).map(({ key, name }) => ({ value: key, label: name }))] }],
            send: ({ journal }) => api.post(`/treasury/accounts/${account.id}/journal`, { journal: journal || null }),
        }),
        say: (movement) => {
            const sides = movement.other_sides ?? [];

            return ask('say', {}, {
                about: [movement.words, word('at', { account: movement.account.name, day: formatDate(movement.day, locale.value) })].filter(Boolean).join('. '),
                held: { is_a: movement.is_a?.key ?? (sides.length > 0 ? OWN_TRANSFER : ''), other_side: sides.length === 1 ? String(sides[0].id) : '', about: movement.said ?? '' },
                fields: [
                    { key: 'is_a', type: 'choice', label: word('say.field'), options: asOptions(told()?.kinds), required: true, wide: true },
                    { key: 'other_side', type: 'choice', label: word('say.side'), hint: word('say.sideHint'), wide: true, when: ({ is_a: is }) => is === OWN_TRANSFER && sides.length > 0,
                        options: [{ value: '', label: word('say.notSeen') }, ...sides.map(({ id, account, day }) => ({ value: String(id), label: word('at', { account, day: formatDate(day, locale.value) }) }))] },
                    { key: 'about', type: 'text', label: word('say.about'), wide: true },
                ],
                send: ({ is_a: is, other_side: side, about }) => api.post(`/treasury/movements/${movement.id}/said`, { is_a: is, ...(about ? { about } : {}), ...(is === OWN_TRANSFER && sides.length > 0 ? { other_side: side ? Number(side) : null } : {}) }),
            });
        },
        takeBack: (movement) => ask('undo', {}, { fields: [], send: () => api.post(`/treasury/movements/${movement.id}/said/undo`, {}) }),
    };
}

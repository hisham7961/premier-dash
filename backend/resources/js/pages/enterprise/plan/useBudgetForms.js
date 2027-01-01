/* The forms in which a version of a budget is written: a new one in two steps, a revision or a change of a draft in one. */
import { nextTick } from 'vue';
import { sumDecimalStrings } from '../../../lib/format.js';
import { periodsFrom, toWrite, usePlanningWords } from '../../../lib/enterprise/planning.js';

export function useBudgetForms(dialog, api, done) {
    const { word, span, inWords, amount, firstFields, amountFields } = usePlanningWords();
    const read = async ({ measure, scope, dimension, books } = {}) => (await api.get('/budgets/choices', { measure, scope, dimension, books })).data;

    /** What a year written by hand comes to, as soon as each of its periods has an amount. Nothing is guessed for an empty one. */
    const yearOf = (periods) => (typed) => {
        const all = periods.map((_, at) => String(typed[`amount_${at}`] ?? '').trim());
        const decimals = Math.max(...all.map((one) => one.split('.')[1]?.length ?? 0));
        const sum = typed.spread === 'by_hand' ? sumDecimalStrings(all, decimals) : null;

        return sum === null ? '' : `${word('total')}: ${amount(sum, { currency: (typed.currency ?? '').toUpperCase(), decimals })}`;
    };

    /** @param about what the budget is for, as the first step or the version before it says */
    function amounts(from, about, { isNew, may, held = {}, title, of, send }) {
        const periods = periodsFrom(about.starts_on, about.period_type);
        const year = span([periods[0][0], periods.at(-1)[1]]);

        return {
            title, about: of ? inWords(of) : null, note: year, action: word('save'), body: word('draftMeans'), said: word('saved'), after: done, tally: yearOf(periods),
            fields: amountFields({ choices: from, about, isNew, may }), held: { currency: about.currency, spread: 'even', alert_at_percent: '80', minds_the_pace: true, ...held },
            send: (typed) => send(toWrite({ typed, periods })),
        };
    }

    const revising = (about, held) => async () => {
        const from = await read(about);

        return amounts(from, about, { isNew: false, may: from.measures.find(({ value }) => value === about.measure)?.pieces, held, title: word('reviseTitle'), of: from.measures.find(({ value }) => value === about.measure)?.title, send: (typed) => api.post('/budgets', { ...about, ...typed }) });
    };

    return {
        write: () => dialog.ask(async () => {
            const from = await read();

            return {
                title: word('writeTitle'), action: word('next'), body: word('writeMeans'), fields: firstFields(from), held: { period_type: 'month', starts_on: from.starts_on, ...(from.books.length === 1 ? { books: from.books[0].value } : {}) },
                // Nothing is saved yet, so nothing is said to be.
                said: '', send: async (about) => ({ about, from: await read(about) }),
                // The first step closes after this, and has to have closed before the second one opens.
                after: async ({ about, from: known }) => { await null; await nextTick(); dialog.ask(amounts(known, { currency: known.currency, ...about }, {
                    isNew: true, may: known.measures.find(({ value }) => value === about.measure)?.pieces, title: word('write'), of: known.measures.find(({ value }) => value === about.measure).title, send: (typed) => api.post('/budgets', { ...about, ...typed }),
                })); },
            };
        }),
        revise: (about, held = {}) => dialog.ask(revising(about, held)),
        change: (one) => dialog.ask(async () => {
            const from = await read(one.about);
            const list = (name, of) => Object.fromEntries(one.periods.map((its, at) => [`${name}_${at}`, of(its)]));

            return amounts(from, one.about, {
                isNew: false, may: one.may_count, title: word('changeTitle'), of: one.figure,
                held: { spread: one.spread.value, total: one.total, why: one.why, alert_at_percent: String(one.alert_at_percent), minds_the_pace: one.minds_the_pace, ...list('amount', (its) => its.amount), ...(one.counts ? { with_pieces: true, ...list('pieces', (its) => its.pieces) } : {}) },
                send: (typed) => api.put(`/budgets/${one.id}`, { ...typed, lock_version: one.lock_version }),
            });
        }),
    };
}

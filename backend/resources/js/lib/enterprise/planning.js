/*
 * What the pages of budgets share: words, how a version stands, and the two steps in which one is written. The first step
 * says what the budget is for; only then is it known which members, periods and pieces there are to fill in.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { inOneLine } from '../bilingual.js';
import { dayOn, formatDate, formatMonthRange } from '../format.js';
import { formatDecimal } from '../money.js';
import { sentenceOf } from '../strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const TONES = { approved: 'positive', asked: 'warning', draft: 'info' };
const LENGTH = { month: 1, quarter: 3, year: 12 };

/** The periods of a year that begins with a day, as `[first month, last month]`. */
export function periodsFrom(startsOn, type) {
    const [year, month] = startsOn.split('-').map(Number);
    const at = (ahead) => new Date(Date.UTC(year, month - 1 + ahead, 1)).toISOString().slice(0, 7);

    return Array.from({ length: 12 / LENGTH[type] }, (_, one) => [at(one * LENGTH[type]), at((one + 1) * LENGTH[type] - 1)]);
}

/** An answer to a question of yes or no, as its box holds it and as a form sends it. */
const isYes = (said) => said === true || said === 'yes';
const isNo = (said) => said === false || said === 'no';

/** What the server is sent of a form: its amounts and pieces in the order of the periods, and only those that were asked for. */
export function toWrite({ typed, periods }) {
    const list = (name) => periods.map((_, at) => typed[`${name}_${at}`] ?? '');
    const { spread, total, member, members, why, currency } = typed;

    return {
        spread, currency, why,
        ...(member ? { member } : {}), ...(members?.length ? { members } : {}),
        ...(spread === 'by_hand' ? { amounts: list('amount') } : { total }),
        ...(isYes(typed.with_pieces) ? { pieces: list('pieces') } : {}),
        ...(typed.alert_at_percent ? { alert_at_percent: Number(typed.alert_at_percent) } : {}), minds_the_pace: !isNo(typed.minds_the_pace),
    };
}

/** In heaps: what waits, what is being written, what holds, and what no longer does. */
export const heapsOf = (rows) => ['asked', 'draft', 'approved', 'replaced'].map((key) => ({ key, rows: rows.filter(({ one }) => one.state.value === key) })).filter(({ rows: some }) => some.length > 0);

export function usePlanningWords() {
    const { t, locale } = useI18n();
    const route = useRoute();
    const word = (key, values) => t(`enterprise.plan.${key}`, values);
    const say = (one) => sentenceOf(one, locale.value);
    const inWords = ({ en, ar }) => (locale.value === 'ar' ? ar : en) ?? en;
    const day = (value) => formatDate(value ? dayOn(value) : null, locale.value);
    const span = ([from, to]) => formatMonthRange(from, to, locale.value);
    const choices = (list) => (list ?? []).map(({ value, title }) => ({ value, label: typeof title === 'string' ? title : title.en ? inWords(title) : say(title) }));

    return {
        t, locale, word, say, inWords, day, span, choices,
        entity: computed(() => (route.query.entity ? { entity: route.query.entity } : {})),
        toneOf: (one) => TONES[one.state.value] ?? 'neutral',
        amount: (value, { currency, decimals }) => `${formatDecimal(value, { decimals, locale: locale.value })} ${currency}`,
        /** What a budget is for, on one line. */
        titled: (one) => inOneLine([inWords(one.figure), one.scope.value === 'company' ? null : inWords(one.label)], locale.value),
        /** Who wrote it, asked and answered, each a sentence of its own. */
        signed: (one) => [
            one.was_there ? word('wasThere') : one.written_by ? word('writtenBy', { name: one.written_by }) : null,
            one.asked_by && one.state.value === 'asked' ? word('askedBy', { name: one.asked_by, day: day(one.asked_at) }) : null,
            one.decided_by && one.state.value !== 'draft' ? word('approvedBy', { name: one.decided_by, day: day(one.decided_at) }) : null,
            one.last_answer && one.state.value === 'draft' ? say(one.last_answer.title) : null,
        ],
        /** The first step: what it is for. */
        firstFields: ({ measures, scopes, dimensions, books, period_types: types }) => {
            const its = ({ measure }) => measures.find((one) => one.value === measure);
            const made = ({ scope }) => scopes.find((one) => one.value === scope)?.is_made_of_members;

            return [
                { key: 'measure', type: 'choice', label: word('figure'), options: choices(measures), required: true },
                { key: 'scope', type: 'choice', label: word('scope'), options: (typed) => choices(scopes.filter((one) => its(typed)?.scopes.includes(one.value))), required: true },
                { key: 'dimension', type: 'choice', label: word('madeOf'), hint: word('madeOfHint'), options: (typed) => choices(dimensions.filter((one) => its(typed)?.dimensions.includes(one.value))), when: made, required: true },
                ...(books.length > 1 ? [{ key: 'books', type: 'choice', label: word('books'), options: choices(books), when: (typed) => its(typed)?.asks_which_books, required: true }] : []),
                { key: 'period_type', type: 'choice', label: word('periods'), options: choices(types), required: true },
                { key: 'starts_on', type: 'date', label: word('startsOn'), hint: word('startsOnHint'), required: true },
            ];
        },
        /** The second: how much, for each period of what the first one said. */
        amountFields: ({ choices: from, about, isNew, may }) => {
            const periods = periodsFrom(about.starts_on, about.period_type);
            const made = isNew && from.scopes.find((one) => one.value === about.scope)?.is_made_of_members;
            const each = (name, label, when) => periods.map((one, at) => ({ key: `${name}_${at}`, type: 'number', label: word(label, { period: span(one) }), when, required: true }));

            return [
                ...(isNew && !made && about.scope !== 'company' ? [{ key: 'member', type: 'choice', label: word('member'), options: choices(from.members), required: true }] : []),
                ...(made ? [{ key: 'member', label: word('called'), required: true }, { key: 'members', type: 'several', label: word('members'), options: choices(from.members), required: true }] : []),
                { key: 'spread', type: 'choice', label: word('spread'), options: choices(from.spreads), required: true },
                { key: 'total', type: 'number', label: word('total'), when: ({ spread }) => spread && spread !== 'by_hand', required: true },
                { key: 'currency', label: word('currency'), hint: word('currencyHint'), required: true },
                ...each('amount', 'amountOf', ({ spread }) => spread === 'by_hand'),
                { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true },
                ...(may ? [{ key: 'with_pieces', type: 'yes_no', rest: true, label: word('withPieces', { what: inWords(may) }), hint: word('withPiecesHint'), wide: true }, ...each('pieces', 'piecesOf', ({ with_pieces: isAsked }) => isYes(isAsked)).map((one) => ({ ...one, rest: true }))] : []),
                { key: 'alert_at_percent', type: 'number', rest: true, start: '80', label: word('alertAt'), hint: word('alertAtHint') },
                { key: 'minds_the_pace', type: 'yes_no', rest: true, start: 'yes', label: word('pace'), hint: word('paceHint') },
            ];
        },
    };
}

/*
 * What a term of a contract says, in figures: the few that are the promise itself (`gistOf`), for a list and the head of its page, and every
 * field of it by name (`linesOf`), for whoever holds it against its passage. A figure is written as it was read, with no digit nobody said.
 */
import { countryName } from '../countries.js';
import { figure } from './agreed.js';
import { formatList } from '../format.js';
import { inOneLine } from '../bilingual.js';
import { sentenceOf } from '../strategy/words.js';
import { useI18n } from '../../i18n/index.js';

/** Each stands apart: in Arabic a currency, a percentage and the words between them would otherwise change places. */
const apart = (words) => `\u2068${words}\u2069`;
const MONEY = ['fixed', 'least_each', 'most_each'];

export function useTermSays() {
    const { t, tn, locale } = useI18n();
    const word = (key, values) => t(`enterprise.terms.${key}`, values);
    const say = (one) => sentenceOf(one, locale.value);
    const number = (value) => figure(value, locale.value);
    const share = (value) => `${number(value)}%`;
    const pieces = (value) => word('pieces', { n: number(value) });
    const money = ({ body }, value) => [number(value), body.currency].filter(Boolean).join(' ');
    const lasts = (days) => tn('enterprise.keep.lasts.days', Number(days), { n: number(days) });
    const weekday = (at) => new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, 1, 1 + at)));
    const reached = (term, value) => (term.body.measure === 'pieces' ? pieces(value) : money(term, value));
    const gives = (term, one) => (one.percent ? share(one.percent) : money(term, one.each ?? one.sum));

    const step = (term, one) => word(one.is_over ? 'stepAbove' : 'stepAt', { from: apart(reached(term, one.from)), gives: apart(one.percent ? share(one.percent) : word(one.each ? 'eachPiece' : 'once', { n: money(term, one.each ?? one.sum) })) });

    const said = (term, { key, type, choices }, value) => {
        if (type === 'steps') return value.map((one) => step(term, one));
        if (type === 'levels') return value.map((one) => word('level', { below: number(one.below), percent: number(one.percent) }));
        if (type === 'windows') return value.map((one) => `${weekday(one.day)} ${one.from}-${one.to}`);
        if (type === 'countries') return [formatList(value.map((code) => countryName(code, locale.value)), locale.value)];
        if (type === 'articles') return [word('articles', { n: number(value.length) })];
        if (type === 'flag') return [t(value ? 'app.yes' : 'app.no')];
        if (type === 'choice') return [say(choices.find((one) => one.value === value)?.title)];
        if (type === 'currency') return [value];
        if (key.endsWith('percent')) return [share(value)];
        if (MONEY.includes(key) || (key === 'least' && term.body.measure === 'amount')) return [money(term, value)];

        return [number(value)];
    };
    /** Every figure a field holds, as it was read: what somebody holds against the words. */
    const rawOf = (value) => (Array.isArray(value) ? value.flatMap(rawOf) : value !== null && typeof value === 'object' ? Object.values(value).flatMap(rawOf) : typeof value === 'boolean' ? [] : [String(value)]);
    const linesOf = (term, fields) => fields.filter(({ key }) => term.body[key] !== undefined).map((one) => ({ key: one.key, title: say(one.title), said: said(term, one, term.body[one.key]), raw: rawOf(term.body[one.key]) }));

    const per = (body) => (body.per ? word(`per.${body.per}`) : null);
    const over = (body) => (body.by ? word(`over.${body.by}`) : null);
    const stepsGist = (term) => {
        const { steps, ...body } = term.body;
        const [first, last] = [steps[0], steps.at(-1)];

        return { figure: steps.length === 1 ? gives(term, first) : word('range', { from: apart(gives(term, first)), to: apart(gives(term, last)) }), says: [first.each ? word('eachOne') : null, word(first.is_over ? 'above' : 'fromStep', { from: apart(reached(term, first.from)) }), over(body)] };
    };
    const GIST = {
        payment: (term, body) => ({ figure: body.days === undefined ? null : lasts(body.days), says: [body.early_percent && body.early_days ? word('early', { percent: apart(share(body.early_percent)), days: apart(lasts(body.early_days)) }) : null] }),
        delivery: (term, body) => ({ figure: body.days === undefined ? null : lasts(body.days), says: [body.of_work ? word('ofWork') : null] }),
        exclusive: (term, body) => ({ figure: body.countries ? formatList(body.countries.slice(0, 2).map((code) => countryName(code, locale.value)), locale.value) : null, says: [body.countries?.length > 2 ? word('andCountries', { n: number(body.countries.length - 2) }) : null], isWords: true }),
        price_list: (term, body) => ({ figure: body.currency ?? null, says: [word('pricesIn')] }),
        service_level: (term, body) => ({ figure: body.percent ? share(body.percent) : null, says: [word('ofTime')] }),
        credit: (term, body) => ({ figure: body.percent ? share(body.percent) : null, says: [per(body), body.most_percent ? word('atMost', { n: apart(share(body.most_percent)) }) : null] }),
        least_quantity: (term, body) => ({ figure: body.least ? reached(term, body.least) : null, says: [over(body)] }),
        tariff: (term, body) => ({ figure: [body.percent ? share(body.percent) : null, body.fixed ? money(term, body.fixed) : null].filter(Boolean).map(apart).join(' + ') || null, says: [per(body), body.least_each ? word('atLeast', { n: apart(money(term, body.least_each)) }) : null, body.most_each ? word('atMost', { n: apart(money(term, body.most_each)) }) : null] }),
    };
    /** The promise itself: its figure, or null where nobody read one, and what belongs to it in a few words. */
    const gistOf = (term) => {
        const one = term.body.steps?.length ? stepsGist(term) : (GIST[term.kind.value] ?? GIST.tariff)(term, term.body);

        return { isWords: false, ...one, figure: one.figure ? apart(one.figure) : null, says: inOneLine(one.says.filter(Boolean), locale.value) };
    };

    return { locale, word, say, number, share, money, lasts, reached, gives, linesOf, gistOf };
}

/* The form of a term. What a kind asks for is told by the server, so that a new field needs no page to change. */
import { countryOptions } from '../../../lib/countries.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseApi } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const PERCENTS = ['percent', 'early_percent', 'most_percent'];
/** What stands beside the body and is asked with it. */
const ABOUT = ['supplier', 'source', 'service', 'partner', 'owes', 'from', 'to', 'notice_days', 'claim_days', 'replaces', 'table'];
const IN_BODY = 'body.';

export function useTermForm() {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.terms.${key}`, values);
    const say = (one) => sentenceOf(one, locale.value);
    const api = useEnterpriseApi();
    const named = (list) => (list ?? []).map(({ value, title }) => ({ value, label: typeof title === 'string' ? title : say(title) }));
    const partners = async (words, which) => named((await api.get('/terms/partners', { search: words })).data[which]);
    const articles = async (words) => named((await api.get('/terms/articles', { search: words })).data);
    const days = () => Array.from({ length: 7 }, (_, at) => ({ value: at, label: new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, 1, 1 + at))) }));

    /** Who is on record already. Where nobody sends its name, its number is no name. */
    const onRecord = (one) => (one ? [{ value: one.value, label: say(one.title) ?? word('nameNotKnown') }] : []);
    /** A step says one thing of three: as soon as one box is filled, the other two leave. */
    const alone = (key) => (typed) => ['percent', 'sum', 'each'].every((other) => other === key || [null, undefined, ''].includes(typed[other]));

    /** The rows of a list, each of the same few boxes. */
    const rows = (known) => ({
        steps: { add: word('oneMoreStep'), hint: word('stepsHint'), of: [
            { key: 'from', type: 'number', label: word('stepFrom') }, { key: 'percent', type: 'percent', label: word('stepPercent'), when: alone('percent') }, { key: 'sum', type: 'number', label: word('stepSum'), when: alone('sum') },
            { key: 'each', type: 'number', label: word('stepEach'), when: alone('each') }, { key: 'is_over', type: 'yes_no', label: word('stepOver'), rest: true },
        ] },
        levels: { add: word('oneMoreStep'), of: [{ key: 'below', type: 'percent', label: word('levelBelow') }, { key: 'percent', type: 'percent', label: word('levelPercent') }] },
        windows: { add: word('oneMoreWindow'), of: [{ key: 'day', type: 'choice', label: word('windowDay'), options: days() }, { key: 'from', type: 'text', label: word('windowFrom'), placeholder: '02:00' }, { key: 'to', type: 'text', label: word('windowTo'), placeholder: '04:00' }] },
        articles: { add: word('oneMoreArticle'), of: [{ key: 'id', type: 'pick', label: word('article'), search: articles, options: known }] },
    });
    /** What nothing can be worked out without is told at its box as long as the passage has not said it. All the others may stay empty, which the foot says once. */
    const field = ({ key, title, type, choices, is_needed: isNeeded }, known, held) => {
        const isOpen = [null, undefined, ''].includes(held[IN_BODY + key]) || held[IN_BODY + key].length === 0;
        const base = { key: IN_BODY + key, label: say(title), hint: isNeeded && isOpen ? word('neededToWorkOut') : null };
        if (['steps', 'levels', 'windows', 'articles'].includes(type)) return { ...base, type: 'rows', startsEmpty: !isNeeded, ...rows(known)[type] };
        if (type === 'countries') return { ...base, type: 'several', options: countryOptions(locale.value) };
        if (type === 'choice') return { ...base, type: 'choice', options: named(choices) };

        return { ...base, type: { flag: 'yes_no', currency: 'text' }[type] ?? (PERCENTS.includes(key) ? 'percent' : 'number'), wide: false };
    };
    const isArticles = (key) => ['articles', 'not_articles'].includes(key);

    /** What a form opens with and what it sends are two shapes of one thing: the body lies flat among the other boxes. */
    const heldOf = (one) => ({
        ...Object.fromEntries(Object.entries(one.body).map(([key, value]) => [IN_BODY + key, isArticles(key) ? value.map((id) => ({ id })) : value])),
        supplier: one.supplier?.value, source: one.source?.value, service: one.service, partner: one.partner_name, owes: one.owes?.value, from: one.from, to: one.to, notice_days: one.notice_days, claim_days: one.claim_days, replaces: one.replaces,
    });
    const sentOf = (typed) => {
        const isInBody = ([key]) => key.startsWith(IN_BODY);
        const body = Object.fromEntries(Object.entries(typed).filter(isInBody).filter(([, value]) => value !== null).map(([key, value]) => [key.slice(IN_BODY.length), isArticles(key.slice(IN_BODY.length)) ? value.map(({ id }) => Number(id)).filter(Boolean) : value]));
        if (body.windows) body.windows = body.windows.map((its) => ({ ...its, day: Number(its.day) }));
        if (body.currency) body.currency = body.currency.toUpperCase();

        return { body, ...Object.fromEntries(ABOUT.map((key) => [key, typed[key] ?? null])) };
    };

    async function change(one, send) {
        const ids = [...(one.body.articles ?? []), ...(one.body.not_articles ?? [])];
        const [{ data: offered }, known] = await Promise.all([api.get('/terms/choices'), ids.length === 0 ? [] : api.get('/terms/articles', { ids }).then(({ data }) => named(data))]);
        const held = heldOf(one);
        /** What few contracts say stands under the rest, unless this one says it. */
        const rare = (key) => (held[key] === null || held[key] === undefined ? { rest: true } : {});
        const partner = { type: 'pick', hint: word('partHint') };

        return {
            about: one.partner ? `${say(one.kind.title)}: ${one.partner}` : say(one.kind.title), note: one.passage.words, title: word('changeTitle'), action: word('keep'), body: word('changeMeans'), said: word('kept'), held,
            fields: [
                ...(offered.forms[one.kind.value] ?? []).map((its) => field(its, known, held)),
                ...(one.kind.value === 'price_list' ? [{ key: 'table', type: 'choice', label: word('table'), hint: one.prices > 0 ? word('tableHeld', { n: one.prices }) : word(offered.tables.length > 0 ? 'tableHint' : 'noTable'), options: named(offered.tables) }] : []),
                { key: 'owes', type: 'choice', label: word('owes'), options: named(offered.owes) },
                { key: 'from', type: 'date', label: word('from') }, { key: 'to', type: 'date', label: word('to'), hint: word('toHint') },
                { key: 'notice_days', type: 'number', label: word('noticeDays') },
                { key: 'supplier', label: word('supplier'), search: (words) => partners(words, 'suppliers'), options: onRecord(one.supplier), ...partner },
                { key: 'source', label: word('source'), search: (words) => partners(words, 'sources'), options: onRecord(one.source), ...partner, ...rare('source') },
                ...(one.kind.value === 'service_level' ? [{ key: 'service', type: 'text', label: word('service'), hint: word('serviceHint'), options: named(one.source?.services) }] : []),
                { key: 'partner', type: 'text', label: word('partner'), hint: word('partnerHint'), ...rare('partner') },
                { key: 'claim_days', type: 'number', label: word('claimDays'), hint: word('claimHint'), ...rare('claim_days') },
                ...(one.could_replace.length > 0 ? [{ key: 'replaces', type: 'choice', label: word('replaces'), hint: word('replacesHint'), options: named(one.could_replace), ...rare('replaces') }] : []),
            ],
            send: (typed) => send({ ...sentOf(typed), version: one.version }),
        };
    }

    return { change, word, say, named };
}

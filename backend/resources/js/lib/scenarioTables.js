/*
 * The figures of a scenario's answer as tables, one kind of scenario at a time.
 *
 * Every table is `{ key, title, columns, rows, total?, notes?, said? }`. A column is
 * `{ key, label, kind }`, and `kind` says what its cells hold: `money`, `count` or `percent` a
 * metric, `answer` a word with its tone, and nothing for words. `none` is what an empty cell of
 * figures says, if anything, and `said` are reasons the page gives elsewhere.
 */
import { figure } from '../components/figureText.js';
import { formatBucket, formatDate, formatDateRange, formatList, formatNumber } from './format.js';
import { inLanguage, nameIn } from './legalRisk.js';
import { chargeText, oftenText } from './measuredOver.js';
import { isAvailable, isRange, rangeOf, unavailableText } from './metric.js';
import { decimalSign, decimalsOf, formatPercent } from './money.js';

const LINES = ['revenue', 'cost_of_sales', 'gross_profit', 'gross_margin_percent', 'operating_expenses', 'unclassified_expenses', 'net_profit'];
const TONES = { yes: 'positive', no: 'neutral', unknown: 'warning' };

/** An amount somebody supposed, as the metric a figure is printed from. */
const supposed = (value, currency) => (value === null || value === undefined ? null : { state: 'ok', value, currency, decimals: decimalsOf(value, 0) });

const unique = (list) => [...new Set(list.filter(Boolean))];

/** @param {object} answer `data` of an outcome or of a run. What it does to profit is `whatItDoes()`. */
export function scenarioTables(answer, reader) {
    return [
        ...employment(answer, reader),
        ...destinations(answer, reader),
        ...border(answer, reader),
        ...withheld(answer, reader),
        ...limits(answer, reader),
        ...rates(answer, reader),
    ].filter(({ rows }) => rows.length > 0);
}

/* A place is a column only where there is more than one to tell apart. */
function placeColumn(rows, { t }) {
    return new Set(rows.map(({ jurisdiction_id: place }) => place)).size > 1 ? [{ key: 'place', label: t('legal.scenario.where') }] : [];
}

/** "5%" for a rate written as "5.00": how many noughts it was kept with says nothing about it. */
export function share(rate, { locale }) {
    if (rate === null || rate === undefined) return null;
    const plain = String(rate).includes('.') ? String(rate).replace(/\.?0+$/, '') : String(rate);

    return figure(formatPercent(plain, { locale, decimals: decimalsOf(plain, 0) }));
}
const titled = (row, { locale }) => inLanguage(locale, row.title ?? row.label, row.title_ar ?? row.label_ar) ?? row.rule_key;

/**
 * What a duty comes to in practice, a line for each thing its rule states: the return and how often,
 * how long records are kept, the rate, and the questions it is still waiting for.
 *
 * @param {object} entry a row of `legal_impact`
 * @param {object} answer the scenario's answer, for the names of what it was asked
 */
export function termsOf(entry, { open_questions: open, answered }, reader) {
    const { t, tn, locale } = reader;
    const by = entry.crossing?.register_by;
    const waits = (entry.waiting_for ?? [])
        .map((input) => [...open, ...answered].find((one) => one.input === input))
        .filter(Boolean)
        .map((one) => inLanguage(locale, one.label, one.label_ar));

    return [
        entry.form && t('legal.scenario.files', { form: nameIn(entry.form), often: oftenText(entry.frequency, reader) }),
        entry.years && tn('legal.scenario.keptYears', entry.years),
        entry.months && tn('legal.scenario.keptMonths', entry.months),
        entry.rate_percent && share(entry.rate_percent, reader),
        by?.to && t('legal.scenario.registerBetween', { days: formatDateRange(by.from, by.to, locale) }),
        entry.because_of && t('legal.scenario.becauseOf', { activity: nameIn(inLanguage(locale, entry.because_of, entry.because_of_ar)) }),
        entry.applies === 'unknown' && waits.length > 0 && t('legal.expansion.turnsOn', { questions: formatList(waits, locale) }),
    ].filter(Boolean);
}

/**
 * Whose texts a list of duties was read from: one sentence where it is the same for all of them, and
 * a line under each where it is not. A text recorded without its authority says nothing about one.
 *
 * @param {Array<{issued_by?: Array}>} duties
 */
export function issuersOf(duties, { t, locale }) {
    const named = ({ issued_by: issuers }) => formatList((issuers ?? []).map((one) => nameIn(inLanguage(locale, one.name, one.name_ar))), locale);
    const all = unique(duties.map(named));
    const isOne = duties.length > 1 && all.length === 1 && duties.every(named);

    return {
        ofAll: isOne ? t('legal.scenario.allIssuedBy', { who: all[0] }) : null,
        of: (duty) => (isOne || !named(duty) ? null : t('legal.scenario.issuedBy', { who: named(duty) })),
    };
}

/** `[{ what, why }]` as sentences: each reason once, after everything it is the reason for. */
export function sayOnce(pairs, locale) {
    const reasons = new Map();
    for (const { what, why } of pairs) if (why) reasons.set(why, [...(reasons.get(why) ?? []), what]);

    return [...reasons].map(([why, all]) => `${formatList([...new Set(all)], locale)}: ${why}`);
}

const beforeAndAfter = ({ t }) => [
    { key: 'what', label: t('whatIf.column.line'), primary: true },
    { key: 'before', label: t('legal.scenario.now'), kind: 'money' },
    { key: 'after', label: t('legal.scenario.then'), kind: 'money' },
    { key: 'change', label: t('whatIf.column.change'), kind: 'money', signed: true },
];

const linesOf = ({ baseline, scenario, impact }, { t }) => LINES
    .filter((line) => baseline?.[line])
    .map((line) => ({ key: line, what: t(`whatIf.line.${line}`), before: baseline[line], after: scenario[line], change: impact[line].change, kind: line === 'gross_margin_percent' ? 'percent' : null }));

/* ── What it does to sales, to profit and to what is left ──────────────────────────────── */

/** An amount as a sentence prints it: one figure, or the two ends it lies between. */
function amountText(metric, { t, money }) {
    const range = rangeOf(metric);

    return range
        ? t('metric.rangeSpan', { low: money({ ...range, value: range.low }), high: money({ ...range, value: range.high }) })
        : money(metric);
}

const isKnown = (metric) => isAvailable(metric) || isRange(metric);
const lineOf = (part, key) => part.lines.find((line) => line.key === key);
const figuresOf = ({ lines }) => lines.flatMap(({ before, after, change }) => [before, after, change]).filter(Boolean);

/** What the scenario does is known in part at least. What a company earns today is no part of that. */
const saysSomething = ({ lines, made_of: of }) => of.some(({ amount }) => isKnown(amount)) || lines.some(({ after, change }) => isKnown(after) || isKnown(change));

/** The rules a tax was worked out by, but for those that found nothing to charge. */
const rulesUsed = ({ rules }) => rules.filter(({ base }) => base === null || decimalSign(base) !== 0);

/** "9.25% of 5,000.000 KWD: Tax on profit" for each rule that takes something, or would. */
function takenBy(part, reader) {
    const { t } = reader;
    const decimals = figuresOf(part).find((metric) => metric.decimals !== undefined)?.decimals;

    return rulesUsed(part).map((rule) => {
        const said = { rate: share(rule.rate_percent, reader), rule: nameIn(titled(rule, reader)) };

        return rule.base === null
            ? t('legal.scenario.effect.taxed', said)
            : t('legal.scenario.effect.taxedOn', { ...said, amount: reader.money({ value: rule.base, currency: rule.base_currency, decimals: decimals ?? decimalsOf(rule.base) }) });
    });
}

/** What was taken for a rate, with who stated it, or with its day where it is one Odoo keeps. */
const rateUsed = ({ from, to, rate, source, published_on: day }, { t, locale }) => t(`legal.scenario.effect.rate.${source}`, {
    one: figure('1', from), other: figure(formatNumber(rate, { locale, decimals: decimalsOf(rate, 0) }), to), date: formatDate(day, locale),
});

/** What the years after the first come to, where something is paid only once. */
function laterYears({ later, whose }, reader) {
    if (!isKnown(later?.profit)) return null;
    if (whose !== 'planned' && [later.profit, later.left].every((metric) => isAvailable(metric) && decimalSign(metric.value) === 0)) return reader.t('legal.scenario.effect.later.same');
    const said = { profit: amountText(later.profit, reader), left: isKnown(later.left) ? amountText(later.left, reader) : null };
    const kind = whose === 'planned' ? 'year' : 'change';

    return reader.t(`legal.scenario.effect.later.${said.left === null ? `${kind}Profit` : kind}`, said);
}

/** Why its figures are missing, each reason once. */
const reasonsOf = (part, { t, locale }) => unique([...figuresOf(part), part.why].map((metric) => metric?.state === 'unavailable' && unavailableText(metric, t, locale)));

/** What is said beneath the figures of one company, or of the companies together. */
function saidOf(part, unknown, reader) {
    const { t, locale } = reader;
    const why = part.why && unavailableText(part.why, t, locale);

    return [
        reasonsOf(part, reader).some((reason) => unknown.includes(reason)) && t('legal.scenario.effect.waits'),
        !unknown.includes(why) && !figuresOf(part).some((metric) => metric.state === 'unavailable' && unavailableText(metric, t, locale) === why) && why,
        ...part.notes.map((note) => inLanguage(locale, note.en, note.ar)),
        laterYears(part, reader),
        ...part.rates.map((rate) => rateUsed(rate, reader)),
    ].filter(Boolean);
}

const calledAs = ({ whose, name, name_ar: nameAr }, { t, locale }) => t(`legal.scenario.effect.of.${whose}`, { company: nameIn(inLanguage(locale, name, nameAr)) });

/** A line of the profit, or a cost on the way to it. */
const lineAs = (line, { locale }, under = []) => ({ key: line.key, what: inLanguage(locale, line.label, line.label_ar), under: under.filter(Boolean), before: line.before, after: line.after, change: line.change });

/**
 * One company as the scenario leaves it, or the companies together: what is sold, what that costs,
 * the profit, the tax on it, and what is left.
 *
 * What is paid to the owners is no cost, so it stands after the tax and not before the profit.
 */
function profitOf(part, answer, unknown, reader) {
    const { t, locale, placeOf } = reader;
    const has = (key) => part.lines.some((line) => line[key]);
    const [before, after, change] = ['before', 'after', 'change'].map(has);
    const into = change ? 'change' : 'after';
    const statedAs = ({ paid, stated_by: by }) => (by ? t(`legal.scenario.effect.paid.${paid}`, { stated: t(`legal.scenario.effect.statedBy.${by}`) }) : null);

    const sold = part.made_of.find(({ adds }) => adds);
    const costs = part.made_of.filter(({ adds }) => !adds).map((one) => ({
        key: `of-${one.key}`, what: inLanguage(locale, one.label, one.label_ar), under: [statedAs(one)].filter(Boolean), [into]: one.amount,
    }));
    const isPaidOut = answer.scenario_type === 'dividends';
    const compared = new Set((answer.effect.parts ?? []).filter(({ whose }) => whose !== 'group').map(({ jurisdiction_id: place }) => place)).size > 1;
    const place = compared ? placeOf(part.jurisdiction_id) : null;

    return {
        key: `effect-${part.whose}-${part.jurisdiction_id ?? ''}`,
        title: place ? t('legal.scenario.effect.in', { what: calledAs(part, reader), place: nameIn(place) }) : calledAs(part, reader),
        columns: [
            { key: 'what', label: t('whatIf.column.line'), primary: true },
            ...(before ? [{ key: 'before', label: t('legal.scenario.now'), kind: 'money' }] : []),
            ...(after ? [{ key: 'after', label: t(before ? 'legal.scenario.then' : 'legal.scenario.table.inAYear'), kind: 'money' }] : []),
            ...(change ? [{ key: 'change', label: t('whatIf.column.change'), kind: 'money', signed: true }] : []),
        ],
        rows: [
            lineAs(lineOf(part, 'sales'), reader, [sold && statedAs(sold)]),
            ...(isPaidOut ? [] : costs),
            lineAs(lineOf(part, 'profit'), reader),
            lineAs(lineOf(part, 'tax'), reader, takenBy(part, reader)),
            ...(isPaidOut ? costs : []),
        ],
        total: lineAs(lineOf(part, 'left'), reader),
        notes: saidOf(part, unknown, reader),
        said: unknown,
    };
}

/**
 * What a scenario does to sales, to profit and to what is left after tax: a table for the company,
 * or for each place compared, and one for the companies together.
 *
 * More sales and a move of sales start from the books and have their six figures in a table each. The
 * tax and what is left join those, so nothing is drawn twice. A table with nothing known in it is not
 * drawn at all: what is missing is what there is to say.
 *
 * @returns {{tables: Array, unknown: Array<{key: string, about: string[]}>, notes: string[]}} `unknown` is what nobody has stated, a row for each
 */
export function whatItDoes(answer, reader) {
    const { t, locale } = reader;
    const { parts = [], unknown: missing = [], notes = [], period = null } = answer.effect ?? {};
    const reasons = missing.map(({ en, ar }) => inLanguage(locale, en, ar));
    const fromTheBooks = { sales_growth: (part) => part === parts[0], relocation: ({ whose }) => whose !== 'group' }[answer.scenario_type] ?? (() => false);
    const others = parts.filter((part) => !fromTheBooks(part));
    const tables = [...sales(answer, reasons, reader), ...moved(answer, reasons, reader), ...others.filter(saysSomething).map((part) => profitOf(part, answer, reasons, reader))];

    return {
        tables,
        unknown: missing.map(({ key }, at) => ({ key, about: [reasons[at]] })),
        notes: [
            ...others.filter((part) => !saysSomething(part)).flatMap((part) => reasonsOf(part, reader)
                .filter((why) => !reasons.includes(why))
                .map((why) => t('legal.scenario.effect.withheld', { what: calledAs(part, reader), why }))),
            ...notes.map((note) => inLanguage(locale, note.en, note.ar)),
            period && tables.some(({ columns }) => columns.some(({ key }) => key === 'before')) && t('legal.scenario.effect.booksOf', { period: formatDateRange(period.from, period.to, locale) }),
        ].filter(Boolean),
    };
}

/** Higher sales or another price: the period's own figures, then what the tax leaves of them. */
function sales({ scenario_type: kind, financial, tax, effect }, unknown, reader) {
    if (!financial?.baseline) return [];

    const { t, locale } = reader;
    const taxed = tax.net_profit_after_tax;
    const part = kind === 'sales_growth' ? effect?.parts?.[0] : null;
    // Which company it is about is asked for beneath, and that is why there is no tax.
    const waits = unknown.length > 0 && tax.change?.state === 'unavailable';

    return [{
        key: 'sales',
        title: t('legal.scenario.table.sales'),
        columns: beforeAndAfter(reader),
        rows: [
            ...linesOf(financial, reader),
            ...(tax.baseline ? [{ key: 'tax', what: t('legal.scenario.table.tax'), under: part ? takenBy(part, reader) : [], before: tax.baseline, after: tax.scenario, change: tax.change }] : []),
        ],
        total: taxed ? { key: 'left', what: t('legal.scenario.table.left'), before: taxed.baseline, after: taxed.scenario, change: taxed.change } : null,
        notes: [
            waits && t('legal.scenario.effect.waits'),
            // Said of every tax on the page together, where the answer says it.
            !effect && inLanguage(locale, tax.note, tax.note_ar),
            isAvailable(financial.break_even?.revenue) && t('legal.scenario.table.breakEven', { amount: reader.money(financial.break_even.revenue) }),
        ],
        said: waits ? [unavailableText(tax.change, t, locale)] : [],
    }];
}

/** Both companies of a move, each in its own currency and taxed by the rules of its own place. */
function moved({ scenario_type: kind, financial, legs, effect }, unknown, reader) {
    if (kind !== 'relocation' || !financial) return [];

    return ['from', 'to'].filter((side) => financial[side]).map((side) => {
        const leg = legs.find((one) => one.side === side);
        const part = effect?.parts?.find(({ whose, lines }) => whose === side && lines.length > 0);
        const place = part && reader.placeOf(part.taxed_in);

        return {
            key: `moved-${side}`,
            title: inLanguage(reader.locale, leg?.name, leg?.name_ar),
            columns: beforeAndAfter(reader),
            rows: [
                ...linesOf(financial[side], reader),
                ...(part ? [lineAs(lineOf(part, 'tax'), reader, [place && reader.t('legal.scenario.effect.rulesOf', { place: nameIn(place) }), ...takenBy(part, reader)])] : []),
            ],
            total: part ? lineAs(lineOf(part, 'left'), reader) : null,
            notes: [
                side === 'from' && inLanguage(reader.locale, financial.note, financial.note_ar),
                ...(part ? saidOf(part, unknown, reader) : []),
            ],
            said: unknown,
        };
    });
}

/** What each contribution adds to a salary or takes from it, and each place's total where there are several. */
function employment({ employment: places = [] }, reader) {
    const { t, locale, placeOf } = reader;
    const contributions = places.flatMap((place) => place.contributions.map((one) => ({
        ...one,
        key: `${place.jurisdiction_id}-${one.rule_version_id}-${one.borne_by}`,
        place: placeOf(place.jurisdiction_id),
        what: titled(one, reader),
        who: t(`legal.scenario.table.borneBy.${one.borne_by}`),
        rate: one.rate_percent !== null
            ? t('legal.scenario.table.ofSalary', { share: share(one.rate_percent, reader) })
            : [
                t('legal.scenario.table.eachPerson', { amount: reader.money(supposed(one.amount_per_person, place.currency)) }),
                one.per && oftenText(one.per, reader),
            ].filter(Boolean).join(' '),
    })));

    return [
        ...(places.length > 1 ? [{
            key: 'places',
            title: t('legal.scenario.table.eachPlace'),
            columns: [
                { key: 'what', label: t('legal.scenario.where'), primary: true },
                { key: 'people', label: t('legal.scenario.form.people'), numeric: true },
                { key: 'salaries', label: t('legal.scenario.table.salaries'), kind: 'money' },
                { key: 'onTop', label: t('legal.scenario.table.onTop'), kind: 'money' },
                { key: 'cost', label: t('legal.scenario.table.cost'), kind: 'money' },
            ],
            rows: places.map((one) => ({
                key: one.jurisdiction_id, what: placeOf(one.jurisdiction_id), people: formatNumber(one.headcount, { locale }),
                salaries: one.salaries, onTop: one.employer_contributions, cost: one.employer_cost,
            })),
        }] : []),
        {
            key: 'contributions',
            title: t('legal.scenario.table.contributions'),
            columns: [
                { key: 'what', label: t('legal.scenario.table.contribution'), primary: true },
                ...placeColumn(contributions, reader),
                { key: 'who', label: t('legal.scenario.table.paidBy') },
                { key: 'rate', label: t('legal.scenario.table.rate') },
                { key: 'amount', label: t('legal.scenario.table.inAYear'), kind: 'money' },
            ],
            rows: contributions,
        },
    ];
}

/** Selling into places: whether each would ask for a registration, and what would be charged there. */
function destinations({ destinations: places = [] }, reader) {
    const { t, locale, placeOf } = reader;

    return [{
        key: 'destinations',
        title: t('legal.scenario.table.destinations'),
        columns: [
            { key: 'what', label: t('legal.scenario.form.destination'), primary: true },
            { key: 'sales', label: t('legal.scenario.form.salesThere'), kind: 'money' },
            { key: 'registration', label: t('legal.scenario.table.registration'), kind: 'answer' },
            { key: 'rate', label: t('legal.scenario.table.rate') },
            { key: 'tax', label: t('legal.scenario.table.charged'), kind: 'money' },
        ],
        rows: places.map((one) => ({
            key: one.jurisdiction_id,
            what: placeOf(one.jurisdiction_id),
            sales: supposed(one.sales, one.currency),
            registration: { tone: one.registration === 'yes' ? 'info' : TONES[one.registration], label: t(`legal.scenario.table.registers.${one.registration}`) },
            rate: share(one.rate_percent, reader) ?? t('legal.scenario.table.noRate'),
            tax: one.tax,
        })),
        notes: unique(places.map(({ tax }) => inLanguage(locale, tax?.meta?.reading, tax?.meta?.reading_ar))),
    }];
}

/** What is charged as goods come in, and on what. */
function border({ tax }, reader) {
    const { t, placeOf } = reader;
    const charges = (tax?.components ?? []).map((one, at) => ({ ...one, key: at, place: placeOf(one.jurisdiction_id), what: titled(one, reader), rate: share(one.rate_percent, reader) }));
    const place = placeColumn(charges, reader);

    return [{
        key: 'border',
        title: t('legal.scenario.table.border'),
        columns: [
            { key: 'what', label: t('legal.scenario.table.charge'), primary: true },
            ...place,
            { key: 'rate', label: t('legal.scenario.table.rate') },
            { key: 'amount', label: t('legal.scenario.amount'), kind: 'money' },
        ],
        rows: charges,
        total: place.length === 0 && charges.length > 1 ? { key: 'all', what: t('legal.scenario.table.all'), amount: tax.liability } : null,
    }];
}

/** A distribution made from several places: what each withholds, and what is left of it. One place is the lead itself. */
function withheld({ legal_impact: impact }, reader) {
    const { t, placeOf } = reader;
    const rows = impact.filter((one) => one.net_to_shareholder).map((one) => ({
        key: `${one.jurisdiction_id}-${one.rule_version_id}`, jurisdiction_id: one.jurisdiction_id, place: placeOf(one.jurisdiction_id),
        what: titled(one, reader), rate: share(one.rate_percent, reader), left: one.net_to_shareholder,
    }));

    return [{
        key: 'withheld',
        title: t('legal.scenario.table.withheld'),
        columns: [
            { key: 'what', label: t('legal.scenario.table.rule'), primary: true },
            ...placeColumn(rows, reader),
            { key: 'rate', label: t('legal.scenario.table.rate') },
            { key: 'left', label: t('legal.scenario.table.reaches'), kind: 'money' },
        ],
        rows: rows.length > 1 ? rows : [],
    }];
}

const HOW_IT_STANDS = { passed: 'warning', below: 'positive', elsewhere: 'neutral', unknown: 'warning' };

function standingOfLimit({ crossed, covers }) {
    if (crossed === false) return 'below';
    if (covers === 'no') return 'elsewhere';

    return crossed ? 'passed' : 'unknown';
}

/** A limit the supposed sales were held against, or may be. One written for others, with nothing held against it, is not. */
export const isALimitHere = ({ kind, rule_version_id: rule, crossed, covers }) => kind === 'registration_threshold' && rule !== null
    && (typeof crossed === 'boolean' || covers !== 'no');

/** Each registration limit against what was supposed, except the one the page leads with. */
function limits({ scenario_type: kind, legal_impact: impact }, reader) {
    const { t, locale, placeOf } = reader;
    const found = impact.filter(isALimitHere);
    const rows = found.map((one) => {
        const standing = standingOfLimit(one);

        return {
            key: `${one.jurisdiction_id}-${one.rule_version_id}-${one.side}`,
            jurisdiction_id: one.jurisdiction_id,
            place: placeOf(one.jurisdiction_id),
            what: titled(one, reader),
            limit: supposed(one.limit, one.limit_currency),
            against: one.supposed ?? one.unavailable ?? one.measured,
            room: one.headroom,
            standing: { tone: HOW_IT_STANDS[standing], label: t(`legal.scenario.table.limitIs.${standing}`) },
            month: one.crossing?.month ? formatBucket(`${one.crossing.month}-01`, 'month', locale, { long: true }) : null,
        };
    });
    const some = (key) => rows.some((row) => row[key]);

    return kind === 'threshold_crossing' && found.length === 1 ? [] : [{
        key: 'limits',
        title: t('legal.scenario.table.limits'),
        columns: [
            { key: 'what', label: t('legal.threshold.limitName'), primary: true },
            ...placeColumn(rows, reader),
            { key: 'limit', label: t('legal.threshold.limit'), kind: 'money' },
            ...(some('against') ? [{ key: 'against', label: t('legal.scenario.table.against'), kind: 'money', none: t('legal.scenario.notSupposed') }] : []),
            ...(some('room') ? [{ key: 'room', label: t('legal.threshold.headroom'), kind: 'money' }] : []),
            ...(some('month') ? [{ key: 'month', label: t('legal.scenario.table.month') }] : []),
            { key: 'standing', label: t('legal.scenario.stands'), kind: 'answer' },
        ],
        rows,
    }];
}

/** "9%", "1,200 AED each year", or what a relief leaves of it. */
function rateInWords(one, reader) {
    const { t, locale } = reader;
    const amount = one.amount ? reader.money(supposed(one.amount, one.amount_currency)) : null;
    const relieved = one.relief
        ? inLanguage(locale, one.relief_label, one.relief_label_ar) ?? t(`legal.scenario.table.${one.relief === 'full' ? 'exempt' : 'reduced'}`)
        : null;

    if (one.relief === 'full') return relieved;
    if (amount) return chargeText(amount, one.per, reader);

    return share(one.rate_percent, reader) ?? relieved;
}

/**
 * The rates a business of the supposed shape would fall under, with what each comes to where the
 * scenario states what it is charged on. One a tax on the profit was worked out by stands there, with
 * the part of the profit it is charged on.
 */
function rates({ tax, effect }, reader) {
    const { t, locale, placeOf } = reader;
    const idOf = ({ jurisdiction_id: place, rule_version_id: rule }) => `${place}-${rule}`;
    const used = (effect?.parts ?? []).flatMap(rulesUsed).filter(({ base }) => base !== null).map(idOf);
    const found = (tax?.rates ?? []).filter((one) => !used.includes(idOf(one)));
    const amounts = found.map(({ comes_to: amount }) => amount).filter(isKnown);
    const rows = found.map((one) => ({
        key: idOf(one), jurisdiction_id: one.jurisdiction_id, place: placeOf(one.jurisdiction_id),
        what: titled(one, reader), rate: rateInWords(one, reader), on: one.relief ? '' : reader.charged(one), comes: isKnown(one.comes_to) ? one.comes_to : null,
        applies: { tone: TONES[one.applies], label: t(`legal.scenario.applies.${one.applies}`) },
    }));

    return [{
        key: 'rates',
        title: t('legal.scenario.table.rates'),
        columns: [
            { key: 'what', label: t('legal.scenario.table.rule'), primary: true },
            ...placeColumn(rows, reader),
            { key: 'rate', label: t('legal.scenario.table.rate') },
            ...(rows.some(({ on }) => on) ? [{ key: 'on', label: t('legal.scenario.table.chargedOn'), none: t('legal.scenario.table.notStated') }] : []),
            ...(amounts.length > 0 ? [{ key: 'comes', label: t('legal.scenario.table.comesTo'), kind: 'money' }] : []),
            ...(found.some(({ applies }) => applies !== 'yes') ? [{ key: 'applies', label: t('legal.scenario.stands'), kind: 'answer' }] : []),
        ],
        rows,
        // Where everything is stated, why there is still no amount is said of the tax on the profit.
        notes: amounts.length > 0
            ? unique(amounts.map(({ meta }) => inLanguage(locale, meta?.reading, meta?.reading_ar)))
            : [(!effect || effect.unknown.length > 0) && t('legal.scenario.table.ratesNote')],
    }];
}

/* ── One thing beside another ──────────────────────────────────────────────────────────── */

const DIFFERS = ['only_first', 'only_second', 'not_settled'];

/**
 * A branch beside a company, or a company before and after: the duties that are not the same for
 * both, or may not be, then those that apply either way.
 */
export function differences(answer, reader) {
    const { comparisons, scenario_type: kind, legal_impact: impact } = answer;
    const { t, locale, placeOf } = reader;

    return comparisons.map((one, at) => {
        const dutyOf = (row) => impact.find((entry) => entry.rule_version_id === row.rule_version_id && entry.jurisdiction_id === row.jurisdiction_id && (one.side === undefined || entry.side === one.side));
        const issuers = issuersOf(one.rows.filter(({ effect }) => effect !== 'both'), reader);
        const rows = one.rows.map((row) => ({
            key: `${row.jurisdiction_id}-${row.rule_version_id}`,
            jurisdiction_id: row.jurisdiction_id,
            place: placeOf(row.jurisdiction_id),
            what: titled(row, reader),
            under: [...(dutyOf(row) ? termsOf(dutyOf(row), answer, reader) : [share(row.rate_percent, reader)]), row.effect !== 'both' && issuers.of(row)].filter(Boolean),
            effect: row.effect,
            kind: row.kind,
            ...Object.fromEntries(one.sides.map(({ key }) => [key, { tone: row.answers[key] === 'yes' ? 'info' : TONES[row.answers[key]], label: t(`legal.scenario.owed.${row.answers[key]}`) }])),
        }));
        const order = (row) => DIFFERS.indexOf(row.effect);

        return {
            key: at,
            title: inLanguage(locale, one.title, one.title_ar) ?? t(`legal.scenario.differs.${kind === 'new_branch' ? 'choice' : 'change'}`),
            columns: [
                { key: 'what', label: t('legal.scenario.duty'), primary: true },
                ...placeColumn(rows, reader),
                ...one.sides.map(({ key, en, ar }) => ({ key, label: inLanguage(locale, en, ar), kind: 'answer' })),
            ],
            rows: rows.filter((row) => row.effect !== 'both').sort((a, b) => order(a) - order(b)),
            notes: [issuers.ofAll],
            // A rate that applies either way is in the table of rates.
            same: rows.filter((row) => row.effect === 'both' && row.kind !== 'rate').map(({ what, under }) => [nameIn(what), ...under].join(': ')),
        };
    });
}

/* ── If the figures were different ─────────────────────────────────────────────────────── */

/** What the amount a scenario comes to is, where it is not all the tax there would be. */
const CHARGED = {
    hiring: 'hiring', dividends: 'dividends', import: 'import', new_market: 'customers', cross_border_saas: 'customers',
    new_branch: 'change', new_activity: 'change', structure_change: 'change', relocation: 'together',
};

/** What the profit of each of these is: all of it, or what changes in it. */
const PROFIT_OF = { new_entity: 'planned', relocation: 'together' };

const varies = (points, read) => new Set(points.map((point) => JSON.stringify(read(point)))).size > 1;
const amountOf = (metric) => (isRange(metric) ? [metric.low, metric.high] : isAvailable(metric) ? metric.value : null);
const isWithheld = ({ points }) => points.some(({ liability, profit, left }) => [liability, profit, left].some((metric) => metric?.reason === 'not_permitted'));

/** What an amount does to the profit where no column shows it: nothing, or something this page cannot say. */
function silenceOf(one, columns) {
    if (columns.some(([key]) => key === 'profit' || key === 'left')) return null;
    if (isWithheld(one)) return 'withheld';
    if (one.points.every(({ profit, left }) => [profit, left].some((metric) => metric?.state === 'unavailable'))) return 'unsaid';
    if (one.points.every(({ profit }) => profit === null)) return 'several';

    return columns.length === 0 ? 'steady' : null;
}

/**
 * What moves with one figure, a row for each step either side of it.
 *
 * A column that is the same on every row says nothing a sentence does not, so it is left out. Where
 * none is left the page says that nothing changes, unless the amounts are withheld from this reader
 * or not known: they may well change, and that is what the page says.
 */
export function ifDifferent({ scenario_type: kind, financial, sensitivity }, reader) {
    const { t, locale } = reader;
    const charge = t(`legal.scenario.different.charge.${CHARGED[kind] ?? 'tax'}`);
    /* An amount moves by a share of itself. A handful of people moves by one of them. */
    const stepOf = ({ change_percent: change, value, is_the_assumption: supposed }) => {
        if (change === null) return supposed ? t('legal.scenario.different.asSupposedBy', { by: formatNumber(value, { locale }) }) : formatNumber(value, { locale });
        if (supposed) return t('legal.scenario.different.asSupposed');

        return t(String(change).startsWith('-') ? 'legal.scenario.different.lower' : 'legal.scenario.different.higher', { by: share(String(change).replace('-', ''), reader) });
    };

    const levers = (financial?.sensitivity ?? []).map((one) => ({
        key: one.lever,
        title: inLanguage(locale, one.label, one.label_ar),
        columns: [
            { key: 'what', label: t('whatIf.column.change'), primary: true },
            { key: 'revenue', label: t('whatIf.line.revenue'), kind: 'money' },
            { key: 'net_profit', label: t('whatIf.line.net_profit'), kind: 'money' },
            { key: 'net_profit_after_tax', label: t('legal.scenario.table.left'), kind: 'money' },
        ].filter(({ key, kind }) => !kind || one.points.some((point) => amountOf(point[key]) !== null)),
        rows: one.points.map((point) => ({
            ...point,
            key: point.change_percent,
            what: point.is_the_assumption ? t('legal.scenario.different.asSupposedBy', { by: share(point.change_percent, reader) }) : share(point.change_percent, reader),
            supposed: point.is_the_assumption,
        })),
    }));

    const figures = sensitivity.filter(({ points }) => points.length > 0).map((one) => {
        const columns = [
            ['liability', 'money', (point) => amountOf(point.liability)],
            ['profit', 'money', (point) => amountOf(point.profit)],
            ['left', 'money', (point) => amountOf(point.left)],
            ['limits_crossed', 'count', (point) => point.limits_crossed],
            ['would_apply', 'count', (point) => point.would_apply],
        ].filter(([, , read]) => varies(one.points, read));
        const called = { liability: charge, profit: t(`legal.scenario.different.profit.${PROFIT_OF[kind] ?? 'change'}`), left: t(`legal.scenario.different.left.${PROFIT_OF[kind] ?? 'change'}`) };

        return {
            key: one.input,
            title: inLanguage(locale, one.label, one.label_ar),
            columns: [
                { key: 'what', label: t('legal.scenario.different.ifIt'), primary: true },
                ...columns.map(([key, of]) => ({ key, label: called[key] ?? t(`legal.scenario.different.${key}`), kind: of })),
            ],
            rows: columns.length === 0 ? [] : one.points.map((point) => ({
                key: point.change_percent ?? point.change,
                what: stepOf(point),
                supposed: point.is_the_assumption,
                liability: point.liability,
                profit: point.profit,
                left: point.left,
                limits_crossed: { state: 'ok', value: point.limits_crossed },
                would_apply: { state: 'ok', value: point.would_apply },
            })),
            silence: silenceOf(one, columns),
            steady: t(...(one.points[0].change_percent === null
                ? ['legal.scenario.different.steadyBetween', { what: inLanguage(locale, one.label, one.label_ar), low: formatNumber(one.points[0].value, { locale }), high: formatNumber(one.points.at(-1).value, { locale }) }]
                : ['legal.scenario.different.steady', { what: inLanguage(locale, one.label, one.label_ar), by: share(String(one.points[0].change_percent).replace('-', ''), reader) }])),
        };
    });
    const silent = (why) => figures.filter(({ silence }) => silence === why);

    return {
        tables: [...levers, ...figures.filter(({ columns }) => columns.length > 1)],
        steady: silent('steady').map(({ steady }) => steady),
        silent: ['withheld', 'unsaid', 'several'].filter((why) => silent(why).length > 0)
            .map((why) => t(`legal.scenario.different.${why}`, { what: formatList(silent(why).map(({ title }) => title), locale) })),
        fixed: sayOnce(sensitivity.filter(({ points }) => points.length === 0).map((one) => ({
            what: inLanguage(locale, one.label, one.label_ar), why: inLanguage(locale, one.reason, one.reason_ar),
        })), locale),
    };
}

/** Why the figures of a move or of a sales scenario could not be worked out, where that is the answer. */
export function whyNoFigures({ financial }, { t, locale }) {
    return financial && !financial.baseline && !financial.from && financial.revenue ? unavailableText(financial.revenue, t, locale) : null;
}

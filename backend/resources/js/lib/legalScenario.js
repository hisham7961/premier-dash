/*
 * A scenario in words, and what somebody typed about one as the question the server keeps.
 *
 * A scenario holds what was supposed and never a figure, so everything that goes out from here is
 * the reader's own supposition.
 */
import { figure } from '../components/figureText.js';
import { formatDate, formatDateRange, formatList, formatNumber } from './format.js';
import { inLanguage, nameIn, today } from './legalRisk.js';
import { windowText } from './measuredOver.js';
import { decimalsOf, formatDecimal, formatPercent } from './money.js';

/* ── The kinds, and where one stands ───────────────────────────────────────────────────── */

/** The kinds as an owner thinks of them. */
const GROUPS = {
    selling: ['sales_growth', 'new_market', 'cross_border_saas', 'import', 'threshold_crossing'],
    company: ['new_entity', 'new_branch', 'new_activity', 'structure_change', 'relocation'],
    people: ['hiring', 'dividends'],
};

/** @param {Record<string, object>} kinds `data` of the catalogue. A kind added later joins the last group. */
export function kindsByGroup(kinds) {
    const known = Object.values(GROUPS).flat();
    const later = Object.keys(kinds).filter((kind) => !known.includes(kind));

    return Object.entries({ ...GROUPS, people: [...GROUPS.people, ...later] })
        .map(([key, members]) => ({ key, kinds: members.filter((kind) => kinds[kind]?.modelled) }))
        .filter(({ kinds: members }) => members.length > 0);
}

/** The thread a kind belongs to: what is sold, the company itself, or its people. A kind added later joins the last. */
export const groupOf = (kind) => Object.keys(GROUPS).find((key) => GROUPS[key].includes(kind)) ?? 'people';

export const STANDING_TONES = { blocked: 'warning', not_asked: 'neutral', waiting: 'info', approved: 'info', rejected: 'warning', adopted: 'positive' };

/** A plan whose rules have changed cannot be answered, whatever was agreed about it. */
export const standingOf = ({ runnable, adoption }) => (runnable ? adoption.state : 'blocked');

/** Whose decision it is: a company on file, one nobody has formed, or whichever companies are in view. */
export function aboutWhom(scenario, { t, locale }) {
    if (scenario.is_about_a_prospect) return t('legal.expansion.notFormed');

    return inLanguage(locale, scenario.legal_entity, scenario.legal_entity_ar) ?? (scenario.scenario_type === 'sales_growth' ? t('legal.scenario.inView') : null);
}

/* ── What was supposed, in words ───────────────────────────────────────────────────────── */

const amount = (value, currency, locale) => figure(formatDecimal(value, { decimals: decimalsOf(value, 0), locale }), currency);
const percent = (value, locale) => figure(formatPercent(value, { locale, decimals: decimalsOf(value, 0) }));

/** "United Arab Emirates" for the id of one of the places a scenario names. */
export const placeCalled = (scenario, locale) => (id) => {
    const place = scenario.places.find((one) => one.id === Number(id));

    return place ? inLanguage(locale, place.name, place.name_ar) : null;
};

/**
 * One thing supposed, as a line prints it.
 *
 * @param {object} one a row of `assumptions`
 * @param {{currency: string|null, placeOf: Function, companyOf: Function, t: Function, tn: Function, locale: string}} reader
 */
export function supposedInWords(one, { currency, placeOf, companyOf, t, tn, locale }) {
    const { kind, value } = one;

    if (kind === 'decimal') return amount(value, currency, locale);
    if (kind === 'percent') return percent(value, locale);
    if (kind === 'integer') return formatNumber(value, { locale });
    if (kind === 'rate') return formatNumber(value, { locale, decimals: decimalsOf(value, 0) });
    if (kind === 'boolean') return t(value ? 'app.yes' : 'app.no');
    if (kind === 'date') return formatDate(value, locale);
    if (kind === 'period') return formatDateRange(value.from, value.to, locale);
    if (kind === 'entity') return companyOf(value);
    if (kind === 'codes') return inLanguage(locale, one.says, one.says_ar) ?? formatList(value.map(nameIn), locale);
    if (kind === 'amounts_by_jurisdiction') {
        return formatList(Object.entries(value).map(([place, sales]) => t('legal.scenario.amountIn', { amount: amount(sales, currency, locale), place: nameIn(placeOf(place)) })), locale);
    }
    if (kind === 'bands') {
        return formatList(value.map(({ headcount, annual_salary: salary }) => tn('legal.scenario.band', headcount, { amount: amount(salary, currency, locale) })), locale);
    }

    return inLanguage(locale, one.says, one.says_ar) ?? String(value);
}

/** What tells one question from another of its kind, by what it is measured in. */
const TELLS = ['decimal', 'amounts_by_jurisdiction', 'bands', 'percent'];

/**
 * The first amount or share a scenario supposes, as its row in the list says it: "Customs value: 185,000 AED". Nothing
 * where it supposes none.
 *
 * @param {object} scenario a row of `/legal/simulations`
 * @param {object} catalogue the whole answer of `/legal/simulation-types`
 */
export function supposedAtOnce(scenario, catalogue, reader) {
    const asks = Object.entries(catalogue?.meta?.fields?.[scenario.scenario_type] ?? {});
    const inputs = scenario.definition?.inputs ?? {};
    const [name, [kind] = []] = asks.find(([input, [of]]) => TELLS.includes(of) && inputs[input] !== undefined && inputs[input] !== null) ?? [];
    const label = name && catalogue.meta.field_labels?.[name];
    if (!label) return null;

    const value = supposedInWords({ kind, value: inputs[name] }, { ...reader, currency: inputs.currency ?? null, placeOf: placeCalled(scenario, reader.locale) });

    return kind === 'bands' ? value : `${inLanguage(reader.locale, label.en, label.ar)}: ${value}`;
}

const currencyOf = (unit) => (/^currency:([A-Z]{3})$/.exec(unit ?? '') ?? [])[1] ?? null;

/** What the author said to a question a rule asked. */
export function answerInWords(one, { t, locale }) {
    const said = inLanguage(locale, one.says, one.says_ar);

    if (said) return said;
    if (typeof one.value === 'boolean') return t(one.value ? 'app.yes' : 'app.no');
    if (Array.isArray(one.value)) return formatList(one.value.map((value) => nameIn(String(value))), locale);
    if (one.type === 'decimal' || one.type === 'integer') return amount(one.value, currencyOf(one.unit), locale);
    if (one.type === 'date') return formatDate(one.value, locale);

    return String(one.value);
}

/** "Sales volume up 10%": an assumption of the kind `change`. */
export function leverInWords({ label, label_ar: labelAr, value: change }, { t, locale }) {
    const down = String(change).startsWith('-');

    return t(down ? 'legal.scenario.lower' : 'legal.scenario.higher', { what: inLanguage(locale, label, labelAr), by: percent(String(change).replace('-', ''), locale) });
}

/* ── The form ──────────────────────────────────────────────────────────────────────────── */

/** The kinds worked out from a company's own books, which cover a stretch of time. */
const FROM_THE_BOOKS = ['sales_growth', 'relocation'];
export const isFromTheBooks = (kind) => FROM_THE_BOOKS.includes(kind);

const RANGES = ['last_month', 'last_quarter', 'year_to_date', 'last_year', 'last_365_days', 'custom'];
const AMOUNTS = ['decimal', 'amounts_by_jurisdiction', 'bands'];

/** What is asked of each destination stands in one line of the form, whichever input of the question keeps it. */
const COLUMN_OF = { sales_by_jurisdiction: 'sales', costs_by_jurisdiction: 'costs', entry_cost_by_jurisdiction: 'entry' };

/** The input whose codes in the rules another one takes. */
const CODES_OF = { from_form: 'entity_form', to_form: 'entity_form' };

/** The inputs of a kind, `[name, { kind, required }]`, in the order the server asks for them. */
const inputsOf = (kind, { meta }) => Object.entries(meta.fields[kind])
    .map(([name, [of, required]]) => [name, { kind: of, required }])
    .filter(([name], at, all) => name !== 'currency' || all.some(([, { kind: of }]) => AMOUNTS.includes(of)));

/**
 * The fields of one kind.
 *
 * @param {string} kind
 * @param {object} catalogue the whole answer of `/legal/simulation-types`
 * @param {{places: Array, companies: Array, countries: Array, currencies: string[], currency: string, codes: object, levers: Array, company: number|null}} offered
 */
export function fieldsOf(kind, catalogue, offered, { t, locale }) {
    const asks = inputsOf(kind, catalogue);
    const ofEachPlace = asks.filter(([, { kind: of }]) => of === 'amounts_by_jurisdiction');
    const words = (name) => {
        const { en, ar, help, help_ar: helpAr } = catalogue.meta.field_labels[name];

        return { label: inLanguage(locale, en, ar), hint: inLanguage(locale, help, helpAr) };
    };
    const named = (name) => (offered.codes?.[CODES_OF[name] ?? name] ?? []).map(({ code, label, label_ar: labelAr }) => ({ value: code, label: inLanguage(locale, label, labelAr) ?? code }));
    const own = {
        code: (name) => ({ type: 'text', options: named(name) }),
        codes: (name) => ({ type: 'words', options: named(name) }),
        decimal: () => ({ type: 'number' }),
        integer: () => ({ type: 'number' }),
        rate: () => ({ type: 'number' }),
        percent: () => ({ type: 'percent' }),
        date: () => ({ type: 'date' }),
        boolean: () => ({ type: 'yes_no', placeholder: t('legal.scenario.form.notSaid') }),
        country: () => ({ type: 'choice', options: offered.countries, placeholder: t('legal.scenario.form.notSaid') }),
        product_kind: () => ({ type: 'choice', options: ['goods', 'service'].map((value) => ({ value, label: t(`legal.scenario.form.sells.${value}`) })), placeholder: t('legal.scenario.form.notSaid') }),
        entity: () => ({ type: 'choice', options: offered.companies }),
        currency: () => ({ type: 'choice', options: offered.currencies.map((code) => ({ value: code, label: code })), start: offered.currency }),
        amounts_by_jurisdiction: () => ({
            key: 'destinations',
            type: 'rows',
            label: t('legal.scenario.table.destinations'),
            hint: null,
            required: true,
            add: t('legal.scenario.form.addDestination'),
            of: [
                { key: 'place', type: 'choice', label: t('legal.scenario.form.destination'), options: offered.places, required: true },
                ...ofEachPlace.map(([name, { required }]) => ({
                    ...words(name), ...(COLUMN_OF[name] === 'sales' ? { label: t('legal.scenario.form.salesThere') } : {}), key: COLUMN_OF[name], type: 'number', required,
                })),
            ],
        }),
        bands: () => ({
            type: 'rows',
            add: t('legal.scenario.form.addBand'),
            of: [
                { key: 'headcount', type: 'number', label: t('legal.scenario.form.people'), required: true },
                { key: 'annual_salary', type: 'number', label: t('legal.scenario.form.salary'), required: true },
            ],
        }),
    };
    const field = ([name, { kind: of, required }]) => ({ key: name, required, ...words(name), ...own[of](name, required) });
    const placesAreNamed = ofEachPlace.length > 0 || asks.some(([, { kind: of }]) => of === 'entity');

    /* What a kind cannot be asked without comes first, then where and for whom and on which day, then what makes the answer whole. */
    const asked = asks.filter((one) => !ofEachPlace.slice(1).includes(one) && one[0] !== 'exchange_rate');
    const must = asked.filter(([, { kind: of, required }]) => required || of === 'currency');
    const optional = asked.filter((one) => !must.includes(one));
    const later = asks.filter(([input]) => input === 'exchange_rate');

    return [
        { key: 'name', type: 'text', label: t('legal.scenario.form.name'), required: true, wide: true },
        ...(kind === 'sales_growth' ? [{
            key: 'changes',
            type: 'rows',
            label: t('legal.scenario.form.changes'),
            hint: t('legal.scenario.form.changesHint'),
            required: true,
            add: t('legal.scenario.form.addChange'),
            of: [
                { key: 'lever', type: 'choice', label: t('legal.scenario.form.lever'), options: offered.levers, required: true },
                { key: 'way', type: 'choice', label: t('legal.scenario.form.way'), options: ['up', 'down'].map((value) => ({ value, label: t(`legal.scenario.form.${value}`) })), start: 'up', required: true },
                { key: 'by', type: 'percent', label: t('legal.scenario.form.by'), required: true },
            ],
        }] : []),
        ...must.map(field),
        ...(placesAreNamed ? [] : [{ key: 'jurisdiction_ids', type: 'several', label: t('legal.scenario.where'), hint: t('legal.scenario.form.whereHint'), options: offered.places, required: true }]),
        ...(kind === 'relocation' ? [] : [{ key: 'legal_entity_id', type: 'choice', label: t('legal.scenario.form.company'), options: offered.companies, placeholder: t(kind === 'sales_growth' ? 'legal.scenario.inView' : 'legal.expansion.notFormed'), start: kind === 'sales_growth' ? offered.company : null }]),
        ...(isFromTheBooks(kind) ? [
            { key: 'range', type: 'choice', label: t('legal.scenario.form.range'), hint: t('legal.scenario.form.rangeHint'), options: RANGES.map((value) => ({ value, label: t(`range.${value}`) })), start: 'last_quarter', required: true },
            { key: 'start', type: 'date', label: t('legal.scenario.form.start'), required: true, when: ({ range }) => range === 'custom' },
            { key: 'end', type: 'date', label: t('legal.scenario.form.end'), required: true, when: ({ range }) => range === 'custom' },
        ] : []),
        ...Object.entries(catalogue.meta.common_fields).map(([name, [of, required]]) => field([name, { kind: of, required }])),
        ...optional.map(field),
        /* The rest begins with what it nearly always is. */
        ...later.map((one) => ({ ...field(one), rest: true })),
        { key: 'as_of', type: 'date', label: t('legal.scenario.rulesOn'), hint: t('legal.scenario.form.rulesOnHint'), start: today(), required: true, rest: true },
        { key: 'opens', type: 'choice', label: t('legal.scenario.form.opens'), hint: t('legal.scenario.form.opensHint'), options: ['me', 'colleagues'].map((value) => ({ value, label: t(`legal.scenario.form.openTo.${value}`) })), start: 'me', required: true, rest: true },
        { key: 'description', type: 'long', label: t('legal.scenario.form.note'), rest: true },
    ];
}

/** What the form opens with when a question that is already written is changed. */
export function heldIn(scenario) {
    const { as_of: asOf, jurisdiction_ids: places = [], ...inputs } = scenario.definition.stored_definition;
    const { range, assumptions } = scenario.financial_definition;
    const ofEachPlace = Object.entries(COLUMN_OF);

    return {
        ...Object.fromEntries(Object.entries(inputs).filter(([input]) => !COLUMN_OF[input])),
        name: scenario.name,
        description: scenario.description,
        legal_entity_id: scenario.legal_entity_id,
        opens: scenario.shared ? 'colleagues' : 'me',
        as_of: asOf,
        jurisdiction_ids: places,
        destinations: places.map((place) => ({ place, ...Object.fromEntries(ofEachPlace.map(([input, column]) => [column, inputs[input]?.[place] ?? ''])) })),
        range: range?.start ? 'custom' : range?.preset,
        start: range?.start,
        end: range?.end,
        changes: (assumptions ?? []).map(({ lever, change_percent: change }) => ({
            lever,
            way: String(change).startsWith('-') ? 'down' : 'up',
            by: String(change).replace('-', ''),
        })),
    };
}

/** A sentence of ours in the shape a refusal of the server has, for the same place beside the button. */
export function refuse(sentence) {
    throw Object.assign(new Error(sentence), { payload: { details: [{ en: sentence, ar: sentence }] } });
}

/** Without what nobody filled in. */
const said = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== null && value !== ''));

/**
 * The request for what was typed.
 *
 * @param {object} typed what the form sends
 * @param {(id: number) => number|null} placeOfCompany where a company is registered
 */
export function bodyOf(kind, typed, catalogue, { placeOfCompany, answers = {}, t }) {
    const { name, description, opens, legal_entity_id: company, as_of: asOf, jurisdiction_ids: places, destinations, changes, range, start, end, ...rest } = typed;
    const inputs = said(rest);
    let where = (places ?? []).map(Number);

    if (destinations) {
        where = destinations.map(({ place }) => Number(place)).filter(Boolean);
        if (new Set(where).size < where.length) refuse(t('legal.scenario.form.twice'));

        for (const [input, column] of Object.entries(COLUMN_OF)) {
            const stated = destinations.filter((row) => row[column] !== undefined);
            if (stated.length > 0) inputs[input] = Object.fromEntries(stated.map((row) => [row.place, row[column]]));
        }
    }

    if (kind === 'relocation') {
        const both = [inputs.from_legal_entity_id, inputs.to_legal_entity_id].filter(Boolean).map(Number);
        where = [...new Set(both.map(placeOfCompany))].filter(Boolean);
        if (both.length === 2 && where.length === 0) refuse(t('legal.scenario.form.nowhere'));
    }

    if (inputs.salary_bands) inputs.salary_bands = inputs.salary_bands.map((band) => ({ ...band, headcount: Number(band.headcount) }));

    // A currency beside no amount says nothing.
    if (!inputsOf(kind, catalogue).some(([input, { kind: of }]) => AMOUNTS.includes(of) && inputs[input] !== undefined)) delete inputs.currency;

    return {
        name,
        description: description ?? null,
        shared: opens === 'colleagues',
        scenario_type: kind,
        legal_entity_id: company ? Number(company) : null,
        legal_definition: { as_of: asOf, jurisdiction_ids: where, ...inputs, answers },
        ...(isFromTheBooks(kind) ? { range, ...(range === 'custom' ? { start, end } : {}) } : {}),
        ...(kind === 'sales_growth' ? {
            assumptions: (changes ?? []).filter(({ lever, by }) => lever || by).map(({ lever, way, by }) => ({
                lever,
                change_percent: way === 'down' ? `-${String(by ?? '').replace(/^-/, '')}` : by,
            })),
        } : {}),
    };
}

/** The same question said again: with an answer to what a rule asked, or on another day. */
export function restated(scenario, { answers = {}, asOf = null } = {}) {
    const { stored_definition: stored } = scenario.definition;
    const { range, assumptions, currency } = scenario.financial_definition;

    return {
        name: scenario.name,
        description: scenario.description,
        shared: scenario.shared,
        scenario_type: scenario.scenario_type,
        legal_entity_id: scenario.legal_entity_id,
        legal_definition: { ...stored, as_of: asOf ?? stored.as_of, answers: { ...stored.answers, ...answers } },
        ...(range?.start ? { range: 'custom', start: range.start, end: range.end } : { range: range?.preset }),
        ...(currency ? { currency } : {}),
        ...(scenario.scenario_type === 'sales_growth' ? { assumptions } : {}),
    };
}

/* ── The questions the rules ask ───────────────────────────────────────────────────────── */

/** One entry for each thing asked, whichever places and rules ask it. */
export function questionsAsked(questions) {
    const asked = new Map();

    for (const one of questions) {
        const before = asked.get(one.input);
        const rules = [...(before?.asked_by ?? []), ...one.asked_by];
        asked.set(one.input, { ...(before ?? one), asked_by: rules.filter((rule, at) => rules.findIndex(({ rule_version_id: id }) => id === rule.rule_version_id) === at) });
    }

    return [...asked.values()];
}

/** "Taxable turnover, in AED": what is asked for, with the unit it is asked in. */
export function questionInWords(one, { t, locale }) {
    const label = inLanguage(locale, one.label, one.label_ar);
    const currency = currencyOf(one.unit);

    return currency ? t('legal.scenario.inCurrency', { what: label, currency }) : label;
}

const FIELD_OF = { boolean: 'yes_no', decimal: 'number', integer: 'number', date: 'date' };

/** The fields of the answers: what has been said already first, then what is still open. */
export function answerFields(questions, { countries, t, tn, locale }) {
    return questions.map((one) => {
        const several = one.reads !== 'one';
        const listed = one.type === 'country_code' ? countries : one.values.map(({ value, en, ar }) => ({ value, label: inLanguage(locale, en, ar) }));
        const rules = formatList(one.asked_by.map((rule) => nameIn(inLanguage(locale, rule.title, rule.title_ar) ?? rule.rule_key)), locale);
        const over = one.period ? t('legal.scenario.askedOver', { window: windowText(one.period, { t, tn }) }) : null;

        return {
            key: one.input,
            label: questionInWords(one, { t, locale }),
            // Nothing says who asks where one rule is being looked at and its name is already there.
            hint: [over, rules && t('legal.scenario.askedBy', { rules })].filter(Boolean).join(' '),
            wide: true,
            ...(listed.length > 0
                ? { type: several ? 'several' : 'choice', options: listed, placeholder: t('legal.scenario.form.notSaid') }
                : { type: several ? 'words' : FIELD_OF[one.type] ?? 'text', options: one.suggested.length > 0 || several ? one.suggested.map((value) => ({ value, label: value })) : undefined, placeholder: FIELD_OF[one.type] === 'yes_no' ? t('legal.scenario.form.notSaid') : undefined }),
        };
    });
}

/*
 * Writing a rule: the boxes for each part of it, and the rule those boxes make.
 *
 * Every choice comes from the server's own grammar (`GET /legal/rule-grammar`), so nothing can be
 * asked for here that a rule cannot hold. Nobody types the rule itself.
 */
import { countryName, countryOptions } from './countries.js';
import { formatDate, formatList } from './format.js';
import { openWith, shownFields } from './formFields.js';
import { months, offered } from './legalLaw.js';
import { inOneLine, said } from './legalDuty.js';

const CURRENCY = 'currency';
const LISTS = ['set', 'ordered_set'];
const WORDS = ['string', 'country_code'];

/** A figure counted in money names its currency, which is typed beside it. */
const inMoney = (unit) => String(unit ?? '').startsWith('currency:');
const unitHeld = (key, unit) => (inMoney(unit) ? { [key]: CURRENCY, [`${key}_currency`]: unit.slice('currency:'.length) } : unit ? { [key]: unit } : {});
const unitOf = (key, body) => (body[key] === CURRENCY ? `currency:${String(body[`${key}_currency`] ?? '').toUpperCase()}` : body[key]);

function unitFields(key, { label, offers, required, start, when = () => true }, { t, locale }) {
    return [
        { key, type: 'choice', label, options: [{ value: CURRENCY, label: t('legal.law.money') }, ...offered(offers.units, locale)], required, start, when },
        { key: `${key}_currency`, type: 'text', label: t('legal.place.currency'), hint: t('legal.place.currencyHint'), required: true, when: (values) => when(values) && values[key] === CURRENCY },
    ];
}

/* ── What it gives ─────────────────────────────────────────────────────────────────────── */

const NUMBERS = ['decimal', 'integer', 'years', 'period_days', 'day'];
const WHOLE = ['integer', 'years', 'period_days', 'day', 'month'];

/* What a percentage is a share of is asked for once. The answer says which field of the rule it is kept
   in, and what it asks for beside it stands in braces: `taxable_profit:{from}-{to}:{currency}`. */

const PART = /\{(\w+)\}/g;
const asksFor = ({ sets }, part) => Object.values(sets).some((said) => said.includes(`{${part}}`));

/** The answers that go with the tax and the unit already given. Words on record stay on offer, or they would be lost unseen. */
const sharesFor = (answers, { tax, unit, share_words: words }) => answers.filter((one) => (!tax || !one.taxes || one.taxes.includes(tax))
    && (!unit || !one.in || one.in === (unit === CURRENCY ? 'money' : unit) || (Boolean(words) && asksFor(one, 'words'))));

const shareIn = (answers, values) => sharesFor(answers, values).find(({ code }) => code === values.share_of);

function shareFields(field, answers, { t, locale }) {
    const asks = (part) => (values) => { const one = shareIn(answers, values); return one !== undefined && asksFor(one, part); };

    return [
        { ...field, type: 'choice', options: (values) => offered(sharesFor(answers, values), locale) },
        { key: 'share_from', type: 'number', label: t('legal.law.shareFrom'), required: true, when: asks('from') },
        { key: 'share_to', type: 'number', label: t('legal.law.shareTo'), hint: t('legal.law.shareToHint'), when: asks('to') },
        { key: 'share_currency', type: 'text', label: t('legal.place.currency'), hint: t('legal.place.currencyHint'), required: true, when: asks('currency') },
        { key: 'share_words', type: 'text', label: t('legal.law.shareWords'), required: true, when: asks('words') },
    ];
}

/** The parts of `said` where it is written the way `pattern` is, by name, or null. */
function partsOf(pattern, said) {
    const names = [...pattern.matchAll(PART)].map(([, name]) => name);
    const shape = pattern.split(/\{\w+\}/).map((plain) => plain.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('(.*)');
    const found = new RegExp(`^${shape}$`, 's').exec(said);

    return found && Object.fromEntries(names.map((name, at) => [`share_${name}`, found[at + 1]]));
}

function shareHeld({ writes }, answers, outcome) {
    const field = writes.find((one) => outcome[one]);
    if (!field) return {};

    for (const { code, sets, was } of answers) {
        const parts = [sets, was].map((one) => (one?.[field] ? partsOf(one[field], outcome[field]) : null)).find(Boolean);
        if (parts) return { share_of: code, ...parts };
    }

    return {};
}

function shareOf(answers, body) {
    const sets = answers.find(({ code }) => code === body.share_of)?.sets ?? {};
    const part = (_, name) => (name === 'currency' ? String(body.share_currency ?? '').toUpperCase() : body[`share_${name}`] ?? '');

    return Object.fromEntries(Object.entries(sets).map(([field, pattern]) => [field, pattern.replace(PART, part)]));
}

/**
 * The boxes for what one kind of rule states where it applies.
 *
 * @param {object} kind one of the grammar's `kinds`
 * @param {Array<{key: string, kind: {code: string}}>} rules the rules already in this version, which one rule can name
 */
export function outcomeFields(kind, offers, rules, { t, locale }) {
    return kind.fields.flatMap(({ field: key, type, required, label, hint, in_both_languages: both, list, beside }) => {
        const field = {
            key, label: said(label, locale), hint: hint ? said(hint, locale) : undefined, required: required || beside?.needed === true,
            // Some are asked only beside certain answers to another question.
            ...(beside ? { when: (values) => beside.is.includes(values[beside.field]) } : {}),
        };

        if (type === 'unit') return unitFields(key, { label: field.label, offers, required }, { t, locale });
        if (type === 'share_of') return shareFields(field, offers.lists[list], { t, locale });
        if (type === 'boolean') return [{ ...field, type: 'yes_no' }];
        if (type === 'month') return [{ ...field, type: 'choice', options: months(locale) }];
        if (type === 'rule_key') return [{ ...field, type: 'choice', options: rules.filter((rule) => rule.kind.code === 'due_date').map((rule) => ({ value: rule.key, label: said({ en: rule.title, ar: rule.title_ar }, locale) })) }];
        if (list === 'answers') return [{ ...field, type: 'choice', options: ({ question }) => offered(offers.answers[question], locale) }];
        if (list === 'demands') return [{ ...field, type: 'choice', options: ({ subject }) => offered(offers.demands[subject], locale) }];
        if (list) return [{ ...field, type: 'choice', options: offered(offers.lists[list], locale) }];
        if (NUMBERS.includes(type)) return [{ ...field, type: 'number' }];
        // A day is asked for beside an exchange rate that is of one day, and beside no other.
        if (type === 'date') {
            return [{ ...field, type: 'date', required: true, when: ({ conversion_basis: at }) => offers.lists.limit_conversion.find(({ code }) => code === at)?.names_a_day === true }];
        }

        return [{ ...field, type: both ? 'both' : 'text' }];
    });
}

/** What is on record, as those boxes show it. */
export function outcomeHeld(kind, outcome, offers) {
    return Object.assign({}, outcome, ...kind.fields.map(({ field, type, list, writes }) => {
        if (type === 'unit') return unitHeld(field, outcome[field]);
        if (type === 'share_of') return shareHeld({ writes }, offers.lists[list], outcome);

        return outcome[field] !== undefined && WHOLE.includes(type) ? { [field]: String(outcome[field]) } : {};
    }));
}

/** And what they say, as the rule holds it. */
export function outcomeOf(kind, body, offers) {
    const outcome = {};

    for (const { field, type, list } of kind.fields) {
        if (type === 'share_of') {
            Object.assign(outcome, shareOf(offers.lists[list], body));
            continue;
        }

        const given = type === 'unit' ? unitOf(field, body) : body[field];
        if (given !== undefined && given !== null) outcome[field] = WHOLE.includes(type) && /^-?\d+$/.test(given) ? Number(given) : given;
        if (body[`${field}_ar`]) outcome[`${field}_ar`] = body[`${field}_ar`];
    }

    return outcome;
}

/* ── What it looks at ──────────────────────────────────────────────────────────────────── */

const recordOf = (offers, source, code) => (offers.records[source] ?? []).find((one) => one.code === code);
const KEYS = { fact: 'fact_key', derived: 'derived_key', sale: 'sale_key', record: 'record_key', entity: 'entity_key' };

/** What kind of answer it can give: a record says it itself, and a question put to somebody says what is wanted. */
function typesOf(offers, { source, ...values }) {
    if (source === 'fact') return recordOf(offers, 'fact', values.fact_key)?.types ?? [];

    return source === 'supplied' ? offers.types : [];
}

/** Whether several values of it can be read at once. */
const mayBeMany = (offers, { source, type, ...values }) => WORDS.includes(type)
    && (source === 'supplied' || (source === 'fact' && recordOf(offers, 'fact', values.fact_key)?.many === true));

/** What is asked of the company itself says more: which registration, or where. */
const ofTheCompany = (asks, offers, { source, entity_key: key }) => source === 'entity' && recordOf(offers, 'entity', key)?.[asks] === true;

/** Whether it is of one country, or of one state, which is nothing until somebody says which. */
const names = (place, offers, values) => (values.source === 'derived' && recordOf(offers, 'derived', values.derived_key)?.[place] === true)
    || (ofTheCompany('somewhere', offers, values) && values.where === place);

const stateOf = (offers, code) => offers.states.find((one) => one.code === code) ?? { code, en: code, ar: code };

/** What was sold or bought can be kept to a part of it. The whole is said by naming none. */
const ALL_OF_IT = 'all';
const ONE_CATEGORY = 'category';
const partsFor = (offers, { source, derived_key: key }) => (source === 'derived' ? recordOf(offers, 'derived', key)?.parts ?? [] : []);
const isOfACategory = (offers, values) => values.of === ONE_CATEGORY && partsFor(offers, values).includes(ONE_CATEGORY);

function partOptions(offers, values, { t, locale }) {
    const parts = partsFor(offers, values);

    return [{ value: ALL_OF_IT, label: t('legal.law.allOfIt') }, ...offered(offers.parts.filter(({ code }) => parts.includes(code)), locale)];
}

/** The states on record, each with the country it is in. */
const stateOptions = (offers, locale) => offers.states.map((state) => ({ value: state.code, label: `${said(state, locale)} (${countryName(state.country, locale)})` }));

/** The boxes that say what a rule looks at. */
export function inputFields(offers, { t, locale }) {
    const context = { t, locale };
    const from = (source) => ({ key: KEYS[source], type: 'choice', label: t('legal.law.what'), required: true, options: offered(offers.records[source], locale), when: (values) => values.source === source });
    const needsUnit = (values) => (values.source === 'derived'
        ? recordOf(offers, 'derived', values.derived_key)?.unit === null
        : ['fact', 'supplied'].includes(values.source) && values.type === 'decimal');

    return [
        { key: 'source', type: 'choice', label: t('legal.law.takenFrom'), options: offered(offers.sources, locale), required: true },
        ...Object.keys(KEYS).map(from),
        { key: 'label', type: 'both', label: t('legal.law.question'), hint: t('legal.law.questionHint'), required: 'english', when: ({ source }) => source === 'supplied' },
        { key: 'type', type: 'choice', label: t('legal.law.kindOfAnswer'), required: true, options: (values) => offered(typesOf(offers, values), locale), when: ({ source }) => ['fact', 'supplied'].includes(source) },
        { key: 'registration', type: 'choice', label: t('legal.law.whichRegistration'), required: true, options: offered(offers.registrations, locale), when: (values) => ofTheCompany('registration', offers, values) },
        { key: 'where', type: 'choice', label: t('legal.law.where'), required: true, options: offered(offers.wheres, locale), when: (values) => ofTheCompany('somewhere', offers, values) },
        { key: 'country', type: 'choice', label: t('legal.law.whichCountry'), required: true, options: countryOptions(locale), when: (values) => names('country', offers, values) },
        { key: 'state', type: 'choice', label: t('legal.law.whichState'), hint: t('legal.law.whichStateHint'), required: true, options: stateOptions(offers, locale), when: (values) => names('state', offers, values) },
        { key: 'of', type: 'choice', label: t('legal.law.whichPart'), required: true, start: ALL_OF_IT, options: (values) => partOptions(offers, values, context), when: (values) => partsFor(offers, values).length > 0 },
        { key: 'category', type: 'text', label: t('legal.law.whichCategory'), hint: t('legal.law.whichCategoryHint'), required: true, when: (values) => isOfACategory(offers, values) },
        { key: 'period', type: 'choice', label: t('legal.law.over'), required: true, options: offered(offers.windows, locale), when: (values) => values.source === 'derived' && recordOf(offers, 'derived', values.derived_key)?.over === true },
        ...unitFields('unit', { label: t('legal.law.countedIn'), offers, required: true, when: needsUnit }, context),
        { key: 'reads', type: 'choice', label: t('legal.law.howMany'), start: 'one', options: offered(offers.readings, locale), when: (values) => mayBeMany(offers, values) },
        ...unitFields('order_unit', { label: t('legal.law.orderIn'), offers, required: true, when: (values) => mayBeMany(offers, values) && values.reads === 'ordered_set' }, context),
        { key: 'values', type: 'words', label: t('legal.law.closedList'), hint: t('legal.law.closedListHint'), options: [], when: ({ source, type }) => source === 'supplied' && type === 'string' },
    ];
}

export const inputHeld = (input = {}) => ({ ...input, ...unitHeld('unit', input.unit), ...unitHeld('order_unit', input.order_unit) });

/** What those boxes declare. A record on a sale or an item has one kind of answer, and it is not asked for. */
export function inputOf(offers, body) {
    const { source } = body;
    const record = recordOf(offers, source, body[KEYS[source]]);
    const type = record?.type ?? body.type;
    const unit = type === 'decimal' ? record?.unit ?? unitOf('unit', body) : undefined;
    const reads = LISTS.includes(body.reads) ? body.reads : undefined;

    return Object.fromEntries(Object.entries({
        source,
        type,
        [KEYS[source] ?? 'label']: KEYS[source] ? body[KEYS[source]] : body.label,
        label_ar: source === 'supplied' ? body.label_ar : undefined,
        unit,
        registration: ofTheCompany('registration', offers, body) ? body.registration : undefined,
        where: ofTheCompany('somewhere', offers, body) ? body.where : undefined,
        country: names('country', offers, body) ? body.country : undefined,
        state: names('state', offers, body) ? body.state : undefined,
        of: partsFor(offers, body).includes(body.of) ? body.of : undefined,
        category: isOfACategory(offers, body) ? body.category : undefined,
        period: source === 'derived' && record?.over ? body.period : undefined,
        values: body.values?.length > 0 ? body.values : undefined,
        reads,
        order_unit: reads === 'ordered_set' ? unitOf('order_unit', body) : undefined,
    }).filter(([, value]) => value !== undefined && value !== null));
}

/** A name for it that no other has: the rule refers to it by this, and nobody reads it. */
export function nameFor(input, taken) {
    const words = input[KEYS[input.source]] ? [input[KEYS[input.source]], input.registration, input.where, input.country, input.state, input.of, input.type].filter(Boolean).join('_') : input.label;
    const plain = String(words).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^[^a-z]+|_+$/g, '').slice(0, 48) || 'answer';
    let name = plain.length < 2 ? `${plain}_1` : plain;
    for (let n = 2; taken.includes(name); n += 1) name = `${plain}_${n}`;

    return name;
}

/** The words of a menu, as they stand inside another sentence. */
const amid = ({ en, ar }) => ({ en: en.charAt(0).toLowerCase() + en.slice(1), ar });

/** The name of a figure with the part of it a rule keeps to. */
function keptTo({ en, ar }, { of, category }, offers) {
    const only = offers.parts.find(({ code }) => code === of)?.named ?? { en: of, ar: of };
    const whole = (words) => words.replace(':category', () => category);

    return { en: `${en}, ${whole(only.en)}`, ar: `${ar}، ${whole(only.ar)}` };
}

/** One of them as the server words it on the rule's own page. */
export function readOf(name, input, offers) {
    const find = (list, code) => list.find((one) => one.code === code) ?? { code, en: String(code ?? ''), ar: String(code ?? '') };
    const record = recordOf(offers, input.source, input[KEYS[input.source]]);
    const typed = record?.types?.find(({ code }) => code === input.type) ?? record;
    const window = input.period ? find(offers.windows, input.period) : null;
    const called = input.label ? { en: input.label, ar: input.label_ar || input.label }
        : input.registration ? find(offers.registrations, input.registration) : typed ?? { en: name, ar: name };
    const place = input.country ? { en: countryName(input.country, 'en'), ar: countryName(input.country, 'ar') }
        : input.state ? stateOf(offers, input.state) : input.where ? amid(find(offers.wheres, input.where)) : null;
    const placed = place ? { en: `${called.en} (${place.en})`, ar: `${called.ar} (${place.ar})` } : called;
    const label = input.of ? keptTo(placed, input, offers) : placed;
    const unitName = (unit) => (unit === undefined ? null : inMoney(unit) ? { en: unit.slice(9), ar: unit.slice(9) } : find(offers.units, unit));

    return {
        name,
        label: window ? { en: `${label.en}, ${window.en.toLowerCase()}`, ar: `${label.ar}، ${window.ar}` } : { en: label.en, ar: label.ar },
        type: find(offers.types, input.type),
        source: find(offers.sources, input.source),
        reads: find(offers.readings, input.reads ?? 'one'),
        unit: input.unit ?? null,
        unit_name: unitName(input.unit),
        order_unit: input.order_unit ?? null,
        order_unit_name: unitName(input.order_unit),
        values: input.entity_key === 'legal_form' ? offers.forms
            : record?.values?.length > 0 ? record.values : (input.values ?? []).map((value) => ({ code: value, en: value, ar: value })),
        may_be_whole: input.source === 'supplied',
        is_protected: record?.protected === true,
    };
}

/* ── Whom it reaches ───────────────────────────────────────────────────────────────────── */

const ONE = ['compare', 'in', 'known'];
const MANY = { set: ['any_in', 'all_in', 'known'], ordered_set: ['any_ranked_in', 'all_ranked_in', 'any_in', 'all_in', 'known'] };
const RANKED = ['any_ranked_in', 'all_ranked_in'];
const HAS_LIST = ['in', 'any_in', 'all_in', ...RANKED];
const HAS_ORDER = ['decimal', 'integer', 'date'];

/** The boxes of one condition: what it looks at, how it is compared and with what. */
export function leafFields(reads, offers, { t, locale }) {
    const of = (values) => reads.find(({ name }) => name === values.input);
    const typeOf = (values) => of(values)?.type.code;
    const compares = (values) => values.op === 'compare';
    const choicesOf = (values) => (typeOf(values) === 'country_code' ? countryOptions(locale) : offered(of(values)?.values, locale));
    const isListed = (values) => choicesOf(values).length > 0;
    const value = (kind, when) => ({ key: `value_${kind}`, label: t('legal.law.value'), required: true, when: (values) => compares(values) && when(values) });
    const comparisons = (values) => {
        const all = typeOf(values) === 'date' ? offers.comparisons_of_days : offers.comparisons;

        return HAS_ORDER.includes(typeOf(values)) ? all : all.filter(({ code }) => ['=', '!='].includes(code));
    };
    const operators = (values) => {
        const reading = of(values)?.reads.code ?? 'one';

        return offers.operators.filter(({ code }) => (MANY[reading] ?? ONE).includes(code)
            // A figure or a day is compared, and a list of them asks for nothing a comparison does not.
            && !(code === 'in' && !WORDS.includes(typeOf(values))));
    };

    return [
        { key: 'input', type: 'choice', label: t('legal.law.what'), options: reads.map(({ name, label }) => ({ value: name, label: said(label, locale) })), required: true },
        { key: 'op', type: 'choice', label: t('legal.law.how'), options: (values) => offered(operators(values), locale), required: true, start: 'compare', when: (values) => of(values) !== undefined },
        { key: 'comparison', type: 'choice', label: t('legal.law.comparison'), options: (values) => offered(comparisons(values), locale), required: true, start: '=', when: (values) => of(values) !== undefined && compares(values) },
        { ...value('number', (values) => ['decimal', 'integer'].includes(typeOf(values))), type: 'number' },
        { ...value('date', (values) => typeOf(values) === 'date'), type: 'date' },
        { ...value('yes', (values) => typeOf(values) === 'boolean'), type: 'yes_no' },
        { ...value('choice', (values) => WORDS.includes(typeOf(values)) && isListed(values)), type: 'choice', options: choicesOf },
        { ...value('text', (values) => typeOf(values) === 'string' && !isListed(values)), type: 'text' },
        { key: 'from', type: 'choice', label: t('legal.law.whichEnd'), options: offered(offers.order_ends, locale), required: true, when: ({ op }) => RANKED.includes(op) },
        { key: 'take', type: 'number', label: t('legal.law.howManyOfThem'), required: true, when: ({ op }) => RANKED.includes(op) },
        { key: 'values', type: 'words', label: t('legal.law.list'), hint: t('legal.law.listHint'), options: [...countryOptions(locale)], required: true, when: (values) => HAS_LIST.includes(values.op) && typeOf(values) === 'country_code' },
        { key: 'words', type: 'words', label: t('legal.law.list'), hint: t('legal.law.listHint'), options: reads.flatMap(({ values }) => offered(values, locale)), required: true, when: (values) => HAS_LIST.includes(values.op) && typeOf(values) === 'string' },
    ];
}

const OF_TYPE = { decimal: 'number', integer: 'number', date: 'date', boolean: 'yes' };

function leafHeld(expression, inputs) {
    const [op] = Object.keys(expression);
    const held = expression[op];
    const type = inputs[held.input]?.type;
    const boxes = { input: held.input, op };

    if (op === 'compare') return { ...boxes, comparison: held.op, [`value_${OF_TYPE[type] ?? 'choice'}`]: held.value, ...(OF_TYPE[type] ? {} : { value_text: held.value }) };
    if (op === 'known') return boxes;

    return { ...boxes, from: held.from, take: held.take, [type === 'country_code' ? 'values' : 'words']: held.values };
}

/** One condition as its boxes say it. */
export function leafOf(body, reads) {
    const { input, op } = body;
    const type = reads.find(({ name }) => name === input)?.type.code;

    if (op === 'compare') {
        const given = body[`value_${OF_TYPE[type]}`] ?? body.value_choice ?? body.value_text;

        return { compare: { input, op: body.comparison, value: type === 'integer' && /^-?\d+$/.test(given) ? Number(given) : given } };
    }
    if (op === 'known') return { known: { input } };

    const values = body.values ?? body.words;

    return { [op]: RANKED.includes(op) ? { input, from: body.from, take: /^\d+$/.test(body.take ?? '') ? Number(body.take) : body.take, values } : { input, values } };
}

const GROUPS = ['all', 'any'];
let made = 0;
const key = () => { made += 1; return made; };

/** A condition with nothing in it yet, and a group of them. */
/**
 * What boxes hold, as somebody would read it: `[{ key, label, text }]`, only of those that are asked now and hold something. A choice
 * reads as its words, a day as a day. A list whose words have changed since says what it holds.
 */
export function heldInWords(fields, values, { t, locale }) {
    const worded = (field, one) => {
        const options = typeof field.options === 'function' ? field.options(values) : field.options;

        return options?.find(({ value }) => String(value) === String(one))?.label ?? String(one);
    };
    const textOf = (field) => {
        const held = values[field.key];
        if (typeof held === 'symbol') return '';
        if (field.type === 'both' || field.type === 'bothLong') return (locale === 'ar' ? values[`${field.key}_ar`] || held : held || values[`${field.key}_ar`]) ?? '';
        if (field.type === 'rows') return (held ?? []).map((row) => inOneLine(heldInWords(field.of, row, { t, locale }).map(({ label, text }) => t('legal.law.pair', { label, value: text })), locale)).filter(Boolean).join('; ');
        if (Array.isArray(held)) return formatList(held.map((one) => worded(field, one)), locale);
        if (held === null || held === undefined || held === '') return '';
        if (field.type === 'yes_no') return t(held === 'yes' || held === true ? 'app.yes' : 'app.no');
        if (field.type === 'date') return formatDate(held, locale);

        return worded(field, held) + (field.type === 'share' || field.type === 'percent' ? '%' : '');
    };

    return shownFields(fields, values).map((field) => ({ key: field.key, label: field.label, text: textOf(field) })).filter(({ text }) => text);
}

/** One condition read out: what it looks at, how it stands to what, and the value. That it compares goes without saying. */
export const leafInWords = (fields, values, words) => heldInWords(fields, values, words)
    .filter(({ key }) => !(key === 'op' && values.op === 'compare')).map(({ text }) => text).join(' ');

export const emptyLeaf = () => ({ key: key(), leaf: true, not: false, held: {} });
export const emptyGroup = (op = 'any') => ({ key: key(), op, not: false, parts: [] });

/** A stored condition as something that can be edited. */
export function nodeOf(expression, inputs) {
    const [op] = Object.keys(expression ?? { always: true });

    if (op === 'always') return emptyGroup('all');
    if (op === 'not') {
        const node = nodeOf(expression.not, inputs);

        return { ...node, not: !node.not };
    }
    if (GROUPS.includes(op)) return { ...emptyGroup(op), parts: expression[op].map((part) => nodeOf(part, inputs)) };

    return { ...emptyLeaf(), held: leafHeld(expression, inputs) };
}

/** The outermost one is always a group, so that something can be added beside whatever it holds. */
export function rootOf(expression, inputs) {
    const node = nodeOf(expression, inputs);

    return node.leaf || node.not ? { ...emptyGroup('all'), parts: [node] } : node;
}

/**
 * The condition that was put together. A group of one is that one, and nothing at all is everybody.
 *
 * @param {(node: object) => object} said what the boxes of a condition say, as `sendable()` gives it
 */
export function conditionOf(node, reads, bodyOf) {
    const inner = () => {
        if (node.leaf) return leafOf(bodyOf(node), reads);
        const parts = node.parts.map((part) => conditionOf(part, reads, bodyOf));

        return parts.length === 0 ? { always: true } : parts.length === 1 ? parts[0] : { [node.op]: parts };
    };

    return node.not ? { not: inner() } : inner();
}

/** The boxes of every condition in it, filled with what each holds. */
export function opened(node, fields) {
    if (node.leaf) return { ...node, values: openWith(fields, node.held) };

    return { ...node, parts: node.parts.map((part) => opened(part, fields)) };
}

/** Every input that some condition looks at, by name. */
export const inputsIn = (node, bodyOf) => (node.leaf ? [bodyOf(node).input].filter(Boolean) : node.parts.flatMap((part) => inputsIn(part, bodyOf)));

/* ── The cases ─────────────────────────────────────────────────────────────────────────── */

/** What a case can say it comes to, beside whether the rule applies: a last day, or the tax on an amount. */
export function resultFields(kind, outcome, { t }) {
    const applies = (values) => values.expects === 'yes';

    if (kind.code === 'due_date') {
        return [
            { key: 'gives_from', type: 'date', label: t('legal.law.countedFrom'), hint: t('legal.law.resultHint'), when: applies },
            { key: 'gives_date', type: 'date', label: t('legal.law.lastDay'), when: applies },
        ];
    }

    return kind.code === 'rate' && outcome.unit === 'percent' ? [
        { key: 'gives_of', type: 'number', label: t('legal.law.taxOn'), hint: t('legal.law.resultHint'), when: applies },
        { key: 'gives_comes_to', type: 'number', label: t('legal.law.taxComesTo'), when: applies },
    ] : [];
}

const RESULTS = { gives_from: 'from', gives_date: 'date', gives_of: 'of', gives_comes_to: 'comes_to' };
export const resultOf = (body) => Object.fromEntries(Object.entries(RESULTS).filter(([box]) => body[box]).map(([box, name]) => [name, body[box]]));
export const resultHeld = (gives = {}) => Object.fromEntries(Object.entries(RESULTS).filter(([, name]) => gives?.[name]).map(([box, name]) => [box, gives[name]]));

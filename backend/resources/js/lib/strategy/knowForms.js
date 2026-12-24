/*
 * The forms these pages write with, as lists of fields (`lib/formFields.js`), and what they send.
 */
import { NEVER_OUTSIDE, WRITTEN } from './know.js';
import { countryOptions, languageOptions } from '../countries.js';

const MONEY = ['budget', 'working_capital'];
/** What the books say themselves is asked of nobody. */
const FROM_THE_BOOKS = ['best_sellers', 'price_band', 'stock', 'costs'];
const KINDS = { segments: 'segments', channels: 'channels', exclusions: 'exclusions', positioning: 'positions', limits: 'limits', operations: 'operations' };
const IDENTITY = ['legal_name', 'name', 'country', 'form', 'currency', 'model'];

/**
 * A statement about the company.
 *
 * @param {{ t: Function, locale: string, optionsOf: Function }} words
 * @param {object} [of]
 * @param {string|null} [of.section] where it is settled already
 * @param {string|null} [of.key] and which of its statements: `legal_name`, `limit:budget`
 * @param {Array<{id: number, title: string}>} [of.papers] what it can rest on
 */
export function statementFields({ t, locale, optionsOf }, { section = null, key = null, papers = [] } = {}) {
    const label = (name) => t(`strategy.know.form.${name}`);
    const kind = key?.includes(':') && !key.endsWith(':not-known') ? key.split(':')[1].split('-')[0] : null;
    const of = (values) => section ?? values.section;
    const what = (values) => (section === 'identity' && key ? key : values.what);
    const kindOf = (values) => kind ?? values.kind;
    const only = (...sections) => (values) => sections.includes(of(values));
    const identity = (...names) => (values) => of(values) === 'identity' && names.includes(what(values));
    const isText = (values) => (of(values) === 'positioning' && kindOf(values) && kindOf(values) !== 'price_level')
        || ['limits', 'operations', 'goals'].includes(of(values)) || identity('model')(values);

    return [
        ...(section ? [] : [{ key: 'section', type: 'choice', required: true, label: label('section'), options: optionsOf('sections').filter(({ value }) => WRITTEN.includes(value)) }]),
        ...(section === 'identity' && key ? [] : [{ key: 'what', type: 'choice', required: true, label: label('what'), when: only('identity'), options: IDENTITY.map((value) => ({ value, label: t(`strategy.know.identity.${value}`) })) }]),
        ...(kind ? [] : [{
            key: 'kind', type: 'choice', required: true, label: label('kind'), when: only(...Object.keys(KINDS)),
            options: (values) => (KINDS[of(values)] ? optionsOf(KINDS[of(values)]).filter(({ value }) => !(of(values) === 'operations' && FROM_THE_BOOKS.includes(value))) : []),
        }]),
        { key: 'code', type: 'choice', label: label('activity'), hint: label('activityHint'), when: only('activities'), options: optionsOf('activities') },
        { key: 'country', type: 'choice', required: true, label: label('country'), when: (values) => only('markets')(values) || identity('country')(values), options: countryOptions(locale) },
        { key: 'state', type: 'choice', required: true, label: label('marketState'), when: only('markets'), options: optionsOf('market_states') },
        { key: 'name', type: 'both', required: 'either', label: label('name'), when: (values) => only('segments', 'channels', 'exclusions', 'goals')(values) || (of(values) === 'activities' && !values.code) || identity('legal_name', 'name')(values) },
        { key: 'form', type: 'text', required: true, label: t('strategy.know.identity.form'), when: identity('form') },
        { key: 'books', type: 'text', required: true, label: t('strategy.know.identity.currency'), hint: label('currencyHint'), when: identity('currency') },
        { key: 'codes', type: 'several', label: label('models'), when: identity('model'), options: optionsOf('models') },
        { key: 'level', type: 'choice', required: true, label: label('priceLevel'), when: (values) => of(values) === 'positioning' && kindOf(values) === 'price_level', options: optionsOf('price_levels') },
        { key: 'risk', type: 'choice', label: label('riskLevel'), when: (values) => of(values) === 'limits' && kindOf(values) === 'risk', options: optionsOf('risk_levels') },
        { key: 'amount', type: 'money', currency: 'currency', label: label('amount'), when: (values) => of(values) === 'limits' && MONEY.includes(kindOf(values)) },
        { key: 'text', type: 'long', label: label('text'), when: isText },
        { key: 'by', type: 'date', label: label('by'), when: only('goals') },
        { key: 'measure', type: 'text', label: label('measure'), when: only('goals') },
        { key: 'priority', type: 'choice', label: label('priority'), when: only('goals'), options: [1, 2, 3].map((value) => ({ value, label: t(`strategy.know.priorities.${value}`) })) },
        { key: 'language', type: 'choice', start: locale === 'ar' ? 'ar' : 'en', label: label('language'), when: only('positioning'), options: languageOptions(locale) },
        ...(papers.length > 0 ? [{ key: 'rests_on', type: 'choice', label: label('paper'), hint: label('paperHint'), options: papers.map(({ id, title }) => ({ value: id, label: title })) }] : []),
        { key: 'is_public', type: 'yes_no', label: label('public'), hint: label('publicHint'), when: (values) => Boolean(of(values)) && !NEVER_OUTSIDE.includes(of(values)) },
    ];
}

/** What the boxes open with where a statement is corrected. That it may be named outside was said of the old words, and is said again of the new ones. */
export function heldOf({ section, key, value, language }) {
    const held = { language };
    if (value === null || value === undefined) return held;
    if (typeof value === 'string') return { ...held, [key === 'currency' ? 'books' : key]: value };

    return { ...held, ...value, ...(section === 'limits' ? { risk: value.level } : {}) };
}

/** The body the server reads: `{ section, key, value, … }`. `fact` is the statement it takes the place of. */
export function statementBody(sent, { section = sent.section, key = null, fact = null } = {}) {
    const { what, kind, code, country, state, name, name_ar: nameAr, form, books, codes, level, risk, amount, currency, text, by, measure, priority, language, rests_on: restsOn, is_public: isPublic } = sent;
    const said = (value) => Object.fromEntries(Object.entries(value).filter(([, one]) => one !== undefined && one !== null && one !== ''));
    const own = kind ?? (key?.includes(':') && !key.endsWith(':not-known') ? key.split(':')[1].split('-')[0] : null);
    const named = { name, name_ar: nameAr };
    const identity = section === 'identity' ? (key && key !== 'identity:not-known' ? key : what) : null;

    const value = identity !== null
        ? { legal_name: said(named), name: said(named), country, form, currency: books?.toUpperCase(), model: said({ codes, text }) }[identity]
        : said({
            activities: code ? { code } : named,
            markets: { country, state },
            segments: { kind: own, ...named }, channels: { kind: own, ...named }, exclusions: { kind: own, ...named },
            positioning: { kind: own, text, level, brand_id: fact?.value?.brand_id },
            goals: { ...named, text, by, measure, priority: priority ? Number(priority) : undefined },
            limits: { kind: own, amount, currency, level: risk, text },
            operations: { kind: own, text },
        }[section]);

    return said({
        section, value, key: identity ?? (fact ? key : undefined), instead_of: fact?.id, language, is_public: isPublic,
        rests_on: restsOn ? Number(restsOn) : undefined,
    });
}

const brandChoice = ({ t }, brands) => ({ key: 'strategy_brand_id', type: 'choice', label: t('strategy.know.form.brand'), options: brands });
const outside = ({ t }) => ({ key: 'is_public', type: 'yes_no', label: t('strategy.know.form.public'), hint: t('strategy.know.form.publicHint') });
const note = ({ t }) => ({ key: 'note', type: 'long', label: t('strategy.know.form.note') });

export const brandFields = (words) => [
    { key: 'name', type: 'both', required: 'english', label: words.t('strategy.know.form.brandName') }, note(words), outside(words),
];

export function offerFields(words, { brands = [] } = {}) {
    const label = (name) => words.t(`strategy.know.form.${name}`);

    return [
        { key: 'kind', type: 'choice', required: true, label: label('kind'), options: words.optionsOf('offer_kinds') },
        { key: 'name', type: 'both', required: 'english', label: label('offerName') },
        brandChoice(words, brands),
        ...['family', 'category', 'sku', 'gtin', 'unit', 'pack'].map((key) => ({ key, type: 'text', label: label(key), ...(key === 'gtin' ? { hint: label('gtinHint') } : {}) })),
        { key: 'period_every', type: 'number', label: label('periodEvery'), when: ({ kind }) => ['plan', 'service', 'package'].includes(kind) },
        { key: 'period_unit', type: 'choice', label: label('periodUnit'), when: ({ kind }) => ['plan', 'service', 'package'].includes(kind), options: words.optionsOf('periods') },
        { key: 'features', type: 'words', label: label('features'), hint: label('wordsHint'), options: [], when: ({ kind }) => ['plan', 'service', 'package', 'app'].includes(kind) },
        { key: 'limits', type: 'words', label: label('planLimits'), hint: label('wordsHint'), options: [], when: ({ kind }) => ['plan', 'service', 'package', 'app'].includes(kind) },
        note(words), outside(words),
    ];
}

export const heldOffer = (offer) => ({ ...offer, strategy_brand_id: offer.brand_id, period_every: offer.period?.every, period_unit: offer.period?.unit });

export const priceFields = ({ t, locale }) => [
    { key: 'price', type: 'money', currency: 'currency', required: true, label: t('strategy.know.form.price') },
    { key: 'per', type: 'text', label: t('strategy.know.form.per'), hint: t('strategy.know.form.perHint') },
    { key: 'country', type: 'choice', label: t('strategy.know.form.priceCountry'), options: countryOptions(locale) },
    { key: 'address', type: 'text', label: t('strategy.know.form.priceAddress') },
];

const WORDS = ['alias', 'keyword'];
/** Read from the address by itself. The others are said, because a shop looks like any site. */
const SAID = ['website', 'store', 'product_page', 'marketplace', 'other'];

export function assetFields(words, { brands = [], offers = [], asset = null } = {}) {
    const { t, locale, optionsOf } = words;
    const label = (name) => t(`strategy.know.form.${name}`);
    const isWord = ({ what }) => (asset ? WORDS.includes(asset.kind) : what === 'word');
    const isPage = (values) => !isWord(values);

    return [
        ...(asset ? [] : [
            { key: 'what', type: 'choice', required: true, start: 'address', label: label('assetWhat'), options: ['address', 'word'].map((value) => ({ value, label: label(`assetWhats.${value}`) })) },
            { key: 'address', type: 'text', required: true, wide: true, label: label('address'), hint: label('addressHint'), when: isPage },
            { key: 'kind', type: 'choice', label: label('assetKind'), hint: label('assetKindHint'), when: isPage, options: optionsOf('asset_kinds').filter(({ value }) => SAID.includes(value)) },
            { key: 'word', type: 'choice', required: true, start: 'alias', label: label('wordKind'), when: isWord, options: optionsOf('asset_kinds').filter(({ value }) => WORDS.includes(value)) },
        ]),
        ...(asset && isWord({}) ? [] : [{ key: 'name', type: 'both', required: false, label: label('assetName') }]),
        { key: 'role', type: 'choice', start: 'official', label: label('assetRole'), hint: label('assetRoleHint'), when: isPage, options: optionsOf('asset_roles') },
        brandChoice(words, brands),
        ...(offers.length > 0 ? [{ key: 'strategy_offer_id', type: 'choice', label: label('offer'), when: isPage, options: offers }] : []),
        { key: 'activity', type: 'choice', label: label('activity'), options: optionsOf('activities') },
        { key: 'country', type: 'choice', label: label('country'), options: countryOptions(locale) },
        { key: 'language', type: 'choice', label: label('language'), options: languageOptions(locale) },
        { key: 'audience', type: 'choice', label: label('audience'), options: optionsOf('audiences') },
        { key: 'looked_every', type: 'choice', start: 'week', label: label('lookedEvery'), when: isPage, options: optionsOf('how_often') },
        note(words), outside(words),
    ];
}

export const heldAsset = (asset) => ({ ...asset, strategy_brand_id: asset.brand_id, strategy_offer_id: asset.offer_id });

/** `what` and `word` are questions of the form. The server is told the kind, or reads it from the address. */
export const assetBody = ({ what, word, ...rest }) => (what === 'word' ? { ...rest, kind: word } : rest);

export const roleFields = ({ t, locale, optionsOf }, proofs, { isNew = true } = {}) => [
    ...(isNew ? [
        { key: 'role', type: 'choice', required: true, label: t('strategy.know.form.role'), options: optionsOf('roles') },
        { key: 'country', type: 'choice', label: t('strategy.know.form.country'), hint: t('strategy.know.form.roleCountryHint'), options: countryOptions(locale) },
        { key: 'valid_from', type: 'date', label: t('strategy.know.form.from') },
    ] : []),
    { key: 'valid_to', type: 'date', label: t('strategy.know.form.to') },
    { key: 'proof', type: 'choice', label: t('strategy.know.form.proof'), hint: t(proofs.length > 0 ? 'strategy.know.form.proofHint' : 'strategy.know.form.noProofs'), options: proofs },
    ...(isNew ? [note({ t })] : []),
];

/** The proof is chosen as one thing and sent as two. */
export function roleBody({ proof, ...rest }) {
    if (proof === undefined) return rest;
    const [type, id] = proof ? proof.split('/') : [null, null];

    return { ...rest, proof_type: type, proof_id: id === null ? null : Number(id) };
}

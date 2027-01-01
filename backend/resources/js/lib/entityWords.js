/*
 * A company's records as a list prints them: what each one is called, how it stands, and what it
 * says when it is opened.
 *
 * A colour only ever repeats the word beside it. Nothing here turns something unknown into a word
 * that reads as good news.
 */
import { countryName } from './countries.js';
import { saidIn } from './bilingual.js';
import { dayOn, formatDate, formatList, formatNumber } from './format.js';
import { monthOptions } from './entityForms.js';
import { inLanguage, nameIn } from './legalRisk.js';
import { placeName } from './legalPlaces.js';
import { isolateFigures } from '../components/figureText.js';

export const nameOf = (row, locale) => inLanguage(locale, row?.name, row?.name_ar);
/** A sentence of the server's. A date inside an Arabic one is turned round unless it is kept whole. */
export const textOf = (row, locale) => isolateFigures(inLanguage(locale, row?.text, row?.text_ar));

/** The mark the server puts where a value is withheld. */
export const isWithheld = (value) => typeof value === 'string' && /^\u2022+$/.test(value);

const plain = (digits) => (String(digits).includes('.') ? String(digits).replace(/\.?0+$/, '') : String(digits));

/** `12.5` as `12.5%`, for a reader who should not have to guess what the figure is. */
export const percentage = (value) => (value === null || value === undefined || value === '' ? null : `${plain(value)}%`);

/** A recorded amount in its own currency. It is a figure somebody wrote, so it is printed as written. */
export const amount = (value, currency, locale) => (value === null || value === undefined || value === ''
    ? null
    : `${formatNumber(plain(value), { locale, decimals: (plain(value).split('.')[1] ?? '').length })}${currency ? ` ${currency}` : ''}`);

/** One value of a record in words, or null where there is none. */
export function valueText(field, value, { value: all, names = {}, locale, t }) {
    if (value === null || value === undefined || value === '') return null;
    if (isWithheld(value)) return value;

    switch (field.type) {
        case 'amount': return amount(value, all?.currency, locale);
        case 'choice': return nameOf(field.choices.find(({ key }) => key === value), locale) ?? String(value);
        case 'country': return countryName(String(value), locale);
        case 'date': return formatDate(value, locale);
        case 'month': return monthOptions(locale)[Number(value) - 1]?.label ?? String(value);
        case 'percentage': return percentage(value);
        case 'yes_no': return t(value === true || value === 'yes' ? 'app.yes' : 'app.no');
        case 'entity':
        case 'user':
        case 'jurisdiction': return names[field.key]?.withheld ? t('legal.shared.withheld') : nameOf(names[field.key], locale) ?? String(value);
        case 'whole': return formatNumber(value, { locale });
        default: return nameOf(names[field.key], locale) ?? String(value);
    }
}

/**
 * What a company does, as this reader reads it.
 *
 * Somebody wrote it down in one language. Where those are the platform's own words for the activity
 * they are read in the reader's language, and anybody's own words stay as they were written.
 */
export function activityName(fact, locale) {
    const label = fact?.value?.label ?? null;
    const known = fact?.names?.code;

    return known && [known.name, known.name_ar].includes(label) ? nameOf(known, locale) : label;
}

/** What a row of a list says beside the name, by kind. */
const BESIDE = {
    actual_activity: ['classification', 'code'],
    assigned_advisor: ['role'],
    bank_account: ['account_label', 'currency'],
    certificate: ['number'],
    director: ['role'],
    employee_count: ['jurisdiction_code'],
    has_none: ['jurisdiction_code', 'country', 'where'],
    licence: ['number'],
    licensed_activity: ['classification', 'code'],
    market: ['channel'],
    related_party: ['relationship'],
    share_capital: ['class'],
    shareholder: ['percentage'],
    tax_classification: ['jurisdiction_code'],
    ultimate_beneficial_owner: ['percentage'],
};

/** How long a licence that ends has before somebody has to act on it. */
export const SOON = 90;

const daysBetween = (from, to) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000);

/** Whole days from one calendar day to another: less than nought where it has passed. */
export const daysTo = (on, from) => daysBetween(from, on);

/** What of a company's record ends on a day: its licences and certificates, and what it is registered for. What is over is left out. */
export function endingOf(facts, registrations, words, to = () => null) {
    const { locale } = words;
    const known = (facts ?? []).filter((fact) => fact.expiry?.on && fact.state === 'in_force' && !fact.masked)
        .map((fact) => ({ key: `fact-${fact.id}`, name: activityName(fact, locale) ?? fact.value?.name ?? '', about: fact.value?.number ?? null, on: fact.expiry.on, to: to(fact.fact_key) }));
    const registered = (registrations ?? []).filter((row) => !row.masked && row.effective_to && !['deregistered', 'expired'].includes(row.status))
        .map((row) => ({ key: `registration-${row.id}`, name: nameOf(row.kind_name, locale), about: row.number ?? null, on: row.effective_to, to: to('registration') }));

    return [...known, ...registered];
}

/** The day before one, for a link to how things stood until then. */
export const dayBefore = (on) => new Date(Date.parse(`${on}T00:00:00Z`) - 86_400_000).toISOString().slice(0, 10);

/** "Since 1 March 2015", or the days a record held. */
export function heldFor({ effective_from: from, effective_to: to }, { t, locale }) {
    if (from && to) return t('legal.record.heldBetween', { from: formatDate(from, locale), to: formatDate(to, locale) });
    if (to) return t('legal.record.heldUntil', { on: formatDate(to, locale) });

    return from ? t('legal.shared.since', { on: formatDate(from, locale) }) : null;
}

/**
 * How a record stands, in one word and its colour.
 *
 * `day` is given where a page shows an earlier day. Everything on it held then, and what is said of a
 * record's last day is said of that day and not of this one.
 */
export function standingOf(record, { t, tn, today, day = null }) {
    if (day) {
        if (record.expiry?.on && record.expiry.on < day) return { label: t('legal.record.state.expired'), tone: 'danger' };

        return record.verified_at || record.provenance === 'verified'
            ? { label: t('legal.record.checked'), tone: 'positive' }
            : { label: t(record.provenance === 'observed' ? 'legal.record.fromOdoo' : 'legal.record.notChecked'), tone: 'neutral' };
    }

    const state = record.state ?? (record.withdrawn_at ? 'withdrawn' : 'in_force');
    if (state !== 'in_force') return { label: t(`legal.record.state.${state}`), tone: state === 'proposed' ? 'info' : 'neutral' };

    if (record.expiry?.state === 'expired') return { label: t('legal.record.state.expired'), tone: 'danger' };
    if (record.expiry?.on) {
        const left = daysBetween(today, record.expiry.on);
        if (left <= SOON) return { label: left === 0 ? t('legal.record.endsToday') : tn('legal.record.endsIn', left), tone: 'warning' };
    }

    if (record.verified_at || record.provenance === 'verified') return { label: t('legal.record.checked'), tone: 'positive' };

    return record.provenance === 'observed'
        ? { label: t('legal.record.fromOdoo'), tone: 'info' }
        : { label: t('legal.record.notChecked'), tone: 'neutral' };
}

/** What a paper on file is called, or that its title is withheld. */
export const paperName = (paper, { t, locale }) => {
    if (!paper) return null;

    return paper.title_masked ? t('legal.record.paperWithheld') : inLanguage(locale, paper.title, paper.title_ar);
};

/** A registration in a few words: what it is and its number, or that more is not for this reader. */
export const registrationName = (row, { t, locale }) => [nameOf(row.kind_name, locale), row.masked ? t('legal.shared.withheld') : nameIn(row.number)]
    .filter(Boolean).join(' ');

/** Who did something, and when. */
const byWhom = (name, at, { t, locale }) => {
    if (!at) return null;

    return name ? t('legal.record.byOn', { who: nameIn(name), on: formatDate(at, locale) }) : formatDate(at, locale);
};

/** Who stands behind a record and since when, as lines of a list of facts. */
export function behind(record, { t, locale }) {
    return [
        { key: 'held', label: t('legal.record.true'), value: heldFor(record, { t, locale }), sentence: true },
        { key: 'recorded', label: t('legal.record.writtenDown'), value: byWhom(record.recorded_by, record.recorded_at, { t, locale }), sentence: true },
        { key: 'checked', label: t('legal.record.checkedBy'), value: byWhom(record.verified_by, record.verified_at, { t, locale }), sentence: true },
        { key: 'source', label: t('legal.record.source'), value: record.source_note_masked ? t('legal.record.noteWithheld') : record.source_note },
        { key: 'paper', label: t('legal.record.paper'), value: paperName(record.evidence, { t, locale }) },
        { key: 'closing', label: t('legal.record.whyOver'), value: record.closing_note_masked ? t('legal.record.noteWithheld') : record.closing_note },
    ];
}

/** On an earlier day it is said only where it was known by then. */
const knownToBeListed = (fact, { day = null }) => Boolean(fact.listed)
    && (day ? Boolean(fact.listed.confirmed_at) && dayOn(fact.listed.confirmed_at) <= day : fact.state === 'in_force');

/**
 * One fact as a row that opens.
 *
 * @param {object} fact a row of `/legal/entities/{id}/facts`
 * @param {object} kind its kind, from `/legal/fact-keys`
 */
export function factRow(fact, kind, words) {
    const { locale } = words;
    const known = fact.names?.code;
    const value = known ? { ...fact.value, label: activityName(fact, locale) } : fact.value ?? {};
    const said = (key) => {
        const field = kind.fields.find((one) => one.key === key);

        return field ? valueText(field, value[key], { value, names: fact.names, locale, t: words.t }) : null;
    };
    const [first] = kind.fields;
    // Somebody confirmed the party to be on a sanctions list: said before anything else about it.
    const isListed = knownToBeListed(fact, words);
    const { label, tone } = isListed
        ? { label: words.t('legal.compliance.listed.is'), tone: 'danger' }
        : standingOf(fact, words);
    const name = fact.masked && isWithheld(value[first.key])
        ? words.t(first.type === 'text' ? 'legal.record.nameWithheld' : 'legal.shared.withheld')
        : nameOfFact(kind, value, said, words) ?? '';
    // An activity the platform knows is named once, by its name and not by its key.
    const again = (key) => Boolean(known) && key === 'code' && said(key) === name;
    const beside = (BESIDE[kind.key] ?? []).filter((key) => !again(key)).map(said).filter(Boolean)[0] ?? null;

    return {
        key: `${fact.fact_key}-${fact.id}`,
        id: fact.id,
        name,
        about: fact.expiry?.on && (words.day || fact.state === 'in_force')
            ? words.t('legal.record.goodUntil', { on: formatDate(fact.expiry.on, locale) })
            : heldFor(fact, words),
        aside: fact.masked && isWithheld(beside) ? null : beside,
        state: label,
        tone,
        open: isListed,
        record: fact,
        facts: [
            // The row is already called by its first field, or says that it is withheld.
            ...(fact.withheld_because
                ? [{ key: 'why', label: words.t('legal.shared.withheld'), value: saidIn(fact.withheld_because, locale), sentence: true }]
                : kind.fields.filter(({ key }) => !again(key) && (key !== first.key || (said(key) !== name && !isWithheld(value[key]))))
                    .map((field) => ({ key: field.key, label: nameOf(field, locale), value: said(field.key) }))),
            ...behind(fact, words),
        ],
    };
}

function nameOfFact(kind, value, said, { t }) {
    if (kind.key === 'fiscal_period') return t('legal.record.yearStarts', { on: `${said('start_day')} ${said('start_month')}` });

    return said(kind.fields[0].key);
}

export function placeRow(place, words) {
    const { t, locale } = words;
    // On an earlier day it is asked whether the place was open then.
    const isOpen = words.day ? place.closed_on === null || place.closed_on >= words.day : place.is_open;
    const { label, tone } = standingOf({ ...place, state: isOpen ? 'in_force' : 'ended' }, words);

    return {
        key: `place-${place.id}`,
        id: place.id,
        name: inLanguage(locale, place.name, place.name_ar),
        about: [nameOf(place.kind_name, locale), nameOf(place.jurisdiction, locale) ?? countryName(place.country_code, locale)].filter(Boolean).join(locale === 'ar' ? '، ' : ', '),
        aside: null,
        state: isOpen ? label : t('legal.record.state.closed'),
        tone,
        record: place,
        facts: [
            { key: 'address', label: t('legal.record.place.address'), value: place.address },
            { key: 'licence', label: t('legal.record.place.licence'), value: place.licence_number },
            { key: 'warehouse', label: t('legal.record.place.warehouse'), value: place.warehouse_withheld ? t('legal.record.place.warehouseWithheld') : place.warehouse },
            { key: 'opened', label: t('legal.record.place.opened'), value: place.opened_on ? formatDate(place.opened_on, locale) : null },
            { key: 'closed', label: t('legal.record.place.closed'), value: place.closed_on ? formatDate(place.closed_on, locale) : null },
            ...behind(place, words),
        ],
    };
}

const REGISTERED_TONES = { active: 'positive', pending: 'info', suspended: 'warning', deregistered: 'neutral', expired: 'danger' };

export function registrationRow(registration, words) {
    const { t, tn, locale } = words;
    // One for a tax, and which one is not for this reader. That it is there is said, and why no more is.
    if (registration.masked) {
        return {
            key: `registration-${registration.id}`, id: registration.id, record: registration,
            name: nameOf(registration.kind_name, locale), about: null, state: t('legal.shared.withheld'), tone: 'neutral',
            facts: [{ key: 'why', label: t('legal.shared.withheld'), value: saidIn(registration.withheld_because, locale), sentence: true }],
        };
    }
    const isUnchecked = registration.verified_at === null && REGISTERED_TONES[registration.status] === 'positive';

    return {
        key: `registration-${registration.id}`,
        id: registration.id,
        name: nameOf(registration.kind_name, locale),
        about: [nameOf(registration.authority, locale), nameOf(registration.jurisdiction, locale)].filter(Boolean).join(locale === 'ar' ? '، ' : ', ') || null,
        aside: registration.number,
        // Nobody has compared it with its document yet, so it is not drawn as settled.
        state: isUnchecked ? t('legal.record.registration.unchecked', { status: nameOf(registration.status_name, locale) }) : nameOf(registration.status_name, locale),
        tone: isUnchecked ? 'neutral' : REGISTERED_TONES[registration.status] ?? 'neutral',
        record: registration,
        facts: [
            { key: 'number', label: t('legal.record.registration.number'), value: registration.number },
            { key: 'registered', label: t('legal.record.registration.registered'), value: registration.registered_on ? formatDate(registration.registered_on, locale) : null },
            {
                key: 'cycle', label: t('legal.record.registration.cycle'),
                // Never "yearly": an event-driven cycle and one nobody looked up are both unknown here.
                value: nameOf(registration.filing_frequency_name, locale)
                    ?? (registration.filing_period_days ? tn('legal.record.registration.everyDays', registration.filing_period_days) : t('legal.record.registration.cycleUnknown')),
            },
            { key: 'cycleFrom', label: t('legal.record.registration.cycleFrom'), value: registration.filing_periods_from ? formatDate(registration.filing_periods_from, locale) : null },
            { key: 'group', label: t('legal.record.registration.group'), value: registration.group_registration ? t('app.yes') : null },
            { key: 'notes', label: t('legal.shared.note'), value: registration.notes },
            ...behind(registration, words),
        ],
    };
}

/** Who a company is, a line each: the same for today and for a day that is past. */
export function particularRows(it, { t, locale }) {
    const line = (key, value, more = {}) => ({ key, label: t(`legal.record.particulars.${key}`), value, ...more });

    return [
        line('name', it.name),
        line('name_ar', it.name_ar),
        line('short_name', it.short_name),
        line('jurisdiction_id', it.jurisdiction ? placeName(it.jurisdiction, locale) : countryName(it.country_code, locale),
            it.kind === 'planned' ? { label: t('legal.entities.plannedIn') } : {}),
        line('entity_form', it.entity_form),
        line('registration_number', it.registration_number),
        // Withheld is not the same as nobody having recorded one.
        it.tax_number_withheld_because
            ? line('tax_identification_number', saidIn(it.tax_number_withheld_because, locale), { sentence: true })
            : line('tax_identification_number', it.tax_identification_number),
        line('formation_date', it.formation_date ? formatDate(it.formation_date, locale) : null),
        line('dissolution_date', it.dissolution_date ? formatDate(it.dissolution_date, locale) : null),
        line('functional_currency', it.functional_currency),
        // Where a company is registered does not say where it is taxed as a resident.
        line('tax_residency_country', it.tax_residency_country ? countryName(it.tax_residency_country, locale) : null),
    ];
}

/** One value of a change, as `{ kind, text | on | amount }` of the server says it. */
function saidText(value, locale) {
    if (!value) return null;
    if (value.kind === 'day') return formatDate(value.on, locale);

    return value.kind === 'money' ? amount(value.amount, value.currency, locale) : inLanguage(locale, value.text.en, value.text.ar);
}

/** More particulars than this in one change are counted and not listed beside its name. */
const NAMED = 3;

/**
 * One change to a record as a row that opens: each particular as it is now and as it was before, who
 * wrote it down, why, and the paper it was read from.
 *
 * @param {object} change a row of `/legal/entities/{id}/changes`
 */
export function changeRow(change, { t, tn, locale }) {
    const label = (line) => inLanguage(locale, line.label.en, line.label.ar);
    const before = (was) => t(change.action === 'corrected' ? 'legal.changes.wrong' : 'legal.changes.before', { was });
    const now = (line) => saidText(line.now, locale)
        ?? t(change.action === 'withdrawn' ? 'legal.changes.neverTrue' : 'legal.changes.nothing');

    return {
        key: `change-${change.id}`,
        id: change.id,
        name: nameOf(change.about, locale),
        about: change.said.length > NAMED ? tn('legal.changes.fields', change.said.length) : formatList(change.said.map(label), locale) || null,
        aside: formatDate(change.effective_on, locale),
        state: nameOf(change.action_name, locale),
        tone: 'neutral',
        record: change,
        facts: [
            { key: 'withheld', label: t('legal.shared.withheld'), value: change.masked ? saidIn(change.withheld_because, locale) ?? t('legal.changes.withheld') : null, sentence: true },
            ...change.said.map((line) => ({
                key: line.key, label: label(line), value: now(line),
                note: line.was ? isolateFigures(before(saidText(line.was, locale))) : null,
            })),
            { key: 'recorded', label: t('legal.record.writtenDown'), value: byWhom(change.recorded_by, change.recorded_at, { t, locale }), sentence: true },
            { key: 'why', label: t('legal.changes.why'), value: change.source_note_masked ? t('legal.record.noteWithheld') : change.source_note },
            { key: 'paper', label: t('legal.record.paper'), value: paperName(change.evidence, { t, locale }) },
        ],
    };
}

/**
 * Who stands behind an owner that is itself a company. An owner with nobody behind it is on the list
 * of owners already.
 *
 * @param {Array<object>|null} chain `chain` of `/legal/entities/{id}/ownership`
 * @param {(id: number) => string|null} company what a company the reader may open is called
 */
export const throughRows = (chain, company, { t, locale }) => (chain ?? []).filter(({ path, ends }) => path.length > 1 || ends !== 'here').map((one, at) => ({
    key: at,
    name: one.holder.masked ? t('legal.record.nameWithheld') : one.holder.value.name,
    share: percentage(one.percentage),
    by: formatList(one.path.slice(1).map((id) => company(id) ?? t('legal.shared.withheld')), locale),
    ends: one.ends,
}));

/** What falls short before what is missing, and both before what is only waiting to be checked. */
const WORST_FIRST = ['confirmed', 'unknown', 'warning'];

/** What a part of the record lacks, one line for each reason with everything it holds for. */
export function lacking(findings, locale) {
    const byReason = new Map();

    for (const finding of findings ?? []) {
        const why = textOf(finding, locale);
        if (!byReason.has(why)) byReason.set(why, { key: `${finding.because}-${byReason.size}`, state: finding.state, why, names: [] });
        const names = byReason.get(why).names;
        const name = nameOf(finding, locale);
        if (!names.includes(name)) names.push(name);
    }

    return [...byReason.values()].sort((a, b) => WORST_FIRST.indexOf(a.state) - WORST_FIRST.indexOf(b.state));
}

/** Where a company is registered, or the country it was entered under where nobody said more. */
export const whereOf = (company, locale) => (company.jurisdiction ? nameOf(company.jurisdiction, locale) : countryName(company.country_code, locale));

/** Where a company's figures come from, where that changes what a figure elsewhere means. */
export const SOURCE_TONES = { link_proposed: 'warning', multi_source: 'info' };

/** The colour beside the word for how a part of the record stands. A full record is not a duty met. */
export const PART_TONES = { confirmed: 'danger', unknown: 'warning', warning: 'info', healthy: 'positive' };

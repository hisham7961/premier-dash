/*
 * What the compliance pages need to know about a register before they can draw it.
 *
 * The server declares each register: its fields, their types and options, and its words in both
 * languages. Nothing here knows the name of a module or of a field, so a register added on the
 * server is drawn without a change to this client.
 */
import { clockInView, formatDate, formatDateRange, formatDateTime, formatList, formatNumber, toApiDate } from './format.js';
import { plainNumber } from './formFields.js';
import { daysIn } from './intl.js';


/** A `label` and `label_ar` pair in the reader's language, or the other one where only it exists. */
export function said(row, locale, key = 'label') {
    const [mine, other] = locale === 'ar' ? [`${key}_ar`, key] : [key, `${key}_ar`];

    return row?.[mine] || row?.[other] || '';
}

/** Words somebody wrote, kept whole inside a sentence that may run the other way. */
export const quoted = (text) => (text ? `\u2068${text}\u2069` : '');

/**
 * Several facts on one line, whatever is known of them, in the order they were written.
 *
 * Each is kept whole: a Latin name before an Arabic date would otherwise trade places with it. The
 * element that holds the line takes the direction of the page, so it is not a `<bdi>`.
 */
export const together = (parts, locale) => parts.filter(Boolean).map(quoted).join(locale === 'ar' ? '، ' : ', ');

/** The same for words somebody wrote, inside a sentence: "a, b and c" as the language says it. */
export const listed = (parts, locale) => formatList(parts.filter(Boolean).map(quoted), locale);

/** The choices of a select from a closed list the server sent. */
export const choicesFrom = (list, locale) => (list ?? []).map((one) => ({ value: one.value, label: said(one, locale) }));

/** The words for one value of such a list. */
export const wordFor = (list, value, locale) => said((list ?? []).find((one) => one.value === value), locale) || String(value ?? '');

/** A sanctions list by who publishes it and the date it bears, which says how far to trust it. */
export const listCalled = (list, { t, locale }) => (list ? together([
    said(list, locale, 'publisher'),
    list.published_on ? formatDate(list.published_on, locale) : t('legal.compliance.screening.undatedList'),
], locale) : '');

/** As whom a list names a party somebody confirmed, and who confirmed it when. */
export const listedAs = (mark, { t, locale }) => t('legal.compliance.listed.as', {
    name: quoted(mark.name_on_list), reference: quoted(mark.reference), list: listCalled(mark, { t, locale }),
    who: quoted(mark.confirmed_by), when: formatDate(mark.confirmed_at, locale),
});

/* ── Colours, which only ever repeat a word that is beside them ───────────────────────── */

const TONES = {
    // Where an entry stands
    expired: 'danger', incomplete: 'warning', undated: 'warning', not_counted: 'warning', expiring: 'warning', current: 'positive', not_started: 'neutral', ended: 'neutral',
    // Where a requirement stands
    unknown: 'info', needs_review: 'warning', met: 'positive', not_met: 'danger', blocked: 'warning', not_applicable: 'neutral',
    // Whether something applies
    applicable: 'positive', applies: 'positive', undecided: 'info', does_not_apply: 'neutral',
    // Whether what is required is held
    held: 'positive', missing: 'danger', lapsed: 'danger',
    // Notices, decisions, workflow steps, controls and names on a list
    draft: 'neutral', awaiting_approval: 'warning', approved: 'positive', refused: 'danger', given: 'positive', withdrawn: 'neutral',
    pending: 'warning', none: 'neutral', current_step: 'info', waiting: 'neutral', done: 'positive', running: 'info', stopped: 'neutral', finished: 'positive',
    effective: 'positive', ineffective: 'danger', not_evaluated: 'warning', open: 'warning', closed: 'neutral',
    completed: 'neutral', stale: 'warning', confirmed: 'danger', dismissed: 'neutral', inconclusive: 'warning',
};

export const toneOf = (state) => TONES[state] ?? 'neutral';

/**
 * How a set of requirements stands, from the server's count of each status.
 *
 * What nobody has assessed is among the ones asked for and never among the ones met.
 *
 * @param {Record<string, number>} by
 * @param {{value: string}[]} statuses the closed list, in the order it is told in
 */
export function standingOf(by, statuses) {
    return {
        met: by.met,
        owed: Object.values(by).reduce((all, n) => all + n, 0) - by.not_applicable,
        counts: statuses.filter(({ value }) => value !== 'met' && by[value] > 0).map(({ value }) => ({ value, n: by[value] })),
    };
}

/** The same duty falls due every quarter, so its period is part of its name, or its day where it has none. */
export const forPeriod = (title, { period_start: from, period_end: to, due_on: due }, locale) => together([
    title, from && to ? formatDateRange(from, to, locale) : due && formatDate(due, locale),
], locale);

/** What one time through a workflow is for, or that the reader may not open the area it is in. */
export const runIsFor = (t, about, locale) => (about.withheld
    ? t('legal.compliance.workflow.isForHidden')
    : t('legal.compliance.workflow.isFor', { what: forPeriod(said(about, locale, 'title'), about, locale) }));

/* ── Addresses ────────────────────────────────────────────────────────────────────────── */

/** The same address the server puts in an alert, so a link opens on the entity it was about. */
export function modulePlace(workspace, module, entity, within = '') {
    return { path: `/legal/${workspace}/${module}${within}`, query: entity ? { entity: String(entity) } : {} };
}

export const recordPlace = (workspace, module, record, entity) => modulePlace(workspace, module, entity, `/records/${record}`);

export const requirementPlace = (workspace, module, requirement, entity) => modulePlace(workspace, module, entity, `/requirements/${requirement}`);

/**
 * Where a due item is opened. A control, a case and a workflow step live on their module's page.
 *
 * @param {{subject: string, subject_id: number, module: string}} item
 */
export function placeOfDue(item, workspace, entity) {
    if (item.subject === 'record') return recordPlace(workspace, item.module, item.subject_id, entity);
    if (item.subject === 'requirement') return requirementPlace(workspace, item.module, item.subject_id, entity);

    return modulePlace(workspace, item.module, entity);
}

/** Whether this build has a page, so that nothing links to one that is still to come. */
export const isBuilt = (router, path) => router.getRoutes().some((route) => route.path === path);

/** Whole days from today, in the business's zone, to a date: negative once it has passed. */
export function daysUntil(date, now = new Date()) {
    return Math.round((Date.parse(`${date}T00:00:00Z`) - Date.parse(`${toApiDate(now)}T00:00:00Z`)) / 86_400_000);
}

/** The dates of an entry that somebody has to act on, each by the name its register has for it. */
export function entryDates(record, kind, { t, locale }) {
    return ['ends_on', 'due_on', 'review_on'].filter((key) => record[key]).map((key) => ({
        key, on: record[key], days: key === 'ends_on' ? record.days_left : null, what: said(kind.dates[key], locale) || t(`legal.compliance.date.${key}`),
    }));
}

/* ── A moment, in the business's own zone ─────────────────────────────────────────────── */

function offsetAt(instant, zone) {
    const name = daysIn('en-US', { timeZone: zone, timeZoneName: 'longOffset' })
        .formatToParts(instant).find((part) => part.type === 'timeZoneName')?.value ?? 'GMT';

    return name === 'GMT' ? '+00:00' : name.replace('GMT', '');
}

/** What a person typed as a date and a time, with the zone the page shows every other time in. */
export function momentFrom(typed, zone = clockInView()) {
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(typed ?? '')) return null;

    // Asked twice, because the offset of a zone depends on the moment being worked out.
    const guess = new Date(`${typed}:00${offsetAt(new Date(`${typed}:00Z`), zone)}`);

    return `${typed}:00${offsetAt(guess, zone)}`;
}

export function momentToType(value, zone = clockInView()) {
    if (!value) return '';

    const parts = Object.fromEntries(daysIn('en-CA', {
        timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date(value)).map((part) => [part.type, part.value]));

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

/* ── From an entry to a form, and from a form to a request ─────────────────────────────── */

const SEVERAL = new Set(['choices', 'places', 'records', 'jurisdictions', 'documents', 'words']);
/** Chosen by the id of a row, which a select holds as text and the server wants as a number. */
const BY_ID = new Set(['person', 'document', 'jurisdiction', 'control', 'duty', 'risk', 'record', 'entry', 'requirement', 'workflow', 'records', 'jurisdictions', 'documents']);

/** A step of a workflow before anybody has written in it. */
export const blankStep = () => ({ title: '', title_ar: '', due_offset_days: '', evidence_wanted: '', needs_approval: false, owner_user_id: '' });

function blank(type) {
    if (SEVERAL.has(type)) return [];
    if (type === 'amount') return { amount: '', currency: '' };
    if (type === 'steps') return [blankStep()];

    return '';
}

function toForm(type, value) {
    if (value === null || value === undefined) return blank(type);

    if (type === 'yes_no') return value ? 'yes' : 'no';
    if (type === 'moment') return momentToType(value);
    if (type === 'amount') return { amount: String(value.amount), currency: value.currency };
    if (type === 'place') return value.code ?? value;
    if (type === 'places') return value.map((place) => place.code ?? place);
    if (type === 'records' || type === 'jurisdictions') return value.map((one) => String(one.id ?? one));
    if (type === 'steps') return value.length === 0 ? blank(type) : value.map((step) => ({ ...step }));

    return Array.isArray(value) ? value.map(String) : String(value);
}

/**
 * The form's starting values. `held` is what an entry's `fields` say; a value that was withheld
 * from this reader is left out, so that saving the form cannot write the mask over it.
 */
export function formValues(fields, held = []) {
    const known = new Map(held.map((line) => [line.key, line]));

    return Object.fromEntries(fields
        .filter((field) => !known.get(field.key)?.withheld)
        .map((field) => [field.key, toForm(field.type, known.get(field.key)?.value)]));
}

const DIGIT = '[\\d\\u0660-\\u0669]';
/** Commas that stand between thousands and nowhere else. */
const GROUPED = new RegExp(`^[+-]?${DIGIT}{1,3}(?:[,\\u066c]${DIGIT}{3})+(?:[.\\u066b]${DIGIT}+)?$`);

/**
 * A figure as the server reads it, or as it was typed where a comma could mean either thing:
 * `100,5` is a hundred and a half to one person and a thousand and five without its comma. The
 * server refuses that one, and nobody has to find a tenfold amount later.
 */
export function figureTyped(typed) {
    const text = String(typed ?? '').trim();

    return /[,\u066c]/.test(text) && !GROUPED.test(text) ? text : plainNumber(text);
}

function toPayload(type, value) {
    if (type === 'steps' || type === 'file') return value || null;
    if (SEVERAL.has(type)) return BY_ID.has(type) ? value.map(Number) : value;

    if (type === 'amount') {
        const amount = figureTyped(value.amount);

        return amount === '' ? null : { amount, currency: value.currency };
    }

    const typed = typeof value === 'string' ? value.trim() : value;
    if (typed === '' || typed === null || typed === undefined) return null;

    if (type === 'yes_no') return typed === 'yes';
    if (type === 'moment') return momentFrom(typed);
    if (type === 'number') return /^\d+$/.test(figureTyped(typed)) ? Number(figureTyped(typed)) : typed;
    if (BY_ID.has(type)) return Number(typed);

    return typed;
}

/** What an entry's fields hold that nobody would call an answer: a step without a name is none. */
const nothing = (type, sent) => sent === null
    || (Array.isArray(sent) && (type === 'steps' ? sent.every((step) => step.title.trim() === '') : sent.length === 0));

/** Required fields somebody left empty, so a form can say so without asking the server. */
export function leftEmpty(fields, values) {
    return fields
        .filter((field) => field.required && nothing(field.type, toPayload(field.type, values[field.key])))
        .map((field) => field.key);
}

/** What the server is sent: every field the form held, with null for one that was emptied. */
export function formPayload(fields, values) {
    return Object.fromEntries(fields
        .filter((field) => Object.hasOwn(values, field.key))
        .map((field) => [field.key, toPayload(field.type, values[field.key])]));
}

/**
 * The sentences of a refusal that are about a field of this form, by field, to stand beside it.
 * `lib/refusals.js` reads the refusal as a whole.
 *
 * @param {{payload: object|null, errors: object|null}|null} error
 * @param {string[]} names the fields the form draws
 * @returns {Record<string, string>}
 */
export function besideFields(error, names, locale) {
    const sentences = {};
    const place = (field, sentence) => {
        const name = String(field ?? '').replace(/^fields\./, '').split('.')[0];
        if (names.includes(name) && !(name in sentences)) sentences[name] = sentence;
    };

    for (const { field, en, ar } of error?.payload?.details ?? []) place(field, locale === 'ar' ? ar : en);
    for (const [field, lines] of Object.entries(error?.errors ?? {})) place(field, lines[0]);

    return sentences;
}

/* ── A field's value, as words ────────────────────────────────────────────────────────── */

/** Types a component draws by itself: money, a link, other entries and long text. */
export const DRAWN = new Set(['amount', 'url', 'records', 'note']);

/**
 * The value of one field as a list of short texts, empty where nothing was recorded.
 *
 * @param {{type: string, options?: object[]}} field
 * @param {(key: string) => string} t
 */
export function valueWords(field, value, { t, locale }) {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) return [];

    switch (field.type) {
        case 'choice': return [wordFor(field.options, value, locale)];
        case 'choices': return value.map((one) => wordFor(field.options, one, locale));
        case 'yes_no': return [t(value ? 'legal.compliance.yes' : 'legal.compliance.no')];
        case 'date': return [formatDate(value, locale)];
        case 'moment': return [formatDateTime(value, locale)];
        case 'number': return [formatNumber(value, { locale, decimals: 0 })];
        case 'place': return [said(value, locale, 'name')];
        case 'places':
        case 'jurisdictions': return value.map((one) => said(one, locale, 'name'));
        case 'words': return value;
        default: return [String(value)];
    }
}

const SHORT = new Set(['text', 'choice', 'number', 'place']);

/**
 * The few words that tell one entry of a register from the next, from its own short fields.
 *
 * An entry about a person carries no title, so this is all a list has to call it by. A withheld
 * value says so, and is never the mask on its own.
 */
export function entrySummary(kind, record, { t, locale }, most = 3) {
    const declared = new Map((kind?.fields ?? []).map((field) => [field.key, field]));
    const words = [];

    for (const line of record.fields ?? []) {
        const field = declared.get(line.key);
        if (!field || !SHORT.has(field.type) || words.length >= most) continue;
        if (line.withheld) words.push(t('legal.compliance.nameWithheld'));
        else if (line.value !== record.reference) words.push(...valueWords(field, line.value, { t, locale }));
    }

    return together([...new Set(words)].slice(0, most), locale);
}

/** An entry's own number or name for itself, with what the register calls it: `Permit number TL-7`. */
export function referenceOf(kind, record, locale) {
    if (!record.reference) return null;
    const line = (record.fields ?? []).find((one) => one.value === record.reference);
    const field = (kind?.fields ?? []).find((one) => one.key === line?.key);

    return { label: field ? said(field, locale) : '', value: record.reference };
}

/** What an entry is called in a list: its title, or for one about a person what tells it apart. */
export function entryName(kind, record, words) {
    const summary = record.names_people ? entrySummary(kind, record, words, 2) : '';

    return summary || quoted(said(record, words.locale));
}

/**
 * An entry among others to choose from: its title, its own number, the day of something that
 * happened, and what kind it is where the title does not say so.
 */
export function entryChoice(record, locale) {
    const [name, kind, day] = [said(record, locale), said(record, locale, 'kind_label'), record.occurred_at ?? record.known_at];
    const words = together([name, record.reference, day && formatDate(day, locale)], locale);

    return name === kind ? words : `${words} (${kind})`;
}

/** The page facts of these lists, under the names the shared pager reads. */
export const pagerOf = (meta) => ({ page: meta.page, per_page: meta.per_page, total: meta.total, last_page: meta.pages });

/** Something every entity uses and that keeps no entries of its own: a way to work, and not a duty. */
export const isTool = (module) => module.serves_every_entity && module.record_kinds.length === 0;

/* ── Which sentence several rows share ────────────────────────────────────────────────── */

/**
 * Reasons that more than one row gives in the same words, so a page prints each of them once.
 *
 * @param {Array<object>} rows
 * @param {(row: object) => string} reason
 * @returns {Set<string>}
 */
export function sharedReasons(rows, reason) {
    const seen = new Map();
    for (const row of rows) {
        const why = reason(row);
        if (why) seen.set(why, (seen.get(why) ?? 0) + 1);
    }

    return new Set([...seen].filter(([, times]) => times > 1).map(([why]) => why));
}

/**
 * Why nothing is listed as asked, as the last part of a translation key.
 *
 * A company that does not exist owes nothing; a rule that applies and was not worked through yet is
 * work outstanding; and only what is left is silence.
 */
export function whyNothingAsked(modules, entity) {
    if (entity?.kind === 'planned') return 'notFormed';

    const ruled = modules.some(({ applicability }) => applicability.state === 'applicable'
        && applicability.evidence.some((one) => one.startsWith('rule_version:')));

    return ruled ? 'notDrawnUp' : 'none';
}

/** The word for whether a duty reaches a company, which for one that is only planned is "would". */
export function appliesWord(state, planned = false) {
    return `legal.compliance.applies.${planned && state === 'applicable' ? 'wouldApply' : state}`;
}
